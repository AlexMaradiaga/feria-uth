<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;
use ZipArchive;

final class SharePointCatalog
{
    public function fetch(object $fair): array
    {
        $link = empty($fair->enlace_catalogo) ? '' : Crypt::decryptString($fair->enlace_catalogo);
        $sheetId = FairSources::googleCatalogId($link);
        if ($sheetId !== null) {
            $message = 'No se pudo leer el catálogo de Google Sheets. Verifica que cualquiera con el enlace pueda verlo y que la exportación esté habilitada.';
            $file = SourceDownload::get(
                'https://docs.google.com/spreadsheets/d/'.$sheetId.'/export?format=xlsx',
                fn ($host) => $host === 'docs.google.com'
                    || preg_match('/^doc-[a-z0-9-]+-sheets\.googleusercontent\.com$/D', $host),
                $message
            );

            return $this->readWorkbook(SourceDownload::body($file, $message), $message);
        }

        $config = config('feria.sharepoint');
        $config['drive'] = $fair->id_biblioteca_catalogo;
        $config['item'] = $fair->id_archivo_catalogo;
        $allowed = array_map('trim', explode(',', $config['download_hosts']));
        $message = 'SharePoint no entregó el catálogo como archivo Excel. Revisa el permiso de descarga del enlace o configura su acceso de lectura.';
        if (collect($config)->contains(fn ($value) => blank($value))) {
            if ($link === '') {
                throw new RuntimeException($message);
            }
            $url = explode('#', $link, 2)[0];
            $url = preg_match('/[?&]download=/i', $url)
                ? preg_replace('/([?&])download=[^&]*/i', '${1}download=1', $url)
                : $url.(str_contains($url, '?') ? '&' : '?').'download=1';
            $file = SourceDownload::get($url, fn ($host) => in_array($host, $allowed, true), $message);

            return $this->readWorkbook(SourceDownload::body($file, $message), $message);
        }

        $token = Http::asForm()->timeout(15)->post(
            'https://login.microsoftonline.com/'.rawurlencode($config['tenant']).'/oauth2/v2.0/token',
            ['client_id' => $config['client'], 'client_secret' => $config['secret'], 'grant_type' => 'client_credentials', 'scope' => 'https://graph.microsoft.com/.default']
        )->throw()->json('access_token');
        $file = Http::withToken($token)->withoutRedirecting()->timeout(20)->get(
            'https://graph.microsoft.com/v1.0/drives/'.rawurlencode($config['drive']).'/items/'.rawurlencode($config['item']).'/content'
        );
        if ($file->redirect()) {
            $url = $file->header('Location');
            $file = SourceDownload::get($url, fn ($host) => in_array($host, $allowed, true), $message);
        }

        return $this->readWorkbook(SourceDownload::body($file, $message), $message);
    }

    private function readWorkbook(string $body, string $message): array
    {
        if (! str_starts_with($body, "PK\x03\x04")) {
            throw new RuntimeException($message);
        }

        $path = tempnam(sys_get_temp_dir(), 'feria_');
        if ($path === false) {
            throw new RuntimeException('No se pudo preparar el archivo temporal del catálogo.');
        }
        try {
            if (file_put_contents($path, $body) !== strlen($body)) {
                throw new RuntimeException('No se pudo guardar el archivo temporal del catálogo.');
            }
            $this->validateWorkbook($path);
            $reader = new Reader();
            $reader->open($path);
            try {
                $rows = ['categorias' => [], 'proyectos' => [], 'clases' => [], 'carreras' => []];
                foreach ($reader->getSheetIterator() as $sheet) {
                    $name = RegistrationSync::catalogKey($sheet->getName());
                    if (array_key_exists($name, $rows)) {
                        foreach ($sheet->getRowIterator() as $row) {
                            $rows[$name][] = $row->toArray();
                        }
                    }
                }

                return $rows;
            } finally {
                $reader->close();
            }
        } finally {
            unlink($path);
        }
    }

    private function validateWorkbook(string $path): void
    {
        $file = new ZipArchive();
        if ($file->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('El catálogo descargado no es un archivo XLSX válido.');
        }
        try {
            if ($file->numFiles > 1000 || $file->locateName('xl/workbook.xml') === false) {
                throw new RuntimeException('El archivo descargado no tiene la estructura esperada de Excel.');
            }
            $size = 0;
            for ($index = 0; $index < $file->numFiles; $index++) {
                $size += $file->statIndex($index)['size'] ?? 0;
            }
            if ($size > 100 * 1024 * 1024) {
                throw new RuntimeException('El contenido del catálogo supera el límite de lectura.');
            }
        } finally {
            $file->close();
        }
    }

