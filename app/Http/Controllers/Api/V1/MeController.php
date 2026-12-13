<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\NotificationResource;
use App\Http\Resources\V1\RegistrationResource;
use App\Http\Resources\V1\ReservationResource;
use App\Http\Resources\V1\UserResource;
use App\Models\Reservation;
use App\Models\TournamentRegistration;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * @tags Mi cuenta
 */
class MeController extends Controller
{
    /** Mis datos. */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Actualizar mis datos.
     *
     * Si cambia el email, se pide verificarlo de nuevo.
     */
    public function update(Request $request, UpdateUserProfileInformation $updater): UserResource
    {
        $user = $request->user();
        $updater->update($user, $request->only(['first_name', 'last_name', 'email', 'phone', 'city', 'province']) + $user->only(['first_name', 'last_name', 'email']));

        return new UserResource($user->fresh());
    }

    /** Preferencias de correo por categoría. */
    public function updatePreferences(Request $request): UserResource
    {
        $data = $request->validate(collect(User::EMAIL_CATEGORIES)->keys()->mapWithKeys(fn ($k) => [$k => ['sometimes', 'boolean']])->all());

        $user = $request->user();
        $current = collect(User::EMAIL_CATEGORIES)->keys()->mapWithKeys(fn ($k) => [$k => $user->wantsEmail($k)])->all();
        $user->forceFill(['notification_preferences' => array_merge($current, array_map('boolval', $data))])->save();

        return new UserResource($user);
    }

    /**
     * Mis reservas.
     *
     * `scope=upcoming` (por defecto) o `history`.
     */
    public function reservations(Request $request): AnonymousResourceCollection
    {
        $request->validate(['scope' => ['nullable', Rule::in(['upcoming', 'history'])]]);
        $upcoming = $request->query('scope', 'upcoming') === 'upcoming';

        $query = Reservation::withoutGlobalScopes()->where('user_id', $request->user()->id)
            ->whereNotNull('submitted_at')->with(['club', 'facility', 'sport']);

        $upcoming
            ? $query->whereIn('status', ReservationStatus::ACTIVE)->where('ends_at', '>', now())->orderBy('starts_at')
            : $query->where(fn ($q) => $q->whereNotIn('status', ReservationStatus::ACTIVE)->orWhere('ends_at', '<=', now()))->orderByDesc('starts_at');

        return ReservationResource::collection($query->paginate(20));
    }

    /** Mis inscripciones a torneos (incluye invitaciones pendientes). */
    public function registrations(Request $request): AnonymousResourceCollection
    {
        $id = $request->user()->id;

        return RegistrationResource::collection(
            TournamentRegistration::whereHas('team.members', fn ($m) => $m->where('user_id', $id))
                ->with(['tournament', 'category', 'team.members.user'])->latest()->paginate(20)
        );
    }

    /** Mis avisos. `unread=1` para ver solo los no leídos. */
    public function notifications(Request $request): AnonymousResourceCollection
    {
        $query = $request->user()->notifications()->latest();
        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        return NotificationResource::collection($query->paginate(20))->additional([
            'meta' => ['unread_count' => $request->user()->unreadNotifications()->count()],
        ]);
    }

    /** Marcar un aviso como leído. */
    public function readNotification(Request $request, string $id): NotificationResource
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return new NotificationResource($notification);
    }

    /** Marcar todos los avisos como leídos. */
    public function readAllNotifications(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(null, 204);
    }
}
