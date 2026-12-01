<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Database-backed SMS settings, edited by CHO admins on the Settings page.
 *
 * - sms_api_enabled: true sends through the live SMS gateway (uses credits); false is
 *   Credit-Saver Simulation Mode. While the row is missing, .env SMS_SIMULATE decides.
 * - manual_sms_testing_enabled: shows SMS Monitoring and its manual send/override tools to BHWs.
 * - daily_sms_limit: hard cap on real gateway requests per day (Philippine date).
 */
class SmsSettings
{
    public const API_ENABLED = 'sms_api_enabled';

    public const MANUAL_TESTING = 'manual_sms_testing_enabled';

    public const DAILY_LIMIT = 'daily_sms_limit';

    public const DEFAULT_DAILY_LIMIT = 200;

    private const SENDS_PREFIX = 'sms_api_sends:';

    public function apiEnabled(): bool
    {
        $value = $this->get(self::API_ENABLED);

        return $value === null
            ? ! config('services.skysms.simulate', false)
            : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function manualTestingEnabled(): bool
    {
        return filter_var($this->get(self::MANUAL_TESTING) ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public function dailyLimit(): int
    {
        return max(0, (int) ($this->get(self::DAILY_LIMIT) ?? self::DEFAULT_DAILY_LIMIT));
    }

    public function sendsToday(): int
    {
        return (int) ($this->get($this->sendsKey()) ?? 0);
    }

    /**
     * Reserves one real gateway request against today's limit. Returns false, and reserves nothing,
     * once the limit is reached. Safe under concurrent sends (row lock).
     */
    public function reserveGatewaySend(): bool
    {
        $limit = $this->dailyLimit();
        $key = $this->sendsKey();

        return DB::transaction(function () use ($limit, $key) {
            SystemSetting::query()->insertOrIgnore([
                'key' => $key, 'value' => '0', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $counter = SystemSetting::query()->where('key', $key)->lockForUpdate()->firstOrFail();
            if ((int) $counter->value >= $limit) {
                return false;
            }
            $counter->update(['value' => (string) ((int) $counter->value + 1)]);
            unset($this->memo[$key]);

            return true;
        });
    }

    public function update(array $values, ?User $user = null): void
    {
        DB::transaction(function () use ($values, $user) {
            foreach ($values as $key => $value) {
                SystemSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'updated_by' => $user?->id]
                );
            }
        });
        $this->memo = [];
    }

    /** @var array<string, ?string> values already read during this request */
    private array $memo = [];

    private function get(string $key): ?string
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = SystemSetting::query()->where('key', $key)->value('value');
        }

        return $this->memo[$key];
    }

    private function sendsKey(): string
    {
        return self::SENDS_PREFIX.now('Asia/Manila')->toDateString();
    }
}
