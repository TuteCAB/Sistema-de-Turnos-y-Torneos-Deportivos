<?php

namespace Tests\Feature\Clubs;

use App\Actions\Facilities\ManageFacilityImages;
use App\Enums\ClubRole;
use App\Livewire\ClubPanel\Facilities;
use App\Livewire\ClubPanel\FacilityEditor;
use App\Models\Facility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\CreatesClubs;
use Tests\TestCase;

class FacilityManagementTest extends TestCase
{
    use CreatesClubs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function validForm(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Cancha Central', 'type' => 'covered', 'surface' => 'Sintético', 'capacity' => '4',
            'description' => '', 'features' => ['lighting'], 'base_price' => '25000',
            'slot_granularity_minutes' => '30', 'slot_duration_minutes' => '90', 'status' => 'active',
            'sports' => [(string) $this->sport('padel')->id],
        ], $overrides);
    }

    public function test_admin_creates_a_facility(): void
    {
        [$club, $admin] = $this->clubWith();

        Livewire::actingAs($admin)->test(FacilityEditor::class, ['club' => $club])
            ->set('form', $this->validForm())
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('club.facilities.edit', [$club, 'cancha-central']));

        $facility = Facility::firstWhere('slug', 'cancha-central');
        $this->assertSame($club->id, $facility->club_id);
        $this->assertSame(90, $facility->slot_duration_minutes);
        $this->assertSame('25000.00', $facility->base_price);
        $this->assertSame(['lighting'], $facility->features);
        $this->assertSame([$this->sport('padel')->id], $facility->sports()->pluck('sports.id')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'facility.created', 'club_id' => $club->id]);
    }

    public function test_facility_validation(): void
    {
        [$club, $admin] = $this->clubWith();
        $this->facilityFor($club, ['name' => 'Cancha 1', 'slug' => 'cancha-1']);

        Livewire::actingAs($admin)->test(FacilityEditor::class, ['club' => $club])
            ->set('form', $this->validForm([
                'name' => 'Cancha 1',                                   // repetida en el club
                'base_price' => '-5',
                'slot_granularity_minutes' => '60', 'slot_duration_minutes' => '90', // no es múltiplo
                'sports' => [(string) $this->sport('hockey')->id],     // el club no la ofrece
            ]))
            ->call('save')
            ->assertHasErrors(['form.name', 'form.base_price', 'form.slot_duration_minutes', 'form.sports.0']);
    }

    public function test_same_facility_name_is_allowed_in_different_clubs(): void
    {
        [$clubA, $adminA] = $this->clubWith();
        [$clubB] = $this->clubWith();
        $this->facilityFor($clubB, ['name' => 'Cancha Central', 'slug' => 'cancha-central']);

        Livewire::actingAs($adminA)->test(FacilityEditor::class, ['club' => $clubA])
            ->set('form', $this->validForm())->call('save')->assertHasNoErrors();
    }

    public function test_weekly_schedule_with_price_bands(): void
    {
        [$club, $admin] = $this->clubWith();
        $facility = $this->facilityFor($club, ['slot_duration_minutes' => 60, 'slot_granularity_minutes' => 30]);

        Livewire::actingAs($admin)->test(FacilityEditor::class, ['club' => $club, 'facility' => $facility])
            ->set('week.1', [
                ['opens_at' => '08:00', 'closes_at' => '18:00', 'price' => ''],
                ['opens_at' => '18:00', 'closes_at' => '24:00', 'price' => '30000'],
            ])
            ->call('copyMondayToWeekdays')
            ->set('week.6', [['opens_at' => '09:30', 'closes_at' => '13:00', 'price' => '']])
            ->call('saveSchedules')
            ->assertHasNoErrors();

        $schedules = $facility->schedules()->get();
        $this->assertCount(11, $schedules); // 5 días x 2 franjas + sábado
        $night = $schedules->firstWhere(fn ($s) => $s->day_of_week === 3 && $s->opens_minute === 1080);
        $this->assertSame(1440, $night->closes_minute);
        $this->assertSame('24:00', $night->closesAt());
        $this->assertSame('30000.00', $night->price);
        $this->assertTrue($schedules->where('day_of_week', 0)->isEmpty()); // domingo cerrado
    }

    public function test_schedule_validation(): void
    {
        [$club, $admin] = $this->clubWith();
        $facility = $this->facilityFor($club, ['slot_duration_minutes' => 60, 'slot_granularity_minutes' => 30]);

        Livewire::actingAs($admin)->test(FacilityEditor::class, ['club' => $club, 'facility' => $facility])
            ->set('week.1', [
                ['opens_at' => '08:00', 'closes_at' => '12:00', 'price' => ''],
                ['opens_at' => '11:00', 'closes_at' => '14:00', 'price' => ''],   // superpuesta
            ])
            ->set('week.2', [['opens_at' => '08:15', 'closes_at' => '12:00', 'price' => '']])   // no alineada
            ->set('week.3', [['opens_at' => '20:00', 'closes_at' => '18:00', 'price' => '']])   // invertida
            ->set('week.4', [['opens_at' => '10:00', 'closes_at' => '10:30', 'price' => '']])   // menor a un turno
            ->set('week.5', [['opens_at' => 'abc', 'closes_at' => '12:00', 'price' => '']])     // formato
            ->set('week.6', [['opens_at' => '08:00', 'closes_at' => '12:00', 'price' => '-1']]) // precio
            ->call('saveSchedules')
            ->assertHasErrors(['week.1.1', 'week.2.0', 'week.3.0', 'week.4.0', 'week.5.0', 'week.6.0']);

        $this->assertSame(0, $facility->schedules()->count());
    }

    public function test_images_are_validated_stored_and_served(): void
    {
        Storage::fake('public');
        [$club, $admin] = $this->clubWith();
        $facility = $this->facilityFor($club);

        $component = Livewire::actingAs($admin)->test(FacilityEditor::class, ['club' => $club, 'facility' => $facility]);

        $component->set('photo', UploadedFile::fake()->image('chica.jpg', 200, 150))->call('uploadPhoto')->assertHasErrors('photo');
        $component->set('photo', UploadedFile::fake()->create('virus.pdf', 100, 'application/pdf'))->call('uploadPhoto')->assertHasErrors('photo');

        $component->set('photo', UploadedFile::fake()->image('cancha.jpg', 1200, 800))->call('uploadPhoto')->assertHasNoErrors();

        $image = $facility->images()->first();
        $this->assertNotNull($image);
        $this->assertMatchesRegularExpression("#^clubs/{$club->id}/facilities/{$facility->id}/[A-Za-z0-9]{32}\\.jpg$#", $image->path);
        Storage::disk('public')->assertExists($image->path);

        $this->get($image->url())->assertOk();
        $this->get('/media/clubs/../../.env')->assertNotFound();
        $this->get('/media/otra-carpeta/'.str_repeat('a', 32).'.jpg')->assertNotFound();

        $component->call('removePhoto', $image->id);
        Storage::disk('public')->assertMissing($image->path);
    }

    public function test_image_limit_per_facility(): void
    {
        Storage::fake('public');
        [$club, $admin] = $this->clubWith();
        $facility = $this->facilityFor($club);
        $action = app(ManageFacilityImages::class);

        foreach (range(1, ManageFacilityImages::MAX_IMAGES) as $i) {
            $action->add($admin, $facility, UploadedFile::fake()->image("f{$i}.png", 800, 600));
        }

        $this->expectException(ValidationException::class);
        $action->add($admin, $facility, UploadedFile::fake()->image('extra.png', 800, 600));
    }

    public function test_deleting_a_facility_is_soft_and_frees_its_name(): void
    {
        [$club, $admin] = $this->clubWith(ClubRole::Admin);
        $facility = $this->facilityFor($club, ['name' => 'Cancha Vieja', 'slug' => 'cancha-vieja']);

        Livewire::actingAs($admin)->test(Facilities::class, ['club' => $club])
            ->call('delete', $facility->id);

        $this->assertSoftDeleted($facility);

        Livewire::actingAs($admin)->test(FacilityEditor::class, ['club' => $club])
            ->set('form', $this->validForm(['name' => 'Cancha Vieja']))->call('save')->assertHasNoErrors();
        $this->assertSame('cancha-vieja-2', Facility::latest('id')->first()->slug);
    }

    public function test_public_page_shows_facilities_schedules_and_policy(): void
    {
        [$club] = $this->clubWith(ClubRole::Admin, ['name' => 'Club Muestra']);
        $facility = $this->facilityFor($club, ['name' => 'Cancha Azul', 'slug' => 'cancha-azul', 'base_price' => 18000]);
        $facility->schedules()->create(['day_of_week' => 1, 'opens_minute' => 480, 'closes_minute' => 1380]);
        $this->facilityFor($club, ['name' => 'Cancha Oculta', 'slug' => 'oculta', 'status' => 'inactive']);

        $this->get(route('clubs.show', $club))->assertOk()
            ->assertSee('Cancha Azul')->assertSee('18.000')->assertSee('08:00–23:00')
            ->assertDontSee('Cancha Oculta')
            ->assertSee('hasta 24 h antes');
    }
}
