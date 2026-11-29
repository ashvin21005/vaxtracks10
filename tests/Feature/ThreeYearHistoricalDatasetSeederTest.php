<?php

namespace Tests\Feature;

use App\Models\HealthStation;
use App\Models\User;
use Database\Seeders\BarangaySeeder;
use Database\Seeders\TaclobanHealthStationsSeeder;
use Database\Seeders\ThreeYearHistoricalDatasetSeeder;
use Database\Seeders\VaccineSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ThreeYearHistoricalDatasetSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_seeds_the_complete_idempotent_three_year_dataset_and_quarterly_inventory_ledger(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00'));
        $this->seed([
            BarangaySeeder::class,
            TaclobanHealthStationsSeeder::class,
            VaccineSeeder::class,
        ]);
        User::factory()->create([
            'role' => 'CHO_ADMIN',
            'account_status' => 'ACTIVE',
            'health_station_id' => null,
        ]);

        $this->seed(ThreeYearHistoricalDatasetSeeder::class);

        $this->assertSame(3300, DB::table('children')->count());
        $this->assertSame(3300, DB::table('guardians')->count());
        $this->assertSame(49500, DB::table('vaccination_schedules')->count());
        $this->assertSame(
            DB::table('vaccination_schedules')->where('status', 'COMPLETED')->count(),
            DB::table('immunization_records')->count()
        );
        $this->assertSame(5808, DB::table('immunization_records')->where('record_type', 'HISTORICAL')->count());
        $this->assertSame(5808, DB::table('immunization_records')
            ->where('record_type', 'HISTORICAL')
            ->whereNotNull('verified_by')
            ->whereNotNull('verified_at')
            ->where('date_precision', 'DAY')
            ->count());
        $this->assertSame(0, DB::table('vaccination_schedules')
            ->whereDate('scheduled_date', '<=', '2026-11-29')
            ->where('status', '!=', 'COMPLETED')
            ->count());
        $this->assertSame(0, DB::table('vaccination_schedules')
            ->whereDate('scheduled_date', '>', '2026-11-29')
            ->where('status', '!=', 'UPCOMING')
            ->count());
        $this->assertSame(0, DB::table('children')
            ->join('guardians', 'guardians.id', '=', 'children.guardian_id')
            ->whereColumn('children.address', '!=', 'guardians.address')
            ->count());
        $this->assertSame(0, DB::table('children')->whereDate('date_of_birth', '>', '2026-11-29')->count());

        $this->assertSame('BB-000001', DB::table('children')->orderBy('baby_book_id')->value('baby_book_id'));
        $this->assertSame('BB-003300', DB::table('children')->orderByDesc('baby_book_id')->value('baby_book_id'));
        $this->assertSame(2145, DB::table('children')->where('place_of_birth_type', 'Hospital')->count());
        $this->assertSame(759, DB::table('children')->where('place_of_birth_type', 'Birthing Facility')->count());
        $this->assertSame(396, DB::table('children')->where('place_of_birth_type', 'Other')->count());
        $this->assertFalse(Schema::hasColumn('guardians', 'sms_consent'));

        $expectedQuotas = [
            'Tacloban City Health Office (Main Health Center)' => [134, 140, 146],
            'Sto. Niño District Health Center (GMA Super Health Center)' => [118, 123, 129],
            'Sagkahan District Health Center' => [106, 110, 114],
            'San Jose District Health Center' => [101, 105, 109],
            'V&G District Health Center' => [98, 102, 105],
            'Abucay District Health Center' => [93, 97, 100],
            'Diit District Health Center' => [90, 93, 97],
            'Cabalawan Super Health Center' => [72, 75, 78],
            'Brgy. 69 Anibong Health Station' => [42, 44, 46],
            'Brgy. 103 Palanog Health Station' => [40, 42, 43],
            "Brgy. 88 Fisherman's Village Health Station" => [36, 37, 39],
            'Brgy. 110 Utap Health Station' => [36, 37, 39],
            'Brgy. 83-C Taguictic Health Station' => [31, 33, 34],
            'Brgy. 84 Manlurip Health Station' => [30, 31, 32],
            'Brgy. 49 Health Station' => [30, 31, 32],
        ];
        foreach ($expectedQuotas as $stationName => $yearlyCounts) {
            $station = HealthStation::query()->where('name', $stationName)->firstOrFail();
            $barangays = $station->barangays()->pluck('official_name')->all();
            $satelliteBarangay = match ($stationName) {
                'Tacloban City Health Office (Main Health Center)' => 'Barangay 49',
                'Sagkahan District Health Center' => 'Barangay 69',
                'San Jose District Health Center' => null,
                'Abucay District Health Center' => 'Barangay 110',
                'Diit District Health Center' => 'Barangay 103',
                default => null,
            };
            if ($stationName === 'San Jose District Health Center') {
                $barangays = array_values(array_diff($barangays, ['Barangay 83-C', 'Barangay 84', 'Barangay 88']));
            } elseif ($satelliteBarangay !== null) {
                $barangays = array_values(array_diff($barangays, [$satelliteBarangay]));
            }

            $this->assertSame(0, DB::table('children')
                ->where('health_station_id', $station->id)
                ->whereNotIn('barangay', $barangays)
                ->count(), "A child is outside the configured scope for {$stationName}.");

            foreach ($yearlyCounts as $yearIndex => $count) {
                [$start, $end] = [
                    ['2023-12-01', '2024-11-30'],
                    ['2024-12-01', '2025-11-30'],
                    ['2025-12-01', '2026-11-29'],
                ][$yearIndex];
                $this->assertSame($count, DB::table('children')
                    ->where('health_station_id', $station->id)
                    ->whereBetween('date_of_birth', [$start, $end])
                    ->count(), 'Incorrect year '.($yearIndex + 1)." quota for {$stationName}.");
            }
        }

        $this->assertSame(1365, DB::table('vaccine_inventory_batches')->count());
        $this->assertSame(1260, DB::table('vaccine_inventory_batches')->where('batch_code', 'not like', '%2026Q4-%')->where('remaining_quantity', 0)->count());
        $this->assertSame(105, DB::table('vaccine_inventory_batches')->where('batch_code', 'like', '%2026Q4-%')->count());
        $this->assertSame(0, DB::table('vaccine_inventory_batches')
            ->where('batch_code', 'like', '%2026Q4-%')
            ->where('expires_at', '<=', '2026-11-29')
            ->count());
        $historicalAllocations = DB::table('vaccine_inventory_batches as batches')
            ->join('vaccine_inventory as inventory', 'inventory.id', '=', 'batches.vaccine_inventory_id')
            ->where('batches.batch_code', 'not like', '%2026Q4-%')
            ->select('inventory.vaccine', DB::raw('SUM(batches.allocated_quantity) AS total'))
            ->groupBy('inventory.vaccine')
            ->pluck('total', 'vaccine');
        $this->assertSame([
            'BCG' => 501,
            'Hepatitis B' => 471,
            'IPV' => 7593,
            'MMR' => 7920,
            'OPV' => 11880,
            'PCV' => 10893,
            'Pentavalent' => 10893,
        ], $historicalAllocations->sortKeys()->all());

        $activeBatches = DB::table('vaccine_inventory_batches')
            ->where('batch_code', 'like', '%2026Q4-%')
            ->get(['allocated_quantity', 'remaining_quantity']);
        foreach ($activeBatches as $batch) {
            $ratio = $batch->remaining_quantity / $batch->allocated_quantity;
            $this->assertGreaterThanOrEqual(0.60, $ratio);
            $this->assertLessThanOrEqual(0.85, $ratio);
        }

        $stockMismatchCount = DB::table('vaccine_inventory as inventory')
            ->join('vaccine_inventory_batches as batches', 'batches.vaccine_inventory_id', '=', 'inventory.id')
            ->select('inventory.id')
            ->groupBy('inventory.id', 'inventory.quantity')
            ->havingRaw('inventory.quantity != SUM(batches.remaining_quantity)')
            ->count();
        $this->assertSame(0, $stockMismatchCount);

        $movementMismatchCount = DB::table('vaccine_inventory_batches as batches')
            ->leftJoin('vaccine_inventory_movements as movements', 'movements.vaccine_inventory_batch_id', '=', 'batches.id')
            ->groupBy('batches.id', 'batches.remaining_quantity')
            ->havingRaw('batches.remaining_quantity != COALESCE(SUM(movements.quantity_change), 0)')
            ->count();
        $this->assertSame(0, $movementMismatchCount);
        $this->assertSame(0, DB::table('immunization_records as records')
            ->join('children', 'children.id', '=', 'records.child_id')
            ->where('records.record_type', 'LIVE')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('vaccine_inventory_batches as batches')
                    ->join('vaccine_inventory as inventory', 'inventory.id', '=', 'batches.vaccine_inventory_id')
                    ->whereColumn('batches.batch_code', 'records.batch_number')
                    ->whereColumn('inventory.health_station_id', 'children.health_station_id')
                    ->whereColumn('inventory.vaccine_id', 'records.vaccine_id');
            })
            ->count());

        $this->assertGreaterThan(0, DB::table('vaccination_schedules')->where('status', 'UPCOMING')->count());
        $this->assertSame(
            DB::table('vaccination_schedules')->where('status', 'UPCOMING')->count() * 3,
            DB::table('sms_notifications')->where('status', 'PENDING')->count()
        );

        $before = [
            DB::table('children')->count(),
            DB::table('vaccine_inventory_batches')->count(),
            DB::table('vaccine_inventory_movements')->count(),
        ];
        $this->seed(ThreeYearHistoricalDatasetSeeder::class);
        $this->assertSame($before, [
            DB::table('children')->count(),
            DB::table('vaccine_inventory_batches')->count(),
            DB::table('vaccine_inventory_movements')->count(),
        ]);
    }
}
