<?php

namespace App\Console\Commands;

use App\Services\FairSources;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConfigureFairSources extends Command
{
    protected $signature = 'feria:fuentes {--feria= : ID de la edición que se actualizará}';
    protected $description = 'Registrar desde el servidor los enlaces y referencias de acceso de una edición';

    public function handle(FairSources $sources): int
    {
        $links = config('feria.sources');
        try {
            $requested = $this->option('feria');
            $fair = $requested !== null
                ? DB::table('ferias')->where('id', $requested)->firstOrFail()
                : DB::table('ferias')->where($sources->identify($links))->first();
            $id = $sources->save($links, $fair, $links['name']);
        } catch (ValidationException $error) {
            $this->error($error->validator->errors()->first());

            return self::FAILURE;
        }

        $this->info("Fuentes registradas. Panel de la edición: /admin/ferias/$id");

        return self::SUCCESS;
    }
}

