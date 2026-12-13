<?php

namespace App\Domain\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Validation\ValidationException;

/** Rango de fechas de un reporte (días completos, ambos extremos incluidos). */
final class Period
{
    public const MAX_DAYS = 366;

    public const PRESETS = [
        '7d' => 'Últimos 7 días',
        '30d' => 'Últimos 30 días',
        '90d' => 'Últimos 90 días',
        'month' => 'Este mes',
        'last_month' => 'Mes pasado',
        'next_30d' => 'Próximos 30 días',
        'custom' => 'Personalizado',
    ];

    private function __construct(public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    public static function between(CarbonImmutable $from, CarbonImmutable $to): self
    {
        $from = $from->startOfDay();
        $to = $to->endOfDay();

        if ($to < $from) {
            throw ValidationException::withMessages(['to' => 'La fecha final tiene que ser posterior a la inicial.']);
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'El período puede abarcar como máximo un año.']);
        }

        return new self($from, $to);
    }

    /** Desde un preset o un rango Y-m-d (personalizado). */
    public static function resolve(?string $preset, ?string $from = null, ?string $to = null): self
    {
        $today = CarbonImmutable::today();

        return match ($preset ?? '30d') {
            '7d' => self::between($today->subDays(6), $today),
            '90d' => self::between($today->subDays(89), $today),
            'month' => self::between($today->startOfMonth(), $today->endOfMonth()),
            'last_month' => self::between($today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()),
            'next_30d' => self::between($today, $today->addDays(29)),
            'custom' => self::between(self::parse($from, 'from'), self::parse($to, 'to')),
            default => self::between($today->subDays(29), $today),
        };
    }

    private static function parse(?string $value, string $field): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! strtotime($value)) {
            throw ValidationException::withMessages([$field => 'Fecha inválida (formato AAAA-MM-DD).']);
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $value);
    }

    /** @return array<int, CarbonImmutable> */
    public function days(): array
    {
        return collect(CarbonPeriod::create($this->from, '1 day', $this->to->startOfDay()))
            ->map(fn ($d) => CarbonImmutable::instance($d))->all();
    }

    public function label(): string
    {
        return $this->from->format('d/m/Y').' al '.$this->to->format('d/m/Y');
    }

    public function slug(): string
    {
        return $this->from->format('Ymd').'-'.$this->to->format('Ymd');
    }
}
