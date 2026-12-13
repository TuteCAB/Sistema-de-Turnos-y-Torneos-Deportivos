<?php

namespace App\Actions\Facilities;

use App\Enums\FacilityStatus;
use App\Enums\FacilityType;
use App\Models\Club;
use App\Models\Facility;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Audit;
use App\Support\UniqueSlug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Alta y edición de una instalación (cancha) del club. */
class SaveFacility
{
    public const GRANULARITIES = [15, 30, 60];

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function save(User $actor, Club $club, array $input, ?Facility $facility = null): Facility
    {
        Gate::forUser($actor)->authorize('manageFacilities', $club);

        if ($facility && $facility->club_id !== $club->id) {
            throw new LogicException('La instalación no pertenece a este club.');
        }

        $clubSportIds = $club->sports()->pluck('sports.id')->all();

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:100',
                Rule::unique('facilities', 'name')->where('club_id', $club->id)->whereNull('deleted_at')->ignore($facility?->id)],
            'type' => ['required', Rule::enum(FacilityType::class)],
            'surface' => ['nullable', 'string', 'max:60'],
            'capacity' => ['nullable', 'integer', 'between:1,500'],
            'description' => ['nullable', 'string', 'max:2000'],
            'features' => ['nullable', 'array'],
            'features.*' => [Rule::in(array_keys(Facility::FEATURES))],
            'base_price' => ['required', 'numeric', 'between:0,9999999'],
            'slot_granularity_minutes' => ['required', 'integer', Rule::in(self::GRANULARITIES)],
            'slot_duration_minutes' => ['required', 'integer', 'between:15,480'],
            'status' => ['required', Rule::enum(FacilityStatus::class)],
            'sports' => ['required', 'array', 'min:1'],
            'sports.*' => ['integer', Rule::in($clubSportIds)],
        ], [
            'name.unique' => 'Ya existe una instalación con ese nombre en el club.',
            'sports.required' => 'Elegí al menos una disciplina.',
            'sports.*.in' => 'La disciplina elegida no está habilitada en el club.',
        ], [
            'name' => 'nombre', 'type' => 'tipo', 'surface' => 'superficie', 'capacity' => 'capacidad',
            'description' => 'descripción', 'base_price' => 'precio base',
            'slot_granularity_minutes' => 'intervalo de inicio', 'slot_duration_minutes' => 'duración del turno',
            'status' => 'estado', 'sports' => 'disciplinas',
        ])->after(function ($validator) use ($input) {
            $duration = (int) ($input['slot_duration_minutes'] ?? 0);
            $granularity = (int) ($input['slot_granularity_minutes'] ?? 0);

            if ($granularity > 0 && ($duration < $granularity || $duration % $granularity !== 0)) {
                $validator->errors()->add('slot_duration_minutes', 'La duración del turno tiene que ser múltiplo del intervalo de inicio.');
            }
        })->validate();

        // Cambiar la grilla de turnos con reservas futuras rompería la ocupación ya registrada.
        if ($facility && $this->futureReservations($facility) > 0
            && ((int) $data['slot_granularity_minutes'] !== $facility->slot_granularity_minutes
                || (int) $data['slot_duration_minutes'] !== $facility->slot_duration_minutes)) {
            throw ValidationException::withMessages(['slot_duration_minutes' => 'No se puede cambiar la duración ni el intervalo de turnos mientras haya reservas futuras.']);
        }

        return DB::transaction(function () use ($club, $data, $facility) {
            $isNew = ! $facility;
            $facility ??= new Facility;
            $old = $isNew ? null : $facility->only(['name', 'base_price', 'slot_duration_minutes', 'status']);

            $facility->fill(collect($data)->except('sports')->all());
            $facility->features = array_values($data['features'] ?? []);
            $facility->club_id = $club->id;

            if ($isNew || $facility->isDirty('name')) {
                $facility->slug = UniqueSlug::for(Facility::withoutGlobalScopes()->where('club_id', $club->id), $data['name'], $facility->id);
            }

            $facility->save();
            $facility->sports()->sync($data['sports']);

            Audit::record($isNew ? 'facility.created' : 'facility.updated', $facility, $old,
                $facility->only(['name', 'base_price', 'slot_duration_minutes', 'status']), $club->id);

            return $facility;
        });
    }

    private function futureReservations(Facility $facility): int
    {
        return Reservation::withoutGlobalScopes()->where('facility_id', $facility->id)
            ->occupying()->where('ends_at', '>', now())->count();
    }

    public function delete(User $actor, Club $club, Facility $facility): void
    {
        Gate::forUser($actor)->authorize('manageFacilities', $club);

        if ($facility->club_id !== $club->id) {
            throw new LogicException('La instalación no pertenece a este club.');
        }

        if ($this->futureReservations($facility) > 0) {
            throw ValidationException::withMessages(['facility' => "«{$facility->name}» tiene reservas futuras. Cancelalas o ponela en mantenimiento."]);
        }

        $facility->delete();
        Audit::record('facility.deleted', $facility, ['name' => $facility->name], null, $club->id);
    }
}
