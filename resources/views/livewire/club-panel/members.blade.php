<div>
    <x-club-header :club="$club" />

    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6">
        <section class="card">
            <h2 class="text-2xl font-bold uppercase text-navy-800">Sumar al equipo</h2>
            <p class="mt-1 text-sm text-slate-600">La persona tiene que tener una cuenta en SportPlanning.</p>
            <form wire:submit="add" class="mt-5 grid gap-4 sm:grid-cols-[1fr_14rem_auto] sm:items-end">
                <x-input name="email" label="Email" type="email" model="email" required />
                <div>
                    <label for="role" class="field-label">Rol</label>
                    <select id="role" wire:model="role" class="field-input">
                        @foreach ($roles as $r)
                            <option value="{{ $r->value }}">{{ $r->label() }}</option>
                        @endforeach
                    </select>
                    @error('role') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="add">Agregar</button>
            </form>
            <dl class="mt-6 grid gap-3 text-sm sm:grid-cols-3">
                <div class="rounded-lg bg-slate-50 p-3"><dt class="font-semibold">Administrador</dt><dd class="text-slate-600">Todo el club: datos, canchas, equipo, reservas y torneos.</dd></div>
                <div class="rounded-lg bg-slate-50 p-3"><dt class="font-semibold">Empleado</dt><dd class="text-slate-600">Reservas: ver, registrar, confirmar y cancelar.</dd></div>
                <div class="rounded-lg bg-slate-50 p-3"><dt class="font-semibold">Organizador</dt><dd class="text-slate-600">Torneos, inscripciones, fixture y resultados.</dd></div>
            </dl>
        </section>

        <section class="card p-0">
            @error('member') <p class="field-error px-6 pt-4">{{ $message }}</p> @enderror
            <ul class="divide-y divide-slate-100">
                @foreach ($members as $member)
                    <li wire:key="member-{{ $member->user_id }}" class="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-navy-800 text-sm font-bold text-white">{{ $member->user->initials }}</span>
                            <div>
                                <p class="font-semibold text-slate-800">{{ $member->user->name }} @if ($member->user->is(auth()->user())) <span class="text-xs font-normal text-slate-500">(vos)</span> @endif</p>
                                <p class="text-sm text-slate-500">{{ $member->user->email }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="sr-only" for="role-{{ $member->user_id }}">Rol</label>
                            <select id="role-{{ $member->user_id }}" class="field-input w-56 py-2"
                                    wire:change="changeRole({{ $member->user_id }}, $event.target.value)">
                                @foreach ($roles as $r)
                                    <option value="{{ $r->value }}" @selected($member->role === $r)>{{ $r->label() }}</option>
                                @endforeach
                            </select>
                            <button type="button" class="text-sm font-semibold text-red-600 hover:underline"
                                    wire:click="remove({{ $member->user_id }})"
                                    wire:confirm="¿Quitar a {{ $member->user->name }} del club?">Quitar</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</div>
