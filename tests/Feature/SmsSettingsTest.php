<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Guardian;
use App\Models\HealthStation;
use App\Models\SmsNotification;
use App\Models\User;
use App\Models\VaccinationSchedule;
use App\Services\SkySmsService;
use App\Services\SmsSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.skysms.base_url' => 'https://skysms.example/api/v1',
            'services.skysms.api_key' => 'test-api-key',
        ]);
        Http::fake(['*' => Http::response(['success' => true, 'unique_message_id' => 'msg_1'], 201)]);
    }

    public function test_defaults_apply_while_no_setting_rows_exist(): void
    {
        $settings = app(SmsSettings::class);

        config(['services.skysms.simulate' => true]);
        $this->assertFalse($settings->apiEnabled(), 'Falls back to .env SMS_SIMULATE.');
        config(['services.skysms.simulate' => false]);
        $this->assertTrue($settings->apiEnabled());
        $this->assertFalse($settings->manualTestingEnabled());
        $this->assertSame(200, $settings->dailyLimit());
    }

    public function test_cho_admin_can_change_sms_settings_and_bhw_cannot(): void
    {
        $cho = User::factory()->create(['role' => 'CHO_ADMIN', 'must_change_password' => false]);
        [$bhw] = $this->makeBhwAndReminder();
        $payload = ['sms_api_enabled' => '1', 'manual_sms_testing_enabled' => '1', 'daily_sms_limit' => '50'];

        $this->actingAs($bhw)->put(route('cho.settings.sms.update'), $payload)->assertForbidden();

        $this->actingAs($cho)->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('Live SMS API Gateway')
            ->assertSee('Credit-Saver Simulation Mode (0 credits used)')
            ->assertSee('Daily SMS Credit Limit')
            ->assertSee('Manual SMS Reminder Controls (Testing Mode)');
        $this->actingAs($cho)->put(route('cho.settings.sms.update'), $payload)->assertRedirect(route('settings.edit'));

        $settings = new SmsSettings;
        $this->assertTrue($settings->apiEnabled());
        $this->assertTrue($settings->manualTestingEnabled());
        $this->assertSame(50, $settings->dailyLimit());
        $this->assertDatabaseHas('system_settings', ['key' => 'daily_sms_limit', 'value' => '50', 'updated_by' => $cho->id]);

        $this->actingAs($bhw)->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('Only CHO administrators can change these settings.')
            ->assertDontSee('Save SMS settings');
    }

    public function test_sms_monitoring_stays_visible_as_a_log_and_only_manual_controls_toggle(): void
    {
        [$bhw, $reminder] = $this->makeBhwAndReminder();

        // OFF (default): link and delivery log visible; manual tools hidden; manual endpoints refused.
        $this->actingAs($bhw)->get(route('bhw.dashboard'))->assertOk()->assertSee('SMS Monitoring');
        $this->actingAs($bhw)->get(route('sms.index', ['tab' => 'all']))->assertOk()
            ->assertSee('SMS Monitoring')
            ->assertSee('Undelivered')
            ->assertSee('Due Soon — Next 7 Days', false)
            ->assertSee('Patient &amp; Guardian', false)
            ->assertSee('Reminder Stages')
            ->assertSee('7d: Scheduled')
            ->assertSee('Manual Controls: Hidden (Auto-only)')
            ->assertDontSee('Manage Reminders')
            ->assertDontSee('Send Next SMS')
            ->assertDontSee('Send Next Reminder')
            ->assertDontSee('data-sms-bulk-checkbox', false)
            ->assertDontSee('<th scope="col">Action</th>', false);
        $this->actingAs($bhw)->postJson(route('sms.send', $reminder))->assertForbidden();
        $this->actingAs($bhw)->postJson(route('sms.bulk-send'), ['notification_ids' => [$reminder->id]])->assertForbidden();
        $this->actingAs($bhw)->patchJson(route('sms.update', $reminder), ['status' => 'SENT'])->assertForbidden();
        $this->assertSame('PENDING', $reminder->fresh()->status);
        Http::assertNothingSent();

        // ON: the same page gains the checkbox column, bulk bar, Action column and modal.
        app(SmsSettings::class)->update([SmsSettings::MANUAL_TESTING => true, SmsSettings::API_ENABLED => false]);

        $this->actingAs($bhw)->get(route('sms.index', ['tab' => 'all']))
            ->assertSee('Manual Testing Controls: ON')
            ->assertSee('Live SMS API: OFF (Simulation Mode)')
            ->assertSee('Manage Reminders')
            ->assertSee('Send Next SMS')
            ->assertSee('Send Next Reminder')
            ->assertSee('data-sms-bulk-checkbox', false)
            ->assertSee('<th scope="col">Action</th>', false);
        $this->actingAs($bhw)->postJson(route('sms.send', $reminder))->assertOk();
    }

    public function test_live_api_switch_off_simulates_even_when_env_would_send(): void
    {
        config(['services.skysms.simulate' => false]);
        app(SmsSettings::class)->update([SmsSettings::API_ENABLED => false]);
        [, $reminder] = $this->makeBhwAndReminder();

        $this->assertSame('SENT', app(SkySmsService::class)->sendNotification($reminder)->status);
        Http::assertNothingSent();
    }

    public function test_daily_limit_blocks_gateway_requests_once_reached(): void
    {
        app(SmsSettings::class)->update([SmsSettings::API_ENABLED => true, SmsSettings::DAILY_LIMIT => 1]);
        [, $first] = $this->makeBhwAndReminder();
        $second = SmsNotification::where('id', '!=', $first->id)->firstOrFail();

        $this->assertSame('SENT', app(SkySmsService::class)->sendNotification($first)->status);
        $blocked = app(SkySmsService::class)->sendNotification($second);

        $this->assertSame('FAILED', $blocked->status);
        $this->assertStringContainsString('Daily SMS limit of 1 reached', $blocked->failure_reason);
        Http::assertSentCount(1);
        $this->assertSame(1, (new SmsSettings)->sendsToday());
    }

    private function makeBhwAndReminder(): array
    {
        $station = HealthStation::create(['name' => 'Settings Station', 'barangay' => 'North']);
        $bhw = User::factory()->create([
            'role' => 'BHW', 'account_status' => 'ACTIVE', 'must_change_password' => false, 'health_station_id' => $station->id,
        ]);
        $guardian = Guardian::create(['first_name' => 'Maria', 'last_name' => 'Santos', 'relationship' => 'Mother', 'contact_number' => '09171234567']);
        $child = Child::create([
            'guardian_id' => $guardian->id, 'health_station_id' => $station->id, 'first_name' => 'Ana', 'last_name' => 'Santos',
            'sex' => 'Female', 'date_of_birth' => today()->subMonth()->toDateString(), 'barangay' => 'North', 'status' => 'ACTIVE',
        ]);
        $schedule = VaccinationSchedule::create([
            'child_id' => $child->id, 'vaccine' => 'BCG', 'dose_number' => 1, 'scheduled_date' => today()->addDays(7),
        ]);
        $reminders = collect([7, 3])->map(fn ($days) => SmsNotification::create([
            'child_id' => $child->id, 'vaccination_schedule_id' => $schedule->id, 'reminder_days' => $days,
            'scheduled_date' => $schedule->scheduled_date, 'status' => 'PENDING',
        ]));

        return [$bhw, $reminders->first()];
    }
}
