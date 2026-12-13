@extends('layouts.app')

@section('title', 'Torneos')

@section('content')
    <div class="bg-navy-900">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
            <h1 class="text-5xl font-bold uppercase text-white">Torneos</h1>
            <p class="mt-2 text-slate-300">Inscribite, seguí el fixture y mirá los resultados.</p>
            <form method="GET" action="{{ route('tournaments.index') }}" class="mt-6 grid gap-3 rounded-2xl bg-white/5 p-3 ring-1 ring-white/10 sm:grid-cols-[1fr_1fr_auto]">
                <label class="sr-only" for="deporte">Disciplina</label>
                <select id="deporte" name="deporte" class="field-input">
                    <option value="">Todas las disciplinas</option>
                    @foreach ($sports as $s) <option value="{{ $s->slug }}" @selected($filters['deporte'] === $s->slug)>{{ $s->name }}</option> @endforeach
                </select>
                <label class="sr-only" for="estado">Estado</label>
                <select id="estado" name="estado" class="field-input">
                    <option value="">Todos</option>
                    <option value="abiertos" @selected($filters['estado'] === 'abiertos')>Inscripción abierta</option>
                    <option value="proximos" @selected($filters['estado'] === 'proximos')>Próximos</option>
                    <option value="en_curso" @selected($filters['estado'] === 'en_curso')>En curso</option>
                    <option value="finalizados" @selected($filters['estado'] === 'finalizados')>Finalizados</option>
                </select>
                <button type="submit" class="btn-primary">Filtrar</button>
            </form>
        </div>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
        @if ($tournaments->isEmpty())
            <div class="card text-center text-slate-600">No hay torneos para mostrar con esos filtros.</div>
        @else
            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($tournaments as $t)
                    <a href="{{ route('tournaments.show', $t) }}" class="card group flex flex-col transition hover:ring-volt-400">
                        <div class="flex items-center justify-between gap-2">
                            <span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span>
                            <x-sport-icon :slug="$t->sport->slug" class="h-6 w-6 text-navy-700" />
                        </div>
                        <h2 class="mt-3 text-2xl font-bold uppercase leading-tight text-navy-800 group-hover:text-volt-600">{{ $t->name }}</h2>
                        <p class="text-sm text-slate-500">{{ $t->club->name }} · {{ $t->club->city }}</p>
                        <p class="mt-3 text-sm text-slate-700">{{ $t->starts_on->translatedFormat('j M') }} – {{ $t->ends_on->translatedFormat('j M Y') }}</p>
                        <p class="text-sm text-slate-500">{{ $t->sport->name }} · {{ $t->participant_type->label() }} · {{ $t->categories->pluck('name')->join(', ') }}</p>
                        @if ($t->registrationIsOpen())
                            <p class="mt-auto pt-4 text-sm font-semibold text-emerald-700">Inscripción hasta {{ $t->registration_deadline->format('d/m H:i') }}</p>
                        @endif
                    </a>
                @endforeach
            </div>
            <div class="mt-8">{{ $tournaments->links() }}</div>
        @endif
    </div>
@endsection
