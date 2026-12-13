<div class="mx-auto max-w-2xl px-4 py-10 sm:px-6">
    <a href="{{ route('tournaments.show', $tournament) }}" class="text-sm font-medium text-volt-600 hover:underline">← {{ $tournament->name }}</a>
    <h1 class="mt-2 text-4xl font-bold uppercase text-navy-800">Inscripción</h1>
    <p class="mt-1 text-slate-600">{{ $tournament->sport->name }} · {{ $tournament->participant_type->label() }} · {{ $tournament->club->name }}</p>

    @if (! $tournament->registrationIsOpen())
        <div class="card mt-6 text-slate-600">La inscripción de este torneo no está abierta.</div>
    @else
        <form wire:submit="register" class="card mt-6 space-y-5">
            @error('registration') <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200" role="alert">{{ $message }}</div> @enderror

            <div>
                <label for="category" class="field-label">Categoría</label>
                <select id="category" wire:model="categoryId" class="field-input">
                    @foreach ($tournament->categories as $c)
                        @php($left = $c->max_participants - $c->usedSpots())
                        <option value="{{ $c->id }}" @disabled($left <= 0)>{{ $c->name }} — {{ $left > 0 ? $left.' cupos' : 'completa' }}{{ $c->requirements ? ' · '.$c->requirements : '' }}</option>
                    @endforeach
                </select>
            </div>

            @if ($isTeam)
                <x-input name="team_name" label="Nombre del equipo" model="teamName" maxlength="120" />
            @endif

            @if (count($partners))
                <fieldset class="space-y-3">
                    <legend class="field-label">{{ count($partners) === 1 ? 'Email de tu compañero/a' : 'Email de los demás integrantes' }}</legend>
                    <p class="text-xs text-slate-500">Tienen que tener cuenta en SportPlanning. Cada uno acepta la invitación desde "Mis torneos".</p>
                    @foreach ($partners as $i => $p)
                        <div>
                            <input type="email" wire:model="partners.{{ $i }}" placeholder="integrante{{ $i + 2 }}@email.com" aria-label="Email del integrante {{ $i + 2 }}"
                                   @class(['field-input', 'field-input-error' => $errors->has("partners.$i")])>
                            @error("partners.$i") <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                    @error('partners') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>
            @endif

            <p class="text-sm text-slate-600">
                @if ($tournament->registration_fee)
                    Inscripción: $ {{ number_format($tournament->registration_fee, 0, ',', '.') }} (informativo, se abona en el club).
                @endif
                Cierre: {{ $tournament->registration_deadline->translatedFormat('l j \d\e F, H:i') }} h.
            </p>

            <button type="submit" class="btn-primary w-full py-3" wire:loading.attr="disabled">Confirmar inscripción</button>
        </form>
    @endif
</div>
