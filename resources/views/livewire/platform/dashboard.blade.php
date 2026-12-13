<div class="mx-auto max-w-7xl space-y-8 px-4 py-10 sm:px-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-semibold uppercase tracking-widest text-volt-600">Administración general</p>
            <h1 class="text-4xl font-bold uppercase text-navy-800">Plataforma</h1>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('platform.clubs') }}" class="btn-primary">Clubes @if ($stats['clubs_pending']) <span class="rounded-full bg-white/20 px-2 text-xs">{{ $stats['clubs_pending'] }} pendientes</span> @endif</a>
            <a href="{{ route('platform.users') }}" class="btn-dark">Usuarios</a>
            <a href="{{ route('platform.stats') }}" class="btn-dark">Estadísticas</a>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ([
            ['Clubes activos', $stats['clubs_active']],
            ['Clubes pendientes', $stats['clubs_pending']],
            ['Usuarios', $stats['users']],
            ['Email verificado', $stats['verified']],
            ['Nuevos (7 días)', $stats['new_7d']],
            ['Suspendidos', $stats['suspended']],
            ['Disciplinas activas', $stats['sports']],
        ] as [$label, $value])
            <div class="card">
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-3xl font-bold text-navy-800">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2 class="text-2xl font-bold uppercase text-navy-800">Últimos registros</h2>
            <ul class="mt-4 divide-y divide-slate-100">
                @forelse ($recentUsers as $u)
                    <li class="flex items-center justify-between py-3 text-sm">
                        <div>
                            <p class="font-medium text-slate-800">{{ $u->name }}</p>
                            <p class="text-slate-500">{{ $u->email }}</p>
                        </div>
                        <span class="text-slate-500">{{ $u->created_at->diffForHumans() }}</span>
                    </li>
                @empty
                    <li class="py-3 text-sm text-slate-500">Todavía no hay usuarios.</li>
                @endforelse
            </ul>
        </section>

        <section class="card">
            <h2 class="text-2xl font-bold uppercase text-navy-800">Actividad reciente</h2>
            <ul class="mt-4 divide-y divide-slate-100">
                @forelse ($recentActivity as $log)
                    <li class="py-3 text-sm">
                        <p class="text-slate-800"><span class="font-medium">{{ $log->user?->name ?? 'Sistema' }}</span> · {{ __('audit.'.$log->action) }}</p>
                        <p class="text-slate-500">{{ $log->created_at->diffForHumans() }}</p>
                    </li>
                @empty
                    <li class="py-3 text-sm text-slate-500">Sin actividad registrada.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
