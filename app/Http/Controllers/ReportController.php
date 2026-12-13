<?php

namespace App\Http\Controllers;

use App\Domain\Reports\ClubReports;
use App\Domain\Reports\Exporters\CsvExporter;
use App\Domain\Reports\Period;
use App\Domain\Reports\PlatformStats;
use App\Enums\ClubStatus;
use App\Models\Club;
use App\Models\Sport;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Descarga de reportes en CSV. Cada descarga queda en la auditoría. */
class ReportController extends Controller
{
    public function club(Request $request, Club $club, string $type, CsvExporter $exporter): StreamedResponse
    {
        Gate::authorize('viewReports', $club);
        abort_unless(array_key_exists($type, ClubReports::TYPES), 404);

        [$period, $sportId] = $this->filters($request);
        $report = ClubReports::make($type, $club, $period, $sportId);

        Audit::record('report.exported', $club, null, ['report' => $type, 'period' => $period->slug(), 'sport_id' => $sportId], $club->id);

        return $exporter->download($report);
    }

    public function platform(Request $request, CsvExporter $exporter): StreamedResponse
    {
        Gate::authorize('access-platform-admin');
        [$period, $sportId] = $this->filters($request);
        $stats = new PlatformStats($period, $sportId);

        $report = ClubReports::table(
            "Resumen por club · {$period->label()}", 'sportplanning-clubes-'.$period->slug(),
            ['Club', 'Ciudad', 'Estado', 'Instalaciones', 'Miembros', 'Reservas', 'Canceladas', 'Ingresos estimados'],
            fn () => array_map(fn ($c) => [$c['club'], $c['city'], ClubStatus::from($c['status'])->label(), $c['facilities'], $c['members'], $c['reservations'], $c['cancelled'], (float) $c['income']], $stats->byClub()),
        );

        Audit::record('report.exported', null, null, ['report' => 'platform-clubs', 'period' => $period->slug()]);

        return $exporter->download($report);
    }

    /** @return array{0: Period, 1: int|null} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'periodo' => ['nullable', 'in:'.implode(',', array_keys(Period::PRESETS))],
            'desde' => ['nullable', 'string'],
            'hasta' => ['nullable', 'string'],
            'deporte' => ['nullable', 'string', 'max:60'],
        ]);

        $period = Period::resolve($data['periodo'] ?? '30d', $data['desde'] ?? null, $data['hasta'] ?? null);
        $sportId = isset($data['deporte']) ? Sport::where('slug', $data['deporte'])->value('id') : null;

        return [$period, $sportId];
    }
}
