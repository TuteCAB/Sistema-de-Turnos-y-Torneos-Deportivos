<?php

namespace Tests\Feature\Notifications;

use App\Actions\Clubs\ChangeClubStatus;
use App\Actions\Reservations\BookReservation;
use App\Actions\Reservations\CancelReservation;
use App\Actions\Tournaments\FixtureBuilder;
use App\Actions\Tournaments\ManageRegistrations;
use App\Enums\ClubRole;
use App\Enums\ClubStatus;
use App\Livewire\Notifications\Bell;
use App\Livewire\Notifications\Inbox;
use App\Models\EmailLog;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ClubStatusChanged;
use App\Notifications\FixturePublished;
use App\Notifications\MatchUpdated;
use App\Notifications\NewClubReservation;
use App\Notifications\ReservationBooked;
use App\Notifications\ReservationCancelled;
use App\Notifications\ReservationReminder;
use App\Notifications\TournamentInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesClubs;
use Tests\Concerns\CreatesTournaments;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use CreatesClubs, CreatesTournaments, RefreshDatabase;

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

    public function test_booking_notifies_player_and_club_staff_but_not_the_organizer_role(): void
    {
        Notification::fake();
        [$club, $admin] = $this->clubWith(ClubRole::Admin);
        $staff = User::factory()->create();
        $organizer = User::factory()->create();
        $this->addMember($club, $staff, ClubRole::Staff);
        $this->addMember($club, $organizer, ClubRole::Organizer);
        $facility = $this->bookableFacility($club);
        $player = User::factory()->create();

        $this->book($player, $facility, '2027-03-02 18:00');

        Notification::assertSentTo($player, ReservationBooked::class, fn ($n, $channels) => $channels === ['database', 'mail']);
        Notification::assertSentTo([$admin, $staff], NewClubReservation::class);
        Notification::assertNotSentTo($organizer, NewClubReservation::class);
    }

    public function test_cancellations_notify_the_other_side(): void
    {
        Notification::fake();
        [$club, $admin] = $this->clubWith(ClubRole::Admin);
        $facility = $this->bookableFacility($club);
        $player = User::factory()->create();

        $byUser = $this->book($player, $facility, '2027-03-05 18:00');
        app(CancelReservation::class)->byUser($player, $byUser);
        Notification::assertSentTo($admin, ReservationCancelled::class, fn ($n) => $n->toClub === true);
        Notification::assertNotSentTo($player, ReservationCancelled::class);

        $byClub = $this->book($player, $facility, '2027-03-06 18:00');
        app(CancelReservation::class)->byClub($admin, $byClub, 'Lluvia');
        Notification::assertSentTo($player, ReservationCancelled::class, fn ($n) => $n->toClub === false);
    }

    public function test_email_preferences_are_respected_and_in_app_notice_is_always_created(): void
    {
        Notification::fake();
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $player = User::factory()->create();
        $player->forceFill(['notification_preferences' => ['reservations' => false]])->save();

        $this->book($player, $facility, '2027-03-02 18:00');

        Notification::assertSentTo($player, ReservationBooked::class, fn ($n, $channels) => $channels === ['database']);
    }

    public function test_real_delivery_creates_in_app_notice_and_email_log(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $player = User::factory()->create();

        $reservation = $this->book($player, $facility, '2027-03-02 18:00');

        $this->assertSame(1, $player->notifications()->count());
        $this->assertStringContainsString('Reserva confirmada', $player->notifications()->first()->data['title']);

        $log = EmailLog::where('to_email', $player->email)->where('template', 'ReservationBooked')->first();
        $this->assertNotNull($log);
        $this->assertSame('sent', $log->status);
        $this->assertSame('array', $log->provider);
        $this->assertNotNull($log->sent_at);

        // El correo incluye el código y el horario.
        $sent = collect(app('mailer')->getSymfonyTransport()->messages())->last()->getOriginalMessage();
        $this->assertStringContainsString($reservation->code, $sent->getHtmlBody());
        $this->assertStringContainsString('18:00', $sent->getHtmlBody());
    }

    public function test_reminder_command_sends_once_per_reservation(): void
    {
        Notification::fake();
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $player = User::factory()->create();
        $tomorrow = $this->book($player, $facility, '2027-03-02 10:00');
        $later = $this->book($player, $facility, '2027-03-04 10:00');

        $this->artisan('reservations:send-reminders')->expectsOutputToContain('1')->assertSuccessful();
        $this->artisan('reservations:send-reminders')->expectsOutputToContain('0')->assertSuccessful();

        Notification::assertSentToTimes($player, ReservationReminder::class, 1);
        $this->assertNotNull($tomorrow->fresh()->reminder_sent_at);
        $this->assertNull($later->fresh()->reminder_sent_at);
    }

    public function test_club_approval_notifies_its_admins(): void
    {
        Notification::fake();
        [$club, $owner] = $this->clubWith(ClubRole::Admin, ['status' => ClubStatus::Pending]);

        app(ChangeClubStatus::class)->handle(User::factory()->platformAdmin()->create(), $club, ClubStatus::Active);

        Notification::assertSentTo($owner, ClubStatusChanged::class);
    }

    public function test_tournament_flow_notifications(): void
    {
        Notification::fake();
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer, ['participant_type' => 'pair', 'team_size' => 2, 'format' => 'knockout']);
        $category = $this->categoryFor($tournament, $organizer);
        $this->openRegistration($tournament, $organizer);

        $a1 = User::factory()->create();
        $a2 = User::factory()->create();
        $b1 = User::factory()->create();
        $b2 = User::factory()->create();
        $regA = app(ManageRegistrations::class)->register($a1, $category->fresh(), [$a2->email]);
        $regB = app(ManageRegistrations::class)->register($b1, $category->fresh(), [$b2->email]);
        Notification::assertSentTo($a2, TournamentInvitation::class);

        foreach ([[$a2, $regA], [$b2, $regB]] as [$user, $reg]) {
            app(ManageRegistrations::class)->respond($user, $reg->team->members()->where('user_id', $user->id)->first(), true);
        }

        $this->publishFixture($tournament, $category, $organizer);
        Notification::assertSentTo([$a1, $a2, $b1, $b2], FixturePublished::class);

        $final = $category->matches()->first();
        app(FixtureBuilder::class)->schedule($organizer, $final, '2027-03-11 18:00', null);
        Notification::assertSentTo([$a1, $b2], MatchUpdated::class, fn ($n) => $n->change === 'scheduled');

        $this->play($organizer, $final, 'home');
        Notification::assertSentTo([$a1, $a2, $b1, $b2], MatchUpdated::class, fn ($n) => $n->change === 'result');
        Notification::assertNotSentTo($organizer, MatchUpdated::class);
    }

    public function test_bell_and_inbox(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $player = User::factory()->create();
        $this->book($player, $facility, '2027-03-02 18:00');
        $notification = $player->notifications()->first();

        Livewire::actingAs($player)->test(Bell::class)->assertSee('Reserva confirmada')
            ->call('open', $notification->id)->assertRedirect(route('reservations.mine'));
        $this->assertNotNull($notification->fresh()->read_at);

        // No se puede abrir el aviso de otra persona.
        Livewire::actingAs(User::factory()->create())->test(Bell::class)->call('open', $notification->id)->assertNotFound();

        Livewire::actingAs($player)->test(Inbox::class)
            ->call('toggleRead', $notification->id)
            ->set('preferences.reminders', false)->call('savePreferences');
        $this->assertNull($notification->fresh()->read_at);
        $this->assertFalse($player->fresh()->wantsEmail('reminders'));
        $this->assertTrue($player->fresh()->wantsEmail('reservations'));

        $this->actingAs($player)->get(route('notifications'))->assertOk()->assertSee('Correos que querés recibir');
    }
}
