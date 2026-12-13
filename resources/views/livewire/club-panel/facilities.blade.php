<div>
    <x-club-header :club="$club" />

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-3xl font-bold uppercase text-navy-800">Instalaciones</h2>
            @if ($canManage)
                <a href="{{ route('club.facilities.create', $club) }}" wire:navigate class="btn-primary">Nueva instalación</a>
            @endif
        </div>

        @error('facility')
            <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200" role="alert">{{ $message }}</div>
        @enderror

        @if ($facilities->isEmpty())
            <div class="card text-center">
                <p class="text-slate-600">Todavía no hay instalaciones cargadas.</p>
            </div>
        @else
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($facilities as $facility)
                    <article wire:key="facility-{{ $facility->id }}" class="card flex flex-col p-0">
                        <div class="relative h-36 overflow-hidden rounded-t-2xl bg-navy-800">
                            @if ($facility->images->isNotEmpty())
                                <img src="{{ $facility->images->first()->url() }}" alt="" class="h-full w-full object-cover" loading="lazy">
                            @else
                                <div class="court-lines flex h-full items-center justify-center text-navy-100">
                                    <x-sport-icon :slug="$facility->sports->first()?->slug ?? ''" class="h-12 w-12 opacity-60" />
                                </div>
                            @endif
                            <span class="badge absolute left-3 top-3 {{ $facility->status->badgeClasses() }}">{{ $facility->status->label() }}</span>
                        </div>
                        <div class="flex flex-1 flex-col p-5">
                            <h3 class="text-2xl font-bold uppercase text-navy-800">{{ $facility->name }}</h3>
                            <p class="text-sm text-slate-500">{{ $facility->type->label() }}{{ $facility->surface ? ' · '.$facility->surface : '' }}</p>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @foreach ($facility->sports as $sport)
                                    <span class="badge bg-navy-50 text-navy-700">{{ $sport->name }}</span>
                                @endforeach
                            </div>
                            <dl class="mt-4 grid grid-cols-2 gap-2 text-sm">
                                <div><dt class="text-slate-500">Precio base</dt><dd class="font-semibold">$ {{ number_format($facility->base_price, 0, ',', '.') }}</dd></div>
                                <div><dt class="text-slate-500">Turno</dt><dd class="font-semibold">{{ $facility->slot_duration_minutes }} min</dd></div>
                                <div class="col-span-2"><dt class="text-slate-500">Horarios</dt>
                                    <dd @class(['font-semibold', 'text-amber-600' => $facility->schedules->isEmpty()])>
                                        {{ $facility->schedules->isEmpty() ? 'Sin cargar' : $facility->schedules->pluck('day_of_week')->unique()->count().' días con franjas' }}
                                    </dd>
                                </div>
                            </dl>
                            @if ($canManage)
                                <div class="mt-auto flex items-center justify-between gap-2 pt-5">
                                    <a href="{{ route('club.facilities.edit', [$club, $facility]) }}" wire:navigate class="btn-ghost">Editar</a>
                                    <button type="button" class="text-sm font-semibold text-red-600 hover:underline"
                                            wire:click="delete({{ $facility->id }})"
                                            wire:confirm="¿Eliminar «{{ $facility->name }}»?">Eliminar</button>
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</div>
