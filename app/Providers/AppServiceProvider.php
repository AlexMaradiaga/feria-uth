<?php

namespace App\Providers;

use App\Http\Session\TursoDatabaseSessionHandler;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $connection = config('session.connection') ?? config('database.default');
        if (config("database.connections.{$connection}.driver") === 'libsql') {
            Session::extend('database', fn ($app) => new TursoDatabaseSessionHandler(
                $app['db']->connection($connection),
                config('session.table'),
                config('session.lifetime'),
                $app,
            ));
        }

        ResetPassword::toMailUsing(function ($user, string $token): MailMessage {
            $url = rtrim(config('app.url'), '/').route('password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], false);

            return (new MailMessage)
                ->subject('Acceso a la Feria del Ingenio UTH')
                ->greeting('Hola, '.$user->name)
                ->line('Usa este enlace para crear o restablecer tu contraseña.')
                ->action('Crear contraseña', $url)
                ->line('El enlace vence en '.config('auth.passwords.users.expire').' minutos.')
                ->line('Si no esperabas este correo, puedes ignorarlo.');
        });
    }
}
