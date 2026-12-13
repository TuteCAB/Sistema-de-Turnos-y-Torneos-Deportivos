@extends('layouts.guest')

@section('title', 'Recuperar contraseña')
@section('subtitle', 'Ingresá tu email y te enviamos un enlace para elegir una contraseña nueva.')

@section('content')
    <form method="POST" action="{{ route('password.email') }}" class="space-y-5" x-data="{ sending: false }" x-on:submit="sending = true">
        @csrf
        <x-input name="email" label="Email" type="email" autocomplete="email" required autofocus />
        <button type="submit" class="btn-primary w-full" :disabled="sending">Enviar enlace</button>
        <p class="text-center text-sm"><a href="{{ route('login') }}" class="font-medium text-volt-600 hover:underline">Volver a ingresar</a></p>
    </form>
@endsection
