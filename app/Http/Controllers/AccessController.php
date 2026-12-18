<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class AccessController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:254', 'password' => 'required|string|max:256']);
        $data['email'] = Str::lower($data['email']);
        $key = 'login:'.hash('sha256', $data['email'].'|'.$request->ip());

        abort_if(RateLimiter::tooManyAttempts($key, 5), 429);

        if (! Auth::attempt($data + ['habilitado' => true])) {
            RateLimiter::hit($key, 120);
            throw ValidationException::withMessages(['email' => 'Verifica tus datos de acceso.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect()->route('login');
    }

    public function requestReset(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:254']);
        if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
            return redirect()->route('password.request')->withErrors([
                'email' => 'La recuperación por correo no está disponible. Contacta al administrador de la feria.',
            ]);
        }

        try {
            Password::sendResetLink(['email' => Str::lower($data['email']), 'habilitado' => true]);
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface) {
            // Keep the same public response for registered and unknown addresses.
        }

        return redirect()->route('password.request')->with('status', 'Si la cuenta está activa, recibirás un enlace. Si no llega, contacta al administrador de la feria.');
    }

    public function resetPage(string $token, Request $request)
    {
        return Inertia::render('Access', ['mode' => 'reset', 'token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:254',
            'token' => 'required|string|max:256',
            'password' => ['required', 'confirmed', 'max:128', PasswordRule::min(12)->letters()->numbers()],
        ]);
        $data['email'] = Str::lower($data['email']);

        $status = Password::reset($data + ['habilitado' => true], function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
            event(new \Illuminate\Auth\Events\PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Solicita un enlace de recuperación nuevo.']);
        }

        return redirect()->route('login')->with('status', 'Contraseña actualizada.');
    }
}

