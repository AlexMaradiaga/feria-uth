<?php

namespace App\Console\Commands;

use App\Services\RegistrationSync;
use App\Services\SharePointCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SeedFairDemo extends Command
{
    protected $signature = 'feria:demo';
    protected $descripcion = 'Crear una edición local con proyectos ficticios';

    public function handle(RegistrationSync $sync, SharePointCatalog $catalog): int
    {
        if (! app()->isLocal() || config('database.default') !== 'sqlite' || config('mail.default') !== 'log') {
            $this->error('La demo requiere APP_ENV=local, SQLite local y MAIL_MAILER=log.');

            return self::FAILURE;
        }

        $id = DB::transaction(function () use ($sync, $catalog) {
            $fairId = DB::table('ferias')->where('id_hoja_google', 'feria_demo_local_sin_google')->value('id');
            $fairId ??= DB::table('ferias')->insertGetId([
                'nombre' => 'Feria de demostración',
                'id_hoja_google' => 'feria_demo_local_sin_google',
                'pestana_hoja' => 'Demostración',
                'rubrica' => json_encode(config('feria.rubric'), JSON_THROW_ON_ERROR),
            ]);
            $catalog->import($fairId, [
                [1, 'Riego automático', 'Robótica', 'Automatización y Robótica'],
                [2, 'Modelado solar', 'Matemáticas', 'Matemáticas'],
            ]);
            $sync->sync(DB::table('ferias')->find($fairId), [
                ['Marca temporal', 'Título del proyecto', 'Asignatura', 'Catedrático', 'Modalidad de participación', 'Descripción del proyecto', 'Nombre del coordinador', 'Correo electrónico', 'Número de teléfono', 'Enlace'],
                ['1', 'Riego automático', 'Robótica', 'Docente de demostración', 'Presencial', 'Prototipo de riego para la demostración en vivo.', 'Equipo de prueba', 'estudiante@example.test', '55550101', ''],
                ['2', 'Modelado solar', 'Matemáticas', 'Docente de demostración', 'Virtual', 'Demostración de un modelo de energía solar.', 'Equipo de prueba', 'estudiante@example.test', '55550101', 'https://www.youtube.com/'],
            ]);

            return $fairId;
        });

        $this->info("Feria de demostración disponible en /admin/ferias/$id");

        return self::SUCCESS;
    }
}

