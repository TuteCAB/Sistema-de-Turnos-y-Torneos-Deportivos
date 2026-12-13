@extends('layouts.app')

@section('title', $tournament->name)

@section('content')
    <div class="court-lines bg-navy-900 text-white">
        <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6">
            <a href="{{ route('tournaments.index') }}" class="text-sm font-medium text-volt-300 hover:underline">← Torneos</a>
            @unless ($tournament->status->isPublic())
                <p class="mt-3 inline-block rounded-lg bg-amber-100 px-3 py-1 text-sm font-semibold text-amber-900">Vista previa: el torneo está en borrador.</p>
            @endunless
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <span class="badge {{ $tournament->status->badgeClasses() }}">{{ $tournament->status->label() }}</span>
                <span class="text-sm text-slate-300">{{ $tournament->sport->name }} · {{ $tournament->participant_type->label() }} · {{ $tournament->format->label() }}</span>
            </div>
            <h1 class="mt-2 text-5xl font-bold uppercase sm:text-6xl">{{ $tournament->name }}</h1>
            <p class="mt-2 text-slate-300">
                <a href="{{ route('clubs.show', $tournament->club) }}" class="hover:underline">{{ $tournament->club->name }}</a>
                · {{ $tournament->location }} · {{ $tournament->starts_on->translatedFormat('j \d\e F') }} al {{ $tournament->ends_on->translatedFormat('j \d\e F Y') }}
            </p>
            @if ($tournament->registrationIsOpen())
                <a href="{{ route('tournaments.register', $tournament) }}" class="btn-primary mt-6 px-6 py-3 text-base">Inscribirme</a>
                <p class="mt-2 text-sm text-slate-400">Cierre: {{ $tournament->registration_deadline->translatedFormat('l j \d\e F, H:i') }} h</p>
            @endif
        </div>
    </div>

    <div class="mx-auto max-w-7xl space-y-8 px-4 py-10 sm:px-6">
        @if ($tournament->categories->count() > 1)
            <nav class="flex flex-wrap gap-2" aria-label="Categorías">
                @foreach ($tournament->categories as $c)
                    <a href="{{ route('tournaments.show', ['tournament' => $tournament, 'categoria' => $c->id]) }}"
                       @class(['rounded-full px-4 py-1.5 text-sm font-semibold ring-1', 'bg-navy-800 text-white ring-navy-800' => $category?->id === $c->id, 'bg-white text-slate-700 ring-slate-200' => $category?->id !== $c->id])>{{ $c->name }}</a>
                @endforeach
            </nav>
        @endif

        @if ($champion)
            <div class="flex items-center gap-4 rounded-2xl bg-gradient-to-r from-amber-100 to-amber-50 p-6 ring-1 ring-amber-200">
                <span class="text-4xl" aria-hidden="true">🏆</span>
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wider text-amber-800">Campeón · {{ $category->name }}</p>
                    <p class="text-3xl font-bold uppercase text-navy-800" style="font-family: var(--font-display)">{{ $champion->displayName() }}</p>
                </div>
            </div>
        @endif

        <div class="grid gap-8 lg:grid-cols-[1fr_20rem]">
            <div class="min-w-0 space-y-8">
                @if ($stages->isEmpty())
                    <section class="card">
                        <h2 class="text-2xl font-bold uppercase text-navy-800">Fixture</h2>
                        <p class="mt-2 text-slate-600">El fixture se publica cuando cierre la inscripción.</p>
                    </section>
                @endif

                @if ($upcoming->isNotEmpty())
                    <section>
                        <h2 class="mb-3 text-2xl font-bold uppercase text-navy-800">Próximos partidos</h2>
                        <div class="grid gap-2 md:grid-cols-2">
                            @foreach ($upcoming as $m) <x-match-card :match="$m" /> @endforeach
                        </div>
                    </section>
                @endif

                @foreach ($stages as $stage)
                    <section class="space-y-4">
                        <h2 class="text-2xl font-bold uppercase text-navy-800">{{ $stage->name }}</h2>
                        @if (! $stage->isKnockout())
                            @foreach ($stage->groups as $group)
                                <div class="space-y-3">
                                    @if ($stage->groups->count() > 1) <h3 class="text-lg font-bold uppercase text-navy-800">Grupo {{ $group->name }}</h3> @endif
                                    <x-standings-table :rows="$stage->standings->where('group_id', $group->id)" :scoring="$tournament->sport->scoring_type"
                                                       :qualifiers="$stage->type === 'group' ? $tournament->setting('qualifiers_per_group') : 0" />
                                    <details class="text-sm">
                                        <summary class="cursor-pointer font-semibold text-volt-600">Partidos y resultados</summary>
                                        <div class="mt-3 space-y-3">
                                            @foreach ($stage->matches->where('group_id', $group->id)->groupBy('round') as $round => $matches)
                                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Fecha {{ $round }}</p>
                                                <div class="grid gap-2 md:grid-cols-2">
                                                    @foreach ($matches as $m) <x-match-card :match="$m" /> @endforeach
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                </div>
                            @endforeach
                        @else
                            <div class="flex gap-4 overflow-x-auto pb-2">
                                @foreach ($stage->matches->groupBy('round') as $round => $matches)
                                    <div class="w-72 shrink-0 space-y-2">
                                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $matches->first()->round_name }}</p>
                                        @foreach ($matches as $m) <x-match-card :match="$m" /> @endforeach
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </section>
                @endforeach
            </div>

            <aside class="space-y-4">
                @if ($category)
                    <div class="card">
                        <h2 class="text-xl font-bold uppercase text-navy-800">{{ $category->name }}</h2>
                        <p class="text-sm text-slate-600">{{ $category->usedSpots() }} de {{ $category->max_participants }} lugares ocupados.</p>
                        @if ($category->requirements) <p class="mt-1 text-sm text-slate-500">{{ $category->requirements }}</p> @endif
                        @if ($participants->isNotEmpty())
                            <h3 class="mt-4 text-sm font-semibold uppercase tracking-wider text-slate-500">Participantes confirmados</h3>
                            <ul class="mt-2 space-y-1 text-sm text-slate-700">
                                @foreach ($participants as $p) <li>{{ $p->displayName() }}</li> @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
                <div class="card">
                    <h2 class="text-xl font-bold uppercase text-navy-800">Información</h2>
                    @if ($tournament->registration_fee)
                        <p class="mt-2 text-sm text-slate-600">Inscripción: $ {{ number_format($tournament->registration_fee, 0, ',', '.') }} (informativo).</p>
                    @endif
                    @if ($tournament->description) <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $tournament->description }}</p> @endif
                    @if ($tournament->format !== \App\Enums\TournamentFormat::Knockout)
                        <p class="mt-3 text-xs text-slate-500">
                            Puntos: {{ $tournament->setting('points_win') }} por victoria, {{ $tournament->setting('points_draw') }} por empate, {{ $tournament->setting('points_loss') }} por derrota.
                            Desempate: {{ collect($tournament->setting('tiebreakers'))->map(fn ($k) => mb_strtolower(\App\Models\Tournament::TIEBREAKERS[$k] ?? $k))->join(', ') }}.
                        </p>
                    @endif
                </div>
                @if ($tournament->rules)
                    <details class="card">
                        <summary class="cursor-pointer text-xl font-bold uppercase text-navy-800">Reglamento</summary>
                        <p class="mt-3 whitespace-pre-line text-sm text-slate-600">{{ $tournament->rules }}</p>
                    </details>
                @endif
            </aside>
        </div>
    </div>
@endsection
