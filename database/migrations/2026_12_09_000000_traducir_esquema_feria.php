<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fairs')) {
            return;
        }

        $tables = ['fairs' => 'ferias', 'categories' => 'categorias', 'catalog_rules' => 'reglas_catalogo', 'projects' => 'proyectos', 'assignments' => 'asignaciones', 'delivery' => 'avisos_resultados', 'audit_events' => 'eventos_auditoria'];
        $columns = [
            'fairs' => ['name' => 'nombre', 'sheet_id' => 'id_hoja_google', 'sheet_tab' => 'pestana_hoja', 'rubric' => 'rubrica', 'locked' => 'rubrica_bloqueada'],
            'categories' => ['fair_id' => 'feria_id', 'name' => 'nombre'],
            'catalog_rules' => ['category_id' => 'categoria_id', 'class_key' => 'clave_clase', 'title_key' => 'clave_titulo', 'modality' => 'modalidad'],
            'projects' => ['fair_id' => 'feria_id', 'source_key' => 'clave_origen', 'fingerprint' => 'huella_inscripcion', 'title' => 'titulo', 'class_name' => 'clase', 'teacher' => 'docente', 'modality' => 'modalidad', 'description' => 'descripcion', 'evidence_url' => 'enlace_presentacion', 'coordinator' => 'coordinador', 'email' => 'correo', 'phone' => 'telefono', 'category_id' => 'categoria_id', 'active' => 'activo', 'manual_category' => 'categoria_manual', 'review_note' => 'observacion_revision', 'published_score' => 'nota_publicada', 'published_at' => 'publicado_en'],
            'assignments' => ['project_id' => 'proyecto_id', 'judge_id' => 'juez_id', 'scores' => 'puntajes', 'total' => 'nota_total', 'submitted_at' => 'enviado_en'],
            'delivery' => ['project_id' => 'proyecto_id', 'channel' => 'canal', 'state' => 'estado', 'attempts' => 'intentos', 'sent_at' => 'enviado_en'],
            'audit_events' => ['actor_id' => 'usuario_id', 'action' => 'accion', 'subject_id' => 'entidad_id', 'created_at' => 'registrado_en'],
            'users' => ['role' => 'rol', 'enabled' => 'habilitado'],
        ];

        DB::transaction(function () use ($tables, $columns) {
            foreach ($tables as $before => $after) {
                DB::statement("ALTER TABLE {$before} RENAME TO {$after}");
            }

            foreach ($columns as $table => $fields) {
                $table = $tables[$table] ?? $table;
                foreach ($fields as $before => $after) {
                    DB::statement("ALTER TABLE {$table} RENAME COLUMN {$before} TO {$after}");
                }
            }

            DB::statement('DROP INDEX IF EXISTS assignments_judge');
            DB::statement('CREATE INDEX IF NOT EXISTS asignaciones_juez ON asignaciones(juez_id)');
        });
    }

    public function down(): void
    {
        // La migración inicial y la aplicación utilizan el esquema en español.
    }
};
