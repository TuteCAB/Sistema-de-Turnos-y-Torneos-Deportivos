<?php

namespace Tests\Feature\Reservations;

use App\Actions\Reservations\BookReservation;
use App\Actions\Reservations\ManageClubReservations;
use App\Actions\Reservations\ReservationLedger;
use App\Enums\ClubRole;
use App\Enums\ClubStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Booking\BookingCalendar;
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

class BookingTest extends TestCase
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
        $hold = $action->hold($user, $facility->id, $this->sport()->id, CarbonImmutable::parse($start));

        return $action->confirm($user, $hold);
    }

    private function assertRejected(callable $fn, string $fragment): void
    {
        try {
            $fn();
            $this->fail("Se esperaba un rechazo: {$fragment}");
        } catch (ValidationException $e) {
            $this->assertStringContainsString($fragment, implode(' ', $e->validator->errors()->all()));
        }
    }

    public function test_user_holds_and_confirms_a_reservation(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $user = User::factory()->create();

        $hold = app(BookReservation::class)->hold($user, $facility->id, $this->sport()->id, CarbonImmutable::parse('2027-03-02 18:00'));
        $this->assertTrue($hold->isHold());
        $this->assertEquals(now()->addMinutes(10), $hold->hold_expires_at);
        $this->assertSame(2, DB::table('reservation_slots')->where('reservation_id', $hold->id)->count()); // 18:00 y 18:30

        $reservation = app(BookReservation::class)->confirm($user, $hold, 'Llevamos pelotas');

        $this->assertSame(ReservationStatus::Confirmed, $reservation->status);
        $this->assertSame('30000.00', $reservation->price);
        $this->assertSame('2027-03-02 19:00', $reservation->ends_at->format('Y-m-d H:i'));
        $this->assertSame($club->id, $reservation->club_id);
        $this->assertSame('Llevamos pelotas', $reservation->notes);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{8}$/', $reservation->code);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reservation.created', 'club_id' => $club->id]);
    }

    public function test_clubs_without_auto_confirm_must_approve(): void
    {
        [$club, $admin] = $this->clubWith(ClubRole::Admin, ['booking_settings' => ['auto_confirm' => false] + Club::DEFAULT_BOOKING_SETTINGS]);
        $facility = $this->bookableFacility($club);

        $reservation = $this->book(User::factory()->create(), $facility, '2027-03-02 12:00');
        $this->assertTrue($reservation->isAwaitingClub());

        app(ManageClubReservations::class)->approve($admin, $reservation);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
    }

    public function test_taken_and_overlapping_slots_are_rejected(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club, ['slot_duration_minutes' => 90]);
        $this->book(User::factory()->create(), $facility, '2027-03-02 10:00'); // 10:00–11:30

        $other = User::factory()->create();
        $this->assertRejected(fn () => $this->book($other, $facility, '2027-03-02 10:00'), 'ya no está disponible');
        $this->assertRejected(fn () => $this->book($other, $facility, '2027-03-02 11:00'), 'ya no está disponible'); // 11:00–12:30
        $this->assertRejected(fn () => $this->book($other, $facility, '2027-03-02 09:00'), 'ya no está disponible'); // 09:00–10:30

        $this->book($other, $facility, '2027-03-02 11:30'); // contiguo: sí
        $this->assertSame(2, Reservation::where('status', 'confirmed')->count());
    }

    public function test_database_rejects_duplicate_slots_even_if_validation_is_bypassed(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $first = $this->book(User::factory()->create(), $facility, '2027-03-02 12:00');

        // Simula una carrera: una segunda reserva que "pasó" la validación intenta ocupar los mismos slots.
        $second = $first->replicate(['code']);
        $second->code = 'ZZZZZZZZ';
        $second->save();

        $this->expectException(ValidationException::class);
        app(ReservationLedger::class)->occupy($second, 30);
    }

    public function test_slot_rules(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $user = User::factory()->create();
        $hold = fn (string $t) => app(BookReservation::class)->hold($user, $facility->id, $this->sport()->id, CarbonImmutable::parse($t));

        $this->assertRejected(fn () => $hold('2027-03-01 09:00'), 'ya pasó');
        $this->assertRejected(fn () => $hold('2027-03-01 10:30'), 'anticipación');
        $this->assertRejected(fn () => $hold('2027-03-30 12:00'), '14 días');
        $this->assertRejected(fn () => $hold('2027-03-02 12:15'), 'no existe en la grilla');
        $this->assertRejected(fn () => $hold('2027-03-02 22:30'), 'no existe en la grilla'); // terminaría 23:30
        $this->assertRejected(fn () => app(BookReservation::class)->hold($user, $facility->id, $this->sport('hockey')->id, CarbonImmutable::parse('2027-03-02 12:00')), 'disciplina');
    }

    public function test_inactive_facility_or_club_cannot_be_booked(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club, ['status' => 'maintenance']);
        $this->assertRejected(fn () => $this->book(User::factory()->create(), $facility, '2027-03-02 12:00'), 'no está disponible');

        [$pending] = $this->clubWith(ClubRole::Admin, ['status' => ClubStatus::Pending]);
        $facility = $this->bookableFacility($pending);
        $this->assertRejected(fn () => $this->book(User::factory()->create(), $facility, '2027-03-02 12:00'), 'no está habilitado');
    }

    public function test_unverified_users_cannot_book(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);

        $this->expectException(AuthorizationException::class);
        app(BookReservation::class)->hold(User::factory()->unverified()->create(), $facility->id, $this->sport()->id, CarbonImmutable::parse('2027-03-02 12:00'));
    }

    public function test_expired_hold_is_released_and_cannot_be_confirmed(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $slow = User::factory()->create();
        $hold = app(BookReservation::class)->hold($slow, $facility->id, $this->sport()->id, CarbonImmutable::parse('2027-03-02 12:00'));

        $this->travel(11)->minutes();

        // Otro usuario puede tomar el horario (la liberación ocurre dentro de la transacción).
        $this->book(User::factory()->create(), $facility, '2027-03-02 12:00');
        $this->assertSame(ReservationStatus::Cancelled, $hold->fresh()->status);

        $this->assertRejected(fn () => app(BookReservation::class)->confirm($slow, $hold->fresh()), 'Se venció');
    }

    public function test_release_command_cancels_expired_holds(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $hold = app(BookReservation::class)->hold(User::factory()->create(), $facility->id, $this->sport()->id, CarbonImmutable::parse('2027-03-02 12:00'));

        $this->travel(11)->minutes();
        $this->artisan('reservations:release-expired')->expectsOutputToContain('1')->assertSuccessful();

        $this->assertSame(ReservationStatus::Cancelled, $hold->fresh()->status);
        $this->assertSame(0, DB::table('reservation_slots')->count());
    }

    public function test_a_new_hold_releases_the_previous_one(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $user = User::factory()->create();

        $first = app(BookReservation::class)->hold($user, $facility->id, $this->sport()->id, CarbonImmutable::parse('2027-03-02 12:00'));
        app(BookReservation::class)->hold($user, $facility->id, $this->sport()->id, CarbonImmutable::parse('2027-03-02 15:00'));

        $this->assertSame(ReservationStatus::Cancelled, $first->fresh()->status);
        $this->assertSame(0, DB::table('reservation_slots')->where('reservation_id', $first->id)->count());
    }

    public function test_user_cannot_confirm_someone_elses_hold(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $hold = app(BookReservation::class)->hold(User::factory()->create(), $facility->id, $this->sport()->id, CarbonImmutable::parse('2027-03-02 12:00'));

        $this->expectException(AuthorizationException::class);
        app(BookReservation::class)->confirm(User::factory()->create(), $hold);
    }

    public function test_completed_command_finishes_past_reservations(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $reservation = $this->book(User::factory()->create(), $facility, '2027-03-01 12:00');

        $this->travelTo(CarbonImmutable::parse('2027-03-01 13:05'));
        $this->artisan('reservations:complete-past')->assertSuccessful();

        $this->assertSame(ReservationStatus::Completed, $reservation->fresh()->status);
    }

    public function test_booking_calendar_flow_for_guest_and_user(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club, ['name' => 'Cancha Azul', 'slug' => 'cancha-azul']);

        // Público: ve disponibilidad.
        $this->get(route('clubs.book', $club).'?fecha=2027-03-02')->assertOk()->assertSee('Cancha Azul')->assertSee('18:00');

        // Invitado que elige un horario: va al login y el turno queda guardado en la sesión.
        Livewire::test(BookingCalendar::class, ['club' => $club])
            ->set('date', '2027-03-02')
            ->call('hold', '2027-03-02 18:00')
            ->assertRedirect(route('login'));
        $this->assertSame('2027-03-02 18:00', session('booking.pending_slot.start'));

        // Usuario: toma, confirma y queda en "Mis reservas".
        $user = User::factory()->create();
        Livewire::actingAs($user)->test(BookingCalendar::class, ['club' => $club])
            ->set('date', '2027-03-02')
            ->call('hold', '2027-03-02 19:00')
            ->assertSee('Confirmá tu turno')
            ->set('notes', 'Somos 4')
            ->call('confirm')
            ->assertRedirect(route('reservations.mine'));

        $this->actingAs($user)->get(route('reservations.mine'))->assertOk()->assertSee('Cancha Azul')->assertSee('19:00');
    }

    public function test_pending_clubs_have_no_booking_page(): void
    {
        [$club] = $this->clubWith(ClubRole::Admin, ['status' => ClubStatus::Pending]);

        $this->get(route('clubs.book', $club))->assertNotFound();
    }
}
