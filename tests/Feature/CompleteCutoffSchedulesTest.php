<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Guardian;
use App\Models\HealthStation;
use App\Models\ImmunizationRecord;
use App\Models\SmsNotification;
use App\Models\User;
use App\Models\VaccinationSchedule;
use App\Models\Vaccine;
use App\Models\VaccineInventory;
use App\Models\VaccineInventoryBatch;
use App\Services\EpiScheduleService;
use App\Services\SkySmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CompleteCutoffSchedulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 09:00:00');
        Http::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_confirms_pending_doses_up_to_the_cutoff_and_marks_their_reminders_sent(): void
    {
        [$bhw, $child, $station] = $this->makeStationBhwAndChild('2026-11-30');
        $bcg = $this->stock($station, 'BCG', 5);
        $this->assertSame(0, $child->immunizationRecords()->count());
        $bcgSchedule = VaccinationSchedule::where('child_id', $child->id)->where('vaccine', 'BCG')->firstOrFail();
        $this->assertSame(3, SmsNotification::where('vaccination_schedule_id', $bcgSchedule->id)->where('status', 'PENDING')->count());
        $later = VaccinationSchedule::where('child_id', $child->id)->whereDate('scheduled_date', '>', '2026-12-03')->get();
        $this->assertNotEmpty($later);

        $this->artisan('schedule:complete-cutoff', ['--cutoff' => '2026-12-03'])->assertSuccessful();

        $record = ImmunizationRecord::where('child_id', $child->id)->where('vaccine', 'BCG')->firstOrFail();
        $this->assertSame('2026-12-01', $record->administered_at->toDateString());
        $this->assertSame($bhw->id, $record->recorded_by);
        $this->assertSame('COMPLETED', $record->status);
        $this->assertSame($bcg['batch']->batch_code, $record->batch_number);
        $this->assertSame(4, $bcg['stock']->fresh()->quantity);
        $this->assertSame('COMPLETED', $bcgSchedule->fresh()->status);
        $this->assertSame(['SENT', 'SENT', 'SENT'], SmsNotification::where('vaccination_schedule_id', $bcgSchedule->id)
            ->orderByDesc('reminder_days')->pluck('status')->all());

        // Hepatitis B had no stock: still recorded, stock never goes negative.
        $hepB = ImmunizationRecord::where('child_id', $child->id)->where('vaccine', 'Hepatitis B')->firstOrFail();
        $this->assertNull($hepB->batch_number);
        $this->assertSame(0, VaccineInventory::where('health_station_id', $station->id)->where('quantity', '<', 0)->count());

        // Later doses stay pending, with their reminders still pending.
        foreach ($later as $schedule) {
            $this->assertSame('UPCOMING', $schedule->fresh()->status);
        }
        $this->assertSame(0, SmsNotification::whereIn('vaccination_schedule_id', $later->pluck('id'))->where('status', 'SENT')->count());
        Http::assertNothingSent();
    }

    public function test_running_it_again_changes_nothing(): void
    {
        [, $child, $station] = $this->makeStationBhwAndChild('2026-11-30');
        $bcg = $this->stock($station, 'BCG', 5);
        $this->artisan('schedule:complete-cutoff')->assertSuccessful();
        $records = ImmunizationRecord::count();
        $sent = SmsNotification::where('status', 'SENT')->count();

        $this->assertSame(0, Artisan::call('schedule:complete-cutoff'));
        $output = Artisan::output();
        foreach ([
            'Schedules confirmed vaccinated', 'Immunization records created', '7d SMS stages marked SENT',
            '3d SMS stages marked SENT', '1d SMS stages marked SENT', 'Pending schedules still <= 2026-12-03',
        ] as $label) {
            $this->assertMatchesRegularExpression('/'.preg_quote($label, '/').'\s*\|\s*0\s*\|/', $output, $output);
        }

        $this->assertSame($records, ImmunizationRecord::count());
        $this->assertSame($sent, SmsNotification::where('status', 'SENT')->count());
        $this->assertSame(4, $bcg['stock']->fresh()->quantity);
    }

    public function test_dry_run_writes_nothing(): void
    {
        [, $child] = $this->makeStationBhwAndChild('2026-11-30');

        $this->artisan('schedule:complete-cutoff', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, ImmunizationRecord::where('child_id', $child->id)->count());
        $this->assertSame(0, SmsNotification::where('status', 'SENT')->count());
    }

    public function test_sms_simulate_marks_reminders_sent_without_calling_the_gateway(): void
    {
        config(['services.skysms.simulate' => true, 'services.skysms.api_key' => 'real-key']);
        [, $child] = $this->makeStationBhwAndChild('2026-11-30');
        $reminder = SmsNotification::where('child_id', $child->id)->where('status', 'PENDING')->firstOrFail();

        $sent = app(SkySmsService::class)->sendNotification($reminder);
        $resent = app(SkySmsService::class)->resendNotification(
            SmsNotification::where('child_id', $child->id)->where('status', 'PENDING')->firstOrFail()
        );

        $this->assertSame('SENT', $sent->status);
        $this->assertSame('SENT', $resent->status);
        Http::assertNothingSent();
    }

    private function makeStationBhwAndChild(string $dateOfBirth): array
    {
        $station = HealthStation::create(['name' => 'Cutoff Station', 'barangay' => 'North']);
        $bhw = User::factory()->create([
            'role' => 'BHW',
            'account_status' => 'ACTIVE',
            'must_change_password' => false,
            'health_station_id' => $station->id,
        ]);
        $guardian = Guardian::create([
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'relationship' => 'Mother',
            'contact_number' => '09171234567',
        ]);
        $child = Child::create([
            'guardian_id' => $guardian->id,
            'health_station_id' => $station->id,
            'first_name' => 'Ana',
            'last_name' => 'Santos',
            'sex' => 'Female',
            'date_of_birth' => $dateOfBirth,
            'barangay' => 'North',
            'status' => 'ACTIVE',
        ]);
        app(EpiScheduleService::class)->syncChild($child);

        return [$bhw, $child->fresh(), $station];
    }

    private function stock(HealthStation $station, string $vaccineName, int $quantity): array
    {
        $vaccine = Vaccine::where('name', $vaccineName)->firstOrFail();
        $stock = VaccineInventory::create([
            'health_station_id' => $station->id,
            'vaccine_id' => $vaccine->id,
            'vaccine' => $vaccine->name,
            'quantity' => $quantity,
            'reorder_level' => 1,
        ]);
        $batch = VaccineInventoryBatch::create([
            'vaccine_inventory_id' => $stock->id,
            'batch_code' => 'CUTOFF-'.$vaccine->id,
            'received_at' => '2026-11-01',
            'expires_at' => '2027-06-30',
            'allocated_quantity' => $quantity,
            'remaining_quantity' => $quantity,
            'source' => 'CHO_MANUAL',
        ]);

        return ['stock' => $stock, 'batch' => $batch];
    }
}
