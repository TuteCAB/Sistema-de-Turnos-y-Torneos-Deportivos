<?php

namespace Tests\Feature\Reservations;

use App\Actions\Reservations\BookReservation;
use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\Slot;
use App\Models\FacilityBlock;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesClubs;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use CreatesClubs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00')); // lunes
    }

    private function statusAt($slots, string $time): string
    {
        return $slots->first(fn (Slot $s) => $s->label() === $time)?->status ?? 'missing';
    }

    public function test_slots_follow_schedule_step_duration_and_price_bands(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);

        $slots = app(AvailabilityService::class)->slotsFor($facility, CarbonImmutable::parse('2027-03-02'));

        // 08:00–18:00: 08:00…17:00 (19 turnos de 60 min cada 30); 18:00–23:00: 18:00…22:00 (9).
        $this->assertCount(28, $slots);
        $this->assertSame('08:00', $slots->first()->label());
        $this->assertSame('22:00', $slots->last()->label());
        $this->assertSame('20000.00', $slots->first(fn ($s) => $s->label() === '17:00')->price);
        $this->assertSame('30000.00', $slots->first(fn ($s) => $s->label() === '18:00')->price);
        $this->assertNull($slots->first(fn ($s) => $s->label() === '17:30'), 'Un turno no puede cruzar el cambio de franja');
        $this->assertTrue($slots->every(fn (Slot $s) => $s->isAvailable()));
    }

    public function test_closed_days_have_no_slots(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->facilityFor($club);
        $facility->schedules()->create(['day_of_week' => 1, 'opens_minute' => 600, 'closes_minute' => 720]);

        $this->assertCount(0, app(AvailabilityService::class)->slotsFor($facility, CarbonImmutable::parse('2027-03-02'))); // martes
        $this->assertCount(3, app(AvailabilityService::class)->slotsFor($facility, CarbonImmutable::parse('2027-03-08'))); // lunes
    }

    public function test_past_times_and_minimum_notice_are_not_bookable(): void
    {
        [$club] = $this->clubWith(); // anticipación mínima: 60 min
        $facility = $this->bookableFacility($club);

        $slots = app(AvailabilityService::class)->slotsFor($facility, CarbonImmutable::parse('2027-03-01'));

        $this->assertSame(Slot::PAST, $this->statusAt($slots, '09:00'));
        $this->assertSame(Slot::PAST, $this->statusAt($slots, '10:30')); // dentro de la anticipación mínima
        $this->assertSame(Slot::AVAILABLE, $this->statusAt($slots, '11:00'));
    }

    public function test_blocks_for_facility_and_whole_club(): void
    {
        [$club, $admin] = $this->clubWith();
        $facility = $this->bookableFacility($club);

        $block = new FacilityBlock(['facility_id' => $facility->id, 'starts_at' => '2027-03-02 12:00', 'ends_at' => '2027-03-02 14:00', 'reason' => 'Arreglo de red']);
        $block->club_id = $club->id;
        $block->created_by = $admin->id;
        $block->save();

        $clubWide = new FacilityBlock(['facility_id' => null, 'starts_at' => '2027-03-02 20:00', 'ends_at' => '2027-03-03 00:00', 'reason' => 'Evento']);
        $clubWide->club_id = $club->id;
        $clubWide->created_by = $admin->id;
        $clubWide->save();

        $slots = app(AvailabilityService::class)->slotsFor($facility, CarbonImmutable::parse('2027-03-02'));

        $this->assertSame(Slot::AVAILABLE, $this->statusAt($slots, '11:00'));
        $this->assertSame(Slot::BLOCKED, $this->statusAt($slots, '11:30')); // 11:30–12:30 se superpone
        $this->assertSame(Slot::BLOCKED, $this->statusAt($slots, '13:30'));
        $this->assertSame(Slot::AVAILABLE, $this->statusAt($slots, '14:00'));
        $this->assertSame(Slot::BLOCKED, $this->statusAt($slots, '20:00'));
        $this->assertSame(Slot::AVAILABLE, $this->statusAt($slots, '19:00'));
    }

    public function test_reservations_occupy_overlapping_slots_and_expired_holds_free_them(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $user = User::factory()->create();

        app(BookReservation::class)->hold($user, $facility->id, $this->sport()->id, CarbonImmutable::parse('2027-03-02 18:00'));

        $slots = app(AvailabilityService::class)->slotsFor($facility, CarbonImmutable::parse('2027-03-02'));
        $this->assertSame(Slot::AVAILABLE, $this->statusAt($slots, '17:00')); // 17:00–18:00 termina justo cuando empieza
        $this->assertSame(Slot::TAKEN, $this->statusAt($slots, '18:00'));
        $this->assertSame(Slot::TAKEN, $this->statusAt($slots, '18:30')); // 18:30–19:30 se superpone con 18:00–19:00
        $this->assertSame(Slot::AVAILABLE, $this->statusAt($slots, '19:00'));

        // El bloqueo temporal vence a los 10 minutos.
        $this->travel(11)->minutes();
        $slots = app(AvailabilityService::class)->slotsFor($facility, CarbonImmutable::parse('2027-03-02'));
        $this->assertSame(Slot::AVAILABLE, $this->statusAt($slots, '18:00'));
    }
}
