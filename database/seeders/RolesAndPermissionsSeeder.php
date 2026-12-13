<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles por club (spatie "teams": club_id). Los roles se definen una sola vez
 * (club_id null) y se ASIGNAN dentro de cada club. El jugador no necesita rol.
 * El administrador de plataforma se maneja con users.is_platform_admin.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public const ROLES = [
        'club_admin' => [
            'club.update', 'members.manage', 'facilities.manage', 'reservations.manage',
            'tournaments.manage', 'results.manage', 'reports.view',
        ],
        'club_staff' => ['reservations.manage', 'reports.view'],
        'organizer' => ['tournaments.manage', 'results.manage'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        $all = collect(self::ROLES)->flatten()->unique();
        foreach ($all as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (self::ROLES as $roleName => $permissions) {
            $role = Role::query()->whereNull(config('permission.column_names.team_foreign_key'))
                ->where('name', $roleName)->where('guard_name', 'web')->first()
                ?? Role::create(['name' => $roleName, 'guard_name' => 'web']);

            $role->syncPermissions($permissions);
        }
    }
}
