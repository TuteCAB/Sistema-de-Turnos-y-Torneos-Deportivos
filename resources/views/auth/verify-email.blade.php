@extends('layouts.guest')

@section('title', 'Verificá tu email')
@section('subtitle')
    Te enviamos un enlace a <strong>{{ auth()->user()->email }}</strong>. Abrilo para activar tu cuenta.
@endsection

@section('content')
    @if (session('status') === 'verification-link-sent')
        <div class="mb-5 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status">
            Te enviamos un nuevo enlace de verificación.
        </div>
    @endif

    <div class="space-y-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit" class="btn-primary w-full">Reenviar correo de verificación</button>
        </form>
        <a href="{{ route('profile') }}" class="btn-ghost w-full">Corregir mi email</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="w-full py-2 text-sm font-medium text-slate-500 hover:text-slate-800">Cerrar sesión</button>
        </form>
    </div>
@endsection
