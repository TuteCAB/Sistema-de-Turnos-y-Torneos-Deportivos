@extends('layouts.app')

@section('title', $club->name)

@section('content')
    <div class="court-lines bg-navy-900">
        <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6">
            <a href="{{ route('clubs.index') }}" class="text-sm font-medium text-volt-300 hover:underline">← Clubes</a>
            @unless ($club->isActive())
                <p class="mt-3 inline-block rounded-lg bg-amber-100 px-3 py-1 text-sm font-semibold text-amber-900">Vista previa: este club todavía no es público ({{ $club->status->label() }}).</p>
            @endunless
            <h1 class="mt-3 text-5xl font-bold uppercase text-white sm:text-6xl">{{ $club->name }}</h1>
            <p class="mt-2 text-slate-300">{{ $club->address }}, {{ $club->city }}, {{ $club->province }}</p>
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($club->sports as $sport)
                    <span class="badge bg-white/10 text-white ring-1 ring-white/20">{{ $sport->name }}</span>
                @endforeach
            </div>
            @if ($club->isActive() && $facilities->isNotEmpty())
                <a href="{{ route('clubs.book', $club) }}" class="btn-primary mt-6 px-6 py-3 text-base">Reservar turno</a>
            @endif
        </div>
    </div>

    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-6">
            <h2 class="text-3xl font-bold uppercase text-navy-800">Instalaciones</h2>

            @forelse ($facilities as $facility)
                <article class="card overflow-hidden p-0">
                    @if ($facility->images->isNotEmpty())
                        <div class="flex snap-x gap-1 overflow-x-auto">
                            @foreach ($facility->images as $image)
                                <img src="{{ $image->url() }}" alt="{{ $facility->name }}" class="h-48 w-72 shrink-0 snap-start object-cover" loading="lazy">
                            @endforeach
                        </div>
                    @endif
                    <div class="p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-2xl font-bold uppercase text-navy-800">{{ $facility->name }}</h3>
                                <p class="text-sm text-slate-500">
                                    {{ $facility->sports->pluck('name')->join(' · ') }} — {{ $facility->type->label() }}{{ $facility->surface ? ', '.$facility->surface : '' }}{{ $facility->capacity ? ', hasta '.$facility->capacity.' jugadores' : '' }}
                                </p>
                            </div>
                            <div class="text-right">
                                <p class="text-2xl font-bold text-navy-800">$ {{ number_format($facility->base_price, 0, ',', '.') }}</p>
                                <p class="text-xs text-slate-500">turno de {{ $facility->slot_duration_minutes }} min · precio informativo</p>
                            </div>
                        </div>

                        @if ($facility->status === \App\Enums\FacilityStatus::Maintenance)
                            <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">En mantenimiento: no disponible para reservas por ahora.</p>
                        @endif
                        @if ($facility->description)
                            <p class="mt-3 text-slate-600">{{ $facility->description }}</p>
                        @endif
                        @if ($facility->featureLabels())
                            <ul class="mt-3 flex flex-wrap gap-2 text-xs">
                                @foreach ($facility->featureLabels() as $feature)
                                    <li class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-700">{{ $feature }}</li>
                                @endforeach
                            </ul>
                        @endif

                        @if ($facility->schedules->isNotEmpty())
                            <details class="mt-4 text-sm">
                                <summary class="cursor-pointer font-semibold text-volt-600">Horarios y precios</summary>
                                <table class="mt-3 w-full text-left">
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($days as $day => $dayName)
                                            @php($ranges = $facility->schedules->where('day_of_week', $day))
                                            <tr>
                                                <th class="w-28 py-1.5 font-medium text-slate-700">{{ $dayName }}</th>
                                                <td class="py-1.5 text-slate-600">
                                                    @forelse ($ranges as $r)
                                                        <span class="mr-3 inline-block">{{ $r->opensAt() }}–{{ $r->closesAt() }}@if ($r->price !== null) <span class="text-slate-400">($ {{ number_format($r->price, 0, ',', '.') }})</span>@endif</span>
                                                    @empty
                                                        <span class="text-slate-400">Cerrado</span>
                                                    @endforelse
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </details>
                        @endif
                        @if ($club->isActive() && $facility->status === \App\Enums\FacilityStatus::Active && $facility->schedules->isNotEmpty())
                            <a href="{{ route('clubs.book', ['club' => $club, 'cancha' => $facility->slug]) }}" class="btn-primary mt-5">Ver horarios y reservar</a>
                        @endif
                    </div>
                </article>
            @empty
                <p class="card text-slate-500">Este club todavía no publicó instalaciones.</p>
            @endforelse
        </div>

        <aside class="space-y-4">
            <div class="card">
                <h2 class="text-xl font-bold uppercase text-navy-800">Contacto</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="text-slate-500">Dirección</dt><dd>{{ $club->address }}, {{ $club->city }}</dd></div>
                    @if ($club->phone)<div><dt class="text-slate-500">Teléfono</dt><dd>{{ $club->phone }}</dd></div>@endif
                    @if ($club->email)<div><dt class="text-slate-500">Email</dt><dd class="break-all">{{ $club->email }}</dd></div>@endif
                </dl>
            </div>
            @php($policy = $club->cancellationPolicy())
            <div class="card">
                <h2 class="text-xl font-bold uppercase text-navy-800">Cancelaciones</h2>
                <p class="mt-2 text-sm text-slate-600">
                    @if ($policy['allow_user_cancel'])
                        Podés cancelar desde la plataforma hasta {{ $policy['free_until_hours_before'] }} h antes del turno.
                    @else
                        Las cancelaciones se gestionan directamente con el club.
                    @endif
                </p>
                @if ($policy['notes'])<p class="mt-2 text-sm text-slate-500">{{ $policy['notes'] }}</p>@endif
            </div>
            @if ($club->description)
                <div class="card">
                    <h2 class="text-xl font-bold uppercase text-navy-800">Sobre el club</h2>
                    <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $club->description }}</p>
                </div>
            @endif
        </aside>
    </div>
@endsection
