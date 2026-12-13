<?php

namespace Tests\Feature\Reports;

use App\Actions\Reservations\BookReservation;
use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\ManageClubReservations;
use App\Domain\Reports\ClubStats;
use App\Domain\Reports\Exporters\CsvExporter;
use App\Domain\Reports\Period;
use App\Enums\ClubRole;
use App\Enums\ReservationStatus;
use App\Livewire\ClubPanel\Stats as ClubStatsPage;
use App\Livewire\Platform\Stats as PlatformStatsPage;
use App\Models\Club;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Concerns\CreatesClubs;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use CreatesClubs, RefreshDatabase;

    private Club $club;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00'));

        // Club con una cancha abierta 08–23 (15 h por día): 08–18 a $20.000 y 18–23 a $30.000.
        [$this->club, $this->admin] = $this->clubWith();
        $facility = $this->bookableFacility($this->club, ['name' => 'Cancha 1', 'slug' => 'cancha-1']);
        $manage = app(ManageClubReservations::class);
        $manual = fn (string $start, string $name) => $manage->createManual($this->admin, $this->club, [
            'facility_id' => $facility->id, 'sport_id' => $this->sport()->id, 'starts_at' => $start, 'customer_name' => $name,
        ]);

        // 2027-03-02: tres reservas efectivas (una online, dos del club) y una cancelada.
        $book = app(BookReservation::class);
        $player = User::factory()->create(['first_name' => 'Ana', 'last_name' => 'Gómez']);
        $book->confirm($player, $book->hold($player, $facility->id, $this->sport()->id, CarbonImmutable::parse('2027-03-02 18:00')));
        $manual('2027-03-02 10:00', 'Juan Pérez');
        $manual('2027-03-02 12:00', '=HYPERLINK("http://malo")'); // intento de inyección de fórmula en el CSV
        app(CancelReservation::class)->byClub($this->admin, $manual('2027-03-02 14:00', 'Cancela'), 'Lluvia');

        // Otro club con reservas que NUNCA deben aparecer en este club.
        [$other, $otherAdmin] = $this->clubWith();
        $otherFacility = $this->bookableFacility($other);
        $manage->createManual($otherAdmin, $other, ['facility_id' => $otherFacility->id, 'sport_id' => $this->sport()->id, 'starts_at' => '2027-03-02 10:00', 'customer_name' => 'Ajeno']);
    }

    private function period(): Period
    {
        return Period::between(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-07'));
    }

    public function test_kpis_are_exact_and_isolated_by_club(): void
    {
        $k = (new ClubStats($this->club, $this->period()))->kpis();

        $this->assertSame(3, $k['effective']);
        $this->assertSame(1, $k['cancelled']);
        $this->assertSame(70000.0, $k['income']); // 30.000 + 20.000 + 20.000
        $this->assertSame(180, $k['booked_minutes']);
        $this->assertSame(15 * 60 * 7, $k['open_minutes']);
        $this->assertSame(round(180 / 6300 * 100, 1), $k['occupancy']);
        $this->assertSame(25.0, $k['cancellation_rate']); // 1 de 4
        $this->assertSame(33.3, $k['online_share']);
    }

    public function test_series_are_zero_filled_and_grouped(): void
    {
        $stats = new ClubStats($this->club, $this->period());

        $daily = $stats->daily();
        $this->assertCount(7, $daily);
        $this->assertSame(['date' => '2027-03-02', 'reservations' => 3, 'income' => 70000.0], $daily[1]);
        $this->assertSame(0, $daily[0]['reservations']);

        $hours = collect($stats->byHour())->pluck('reservations', 'hour');
        $this->assertSame(1, $hours['10:00']);
        $this->assertSame(0, $hours['11:00']);
        $this->assertSame(1, $hours['18:00']);

        $this->assertSame([['sport' => 'Pádel', 'reservations' => 3]], $stats->bySport());
        $this->assertSame(['web' => 1, 'admin' => 2, 'tournament' => 0], $stats->bySource());
        $this->assertSame('Cancha 1', $stats->byFacility()[0]['facility']);
        $this->assertSame(3.0, $stats->byFacility()[0]['booked_hours']);
    }

    public function test_sport_filter_and_no_show(): void
    {
        Reservation::where('customer_name', 'Juan Pérez')->first()->forceFill(['status' => ReservationStatus::NoShow])->save();
        $k = (new ClubStats($this->club, $this->period()))->kpis();
        $this->assertSame(1, $k['no_show']);
        $this->assertSame(50000.0, $k['income']); // la ausencia no suma ingresos

        $this->assertSame(0, (new ClubStats($this->club, $this->period(), $this->sport('futbol')->id))->kpis()['effective']);
    }

    public function test_period_validation(): void
    {
        $this->expectException(ValidationException::class);
        Period::resolve('custom', '2027-01-01', '2028-06-01');
    }

    public function test_csv_export_is_excel_friendly_and_safe(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('club.reports', ['club' => $this->club, 'type' => 'reservas', 'periodo' => 'custom', 'desde' => '2027-03-01', 'hasta' => '2027-03-07']))
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(explode("\n", substr($csv, 3))));
        $this->assertStringStartsWith('Código;Fecha;Desde;Hasta;Instalación', $lines[0]);
        $this->assertCount(5, $lines); // encabezado + 4 reservas (incluye la cancelada)
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(';=HYPERLINK', $csv);
        $this->assertStringContainsString('30000,00', $csv);
        $this->assertStringNotContainsString('Ajeno', $csv);
        $this->assertStringContainsString('attachment; filename=', $response->headers->get('Content-Disposition'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.exported', 'club_id' => $this->club->id]);

        foreach (['instalaciones', 'diario', 'inscripciones'] as $type) {
            $this->actingAs($this->admin)->get(route('club.reports', ['club' => $this->club, 'type' => $type]))->assertOk();
        }
        $this->actingAs($this->admin)->get(route('club.reports', ['club' => $this->club, 'type' => 'usuarios']))->assertNotFound();
    }

    public function test_csv_cell_sanitizing(): void
    {
        $this->assertSame("'=1+1", CsvExporter::cell('=1+1'));
        $this->assertSame("'+54 341", CsvExporter::cell('+54 341'));
        $this->assertSame("'@SUM(A1)", CsvExporter::cell('@SUM(A1)'));
        $this->assertSame('12,50', CsvExporter::cell(12.5));
        $this->assertSame('', CsvExporter::cell(null));
        $this->assertSame('Juan', CsvExporter::cell('Juan'));
    }

    public function test_report_permissions_by_role_and_club(): void
    {
        $staff = User::factory()->create();
        $organizer = User::factory()->create();
        $this->addMember($this->club, $staff, ClubRole::Staff);
        $this->addMember($this->club, $organizer, ClubRole::Organizer);
        [$otherClub, $otherAdmin] = $this->clubWith();

        $this->actingAs($staff)->get(route('club.stats', $this->club))->assertOk()->assertSee('Estadísticas');
        $this->actingAs($staff)->get(route('club.reports', ['club' => $this->club, 'type' => 'diario']))->assertOk();
        $this->actingAs($organizer)->get(route('club.stats', $this->club))->assertForbidden();
        $this->actingAs($organizer)->get(route('club.reports', ['club' => $this->club, 'type' => 'reservas']))->assertForbidden();
        $this->actingAs($otherAdmin)->get(route('club.reports', ['club' => $this->club, 'type' => 'reservas']))->assertForbidden();
        $this->actingAs($otherAdmin)->get(route('club.stats', $this->club))->assertForbidden();
    }

    public function test_stats_page_filters(): void
    {
        Livewire::actingAs($this->admin)->test(ClubStatsPage::class, ['club' => $this->club])
            ->set('preset', 'custom')->set('from', '2027-03-01')->set('to', '2027-03-07')
            ->assertSee('Reservas por día')->assertSee('Cancha 1')->assertSee('70.000')
            ->set('to', '2026-01-01')->assertHasErrors('to')
            ->set('to', '2027-03-07')->set('sport', 'futbol')->assertSee('No hay datos en el período.');
    }

    public function test_platform_stats_and_csv_are_admin_only(): void
    {
        $this->actingAs($this->admin)->get(route('platform.stats'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('platform.reports'))->assertForbidden();

        $platformAdmin = User::factory()->platformAdmin()->create();
        Livewire::actingAs($platformAdmin)->test(PlatformStatsPage::class)
            ->set('preset', 'custom')->set('from', '2027-03-01')->set('to', '2027-03-07')
            ->assertSee('Resumen por club')->assertSee($this->club->name);

        $csv = $this->actingAs($platformAdmin)->get(route('platform.reports', ['periodo' => 'custom', 'desde' => '2027-03-01', 'hasta' => '2027-03-07']))
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Club;Ciudad;Estado', $csv);
        $this->assertStringContainsString('"'.$this->club->name.'";Rosario;Activo;1;1;3;1;70000,00', $csv);
    }

    public function test_api_stats_endpoint(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/clubs/{$this->club->slug}/stats")->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/clubs/{$this->club->slug}/stats?periodo=custom&desde=2027-03-01&hasta=2027-03-07")
            ->assertOk()->assertJsonPath('data.kpis.effective', 3)->assertJsonPath('data.kpis.income', 70000)
            ->assertJsonCount(7, 'data.daily');
        $this->getJson("/api/v1/clubs/{$this->club->slug}/stats?periodo=custom&desde=2027-01-01&hasta=2028-06-01")->assertUnprocessable();
    }
}
