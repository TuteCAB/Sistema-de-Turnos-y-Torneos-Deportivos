<div>
    <x-club-header :club="$club" />

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6">
        {{-- Barra de fecha y filtros --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2">
                <button type="button" wire:click="shiftDate(-1)" class="btn-ghost px-3" aria-label="Día anterior">‹</button>
                <label class="sr-only" for="date">Fecha</label>
                <input id="date" type="date" wire:model.live="date" class="field-input w-44">
                <button type="button" wire:click="shiftDate(1)" class="btn-ghost px-3" aria-label="Día siguiente">›</button>
                <button type="button" wire:click="$set('date', '{{ now()->toDateString() }}')" class="text-sm font-semibold text-volt-600 hover:underline">Hoy</button>
            </div>
            <div class="flex flex-wrap gap-2">
                <label class="sr-only" for="f-facility">Instalación</label>
                <select id="f-facility" wire:model.live="facilityFilter" class="field-input w-44 py-2">
                    <option value="">Todas las canchas</option>
                    @foreach ($facilities as $f) <option value="{{ $f->id }}">{{ $f->name }}</option> @endforeach
                </select>
                <label class="sr-only" for="f-status">Estado</label>
                <select id="f-status" wire:model.live="statusFilter" class="field-input w-40 py-2">
                    <option value="active">Activas</option>
                    <option value="all">Todas</option>
                    @foreach (\App\Enums\ReservationStatus::cases() as $s) <option value="{{ $s->value }}">{{ $s->label() }}</option> @endforeach
                </select>
                <label class="sr-only" for="f-search">Buscar</label>
                <input id="f-search" type="search" wire:model.live.debounce.400ms="search" placeholder="Código, cliente o email (historial)" class="field-input w-64 py-2">
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <div class="card"><p class="text-sm text-slate-500">Reservas del día</p><p class="mt-1 text-3xl font-bold text-navy-800">{{ $stats['today'] }}</p></div>
            <div class="card"><p class="text-sm text-slate-500">Esperando aprobación</p><p @class(['mt-1 text-3xl font-bold', 'text-amber-600' => $stats['awaiting'] > 0, 'text-navy-800' => ! $stats['awaiting']])>{{ $stats['awaiting'] }}</p></div>
            <div class="card hidden sm:block"><p class="text-sm text-slate-500">Bloqueos vigentes</p><p class="mt-1 text-3xl font-bold text-navy-800">{{ $blocks->count() }}</p></div>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
            {{-- Listado --}}
            <section class="card p-0">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h2 class="text-xl font-bold uppercase text-navy-800">
                        {{ trim($search) !== '' ? 'Resultados de búsqueda' : $day->translatedFormat('l j \d\e F') }}
                    </h2>
                    <span wire:loading class="text-xs text-volt-600">Cargando…</span>
                </div>
                @error('reservation') <p class="field-error px-6 pt-3">{{ $message }}</p> @enderror
                <ul class="divide-y divide-slate-100">
                    @forelse ($reservations as $r)
                        <li wire:key="r-{{ $r->id }}" class="px-6 py-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="flex gap-4">
                                    <div class="w-20 shrink-0">
                                        <p class="text-lg font-bold text-navy-800">{{ $r->starts_at->format('H:i') }}</p>
                                        <p class="text-xs text-slate-500">a {{ $r->ends_at->format('H:i') }}</p>
                                        @if (trim($search) !== '') <p class="text-xs text-slate-500">{{ $r->starts_at->format('d/m/Y') }}</p> @endif
                                    </div>
                                    <div>
                                        <p class="font-semibold text-slate-800">{{ $r->customerName() }}</p>
                                        <p class="text-sm text-slate-500">
                                            {{ $r->facility->name }} · {{ $r->sport->name }} · <span class="font-mono">{{ $r->code }}</span>
                                            · {{ $r->source === 'admin' ? 'Cargada por el club' : 'Online' }}
                                        </p>
                                        <p class="text-sm text-slate-500">
                                            {{ $r->user?->email }}{{ $r->user && ($r->user->phone || $r->customer_phone) ? ' · ' : '' }}{{ $r->user?->phone ?? $r->customer_phone }}
                                        </p>
                                        @if ($r->notes) <p class="mt-1 text-sm italic text-slate-600">“{{ $r->notes }}”</p> @endif
                                        @if ($r->cancellation_reason) <p class="mt-1 text-xs text-red-600">{{ $r->cancellation_reason }}</p> @endif
                                    </div>
                                </div>
                                <div class="text-right">
                                    <span class="badge {{ $r->status->badgeClasses() }}">{{ $r->isAwaitingClub() ? 'Esperando aprobación' : $r->status->label() }}</span>
                                    <p class="mt-1 text-sm font-semibold text-slate-700">$ {{ number_format($r->price, 0, ',', '.') }}</p>
                                    <div class="mt-2 flex justify-end gap-3 text-sm font-semibold">
                                        @if ($r->isAwaitingClub())
                                            <button type="button" wire:click="approve({{ $r->id }})" class="text-emerald-700 hover:underline">Aprobar</button>
                                        @endif
                                        @if ($r->status === \App\Enums\ReservationStatus::Confirmed && $r->starts_at->isPast())
                                            <button type="button" wire:click="noShow({{ $r->id }})" wire:confirm="¿Marcar que no se presentó?" class="text-slate-600 hover:underline">No vino</button>
                                        @endif
                                        @if ($r->status->isActive() && $cancelling !== $r->id)
                                            <button type="button" wire:click="startCancel({{ $r->id }})" class="text-red-600 hover:underline">Cancelar</button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            @if ($cancelling === $r->id)
                                <form wire:submit="cancel" class="mt-3 flex flex-col gap-2 rounded-lg bg-red-50 p-3 sm:flex-row sm:items-start">
                                    <div class="flex-1">
                                        <label for="cancel-reason" class="sr-only">Motivo</label>
                                        <input id="cancel-reason" wire:model="cancelReason" placeholder="Motivo (lo ve el usuario)" maxlength="190" class="field-input">
                                        @error('cancelReason') <p class="field-error">{{ $message }}</p> @enderror
                                    </div>
                                    <button type="button" wire:click="$set('cancelling', null)" class="btn-ghost">Volver</button>
                                    <button type="submit" class="btn-danger">Cancelar reserva</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="px-6 py-10 text-center text-slate-500">No hay reservas para mostrar.</li>
                    @endforelse
                </ul>
            </section>

            <div class="space-y-6">
                {{-- Reserva manual --}}
                <section class="card">
                    <h2 class="text-xl font-bold uppercase text-navy-800">Reserva manual</h2>
                    <p class="text-sm text-slate-500">Para el {{ $day->format('d/m') }}. Queda confirmada.</p>
                    @if ($facilities->isEmpty())
                        <p class="mt-3 text-sm text-slate-500">Primero cargá instalaciones.</p>
                    @else
                        <form wire:submit="createManual" class="mt-4 space-y-3">
                            <div>
                                <label for="m-facility" class="field-label">Instalación</label>
                                <select id="m-facility" wire:model.live="manual.facility_id" class="field-input">
                                    @foreach ($facilities as $f) <option value="{{ $f->id }}">{{ $f->name }}</option> @endforeach
                                </select>
                                @error('manual.facility_id') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            @if ($manualFacility && $manualFacility->sports->count() > 1)
                                <div>
                                    <label for="m-sport" class="field-label">Disciplina</label>
                                    <select id="m-sport" wire:model="manual.sport_id" class="field-input">
                                        @foreach ($manualFacility->sports as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach
                                    </select>
                                </div>
                            @endif
                            @error('manual.sport_id') <p class="field-error">{{ $message }}</p> @enderror
                            <div>
                                <label for="m-start" class="field-label">Horario libre</label>
                                <select id="m-start" wire:model="manual.start" class="field-input">
                                    <option value="">{{ $manualSlots->isEmpty() ? 'Sin horarios libres' : 'Elegí un horario' }}</option>
                                    @foreach ($manualSlots as $slot)
                                        <option value="{{ $slot->start->format('Y-m-d H:i') }}">{{ $slot->label() }}–{{ $slot->end->format('H:i') }} · $ {{ number_format($slot->price, 0, ',', '.') }}</option>
                                    @endforeach
                                </select>
                                @error('manual.start') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <x-input name="m_email" label="Email de la cuenta del cliente (opcional)" type="email" model="manual.customer_email" error-key="manual.customer_email" />
                            <p class="text-center text-xs text-slate-400">— o sin cuenta —</p>
                            <x-input name="m_name" label="Nombre" model="manual.customer_name" error-key="manual.customer_name" maxlength="120" />
                            <x-input name="m_phone" label="Teléfono" type="tel" model="manual.customer_phone" error-key="manual.customer_phone" maxlength="30" />
                            <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled" wire:target="createManual">Registrar reserva</button>
                        </form>
                    @endif
                </section>

                {{-- Bloqueos --}}
                <section class="card">
                    <h2 class="text-xl font-bold uppercase text-navy-800">Bloquear horarios</h2>
                    <p class="text-sm text-slate-500">Mantenimiento, feriados o eventos.</p>
                    <form wire:submit="createBlock" class="mt-4 space-y-3">
                        <div>
                            <label for="b-facility" class="field-label">Instalación</label>
                            <select id="b-facility" wire:model="blockForm.facility_id" class="field-input">
                                <option value="">Todo el club</option>
                                @foreach ($facilities as $f) <option value="{{ $f->id }}">{{ $f->name }}</option> @endforeach
                            </select>
                        </div>
                        <x-input name="b_start" label="Desde" type="datetime-local" model="blockForm.starts_at" error-key="blockForm.starts_at" />
                        <x-input name="b_end" label="Hasta" type="datetime-local" model="blockForm.ends_at" error-key="blockForm.ends_at" />
                        <x-input name="b_reason" label="Motivo" model="blockForm.reason" error-key="blockForm.reason" maxlength="190" />
                        <button type="submit" class="btn-dark w-full" wire:loading.attr="disabled" wire:target="createBlock">Bloquear</button>
                    </form>
                    @if ($blocks->isNotEmpty())
                        <ul class="mt-5 divide-y divide-slate-100 border-t border-slate-100 text-sm">
                            @foreach ($blocks as $b)
                                <li wire:key="b-{{ $b->id }}" class="flex items-start justify-between gap-2 py-2.5">
                                    <div>
                                        <p class="font-medium text-slate-800">{{ $b->facility?->name ?? 'Todo el club' }} · {{ $b->reason }}</p>
                                        <p class="text-slate-500">{{ $b->starts_at->format('d/m H:i') }} → {{ $b->ends_at->format('d/m H:i') }}</p>
                                    </div>
                                    <button type="button" wire:click="removeBlock({{ $b->id }})" wire:confirm="¿Quitar este bloqueo?" class="text-xs font-semibold text-red-600 hover:underline">Quitar</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>
        </div>
    </div>
</div>
