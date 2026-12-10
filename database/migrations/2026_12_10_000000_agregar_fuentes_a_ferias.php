<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ferias', function (Blueprint $table) {
            $table->string('facultad', 120)->nullable()->index();
            $table->text('enlace_inscripciones')->nullable();
            $table->text('enlace_catalogo')->nullable();
            $table->string('id_biblioteca_catalogo')->nullable();
            $table->string('id_archivo_catalogo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ferias', fn (Blueprint $table) => $table->dropIndex(['facultad']));
        Schema::table('ferias', fn (Blueprint $table) => $table->dropColumn([
            'facultad', 'enlace_inscripciones', 'enlace_catalogo', 'id_biblioteca_catalogo', 'id_archivo_catalogo',
        ]));
    }
};

