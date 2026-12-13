@extends('layouts.guest')

@section('title', 'Nueva contraseña')

@section('content')
    <form method="POST" action="{{ route('password.update') }}" class="space-y-5" x-data="{ sending: false }" x-on:submit="sending = true">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <div>
            <label for="email" class="field-label">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email', $request->email) }}" required autocomplete="email"
                   @class(['field-input', 'field-input-error' => $errors->has('email')])>
            @error('email') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <x-input name="password" label="Contraseña nueva" type="password" autocomplete="new-password" required autofocus
                 hint="Mínimo 8 caracteres, con letras y números." />
        <x-input name="password_confirmation" label="Repetir contraseña" type="password" autocomplete="new-password" required />
        <button type="submit" class="btn-primary w-full" :disabled="sending">Guardar contraseña</button>
    </form>
@endsection
