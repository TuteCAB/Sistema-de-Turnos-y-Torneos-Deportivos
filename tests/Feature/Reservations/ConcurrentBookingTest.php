<?php

namespace Tests\Feature\Reservations;

use App\Enums\ClubRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesClubs;
use Tests\TestCase;

/**
 * Prueba de concurrencia REAL: N procesos PHP independientes (cada uno con su propia
 * conexión a MariaDB) intentan reservar el mismo turno en el mismo instante.
 * Debe ganar exactamente uno. No usa RefreshDatabase porque los procesos hijos
 * necesitan ver datos confirmados; limpia las tablas al terminar.
 */
class ConcurrentBookingTest extends TestCase
{
    use CreatesClubs;

    private const PROCESSES = 8;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true]);
        $this->truncateAll();
        $this->seedBase();
    }

    protected function tearDown(): void
    {
        $this->truncateAll();
        parent::tearDown();
    }

    private function truncateAll(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (Schema::getTableListing() as $table) {
            $name = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            if ($name !== 'migrations') {
                DB::table($name)->truncate();
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    /** @return array<int, string> salida de cada proceso */
    private function race(array $userIds, int $facilityId, int $sportId, array $starts): array
    {
        $php = PHP_BINARY;
        $script = base_path('tests/Concurrency/book.php');
        $barrier = microtime(true) + 3; // tiempo para que todos los procesos terminen de arrancar
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => config('database.default'),
            'DB_DATABASE' => config('database.connections.'.config('database.default').'.database'),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ]);

        $processes = [];
        foreach ($userIds as $i => $userId) {
            $cmd = [$php, $script, (string) $userId, (string) $facilityId, (string) $sportId, $starts[$i], (string) $barrier];
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($proc);
            $processes[] = [$proc, $pipes];
        }

        $outputs = [];
        foreach ($processes as [$proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
            $outputs[] = trim($out) ?: 'ERROR '.trim($err);
        }

        return $outputs;
    }

    public function test_only_one_of_many_simultaneous_requests_gets_the_slot(): void
    {
        [$club] = $this->clubWith(ClubRole::Admin);
        $facility = $this->bookableFacility($club);
        $users = User::factory()->count(self::PROCESSES)->create()->pluck('id')->all();
        $start = CarbonImmutable::now()->addDays(2)->setTime(18, 0)->format('Y-m-d H:i');

        $outputs = $this->race($users, $facility->id, $this->sport()->id, array_fill(0, self::PROCESSES, $start));

        $ok = array_values(array_filter($outputs, fn ($o) => str_starts_with($o, 'OK')));
        $conflicts = array_filter($outputs, fn ($o) => $o === 'CONFLICT');
        $errors = array_filter($outputs, fn ($o) => str_starts_with($o, 'ERROR'));

        $this->assertSame([], array_values($errors), 'Ningún proceso debe fallar con error inesperado');
        $this->assertCount(1, $ok, 'Exactamente una reserva gana: '.implode(' | ', $outputs));
        $this->assertCount(self::PROCESSES - 1, $conflicts);
        $this->assertSame(1, DB::table('reservations')->whereIn('status', ['pending', 'confirmed'])->count());
        $this->assertSame(2, DB::table('reservation_slots')->count());
    }

    public function test_simultaneous_overlapping_requests_with_different_starts(): void
    {
        [$club] = $this->clubWith(ClubRole::Admin);
        $facility = $this->bookableFacility($club, ['slot_duration_minutes' => 90]);
        $users = User::factory()->count(4)->create()->pluck('id')->all();
        $day = CarbonImmutable::now()->addDays(2)->format('Y-m-d');

        // 10:00–11:30, 10:30–12:00 y 11:00–12:30 se superponen todas entre sí (dos piden 10:00).
        $outputs = $this->race($users, $facility->id, $this->sport()->id, ["{$day} 10:00", "{$day} 10:30", "{$day} 11:00", "{$day} 10:00"]);

        $this->assertSame([], array_values(array_filter($outputs, fn ($o) => str_starts_with($o, 'ERROR'))), implode(' | ', $outputs));
        $this->assertCount(1, array_filter($outputs, fn ($o) => str_starts_with($o, 'OK')), implode(' | ', $outputs));
        $this->assertNoOverlaps($facility->id);
    }

    public function test_mixed_race_never_leaves_overlapping_reservations(): void
    {
        [$club] = $this->clubWith(ClubRole::Admin);
        $facility = $this->bookableFacility($club, ['slot_duration_minutes' => 90]);
        $users = User::factory()->count(self::PROCESSES)->create()->pluck('id')->all();
        $day = CarbonImmutable::now()->addDays(2)->format('Y-m-d');
        $starts = ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '12:30'];

        $outputs = $this->race($users, $facility->id, $this->sport()->id, array_map(fn ($t) => "{$day} {$t}", $starts));

        $this->assertSame([], array_values(array_filter($outputs, fn ($o) => str_starts_with($o, 'ERROR'))), implode(' | ', $outputs));
        $this->assertGreaterThanOrEqual(2, count(array_filter($outputs, fn ($o) => str_starts_with($o, 'OK'))));
        $this->assertNoOverlaps($facility->id);
    }

    private function assertNoOverlaps(int $facilityId): void
    {
        $overlaps = DB::table('reservations as a')
            ->join('reservations as b', fn ($j) => $j->on('a.facility_id', '=', 'b.facility_id')->on('a.id', '<', 'b.id'))
            ->where('a.facility_id', $facilityId)
            ->whereIn('a.status', ['pending', 'confirmed'])->whereIn('b.status', ['pending', 'confirmed'])
            ->whereColumn('a.starts_at', '<', 'b.ends_at')->whereColumn('a.ends_at', '>', 'b.starts_at')
            ->count();

        $this->assertSame(0, $overlaps, 'Hay reservas activas superpuestas');
    }
}
