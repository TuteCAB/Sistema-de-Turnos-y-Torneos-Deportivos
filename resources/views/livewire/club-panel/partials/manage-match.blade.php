@php($canSwap = $canSwap ?? false)

<x-match-card :match="$match" wire:key="match-{{ $match->id }}">
    @unless ($match->is_bye)
        <div class="mt-2 flex flex-wrap gap-3 border-t border-slate-100 pt-2 text-xs font-semibold">
            @unless ($match->hasResult())
                <button type="button" wire:click="editSchedule({{ $match->id }})" class="text-volt-600 hover:underline">Programar</button>
            @endunless
            @if ($canRecord && $category->fixtureIsPublished() && $match->isPlayable())
                <button type="button" wire:click="editScore({{ $match->id }})" class="text-emerald-700 hover:underline">
                    {{ $match->hasResult() ? 'Corregir resultado' : 'Cargar resultado' }}
                </button>
            @endif
        </div>
    @endunless

    @if ($canSwap)
        <div class="mt-2 grid gap-1 border-t border-slate-100 pt-2">
            @foreach (['home' => 'Local', 'away' => 'Visitante'] as $slot => $label)
                <label class="sr-only" for="swap-{{ $match->id }}-{{ $slot }}">{{ $label }}</label>
                <select id="swap-{{ $match->id }}-{{ $slot }}" class="field-input py-1 text-xs"
                        wire:change="swap({{ $match->id }}, '{{ $slot }}', $event.target.value)">
                    <option value="" @selected(! $match->{$slot.'_registration_id'}) disabled>— BYE —</option>
                    @foreach ($registrations->where('status', \App\Enums\RegistrationStatus::Confirmed) as $r)
                        <option value="{{ $r->id }}" @selected($match->{$slot.'_registration_id'} === $r->id)>{{ $r->displayName() }}</option>
                    @endforeach
                </select>
            @endforeach
        </div>
    @endif

    @if ($schedulingMatchId === $match->id)
        <form wire:submit="saveSchedule" class="mt-3 space-y-2 rounded-lg bg-slate-50 p-3">
            <div>
                <label for="sch-at-{{ $match->id }}" class="field-label text-xs">Fecha y hora</label>
                <input id="sch-at-{{ $match->id }}" type="datetime-local" wire:model="scheduleForm.scheduled_at" class="field-input py-1.5">
            </div>
            <div>
                <label for="sch-fac-{{ $match->id }}" class="field-label text-xs">Cancha (reserva el turno)</label>
                <select id="sch-fac-{{ $match->id }}" wire:model="scheduleForm.facility_id" class="field-input py-1.5">
                    <option value="">Sin cancha asignada</option>
                    @foreach ($facilities as $f) <option value="{{ $f->id }}">{{ $f->name }}</option> @endforeach
                </select>
            </div>
            @error('schedule') <p class="field-error">{{ $message }}</p> @enderror
            <div class="flex gap-2">
                <button type="submit" class="btn-primary py-1.5 text-xs">Guardar</button>
                <button type="button" wire:click="$set('schedulingMatchId', null)" class="btn-ghost py-1.5 text-xs">Cerrar</button>
            </div>
        </form>
    @endif

    @if ($scoringMatchId === $match->id)
        <form wire:submit="saveScore" class="mt-3 space-y-3 rounded-lg bg-emerald-50/60 p-3">
            @if ($rule->inputType() === 'sets')
                <div class="space-y-1">
                    <div class="grid grid-cols-[4rem_1fr_1fr] gap-2 text-xs font-semibold text-slate-500">
                        <span></span><span class="truncate">{{ $match->home?->displayName() }}</span><span class="truncate">{{ $match->away?->displayName() }}</span>
                    </div>
                    @foreach ($scoreForm['sets'] as $i => $set)
                        <div class="grid grid-cols-[4rem_1fr_1fr] items-center gap-2">
                            <span class="text-xs text-slate-500">Set {{ $i + 1 }}</span>
                            <input type="number" min="0" max="99" wire:model="scoreForm.sets.{{ $i }}.0" class="field-input py-1" aria-label="Set {{ $i + 1 }} local">
                            <input type="number" min="0" max="99" wire:model="scoreForm.sets.{{ $i }}.1" class="field-input py-1" aria-label="Set {{ $i + 1 }} visitante">
                        </div>
                    @endforeach
                </div>
            @else
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="field-label truncate text-xs" for="sc-h-{{ $match->id }}">{{ $match->home?->displayName() }}</label>
                        <input id="sc-h-{{ $match->id }}" type="number" min="0" wire:model="scoreForm.home" class="field-input py-1">
                    </div>
                    <div>
                        <label class="field-label truncate text-xs" for="sc-a-{{ $match->id }}">{{ $match->away?->displayName() }}</label>
                        <input id="sc-a-{{ $match->id }}" type="number" min="0" wire:model="scoreForm.away" class="field-input py-1">
                    </div>
                </div>
                @if ($match->stage->isKnockout() && ($tournament->sport->scoring_config['allow_draw'] ?? false))
                    <div>
                        <label class="field-label text-xs" for="sc-pen-{{ $match->id }}">Si empataron, ganó por penales</label>
                        <select id="sc-pen-{{ $match->id }}" wire:model="scoreForm.penalties_winner" class="field-input py-1">
                            <option value="">—</option>
                            <option value="home">{{ $match->home?->displayName() }}</option>
                            <option value="away">{{ $match->away?->displayName() }}</option>
                        </select>
                    </div>
                @endif
            @endif

            <div>
                <label class="field-label text-xs" for="sc-wo-{{ $match->id }}">O bien: ganó por W.O.</label>
                <select id="sc-wo-{{ $match->id }}" wire:model="scoreForm.walkover" class="field-input py-1">
                    <option value="">No (se jugó)</option>
                    <option value="home">{{ $match->home?->displayName() }}</option>
                    <option value="away">{{ $match->away?->displayName() }}</option>
                </select>
            </div>

            @if ($match->hasResult())
                <div>
                    <label class="field-label text-xs" for="sc-reason-{{ $match->id }}">Motivo de la corrección</label>
                    <input id="sc-reason-{{ $match->id }}" wire:model="scoreForm.reason" maxlength="300" class="field-input py-1">
                </div>
            @endif

            @error('score') <p class="field-error">{{ $message }}</p> @enderror
            <div class="flex gap-2">
                <button type="submit" class="btn-primary py-1.5 text-xs">Guardar resultado</button>
                <button type="button" wire:click="$set('scoringMatchId', null)" class="btn-ghost py-1.5 text-xs">Cerrar</button>
            </div>
        </form>
    @endif
</x-match-card>
