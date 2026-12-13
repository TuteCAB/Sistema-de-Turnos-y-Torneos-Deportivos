<div>
    <x-club-header :club="$club" />

    @php
        $k = $summary['kpis'];
        $money = fn ($v) => '$ '.number_format((float) $v, 0, ',', '.');
        $pct = fn ($v) => number_format((float) $v, 1, ',', '.').' %';
        $dailyLabels = array_map(fn ($d) => \Carbon\CarbonImmutable::parse($d['date'])->format('d/m'), $summary['daily']);
    @endphp

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-3xl font-bold uppercase text-navy-800">Estadísticas</h2>
                <p class="text-sm text-slate-500">{{ $period->label() }} · datos reales del sistema · ingresos estimados (la plataforma no cobra)</p>
            </div>
        </div>

        <x-report-filters :presets="$presets" :sports="$sports" :preset="$preset" />

        {{-- Indicadores --}}
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
            <x-stat-tile label="Reservas" :value="number_format($k['effective'], 0, ',', '.')" :hint="$pct($k['online_share']).' online'" />
            <x-stat-tile label="Ocupación" :value="$pct($k['occupancy'])" :hint="number_format($k['booked_minutes'] / 60, 0, ',', '.').' h de '.number_format($k['open_minutes'] / 60, 0, ',', '.').' h abiertas'" />
            <x-stat-tile label="Ingresos estimados" :value="$money($k['income'])" hint="Confirmadas y finalizadas" />
            <x-stat-tile label="Cancelaciones" :value="$pct($k['cancellation_rate'])" :hint="$k['cancelled'].' reservas'" :tone="$k['cancellation_rate'] >= 20 ? 'warning' : 'default'" />
            <x-stat-tile label="Ausencias" :value="$pct($k['no_show_rate'])" :hint="$k['no_show'].' turnos'" :tone="$k['no_show_rate'] >= 10 ? 'warning' : 'default'" />
        </div>

        {{-- Evolución --}}
        <x-chart title="Reservas por día" type="line" label="Reservas" height="h-72"
                 :labels="$dailyLabels" :data="array_column($summary['daily'], 'reservations')" />

        <div class="grid gap-6 lg:grid-cols-2">
            <x-chart title="Ocupación por instalación" type="bar" label="Ocupación" format="percent" :horizontal="true" :max="100"
                     :labels="array_column($summary['by_facility'], 'facility')" :data="array_column($summary['by_facility'], 'occupancy')"
                     :height="count($summary['by_facility']) > 6 ? 'h-96' : 'h-64'" empty="Sin instalaciones o sin horarios en el período." />
            <x-chart title="Reservas por horario de inicio" type="bar" label="Reservas"
                     :labels="array_column($summary['by_hour'], 'hour')" :data="array_column($summary['by_hour'], 'reservations')" />
            <x-chart title="Ingresos estimados por día" type="bar" label="Ingresos estimados" format="money"
                     :labels="$dailyLabels" :data="array_column($summary['daily'], 'income')" />
            <x-chart title="Reservas por disciplina" type="bar" label="Reservas" :horizontal="true"
                     :labels="array_column($summary['by_sport'], 'sport')" :data="array_column($summary['by_sport'], 'reservations')" />
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <section class="card">
                <h3 class="text-lg font-bold uppercase text-navy-800">Origen de las reservas</h3>
                <dl class="mt-4 space-y-2 text-sm">
                    @foreach (['web' => 'Online (jugadores)', 'admin' => 'Cargadas por el club', 'tournament' => 'Partidos de torneo'] as $key => $label)
                        <div class="flex justify-between"><dt class="text-slate-600">{{ $label }}</dt><dd class="font-semibold">{{ $summary['by_source'][$key] }}</dd></div>
                    @endforeach
                </dl>
            </section>
            <section class="card">
                <h3 class="text-lg font-bold uppercase text-navy-800">Clientes frecuentes</h3>
                @if (empty($summary['top_customers']))
                    <p class="mt-4 text-sm text-slate-500">Sin reservas en el período.</p>
                @else
                    <ol class="mt-4 space-y-2 text-sm">
                        @foreach ($summary['top_customers'] as $i => $c)
                            <li class="flex justify-between gap-2">
                                <span class="truncate text-slate-700"><span class="mr-1 font-bold text-slate-400">{{ $i + 1 }}.</span>{{ $c['customer'] }}</span>
                                <span class="shrink-0 font-semibold">{{ $c['reservations'] }}@if ($c['no_shows']) <span class="text-xs font-normal text-amber-600">({{ $c['no_shows'] }} ausencias)</span>@endif</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
            <section class="card">
                <h3 class="text-lg font-bold uppercase text-navy-800">Torneos del período</h3>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-600">Torneos</dt><dd class="font-semibold">{{ $summary['tournaments']['tournaments'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-600">Inscripciones confirmadas</dt><dd class="font-semibold">{{ $summary['tournaments']['registrations'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-600">Partidos jugados</dt><dd class="font-semibold">{{ $summary['tournaments']['matches_played'] }}</dd></div>
                </dl>
            </section>
        </div>

        {{-- Detalle por instalación --}}
        <section class="card overflow-x-auto p-0">
            <h3 class="px-6 pt-5 text-lg font-bold uppercase text-navy-800">Detalle por instalación</h3>
            <table class="mt-3 min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                    <tr><th class="px-6 py-2">Instalación</th><th class="px-4 py-2 text-right">Reservas</th><th class="px-4 py-2 text-right">Horas reservadas</th><th class="px-4 py-2 text-right">Horas abiertas</th><th class="px-4 py-2 text-right">Ocupación</th><th class="px-6 py-2 text-right">Ingresos estimados</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($summary['by_facility'] as $f)
                        <tr>
                            <td class="px-6 py-2 font-medium text-slate-800">{{ $f['facility'] }}</td>
                            <td class="px-4 py-2 text-right">{{ $f['reservations'] }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($f['booked_hours'], 1, ',', '.') }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($f['open_hours'], 1, ',', '.') }}</td>
                            <td class="px-4 py-2 text-right">{{ $pct($f['occupancy']) }}</td>
                            <td class="px-6 py-2 text-right">{{ $money($f['income']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-6 text-center text-slate-500">Sin instalaciones.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- Reportes --}}
        <section class="card">
            <h3 class="text-lg font-bold uppercase text-navy-800">Reportes para descargar</h3>
            <p class="mt-1 text-sm text-slate-500">CSV con los mismos filtros de esta pantalla ({{ $period->label() }}). Se abre directo en Excel o Google Sheets.</p>
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($reports as $type => $label)
                    <a href="{{ route('club.reports', ['club' => $club, 'type' => $type] + $exportQuery) }}" class="btn-ghost">
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z"/><path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z"/></svg>
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        </section>
    </div>
</div>
