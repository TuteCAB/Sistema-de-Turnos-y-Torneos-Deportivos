<?php

namespace App\Models;

use App\Enums\FacilityStatus;
use App\Enums\FacilityType;
use App\Models\Concerns\BelongsToClub;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Facility extends Model
{
    use BelongsToClub, HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'type', 'surface', 'capacity', 'description', 'features', 'base_price',
        'slot_duration_minutes', 'slot_granularity_minutes', 'status', 'sort_order',
    ];

    protected $attributes = [
        'status' => 'active',
        'currency' => 'ARS',
        'slot_duration_minutes' => 60,
        'slot_granularity_minutes' => 30,
    ];

    /** Características posibles de una instalación (lista cerrada, editable acá). */
    public const FEATURES = [
        'lighting' => 'Iluminación',
        'locker_rooms' => 'Vestuarios',
        'parking' => 'Estacionamiento',
        'equipment_rental' => 'Alquiler de equipamiento',
        'bar' => 'Bar / cantina',
        'accessible' => 'Acceso para personas con movilidad reducida',
    ];

    protected function casts(): array
    {
        return [
            'type' => FacilityType::class,
            'status' => FacilityStatus::class,
            'features' => 'array',
            'base_price' => 'decimal:2',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', FacilityStatus::Active);
    }

    public function sports(): BelongsToMany
    {
        return $this->belongsToMany(Sport::class, 'facility_sports');
    }

    public function images(): HasMany
    {
        return $this->hasMany(FacilityImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(FacilitySchedule::class)->orderBy('day_of_week')->orderBy('opens_minute');
    }

    /** @return array<int, string> */
    public function featureLabels(): array
    {
        return collect($this->features ?? [])->map(fn ($key) => self::FEATURES[$key] ?? null)->filter()->values()->all();
    }
}
