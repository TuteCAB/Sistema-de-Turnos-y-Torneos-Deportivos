<?php

namespace Tests\Concerns;

use App\Enums\ClubRole;
use App\Models\Club;
use App\Models\Facility;
use App\Models\Sport;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SportSeeder;

trait CreatesClubs
{
    protected function seedBase(): void
    {
        $this->seed([SportSeeder::class, RolesAndPermissionsSeeder::class]);
    }

    protected function sport(string $slug = 'padel'): Sport
    {
        return Sport::firstWhere('slug', $slug);
    }

    /** Club activo con disciplinas y un usuario con el rol indicado. */
    protected function clubWith(ClubRole $role = ClubRole::Admin, array $clubState = [], ?User $user = null): array
    {
        $user ??= User::factory()->create();
        $club = Club::factory()->create($clubState + ['created_by' => $user->id]);
        $club->sports()->sync([$this->sport('padel')->id, $this->sport('futbol')->id]);
        $this->addMember($club, $user, $role);

        return [$club, $user];
    }

    protected function addMember(Club $club, User $user, ClubRole $role): void
    {
        $club->members()->create(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $club->withTeam(fn () => $user->unsetRelation('roles')->assignRole($role->value));
    }

    /**
     * Cancha abierta todos los días 08:00–23:00 (precio base 20.000) con franja
     * nocturna 18:00–23:00 a 30.000. Turnos de 60 min cada 30 min.
     */
    protected function bookableFacility(Club $club, array $state = []): Facility
    {
        $facility = $this->facilityFor($club, $state + ['slot_duration_minutes' => 60, 'slot_granularity_minutes' => 30, 'base_price' => 20000]);

        foreach (range(0, 6) as $day) {
            $facility->schedules()->create(['day_of_week' => $day, 'opens_minute' => 8 * 60, 'closes_minute' => 18 * 60]);
            $facility->schedules()->create(['day_of_week' => $day, 'opens_minute' => 18 * 60, 'closes_minute' => 23 * 60, 'price' => 30000]);
        }

        return $facility;
    }

    protected function facilityFor(Club $club, array $state = []): Facility
    {
        $facility = Facility::factory()->create($state + ['club_id' => $club->id]);
        $facility->sports()->sync([$this->sport('padel')->id]);

        return $facility;
    }
}
