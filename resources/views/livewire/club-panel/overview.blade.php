<div>
    <x-club-header :club="$club" />

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6">
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="card"><p class="text-sm text-slate-500">Reservas de hoy</p><p class="mt-1 text-3xl font-bold text-navy-800">{{ $todayReservations }}</p>
                @can('manageReservations', $club) <a href="{{ route('club.reservations', $club) }}" wire:navigate class="text-xs font-semibold text-volt-600 hover:underline">Ver agenda</a> @endcan
            </div>
            <div class="card"><p class="text-sm text-slate-500">Instalaciones disponibles</p><p class="mt-1 text-3xl font-bold text-navy-800">{{ $availableCount }} <span class="text-base font-medium text-slate-400">/ {{ $facilityCount }}</span></p></div>
            <div class="card"><p class="text-sm text-slate-500">Sin horarios cargados</p><p @class(['mt-1 text-3xl font-bold', 'text-amber-600' => $withoutSchedule > 0, 'text-navy-800' => $withoutSchedule === 0])>{{ $withoutSchedule }}</p></div>
            <div class="card"><p class="text-sm text-slate-500">Miembros del equipo</p><p class="mt-1 text-3xl font-bold text-navy-800">{{ $memberCount }}</p></div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <section class="card lg:col-span-2">
                <h2 class="text-2xl font-bold uppercase text-navy-800">Primeros pasos</h2>
                <ol class="mt-4 space-y-3 text-sm">
                    <li class="flex items-start gap-3">
                        <span @class(['mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold', 'bg-emerald-100 text-emerald-700' => $facilityCount > 0, 'bg-slate-100 text-slate-500' => $facilityCount === 0])>1</span>
                        <div><p class="font-semibold text-slate-800">Cargar instalaciones</p><p class="text-slate-500">Canchas con su disciplina, precio y duración del turno.</p></div>
                    </li>
                    <li class="flex items-start gap-3">
                        <span @class(['mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold', 'bg-emerald-100 text-emerald-700' => $facilityCount > 0 && $withoutSchedule === 0, 'bg-slate-100 text-slate-500' => ! ($facilityCount > 0 && $withoutSchedule === 0)])>2</span>
                        <div><p class="font-semibold text-slate-800">Definir horarios</p><p class="text-slate-500">Franjas de apertura por día y precios por franja (por ejemplo, horario pico).</p></div>
                    </li>
                    <li class="flex items-start gap-3">
                        <span @class(['mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold', 'bg-emerald-100 text-emerald-700' => $memberCount > 1, 'bg-slate-100 text-slate-500' => $memberCount <= 1])>3</span>
                        <div><p class="font-semibold text-slate-800">Sumar a tu equipo</p><p class="text-slate-500">Empleados para gestionar reservas y organizadores de torneos.</p></div>
                    </li>
                </ol>
                @can('manageFacilities', $club)
                    <a href="{{ route('club.facilities.create', $club) }}" wire:navigate class="btn-primary mt-6">Nueva instalación</a>
                @endcan
            </section>

            <section class="card">
                <h2 class="text-2xl font-bold uppercase text-navy-800">Tu rol</h2>
                <p class="mt-2 text-slate-700">{{ $myRole?->label() ?? (auth()->user()->isPlatformAdmin() ? 'Administración de la plataforma' : 'Sin rol') }}</p>
                <h3 class="mt-6 text-lg font-bold uppercase text-navy-800">Disciplinas</h3>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($sports as $sport)
                        <span class="badge bg-navy-50 text-navy-700">{{ $sport->name }}</span>
                    @endforeach
                </div>
            </section>
        </div>

        <section class="card">
            <h2 class="text-2xl font-bold uppercase text-navy-800">Actividad reciente</h2>
            <ul class="mt-4 divide-y divide-slate-100">
                @forelse ($activity as $log)
                    <li class="flex justify-between gap-4 py-2.5 text-sm">
                        <span><span class="font-medium text-slate-800">{{ $log->user?->name ?? 'Sistema' }}</span> · {{ __('audit.'.$log->action) }}</span>
                        <span class="shrink-0 text-slate-500">{{ $log->created_at->diffForHumans() }}</span>
                    </li>
                @empty
                    <li class="py-2.5 text-sm text-slate-500">Sin actividad todavía.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