    public function import(int $fairId, array $rows): int
    {
        $category = '';
        $rules = [];
        $indexes = [1, 2, 3];
        $modalityColumn = null;
        foreach ($rows as $row) {
            $headers = $this->columns($row);
            if (isset($headers['title'], $headers['class'], $headers['category'])) {
                $indexes = [$headers['title'], $headers['class'], $headers['category']];
                $modalityColumn = $headers['modality'] ?? null;

                continue;
            }
            [$titulo, $class, $label] = array_map(
                fn ($index) => is_scalar($row[$index] ?? null) ? trim((string) $row[$index]) : '',
                $indexes
            );
            if (in_array(RegistrationSync::key($label), ['categoría', 'categoria', 'categorías', 'categorias', 'categoría proyecto', 'categoría de proyecto'], true)) {
                continue;
            }
            if ($label !== '') {
                $category = $label;
            }
            if ($category !== '' && $class !== '' && $titulo !== '') {
                $modalidad = RegistrationSync::modalidad((string) ($row[$modalityColumn ?? -1] ?? ''));
                $classKey = RegistrationSync::catalogKey($class);
                $titleKey = RegistrationSync::catalogKey($titulo);
                if (mb_strlen($classKey) > 375 || mb_strlen($titleKey) > 375 || mb_strlen($category) > 255) {
                    throw new RuntimeException('Hay un título, una clase o una categoría que supera la longitud admitida.');
                }
                $rules[] = [$category, $classKey, $titleKey, $modalidad];
            }
        }
        if ($rules === []) {
            throw new RuntimeException('No se encontraron relaciones de proyecto, clase y categoría en la hoja CATEGORIAS.');
        }

        return FairTransaction::run(function () use ($fairId, $rules) {
            DB::table('reglas_catalogo')->whereIn('categoria_id', DB::table('categorias')->select('id')->where('feria_id', $fairId))->delete();
            $categories = array_map(
                fn ($name) => ['feria_id' => $fairId, 'nombre' => $name],
                array_unique(array_column($rules, 0))
            );
            foreach (array_chunk($categories, 100) as $batch) {
                DB::table('categorias')->insertOrIgnore($batch);
            }
            $ids = DB::table('categorias')->where('feria_id', $fairId)->pluck('id', 'nombre');
            $entries = array_map(
                fn ($rule) => [
                    'categoria_id' => $ids[$rule[0]],
                    'clave_clase' => $rule[1],
                    'clave_titulo' => $rule[2],
                    'modalidad' => $rule[3],
                ],
                $rules
            );
            foreach (array_chunk($entries, 100) as $batch) {
                DB::table('reglas_catalogo')->insertOrIgnore($batch);
            }

            return count($rules);
        });
    }

    public function modalities(array $workbook): array
    {
        $matches = [];
        foreach (['proyectos', 'clases'] as $name) {
            $columns = [];
            foreach ($workbook[$name] ?? [] as $row) {
                $header = $this->columns($row);
                if (isset($header['title'], $header['class'], $header['coordinator'], $header['modality'])) {
                    $columns = $header;

                    continue;
                }
                if ($columns === []) {
                    continue;
                }
                $key = RegistrationSync::participationKey(
                    (string) ($row[$columns['title']] ?? ''),
                    (string) ($row[$columns['class']] ?? ''),
                    (string) ($row[$columns['coordinator']] ?? ''),
                );
                $modality = RegistrationSync::modalidad((string) ($row[$columns['modality']] ?? ''));
                if ($key !== null && $modality !== '') {
                    $matches[$key][$modality] = true;
                }
            }
        }

        return $matches;
    }

    public function careers(array $workbook): array
    {
        $matches = [];
        foreach (['carreras', 'categorias', 'proyectos', 'clases'] as $sheet) {
            $columns = [];
            foreach ($workbook[$sheet] ?? [] as $row) {
                $headers = $this->columns($row);
                if (isset($headers['title'], $headers['class'], $headers['career'])) {
                    $columns = $headers;

                    continue;
                }
                if ($columns === []) {
                    continue;
                }
                $title = RegistrationSync::catalogKey((string) ($row[$columns['title']] ?? ''));
                $class = RegistrationSync::catalogKey((string) ($row[$columns['class']] ?? ''));
                $career = trim((string) ($row[$columns['career']] ?? ''));
                if ($title !== '' && $class !== '' && $career !== '') {
                    $matches[json_encode([$title, $class], JSON_THROW_ON_ERROR)][RegistrationSync::catalogKey($career)] = $career;
                }
            }
        }

        return array_map(fn ($names) => count($names) === 1 ? reset($names) : null, $matches);
    }

    private function columns(array $row): array
    {
        $columns = [];
        foreach ($row as $index => $value) {
            if (! is_string($value)) {
                continue;
            }
            $key = match (RegistrationSync::catalogKey($value)) {
                'nombre del proyecto', 'titulo del proyecto', 'proyecto' => 'title',
                'clase', 'asignatura' => 'class',
                'carrera', 'carrera universitaria', 'programa academico' => 'career',
                'categoria', 'categorias', 'categoria de proyecto' => 'category',
                'nombre del coordinador', 'coordinador' => 'coordinator',
                'modalidad de participacion', 'modalidad' => 'modality',
                default => null,
            };
            if ($key !== null) {
                $columns[$key] = $index;
            }
        }

        return $columns;
    }
}

