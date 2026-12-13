<?php

namespace App\Policies;

use App\Enums\ClubStatus;
use App\Models\Club;
use App\Models\User;

/**
 * Permisos dentro de un club. El administrador de plataforma pasa por Gate::before.
 * Cada verificación recibe el club explícitamente: no depende de lo que muestre la UI
 * ni del contexto global.
 */
class ClubPolicy
{
    /** Entrar al panel del club: miembro activo, club no suspendido. */
    public function view(User $user, Club $club): bool
    {
        return $club->status !== ClubStatus::Suspended && $club->hasActiveMember($user);
    }

    public function update(User $user, Club $club): bool
    {
        return $this->view($user, $club) && $club->userCan($user, 'club.update');
    }

    public function manageFacilities(User $user, Club $club): bool
    {
        return $this->view($user, $club) && $club->userCan($user, 'facilities.manage');
    }

    public function manageReservations(User $user, Club $club): bool
    {
        return $this->view($user, $club) && $club->userCan($user, 'reservations.manage');
    }

    public function manageTournaments(User $user, Club $club): bool
    {
        return $this->view($user, $club) && $club->userCan($user, 'tournaments.manage');
    }

    public function manageResults(User $user, Club $club): bool
    {
        return $this->view($user, $club) && $club->userCan($user, 'results.manage');
    }

    public function viewReports(User $user, Club $club): bool
    {
        return $this->view($user, $club) && $club->userCan($user, 'reports.view');
    }

    public function manageMembers(User $user, Club $club): bool
    {
        return $this->view($user, $club) && $club->userCan($user, 'members.manage');
    }

    /** Solo la plataforma cambia el estado de un club (Gate::before). */
    public function changeStatus(User $user, Club $club): bool
    {
        return false;
    }
}
