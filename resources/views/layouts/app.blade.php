<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') · @elseif(isset($title)){{ $title }} · @endif SportPlanning</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-screen flex-col">
    @php($user = auth()->user())

    <header x-data="{ open: false, menu: false }" class="bg-navy-900 text-white">
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-2 px-4 sm:gap-4 sm:px-6">
            <a href="{{ route('home') }}" aria-label="SportPlanning, inicio"><x-logo dark compact /></a>

            @auth
                <nav class="hidden items-center gap-1 md:flex" aria-label="Principal">
                    <a href="{{ route('clubs.index') }}" @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-white/10 text-white' => request()->routeIs('clubs.*'), 'text-slate-300 hover:text-white' => ! request()->routeIs('clubs.*')])>Clubes</a>
                    <a href="{{ route('tournaments.index') }}" @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-white/10 text-white' => request()->routeIs('tournaments.index', 'tournaments.show'), 'text-slate-300 hover:text-white' => ! request()->routeIs('tournaments.index', 'tournaments.show')])>Torneos</a>
                    <a href="{{ route('dashboard') }}" @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-white/10 text-white' => request()->routeIs('dashboard'), 'text-slate-300 hover:text-white' => ! request()->routeIs('dashboard')])>Panel</a>
                    @can('access-platform-admin')
                        <a href="{{ route('platform.dashboard') }}" @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-white/10 text-white' => request()->routeIs('platform.*'), 'text-slate-300 hover:text-white' => ! request()->routeIs('platform.*')])>Administración</a>
                    @endcan
                </nav>

                <div class="flex items-center gap-1">
                <livewire:notifications.bell />

                <div class="relative hidden md:block">
                    <button type="button" x-on:click="menu = !menu" x-on:click.outside="menu = false"
                            class="flex items-center gap-2 rounded-full py-1 pl-1 pr-3 text-sm hover:bg-white/10" :aria-expanded="menu">
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-volt-500 text-xs font-bold">{{ $user->initials }}</span>
                        <span class="max-w-40 truncate">{{ $user->first_name }}</span>
                        <svg class="h-4 w-4 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.2 7.2a.75.75 0 0 1 1.06 0L10 10.94l3.74-3.74a.75.75 0 1 1 1.06 1.06l-4.27 4.27a.75.75 0 0 1-1.06 0L5.2 8.26a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
                    </button>
                    <div x-cloak x-show="menu" x-transition
                         class="absolute right-0 z-40 mt-2 w-56 overflow-hidden rounded-xl bg-white py-1 text-sm text-slate-700 shadow-lg ring-1 ring-slate-200">
                        <div class="border-b border-slate-100 px-4 py-2.5">
                            <p class="font-semibold text-slate-900">{{ $user->name }}</p>
                            <p class="truncate text-xs text-slate-500">{{ $user->email }}</p>
                        </div>
                        <a href="{{ route('reservations.mine') }}" class="block px-4 py-2 hover:bg-slate-50">Mis reservas</a>
                        <a href="{{ route('tournaments.mine') }}" class="block px-4 py-2 hover:bg-slate-50">Mis torneos</a>
                        <a href="{{ route('notifications') }}" class="block px-4 py-2 hover:bg-slate-50">Avisos y preferencias</a>
                        <a href="{{ route('profile') }}" class="block px-4 py-2 hover:bg-slate-50">Mi perfil</a>
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-slate-100">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2 text-left text-red-600 hover:bg-red-50">Cerrar sesión</button>
                        </form>
                    </div>
                </div>

                <button type="button" class="rounded-lg p-2 hover:bg-white/10 md:hidden" x-on:click="open = !open" :aria-expanded="open" aria-label="Abrir menú">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
                </div>
            @else
                <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                    <a href="{{ route('clubs.index') }}" class="hidden rounded-lg px-3 py-2 text-sm font-medium text-slate-200 hover:text-white sm:inline">Clubes</a>
                    <a href="{{ route('tournaments.index') }}" class="hidden rounded-lg px-3 py-2 text-sm font-medium text-slate-200 hover:text-white sm:inline">Torneos</a>
                    <a href="{{ route('login') }}" class="whitespace-nowrap rounded-lg px-2 py-2 text-sm font-medium text-slate-200 hover:text-white sm:px-3">Ingresar</a>
                    <a href="{{ route('register') }}" class="btn-primary whitespace-nowrap px-3 sm:px-4">Crear cuenta</a>
                </div>
            @endauth
        </div>

        @auth
            <nav x-cloak x-show="open" x-transition class="space-y-1 border-t border-white/10 px-4 py-3 md:hidden" aria-label="Principal (móvil)">
                <a href="{{ route('clubs.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10">Clubes</a>
                <a href="{{ route('dashboard') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10">Panel</a>
                <a href="{{ route('tournaments.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10">Torneos</a>
                <a href="{{ route('reservations.mine') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10">Mis reservas</a>
                <a href="{{ route('tournaments.mine') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10">Mis torneos</a>
                <a href="{{ route('notifications') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10">Avisos y preferencias</a>
                <a href="{{ route('profile') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10">Mi perfil</a>
                @can('access-platform-admin')
                    <a href="{{ route('platform.dashboard') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10">Administración</a>
                @endcan
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="block w-full rounded-lg px-3 py-2 text-left text-red-300 hover:bg-white/10">Cerrar sesión</button>
                </form>
            </nav>
        @endauth
    </header>

    <main class="flex-1">
        {{ $slot ?? '' }}
        @yield('content')
    </main>

    <x-footer />
    <x-toast />
    @livewireScripts
</body>
</html>
