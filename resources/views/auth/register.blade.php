@extends('layouts.guest')

@section('title', 'Crear cuenta')
@section('subtitle')
    ¿Ya tenés cuenta? <a href="{{ route('login') }}" class="font-semibold text-volt-600 hover:underline">Ingresá</a>
@endsection

@section('content')
    <form method="POST" action="{{ route('register') }}" class="space-y-5" x-data="{ sending: false }" x-on:submit="sending = true">
        @csrf
        <div class="grid gap-5 sm:grid-cols-2">
            <x-input name="first_name" label="Nombre" autocomplete="given-name" required autofocus maxlength="80" />
            <x-input name="last_name" label="Apellido" autocomplete="family-name" required maxlength="80" />
        </div>
        <x-input name="email" label="Email" type="email" autocomplete="email" required maxlength="190" />
        <x-input name="password" label="Contraseña" type="password" autocomplete="new-password" required
                 hint="Mínimo 8 caracteres, con letras y números." />
        <x-input name="password_confirmation" label="Repetir contraseña" type="password" autocomplete="new-password" required />
        <button type="submit" class="btn-primary w-full" :disabled="sending">
            <span x-show="!sending">Crear cuenta</span>
            <span x-cloak x-show="sending">Creando cuenta…</span>
        </button>
        <p class="text-center text-xs text-slate-500">Te vamos a enviar un correo para verificar tu email.</p>
    </form>
@endsection
