<?php

namespace Tests\Feature\Reservations;

use App\Actions\Facilities\SaveFacility;
use App\Actions\Reservations\BookReservation;
use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\ManageClubReservations;
use App\Enums\ClubRole;
use App\Enums\ReservationStatus;
use App\Livewire\Booking\MyReservations;
use App\Livewire\ClubPanel\Reservations as ClubReservations;
use App\Models\Club;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\CreatesClubs;
use Tests\TestCase;

class CancellationAndClubManagementTest extends TestCase
{
    use CreatesClubs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00'));
    }

    private function book(User $user, $facility, string $start): Reservation
    {
        $action = app(BookReservation::class);

        return $action->confirm($user, $action->hold($user, $facility->id, $this->sport()->id, CarbonImmutable::parse($start)));
    }

    public function test_user_cancels_within_policy_and_slot_is_freed(): void
    {
        [$club] = $this->clubWith(); // cancelación libre hasta 24 h antes
        $facility = $this->bookableFacility($club);
        $user = User::factory()->create();
        $reservation = $this->book($user, $facility, '2027-03-03 12:00');

        Livewire::actingAs($user)->test(MyReservations::class)
            ->call('startCancel', $reservation->id)->set('reason', 'Llueve')->call('cancel')->assertHasNoErrors();

        $reservation->refresh();
        $this->assertSame(ReservationStatus::Cancelled, $reservation->status);
        $this->assertSame('Llueve', $reservation->cancellation_reason);
        $this->assertSame(0, DB::table('reservation_slots')->count());
        $this->book(User::factory()->create(), $facility, '2027-03-03 12:00'); // vuelve a estar libre
    }

    public function test_user_cannot_cancel_after_policy_limit_or_if_club_disallows(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $user = User::factory()->create();
        $soon = $this->book($user, $facility, '2027-03-01 20:00'); // dentro de las 24 h

        Livewire::actingAs($user)->test(MyReservations::class)
            ->call('startCancel', $soon->id)->call('cancel')->assertHasErrors('reservation');
        $this->assertSame(ReservationStatus::Confirmed, $soon->fresh()->status);

        $club->update(['cancellation_policy' => ['allow_user_cancel' => false] + Club::DEFAULT_CANCELLATION_POLICY]);
        $later = $this->book($user, $facility, '2027-03-05 12:00');
        $this->assertStringContainsString('Comunicate con el club', app(CancelReservation::class)->userCancellationBlocker($later->fresh()));
    }

    public function test_user_cannot_cancel_someone_elses_reservation(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $reservation = $this->book(User::factory()->create(), $facility, '2027-03-05 12:00');

        $this->expectException(AuthorizationException::class);
        app(CancelReservation::class)->byUser(User::factory()->create(), $reservation);
    }

    public function test_my_reservations_component_only_finds_own_reservations(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $reservation = $this->book(User::factory()->create(), $facility, '2027-03-05 12:00');

        Livewire::actingAs(User::factory()->create())->test(MyReservations::class)
            ->set('cancelling', $reservation->id)->call('cancel')->assertNotFound();
    }

    public function test_staff_cancels_with_reason_and_registers_manual_reservations(): void
    {
        [$club, $staff] = $this->clubWith(ClubRole::Staff);
        $facility = $this->bookableFacility($club);
        $reservation = $this->book(User::factory()->create(), $facility, '2027-03-01 20:00'); // aunque falte poco

        $component = Livewire::actingAs($staff)->test(ClubReservations::class, ['club' => $club])
            ->set('date', '2027-03-01')
            ->assertSee($reservation->code);

        $component->call('startCancel', $reservation->id)->set('cancelReason', '')->call('cancel')->assertHasErrors('cancelReason');
        $component->set('cancelReason', 'Lluvia: cancha inundada')->call('cancel')->assertHasNoErrors();
        $this->assertSame(ReservationStatus::Cancelled, $reservation->fresh()->status);
        $this->assertSame($staff->id, $reservation->fresh()->cancelled_by);

        // Reserva manual para un cliente sin cuenta, en un horario cercano (el club no tiene anticipación mínima).
        $component->set('manual.facility_id', (string) $facility->id)
            ->set('manual.sport_id', (string) $this->sport()->id)
            ->set('manual.start', '2027-03-01 10:30')
            ->set('manual.customer_name', 'Juan Pérez')
            ->set('manual.customer_phone', '341 555 0000')
            ->call('createManual')->assertHasNoErrors();

        $manual = Reservation::where('customer_name', 'Juan Pérez')->first();
        $this->assertSame(ReservationStatus::Confirmed, $manual->status);
        $this->assertSame('admin', $manual->source);
        $this->assertNull($manual->user_id);

        // El mismo horario ya no se puede cargar.
        $component->set('manual.start', '2027-03-01 10:30')->set('manual.customer_name', 'Otro')->call('createManual')->assertHasErrors('manual.start');
    }

    public function test_manual_reservation_validation(): void
    {
        [$club, $admin] = $this->clubWith();
        $facility = $this->bookableFacility($club);

        Livewire::actingAs($admin)->test(ClubReservations::class, ['club' => $club])
            ->set('date', '2027-03-02')
            ->set('manual.facility_id', (string) $facility->id)
            ->set('manual.start', '2027-03-02 12:00')
            ->set('manual.customer_email', 'noexiste@example.com')
            ->call('createManual')->assertHasErrors('manual.customer_email')
            ->set('manual.customer_email', '')->set('manual.customer_name', '')
            ->call('createManual')->assertHasErrors('manual.customer_name');
    }

    public function test_blocks_conflict_with_reservations_and_prevent_new_ones(): void
    {
        [$club, $admin] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $this->book(User::factory()->create(), $facility, '2027-03-02 12:00');
        $manage = app(ManageClubReservations::class);

        try {
            $manage->block($admin, $club, ['facility_id' => $facility->id, 'starts_at' => '2027-03-02 11:00', 'ends_at' => '2027-03-02 14:00', 'reason' => 'Pintura']);
            $this->fail('Se esperaba conflicto');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('1 reserva activa', $e->validator->errors()->first());
        }

        $block = $manage->block($admin, $club, ['facility_id' => null, 'starts_at' => '2027-03-02 15:00', 'ends_at' => '2027-03-02 17:00', 'reason' => 'Torneo interno']);

        try {
            $this->book(User::factory()->create(), $facility, '2027-03-02 15:30');
            $this->fail('Se esperaba horario bloqueado');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('bloqueado', $e->validator->errors()->first());
        }

        $manage->unblock($admin, $club, $block);
        $this->book(User::factory()->create(), $facility, '2027-03-02 15:30');
    }

    public function test_facility_with_future_reservations_cannot_be_deleted_or_regridded(): void
    {
        [$club, $admin] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $this->book(User::factory()->create(), $facility, '2027-03-02 12:00');

        try {
            app(SaveFacility::class)->delete($admin, $club, $facility);
            $this->fail('No debería poder borrarse');
        } catch (ValidationException) {
        }
        $this->assertNotSoftDeleted($facility);

        $this->expectException(ValidationException::class);
        app(SaveFacility::class)->save($admin, $club, [
            'name' => $facility->name, 'type' => 'outdoor', 'base_price' => 20000, 'status' => 'active',
            'slot_granularity_minutes' => 30, 'slot_duration_minutes' => 90, 'sports' => [$this->sport()->id],
        ], $facility);
    }

    public function test_reservation_management_is_isolated_and_role_based(): void
    {
        [$clubA, $staffA] = $this->clubWith(ClubRole::Staff);
        [$clubB] = $this->clubWith();
        $facilityB = $this->bookableFacility($clubB);
        $reservationB = $this->book(User::factory()->create(), $facilityB, '2027-03-02 12:00');

        // Por URL: el empleado de A no entra al panel de B.
        $this->actingAs($staffA)->get(route('club.reservations', $clubB))->assertForbidden();

        // Desde su propio panel, un id de B no existe.
        Livewire::actingAs($staffA)->test(ClubReservations::class, ['club' => $clubA])
            ->set('cancelling', $reservationB->id)->set('cancelReason', 'hack')->call('cancel')->assertNotFound();

        // Llamando a la acción directamente: sin permiso sobre B.
        try {
            app(CancelReservation::class)->byClub($staffA, $reservationB, 'hack');
            $this->fail('Se esperaba 403');
        } catch (AuthorizationException) {
        }
        $this->assertSame(ReservationStatus::Confirmed, $reservationB->fresh()->status);

        // El organizador no gestiona reservas.
        [$clubC, $organizer] = $this->clubWith(ClubRole::Organizer);
        $this->actingAs($organizer)->get(route('club.reservations', $clubC))->assertForbidden();
    }

    public function test_no_show_only_after_start(): void
    {
        [$club, $admin] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $reservation = $this->book(User::factory()->create(), $facility, '2027-03-01 12:00');

        try {
            app(ManageClubReservations::class)->markNoShow($admin, $reservation);
            $this->fail('Todavía no empezó');
        } catch (ValidationException) {
        }

        $this->travelTo(CarbonImmutable::parse('2027-03-01 12:20'));
        app(ManageClubReservations::class)->markNoShow($admin, $reservation->fresh());
        $this->assertSame(ReservationStatus::NoShow, $reservation->fresh()->status);
    }
}
