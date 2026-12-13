<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Franja horaria semanal de una instalación. Los horarios se guardan en minutos
 * desde las 00:00 (0..1440) para poder representar el cierre a las 24:00.
 */
class FacilitySchedule extends Model
{
    public const DAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 0 => 'Domingo'];

    protected $fillable = ['facility_id', 'day_of_week', 'opens_minute', 'closes_minute', 'price'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'day_of_week' => 'integer',
            'opens_minute' => 'integer',
            'closes_minute' => 'integer',
        ];
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public static function formatMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public function opensAt(): string
    {
        return self::formatMinutes($this->opens_minute);
    }

    public function closesAt(): string
    {
        return self::formatMinutes($this->closes_minute);
    }
}
