<?php

namespace App\Domain\Reports;

use App\Models\Club;
use App\Models\Facility;
use App\Models\FacilitySchedule;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Estadísticas de un club en un período, calculadas sobre datos reales.
 *
 * Definiciones (las mismas en pantalla, CSV y API):
 *  - Reserva: turno enviado por el jugador o cargado por el club (no cuenta los
 *    bloqueos temporales sin confirmar). Estados: pendiente del club, confirmada,
 *    finalizada, ausente o cancelada.
 *  - Reservas efectivas: todo menos canceladas.
 *  - Ingresos estimados: suma de precios de reservas confirmadas y finalizadas
 *    (informativo: la plataforma no cobra).
 *  - Ocupación: minutos reservados (efectivas) / minutos de apertura según la grilla.
 */
class ClubStats
{
    public const EFFECTIVE = ['pending', 'confirmed', 'completed', 'no_show'];

    public const BILLABLE = ['confirmed', 'completed'];

    public function __construct(private Club $club, private Period $period, private ?int $sportId = null) {}

    /** Reservas del club en el período (sin bloqueos temporales). */
    public function base(): Builder
    {
        return DB::table('reservations as r')
            ->where('r.club_id', $this->club->id)
            ->whereNotNull('r.submitted_at')
            ->whereBetween('r.starts_at', [$this->period->from, $this->period->to])
            ->when($this->sportId, fn ($q) => $q->where('r.sport_id', $this->sportId));
    }

