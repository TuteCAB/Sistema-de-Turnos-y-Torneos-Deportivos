<?php

namespace App\Actions\Clubs;

use App\Models\Club;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Datos del club, disciplinas ofrecidas, reglas de reserva y política de cancelación. */
class UpdateClubSettings
{
    use ClubRules;

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(User $actor, Club $club, array $input): void
    {
        Gate::forUser($actor)->authorize('update', $club);

        $rules = $this->clubRules() + [
            'booking.hold_minutes' => ['required', 'integer', 'between:5,30'],
            'booking.max_advance_days' => ['required', 'integer', 'between:1,90'],
            'booking.min_notice_minutes' => ['required', 'integer', 'between:0,1440'],
            'booking.auto_confirm' => ['required', 'boolean'],
            'cancellation.allow_user_cancel' => ['required', 'boolean'],
            'cancellation.free_until_hours_before' => ['required', 'integer', 'between:0,168'],
            'cancellation.notes' => ['nullable', 'string', 'max:500'],
        ];

        $names = $this->clubAttributeNames() + [
            'booking.hold_minutes' => 'tiempo de reserva temporal',
            'booking.max_advance_days' => 'anticipación máxima',
            'booking.min_notice_minutes' => 'anticipación mínima',
            'cancellation.free_until_hours_before' => 'horas para cancelar sin cargo',
            'cancellation.notes' => 'texto de la política',
        ];

        $data = Validator::make($input, $rules, $this->clubMessages(), $names)->validate();

        // Una disciplina que usa alguna cancha no se puede quitar del club.
        $inUse = DB::table('facility_sports')
            ->join('facilities', 'facilities.id', '=', 'facility_sports.facility_id')
            ->where('facilities.club_id', $club->id)->whereNull('facilities.deleted_at')
            ->whereNotIn('facility_sports.sport_id', $data['sports'])
            ->exists();

        if ($inUse) {
            throw ValidationException::withMessages(['sports' => 'No podés quitar una disciplina que todavía usa alguna instalación. Quitala primero de las canchas.']);
        }

        DB::transaction(function () use ($club, $data) {
            $old = $club->only(['name', 'address', 'city', 'province', 'booking_settings', 'cancellation_policy']);

            $club->fill(collect($data)->except(['sports', 'booking', 'cancellation'])->all());
            $club->booking_settings = [
                'hold_minutes' => (int) $data['booking']['hold_minutes'],
                'max_advance_days' => (int) $data['booking']['max_advance_days'],
                'min_notice_minutes' => (int) $data['booking']['min_notice_minutes'],
                'auto_confirm' => (bool) $data['booking']['auto_confirm'],
            ];
            $club->cancellation_policy = [
                'allow_user_cancel' => (bool) $data['cancellation']['allow_user_cancel'],
                'free_until_hours_before' => (int) $data['cancellation']['free_until_hours_before'],
                'notes' => $data['cancellation']['notes'] ?? null,
            ];
            $club->save();
            $club->sports()->sync($data['sports']);

            Audit::record('club.updated', $club, $old, $club->only(array_keys($old)), $club->id);
        });
    }
}
