<?php

namespace Database\Factories;

use App\Models\Club;
use App\Models\Facility;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Facility>
 */
class FacilityFactory extends Factory
{
    protected $model = Facility::class;

    public function definition(): array
    {
        $name = 'Cancha '.fake()->unique()->numberBetween(1, 9999);

        return [
            'club_id' => Club::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'type' => 'outdoor',
            'base_price' => 20000,
            'slot_duration_minutes' => 60,
            'slot_granularity_minutes' => 30,
            'status' => 'active',
        ];
    }
}
