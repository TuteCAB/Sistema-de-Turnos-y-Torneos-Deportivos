<?php

namespace App\Enums;

/** Roles asignables dentro de un club (ver RolesAndPermissionsSeeder). */
enum ClubRole: string
{
    case Admin = 'club_admin';
    case Staff = 'club_staff';
    case Organizer = 'organizer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador del club',
            self::Staff => 'Empleado',
            self::Organizer => 'Organizador de torneos',
        };
    }
}
