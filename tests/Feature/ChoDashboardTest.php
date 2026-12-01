<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Guardian;
use App\Models\HealthStation;
use App\Models\User;
use App\Models\VaccinationSchedule;
use App\Models\Vaccine;
use App\Models\VaccineInventory;
use App\Services\EpiScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChoDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_cho_dashboard_shows_actionable_cards_charts_and_shortcuts(): void
    {
        $cho = User::factory()->create(['role' => 'CHO_ADMIN', 'must_change_password' => false]);
        $station = $this->seedStationWithChildren(3);
        $bcg = Vaccine::where('name', 'BCG')->firstOrFail();
        VaccineInventory::create(['health_station_id' => $station->id, 'vaccine_id' => $bcg->id, 'vaccine' => 'BCG', 'quantity' => 2, 'reorder_level' => 5]);
        // Complete BCG for one child so the antigen bar has a completion rate.
        VaccinationSchedule::where('vaccine', 'BCG')->orderBy('id')->first()->update(['status' => 'COMPLETED']);

        $response = $this->actingAs($cho)->get(route('cho.dashboard'))->assertOk();

        $response->assertSee('City Health Office — Tacloban City', false)
            ->assertSee('DOH National Immunization Program (NIP)')
            ->assertSee('Reporting Date: '.now()->format('M d, Y'))
            ->assertSee('Export Summary')
            ->assertSee('Add BHW')
            ->assertDontSee('data-print-dashboard', false)
            ->assertDontSee('Ctrl K')
            ->assertDontSee('data-command-palette', false)
            ->assertSee('data-lucide="package-x"', false)
            ->assertDontSee('package-alert')
            ->assertSee('View →')
            ->assertSee('NIP Antigen Coverage vs. 95% DOH Target')
            ->assertSee(route('cho.forecast', ['vaccine_id' => $bcg->id]), false)
            ->assertSee('6-Month Immunization &amp; Demand Outlook', false)
            ->assertSee('ML projected demand')
            ->assertSee(route('inventory.index', ['status' => 'low']), false)
            ->assertSee(e(route('inventory.index', ['station' => $station->id, 'status' => 'low'])), false)
            ->assertSee('Restock →')
            ->assertSee('Critical shortage alerts')
            ->assertSee(route('cho.bhws.index'), false);
    }

    public function test_kpi_numbers_are_formatted_with_thousands_separators(): void
    {
        $cho = User::factory()->create(['role' => 'CHO_ADMIN', 'must_change_password' => false]);
        $this->seedStationWithChildren(1);
        $schedule = VaccinationSchedule::firstOrFail();
        // 1,200 extra pending doses (due in the future, one per dose number) to cross the thousands boundary.
        $rows = [];
        for ($i = 0; $i < 1200; $i++) {
            $rows[] = ['child_id' => $schedule->child_id, 'vaccine' => 'Load Test', 'vaccine_id' => $schedule->vaccine_id, 'dose_number' => 100 + $i,
                'scheduled_date' => today()->addMonths(3)->toDateString(), 'due_date' => today()->addMonths(3)->toDateString(),
                'status' => 'UPCOMING', 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            VaccinationSchedule::insert($chunk);
        }

        $this->actingAs($cho)->get(route('cho.dashboard'))->assertOk()->assertSeeInOrder(['Pending Vaccinations', '1,2']);
    }

    public function test_cho_can_export_the_dashboard_summary_and_bhw_cannot(): void
    {
        $cho = User::factory()->create(['role' => 'CHO_ADMIN', 'must_change_password' => false]);
        $bhw = User::factory()->create(['role' => 'BHW', 'must_change_password' => false]);
        $this->seedStationWithChildren(2);

        $this->actingAs($bhw)->get(route('cho.dashboard.export'))->assertForbidden();
        $response = $this->actingAs($cho)->get(route('cho.dashboard.export'))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('VaxTrack CHO Administrative Summary', $csv);
        $this->assertStringContainsString('"Registered children",2', $csv);
        $this->assertStringContainsString('"NIP antigen","Doses due to date",Completed', $csv);
        $this->assertStringContainsString('Month,"Scheduled doses","ML projected demand"', $csv);
    }

    private function seedStationWithChildren(int $count): HealthStation
    {
        $station = HealthStation::create(['name' => 'Dashboard Station', 'barangay' => 'North', 'status' => 'ACTIVE']);
        for ($i = 0; $i < $count; $i++) {
            $guardian = Guardian::create(['first_name' => 'Maria', 'last_name' => 'Cruz '.$i, 'relationship' => 'Mother', 'contact_number' => '09171234567']);
            $child = Child::create([
                'guardian_id' => $guardian->id, 'health_station_id' => $station->id, 'first_name' => 'Child', 'last_name' => 'Cruz '.$i,
                'sex' => 'Female', 'date_of_birth' => today()->subMonths(2)->toDateString(), 'barangay' => 'North', 'status' => 'ACTIVE',
            ]);
            app(EpiScheduleService::class)->syncChild($child);
        }

        return $station;
    }
}
