@props(['club', 'title' => null])

@php
    $user = auth()->user();
    $tabs = collect([
        ['route' => 'club.overview', 'label' => 'Resumen', 'show' => true],
        ['route' => 'club.reservations', 'label' => 'Reservas', 'show' => $user->can('manageReservations', $club)],
        ['route' => 'club.stats', 'label' => 'Estadísticas', 'show' => $user->can('viewReports', $club)],
        ['route' => 'club.tournaments', 'label' => 'Torneos', 'show' => $user->can('manageTournaments', $club)],
        ['route' => 'club.facilities', 'label' => 'Instalaciones', 'show' => true],
        ['route' => 'club.members', 'label' => 'Miembros', 'show' => $user->can('manageMembers', $club)],
        ['route' => 'club.settings', 'label' => 'Configuración', 'show' => $user->can('update', $club)],
    ])->where('show', true);
@endphp

<div class="bg-navy-900 text-white">
    <div class="mx-auto max-w-7xl px-4 pt-8 sm:px-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-volt-300">Panel del club</p>
                <h1 class="mt-1 text-4xl font-bold uppercase leading-none sm:text-5xl">{{ $club->name }}</h1>
                <p class="mt-2 text-sm text-slate-400">{{ $club->address }}, {{ $club->city }}, {{ $club->province }}</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="badge {{ $club->status->badgeClasses() }}">{{ $club->status->label() }}</span>
                @if ($club->isActive())
                    <a href="{{ route('clubs.show', $club) }}" class="btn px-3 py-1.5 text-xs text-white ring-1 ring-white/30 hover:bg-white/10">Ver página pública</a>
                @endif
            </div>
        </div>

        <nav class="-mb-px mt-6 flex gap-1 overflow-x-auto" aria-label="Secciones del club">
            @foreach ($tabs as $tab)
                @php($active = request()->routeIs($tab['route']) || request()->routeIs($tab['route'].'.*'))
                <a href="{{ route($tab['route'], $club) }}" wire:navigate
                   @class(['whitespace-nowrap rounded-t-lg px-4 py-2.5 text-sm font-semibold',
                           'bg-slate-50 text-navy-800' => $active,
                           'text-slate-300 hover:bg-white/5 hover:text-white' => ! $active])>{{ $tab['label'] }}</a>
            @endforeach
        </nav>
    </div>
</div>

@if ($club->status === \App\Enums\ClubStatus::Pending)
    <div class="border-b border-amber-200 bg-amber-50">
        <p class="mx-auto max-w-7xl px-4 py-3 text-sm text-amber-900 sm:px-6">
            Tu club está <strong>pendiente de aprobación</strong>. Ya podés cargar instalaciones y horarios; el club aparecerá en el buscador cuando la plataforma lo apruebe.
        </p>
    </div>
@endif
