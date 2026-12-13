<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\Slot;
use App\Domain\Reports\ClubStats;
use App\Domain\Reports\Period;
use App\Enums\FacilityStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ClubResource;
use App\Http\Resources\V1\FacilityResource;
use App\Http\Resources\V1\SportResource;
use App\Models\Club;
use App\Models\Facility;
use App\Models\Sport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * @tags Clubes y disponibilidad
 */
class CatalogController extends Controller
{
    /**
     * Disciplinas.
     *
     * @unauthenticated
     */
    public function sports(): AnonymousResourceCollection
    {
        return SportResource::collection(Sport::active()->get());
    }

    /**
     * Clubes (solo los aprobados).
     *
     * @unauthenticated
     */
    public function clubs(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'sport' => ['nullable', 'string', 'max:60'],
        ]);

        $clubs = Club::active()->with('sports')
            ->withCount(['facilities' => fn ($f) => $f->where('status', FacilityStatus::Active)])
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->when($filters['city'] ?? null, fn ($q, $city) => $q->where('city', 'like', "%{$city}%"))
            ->when($filters['sport'] ?? null, fn ($q, $slug) => $q->whereHas('sports', fn ($s) => $s->where('slug', $slug)))
            ->orderBy('name')->paginate(20);

        return ClubResource::collection($clubs);
    }

    /**
     * Detalle de un club.
     *
     * @unauthenticated
     */
    public function club(Club $club): ClubResource
    {
        abort_unless($club->isActive(), 404);

        return new ClubResource($club->load('sports'));
    }

    /**
     * Instalaciones de un club.
     *
     * @unauthenticated
     */
    public function facilities(Club $club): AnonymousResourceCollection
    {
        abort_unless($club->isActive(), 404);

        return FacilityResource::collection(
            $club->facilities()->where('status', '!=', FacilityStatus::Inactive)->with(['sports', 'images'])->orderBy('sort_order')->orderBy('name')->get()
        );
    }

    /**
     * Estadísticas de un club.
     *
     * Requiere permiso de reportes en el club. Filtros: `periodo` (7d, 30d, 90d, month, last_month, next_30d, custom),
     * `desde` y `hasta` (AAAA-MM-DD, con `periodo=custom`) y `deporte` (slug). Mismas definiciones que el panel web.
     */
    public function stats(Request $request, Club $club): JsonResponse
    {
        Gate::authorize('viewReports', $club);
        $data = $request->validate([
            'periodo' => ['nullable', 'in:'.implode(',', array_keys(Period::PRESETS))],
            'desde' => ['nullable', 'string'],
            'hasta' => ['nullable', 'string'],
            'deporte' => ['nullable', 'string', 'max:60'],
        ]);

        $period = Period::resolve($data['periodo'] ?? '30d', $data['desde'] ?? null, $data['hasta'] ?? null);
        $sportId = isset($data['deporte']) ? Sport::where('slug', $data['deporte'])->value('id') : null;

        return response()->json(['data' => (new ClubStats($club, $period, $sportId))->summary()]);
    }

    /**
     * Disponibilidad de una instalación en un día.
     *
     * Estados de cada turno: `available`, `taken` (ocupado), `blocked` (bloqueado por el club)
     * y `past` (ya pasó o no respeta la anticipación mínima).
     *
     * @unauthenticated
     */
    public function availability(Request $request, Facility $facility, AvailabilityService $availability): JsonResponse
    {
        abort_unless($facility->club->isActive() && $facility->status !== FacilityStatus::Inactive, 404);

        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $date = CarbonImmutable::createFromFormat('Y-m-d', $data['date'])->startOfDay();

        return response()->json([
            'data' => [
                'facility_id' => $facility->id,
                'date' => $date->toDateString(),
                'bookable' => $facility->status === FacilityStatus::Active,
                'slots' => $availability->slotsFor($facility, $date)->map(fn (Slot $s) => $s->toArray())->values(),
            ],
        ]);
    }
}
