<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class SendFairNotices extends Command
{
    protected $signature = 'feria:avisos';
    protected $descripcion = 'Enviar los avisos pendientes de resultados';

    public function handle(): int
    {
        $notices = DB::table('avisos_resultados')->where('estado', 'pending')->orderBy('id')->limit(50)->get();
        foreach ($notices as $notice) {
            $claimed = DB::table('avisos_resultados')->where('id', $notice->id)->where('estado', 'pending')
                ->update(['estado' => 'sending', 'intentos' => DB::raw('intentos + 1')]);
            if (! $claimed) {
                continue;
            }

            try {
                $project = DB::table('proyectos')->where('id', $notice->proyecto_id)->first();
                $score = number_format($project->nota_publicada, 2);
                $message = "Feria del Ingenio UTH\n{$project->titulo} · {$project->clase} · {$project->modalidad}\nNota final: {$score}/100.";
                if ($notice->canal === 'email') {
                    Mail::raw($message, fn ($mail) => $mail->to(Crypt::decryptString($project->correo))->subject('Resultado de la Feria del Ingenio UTH'));
                } else {
                    $sms = config('feria.sms');
                    Http::asForm()->withBasicAuth($sms['sid'], $sms['token'])->timeout(15)
                        ->post('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($sms['sid']).'/Messages.json', [
                            'To' => Crypt::decryptString($project->telefono),
                            'From' => $sms['from'],
                            'Body' => 'Feria UTH | '.Str::limit(Str::squish($project->titulo), 55).' | '
                                .Str::limit(Str::squish($project->clase), 35)." | {$project->modalidad} | Nota: {$score}/100.",
                        ])->throw();
                }
            } catch (\Illuminate\Http\Client\RequestException $exception) {
                if ($exception->response->clientError()) {
                    $this->markFailed($notice->id);
                } else {
                    $this->warn("Aviso {$notice->id} pendiente de conciliación con el proveedor.");
                }
                continue;
            } catch (\Throwable) {
                $this->warn("Aviso {$notice->id} pendiente de conciliación con el proveedor.");
                continue;
            }

            DB::table('avisos_resultados')->where('id', $notice->id)->update(['estado' => 'sent', 'enviado_en' => now()]);
        }

        return self::SUCCESS;
    }

    private function markFailed(int $id): void
    {
        DB::table('avisos_resultados')->where('id', $id)->update(['estado' => 'failed']);
    }
}

