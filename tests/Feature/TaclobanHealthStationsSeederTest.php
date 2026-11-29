<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\HealthStation;
use Database\Seeders\BarangaySeeder;
use Database\Seeders\TaclobanHealthStationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaclobanHealthStationsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_all_requested_stations_and_barangay_mappings_idempotently(): void
    {
        $customBarangay = Barangay::create([
            'official_name' => 'Barangay 2',
            'name' => 'Existing locality',
            'city' => 'Tacloban City',
            'province' => 'Leyte',
        ]);
        $this->seed(BarangaySeeder::class);

        $this->assertSame('Existing locality', $customBarangay->fresh()->name);
        $this->assertSame('', Barangay::query()->where('official_name', 'Barangay 10')->value('name'));

        $legacyStation = HealthStation::create([
            'name' => 'VNG Health Center',
            'barangay' => 'Barangay 109',
            'address' => 'Existing address',
            'status' => 'ACTIVE',
        ]);

        $this->seed(TaclobanHealthStationsSeeder::class);
        $stationIds = HealthStation::query()
            ->where('name', '!=', $legacyStation->name)
            ->pluck('id', 'name');
        $this->seed(TaclobanHealthStationsSeeder::class);

        $this->assertCount(16, HealthStation::all());
        $this->assertSame($legacyStation->id, $legacyStation->fresh()->id);
        $this->assertSame('Existing address', $legacyStation->fresh()->address);

        $expectedBarangays = [
            'Tacloban City Health Office (Main Health Center)' => array_merge(
                $this->numberedRange(1, 58, [3, 12, 39]),
                $this->letteredBarangays([
                    '3-A', '5-A', '6-A', '8-A', '21-A', '23-A', '35-A', '42-A',
                    '43-A', '43-B', '44-A', '48-A', '48-B', '50-A', '50-B',
                    '51-A', '52-A', '54-A', '56-A',
                ])
            ),
            'Sagkahan District Health Center' => array_merge(
                $this->numberedRange(59, 68),
                $this->letteredBarangays([
                    '59-A', '59-B', '60-A', '62-A', '62-B', '63-A', '64-A', '65-A', '66-A',
                ])
            ),
            'V&G District Health Center' => array_merge(
                $this->letteredBarangays(['36-A', '95-A', '109-A']),
                ['Barangay 95', 'Barangay 96', 'Barangay 109']
            ),
            'San Jose District Health Center' => array_merge(
                $this->numberedRange(77, 90),
                $this->letteredBarangays(['83-A', '83-B', '83-C', '84-A', '89-A'])
            ),
            'Abucay District Health Center' => array_merge(
                ['Barangay 3', 'Barangay 39'],
                $this->numberedRange(69, 76),
                ['Barangay 91', 'Barangay 92', 'Barangay 110']
            ),
            'Diit District Health Center' => [
                'Barangay 12', 'Barangay 37-A', 'Barangay 93', 'Barangay 94',
                'Barangay 94-A', 'Barangay 99', 'Barangay 100', 'Barangay 103',
                'Barangay 103-A', 'Barangay 104',
            ],
            'Sto. Niño District Health Center (GMA Super Health Center)' => [
                'Barangay 101', 'Barangay 105', 'Barangay 106', 'Barangay 107', 'Barangay 108',
            ],
            'Cabalawan Super Health Center' => ['Barangay 97', 'Barangay 98', 'Barangay 102'],
            'Brgy. 49 Health Station' => ['Barangay 49'],
            'Brgy. 69 Anibong Health Station' => ['Barangay 69'],
            'Brgy. 83-C Taguictic Health Station' => ['Barangay 83-C'],
            'Brgy. 84 Manlurip Health Station' => ['Barangay 84'],
            "Brgy. 88 Fisherman's Village Health Station" => ['Barangay 88'],
            'Brgy. 103 Palanog Health Station' => ['Barangay 103'],
            'Brgy. 110 Utap Health Station' => ['Barangay 110'],
        ];

        $this->assertCount(15, $expectedBarangays);
        foreach ($expectedBarangays as $name => $expected) {
            $station = HealthStation::query()->where('name', $name)->firstOrFail();
            $actual = $station->barangays()->pluck('official_name')->all();
            sort($expected);
            sort($actual);

            $this->assertSame($stationIds[$name], $station->id);
            $this->assertSame('ACTIVE', $station->status);
            $this->assertSame($expected, $actual, "Incorrect barangays for {$name}.");
        }
    }

    private function numberedRange(int $start, int $end, array $excluded = []): array
    {
        return array_map(
            fn (int $number) => "Barangay {$number}",
            array_values(array_diff(range($start, $end), $excluded))
        );
    }

    private function letteredBarangays(array $suffixes): array
    {
        return array_map(fn (string $suffix) => "Barangay {$suffix}", $suffixes);
    }
}
