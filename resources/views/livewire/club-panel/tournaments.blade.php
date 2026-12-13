<div>
    <x-club-header :club="$club" />

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-3xl font-bold uppercase text-navy-800">Torneos</h2>
            <a href="{{ route('club.tournaments.create', $club) }}" wire:navigate class="btn-primary">Nuevo torneo</a>
        </div>

        @forelse ($tournaments as $t)
            <a href="{{ route('club.tournaments.manage', [$club, $t]) }}" wire:navigate class="card flex flex-wrap items-center justify-between gap-4 transition hover:ring-volt-400">
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="text-2xl font-bold uppercase text-navy-800">{{ $t->name }}</h3>
                        <span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span>
                    </div>
                    <p class="text-sm text-slate-500">
                        {{ $t->sport->name }} · {{ $t->format->label() }} · {{ $t->participant_type->label() }} ·
                        {{ $t->starts_on->format('d/m') }} al {{ $t->ends_on->format('d/m/Y') }}
                    </p>
                </div>
                <div class="text-right text-sm text-slate-600">
                    <p>{{ $t->categories->count() }} {{ $t->categories->count() === 1 ? 'categoría' : 'categorías' }}</p>
                    <p>{{ $t->registrations_count }} inscripciones</p>
                </div>
            </a>
        @empty
            <div class="card text-center text-slate-600">Todavía no creaste torneos.</div>
        @endforelse
    </div>
</div>
