<div>
    <x-club-header :club="$club" />

    <form wire:submit="save" class="mx-auto max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <section class="card">
            <h2 class="text-2xl font-bold uppercase text-navy-800">Datos del club</h2>
            <div class="mt-6 grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2"><x-input name="name" label="Nombre" model="form.name" required /></div>
                <div class="sm:col-span-2"><x-input name="address" label="Dirección" model="form.address" required /></div>
                <x-input name="city" label="Ciudad" model="form.city" required />
                <x-input name="province" label="Provincia" model="form.province" required />
                <x-input name="phone" label="Teléfono" type="tel" model="form.phone" />
                <x-input name="email" label="Email de contacto" type="email" model="form.email" />
                <div class="sm:col-span-2">
                    <label for="form_description" class="field-label">Descripción</label>
                    <textarea id="form_description" wire:model="form.description" rows="3" maxlength="2000" class="field-input"></textarea>
                    @error('form.description') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section class="card">
            <h2 class="text-2xl font-bold uppercase text-navy-800">Disciplinas</h2>
            <p class="mt-1 text-sm text-slate-600">Solo las disciplinas habilitadas acá se pueden asignar a las canchas.</p>
            <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3">
                @foreach ($sportList as $sport)
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg p-3 ring-1 ring-slate-200 has-checked:bg-volt-50 has-checked:ring-volt-400">
                        <input type="checkbox" value="{{ $sport->id }}" wire:model="form.sports" class="h-4 w-4 rounded border-slate-300 text-volt-500">
                        <span class="text-sm font-medium">{{ $sport->name }}</span>
                    </label>
                @endforeach
            </div>
            @error('form.sports') <p class="field-error">{{ $message }}</p> @enderror
        </section>

        <section class="card">
            <h2 class="text-2xl font-bold uppercase text-navy-800">Reglas de reserva</h2>
            <div class="mt-6 grid gap-5 sm:grid-cols-3">
                <x-input name="hold" label="Bloqueo temporal (min)" type="number" model="form.booking.hold_minutes" min="5" max="30"
                         hint="Tiempo que se reserva el horario mientras el usuario confirma." />
                <x-input name="advance" label="Anticipación máxima (días)" type="number" model="form.booking.max_advance_days" min="1" max="90" />
                <x-input name="notice" label="Anticipación mínima (min)" type="number" model="form.booking.min_notice_minutes" min="0" max="1440" />
            </div>
            <label class="mt-5 flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" wire:model="form.booking.auto_confirm" class="h-4 w-4 rounded border-slate-300 text-volt-500">
                Confirmar automáticamente las reservas (si no, el club las aprueba manualmente)
            </label>
        </section>

        <section class="card">
            <h2 class="text-2xl font-bold uppercase text-navy-800">Política de cancelación</h2>
            <label class="mt-5 flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" wire:model="form.cancellation.allow_user_cancel" class="h-4 w-4 rounded border-slate-300 text-volt-500">
                Los usuarios pueden cancelar sus reservas desde la plataforma
            </label>
            <div class="mt-5 grid gap-5 sm:grid-cols-3">
                <x-input name="free_until" label="Cancelación sin cargo hasta (horas antes)" type="number" model="form.cancellation.free_until_hours_before" min="0" max="168" />
                <div class="sm:col-span-2">
                    <label for="policy_notes" class="field-label">Texto visible para el usuario (opcional)</label>
                    <textarea id="policy_notes" wire:model="form.cancellation.notes" rows="2" maxlength="500" class="field-input"></textarea>
                    @error('form.cancellation.notes') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">Guardar configuración</button>
        </div>
    </form>
</div>
