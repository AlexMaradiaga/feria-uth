<?php

namespace App\Console\Commands;

use App\Services\RegistrationSync;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

class ImportFairSnapshot extends Command
{
    protected $signature = 'feria:importar-respaldo {archivo}';
    protected $description = 'Importa un respaldo SQLite a la base MySQL vacía de Feria en preproducción';

    private const TABLES = [
        'users', 'ferias', 'categorias', 'reglas_catalogo', 'proyectos',
        'asignaciones', 'avisos_resultados', 'eventos_auditoria',
    ];

    public function handle(): int
    {
        $connection = DB::connection();
        $path = realpath($this->argument('archivo'));
        if ($connection->getDriverName() !== 'mysql' || $connection->getDatabaseName() !== 'feria_uth_preprod'
            || $path === false || ! is_file($path)) {
            $this->error('Se requiere un respaldo SQLite y la base MySQL feria_uth_preprod.');

            return self::FAILURE;
        }

        $uri = strtr(str_replace('\\', '/', $path), ['%' => '%25', '?' => '%3F', '#' => '%23']);
        $source = new PDO('sqlite:file:'.$uri.'?mode=ro&immutable=1', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($source->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $source->query('PRAGMA foreign_key_check')->fetch()) {
            $this->error('El respaldo SQLite contiene errores de integridad.');

            return self::FAILURE;
        }

        try {
            if (! $this->keysMatch($source)) {
                $this->error('FERIA_FINGERPRINT_KEY no coincide con el respaldo o falta configurarla.');

                return self::FAILURE;
            }
        } catch (DecryptException) {
            $this->error('APP_KEY no permite abrir los datos cifrados del respaldo.');

            return self::FAILURE;
        }

        $lock = 'feria_uth_preprod_importar';
        if ((int) $connection->selectOne('SELECT GET_LOCK(?, 0) AS granted', [$lock])->granted !== 1) {
            $this->error('Hay otra importación en curso.');

            return self::FAILURE;
        }

        $table = '';
        try {
            $counts = $connection->transaction(function () use ($connection, $source, &$table): array {
                foreach (self::TABLES as $table) {
                    if ($connection->table($table)->exists()) {
                        throw new \RuntimeException('El destino contiene registros.');
                    }
                }

                $counts = [];
                foreach (self::TABLES as $table) {
                    $columns = $connection->getSchemaBuilder()->getColumnListing($table);
                    $rows = $source->query("SELECT * FROM {$table} ORDER BY id");
                    $batch = [];
                    $count = 0;
                    while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                        if (array_diff(array_keys($row), $columns)) {
                            throw new \RuntimeException('Las columnas del respaldo no coinciden.');
                        }
                        $batch[] = $row;
                        $count++;
                        if (count($batch) === 100) {
                            $connection->table($table)->insert($batch);
                            $batch = [];
                        }
                    }
                    if ($batch) {
                        $connection->table($table)->insert($batch);
                    }
                    if ($connection->table($table)->count() !== $count) {
                        throw new \RuntimeException('El recuento de filas no coincide.');
                    }
                    $counts[$table] = $count;
                }

                return $counts;
            });
        } catch (Throwable $error) {
            $this->error("Importación revertida en {$table}. Revisá que el destino esté vacío y que el esquema coincida.");
            if ($error instanceof \Illuminate\Database\QueryException) {
                $this->line('Código del controlador: '.$error->getCode());
            }

            return self::FAILURE;
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }

        foreach ($counts as $name => $count) {
            $this->line("{$name}: {$count}");
        }

        return self::SUCCESS;
    }

    private function keysMatch(PDO $source): bool
    {
        $key = config('feria.fingerprint_key');
        if (! is_string($key) || strlen($key) < 32) {
            return false;
        }

        foreach ($source->query('SELECT enlace_inscripciones, enlace_catalogo FROM ferias') as $edition) {
            foreach (['enlace_inscripciones', 'enlace_catalogo'] as $field) {
                if ($edition[$field]) {
                    Crypt::decryptString($edition[$field]);
                }
            }
        }

        $fields = ['clase', 'modalidad', 'titulo', 'telefono', 'correo', 'coordinador', 'descripcion'];
        $matches = false;
        $hasProjects = false;
        foreach ($source->query('SELECT * FROM proyectos') as $project) {
            $hasProjects = true;
            foreach (['telefono', 'correo', 'coordinador', 'enlace_presentacion'] as $field) {
                if ($project[$field] !== null) {
                    $project[$field] = Crypt::decryptString($project[$field]);
                }
            }
            $normalized = array_map(fn ($field) => RegistrationSync::key($project[$field]), $fields);
            $fingerprint = hash_hmac('sha256', json_encode($normalized, JSON_THROW_ON_ERROR), $key);
            $matches = $matches || hash_equals($project['huella_inscripcion'], $fingerprint);
        }

        return ! $hasProjects || $matches;
    }
}
