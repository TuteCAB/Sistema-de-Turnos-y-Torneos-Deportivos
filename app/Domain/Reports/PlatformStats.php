<?php

namespace App\Domain\Reports;

use Illuminate\Support\Facades\DB;

/** Estadísticas generales de la plataforma (solo administración). */
class PlatformStats
{
    public function __construct(private Period $period, private ?int $sportId = null) {}

    private function reservations()
    {
        return DB::table('reservations as r')
            ->whereNotNull('r.submitted_at')
            ->whereBetween('r.starts_at', [$this->period->from, $this->period->to])
            ->when($this->sportId, fn ($q) => $q->where('r.sport_id', $this->sportId));
    }

    /** @return array<string, int|float> */
    public function kpis(): array
    {
        $r = $this->reservations()->selectRaw("
            SUM(r.status IN ('pending','confirmed','completed','no_show')) as effective,
            SUM(r.status = 'cancelled') as cancelled,
            SUM(CASE WHEN r.status IN ('confirmed','completed') THEN r.price ELSE 0 END) as income
        ")->first();

        $range = [$this->period->from, $this->period->to];

        return [
            'users_total' => DB::table('users')->whereNull('deleted_at')->count(),
            'users_new' => DB::table('users')->whereNull('deleted_at')->whereBetween('created_at', $range)->count(),
            'clubs_active' => DB::table('clubs')->whereNull('deleted_at')->where('status', 'active')->count(),
            'clubs_pending' => DB::table('clubs')->whereNull('deleted_at')->where('status', 'pending')->count(),
            'reservations' => (int) $r->effective,
            'cancelled' => (int) $r->cancelled,
            'income' => round((float) $r->income, 2),
            'tournaments' => DB::table('tournaments')->whereNull('deleted_at')->where('status', '!=', 'draft')
                ->whereBetween('starts_on', [$this->period->from->toDateString(), $this->period->to->toDateString()])
                ->when($this->sportId, fn ($q) => $q->where('sport_id', $this->sportId))->count(),
            'emails_sent' => DB::table('email_logs')->where('status', 'sent')->whereBetween('created_at', $range)->count(),
            'emails_failed' => DB::table('email_logs')->where('status', 'failed')->whereBetween('created_at', $range)->count(),
        ];
    }

    /** @return array<int, array{date: string, reservations: int}> */
    public function daily(): array
    {
        $rows = $this->reservations()->whereIn('r.status', ClubStats::EFFECTIVE)
            ->selectRaw('DATE(r.starts_at) as d, COUNT(*) as n')->groupByRaw('DATE(r.starts_at)')->pluck('n', 'd');

        return array_map(fn ($day) => ['date' => $day->toDateString(), 'reservations' => (int) ($rows[$day->toDateString()] ?? 0)], $this->period->days());
    }

    /** @return array<int, array{date: string, users: int}> */
    public function signups(): array
    {
        $rows = DB::table('users')->whereNull('deleted_at')->whereBetween('created_at', [$this->period->from, $this->period->to])
            ->selectRaw('DATE(created_at) as d, COUNT(*) as n')->groupByRaw('DATE(created_at)')->pluck('n', 'd');

        return array_map(fn ($day) => ['date' => $day->toDateString(), 'users' => (int) ($rows[$day->toDateString()] ?? 0)], $this->period->days());
    }

    /** Resumen por club (también es el reporte CSV de la plataforma). @return array<int, array<string, mixed>> */
    public function byClub(): array
    {
        $usage = $this->reservations()
            ->selectRaw("r.club_id,
                SUM(r.status IN ('pending','confirmed','completed','no_show')) as effective,
                SUM(r.status = 'cancelled') as cancelled,
                SUM(CASE WHEN r.status IN ('confirmed','completed') THEN r.price ELSE 0 END) as income")
            ->groupBy('r.club_id')->get()->keyBy('club_id');

        return DB::table('clubs as c')->whereNull('c.deleted_at')
            ->selectRaw('c.id, c.name, c.city, c.status,
                (SELECT COUNT(*) FROM facilities f WHERE f.club_id = c.id AND f.deleted_at IS NULL) as facilities,
                (SELECT COUNT(*) FROM club_members m WHERE m.club_id = c.id AND m.status = \'active\') as members')
            ->orderBy('c.name')->get()
            ->map(fn ($c) => [
                'club' => $c->name,
                'city' => $c->city,
                'status' => $c->status,
                'facilities' => (int) $c->facilities,
                'members' => (int) $c->members,
                'reservations' => (int) ($usage[$c->id]->effective ?? 0),
                'cancelled' => (int) ($usage[$c->id]->cancelled ?? 0),
                'income' => round((float) ($usage[$c->id]->income ?? 0), 2),
            ])
            ->sortByDesc('reservations')->values()->all();
    }

    /** @return array<int, array{sport: string, reservations: int}> */
    public function bySport(): array
    {
        return $this->reservations()->whereIn('r.status', ClubStats::EFFECTIVE)
            ->join('sports as s', 's.id', '=', 'r.sport_id')
            ->selectRaw('s.name as sport, COUNT(*) as reservations')->groupBy('s.name')->orderByDesc('reservations')->get()
            ->map(fn ($r) => ['sport' => $r->sport, 'reservations' => (int) $r->reservations])->all();
    }
}
