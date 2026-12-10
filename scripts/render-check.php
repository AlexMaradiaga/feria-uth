<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.default') !== 'libsql' || ! extension_loaded('libsql_php')) {
    fwrite(STDERR, "El servicio requiere la conexión libsql y la extensión nativa de Turso.\n");
    exit(1);
}

try {
    DB::select('SELECT id FROM users WHERE 1 = 0');
    DB::select('SELECT id, facultad, enlace_inscripciones, enlace_catalogo, id_biblioteca_catalogo, id_archivo_catalogo FROM ferias WHERE 1 = 0');
    DB::select('SELECT motivo_nota_baja FROM asignaciones WHERE 1 = 0');
} catch (Throwable) {
    fwrite(STDERR, "Turso no respondió con el esquema esperado. Revisa la URL, el token y database/turso-inicial.sql.\n");
    exit(1);
}

echo "Conexión y esquema de Turso verificados.\n";
