<div class="mx-auto max-w-4xl space-y-8 px-4 py-10 sm:px-6">
    <div>
        <h1 class="text-4xl font-bold uppercase text-navy-800">Mi perfil</h1>
        <p class="mt-1 text-slate-600">Tus datos, tu contraseña y tus disciplinas.</p>
    </div>

    @unless (auth()->user()->hasVerifiedEmail())
        <div class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
            Tu email todavía no está verificado. <a href="{{ route('verification.notice') }}" class="font-semibold underline">Reenviar verificación</a>
        </div>
    @endunless

    {{-- Datos personales --}}
    <section class="card">
        <h2 class="text-2xl font-bold uppercase text-navy-800">Datos personales</h2>
        <form wire:submit="saveProfile" class="mt-6 grid gap-5 sm:grid-cols-2">
            <x-input name="first_name" label="Nombre" model="profile.first_name" autocomplete="given-name" required />
            <x-input name="last_name" label="Apellido" model="profile.last_name" autocomplete="family-name" required />
            <div class="sm:col-span-2">
                <x-input name="email" label="Email" type="email" model="profile.email" autocomplete="email" required
                         hint="Si lo cambiás, vas a tener que verificarlo de nuevo." />
            </div>
            <x-input name="phone" label="Teléfono (opcional)" type="tel" model="profile.phone" autocomplete="tel" />
            <x-input name="city" label="Ciudad (opcional)" model="profile.city" autocomplete="address-level2" />
            <x-input name="province" label="Provincia (opcional)" model="profile.province" autocomplete="address-level1" />
            <div class="flex items-end justify-end sm:col-span-2">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="saveProfile">
                    <span wire:loading.remove wire:target="saveProfile">Guardar datos</span>
                    <span wire:loading wire:target="saveProfile">Guardando…</span>
                </button>
            </div>
        </form>
    </section>

    {{-- Disciplinas --}}
    <section id="disciplinas" class="card">
        <h2 class="text-2xl font-bold uppercase text-navy-800">Mis disciplinas</h2>
        <p class="mt-1 text-sm text-slate-600">Elegí tus deportes favoritos. Los datos de cada uno son opcionales.</p>

        <form wire:submit="saveSports" class="mt-6 space-y-3">
            @foreach ($sportList as $sport)
                <div wire:key="sport-{{ $sport->id }}" @class(['rounded-xl p-4 ring-1 transition', 'bg-volt-50/60 ring-volt-300' => $sports[$sport->id]['selected'] ?? false, 'ring-slate-200' => ! ($sports[$sport->id]['selected'] ?? false)])>
                    <label class="flex cursor-pointer items-center gap-3">
                        <input type="checkbox" wire:model.live="sports.{{ $sport->id }}.selected" class="h-5 w-5 rounded border-slate-300 text-volt-500 focus:ring-volt-500">
                        <x-sport-icon :slug="$sport->slug" class="h-6 w-6 text-navy-700" />
                        <span class="font-semibold text-navy-800">{{ $sport->name }}</span>
                    </label>

                    @if (($sports[$sport->id]['selected'] ?? false) && count($sport->profileFields()))
                        <div class="mt-4 grid gap-4 sm:grid-cols-3">
                            @foreach ($sport->profileFields() as $field)
                                @php($key = "sports.{$sport->id}.attributes.{$field['key']}")
                                <div>
                                    <label for="{{ str_replace('.', '_', $key) }}" class="field-label">{{ $field['label'] }}</label>
                                    @if (($field['type'] ?? 'text') === 'select')
                                        <select id="{{ str_replace('.', '_', $key) }}" wire:model="{{ $key }}" @class(['field-input', 'field-input-error' => $errors->has($key)])>
                                            <option value="">Sin especificar</option>
                                            @foreach ($field['options'] as $option)
                                                <option value="{{ $option }}">{{ $option }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input id="{{ str_replace('.', '_', $key) }}" type="text" wire:model="{{ $key }}" maxlength="60" class="field-input">
                                    @endif
                                    @error($key) <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
            @error('sports.sports') <p class="field-error">{{ $message }}</p> @enderror

            <div class="flex justify-end pt-2">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="saveSports">Guardar disciplinas</button>
            </div>
        </form>
    </section>

    {{-- Contraseña --}}
    <section class="card">
        <h2 class="text-2xl font-bold uppercase text-navy-800">Cambiar contraseña</h2>
        <form wire:submit="savePassword" class="mt-6 grid gap-5 sm:grid-cols-3">
            <x-input name="current_password" label="Contraseña actual" type="password" model="passwords.current_password" autocomplete="current-password" />
            <x-input name="password" label="Contraseña nueva" type="password" model="passwords.password" autocomplete="new-password" />
            <x-input name="password_confirmation" label="Repetir contraseña nueva" type="password" model="passwords.password_confirmation" autocomplete="new-password" />
            <div class="flex justify-end sm:col-span-3">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="savePassword">Actualizar contraseña</button>
            </div>
        </form>
    </section>

    {{-- Sesiones --}}
    <section class="card">
        <h2 class="text-2xl font-bold uppercase text-navy-800">Sesiones activas</h2>
        <p class="mt-1 text-sm text-slate-600">Dispositivos donde tu cuenta está abierta.</p>

        <ul class="mt-5 divide-y divide-slate-100">
            @forelse ($sessions as $session)
                <li class="flex items-center justify-between gap-4 py-3 text-sm">
                    <div>
                        <p class="font-medium text-slate-800">{{ $session->agent }}</p>
                        <p class="text-slate-500">{{ $session->ip_address }} · {{ $session->last_active }}</p>
                    </div>
                    @if ($session->is_current)
                        <span class="badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200">Esta sesión</span>
                    @endif
                </li>
            @empty
                <li class="py-3 text-sm text-slate-500">No hay sesiones registradas.</li>
            @endforelse
        </ul>

        @if ($sessions->where('is_current', false)->isNotEmpty())
            <form wire:submit="logoutOtherSessions" class="mt-5 flex flex-col gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:items-start">
                <div class="flex-1">
                    <x-input name="logoutPassword" label="Confirmá tu contraseña para cerrar las demás sesiones" type="password" model="logoutPassword" autocomplete="current-password" />
                </div>
                <button type="submit" class="btn-danger sm:mt-7">Cerrar otras sesiones</button>
            </form>
        @endif
    </section>
</div>
