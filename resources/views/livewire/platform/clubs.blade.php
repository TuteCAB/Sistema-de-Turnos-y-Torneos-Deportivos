<div class="mx-auto max-w-7xl space-y-6 px-4 py-10 sm:px-6">
    <div>
        <a href="{{ route('platform.dashboard') }}" class="text-sm font-medium text-volt-600 hover:underline">← Plataforma</a>
        <h1 class="mt-1 text-4xl font-bold uppercase text-navy-800">Clubes</h1>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex flex-wrap gap-1 rounded-lg bg-white p-1 ring-1 ring-slate-200">
            @foreach (['pending' => 'Pendientes', 'active' => 'Activos', 'suspended' => 'Suspendidos', 'all' => 'Todos'] as $value => $label)
                <button type="button" wire:click="$set('status', '{{ $value }}')"
                        @class(['rounded-md px-3 py-1.5 text-sm font-semibold', 'bg-navy-800 text-white' => $status === $value, 'text-slate-600 hover:bg-slate-100' => $status !== $value])>
                    {{ $label }}
                    @if ($value !== 'all') <span class="ml-1 text-xs opacity-70">{{ $counts[$value] ?? 0 }}</span> @endif
                </button>
            @endforeach
        </div>
        <label class="sr-only" for="club-search">Buscar</label>
        <input id="club-search" type="search" wire:model.live.debounce.400ms="search" placeholder="Buscar por nombre o ciudad" class="field-input sm:max-w-xs">
    </div>

    <div class="space-y-3">
        @forelse ($clubs as $club)
            <article wire:key="club-{{ $club->id }}" class="card flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-xl font-bold uppercase text-navy-800">{{ $club->name }}</h2>
                        <span class="badge {{ $club->status->badgeClasses() }}">{{ $club->status->label() }}</span>
                    </div>
                    <p class="text-sm text-slate-600">{{ $club->address }}, {{ $club->city }}, {{ $club->province }}</p>
                    <p class="mt-1 text-sm text-slate-500">
                        Solicitado por {{ $club->creator?->name }} ({{ $club->creator?->email }}) · {{ $club->created_at->format('d/m/Y') }}
                        · {{ $club->facilities_count }} instalaciones · {{ $club->sports->pluck('name')->join(', ') }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('club.overview', $club) }}" class="btn-ghost">Ver panel</a>
                    @if ($club->status !== \App\Enums\ClubStatus::Active)
                        <button type="button" class="btn-primary" wire:click="setStatus({{ $club->id }}, 'active')">
                            {{ $club->status === \App\Enums\ClubStatus::Pending ? 'Aprobar' : 'Reactivar' }}
                        </button>
                    @endif
                    @if ($club->status !== \App\Enums\ClubStatus::Suspended)
                        <button type="button" class="btn-danger" wire:click="setStatus({{ $club->id }}, 'suspended')"
                                wire:confirm="¿Suspender «{{ $club->name }}»? Sus miembros no podrán usar el panel y dejará de aparecer en el buscador.">
                            {{ $club->status === \App\Enums\ClubStatus::Pending ? 'Rechazar' : 'Suspender' }}
                        </button>
                    @endif
                </div>
            </article>
        @empty
            <p class="card text-center text-slate-500">No hay clubes en este estado.</p>
        @endforelse
    </div>

    {{ $clubs->links() }}
</div>
