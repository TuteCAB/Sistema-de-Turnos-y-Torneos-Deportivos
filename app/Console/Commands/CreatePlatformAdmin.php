<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crea (o promueve) al administrador general de SportPlanning.
 * La contraseña se pide de forma oculta y nunca queda en archivos ni en el historial.
 */
#[Signature('sportplanning:create-admin {--email= : Email del administrador} {--promote : Sin preguntas: solo promueve una cuenta existente, activa y con email verificado (para servidores sin consola)}')]
#[Description('Crea o promueve al administrador general de la plataforma')]
class CreatePlatformAdmin extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) ($this->option('email') ?: $this->ask('Email'))));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:190']])->fails()) {
            $this->error('Email inválido.');

            return self::FAILURE;
        }

        $user = User::withTrashed()->where('email', $email)->first();

        // Modo no interactivo (cron de una sola vez en el hosting): la persona se registra
        // en el sitio, verifica su email y recién ahí se la promueve. Ninguna contraseña pasa por acá.
        if ($this->option('promote')) {
            if (! $user || $user->trashed() || ! $user->isActive() || ! $user->hasVerifiedEmail()) {
                $this->error("No hay una cuenta activa y con email verificado para {$email}. Registrate en el sitio, verificá el email y volvé a correrlo.");

                return self::FAILURE;
            }

            $user->is_platform_admin = true;
            $user->save();
            Audit::record('user.platform_admin_granted', $user, null, ['via' => 'console-promote']);
            $this->info("Administrador de plataforma listo: {$user->email}");

            return self::SUCCESS;
        }

        if ($user) {
            if (! $this->confirm("Ya existe {$user->name} <{$email}>. ¿Convertirlo en administrador de plataforma?")) {
                return self::FAILURE;
            }
        } else {
            $firstName = (string) $this->ask('Nombre');
            $lastName = (string) $this->ask('Apellido');
            $password = (string) $this->secret('Contraseña (mín. 8, letras y números)');
            $confirmation = (string) $this->secret('Repetir contraseña');

            $validator = Validator::make(
                ['first_name' => $firstName, 'last_name' => $lastName, 'password' => $password, 'password_confirmation' => $confirmation],
                ['first_name' => ['required', 'max:80'], 'last_name' => ['required', 'max:80'],
                    'password' => ['required', Password::min(8)->letters()->numbers(), 'confirmed']],
            );

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $this->error($message);
                }

                return self::FAILURE;
            }

            $user = new User(['first_name' => $firstName, 'last_name' => $lastName, 'email' => $email, 'password' => $password]);
            $user->email_verified_at = now();
        }

        $user->is_platform_admin = true;
        $user->save();

        if ($user->trashed()) {
            $user->restore();
        }

        Audit::record('user.platform_admin_granted', $user, null, ['via' => 'console']);

        $this->info("Administrador de plataforma listo: {$user->email}");

        return self::SUCCESS;
    }
}
