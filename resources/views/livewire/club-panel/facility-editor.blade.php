<div>
    <x-club-header :club="$club" />

    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6">
        <div>
            <a href="{{ route('club.facilities', $club) }}" wire:navigate class="text-sm font-medium text-volt-600 hover:underline">← Instalaciones</a>
            <h2 class="mt-1 text-3xl font-bold uppercase text-navy-800">{{ $facility ? $facility->name : 'Nueva instalación' }}</h2>
        </div>

        {{-- Datos --}}
        <form wire:submit="save" class="card space-y-6">
            <h3 class="text-xl font-bold uppercase text-navy-800">Datos de la instalación</h3>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-input name="name" label="Nombre" model="form.name" required maxlength="100" placeholder="Cancha 1" />
                <div>
                    <label for="form_type" class="field-label">Tipo</label>
                    <select id="form_type" wire:model="form.type" class="field-input">
                        @foreach (\App\Enums\FacilityType::cases() as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    @error('form.type') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <x-input name="surface" label="Superficie (opcional)" model="form.surface" maxlength="60" placeholder="Césped sintético" />
                <x-input name="capacity" label="Capacidad de jugadores (opcional)" type="number" model="form.capacity" min="1" max="500" />
                <div>
                    <label for="form_status" class="field-label">Estado</label>
                    <select id="form_status" wire:model="form.status" class="field-input">
                        @foreach (\App\Enums\FacilityStatus::cases() as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-input name="base_price" label="Precio base del turno ($, informativo)" type="number" model="form.base_price" min="0" step="0.01" required />
                <div>
                    <label for="form_granularity" class="field-label">Los turnos empiezan cada</label>
                    <select id="form_granularity" wire:model="form.slot_granularity_minutes" class="field-input">
                        <option value="15">15 minutos</option>
                        <option value="30">30 minutos</option>
                        <option value="60">60 minutos</option>
                    </select>
                    @error('form.slot_granularity_minutes') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="form_duration" class="field-label">Duración del turno</label>
                    <select id="form_duration" wire:model="form.slot_duration_minutes" class="field-input">
                        @foreach ([30, 45, 60, 90, 120, 180] as $minutes)
                            <option value="{{ $minutes }}">{{ $minutes }} minutos</option>
                        @endforeach
                    </select>
                    @error('form.slot_duration_minutes') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="form_description" class="field-label">Descripción (opcional)</label>
                    <textarea id="form_description" wire:model="form.description" rows="2" maxlength="2000" class="field-input"></textarea>
                </div>
            </div>

            <fieldset>
                <legend class="field-label">Disciplinas que se pueden jugar</legend>
                @if ($clubSports->isEmpty())
                    <p class="text-sm text-amber-700">El club no tiene disciplinas habilitadas. Agregalas en Configuración.</p>
                @endif
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($clubSports as $sport)
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg px-3 py-2 ring-1 ring-slate-200 has-checked:bg-volt-50 has-checked:ring-volt-400">
                            <input type="checkbox" value="{{ $sport->id }}" wire:model="form.sports" class="h-4 w-4 rounded border-slate-300 text-volt-500">
                            <span class="text-sm font-medium">{{ $sport->name }}</span>
                        </label>
                    @endforeach
                </div>
                @error('form.sports') <p class="field-error">{{ $message }}</p> @enderror
                @error('form.sports.0') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset>
                <legend class="field-label">Características</legend>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (\App\Models\Facility::FEATURES as $key => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg px-3 py-2 ring-1 ring-slate-200 has-checked:bg-volt-50 has-checked:ring-volt-400">
                            <input type="checkbox" value="{{ $key }}" wire:model="form.features" class="h-4 w-4 rounded border-slate-300 text-volt-500">
                            <span class="text-sm">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $facility ? 'Guardar cambios' : 'Crear instalación' }}</button>
            </div>
        </form>

        @if ($facility)
            {{-- Horarios --}}
            <form wire:submit="saveSchedules" class="card space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-xl font-bold uppercase text-navy-800">Horarios y precios por franja</h3>
                        <p class="text-sm text-slate-600">Turnos de {{ $facility->slot_duration_minutes }} min que empiezan cada {{ $facility->slot_granularity_minutes }} min. Dejá el precio vacío para usar el precio base. Para cerrar a medianoche usá 24:00.</p>
                    </div>
                    <button type="button" wire:click="copyMondayToWeekdays" class="btn-ghost text-xs">Copiar lunes a martes–viernes</button>
                </div>

                @error('week') <p class="field-error">{{ $message }}</p> @enderror

                <div class="divide-y divide-slate-100">
                    @foreach ($days as $day => $dayName)
                        <div wire:key="day-{{ $day }}" class="grid gap-3 py-4 sm:grid-cols-[8rem_1fr]">
                            <p class="pt-2 font-semibold text-slate-800">{{ $dayName }}</p>
                            <div class="space-y-2">
                                @forelse ($week[$day] ?? [] as $i => $range)
                                    <div wire:key="range-{{ $day }}-{{ $i }}">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <input type="text" inputmode="numeric" placeholder="08:00" maxlength="5" aria-label="Apertura {{ $dayName }}"
                                                   wire:model="week.{{ $day }}.{{ $i }}.opens_at" class="field-input w-24">
                                            <span class="text-slate-400">a</span>
                                            <input type="text" inputmode="numeric" placeholder="23:00" maxlength="5" aria-label="Cierre {{ $dayName }}"
                                                   wire:model="week.{{ $day }}.{{ $i }}.closes_at" class="field-input w-24">
                                            <span class="ml-2 text-slate-400">$</span>
                                            <input type="number" min="0" step="0.01" placeholder="Precio base" aria-label="Precio de la franja"
                                                   wire:model="week.{{ $day }}.{{ $i }}.price" class="field-input w-36">
                                            <button type="button" wire:click="removeRange({{ $day }}, {{ $i }})" class="p-2 text-slate-400 hover:text-red-600" aria-label="Quitar franja">
                                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg>
                                            </button>
                                        </div>
                                        @error("week.{$day}.{$i}") <p class="field-error">{{ $message }}</p> @enderror
                                    </div>
                                @empty
                                    <p class="pt-2 text-sm text-slate-400">Cerrado</p>
                                @endforelse
                                <button type="button" wire:click="addRange({{ $day }})" class="text-sm font-semibold text-volt-600 hover:underline">+ Agregar franja</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="saveSchedules">Guardar horarios</button>
                </div>
            </form>

            {{-- Imágenes --}}
            <section class="card space-y-5">
                <h3 class="text-xl font-bold uppercase text-navy-800">Imágenes</h3>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach ($images as $image)
                        <div wire:key="img-{{ $image->id }}" class="group relative overflow-hidden rounded-xl ring-1 ring-slate-200">
                            <img src="{{ $image->url() }}" alt="Imagen de {{ $facility->name }}" class="aspect-[4/3] w-full object-cover" loading="lazy">
                            <button type="button" wire:click="removePhoto({{ $image->id }})" wire:confirm="¿Eliminar esta imagen?"
                                    class="absolute right-2 top-2 rounded-lg bg-white/90 px-2 py-1 text-xs font-semibold text-red-600 shadow">Eliminar</button>
                        </div>
                    @endforeach
                </div>
                <form wire:submit="uploadPhoto" class="flex flex-wrap items-start gap-3">
                    <div>
                        <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="text-sm">
                        <p class="mt-1 text-xs text-slate-500">JPG, PNG o WebP · máx. 3 MB · mínimo 400×300 px · hasta {{ \App\Actions\Facilities\ManageFacilityImages::MAX_IMAGES }} imágenes.</p>
                        @error('photo') <p class="field-error">{{ $message }}</p> @enderror
                        <p wire:loading wire:target="photo" class="mt-1 text-xs text-slate-500">Subiendo…</p>
                    </div>
                    <button type="submit" class="btn-dark" wire:loading.attr="disabled" wire:target="photo,uploadPhoto">Agregar imagen</button>
                </form>
            </section>
        @endif
    </div>
</div>
