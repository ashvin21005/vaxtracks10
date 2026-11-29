<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\HealthStation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TaclobanHealthStationsSeeder extends Seeder
{
    public function run(): void
    {
        $stations = [
            [
                'name' => 'Tacloban City Health Office (Main Health Center)',
                'address' => 'Brgy. 25, Downtown, Tacloban City',
                'barangays' => array_merge(
                    $this->numberedRange(1, 58, [3, 12, 39]),
                    $this->letteredBarangays([
                        '3-A', '5-A', '6-A', '8-A', '21-A', '23-A', '35-A', '42-A',
                        '43-A', '43-B', '44-A', '48-A', '48-B', '50-A', '50-B',
                        '51-A', '52-A', '54-A', '56-A',
                    ])
                ),
            ],
            [
                'name' => 'Sagkahan District Health Center',
                'address' => '647 Real St., Brgy. 61, Sagkahan, Tacloban City',
                'barangays' => array_merge(
                    $this->numberedRange(59, 68),
                    $this->letteredBarangays([
                        '59-A', '59-B', '60-A', '62-A', '62-B', '63-A', '64-A', '65-A', '66-A',
                    ])
                ),
            ],
            [
                'name' => 'V&G District Health Center',
                'address' => 'Calanipawan Rd., Brgy. 109, V&G Subd., Tacloban City',
                'barangays' => array_merge($this->letteredBarangays(['36-A', '95-A', '109-A']), [
                    'Barangay 95',
                    'Barangay 96',
                    'Barangay 109',
                ]),
            ],
            [
                'name' => 'San Jose District Health Center',
                'address' => 'Brgy. 86, San Jose, Tacloban City',
                'barangays' => array_merge(
                    $this->numberedRange(77, 90),
                    $this->letteredBarangays(['83-A', '83-B', '83-C', '84-A', '89-A'])
                ),
            ],
            [
                'name' => 'Abucay District Health Center',
                'address' => 'Tacloban–Babatngon Rd., Brgy. 91, Abucay, Tacloban City',
                'barangays' => array_merge(
                    ['Barangay 3', 'Barangay 39'],
                    $this->numberedRange(69, 76),
                    ['Barangay 91', 'Barangay 92', 'Barangay 110']
                ),
            ],
            [
                'name' => 'Diit District Health Center',
                'address' => 'Brgy. 99, Diit, Tacloban City',
                'barangays' => [
                    'Barangay 12',
                    'Barangay 37-A',
                    'Barangay 93',
                    'Barangay 94',
                    'Barangay 94-A',
                    'Barangay 99',
                    'Barangay 100',
                    'Barangay 103',
                    'Barangay 103-A',
                    'Barangay 104',
                ],
            ],
            [
                'name' => 'Sto. Niño District Health Center (GMA Super Health Center)',
                'address' => 'GMA Kapuso Village, Brgy. 106, Sto. Niño, Tacloban City',
                'barangays' => [
                    'Barangay 101',
                    'Barangay 105',
                    'Barangay 106',
                    'Barangay 107',
                    'Barangay 108',
                ],
            ],
            [
                'name' => 'Cabalawan Super Health Center',
                'address' => 'Brgy. 97, Cabalawan, Tacloban City',
                'barangays' => ['Barangay 97', 'Barangay 98', 'Barangay 102'],
            ],
            [
                'name' => 'Brgy. 49 Health Station',
                'address' => 'Brgy. 49 (Youngfield), Tacloban City',
                'barangays' => ['Barangay 49'],
            ],
            [
                'name' => 'Brgy. 69 Anibong Health Station',
                'address' => 'Brgy. 69, Anibong, Tacloban City',
                'barangays' => ['Barangay 69'],
            ],
            [
                'name' => 'Brgy. 83-C Taguictic Health Station',
                'address' => 'Brgy. 83-C, Taguictic, San Jose, Tacloban City',
                'barangays' => ['Barangay 83-C'],
            ],
            [
                'name' => 'Brgy. 84 Manlurip Health Station',
                'address' => 'Brgy. 84, Manlurip, San Jose, Tacloban City',
                'barangays' => ['Barangay 84'],
            ],
            [
                'name' => "Brgy. 88 Fisherman's Village Health Station",
                'address' => "Brgy. 88, Costa Brava / Fisherman's Village, San Jose, Tacloban City",
                'barangays' => ['Barangay 88'],
            ],
            [
                'name' => 'Brgy. 103 Palanog Health Station',
                'address' => 'Brgy. 103, Palanog Proper, Tacloban City',
                'barangays' => ['Barangay 103'],
            ],
            [
                'name' => 'Brgy. 110 Utap Health Station',
                'address' => 'Brgy. 110, Utap, Tacloban City',
                'barangays' => ['Barangay 110'],
            ],
        ];

        $barangayNames = collect($stations)
            ->flatMap(fn (array $station) => $station['barangays'])
            ->unique()
            ->values();
        $barangayIds = Barangay::query()
            ->whereIn('official_name', $barangayNames)
            ->pluck('id', 'official_name');
        $missingBarangays = $barangayNames->diff($barangayIds->keys());

        if ($missingBarangays->isNotEmpty()) {
            throw new RuntimeException(
                'Run BarangaySeeder before TaclobanHealthStationsSeeder. Missing: '.$missingBarangays->implode(', ')
            );
        }

        DB::transaction(function () use ($stations, $barangayIds): void {
            foreach ($stations as $stationData) {
                $station = HealthStation::updateOrCreate(
                    ['name' => $stationData['name']],
                    [
                        'barangay' => $stationData['barangays'][0],
                        'address' => $stationData['address'],
                        'status' => 'ACTIVE',
                    ]
                );

                $station->barangays()->sync(
                    collect($stationData['barangays'])
                        ->map(fn (string $name) => $barangayIds[$name])
                        ->all()
                );
            }
        });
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
