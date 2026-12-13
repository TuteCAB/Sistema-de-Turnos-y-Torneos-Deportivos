<div>
    <x-club-header :club="$club" />

    <form wire:submit="save" class="mx-auto max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <div>
            <a href="{{ route('club.tournaments', $club) }}" wire:navigate class="text-sm font-medium text-volt-600 hover:underline">← Torneos</a>
            <h2 class="mt-1 text-3xl font-bold uppercase text-navy-800">{{ $tournamentId ? 'Editar torneo' : 'Nuevo torneo' }}</h2>
        </div>

        <section class="card space-y-5">
            <h3 class="text-xl font-bold uppercase text-navy-800">Datos generales</h3>
            <x-input name="name" label="Nombre" model="form.name" required maxlength="140" placeholder="Torneo de Verano 2027" />
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="f-sport" class="field-label">Disciplina</label>
                    <select id="f-sport" wire:model="form.sport_id" class="field-input" @disabled($hasRegistrations)>
                        @foreach ($sports as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach
                    </select>
                    @error('form.sport_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <x-input name="location" label="Lugar" model="form.location" maxlength="190" />
                <x-input name="starts_on" label="Fecha de inicio" type="date" model="form.starts_on" required />
                <x-input name="ends_on" label="Fecha de finalización" type="date" model="form.ends_on" required />
                <x-input name="deadline" label="Cierre de inscripción" type="datetime-local" model="form.registration_deadline" error-key="form.registration_deadline" required />
                <x-input name="fee" label="Precio de inscripción ($, informativo)" type="number" model="form.registration_fee" error-key="form.registration_fee" min="0" step="0.01" />
            </div>
            <div>
                <label for="f-desc" class="field-label">Descripción</label>
                <textarea id="f-desc" wire:model="form.description" rows="3" maxlength="3000" class="field-input"></textarea>
            </div>
            <div>
                <label for="f-rules" class="field-label">Reglamento</label>
                <textarea id="f-rules" wire:model="form.rules" rows="4" maxlength="5000" class="field-input"></textarea>
            </div>
        </section>

        <section class="card space-y-5">
            <h3 class="text-xl font-bold uppercase text-navy-800">Modalidad y formato</h3>
            <div class="grid gap-5 sm:grid-cols-3">
                <div>
                    <label for="f-type" class="field-label">Modalidad</label>
                    <select id="f-type" wire:model.live="form.participant_type" class="field-input" @disabled($hasRegistrations)>
                        @foreach (\App\Enums\ParticipantType::cases() as $type) <option value="{{ $type->value }}">{{ $type->label() }}</option> @endforeach
                    </select>
                </div>
                <x-input name="team_size" label="Integrantes" type="number" model="form.team_size" error-key="form.team_size" min="1" max="30"
                         :readonly="$form['participant_type'] !== 'team' || $hasRegistrations" />
                <div>
                    <label for="f-format" class="field-label">Formato</label>
                    <select id="f-format" wire:model.live="form.format" class="field-input">
                        @foreach (\App\Enums\TournamentFormat::cases() as $format) <option value="{{ $format->value }}">{{ $format->label() }}</option> @endforeach
                    </select>
                    @error('form.format') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            @if ($form['format'] === 'groups_knockout')
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-input name="groups" label="Cantidad de grupos" type="number" model="form.settings.groups_count" error-key="form.settings.groups_count" min="1" max="16" />
                    <x-input name="qualifiers" label="Clasifican por grupo" type="number" model="form.settings.qualifiers_per_group" error-key="form.settings.qualifiers_per_group" min="1" max="8" />
                </div>
            @endif

            @if ($form['format'] !== 'knockout')
                <div class="grid gap-5 sm:grid-cols-3">
                    <x-input name="pw" label="Puntos por victoria" type="number" model="form.settings.points_win" error-key="form.settings.points_win" min="0" max="10" />
                    <x-input name="pd" label="Puntos por empate" type="number" model="form.settings.points_draw" error-key="form.settings.points_draw" min="0" max="10" />
                    <x-input name="pl" label="Puntos por derrota" type="number" model="form.settings.points_loss" error-key="form.settings.points_loss" min="0" max="10" />
                </div>
                <div>
                    <p class="field-label">Criterios de desempate (en orden)</p>
                    <ol class="space-y-1.5">
                        @foreach ($form['settings']['tiebreakers'] as $i => $key)
                            <li class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200">
                                <span><span class="mr-2 font-bold text-volt-600">{{ $i + 1 }}.</span>{{ \App\Models\Tournament::TIEBREAKERS[$key] ?? $key }}</span>
                                <span class="flex gap-1">
                                    <button type="button" wire:click="moveTiebreaker({{ $i }}, -1)" class="rounded px-2 hover:bg-slate-200" aria-label="Subir">↑</button>
                                    <button type="button" wire:click="moveTiebreaker({{ $i }}, 1)" class="rounded px-2 hover:bg-slate-200" aria-label="Bajar">↓</button>
                                    <button type="button" wire:click="toggleTiebreaker('{{ $key }}')" class="rounded px-2 text-red-600 hover:bg-red-50" aria-label="Quitar">✕</button>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach (\App\Models\Tournament::TIEBREAKERS as $key => $label)
                            @unless (in_array($key, $form['settings']['tiebreakers'], true))
                                <button type="button" wire:click="toggleTiebreaker('{{ $key }}')" class="rounded-full px-3 py-1 text-xs font-semibold text-volt-700 ring-1 ring-volt-300 hover:bg-volt-50">+ {{ $label }}</button>
                            @endunless
                        @endforeach
                    </div>
                    @error('form.settings.tiebreakers') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            @endif
        </section>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $tournamentId ? 'Guardar cambios' : 'Crear torneo' }}</button>
        </div>
    </form>
</div>
