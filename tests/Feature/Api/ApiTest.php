<?php

namespace Tests\Feature\Api;

use App\Enums\ClubRole;
use App\Enums\ClubStatus;
use App\Enums\UserStatus;
use App\Models\Reservation;
use App\Models\TournamentMatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesClubs;
use Tests\Concerns\CreatesTournaments;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use CreatesClubs, CreatesTournaments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00'));
    }

    public function test_status_and_docs_are_public(): void
    {
        $this->getJson('/api/v1/status')->assertOk()->assertJsonPath('data.status', 'ok');
        $this->get('/docs/api')->assertOk();
        $this->getJson('/docs/api.json')->assertOk()->assertJsonPath('info.title', 'SportPlanning API v1')
            ->assertJsonPath('components.securitySchemes.http.scheme', 'bearer');
    }

    public function test_token_login_logout_and_protected_routes(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'password' => 'Secreta123']);

        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/tokens', ['email' => 'ana@example.com', 'password' => 'mal', 'device_name' => 'app'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $token = $this->postJson('/api/v1/auth/tokens', ['email' => 'ANA@example.com', 'password' => 'Secreta123', 'device_name' => 'app'])
            ->assertOk()->assertJsonPath('user.email', 'ana@example.com')->json('token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.email', 'ana@example.com')
            ->assertJsonMissingPath('data.password');

        $this->withToken($token)->deleteJson('/api/v1/auth/tokens/current')->assertNoContent();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_token_endpoint_is_rate_limited_and_rejects_suspended_users(): void
    {
        User::factory()->suspended()->create(['email' => 'sus@example.com', 'password' => 'Secreta123']);
        $this->postJson('/api/v1/auth/tokens', ['email' => 'sus@example.com', 'password' => 'Secreta123', 'device_name' => 'x'])
            ->assertUnprocessable()->assertJsonFragment(['Tu cuenta está suspendida. Comunicate con la administración.']);

        foreach (range(1, 5) as $i) { // 5 intentos permitidos por minuto
            $this->postJson('/api/v1/auth/tokens', ['email' => 'nadie@example.com', 'password' => 'x', 'device_name' => 'x'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/tokens', ['email' => 'nadie@example.com', 'password' => 'x', 'device_name' => 'x'])->assertStatus(429);
    }

    public function test_suspended_user_cannot_use_an_existing_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('app')->plainTextToken;
        $user->forceFill(['status' => UserStatus::Suspended])->save();

        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_register_returns_token_and_sends_verification(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'first_name' => 'Lu', 'last_name' => 'Paz', 'email' => 'lu@example.com',
            'password' => 'Segura2027', 'password_confirmation' => 'Segura2027', 'device_name' => 'android',
        ])->assertCreated()->assertJsonPath('user.email_verified', false)->assertJsonStructure(['token']);
    }

    public function test_public_catalog_only_shows_active_clubs(): void
    {
        [$club] = $this->clubWith(ClubRole::Admin, ['name' => 'Club API']);
        [$pending] = $this->clubWith(ClubRole::Admin, ['name' => 'Club Oculto', 'status' => ClubStatus::Pending]);
        $facility = $this->bookableFacility($club);

        $this->getJson('/api/v1/sports')->assertOk()->assertJsonFragment(['slug' => 'padel']);
        $this->getJson('/api/v1/clubs')->assertOk()->assertJsonFragment(['name' => 'Club API'])->assertJsonMissing(['name' => 'Club Oculto']);
        $this->getJson('/api/v1/clubs?sport=padel&city=Rosario')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/clubs/{$club->slug}")->assertOk()->assertJsonPath('data.booking.hold_minutes', 10);
        $this->getJson("/api/v1/clubs/{$pending->slug}")->assertNotFound();
        $this->getJson("/api/v1/clubs/{$club->slug}/facilities")->assertOk()->assertJsonPath('data.0.id', $facility->id);

        $this->getJson("/api/v1/facilities/{$facility->id}/availability?date=2027-03-02")->assertOk()
            ->assertJsonPath('data.slots.0.start', '2027-03-02 08:00')
            ->assertJsonPath('data.slots.0.status', 'available');
        $this->getJson("/api/v1/facilities/{$facility->id}/availability")->assertUnprocessable();
    }

    public function test_booking_flow_and_409_conflict(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        $ana = User::factory()->create();
        $beto = User::factory()->create();
        $payload = ['facility_id' => $facility->id, 'sport' => 'padel', 'starts_at' => '2027-03-02 18:00'];

        Sanctum::actingAs($ana);
        $code = $this->postJson('/api/v1/reservations', $payload)->assertCreated()
            ->assertJsonPath('data.status', 'hold')->assertJsonPath('data.price', '30000.00')->json('data.code');

        Sanctum::actingAs($beto);
        $this->postJson('/api/v1/reservations', $payload)->assertStatus(409)->assertJsonPath('code', 'slot_unavailable');
        $this->postJson("/api/v1/reservations/{$code}/confirm")->assertForbidden(); // no es suya

        Sanctum::actingAs($ana);
        $this->postJson("/api/v1/reservations/{$code}/confirm", ['notes' => 'Somos 4'])->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->getJson('/api/v1/me/reservations')->assertOk()->assertJsonPath('data.0.code', $code)->assertJsonMissingPath('data.0.customer');
        $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('meta.unread_count', 1);

        $this->postJson("/api/v1/reservations/{$code}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_unverified_users_cannot_book(): void
    {
        [$club] = $this->clubWith();
        $facility = $this->bookableFacility($club);
        Sanctum::actingAs(User::factory()->unverified()->create());

        $this->postJson('/api/v1/reservations', ['facility_id' => $facility->id, 'sport' => 'padel', 'starts_at' => '2027-03-02 18:00'])->assertForbidden();
    }

    public function test_club_endpoints_are_isolated_by_club_and_role(): void
    {
        [$clubA, $staffA] = $this->clubWith(ClubRole::Staff);
        [$clubB, $adminB] = $this->clubWith(ClubRole::Admin);
        $facilityB = $this->bookableFacility($clubB);

        Sanctum::actingAs($adminB);
        $this->postJson("/api/v1/clubs/{$clubB->slug}/reservations", [
            'facility_id' => $facilityB->id, 'sport_id' => $this->sport()->id, 'starts_at' => '2027-03-02 12:00',
            'customer_name' => 'Juan', 'customer_phone' => '341 555',
        ])->assertCreated()->assertJsonPath('data.customer.name', 'Juan');
        $this->getJson("/api/v1/clubs/{$clubB->slug}/reservations?date=2027-03-02")->assertOk()->assertJsonCount(1, 'data');
        $code = Reservation::first()->code;

        Sanctum::actingAs($staffA);
        $this->getJson("/api/v1/clubs/{$clubB->slug}/reservations")->assertForbidden();
        $this->postJson("/api/v1/clubs/{$clubB->slug}/reservations", [
            'facility_id' => $facilityB->id, 'sport_id' => $this->sport()->id, 'starts_at' => '2027-03-02 14:00', 'customer_name' => 'X',
        ])->assertForbidden();
        $this->postJson("/api/v1/reservations/{$code}/cancel", ['reason' => 'hack'])->assertForbidden();
        $this->assertSame('confirmed', Reservation::first()->status->value);

        // Una cancha del club B pedida a través del club A no existe para A.
        Sanctum::actingAs($staffA);
        $this->getJson("/api/v1/clubs/{$clubA->slug}/reservations")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_tournament_endpoints(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer, ['format' => 'knockout', 'name' => 'Copa API']);
        $category = $this->categoryFor($tournament, $organizer);

        $this->getJson("/api/v1/tournaments/{$tournament->slug}")->assertNotFound(); // borrador
        $this->openRegistration($tournament, $organizer);
        $this->getJson('/api/v1/tournaments?sport=padel')->assertOk()->assertJsonFragment(['name' => 'Copa API']);

        $player = User::factory()->create();
        Sanctum::actingAs($player);
        $registration = $this->postJson("/api/v1/categories/{$category->id}/registrations")->assertCreated()
            ->assertJsonPath('data.status', 'confirmed')->json('data.id');
        $this->postJson("/api/v1/categories/{$category->id}/registrations")->assertUnprocessable();
        $this->getJson('/api/v1/me/registrations')->assertOk()->assertJsonPath('data.0.id', $registration);

        $this->registerPlayers($category, 1);
        $this->getJson("/api/v1/categories/{$category->id}/matches")->assertNotFound(); // sin fixture publicado
        $this->publishFixture($tournament, $category, $organizer);

        $match = TournamentMatch::where('tournament_category_id', $category->id)->first();
        $this->getJson("/api/v1/categories/{$category->id}/matches")->assertOk()->assertJsonPath('data.0.round_name', 'Final');

        // Un jugador no puede cargar resultados.
        $this->postJson("/api/v1/matches/{$match->id}/results", ['sets' => [[6, 1], [6, 2]]])->assertForbidden();

        Sanctum::actingAs($organizer);
        $this->postJson("/api/v1/matches/{$match->id}/results", ['sets' => [[6, 5], [6, 2]]])->assertUnprocessable();
        $this->postJson("/api/v1/matches/{$match->id}/results", ['sets' => [[6, 1], [6, 2]]])->assertOk()
            ->assertJsonPath('data.result.summary', '6-1 6-2')->assertJsonPath('data.status', 'played');
        $this->postJson("/api/v1/matches/{$match->id}/results", ['sets' => [[1, 6], [2, 6]]])->assertUnprocessable()->assertJsonValidationErrors('reason');
    }

    public function test_round_robin_standings_endpoint(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer, ['format' => 'round_robin']);
        $category = $this->categoryFor($tournament, $organizer);
        $this->openRegistration($tournament, $organizer);
        $this->registerPlayers($category, 3);
        $this->publishFixture($tournament, $category, $organizer);

        $this->getJson("/api/v1/categories/{$category->id}/standings")->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.position', 1);
    }
}
