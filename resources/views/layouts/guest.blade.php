<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · SportPlanning</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-white">
    <div class="grid min-h-screen lg:grid-cols-2">
        <aside class="court-lines relative hidden flex-col justify-between bg-navy-900 p-12 text-white lg:flex">
            <a href="{{ route('home') }}"><x-logo dark size="lg" /></a>
            <div class="max-w-md">
                <p class="font-display text-5xl font-bold uppercase leading-[0.95]" style="font-family: var(--font-display)">
                    Tu cancha.<br>Tu torneo.<br><span class="text-volt-400">Todo organizado.</span>
                </p>
                <p class="mt-6 text-slate-300">Reservá turnos, sumate a torneos y seguí tus resultados desde un solo lugar.</p>
            </div>
            <p class="text-xs text-slate-500">Proyecto académico — Laboratorio III</p>
        </aside>

        <main class="flex flex-col items-center justify-center px-4 py-10 sm:px-8">
            <a href="{{ route('home') }}" class="mb-8 lg:hidden"><x-logo /></a>
            <div class="w-full max-w-md">
                <h1 class="text-4xl font-bold uppercase text-navy-800">@yield('title')</h1>
                @hasSection('subtitle')
                    <p class="mt-2 text-sm text-slate-600">@yield('subtitle')</p>
                @endif

                @if (session('status') && session('status') !== 'verification-link-sent')
                    <div class="mt-6 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                <div class="mt-8">@yield('content')</div>
            </div>
        </main>
    </div>
    @livewireScripts
</body>
</html>
