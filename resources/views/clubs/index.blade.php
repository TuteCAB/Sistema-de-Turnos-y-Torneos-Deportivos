@extends('layouts.app')

@section('title', 'Clubes')

@section('content')
    <div class="bg-navy-900">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
            <h1 class="text-5xl font-bold uppercase text-white">Clubes</h1>
            <p class="mt-2 text-slate-300">Encontrá dónde jugar según disciplina y ciudad.</p>

            <form method="GET" action="{{ route('clubs.index') }}" class="mt-6 grid gap-3 rounded-2xl bg-white/5 p-3 ring-1 ring-white/10 sm:grid-cols-[1fr_12rem_12rem_auto]">
                <label class="sr-only" for="q">Nombre del club</label>
                <input id="q" name="q" value="{{ $filters['q'] }}" placeholder="Nombre del club" maxlength="100" class="field-input">
                <label class="sr-only" for="ciudad">Ciudad</label>
                <select id="ciudad" name="ciudad" class="field-input">
                    <option value="">Todas las ciudades</option>
                    @foreach ($cities as $city)
                        <option value="{{ $city }}" @selected($filters['ciudad'] === $city)>{{ $city }}</option>
                    @endforeach
                </select>
                <label class="sr-only" for="deporte">Disciplina</label>
                <select id="deporte" name="deporte" class="field-input">
                    <option value="">Todas las disciplinas</option>
                    @foreach ($sports as $sport)
                        <option value="{{ $sport->slug }}" @selected($filters['deporte'] === $sport->slug)>{{ $sport->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-primary">Buscar</button>
            </form>
        </div>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
        @if ($clubs->isEmpty())
            <div class="card text-center">
                <p class="text-slate-600">No encontramos clubes con esos filtros.</p>
                @if (array_filter($filters))
                    <a href="{{ route('clubs.index') }}" class="mt-3 inline-block text-sm font-semibold text-volt-600 hover:underline">Ver todos los clubes</a>
                @endif
            </div>
        @else
            <p class="mb-4 text-sm text-slate-500">{{ $clubs->total() }} {{ $clubs->total() === 1 ? 'club' : 'clubes' }}</p>
            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($clubs as $club)
                    <a href="{{ route('clubs.show', $club) }}" class="card group block transition hover:ring-volt-400">
                        <h2 class="text-2xl font-bold uppercase text-navy-800 group-hover:text-volt-600">{{ $club->name }}</h2>
                        <p class="text-sm text-slate-500">{{ $club->city }}, {{ $club->province }}</p>
                        <div class="mt-3 flex flex-wrap gap-1.5">
                            @foreach ($club->sports as $sport)
                                <span class="badge bg-navy-50 text-navy-700">{{ $sport->name }}</span>
                            @endforeach
                        </div>
                        <p class="mt-4 text-sm text-slate-600">{{ $club->facilities_count }} {{ $club->facilities_count === 1 ? 'instalación disponible' : 'instalaciones disponibles' }}</p>
                    </a>
                @endforeach
            </div>
            <div class="mt-8">{{ $clubs->links() }}</div>
        @endif
    </div>
@endsection
