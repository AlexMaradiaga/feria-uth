<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FairSources
{
    public function identify(array $links): array
    {
        $data = Validator::make($links, [
            'registrations' => 'required|url:https|max:2048',
            'catalog' => 'required|url:https|max:2048',
        ], [
            'registrations.*' => 'Pega el enlace HTTPS de la hoja de inscripciones.',
            'catalog.*' => 'Pega el enlace HTTPS al catálogo de Google Sheets o SharePoint.',
        ])->validate();

        $google = parse_url($data['registrations']);
        if (($google['host'] ?? '') !== 'docs.google.com'
            || ! preg_match('~^/spreadsheets/d/([A-Za-z0-9_-]{15,100})(?:/|$)~', $google['path'] ?? '', $match)) {
            throw ValidationException::withMessages(['registrations' => 'El enlace de inscripciones debe abrir una hoja de Google Sheets.']);
        }

        $catalogHost = parse_url($data['catalog'], PHP_URL_HOST);
        $allowed = array_map('trim', explode(',', config('feria.sharepoint.download_hosts')));
        if ($catalogHost === 'docs.google.com') {
            if (self::googleCatalogId($data['catalog']) === null) {
                throw ValidationException::withMessages(['catalog' => 'Abre el catálogo en Google Sheets y copia el enlace de la hoja.']);
            }
        } elseif (! in_array($catalogHost, $allowed, true)) {
            throw ValidationException::withMessages(['catalog' => 'Usa un enlace de Google Sheets o de un sitio SharePoint institucional autorizado.']);
        }

        parse_str($google['fragment'] ?? '', $fragment);
        parse_str($google['query'] ?? '', $query);
        $gid = $fragment['gid'] ?? $query['gid'] ?? null;
        if ($gid !== null && (! is_string($gid) || ! preg_match('/^\d{1,10}$/D', $gid))) {
            throw ValidationException::withMessages(['registrations' => 'Abre la pestaña de respuestas y copia su enlace.']);
        }

        return ['id_hoja_google' => $match[1], 'pestana_hoja' => $gid === null ? 'gid:primera' : 'gid:'.(int) $gid];
    }

    public static function googleCatalogId(string $url): ?string
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'docs.google.com'
            || isset($parts['port']) || isset($parts['user'])
            || ! preg_match('~^/spreadsheets/d/([A-Za-z0-9_-]{15,100})(?:/|$)~', $parts['path'] ?? '', $match)) {
            return null;
        }

        return $match[1];
    }

    public function save(array $links, ?object $fair, ?string $name = null): int
    {
        $faculty = Validator::make(['faculty' => $links['faculty'] ?? $fair?->facultad], [
            'faculty' => 'required|string|max:120',
        ], ['faculty.*' => 'Indica la facultad a la que pertenece la edición.'])->validate()['faculty'];

        return FairTransaction::run(function () use ($links, $fair, $name, $faculty) {
            if ($fair) {
                $fair = DB::table('ferias')->where('id', $fair->id)->firstOrFail();
            }
            $currentCatalog = $fair?->enlace_catalogo ? Crypt::decryptString($fair->enlace_catalogo) : null;
            $links['catalog'] = $links['catalog'] ?? $currentCatalog;
            $links['registrations'] = $links['registrations']
                ?? ($fair?->enlace_inscripciones ? Crypt::decryptString($fair->enlace_inscripciones) : null);
            $identity = $this->identify($links);
            if ($fair) {
                $changedSheet = $fair->id_hoja_google !== $identity['id_hoja_google'];
                $changedTab = str_starts_with($fair->pestana_hoja, 'gid:') && $fair->pestana_hoja !== $identity['pestana_hoja'];
                if (($changedSheet || $changedTab) && DB::table('proyectos')->where('feria_id', $fair->id)->exists()) {
                    throw ValidationException::withMessages(['registrations' => 'Esta edición ya tiene proyectos. Usa Nueva edición para conectar otra hoja de inscripciones.']);
                }
            }
            $other = DB::table('ferias')->where($identity);
            if ($fair) {
                $other->where('id', '!=', $fair->id);
            }
            if ($other->exists()) {
                throw ValidationException::withMessages(['registrations' => 'Esta hoja ya está registrada. Abre su edición para actualizar los enlaces.']);
            }

            $sameFile = $currentCatalog === $links['catalog'];
            $isConfiguredCatalog = config('feria.sources.catalog') === $links['catalog'];
            $data = $identity + [
                'facultad' => Str::squish($faculty),
                'enlace_inscripciones' => Crypt::encryptString($links['registrations']),
                'enlace_catalogo' => Crypt::encryptString($links['catalog']),
                'id_biblioteca_catalogo' => $isConfiguredCatalog ? config('feria.sharepoint.drive') : ($sameFile ? $fair->id_biblioteca_catalogo : null),
                'id_archivo_catalogo' => $isConfiguredCatalog ? config('feria.sharepoint.item') : ($sameFile ? $fair->id_archivo_catalogo : null),
            ];
            if ($fair) {
                DB::table('ferias')->where('id', $fair->id)->update($data);

                return $fair->id;
            }

            return DB::table('ferias')->insertGetId($data + [
                'nombre' => $name ?: 'Feria del Ingenio UTH · '.now('America/Tegucigalpa')->year,
                'rubrica' => json_encode(config('feria.rubric'), JSON_THROW_ON_ERROR),
            ]);
        }, 3);
    }
}

