<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos de configuración necesarios en cualquier entorno (también producción).
 * No crea usuarios: el administrador inicial se crea con
 *   php artisan sportplanning:create-admin
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SportSeeder::class,
            RolesAndPermissionsSeeder::class,
        ]);
    }
}
