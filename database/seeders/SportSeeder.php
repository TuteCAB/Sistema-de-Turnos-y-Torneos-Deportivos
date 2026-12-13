<?php

namespace Database\Seeders;

use App\Models\Sport;
use Illuminate\Database\Seeder;

/**
 * Disciplinas base de la plataforma (datos de configuración, no de demostración).
 * Es idempotente: se puede correr en producción.
 */
class SportSeeder extends Seeder
{
    public function run(): void
    {
        $level = ['key' => 'level', 'label' => 'Nivel', 'type' => 'select',
            'options' => ['Principiante', 'Intermedio', 'Avanzado', 'Competitivo']];

        $sports = [
            [
                'name' => 'Pádel', 'slug' => 'padel', 'icon' => 'padel', 'scoring_type' => 'sets',
                'default_team_size' => 2,
                'scoring_config' => ['best_of' => 3, 'games_per_set' => 6, 'tiebreak_at' => 6, 'tiebreak_to' => 7,
                    'final_set' => 'super_tiebreak', 'super_tiebreak_to' => 10],
                'profile_schema' => [
                    ['key' => 'category', 'label' => 'Categoría', 'type' => 'select',
                        'options' => ['8ª', '7ª', '6ª', '5ª', '4ª', '3ª', '2ª', '1ª']],
                    ['key' => 'position', 'label' => 'Posición habitual', 'type' => 'select',
                        'options' => ['Drive', 'Revés', 'Indistinta']],
                    ['key' => 'hand', 'label' => 'Mano dominante', 'type' => 'select',
                        'options' => ['Derecha', 'Izquierda']],
                ],
            ],
            [
                'name' => 'Fútbol', 'slug' => 'futbol', 'icon' => 'ball-football', 'scoring_type' => 'goals',
                'default_team_size' => 5,
                'scoring_config' => ['allow_draw' => true, 'points_win' => 3, 'points_draw' => 1, 'points_loss' => 0],
                'profile_schema' => [
                    ['key' => 'position', 'label' => 'Posición', 'type' => 'select',
                        'options' => ['Arquero', 'Defensor', 'Mediocampista', 'Delantero']],
                    ['key' => 'foot', 'label' => 'Pie hábil', 'type' => 'select',
                        'options' => ['Derecho', 'Izquierdo', 'Ambos']],
                ],
            ],
            [
                'name' => 'Tenis', 'slug' => 'tenis', 'icon' => 'ball-tennis', 'scoring_type' => 'sets',
                'default_team_size' => 1,
                'scoring_config' => ['best_of' => 3, 'games_per_set' => 6, 'tiebreak_at' => 6, 'tiebreak_to' => 7,
                    'final_set' => 'tiebreak'],
                'profile_schema' => [$level,
                    ['key' => 'hand', 'label' => 'Mano dominante', 'type' => 'select', 'options' => ['Derecha', 'Izquierda']],
                    ['key' => 'backhand', 'label' => 'Revés', 'type' => 'select', 'options' => ['A una mano', 'A dos manos']],
                ],
            ],
            [
                'name' => 'Básquet', 'slug' => 'basquet', 'icon' => 'ball-basketball', 'scoring_type' => 'points',
                'default_team_size' => 5,
                'scoring_config' => ['allow_draw' => false, 'points_win' => 2, 'points_loss' => 1],
                'profile_schema' => [$level,
                    ['key' => 'position', 'label' => 'Posición', 'type' => 'select',
                        'options' => ['Base', 'Escolta', 'Alero', 'Ala-pívot', 'Pívot']],
                ],
            ],
            [
                'name' => 'Vóley', 'slug' => 'voley', 'icon' => 'ball-volleyball', 'scoring_type' => 'sets',
                'default_team_size' => 6,
                'scoring_config' => ['best_of' => 5, 'points_per_set' => 25, 'final_set_points' => 15, 'win_by' => 2],
                'profile_schema' => [$level,
                    ['key' => 'position', 'label' => 'Posición', 'type' => 'select',
                        'options' => ['Armador', 'Opuesto', 'Central', 'Punta', 'Líbero']],
                ],
            ],
            [
                'name' => 'Hockey', 'slug' => 'hockey', 'icon' => 'hockey', 'scoring_type' => 'goals',
                'default_team_size' => 11,
                'scoring_config' => ['allow_draw' => true, 'points_win' => 3, 'points_draw' => 1, 'points_loss' => 0],
                'profile_schema' => [$level,
                    ['key' => 'position', 'label' => 'Posición', 'type' => 'select',
                        'options' => ['Arquero/a', 'Defensor/a', 'Volante', 'Delantero/a']],
                ],
            ],
        ];

        foreach ($sports as $i => $data) {
            Sport::updateOrCreate(['slug' => $data['slug']], $data + ['sort_order' => $i, 'is_active' => true]);
        }
    }
}
