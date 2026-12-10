<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

Artisan::command('feria:admin {email}', function (string $email) {
    $data = [
        'email' => Str::lower($email),
        'name' => $this->ask('Nombre del administrador'),
        'password' => $this->secret('Contraseña'),
        'password_confirmation' => $this->secret('Repite la contraseña'),
    ];
    $validator = Validator::make($data, [
        'email' => 'required|email|max:254|unique:users',
        'name' => 'required|string|max:150',
        'password' => ['required', 'confirmed', 'max:128', Password::min(12)->letters()->numbers()],
    ]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    $user = new User(['name' => $data['name'], 'email' => $data['email']]);
    $user->forceFill(['password' => Hash::make($data['password']), 'rol' => 'admin', 'habilitado' => true])->save();
    $this->info('Administrador creado.');

    return 0;
})->purpose('Crear el administrador de la feria');

Schedule::command('feria:avisos')->everyMinute()->withoutOverlapping();

