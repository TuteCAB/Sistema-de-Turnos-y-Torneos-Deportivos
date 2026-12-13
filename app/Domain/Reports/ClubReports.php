<?php

namespace App\Domain\Reports;

use App\Enums\ReservationStatus;
use App\Models\Club;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Catálogo de reportes de un club. Cada uno es un Report tabular. */
class ClubReports
{
    public const TYPES = [
        'reservas' => 'Reservas (detalle)',
        'instalaciones' => 'Uso por instalación',
        'diario' => 'Resumen diario',
        'inscripciones' => 'Inscripciones a torneos',
    ];

    public static function make(string $type, Club $club, Period $period, ?int $sportId = null): Report
    {
        $stats = new ClubStats($club, $period, $sportId);
        $base = Str::slug($club->name).'-'.$type.'-'.$period->slug();

        return match ($type) {
            'reservas' => new class($stats, $base, $club, $period) implements Report
            {
                public function __construct(private ClubStats $stats, private string $base, private Club $club, private Period $period) {}

                public function title(): string
                {
                    return "Reservas de {$this->club->name} · {$this->period->label()}";
                }

                public function filename(): string
                {
                    return $this->base;
                }

                public function headings(): array
                {
                    return ['Código', 'Fecha', 'Desde', 'Hasta', 'Instalación', 'Disciplina', 'Cliente', 'Email', 'Teléfono',
                        'Estado', 'Origen', 'Precio estimado', 'Motivo de cancelación', 'Creada'];
                }

                public function rows(): iterable
                {
                    $statuses = collect(ReservationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()]);
                    $sources = ['web' => 'Online', 'admin' => 'Cargada por el club', 'tournament' => 'Torneo', 'api' => 'API'];

                    $query = $this->stats->base()
                        ->join('facilities as f', 'f.id', '=', 'r.facility_id')
                        ->join('sports as s', 's.id', '=', 'r.sport_id')
                        ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
                        ->select(['r.id', 'r.code', 'r.starts_at', 'r.ends_at', 'f.name as facility', 's.name as sport', 'r.customer_name', 'r.customer_phone',
                            'u.first_name', 'u.last_name', 'u.email', 'u.phone', 'r.status', 'r.source', 'r.price', 'r.cancellation_reason', 'r.created_at'])
                        ->orderBy('r.starts_at')->orderBy('r.id');

                    foreach ($query->lazy(500) as $r) {
                        yield [
                            $r->code,
                            substr($r->starts_at, 0, 10),
                            substr($r->starts_at, 11, 5),
                            substr($r->ends_at, 11, 5),
                            $r->facility,
                            $r->sport,
                            $r->first_name ? trim("{$r->first_name} {$r->last_name}") : $r->customer_name,
                            $r->email,
                            $r->phone ?? $r->customer_phone,
                            $statuses[$r->status] ?? $r->status,
                            $sources[$r->source] ?? $r->source,
                            (float) $r->price,
                            $r->cancellation_reason,
                            substr($r->created_at, 0, 16),
                        ];
                    }
                }
            },

            'instalaciones' => self::table(
                "Uso por instalación · {$club->name} · {$period->label()}", $base,
                ['Instalación', 'Reservas', 'Horas reservadas', 'Horas de apertura', 'Ocupación (%)', 'Ingresos estimados'],
                fn () => array_map(fn ($f) => [$f['facility'], $f['reservations'], (float) $f['booked_hours'], (float) $f['open_hours'], (float) $f['occupancy'], (float) $f['income']], $stats->byFacility()),
            ),

            'diario' => self::table(
                "Resumen diario · {$club->name} · {$period->label()}", $base,
                ['Fecha', 'Reservas', 'Ingresos estimados'],
                fn () => array_map(fn ($d) => [$d['date'], $d['reservations'], (float) $d['income']], $stats->daily()),
            ),

            'inscripciones' => self::table(
                "Inscripciones a torneos · {$club->name} · {$period->label()}", $base,
                ['Torneo', 'Inicio', 'Categoría', 'Participante', 'Integrantes', 'Estado', 'Cabeza de serie'],
                function () use ($club, $period, $sportId) {
                    $statuses = ['incomplete' => 'Esperando compañeros', 'confirmed' => 'Confirmada', 'rejected' => 'Rechazada', 'cancelled' => 'Cancelada'];

                    return DB::table('tournament_registrations as tr')
                        ->join('tournaments as t', 't.id', '=', 'tr.tournament_id')
                        ->join('tournament_categories as c', 'c.id', '=', 'tr.tournament_category_id')
                        ->join('teams as tm', 'tm.id', '=', 'tr.team_id')
                        ->where('t.club_id', $club->id)->whereNull('t.deleted_at')
                        ->whereBetween('t.starts_on', [$period->from->toDateString(), $period->to->toDateString()])
                        ->when($sportId, fn ($q) => $q->where('t.sport_id', $sportId))
                        ->selectRaw("t.name as tournament, t.starts_on, c.name as category, tm.name as team, tr.status, tr.seed,
                            (SELECT GROUP_CONCAT(CONCAT(u.first_name, ' ', u.last_name) ORDER BY u.last_name SEPARATOR ', ')
                               FROM team_members m JOIN users u ON u.id = m.user_id WHERE m.team_id = tm.id) as members")
                        ->orderBy('t.starts_on')->orderBy('c.name')->orderBy('tm.name')->get()
                        ->map(fn ($r) => [$r->tournament, $r->starts_on, $r->category, $r->team, $r->members, $statuses[$r->status] ?? $r->status, $r->seed])
                        ->all();
                },
            ),

            default => throw new InvalidArgumentException("Reporte desconocido: {$type}"),
        };
    }

    /**
     * @param  array<int, string>  $headings
     * @param  callable(): iterable<int, array<int, mixed>>  $rows
     */
    public static function table(string $title, string $filename, array $headings, callable $rows): Report
    {
        return new class($title, $filename, $headings, $rows) implements Report
        {
            /** @var callable */
            private $rows;

            public function __construct(private string $title, private string $filename, private array $headings, callable $rows)
            {
                $this->rows = $rows;
            }

            public function title(): string
            {
                return $this->title;
            }

            public function filename(): string
            {
                return $this->filename;
            }

            public function headings(): array
            {
                return $this->headings;
            }

            public function rows(): iterable
            {
                return ($this->rows)();
            }
        };
    }
}
