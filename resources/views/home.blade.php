@extends('layouts.app')

@section('title', 'Reservas deportivas y torneos')

@section('content')
    {{-- Presentación --}}
    <section class="court-lines relative overflow-hidden bg-navy-900 text-white">
        <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 md:py-24 lg:grid-cols-[1.2fr_1fr]">
            <div>
                <p class="badge bg-volt-500/15 text-volt-300 ring-1 ring-volt-400/30">Reservas · Torneos · Resultados</p>
                <h1 class="mt-5 text-5xl font-bold uppercase leading-[0.92] sm:text-6xl lg:text-7xl">
                    Organizá tu juego.<br><span class="text-volt-400">Sin vueltas.</span>
                </h1>
                <p class="mt-6 max-w-xl text-lg text-slate-300">
                    SportPlanning conecta a deportistas con clubes: reservá canchas, inscribite en torneos y seguí fixtures, resultados y posiciones en un solo lugar.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ route('clubs.index') }}" class="btn-primary px-6 py-3 text-base">Buscar clubes</a>
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn px-6 py-3 text-base text-white ring-1 ring-white/30 hover:bg-white/10">Ir a mi panel</a>
                    @else
                        <a href="{{ route('register') }}" class="btn px-6 py-3 text-base text-white ring-1 ring-white/30 hover:bg-white/10">Crear cuenta gratis</a>
                        <a href="{{ route('login') }}" class="btn px-6 py-3 text-base text-white ring-1 ring-white/30 hover:bg-white/10">Ya tengo cuenta</a>
                    @endauth
                </div>
            </div>

            {{-- Ilustración: grilla de turnos (decorativa, no son datos reales) --}}
            <div class="hidden lg:block" aria-hidden="true">
                <div class="rotate-1 rounded-2xl bg-white/5 p-5 ring-1 ring-white/10 backdrop-blur">
                    <div class="mb-4 flex items-center justify-between text-xs uppercase tracking-widest text-slate-400">
                        <span>Cancha 1</span><span>Ilustración</span>
                    </div>
                    <div class="grid grid-cols-4 gap-2">
                        @foreach (['18:00', '19:00', '20:00', '21:00', '22:00', '23:00', '18:30', '19:30'] as $i => $time)
                            <div @class([
                                'rounded-lg px-3 py-3 text-center text-sm font-semibold',
                                'bg-volt-500 text-white' => in_array($i, [1, 6]),
                                'bg-white/10 text-slate-300 line-through decoration-slate-500' => in_array($i, [2, 4]),
                                'bg-white/5 text-slate-200 ring-1 ring-white/10' => ! in_array($i, [1, 2, 4, 6]),
                            ])>{{ $time }}</div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Disciplinas (desde la base de datos) --}}
    <section id="disciplinas" class="mx-auto max-w-7xl px-4 py-16 sm:px-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="text-4xl font-bold uppercase text-navy-800">Disciplinas</h2>
                <p class="mt-2 text-slate-600">Cada club elige qué deportes ofrece. La plataforma admite sumar nuevas disciplinas.</p>
            </div>
        </div>

        @if ($sports->isEmpty())
            <p class="mt-8 rounded-xl bg-white p-6 text-slate-500 ring-1 ring-slate-200">Todavía no hay disciplinas habilitadas.</p>
        @else
            <ul class="mt-8 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($sports as $sport)
                    <li><a href="{{ route('clubs.index', ['deporte' => $sport->slug]) }}" class="group block rounded-2xl bg-white p-5 ring-1 ring-slate-200 transition hover:-translate-y-0.5 hover:ring-volt-400">
                        <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-navy-50 text-navy-700 transition group-hover:bg-volt-500 group-hover:text-white">
                            <x-sport-icon :slug="$sport->slug" />
                        </span>
                        <p class="mt-4 text-xl font-bold uppercase text-navy-800" style="font-family: var(--font-display)">{{ $sport->name }}</p>
                    </a></li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Torneos destacados (datos reales; si no hay, la sección no se muestra) --}}
    @if ($featuredTournaments->isNotEmpty())
        <section class="mx-auto max-w-7xl px-4 pb-16 sm:px-6">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <h2 class="text-4xl font-bold uppercase text-navy-800">Torneos</h2>
                <a href="{{ route('tournaments.index') }}" class="text-sm font-semibold text-volt-600 hover:underline">Ver todos</a>
            </div>
            <div class="mt-8 grid gap-4 md:grid-cols-3">
                @foreach ($featuredTournaments as $t)
                    <a href="{{ route('tournaments.show', $t) }}" class="card group block transition hover:ring-volt-400">
                        <span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span>
                        <h3 class="mt-3 text-2xl font-bold uppercase text-navy-800 group-hover:text-volt-600">{{ $t->name }}</h3>
                        <p class="text-sm text-slate-500">{{ $t->sport->name }} · {{ $t->club->name }}</p>
                        <p class="mt-2 text-sm text-slate-700">{{ $t->starts_on->translatedFormat('j M') }} – {{ $t->ends_on->translatedFormat('j M Y') }}</p>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Beneficios --}}
    <section id="beneficios" class="bg-white py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <h2 class="text-4xl font-bold uppercase text-navy-800">Pensado para cada parte del juego</h2>
            <div class="mt-10 grid gap-6 md:grid-cols-3">
                @foreach ([
                    ['Deportistas', 'Buscá clubes, reservá turnos disponibles, inscribite en torneos con tu pareja o equipo y seguí tus resultados.'],
                    ['Clubes', 'Administrá canchas, horarios, precios y reservas desde un panel propio, con tus datos aislados de otros clubes.'],
                    ['Organizadores', 'Creá torneos por categorías, generá el fixture automáticamente y cargá resultados que actualizan las posiciones.'],
                ] as [$titleText, $text])
                    <div class="rounded-2xl border-t-4 border-volt-500 bg-slate-50 p-6">
                        <h3 class="text-2xl font-bold uppercase text-navy-800">{{ $titleText }}</h3>
                        <p class="mt-3 text-slate-600">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endsection
