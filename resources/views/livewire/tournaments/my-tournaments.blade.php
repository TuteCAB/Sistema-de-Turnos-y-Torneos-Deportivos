<div class="mx-auto max-w-4xl space-y-8 px-4 py-10 sm:px-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-4xl font-bold uppercase text-navy-800">Mis torneos</h1>
        <a href="{{ route('tournaments.index') }}" class="btn-primary">Buscar torneos</a>
    </div>

    @if ($invitations->isNotEmpty())
        <section class="space-y-3">
            <h2 class="text-xl font-bold uppercase text-navy-800">Invitaciones</h2>
            @error('invitations') <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $message }}</div> @enderror
            @foreach ($invitations as $inv)
                <article wire:key="inv-{{ $inv->id }}" class="card flex flex-wrap items-center justify-between gap-4 ring-2 ring-volt-300">
                    <div>
                        <p class="font-semibold text-navy-800">{{ $inv->team->captain->name }} te invitó a jugar</p>
                        <p class="text-sm text-slate-600">{{ $inv->registration->tournament->name }} · {{ $inv->registration->category->name }} · {{ $inv->registration->tournament->club->name }}</p>
                        <p class="text-sm text-slate-500">Equipo: {{ $inv->team->members->map(fn ($m) => $m->user->name)->join(', ') }}</p>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" wire:click="respond({{ $inv->id }}, false)" wire:confirm="Si rechazás, la inscripción se cancela. ¿Continuar?" class="btn-ghost">Rechazar</button>
                        <button type="button" wire:click="respond({{ $inv->id }}, true)" class="btn-primary">Aceptar</button>
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    <section class="space-y-3">
        <h2 class="text-xl font-bold uppercase text-navy-800">Inscripciones</h2>
        @error('registrations') <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $message }}</div> @enderror
        @forelse ($registrations as $r)
            <article wire:key="reg-{{ $r->id }}" class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <a href="{{ route('tournaments.show', ['tournament' => $r->tournament, 'categoria' => $r->tournament_category_id]) }}" class="text-lg font-bold text-navy-800 hover:underline">{{ $r->tournament->name }}</a>
                        <p class="text-sm text-slate-600">{{ $r->category->name }} · {{ $r->tournament->sport->name }} · {{ $r->tournament->club->name }}</p>
                        <p class="text-sm text-slate-500">{{ $r->displayName() }}
                            @if ($r->team->members->count() > 1)
                                — @foreach ($r->team->members as $m) {{ $m->user->first_name }} <span class="text-xs">({{ ['accepted' => '✓', 'pending' => 'pendiente', 'declined' => 'rechazó'][$m->status] }})</span>@if (! $loop->last), @endif @endforeach
                            @endif
                        </p>
                        @if ($r->notes) <p class="mt-1 text-xs text-slate-500">{{ $r->notes }}</p> @endif
                    </div>
                    <div class="text-right">
                        <span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>
                        <p class="mt-1 text-xs text-slate-500">Torneo: {{ $r->tournament->status->label() }}</p>
                        @if (in_array($r->status->value, \App\Enums\RegistrationStatus::ACTIVE, true) && $r->team->captain_user_id === auth()->id() && $r->tournament->registrationIsOpen() && $r->category->fixture_status === 'none')
                            <button type="button" wire:click="cancel({{ $r->id }})" wire:confirm="¿Cancelar la inscripción?" class="mt-2 text-sm font-semibold text-red-600 hover:underline">Cancelar inscripción</button>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="card text-slate-600">Todavía no te inscribiste en ningún torneo.</div>
        @endforelse
    </section>
</div>
