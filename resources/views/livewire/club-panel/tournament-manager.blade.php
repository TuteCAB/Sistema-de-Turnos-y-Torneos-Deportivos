<div>
    <x-club-header :club="$club" />

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6">
        {{-- Encabezado del torneo --}}
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('club.tournaments', $club) }}" wire:navigate class="text-sm font-medium text-volt-600 hover:underline">← Torneos</a>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    <h2 class="text-3xl font-bold uppercase text-navy-800">{{ $tournament->name }}</h2>
                    <span class="badge {{ $tournament->status->badgeClasses() }}">{{ $tournament->status->label() }}</span>
                </div>
                <p class="text-sm text-slate-500">
                    {{ $tournament->sport->name }} · {{ $tournament->format->label() }} · {{ $tournament->participant_type->label() }}
                    · Inscripción hasta {{ $tournament->registration_deadline->format('d/m H:i') }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('club.tournaments.edit', [$club, $tournament]) }}" wire:navigate class="btn-ghost">Editar datos</a>
                @if ($tournament->status->isPublic())
                    <a href="{{ route('tournaments.show', $tournament) }}" class="btn-ghost">Ver página pública</a>
                @endif
                @foreach ($tournament->status->next() as $next)
                    <button type="button" wire:click="changeStatus('{{ $next->value }}')"
                            @if ($next === \App\Enums\TournamentStatus::Cancelled) wire:confirm="¿Cancelar el torneo? Se liberan las canchas reservadas." @endif
                            @class(['btn', 'btn-danger' => $next === \App\Enums\TournamentStatus::Cancelled, 'btn-primary' => $next !== \App\Enums\TournamentStatus::Cancelled])>
                        {{ match ($next) {
                            \App\Enums\TournamentStatus::Upcoming => 'Publicar como próximo',
                            \App\Enums\TournamentStatus::RegistrationOpen => 'Abrir inscripción',
                            \App\Enums\TournamentStatus::RegistrationClosed => 'Cerrar inscripción',
                            \App\Enums\TournamentStatus::InProgress => 'Iniciar torneo',
                            \App\Enums\TournamentStatus::Finished => 'Finalizar',
                            \App\Enums\TournamentStatus::Cancelled => 'Cancelar torneo',
                            default => $next->label(),
                        } }}
                    </button>
                @endforeach
            </div>
        </div>
        @error('status') <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200" role="alert">{{ $message }}</div> @enderror

        {{-- Categorías --}}
        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-xl font-bold uppercase text-navy-800">Categorías</h3>
                <button type="button" wire:click="editCategory" class="btn-ghost">+ Agregar categoría</button>
            </div>
            @error('category') <p class="field-error">{{ $message }}</p> @enderror

            <div class="mt-4 flex flex-wrap gap-2">
                @forelse ($tournament->categories as $c)
                    <div wire:key="cat-{{ $c->id }}" @class(['flex items-center gap-1 rounded-xl ring-1', 'bg-navy-800 text-white ring-navy-800' => $c->id === $categoryId, 'bg-white ring-slate-200' => $c->id !== $categoryId])>
                        <button type="button" wire:click="$set('categoryId', {{ $c->id }})" class="px-4 py-2 text-left text-sm">
                            <span class="block font-semibold">{{ $c->name }}</span>
                            <span class="block text-xs opacity-75">{{ $c->usedSpots() }}/{{ $c->max_participants }} · fixture: {{ ['none' => 'sin generar', 'draft' => 'borrador', 'published' => 'publicado'][$c->fixture_status] }}</span>
                        </button>
                        <button type="button" wire:click="editCategory({{ $c->id }})" class="px-2 text-xs opacity-75 hover:opacity-100" aria-label="Editar {{ $c->name }}">✎</button>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Agregá al menos una categoría (por ejemplo "4.ª Caballeros" o "Libre").</p>
                @endforelse
            </div>

            @if ($editingCategoryId !== null)
                <form wire:submit="saveCategory" class="mt-4 grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-[1fr_8rem_1fr_auto] sm:items-end">
                    <x-input name="c_name" label="Nombre" model="categoryForm.name" error-key="categoryForm.name" maxlength="80" />
                    <x-input name="c_max" label="Cupo" type="number" model="categoryForm.max_participants" error-key="categoryForm.max_participants" min="2" max="128" />
                    <x-input name="c_req" label="Requisitos (texto)" model="categoryForm.requirements" error-key="categoryForm.requirements" maxlength="300" />
                    <div class="flex gap-2">
                        <button type="submit" class="btn-primary">Guardar</button>
                        @if ($editingCategoryId)
                            <button type="button" wire:click="deleteCategory({{ $editingCategoryId }})" wire:confirm="¿Eliminar la categoría?" class="btn-danger">Eliminar</button>
                        @endif
                        <button type="button" wire:click="$set('editingCategoryId', null)" class="btn-ghost">Cerrar</button>
                    </div>
                </form>
            @endif
        </section>

        @if ($category)
            <div class="flex gap-1 border-b border-slate-200">
                @foreach (['inscripciones' => 'Inscripciones', 'fixture' => 'Fixture y resultados'] as $key => $label)
                    <button type="button" wire:click="$set('tab', '{{ $key }}')"
                            @class(['-mb-px rounded-t-lg px-4 py-2.5 text-sm font-semibold', 'border border-b-white border-slate-200 bg-white text-navy-800' => $tab === $key, 'text-slate-500 hover:text-navy-800' => $tab !== $key])>{{ $label }}</button>
                @endforeach
            </div>

            @if ($tab === 'inscripciones')
                <section class="card p-0">
                    @error('registrations') <p class="field-error px-6 pt-4">{{ $message }}</p> @enderror
                    <ul class="divide-y divide-slate-100">
                        @forelse ($registrations as $r)
                            <li wire:key="reg-{{ $r->id }}" class="flex flex-wrap items-start justify-between gap-3 px-6 py-4">
                                <div>
                                    <p class="font-semibold text-slate-800">{{ $r->displayName() }}</p>
                                    <p class="text-sm text-slate-500">
                                        @foreach ($r->team->members as $m)
                                            {{ $m->user->name }} <span @class(['text-xs', 'text-emerald-600' => $m->status === 'accepted', 'text-amber-600' => $m->status === 'pending', 'text-red-600' => $m->status === 'declined'])>({{ ['accepted' => 'aceptó', 'pending' => 'pendiente', 'declined' => 'rechazó'][$m->status] }})</span>@if (! $loop->last) · @endif
                                        @endforeach
                                    </p>
                                    @if ($r->notes) <p class="text-xs text-slate-500">{{ $r->notes }}</p> @endif
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>
                                    @if ($r->status === \App\Enums\RegistrationStatus::Confirmed && $category->fixture_status !== 'published')
                                        <label class="text-xs text-slate-500" for="seed-{{ $r->id }}">Cabeza de serie</label>
                                        <input id="seed-{{ $r->id }}" type="number" min="1" max="128" value="{{ $r->seed }}" class="field-input w-20 py-1.5"
                                               wire:change="setSeed({{ $r->id }}, $event.target.value)">
                                    @endif
                                    @if (in_array($r->status->value, \App\Enums\RegistrationStatus::ACTIVE, true) && $category->fixture_status === 'none')
                                        <button type="button" wire:click="$set('rejectingId', {{ $r->id }})" class="text-sm font-semibold text-red-600 hover:underline">Rechazar</button>
                                    @endif
                                </div>
                                @if ($rejectingId === $r->id)
                                    <form wire:submit="reject" class="flex w-full flex-col gap-2 rounded-lg bg-red-50 p-3 sm:flex-row sm:items-start">
                                        <div class="flex-1">
                                            <input wire:model="rejectReason" placeholder="Motivo del rechazo" maxlength="300" class="field-input" aria-label="Motivo del rechazo">
                                            @error('rejectReason') <p class="field-error">{{ $message }}</p> @enderror
                                        </div>
                                        <button type="button" wire:click="$set('rejectingId', null)" class="btn-ghost">Volver</button>
                                        <button type="submit" class="btn-danger">Rechazar inscripción</button>
                                    </form>
                                @endif
                            </li>
                        @empty
                            <li class="px-6 py-10 text-center text-slate-500">Todavía no hay inscripciones en esta categoría.</li>
                        @endforelse
                    </ul>
                </section>
            @else
                {{-- Fixture --}}
                <section class="card space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="text-xl font-bold uppercase text-navy-800">Fixture · {{ $category->name }}</h3>
                            <p class="text-sm text-slate-500">
                                @switch($category->fixture_status)
                                    @case('none') Se genera con las inscripciones confirmadas una vez cerrada la inscripción. @break
                                    @case('draft') Borrador: podés programar partidos y editar los cruces de la primera ronda antes de publicar. @break
                                    @default Publicado el {{ $category->fixture_published_at?->format('d/m/Y H:i') }}. Los cambios quedan registrados.
                                @endswitch
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if ($category->fixture_status !== 'published')
                                <button type="button" wire:click="generateFixture" @if ($category->fixture_status === 'draft') wire:confirm="Se descarta el borrador actual y se genera uno nuevo. ¿Continuar?" @endif class="btn-dark">
                                    {{ $category->fixture_status === 'draft' ? 'Regenerar' : 'Generar fixture' }}
                                </button>
                            @endif
                            @if ($category->fixture_status === 'draft')
                                <button type="button" wire:click="discardFixture" wire:confirm="¿Borrar el borrador?" class="btn-ghost">Borrar borrador</button>
                                <button type="button" wire:click="publishFixture" wire:confirm="Una vez publicado, los participantes lo ven y los cambios quedan registrados. ¿Publicar?" class="btn-primary">Publicar fixture</button>
                            @endif
                            @if ($category->fixture_status === 'published' && $tournament->format === \App\Enums\TournamentFormat::GroupsKnockout && $stages->count() === 1)
                                <button type="button" wire:click="generateKnockout" class="btn-primary">Generar fase final</button>
                            @endif
                        </div>
                    </div>
                    @error('fixture') <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200" role="alert">{{ $message }}</div> @enderror
                </section>

                @foreach ($stages as $stage)
                    <section wire:key="stage-{{ $stage->id }}" class="space-y-4">
                        <h3 class="text-2xl font-bold uppercase text-navy-800">{{ $stage->name }}</h3>

                        @if (! $stage->isKnockout())
                            @foreach ($stage->groups as $group)
                                <div class="card space-y-4">
                                    @if ($stage->groups->count() > 1) <h4 class="text-lg font-bold uppercase text-navy-800">Grupo {{ $group->name }}</h4> @endif
                                    <x-standings-table :rows="$stage->standings->where('group_id', $group->id)" :scoring="$tournament->sport->scoring_type"
                                                       :qualifiers="$stage->type === 'group' ? $tournament->setting('qualifiers_per_group') : 0" />
                                    @foreach ($stage->matches->where('group_id', $group->id)->groupBy('round') as $round => $matches)
                                        <div>
                                            <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Fecha {{ $round }}</p>
                                            <div class="grid gap-2 md:grid-cols-2">
                                                @foreach ($matches as $match)
                                                    @include('livewire.club-panel.partials.manage-match', ['match' => $match])
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        @else
                            <div class="flex gap-4 overflow-x-auto pb-2">
                                @foreach ($stage->matches->groupBy('round') as $round => $matches)
                                    <div class="w-80 shrink-0 space-y-2">
                                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $matches->first()->round_name }}</p>
                                        @foreach ($matches as $match)
                                            @include('livewire.club-panel.partials.manage-match', ['match' => $match, 'canSwap' => $category->fixture_status === 'draft' && $round === 1])
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </section>
                @endforeach
            @endif
        @endif
    </div>
</div>
