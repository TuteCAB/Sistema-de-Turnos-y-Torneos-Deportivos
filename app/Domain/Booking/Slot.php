<?php

namespace App\Domain\Booking;

use Carbon\CarbonImmutable;

/** Un turno posible de una instalación en una fecha. */
final class Slot
{
    public const AVAILABLE = 'available';

    public const TAKEN = 'taken';

    public const BLOCKED = 'blocked';

    public const PAST = 'past';         // ya pasó o no respeta la anticipación mínima

    public function __construct(
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly string $price,
        public readonly string $status,
    ) {}

    public function isAvailable(): bool
    {
        return $this->status === self::AVAILABLE;
    }

    public function label(): string
    {
        return $this->start->format('H:i');
    }

    /** @return array{start: string, end: string, price: string, status: string} */
    public function toArray(): array
    {
        return [
            'start' => $this->start->format('Y-m-d H:i'),
            'end' => $this->end->format('Y-m-d H:i'),
            'price' => $this->price,
            'status' => $this->status,
        ];
    }
}
