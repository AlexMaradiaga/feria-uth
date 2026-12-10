<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
DB::purge('sqlite');
if (Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]) !== 0) {
    fwrite(STDERR, Artisan::output());
    exit(1);
}

$lines = ['-- Esquema inicial de Feria del Ingenio UTH. Usar en una base vacía.', 'PRAGMA foreign_keys = ON;', 'BEGIN;'];
foreach (DB::select("SELECT sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY type = 'index', rowid") as $row) {
    $lines[] = $row->sql.';';
}
foreach (DB::table('migrations')->orderBy('id')->get() as $row) {
    $name = DB::connection()->getPdo()->quote($row->migration);
    $lines[] = "INSERT INTO migrations (migration, batch) VALUES ($name, {$row->batch});";
}
$lines[] = 'COMMIT;';
file_put_contents(database_path('turso-inicial.sql'), implode("\n", $lines)."\n");

