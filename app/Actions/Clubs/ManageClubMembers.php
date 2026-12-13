<?php

namespace App\Actions\Clubs;

use App\Enums\ClubRole;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\User;
use App\Notifications\AddedToClub;
use App\Support\Audit;
use App\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Empleados y permisos del club. Por ahora se suman usuarios ya registrados
 * (la invitación por correo llega con las notificaciones del Sprint 5).
 */
class ManageClubMembers
{
    public function add(User $actor, Club $club, string $email, ClubRole $role): ClubMember
    {
        Gate::forUser($actor)->authorize('manageMembers', $club);

        $user = User::where('email', mb_strtolower(trim($email)))->first();

        if (! $user) {
            throw ValidationException::withMessages(['email' => 'No hay ninguna cuenta con ese email. La persona tiene que registrarse primero.']);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['email' => 'Esa cuenta está suspendida.']);
        }

        return DB::transaction(function () use ($club, $user, $role) {
            $member = ClubMember::withoutGlobalScopes()->firstOrNew(['club_id' => $club->id, 'user_id' => $user->id]);

            if ($member->exists && $member->status === 'active') {
                throw ValidationException::withMessages(['email' => 'Esa persona ya es miembro del club.']);
            }

            $member->fill(['status' => 'active', 'joined_at' => now()])->save();
            $club->withTeam(fn () => $user->unsetRelation('roles')->syncRoles([$role->value]));

            Audit::record('club.member_added', $user, null, ['role' => $role->value], $club->id);
            Notify::send($user, new AddedToClub($club, $role));

            return $member;
        });
    }

    public function changeRole(User $actor, Club $club, User $member, ClubRole $role): void
    {
        Gate::forUser($actor)->authorize('manageMembers', $club);
        $this->ensureMember($club, $member);

        $current = $club->roleOf($member);
        if ($current === $role) {
            return;
        }

        if ($current === ClubRole::Admin) {
            $this->ensureAnotherAdmin($club, $member);
        }

        $club->withTeam(fn () => $member->unsetRelation('roles')->syncRoles([$role->value]));
        Audit::record('club.member_role_changed', $member, ['role' => $current?->value], ['role' => $role->value], $club->id);
    }

    public function remove(User $actor, Club $club, User $member): void
    {
        Gate::forUser($actor)->authorize('manageMembers', $club);
        $this->ensureMember($club, $member);

        if ($club->roleOf($member) === ClubRole::Admin) {
            $this->ensureAnotherAdmin($club, $member);
        }

        DB::transaction(function () use ($club, $member) {
            ClubMember::withoutGlobalScopes()->where('club_id', $club->id)->where('user_id', $member->id)
                ->update(['status' => 'removed']);
            $club->withTeam(fn () => $member->unsetRelation('roles')->syncRoles([]));

            Audit::record('club.member_removed', $member, null, null, $club->id);
        });
    }

    private function ensureMember(Club $club, User $user): void
    {
        if (! $club->hasActiveMember($user)) {
            throw ValidationException::withMessages(['member' => 'Esa persona no es miembro del club.']);
        }
    }

    /** Un club nunca puede quedarse sin administrador. */
    private function ensureAnotherAdmin(Club $club, User $leaving): void
    {
        $admins = $club->members()->where('status', 'active')->where('user_id', '!=', $leaving->id)->with('user')->get()
            ->filter(fn (ClubMember $m) => $club->roleOf($m->user) === ClubRole::Admin);

        if ($admins->isEmpty()) {
            throw ValidationException::withMessages(['member' => 'El club tiene que tener al menos un administrador.']);
        }
    }
}
