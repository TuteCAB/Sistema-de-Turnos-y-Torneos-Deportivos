<?php

namespace Database\Factories;

use App\Enums\ClubStatus;
use App\Models\Club;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Club>
 */
class ClubFactory extends Factory
{
    protected $model = Club::class;

    public function definition(): array
    {
        $name = 'Club '.fake()->unique()->lastName();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'address' => fake()->streetAddress(),
            'city' => 'Rosario',
            'province' => 'Santa Fe',
            'status' => ClubStatus::Active,
            'booking_settings' => Club::DEFAULT_BOOKING_SETTINGS,
            'cancellation_policy' => Club::DEFAULT_CANCELLATION_POLICY,
            'created_by' => User::factory(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => ClubStatus::Pending]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => ClubStatus::Suspended]);
    }
}
