<?php

namespace App\Actions\Facilities;

use App\Models\Facility;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Reemplaza la grilla semanal de horarios de una instalación.
 * Cada día puede tener varias franjas, cada una con un precio propio opcional.
 * Reglas: formato HH:MM, cierre posterior a la apertura, alineadas al intervalo
 * de inicio, al menos un turno completo por franja y sin superposición en el día.
 */
class SaveFacilitySchedules
{
    /**
     * @param  array<int|string, array<int, array{opens_at?: string, closes_at?: string, price?: string|float|null}>>  $week  indexado por día (0..6)
     *
     * @throws ValidationException
     */
    public function save(User $actor, Facility $facility, array $week): void
    {
        Gate::forUser($actor)->authorize('manageFacilities', $facility->club);

        $errors = [];
        $rows = [];
        $granularity = $facility->slot_granularity_minutes;
        $duration = $facility->slot_duration_minutes;

        foreach ($week as $day => $ranges) {
            if (! is_numeric($day) || (int) $day < 0 || (int) $day > 6 || ! is_array($ranges)) {
                $errors['week'] = 'Día inválido.';

                continue;
            }

            $parsed = [];

            foreach (array_values($ranges) as $i => $range) {
                $key = "week.{$day}.{$i}";
                $opens = $this->minutes($range['opens_at'] ?? null);
                $closes = $this->minutes($range['closes_at'] ?? null, allowMidnight: true);
                $price = $range['price'] ?? null;

                if ($opens === null || $closes === null) {
                    $errors[$key] = 'Completá apertura y cierre con formato HH:MM.';

                    continue;
                }
                if ($closes <= $opens) {
                    $errors[$key] = 'El cierre tiene que ser posterior a la apertura (para pasar la medianoche, usá 24:00 y otra franja al día siguiente).';

                    continue;
                }
                if ($opens % $granularity !== 0 || $closes % $granularity !== 0) {
                    $errors[$key] = "Los horarios tienen que coincidir con el intervalo de {$granularity} minutos.";

                    continue;
                }
                if ($closes - $opens < $duration) {
                    $errors[$key] = "La franja tiene que permitir al menos un turno de {$duration} minutos.";

                    continue;
                }
                if ($price !== null && $price !== '' && (! is_numeric($price) || $price < 0 || $price > 9999999)) {
                    $errors[$key] = 'El precio tiene que ser un número positivo.';

                    continue;
                }

                $parsed[] = ['opens' => $opens, 'closes' => $closes, 'price' => ($price === null || $price === '') ? null : round((float) $price, 2), 'key' => $key];
            }

            usort($parsed, fn ($a, $b) => $a['opens'] <=> $b['opens']);
            for ($i = 1; $i < count($parsed); $i++) {
                if ($parsed[$i]['opens'] < $parsed[$i - 1]['closes']) {
                    $errors[$parsed[$i]['key']] = 'Esta franja se superpone con otra del mismo día.';
                }
            }

            foreach ($parsed as $p) {
                $rows[] = [
                    'facility_id' => $facility->id,
                    'day_of_week' => (int) $day,
                    'opens_minute' => $p['opens'],
                    'closes_minute' => $p['closes'],
                    'price' => $p['price'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($facility, $rows) {
            $facility->schedules()->delete();
            if ($rows) {
                DB::table('facility_schedules')->insert($rows);
            }
            Audit::record('facility.schedules_updated', $facility, null, ['ranges' => count($rows)], $facility->club_id);
        });
    }

    private function minutes(?string $value, bool $allowMidnight = false): ?int
    {
        if (! is_string($value) || ! preg_match('/^(\d{2}):(\d{2})$/', $value, $m)) {
            return null;
        }

        [$h, $min] = [(int) $m[1], (int) $m[2]];

        if ($allowMidnight && $h === 24 && $min === 0) {
            return 1440;
        }

        return ($h <= 23 && $min <= 59) ? $h * 60 + $min : null;
    }
}
