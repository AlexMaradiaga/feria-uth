<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('rol')->default('judge');
            $table->boolean('habilitado')->default(true);
        });

        $schema = DB::connection()->getDriverName() === 'mysql' ? 'feria-mysql.sql' : 'feria.sql';
        foreach (explode(';', file_get_contents(database_path($schema))) as $statement) {
            if (trim($statement) !== '') {
                DB::unprepared($statement);
            }
        }
    }

    public function down(): void
    {
        foreach (['eventos_auditoria', 'avisos_resultados', 'asignaciones', 'proyectos', 'reglas_catalogo', 'categorias', 'ferias'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['rol', 'habilitado']));
    }
};

