@extends('layouts.guest')

@section('title', 'Ingresar')
@section('subtitle')
    ¿No tenés cuenta? <a href="{{ route('register') }}" class="font-semibold text-volt-600 hover:underline">Registrate gratis</a>
@endsection

@section('content')
    <form method="POST" action="{{ route('login') }}" class="space-y-5" x-data="{ sending: false }" x-on:submit="sending = true">
        @csrf
        <x-input name="email" label="Email" type="email" autocomplete="email" required autofocus />
        <div>
            <x-input name="password" label="Contraseña" type="password" autocomplete="current-password" required />
            <div class="mt-2 text-right">
                <a href="{{ route('password.request') }}" class="text-sm font-medium text-volt-600 hover:underline">¿Olvidaste tu contraseña?</a>
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" name="remember" class="h-4 w-4 rounded border-slate-300 text-volt-500 focus:ring-volt-500">
            Mantener la sesión iniciada
        </label>
        <button type="submit" class="btn-primary w-full" :disabled="sending">
            <span x-show="!sending">Ingresar</span>
            <span x-cloak x-show="sending">Ingresando…</span>
        </button>
    </form>
@endsection
