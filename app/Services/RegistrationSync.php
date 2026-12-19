<?php

namespace App\Services;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class RegistrationSync
{
    public static function key(string $value): string
    {
        return Str::lower(Str::squish($value));
    }

    public static function modalidad(string $value): string
    {
        return match (self::header($value)) {
            'virtual', 'proyecto virtual', 'participacion virtual', 'teledocencia', 'proyecto teledocencia', 'proyecto de teledocencia', 'modalidad teledocencia' => 'virtual',
            'presencial', 'proyecto presencial', 'participacion presencial' => 'presencial',
            default => '',
        };
    }

    public static function catalogKey(string $value): string
    {
        return self::key(Str::ascii($value));
    }

    public static function participationKey(string $title, string $class, string $coordinator): ?string
    {
        $parts = array_map(self::catalogKey(...), [$title, $class, $coordinator]);

        return in_array('', $parts, true) ? null : json_encode($parts, JSON_THROW_ON_ERROR);
    }

    public function fetch(object $fair): array
    {
        $path = config('feria.google_credentials');
        if (! $path) {
            return $this->fetchSharedCsv($fair);
        }
        if (! is_readable($path)) {
            throw new RuntimeException('Laravel no puede leer el archivo de credenciales de Google.');
        }

        $credentials = new ServiceAccountCredentials(
            'https://www.googleapis.com/auth/spreadsheets.readonly',
            json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR)
        );
        $token = $credentials->fetchAuthToken()['access_token'] ?? null;
        if (! $token) {
            throw new RuntimeException('No se obtuvo acceso a Google Sheets.');
        }

        $client = Http::withToken($token)->timeout(30);
        $endpoint = 'https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($fair->id_hoja_google);
        $tab = $fair->pestana_hoja;
        if (str_starts_with($tab, 'gid:')) {
            $sheets = collect($client->get($endpoint, ['fields' => 'sheets(properties(sheetId,title,index,sheetType))'])->throw()->json('sheets', []));
            $match = $tab === 'gid:primera'
                ? $sheets->where('properties.sheetType', 'GRID')->sortBy('properties.index')->first()
                : $sheets->first(fn ($sheet) => data_get($sheet, 'properties.sheetId') === (int) substr($tab, 4));
            $tab = data_get($match, 'properties.title');
            if (! is_string($tab) || $tab === '') {
                throw new RuntimeException('No se encontró la pestaña indicada en el enlace de inscripciones.');
            }
        }
        $range = rawurlencode("'".str_replace("'", "''", $tab)."'!A1:AZ");

