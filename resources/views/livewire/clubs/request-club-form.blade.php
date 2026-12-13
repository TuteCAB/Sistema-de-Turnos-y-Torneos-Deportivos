<div class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
    <h1 class="text-4xl font-bold uppercase text-navy-800">Registrar mi club</h1>
    <p class="mt-2 text-slate-600">Completá los datos básicos. La administración de SportPlanning revisa cada solicitud antes de publicar el club; mientras tanto ya podés configurar tus canchas.</p>

    <form wire:submit="save" class="card mt-8 space-y-6">
        <div class="grid gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <x-input name="name" label="Nombre del club" model="name" required maxlength="120" />
            </div>
            <div class="sm:col-span-2">
                <x-input name="address" label="Dirección" model="address" required maxlength="190" autocomplete="street-address" />
            </div>
            <x-input name="city" label="Ciudad" model="city" required maxlength="100" />
            <x-input name="province" label="Provincia" model="province" required maxlength="100" />
            <x-input name="phone" label="Teléfono (opcional)" type="tel" model="phone" />
            <x-input name="email" label="Email de contacto (opcional)" type="email" model="email" />
            <div class="sm:col-span-2">
                <label for="description" class="field-label">Descripción (opcional)</label>
                <textarea id="description" wire:model="description" rows="3" maxlength="2000" class="field-input"></textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <fieldset>
            <legend class="field-label">Disciplinas que ofrece el club</legend>
            <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                @foreach ($sportList as $sport)
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg p-3 ring-1 ring-slate-200 has-checked:bg-volt-50 has-checked:ring-volt-400">
                        <input type="checkbox" value="{{ $sport->id }}" wire:model="sports" class="h-4 w-4 rounded border-slate-300 text-volt-500">
                        <x-sport-icon :slug="$sport->slug" class="h-5 w-5 text-navy-700" />
                        <span class="text-sm font-medium">{{ $sport->name }}</span>
                    </label>
                @endforeach
            </div>
            @error('sports') <p class="field-error">{{ $message }}</p> @enderror
        </fieldset>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">Enviar solicitud</span>
                <span wire:loading wire:target="save">Enviando…</span>
            </button>
        </div>
    </form>
</div>
