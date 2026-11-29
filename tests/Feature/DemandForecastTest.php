<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Guardian;
use App\Models\HealthStation;
use App\Models\ImmunizationRecord;
use App\Models\User;
use App\Models\Vaccine;
use App\Models\VaccineInventory;
use App\Services\DemandForecastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemandForecastTest extends TestCase
{
    use RefreshDatabase;

    public function test_forecasts_use_pending_schedules_unexpired_stock_and_inferred_stockout_demand(): void
    {
        config(['forecast.python_binary' => base_path('missing-forecast-python.exe')]);

        $station = HealthStation::create([
            'name' => 'Forecast Test Station',
            'barangay' => 'Central',
            'status' => 'ACTIVE',
        ]);
        $vaccine = Vaccine::where('name', 'BCG')->firstOrFail();
        $guardian = Guardian::create([
            'first_name' => 'Lina',
            'last_name' => 'Cruz',
            'relationship' => 'Mother',
            'contact_number' => '09171234567',
        ]);
        $child = Child::create([
            'guardian_id' => $guardian->id,
            'health_station_id' => $station->id,
            'first_name' => 'Noah',
            'last_name' => 'Cruz',
            'sex' => 'Male',
            'date_of_birth' => today()->subYears(2)->toDateString(),
            'barangay' => 'Central',
            'status' => 'ACTIVE',
        ]);
        $inventory = VaccineInventory::create([
            'health_station_id' => $station->id,
            'vaccine_id' => $vaccine->id,
            'vaccine' => $vaccine->name,
            'quantity' => 60,
            'reorder_level' => 5,
        ]);
        $timestamps = ['created_at' => now(), 'updated_at' => now()];
        DB::table('vaccine_inventory_batches')->insert([
            array_merge([
                'vaccine_inventory_id' => $inventory->id,
                'batch_code' => 'EXPIRED',
                'received_at' => today()->subYear()->toDateString(),
                'expires_at' => today()->subDay()->toDateString(),
                'allocated_quantity' => 40,
                'remaining_quantity' => 40,
                'source' => 'MANUAL',
            ], $timestamps),
            array_merge([
                'vaccine_inventory_id' => $inventory->id,
                'batch_code' => 'VALID',
                'received_at' => today()->subMonth()->toDateString(),
                'expires_at' => today()->addYear()->toDateString(),
                'allocated_quantity' => 20,
                'remaining_quantity' => 20,
                'source' => 'MANUAL',
            ], $timestamps),
        ]);

        ImmunizationRecord::create([
            'child_id' => $child->id,
            'vaccine_id' => $vaccine->id,
            'vaccine' => $vaccine->name,
            'dose_number' => 1,
            'administered_at' => today()->subMonths(8)->toDateString(),
            'status' => 'COMPLETED',
            'validation_status' => 'VALID',
            'history_status' => 'ADMINISTERED',
        ]);

        DB::table('vaccine_inventory_movements')->insert([
            [
                'vaccine_inventory_id' => $inventory->id,
                'movement_type' => 'ADMINISTRATION',
                'quantity_change' => -1,
                'inventory_quantity_before' => 1,
                'inventory_quantity_after' => 0,
                'occurred_at' => today()->subMonths(7)->startOfDay()->toDateTimeString(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'vaccine_inventory_id' => $inventory->id,
                'movement_type' => 'RECEIPT',
                'quantity_change' => 10,
                'inventory_quantity_before' => 0,
                'inventory_quantity_after' => 10,
                'occurred_at' => today()->subMonths(5)->startOfDay()->toDateTimeString(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->createSchedule($child->id, $vaccine, 2, today()->subMonths(6), 'MISSED');
        $this->createSchedule($child->id, $vaccine, 3, now()->startOfMonth()->addMonth(), 'UPCOMING');
        $this->createSchedule($child->id, $vaccine, 4, now()->startOfMonth()->addMonth(), 'UPCOMING', true);

        $forecast = app(DemandForecastService::class)->forecasts([
            'station_id' => $station->id,
            'vaccine_id' => $vaccine->id,
            'horizon' => 1,
        ], true);
        $row = $forecast['forecasts'][0];

        $this->assertSame('fallback', $forecast['engine_status']);
        $this->assertSame(1, count($forecast['forecasts']));
        $this->assertSame(20, $row['current_unexpired_stock']);
        $this->assertSame(1, $row['forecast_months'][0]['scheduled_pending_doses']);
        $this->assertSame(1, (int) $row['historical_consumption']);
        $this->assertSame(2, (int) $row['stockout_adjusted_demand']);
        $this->assertSame(1, $row['horizon']);
        $this->assertArrayHasKey('quarterly_allocation_qty', $row);

        $cho = User::factory()->create([
            'role' => 'CHO_ADMIN',
            'must_change_password' => false,
        ]);
        $this->actingAs($cho)
            ->get(route('cho.forecast', [
                'station_id' => $station->id,
                'vaccine_id' => $vaccine->id,
                'horizon' => 1,
            ]))
            ->assertOk()
            ->assertSee('Forecast Test Station')
            ->assertSee('PHP moving average')
            ->assertSee('Fallback forecasting is active')
            ->assertSee('95% interval')
            ->assertSee('Export CSV')
            ->assertSee('Monthly Projected Demand vs. Unexpired Stock');

        $filters = [
            'station_id' => $station->id,
            'vaccine_id' => $vaccine->id,
            'horizon' => 1,
        ];
        $csvResponse = $this->get(route('cho.forecast.export', $filters));
        $csvResponse->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('"Health Station",Vaccine,Model', $csvResponse->streamedContent());
        $this->get(route('inventory.index', [
            'health_station_id' => $station->id,
            'vaccine_id' => $vaccine->id,
            'quantity' => 12,
        ]))
            ->assertOk()
            ->assertSee('Prefilled from Demand Forecast')
            ->assertSee('review batch number, expiry date, and quantity')
            ->assertSee('value="12"', false)
            ->assertSee('value="'.$vaccine->name.'"', false)
            ->assertSee('value="'.$station->id.'"', false)
            ->assertSee('selected', false)
            ->assertSee('name="batch_number"', false)
            ->assertSee('name="expires_at"', false)
            ->assertSee('inventory-prefill-highlight', false);

        $this->post(route('cho.forecast.generate'), $filters)
            ->assertRedirect(route('cho.forecast', $filters))
            ->assertSessionHas('status');

        $this->artisan('forecast:generate')->assertExitCode(0);
    }

    public function test_python_engine_is_used_when_a_test_interpreter_is_configured(): void
    {
        $pythonBinary = getenv('FORECAST_TEST_PYTHON');
        if (! $pythonBinary || ! is_file($pythonBinary)) {
            $this->markTestSkipped('Set FORECAST_TEST_PYTHON to run the Python process integration test.');
        }

        config(['forecast.python_binary' => $pythonBinary]);
        $station = HealthStation::create([
            'name' => 'Python Forecast Station',
            'barangay' => 'Central',
            'status' => 'ACTIVE',
        ]);
        $vaccine = Vaccine::where('name', 'BCG')->firstOrFail();

        $forecast = app(DemandForecastService::class)->forecasts([
            'station_id' => $station->id,
            'vaccine_id' => $vaccine->id,
            'horizon' => 1,
        ], true);

        $this->assertSame('python', $forecast['engine_status']);
        $this->assertSame('no_history', $forecast['forecasts'][0]['model_used']);
        $this->assertCount(1, $forecast['forecasts'][0]['forecast_months']);
    }

    private function createSchedule(
        int $childId,
        Vaccine $vaccine,
        int $doseNumber,
        Carbon $scheduledDate,
        string $status,
        bool $reviewRequired = false
    ): void {
        DB::table('vaccination_schedules')->insert([
            'child_id' => $childId,
            'vaccine_id' => $vaccine->id,
            'vaccine' => $vaccine->name,
            'dose_number' => $doseNumber,
            'scheduled_date' => $scheduledDate->toDateString(),
            'due_date' => $scheduledDate->toDateString(),
            'review_required' => $reviewRequired,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
