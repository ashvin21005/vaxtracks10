<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Guardian;
use App\Models\HealthStation;
use App\Models\SmsNotification;
use App\Models\User;
use App\Models\Vaccine;
use App\Models\VaccineInventory;
use App\Services\EpiScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BhwDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_bhw_dashboard_shows_station_stock_quick_actions_and_clickable_rows(): void
    {
        $station = HealthStation::create(['name' => 'Palanog Health Station', 'barangay' => 'Barangay 103', 'status' => 'ACTIVE']);
        $otherStation = HealthStation::create(['name' => 'Other Station', 'barangay' => 'Barangay 1', 'status' => 'ACTIVE']);
        $bhw = User::factory()->create(['role' => 'BHW', 'must_change_password' => false, 'health_station_id' => $station->id]);
        $child = $this->makeChild($station, 'Lia');
        $this->makeChild($otherStation, 'Other');
        $bcg = Vaccine::where('name', 'BCG')->firstOrFail();
        $mmr = Vaccine::where('name', 'MMR')->firstOrFail();
        VaccineInventory::create(['health_station_id' => $station->id, 'vaccine_id' => $bcg->id, 'vaccine' => 'BCG', 'quantity' => 1, 'reorder_level' => 5]);
        VaccineInventory::create(['health_station_id' => $station->id, 'vaccine_id' => $mmr->id, 'vaccine' => 'MMR', 'quantity' => 500, 'reorder_level' => 5]);
        VaccineInventory::create(['health_station_id' => $otherStation->id, 'vaccine_id' => $bcg->id, 'vaccine' => 'BCG', 'quantity' => 0, 'reorder_level' => 5]);

        $response = $this->actingAs($bhw)->get(route('bhw.dashboard'))->assertOk();

        $response->assertSeeInOrder(['Immunization dashboard', 'Palanog Health Station', '·', 'BHW Workspace', '·', now()->format('M d, Y')])
            ->assertSee('Station Vaccine Stock Status')
            ->assertSee('Low Stock')
            ->assertSee('In Stock')
            ->assertDontSee('Out of Stock')
            ->assertSee('View Inventory →', false)
            ->assertSee('Quick Actions')
            ->assertSee('Immunization history')
            ->assertDontSee('Map + Heat Layer')
            ->assertDontSee('No doses are due.')
            ->assertDontSee('No overdue vaccinations.')
            ->assertSee('data-row-href="'.route('patients.show', $child).'"', false);

        // Pending reminders count only this station's children.
        $stationPending = SmsNotification::where('status', 'PENDING')->whereHas('child', fn ($q) => $q->where('health_station_id', $station->id))->count();
        $this->assertGreaterThan(0, SmsNotification::where('status', 'PENDING')->count() - $stationPending);
        $response->assertSeeInOrder(['Pending reminders', number_format($stationPending)]);
    }

    private function makeChild(HealthStation $station, string $firstName): Child
    {
        $guardian = Guardian::create(['first_name' => 'Ana', 'last_name' => 'Reyes', 'relationship' => 'Mother', 'contact_number' => '09171234567']);
        $child = Child::create([
            'guardian_id' => $guardian->id, 'health_station_id' => $station->id, 'first_name' => $firstName, 'last_name' => 'Reyes',
            'sex' => 'Female', 'date_of_birth' => today()->subDays(30)->toDateString(), 'barangay' => $station->barangay, 'status' => 'ACTIVE',
        ]);
        app(EpiScheduleService::class)->syncChild($child);

        return $child;
    }
}
