<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Reservations\BookReservation;
use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\ManageClubReservations;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ReservationResource;
use App\Models\Club;
use App\Models\Reservation;
use App\Models\Sport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * @tags Reservas
 */
class ReservationController extends Controller
{
    /**
     * Tomar un horario.
     *
     * Reserva el turno por unos minutos (`hold_expires_at`) hasta que se confirme con
     * `POST /reservations/{code}/confirm`. Si el horario ya fue tomado responde **409**
     * con `code: slot_unavailable`. Requiere email verificado.
     */
    public function store(Request $request, BookReservation $action): JsonResponse
    {
        $data = $request->validate([
            'facility_id' => ['required', 'integer'],
            'sport' => ['required', 'string', Rule::exists('sports', 'slug')],
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
        ]);

        $reservation = $action->hold(
            $request->user(),
            (int) $data['facility_id'],
            Sport::where('slug', $data['sport'])->value('id'),
            CarbonImmutable::createFromFormat('Y-m-d H:i', $data['starts_at']),
        );

        return (new ReservationResource($reservation->load(['club', 'facility', 'sport'])))->response()->setStatusCode(201);
    }

    /** Confirmar un horario tomado. */
    public function confirm(Request $request, Reservation $reservation, BookReservation $action): ReservationResource
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:500']]);

        return new ReservationResource($action->confirm($request->user(), $reservation, $data['notes'] ?? null)->load(['club', 'facility', 'sport']));
    }

    /**
     * Cancelar.
     *
     * El titular puede cancelar según la política del club. Un miembro del club con permiso
     * de reservas puede cancelar cualquier reserva del club indicando `reason`.
     */
    public function cancel(Request $request, Reservation $reservation, CancelReservation $action): ReservationResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:190']]);
        $user = $request->user();

        if ($reservation->user_id === $user->id) {
            $action->byUser($user, $reservation, $data['reason'] ?? null);
        } else {
            $action->byClub($user, $reservation, (string) ($data['reason'] ?? ''));
        }

        return new ReservationResource($reservation->fresh()->load(['club', 'facility', 'sport']));
    }

    /**
     * Reservas del club (agenda).
     *
     * Requiere permiso de gestión de reservas en el club.
     */
    public function clubIndex(Request $request, Club $club): AnonymousResourceCollection
    {
        Gate::authorize('manageReservations', $club);

        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'facility_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_column(ReservationStatus::cases(), 'value'))],
        ]);
        $day = CarbonImmutable::createFromFormat('Y-m-d', $data['date'] ?? now()->toDateString())->startOfDay();

        return ReservationResource::collection(
            Reservation::withoutGlobalScopes()->where('club_id', $club->id)->whereNotNull('submitted_at')
                ->where('starts_at', '>=', $day)->where('starts_at', '<', $day->addDay())
                ->when($data['facility_id'] ?? null, fn ($q, $id) => $q->where('facility_id', $id))
                ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->with(['club', 'facility', 'sport', 'user'])->orderBy('starts_at')->paginate(50)
        );
    }

    /**
     * Cargar una reserva manual (el club).
     *
     * Para un cliente con cuenta (`customer_email`) o sin cuenta (`customer_name`, `customer_phone`). Queda confirmada.
     */
    public function clubStore(Request $request, Club $club, ManageClubReservations $action): JsonResponse
    {
        $reservation = $action->createManual($request->user(), $club, $request->only([
            'facility_id', 'sport_id', 'starts_at', 'customer_email', 'customer_name', 'customer_phone', 'notes',
        ]));

        return (new ReservationResource($reservation->load(['club', 'facility', 'sport', 'user'])))->response()->setStatusCode(201);
    }
}