    /** @return array<string, int|float> */
    public function kpis(): array
    {
        $row = $this->base()->selectRaw("
            SUM(r.status IN ('pending','confirmed','completed','no_show')) as effective,
            SUM(r.status = 'cancelled') as cancelled,
            SUM(r.status = 'no_show') as no_show,
            SUM(CASE WHEN r.status IN ('confirmed','completed') THEN r.price ELSE 0 END) as income,
            SUM(CASE WHEN r.status IN ('pending','confirmed','completed','no_show') THEN TIMESTAMPDIFF(MINUTE, r.starts_at, r.ends_at) ELSE 0 END) as booked_minutes,
            SUM(r.status IN ('pending','confirmed','completed','no_show') AND r.source = 'web') as online
        ")->first();

        $effective = (int) $row->effective;
        $cancelled = (int) $row->cancelled;
        $openMinutes = array_sum(array_column($this->openMinutesByFacility(), 'open_minutes'));

        return [
            'effective' => $effective,
            'cancelled' => $cancelled,
            'no_show' => (int) $row->no_show,
            'income' => round((float) $row->income, 2),
            'booked_minutes' => (int) $row->booked_minutes,
            'open_minutes' => $openMinutes,
            'occupancy' => $openMinutes > 0 ? round((int) $row->booked_minutes / $openMinutes * 100, 1) : 0.0,
            'cancellation_rate' => ($effective + $cancelled) > 0 ? round($cancelled / ($effective + $cancelled) * 100, 1) : 0.0,
            'no_show_rate' => $effective > 0 ? round((int) $row->no_show / $effective * 100, 1) : 0.0,
            'online_share' => $effective > 0 ? round((int) $row->online / $effective * 100, 1) : 0.0,
        ];
    }

    /** Serie diaria completa (días sin reservas = 0). @return array<int, array{date: string, reservations: int, income: float}> */
    public function daily(): array
    {
        $rows = $this->base()->whereIn('r.status', self::EFFECTIVE)
            ->selectRaw("DATE(r.starts_at) as d, COUNT(*) as n, SUM(CASE WHEN r.status IN ('confirmed','completed') THEN r.price ELSE 0 END) as income")
            ->groupByRaw('DATE(r.starts_at)')->get()->keyBy('d');

        return array_map(fn ($day) => [
            'date' => $day->toDateString(),
            'reservations' => (int) ($rows[$day->toDateString()]->n ?? 0),
            'income' => round((float) ($rows[$day->toDateString()]->income ?? 0), 2),
        ], $this->period->days());
    }

    /** Reservas por hora de inicio. @return array<int, array{hour: string, reservations: int}> */
    public function byHour(): array
    {
        $rows = $this->base()->whereIn('r.status', self::EFFECTIVE)
            ->selectRaw('HOUR(r.starts_at) as h, COUNT(*) as n')->groupByRaw('HOUR(r.starts_at)')->pluck('n', 'h');

        if ($rows->isEmpty()) {
            return [];
        }

        return array_map(fn ($h) => ['hour' => sprintf('%02d:00', $h), 'reservations' => (int) ($rows[$h] ?? 0)],
            range((int) $rows->keys()->min(), (int) $rows->keys()->max()));
    }

    /** Uso por instalación. @return array<int, array<string, mixed>> */
    public function byFacility(): array
    {
        $usage = $this->base()->whereIn('r.status', self::EFFECTIVE)
            ->selectRaw("r.facility_id, COUNT(*) as n, SUM(TIMESTAMPDIFF(MINUTE, r.starts_at, r.ends_at)) as minutes,
                SUM(CASE WHEN r.status IN ('confirmed','completed') THEN r.price ELSE 0 END) as income")
            ->groupBy('r.facility_id')->get()->keyBy('facility_id');

        return collect($this->openMinutesByFacility())->map(function ($f) use ($usage) {
            $u = $usage[$f['id']] ?? null;
            $booked = (int) ($u->minutes ?? 0);

            return [
                'facility' => $f['name'],
                'reservations' => (int) ($u->n ?? 0),
                'booked_hours' => round($booked / 60, 1),
                'open_hours' => round($f['open_minutes'] / 60, 1),
                'occupancy' => $f['open_minutes'] > 0 ? round($booked / $f['open_minutes'] * 100, 1) : 0.0,
                'income' => round((float) ($u->income ?? 0), 2),
            ];
        })->sortByDesc('occupancy')->values()->all();
    }

    /** @return array<int, array{sport: string, reservations: int}> */
    public function bySport(): array
    {
        return $this->base()->whereIn('r.status', self::EFFECTIVE)
            ->join('sports as s', 's.id', '=', 'r.sport_id')
            ->selectRaw('s.name as sport, COUNT(*) as reservations')->groupBy('s.name')
            ->orderByDesc('reservations')->get()
            ->map(fn ($r) => ['sport' => $r->sport, 'reservations' => (int) $r->reservations])->all();
    }

    /** @return array<string, int> */
    public function bySource(): array
    {
        $rows = $this->base()->whereIn('r.status', self::EFFECTIVE)->selectRaw('r.source, COUNT(*) as n')->groupBy('r.source')->pluck('n', 'source');

        return ['web' => (int) ($rows['web'] ?? 0), 'admin' => (int) ($rows['admin'] ?? 0), 'tournament' => (int) ($rows['tournament'] ?? 0)];
    }

    /** Clientes con más reservas (con cuenta o cargados por el club). @return array<int, array<string, mixed>> */
    public function topCustomers(int $limit = 5): array
    {
        return $this->base()->whereIn('r.status', self::EFFECTIVE)->where('r.source', '!=', 'tournament')
            ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->selectRaw("COALESCE(CONCAT(u.first_name, ' ', u.last_name), r.customer_name, 'Sin nombre') as customer, COUNT(*) as reservations,
                SUM(r.status = 'no_show') as no_shows")
            ->groupByRaw("COALESCE(CONCAT(u.first_name, ' ', u.last_name), r.customer_name, 'Sin nombre')")
            ->orderByDesc('reservations')->limit($limit)->get()
            ->map(fn ($r) => ['customer' => $r->customer, 'reservations' => (int) $r->reservations, 'no_shows' => (int) $r->no_shows])->all();
    }

    /** Torneos que empiezan en el período. @return array<string, int> */
    public function tournaments(): array
    {
        $ids = DB::table('tournaments')->where('club_id', $this->club->id)->whereNull('deleted_at')
            ->whereBetween('starts_on', [$this->period->from->toDateString(), $this->period->to->toDateString()])
            ->when($this->sportId, fn ($q) => $q->where('sport_id', $this->sportId))
            ->pluck('id');

        return [
            'tournaments' => $ids->count(),
            'registrations' => DB::table('tournament_registrations')->whereIn('tournament_id', $ids)->where('status', 'confirmed')->count(),
            'matches_played' => DB::table('tournament_matches')->whereIn('tournament_id', $ids)->whereIn('status', ['played', 'walkover'])->count(),
        ];
    }

    /**
     * Minutos de apertura por instalación según la grilla semanal y los días del período.
     *
     * @return array<int, array{id: int, name: string, open_minutes: int}>
     */
    public function openMinutesByFacility(): array
    {
        $facilities = Facility::withoutGlobalScopes()->where('club_id', $this->club->id)
            ->when($this->sportId, fn ($q) => $q->whereHas('sports', fn ($s) => $s->whereKey($this->sportId)))
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);

        $minutesPerWeekday = FacilitySchedule::whereIn('facility_id', $facilities->pluck('id'))
            ->selectRaw('facility_id, day_of_week, SUM(closes_minute - opens_minute) as minutes')
            ->groupBy('facility_id', 'day_of_week')->get()
            ->groupBy('facility_id');

        $weekdayCount = collect($this->period->days())->countBy(fn ($d) => $d->dayOfWeek);

        return $facilities->map(fn ($f) => [
            'id' => $f->id,
            'name' => $f->name,
            'open_minutes' => (int) ($minutesPerWeekday[$f->id] ?? collect())->sum(fn ($row) => $row->minutes * ($weekdayCount[$row->day_of_week] ?? 0)),
        ])->all();
    }

    /** Todo junto (pantalla y API). @return array<string, mixed> */
    public function summary(): array
    {
        return [
            'period' => ['from' => $this->period->from->toDateString(), 'to' => $this->period->to->toDateString()],
            'kpis' => $this->kpis(),
            'daily' => $this->daily(),
            'by_hour' => $this->byHour(),
            'by_facility' => $this->byFacility(),
            'by_sport' => $this->bySport(),
            'by_source' => $this->bySource(),
            'top_customers' => $this->topCustomers(),
            'tournaments' => $this->tournaments(),
        ];
    }
}