        return $client->get(
            $endpoint.'/values/'.$range,
            ['valueRenderOption' => 'UNFORMATTED_VALUE']
        )->throw()->json('values', []);
    }

    private function fetchSharedCsv(object $fair): array
    {
        $message = 'Google Sheets no entregó el CSV de inscripciones. Revisa si el enlace permite la lectura o configura una cuenta de servicio.';
        $query = ['format' => 'csv'];
        if (preg_match('/^gid:(\d+)$/D', $fair->pestana_hoja, $match)) {
            $query['gid'] = $match[1];
        } elseif ($fair->pestana_hoja !== 'gid:primera') {
            throw new RuntimeException('Vuelve a guardar el enlace completo de Google Sheets desde Fuentes de la feria.');
        }
        $url = 'https://docs.google.com/spreadsheets/d/'.rawurlencode($fair->id_hoja_google).'/export?'.http_build_query($query);
        $response = SourceDownload::get($url, fn ($host) => $host === 'docs.google.com'
            || preg_match('/^doc-[a-z0-9-]+-sheets\.googleusercontent\.com$/D', $host), $message);
        $contentType = strtolower($response->header('Content-Type'));
        if (! str_contains($contentType, 'text/csv')) {
            throw new RuntimeException($message);
        }

        $stream = fopen('php://temp', 'w+b');
        try {
            $csv = SourceDownload::body($response, $message);
            fwrite($stream, str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv);
            rewind($stream);
            $rows = [];
            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $rows[] = $row;
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    public function sync(object $fair, array $rows, array $catalogModalities = [], array $catalogCareers = []): array
    {
        $headers = array_map(fn ($value) => self::header((string) $value), array_shift($rows) ?? []);
        $aliases = [
            'timestamp' => ['marca temporal'],
            'titulo' => ['titulo del proyecto', 'nombre del proyecto'],
            'clase' => ['asignatura', 'clase'],
            'carrera' => ['carrera', 'carrera universitaria', 'programa academico'],
            'docente' => ['catedratico', 'docente'],
            'modalidad' => ['modalidad de participacion', 'modalidad'],
            'descripcion' => ['descripcion del proyecto', 'descripcion'],
            'coordinador' => ['nombre del coordinador', 'coordinador'],
            'correo' => ['correo electronico', 'correo'],
            'telefono' => ['numero de telefono', 'telefono'],
            'enlace_presentacion' => ['coloque el enlace del video donde explica su proyecto', 'enlace de presentacion', 'enlace'],
        ];
        $columns = [];
        foreach ($aliases as $field => $names) {
            foreach ($headers as $index => $header) {
                if (in_array($header, $names, true)) {
                    $columns[$field] = $index;
                    break;
                }
            }
            if (! isset($columns[$field]) && ! in_array($field, ['enlace_presentacion', 'carrera'], true)) {
                throw new RuntimeException("Falta el encabezado esperado «{$names[0]}» en la hoja.");
            }
        }

        $secret = config('feria.fingerprint_key');
        if (! is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException('Configura FERIA_FINGERPRINT_KEY.');
        }

        return FairTransaction::run(function () use ($fair, $rows, $columns, $secret, $catalogModalities, $catalogCareers) {
            $summary = ['proyectos' => 0, 'duplicados' => 0, 'filas incompletas' => 0, 'requieren revisión' => 0];
            $rules = DB::table('reglas_catalogo')->join('categorias', 'categorias.id', '=', 'reglas_catalogo.categoria_id')
                ->where('categorias.feria_id', $fair->id)->where('clave_titulo', '!=', '')
                ->get(['clave_clase', 'clave_titulo', 'modalidad', 'categoria_id'])->groupBy(fn ($rule) => self::catalogKey($rule->clave_clase));
            $existingProjects = DB::table('proyectos')->where('feria_id', $fair->id)
                ->select(['id', 'clave_origen', 'huella_inscripcion', 'publicado_en'])
                ->selectRaw('EXISTS (SELECT 1 FROM asignaciones WHERE proyecto_id = proyectos.id) as tiene_jurado')
                ->get();
            $byFingerprint = $existingProjects->keyBy('huella_inscripcion');
            $byOrigin = $existingProjects->keyBy('clave_origen');
            $seen = [];
            $writes = [];
            $careers = [];

            foreach ($rows as $row) {
                if (count(array_filter($row, fn ($value) => trim((string) $value) !== '')) === 0) {
                    continue;
                }
                $project = array_map(fn ($index) => trim((string) ($row[$index] ?? '')), $columns);
                $declaredModality = $project['modalidad'];
                $project['modalidad'] = self::modalidad($declaredModality);
                if ($declaredModality === '') {
                    $key = self::participationKey($project['titulo'], $project['clase'], $project['coordinador']);
                    $modalities = $catalogModalities[$key] ?? [];
                    if (count($modalities) === 1) {
                        $project['modalidad'] = array_key_first($modalities);
                    }
                }
                $required = ['timestamp', 'titulo', 'clase', 'modalidad', 'coordinador', 'descripcion', 'correo', 'telefono'];
                if (in_array('', array_intersect_key($project, array_flip($required)), true)) {
                    $summary['filas incompletas']++;
                    continue;
                }

                $project['correo'] = self::key($project['correo']);
                $telefono = preg_replace('/\D+/', '', $project['telefono']);
                $telefono = strlen($telefono) === 8 ? '504'.$telefono : $telefono;
                $project['telefono'] = '+'.$telefono;
                $fields = ['clase', 'modalidad', 'titulo', 'telefono', 'correo', 'coordinador', 'descripcion'];
                $huella_inscripcion = hash_hmac('sha256', json_encode(array_map(fn ($field) => self::key($project[$field]), $fields), JSON_THROW_ON_ERROR), $secret);
                $sourceKey = hash_hmac('sha256', $project['timestamp'], $secret);
                $collisionKey = hash_hmac('sha256', $project['timestamp'].'|'.$huella_inscripcion, $secret);
                $oldFingerprint = $byFingerprint->get($huella_inscripcion);
                if (($oldFingerprint && ! in_array($oldFingerprint->clave_origen, [$sourceKey, $collisionKey], true)) || isset($seen[$huella_inscripcion])) {
                    $summary['duplicados']++;
                    continue;
                }
                if (isset($seen[$sourceKey]) || $oldFingerprint?->clave_origen === $collisionKey) {
                    $sourceKey = $collisionKey;
                }
                $existing = $byOrigin->get($sourceKey);
                $seen[$huella_inscripcion] = $seen[$sourceKey] = true;

                $careerKey = json_encode(array_map(self::catalogKey(...), [$project['titulo'], $project['clase']]), JSON_THROW_ON_ERROR);
                $career = Str::squish(($project['carrera'] ?? '') ?: ($catalogCareers[$careerKey] ?? ''));
                unset($project['carrera']);
                if (Str::length($career) > 200) {
                    throw new RuntimeException('Hay una carrera que supera los 200 caracteres.');
                }
                if ($career !== '') {
                    $careers[$sourceKey] = $career;
                }

                $notes = [];
                $url = $project['enlace_presentacion'] ?? '';
                $safeUrl = filter_var($url, FILTER_VALIDATE_URL)
                    && strtolower(parse_url($url, PHP_URL_SCHEME) ?? '') === 'https'
                    && parse_url($url, PHP_URL_USER) === null;
                if ($project['modalidad'] === 'virtual' && ! $safeUrl) {
                    $notes[] = 'Falta un enlace HTTPS de presentación válido.';
                }
                if (! filter_var($project['correo'], FILTER_VALIDATE_EMAIL)) {
                    $notes[] = 'Correo inválido.';
                }
                $project['enlace_presentacion'] = $project['modalidad'] === 'virtual' && $safeUrl ? $url : null;

                $matches = $rules->get(self::catalogKey($project['clase']), collect());
                $specific = $matches->filter(fn ($rule) => self::catalogKey($rule->clave_titulo) === self::catalogKey($project['titulo']));
                $compatible = $specific->filter(fn ($rule) => $rule->modalidad === '' || $rule->modalidad === $project['modalidad']);
                $ids = $compatible->pluck('categoria_id')->unique();
                $project['categoria_id'] = $ids->count() === 1 ? $ids->first() : null;
                $project['categoria_manual'] = false;
                if ($specific->isEmpty()) {
                    $notes[] = 'Falta una fila con este proyecto y clase en la pestaña CATEGORIAS del catálogo.';
                } elseif ($compatible->isEmpty()) {
                    $notes[] = 'La modalidad difiere entre la inscripción y el catálogo de la feria.';
                } elseif ($ids->count() > 1) {
                    $notes[] = 'El catálogo de la feria contiene varias categorías para esta participación.';
                }
                $summary['requieren revisión'] += (int) ($notes !== []);
                unset($project['timestamp']);
                foreach (['coordinador', 'correo', 'telefono', 'enlace_presentacion'] as $field) {
                    $project[$field] = $project[$field] === null ? null : Crypt::encryptString($project[$field]);
                }

                $project['observacion_revision'] = $notes === [] ? null : implode(' ', $notes);
                if (! $existing || (! $existing->tiene_jurado && ! $existing->publicado_en)) {
                    $writes[] = $project + ['feria_id' => $fair->id, 'huella_inscripcion' => $huella_inscripcion, 'clave_origen' => $sourceKey];
                    if ($existing) {
                        $byFingerprint->forget($existing->huella_inscripcion);
                    }
                    $byFingerprint->put($huella_inscripcion, (object) ['clave_origen' => $sourceKey]);
                }
                $summary['proyectos']++;
            }

            foreach (array_chunk($writes, 40) as $batch) {
                $columnsToUpdate = array_values(array_diff(array_keys($batch[0]), ['feria_id', 'clave_origen']));
                DB::table('proyectos')->upsert($batch, ['feria_id', 'clave_origen'], $columnsToUpdate);
            }

            foreach ($careers as $sourceKey => $career) {
                DB::table('proyectos')->where('feria_id', $fair->id)->where('clave_origen', $sourceKey)
                    ->where(fn ($query) => $query->whereNull('carrera')->orWhere('carrera', '<>', $career))
                    ->update(['carrera' => $career]);
            }

            return $summary;
        }, 3);
    }

    private static function header(string $value): string
    {
        return self::key(Str::ascii($value));
    }
}

