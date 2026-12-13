<?php

namespace App\Domain\Booking;

use App\Enums\FacilityStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\SlotUnavailableException;
use App\Models\Facility;
use App\Models\FacilityBlock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Calcula los turnos de una instalación a partir de su grilla semanal, los
 * bloqueos y las reservas vigentes. Es la ÚNICA fuente de verdad sobre qué se
 * puede reservar: la usan el calendario, el panel del club y la creación de reservas.
 */
class AvailabilityService
{
    /** @return Collection<int, Slot> */
    public function slotsFor(Facility $facility, CarbonImmutable $date, ?CarbonImmutable $now = null): Collection
    {
        $now ??= CarbonImmutable::now();
        $day = $date->startOfDay();
        $settings = $facility->club->bookingSettings();
        $earliest = $now->addMinutes((int) $settings['min_notice_minutes']);

        $ranges = $facility->schedules()->where('day_of_week', $day->dayOfWeek)->orderBy('opens_minute')->get();
        if ($ranges->isEmpty()) {
            return collect();
        }

        $duration = $facility->slot_duration_minutes;
        $step = $facility->slot_granularity_minutes;
        $taken = $this->takenIntervals($facility, $day, $day->addDay());
        $blocks = $this->blocksFor($facility, $day, $day->addDay());

        $slots = collect();
        foreach ($ranges as $range) {
            for ($m = $range->opens_minute; $m + $duration <= $range->closes_minute; $m += $step) {
                $start = $day->addMinutes($m);
                $end = $start->addMinutes($duration);

                $status = match (true) {
                    $start < $earliest => Slot::PAST,
                    $this->overlapsAny($start, $end, $blocks) => Slot::BLOCKED,
                    $this->overlapsTaken($start, $end, $taken) => Slot::TAKEN,
                    default => Slot::AVAILABLE,
                };

                $price = $range->price ?? $facility->base_price;
                $slots->push(new Slot($start, $end, number_format((float) $price, 2, '.', ''), $status));
            }
        }

        return $slots;
    }

    /**
     * Valida que un turno se pueda reservar y devuelve fin y precio.
     * Se llama DENTRO de la transacción, con la instalación bloqueada (FOR UPDATE).
     *
     * @return array{end: CarbonImmutable, price: string}
     *
     * @throws ValidationException
     */
    public function assertBookable(Facility $facility, CarbonImmutable $start, bool $byClub = false): array
    {
        $club = $facility->club;
        $settings = $club->bookingSettings();
        $now = CarbonImmutable::now();

        $fail = fn (string $message) => throw ValidationException::withMessages(['slot' => $message]);

        if (! $club->isActive()) {
            $fail('El club no está habilitado para recibir reservas.');
        }
        if ($facility->status !== FacilityStatus::Active) {
            $fail('La instalación no está disponible para reservas.');
        }
        if (! $byClub) {
            if ($start->startOfDay() > $now->startOfDay()->addDays((int) $settings['max_advance_days'])) {
                $fail("Solo se puede reservar con hasta {$settings['max_advance_days']} días de anticipación.");
            }
        }

        $slot = $this->slotsFor($facility, $start, $byClub ? $now->subMinutes((int) $settings['min_notice_minutes']) : $now)
            ->first(fn (Slot $s) => $s->start->equalTo($start));

        if (! $slot) {
            $fail('Ese horario no existe en la grilla de la instalación.');
        }

        match ($slot->status) {
            Slot::PAST => $fail($start < $now ? 'Ese horario ya pasó.' : "Las reservas se hacen con al menos {$settings['min_notice_minutes']} minutos de anticipación."),
            Slot::BLOCKED => $fail('Ese horario está bloqueado por el club.'),
            Slot::TAKEN => throw SlotUnavailableException::make(),
            default => null,
        };

        return ['end' => $slot->end, 'price' => $slot->price];
    }

    /** Intervalos ocupados por reservas vigentes que tocan el rango. @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}> */
    private function takenIntervals(Facility $facility, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('reservations')
            ->where('facility_id', $facility->id)
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->whereIn('status', ReservationStatus::ACTIVE)
            ->where(fn ($q) => $q->whereNull('hold_expires_at')->orWhere('hold_expires_at', '>', now()))
            ->get(['starts_at', 'ends_at'])
            ->map(fn ($r) => [CarbonImmutable::parse($r->starts_at), CarbonImmutable::parse($r->ends_at)])
            ->all();
    }

    /** @return Collection<int, FacilityBlock> */
    public function blocksFor(Facility $facility, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return FacilityBlock::withoutGlobalScopes()
            ->where('club_id', $facility->club_id)
            ->where(fn ($q) => $q->whereNull('facility_id')->orWhere('facility_id', $facility->id))
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->get();
    }

    /** @param  Collection<int, FacilityBlock>  $blocks */
    private function overlapsAny(CarbonImmutable $start, CarbonImmutable $end, Collection $blocks): bool
    {
        return $blocks->contains(fn ($b) => $b->starts_at < $end && $b->ends_at > $start);
    }

    /** @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $taken */
    private function overlapsTaken(CarbonImmutable $start, CarbonImmutable $end, array $taken): bool
    {
        foreach ($taken as [$takenStart, $takenEnd]) {
            if ($takenStart < $end && $takenEnd > $start) {
                return true;
            }
        }

        return false;
    }
}
