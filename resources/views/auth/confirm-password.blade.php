@extends('layouts.guest')

@section('title', 'Confirmá tu contraseña')
@section('subtitle', 'Por seguridad, confirmá tu contraseña antes de continuar.')

@section('content')
    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-5">
        @csrf
        <x-input name="password" label="Contraseña" type="password" autocomplete="current-password" required autofocus />
        <button type="submit" class="btn-primary w-full">Confirmar</button>
    </form>
@endsection
