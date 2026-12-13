<div class="mx-auto max-w-7xl space-y-6 px-4 py-10 sm:px-6">
    @php
        $money = fn ($v) => '$ '.number_format((float) $v, 0, ',', '.');
        $labels = array_map(fn ($d) => \Carbon\CarbonImmutable::parse($d['date'])->format('d/m'), $daily);
        $topClubs = array_slice(array_filter($byClub, fn ($c) => $c['reservations'] > 0), 0, 10);
    @endphp

    <div>
        <a href="{{ route('platform.dashboard') }}" class="text-sm font-medium text-volt-600 hover:underline">← Plataforma</a>
        <h1 class="mt-1 text-4xl font-bold uppercase text-navy-800">Estadísticas</h1>
        <p class="text-sm text-slate-500">{{ $period->label() }} · todos los clubes</p>
    </div>

    <x-report-filters :presets="$presets" :sports="$sports" :preset="$preset">
        <a href="{{ route('platform.reports', $exportQuery) }}" class="btn-ghost ml-auto">Descargar resumen por club (CSV)</a>
    </x-report-filters>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-3">
        <x-stat-tile label="Usuarios" :value="number_format($kpis['users_total'], 0, ',', '.')" :hint="'+'.$kpis['users_new'].' en el período'" />
        <x-stat-tile label="Clubes activos" :value="$kpis['clubs_active']" :hint="$kpis['clubs_pending'].' pendientes de aprobación'" :tone="$kpis['clubs_pending'] ? 'warning' : 'default'" />
        <x-stat-tile label="Reservas" :value="number_format($kpis['reservations'], 0, ',', '.')" :hint="$kpis['cancelled'].' canceladas'" />
        <x-stat-tile label="Ingresos estimados" :value="$money($kpis['income'])" hint="Suma informativa de todos los clubes" />
        <x-stat-tile label="Torneos" :value="$kpis['tournaments']" hint="Publicados que empiezan en el período" />
        <x-stat-tile label="Correos enviados" :value="number_format($kpis['emails_sent'], 0, ',', '.')" :hint="$kpis['emails_failed'].' con error'" :tone="$kpis['emails_failed'] ? 'warning' : 'default'" />
    </div>

    <x-chart title="Reservas por día (todos los clubes)" type="line" label="Reservas" height="h-72"
             :labels="$labels" :data="array_column($daily, 'reservations')" />

    <div class="grid gap-6 lg:grid-cols-2">
        <x-chart title="Clubes con más reservas" type="bar" label="Reservas" :horizontal="true"
                 :labels="array_column($topClubs, 'club')" :data="array_column($topClubs, 'reservations')"
                 :height="count($topClubs) > 6 ? 'h-96' : 'h-64'" />
        <x-chart title="Nuevos usuarios por día" type="bar" label="Usuarios nuevos"
                 :labels="$labels" :data="array_column($signups, 'users')" />
        <x-chart title="Reservas por disciplina" type="bar" label="Reservas" :horizontal="true"
                 :labels="array_column($bySport, 'sport')" :data="array_column($bySport, 'reservations')" />
    </div>

    <section class="card overflow-x-auto p-0">
        <h2 class="px-6 pt-5 text-lg font-bold uppercase text-navy-800">Resumen por club</h2>
        <table class="mt-3 min-w-full divide-y divide-slate-100 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                <tr><th class="px-6 py-2">Club</th><th class="px-4 py-2">Estado</th><th class="px-4 py-2 text-right">Instalaciones</th><th class="px-4 py-2 text-right">Miembros</th><th class="px-4 py-2 text-right">Reservas</th><th class="px-4 py-2 text-right">Canceladas</th><th class="px-6 py-2 text-right">Ingresos estimados</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($byClub as $c)
                    <tr>
                        <td class="px-6 py-2"><span class="font-medium text-slate-800">{{ $c['club'] }}</span> <span class="text-slate-400">· {{ $c['city'] }}</span></td>
                        <td class="px-4 py-2">@php($st = \App\Enums\ClubStatus::from($c['status']))<span class="badge {{ $st->badgeClasses() }}">{{ $st->label() }}</span></td>
                        <td class="px-4 py-2 text-right">{{ $c['facilities'] }}</td>
                        <td class="px-4 py-2 text-right">{{ $c['members'] }}</td>
                        <td class="px-4 py-2 text-right">{{ $c['reservations'] }}</td>
                        <td class="px-4 py-2 text-right">{{ $c['cancelled'] }}</td>
                        <td class="px-6 py-2 text-right">{{ $money($c['income']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-6 py-6 text-center text-slate-500">No hay clubes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>
