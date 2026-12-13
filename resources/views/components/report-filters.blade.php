@props(['presets', 'sports', 'preset'])

{{-- Filtros en una sola fila sobre los gráficos (período + disciplina). Usa propiedades Livewire: preset, from, to, sport. --}}
<div class="card flex flex-wrap items-end gap-3 py-4">
    <div>
        <label for="f-preset" class="field-label">Período</label>
        <select id="f-preset" wire:model.live="preset" class="field-input w-48 py-2">
            @foreach ($presets as $key => $label) <option value="{{ $key }}">{{ $label }}</option> @endforeach
        </select>
    </div>
    @if ($preset === 'custom')
        <div>
            <label for="f-from" class="field-label">Desde</label>
            <input id="f-from" type="date" wire:model.live.debounce.500ms="from" class="field-input w-40 py-2">
        </div>
        <div>
            <label for="f-to" class="field-label">Hasta</label>
            <input id="f-to" type="date" wire:model.live.debounce.500ms="to" class="field-input w-40 py-2">
        </div>
    @endif
    <div>
        <label for="f-sport" class="field-label">Disciplina</label>
        <select id="f-sport" wire:model.live="sport" class="field-input w-44 py-2">
            <option value="">Todas</option>
            @foreach ($sports as $s) <option value="{{ $s->slug }}">{{ $s->name }}</option> @endforeach
        </select>
    </div>
    <span wire:loading class="pb-2 text-sm text-volt-600">Actualizando…</span>
    {{ $slot }}
</div>
@error('from') <p class="field-error">{{ $message }}</p> @enderror
@error('to') <p class="field-error">{{ $message }}</p> @enderror
