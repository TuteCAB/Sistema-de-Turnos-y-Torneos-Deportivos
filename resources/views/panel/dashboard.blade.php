@extends('layouts.app')

@section('title', 'Mi panel')

@section('content')
    <div class="bg-navy-900">
        <div class="mx-auto max-w-7xl px-4 pb-20 pt-10 sm:px-6">
            <p class="text-sm text-slate-400">Hola,</p>
            <h1 class="text-4xl font-bold uppercase text-white sm:text-5xl">{{ $user->first_name }}</h1>
        </div>
    </div>

    <div class="mx-auto -mt-12 max-w-7xl space-y-6 px-4 pb-16 sm:px-6">
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="card">
                <p class="text-sm text-slate-500">Perfil completo</p>
                <p class="mt-1 text-3xl font-bold text-navy-800">{{ $completion }}/4</p>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full rounded-full bg-volt-500" style="width: {{ $completion * 25 }}%"></div>
                </div>
            </div>
            <div class="card">
                <p class="text-sm text-slate-500">Disciplinas favoritas</p>
                <p class="mt-1 text-3xl font-bold text-navy-800">{{ $profiles->count() }}</p>
            </div>
            <div class="card">
                <p class="text-sm text-slate-500">Clubes donde participás</p>
                <p class="mt-1 text-3xl font-bold text-navy-800">{{ $clubs->count() }}</p>
            </div>
        </div>

        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-2xl font-bold uppercase text-navy-800">Próximos turnos</h2>
                <a href="{{ route('reservations.mine') }}" class="text-sm font-semibold text-volt-600 hover:underline">Ver todas mis reservas</a>
            </div>
            @if ($nextReservations->isEmpty())
                <p class="mt-3 text-slate-600">No tenés turnos reservados.</p>
                <a href="{{ route('clubs.index') }}" class="btn-primary mt-4">Reservar un turno</a>
            @else
                <ul class="mt-4 grid gap-3 sm:grid-cols-3">
                    @foreach ($nextReservations as $r)
                        <li class="rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                            <p class="text-sm font-semibold uppercase text-volt-600">{{ $r->starts_at->translatedFormat('D j M') }} · {{ $r->starts_at->format('H:i') }}</p>
                            <p class="font-semibold text-navy-800">{{ $r->facility->name }}</p>
                            <p class="text-sm text-slate-500">{{ $r->club->name }}</p>
                            <span class="badge mt-2 {{ $r->status->badgeClasses() }}">{{ $r->isAwaitingClub() ? 'Esperando al club' : $r->status->label() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-2xl font-bold uppercase text-navy-800">Mis clubes</h2>
                <a href="{{ route('clubs.request') }}" class="btn-ghost">Registrar mi club</a>
            </div>
            @if ($clubs->isEmpty())
                <p class="mt-3 text-slate-600">No administrás ni trabajás en ningún club. Si tenés un complejo deportivo, registralo para gestionar sus canchas.</p>
            @else
                <ul class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($clubs as $item)
                        <li>
                            <a href="{{ route('club.overview', $item['club']) }}" class="block rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200 hover:ring-volt-400">
                                <p class="font-semibold text-navy-800">{{ $item['club']->name }}</p>
                                <p class="text-sm text-slate-500">{{ $item['role']?->label() ?? 'Miembro' }}</p>
                                <span class="badge mt-2 {{ $item['club']->status->badgeClasses() }}">{{ $item['club']->status->label() }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="grid gap-6 lg:grid-cols-3">
            <section class="card lg:col-span-2">
                <h2 class="text-2xl font-bold uppercase text-navy-800">Mis disciplinas</h2>
                @if ($profiles->isEmpty())
                    <p class="mt-3 text-slate-600">Todavía no elegiste disciplinas. Sumalas para que te recomendemos clubes y torneos.</p>
                    <a href="{{ route('profile') }}#disciplinas" class="btn-primary mt-4">Elegir disciplinas</a>
                @else
                    <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($profiles as $p)
                            <li class="flex items-start gap-3 rounded-xl bg-slate-50 p-4">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-navy-800 text-white">
                                    <x-sport-icon :slug="$p->sport->slug" class="h-6 w-6" />
                                </span>
                                <div>
                                    <p class="font-semibold text-navy-800">{{ $p->sport->name }}</p>
                                    @php($labels = collect($p->sport->profileFields())->pluck('label', 'key'))
                                    <p class="text-sm text-slate-500">
                                        {{ collect($p->attributes ?? [])->map(fn ($v, $k) => ($labels[$k] ?? $k).': '.$v)->join(' · ') ?: 'Sin datos adicionales' }}
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card">
                <h2 class="text-2xl font-bold uppercase text-navy-800">Accesos rápidos</h2>
                <a href="{{ route('clubs.index') }}" class="btn-primary mt-3 w-full">Explorar clubes</a>
                <a href="{{ route('reservations.mine') }}" class="btn-ghost mt-2 w-full">Mis reservas</a>
                <a href="{{ route('tournaments.mine') }}" class="btn-ghost mt-2 w-full">
                    Mis torneos
                    @if ($pendingInvitations) <span class="rounded-full bg-volt-500 px-2 text-xs text-white">{{ $pendingInvitations }} invitación{{ $pendingInvitations > 1 ? 'es' : '' }}</span> @endif
                </a>
                <a href="{{ route('notifications') }}" class="btn-ghost mt-2 w-full">Avisos y preferencias</a>
                @can('access-platform-admin')
                    <a href="{{ route('platform.dashboard') }}" class="btn-dark mt-6 w-full">Administración de la plataforma</a>
                @endcan
            </section>
        </div>
    </div>
@endsection
