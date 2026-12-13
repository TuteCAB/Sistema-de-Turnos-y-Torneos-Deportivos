<?php

namespace App\Actions\Clubs;

use App\Enums\ClubRole;
use App\Enums\ClubStatus;
use App\Models\Club;
use App\Models\User;
use App\Support\Audit;
use App\Support\UniqueSlug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Un usuario solicita dar de alta su club. Queda "pendiente" hasta que la
 * plataforma lo apruebe; quien lo crea pasa a ser administrador del club.
 */
class RequestClub
{
    use ClubRules;

    public const MAX_PENDING_PER_USER = 3;

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(User $user, array $input): Club
    {
        $data = Validator::make($input, $this->clubRules(), $this->clubMessages(), $this->clubAttributeNames())->validate();

        $pending = Club::where('created_by', $user->id)->where('status', ClubStatus::Pending)->count();
        if ($pending >= self::MAX_PENDING_PER_USER) {
            throw ValidationException::withMessages(['name' => 'Ya tenés '.self::MAX_PENDING_PER_USER.' solicitudes pendientes de aprobación.']);
        }

        return DB::transaction(function () use ($user, $data) {
            $club = new Club(collect($data)->except('sports')->all());
            $club->slug = UniqueSlug::for(Club::query(), $data['name']);
            $club->status = ClubStatus::Pending;
            $club->created_by = $user->id;
            $club->booking_settings = Club::DEFAULT_BOOKING_SETTINGS;
            $club->cancellation_policy = Club::DEFAULT_CANCELLATION_POLICY;
            $club->save();

            $club->sports()->sync($data['sports']);
            $club->members()->create(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
            $club->withTeam(fn () => $user->unsetRelation('roles')->assignRole(ClubRole::Admin->value));

            Audit::record('club.requested', $club, null, ['name' => $club->name], $club->id);

            return $club;
        });
    }
}
