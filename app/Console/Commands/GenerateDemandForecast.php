<?php

namespace App\Console\Commands;

use App\Services\DemandForecastService;
use Illuminate\Console\Command;

class GenerateDemandForecast extends Command
{
    protected $signature = 'forecast:generate';

    protected $description = 'Generate and cache health-station vaccine demand forecasts';

    public function handle(DemandForecastService $forecasts): int
    {
        $result = $forecasts->refreshAll();
        $this->info('Generated forecasts for '.count($result['forecasts']).' station-vaccine pairs.');

        if (($result['engine_status'] ?? 'fallback') !== 'python') {
            $this->warn($result['engine_message'] ?? 'The PHP fallback engine was used.');
        }

        return self::SUCCESS;
    }
}
