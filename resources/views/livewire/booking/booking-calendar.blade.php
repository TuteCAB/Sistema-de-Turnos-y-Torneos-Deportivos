<div>
    <div class="bg-navy-900 text-white">
        <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
            <a href="{{ route('clubs.show', $club) }}" class="text-sm font-medium text-volt-300 hover:underline">← {{ $club->name }}</a>
            <h1 class="mt-2 text-4xl font-bold uppercase sm:text-5xl">Reservar turno</h1>
            <p class="mt-1 text-slate-300">{{ $club->address }}, {{ $club->city }}</p>
        </div>
    </div>

    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        @if ($facilities->isEmpty())
            <p class="card text-slate-600">Este club todavía no tiene instalaciones con horarios para reservar.</p>
        @else
            <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
                <div class="min-w-0 space-y-6">
                    {{-- 1. Instalación --}}
                    <section>
                        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-slate-500">1 · Instalación</h2>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($facilities as $f)
                                <button type="button" wire:click="$set('facilitySlug', '{{ $f->slug }}')" @disabled($hold)
                                        @class(['rounded-xl px-4 py-2.5 text-left text-sm ring-1 transition disabled:opacity-50',
                                                'bg-navy-800 text-white ring-navy-800' => $facilitySlug === $f->slug,
                                                'bg-white text-slate-700 ring-slate-200 hover:ring-volt-400' => $facilitySlug !== $f->slug])>
                                    <span class="block font-semibold">{{ $f->name }}</span>
                                    <span class="block text-xs opacity-75">{{ $f->sports->pluck('name')->join(' · ') }} · {{ $f->slot_duration_minutes }} min</span>
                                </button>
                            @endforeach
                        </div>
                    </section>

                    {{-- 2. Disciplina (si la cancha admite varias) --}}
                    @if ($facility && $facility->sports->count() > 1)
                        <section>
                            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-slate-500">Disciplina</h2>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($facility->sports as $s)
                                    <button type="button" wire:click="$set('sportSlug', '{{ $s->slug }}')" @disabled($hold)
                                            @class(['rounded-full px-4 py-1.5 text-sm font-semibold ring-1',
                                                    'bg-volt-500 text-white ring-volt-500' => $sportSlug === $s->slug,
                                                    'bg-white text-slate-700 ring-slate-200' => $sportSlug !== $s->slug])>{{ $s->name }}</button>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    {{-- 3. Fecha --}}
                    <section>
                        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-slate-500">2 · Fecha</h2>
                        <div class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-2">
                            @foreach ($dates as $d)
                                @php($day = \Carbon\CarbonImmutable::parse($d))
                                <button type="button" wire:click="$set('date', '{{ $d }}')" @disabled($hold)
                                        @class(['flex w-16 shrink-0 flex-col items-center rounded-xl py-2 ring-1 disabled:opacity-50',
                                                'bg-volt-500 text-white ring-volt-500' => $date === $d,
                                                'bg-white text-slate-700 ring-slate-200 hover:ring-volt-400' => $date !== $d])>
                                    <span class="text-xs uppercase">{{ $day->isToday() ? 'Hoy' : $day->translatedFormat('D') }}</span>
                                    <span class="text-xl font-bold">{{ $day->format('d') }}</span>
                                    <span class="text-xs">{{ $day->translatedFormat('M') }}</span>
                                </button>
                            @endforeach
                        </div>
                    </section>

                    {{-- 4. Horarios (se refresca solo) --}}
                    <section @unless ($hold) wire:poll.15s @endunless>
                        <div class="mb-2 flex items-center justify-between">
                            <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">3 · Horario</h2>
                            <span class="text-xs text-slate-400" wire:loading.remove>Se actualiza automáticamente</span>
                            <span class="text-xs text-volt-600" wire:loading>Actualizando…</span>
                        </div>

                        @error('slot')
                            <div class="mb-3 rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200" role="alert">{{ $message }}</div>
                        @enderror

                        @if ($timeSlots->isEmpty())
                            <p class="card text-slate-500">La instalación no abre este día.</p>
                        @else
                            <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-6">
                                @foreach ($timeSlots as $slot)
                                    @php($isHeld = $hold && $hold->starts_at->equalTo($slot->start))
                                    @if ($slot->isAvailable() && ! $hold)
                                        <button type="button" wire:click="hold('{{ $slot->start->format('Y-m-d H:i') }}')" wire:loading.attr="disabled"
                                                class="rounded-lg bg-white px-2 py-2.5 text-center ring-1 ring-slate-200 transition hover:bg-volt-50 hover:ring-volt-400">
                                            <span class="block text-sm font-bold text-navy-800">{{ $slot->label() }}</span>
                                            <span class="block text-xs text-slate-500">$ {{ number_format($slot->price, 0, ',', '.') }}</span>
                                        </button>
                                    @else
                                        <div @class(['rounded-lg px-2 py-2.5 text-center',
                                                     'bg-volt-500 text-white' => $isHeld,
                                                     'bg-slate-100 text-slate-400' => ! $isHeld])
                                             title="{{ $isHeld ? 'Tu selección' : ['taken' => 'Ocupado', 'blocked' => 'No disponible', 'past' => 'Fuera de horario de reserva', 'available' => 'Disponible'][$slot->status] }}">
                                            <span @class(['block text-sm font-bold', 'line-through' => in_array($slot->status, ['taken', 'blocked'], true) && ! $isHeld])>{{ $slot->label() }}</span>
                                            <span class="block text-xs">{{ $isHeld ? 'Tu turno' : ['taken' => 'Ocupado', 'blocked' => 'Bloqueado', 'past' => '—', 'available' => 'Libre'][$slot->status] }}</span>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                            <p class="mt-3 text-xs text-slate-500">Precios informativos: el pago se arregla directamente con el club.</p>
                        @endif
                    </section>
                </div>

                {{-- Resumen / confirmación --}}
                <aside class="lg:sticky lg:top-6 lg:self-start">
                    @if ($hold)
                        <div class="card ring-2 ring-volt-400" x-data="{ left: {{ max(0, (int) floor(now()->diffInSeconds($hold->hold_expires_at, false))) }} }"
                             x-init="const t = setInterval(() => { left--; if (left <= 0) { clearInterval(t); $wire.$refresh() } }, 1000)">
                            <h2 class="text-2xl font-bold uppercase text-navy-800">Confirmá tu turno</h2>
                            <p class="mt-1 text-sm text-amber-700">Te guardamos el horario por <strong x-text="Math.floor(left/60) + ':' + String(left%60).padStart(2,'0')"></strong></p>
                            <dl class="mt-4 space-y-2 text-sm">
                                <div class="flex justify-between"><dt class="text-slate-500">Instalación</dt><dd class="font-semibold">{{ $hold->facility->name }}</dd></div>
                                <div class="flex justify-between"><dt class="text-slate-500">Disciplina</dt><dd class="font-semibold">{{ $hold->sport->name }}</dd></div>
                                <div class="flex justify-between"><dt class="text-slate-500">Día</dt><dd class="font-semibold">{{ $hold->starts_at->translatedFormat('l j \d\e F') }}</dd></div>
                                <div class="flex justify-between"><dt class="text-slate-500">Horario</dt><dd class="font-semibold">{{ $hold->starts_at->format('H:i') }} a {{ $hold->ends_at->format('H:i') }}</dd></div>
                                <div class="flex justify-between border-t border-slate-100 pt-2"><dt class="text-slate-500">Precio (informativo)</dt><dd class="text-lg font-bold text-navy-800">$ {{ number_format($hold->price, 0, ',', '.') }}</dd></div>
                            </dl>
                            <div class="mt-4">
                                <label for="notes" class="field-label">Comentario para el club (opcional)</label>
                                <textarea id="notes" wire:model="notes" rows="2" maxlength="500" class="field-input"></textarea>
                                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <p class="mt-3 text-xs text-slate-500">
                                @if ($policy['allow_user_cancel'])
                                    Podés cancelar desde "Mis reservas" hasta {{ $policy['free_until_hours_before'] }} h antes.
                                @else
                                    Las cancelaciones se coordinan con el club.
                                @endif
                                {{ $autoConfirm ? '' : 'El club revisa y aprueba cada reserva.' }}
                            </p>
                            <div class="mt-5 grid gap-2">
                                <button type="button" wire:click="confirm" wire:loading.attr="disabled" class="btn-primary w-full py-3">Confirmar reserva</button>
                                <button type="button" wire:click="cancelHold" class="btn-ghost w-full">Elegir otro horario</button>
                            </div>
                        </div>
                    @else
                        <div class="card">
                            <h2 class="text-xl font-bold uppercase text-navy-800">Cómo funciona</h2>
                            <ol class="mt-3 list-inside list-decimal space-y-1.5 text-sm text-slate-600">
                                <li>Elegí la instalación y el día.</li>
                                <li>Tocá un horario libre: te lo guardamos {{ $club->bookingSettings()['hold_minutes'] }} minutos.</li>
                                <li>Confirmá y listo.</li>
                            </ol>
                            @guest
                                <p class="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">Para reservar necesitás <a href="{{ route('login') }}" class="font-semibold text-volt-600 hover:underline">ingresar</a> o <a href="{{ route('register') }}" class="font-semibold text-volt-600 hover:underline">crear una cuenta</a>.</p>
                            @endguest
                        </div>
                    @endif
                </aside>
            </div>
        @endif
    </div>
</div>
