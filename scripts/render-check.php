<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$driver = config('database.default');
$extensions = ['libsql' => 'libsql_php', 'mysql' => 'pdo_mysql'];
if (! isset($extensions[$driver]) || ! extension_loaded($extensions[$driver])) {
    fwrite(STDERR, "Falta el controlador de la base configurada.\n");
    exit(1);
}

try {
    DB::select('SELECT id FROM users WHERE 1 = 0');
    DB::select('SELECT id, facultad, enlace_inscripciones, enlace_catalogo, id_biblioteca_catalogo, id_archivo_catalogo FROM ferias WHERE 1 = 0');
    DB::select('SELECT motivo_nota_baja FROM asignaciones WHERE 1 = 0');
} catch (Throwable) {
    fwrite(STDERR, "La base no respondió con el esquema esperado. Revisa la conexión y las migraciones.\n");
    exit(1);
}

echo "Conexión y esquema de Feria verificados.\n";
