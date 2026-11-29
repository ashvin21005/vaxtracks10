<?php

namespace Database\Seeders;

use App\Models\HealthStation;
use App\Models\User;
use App\Models\Vaccine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ThreeYearHistoricalDatasetSeeder extends Seeder
{
    private const QUOTAS = [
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

    private const SHARED_BARANGAYS = [
        'Tacloban City Health Office (Main Health Center)' => ['Barangay 49'],
        'Sagkahan District Health Center' => ['Barangay 69'],
        'San Jose District Health Center' => ['Barangay 83-C', 'Barangay 84', 'Barangay 88'],
        'Abucay District Health Center' => ['Barangay 110'],
        'Diit District Health Center' => ['Barangay 103'],
    ];

    private const VACCINE_MULTIPLIERS = [
        'BCG' => 0.15,
        'Hepatitis B' => 0.14,
        'Pentavalent' => 3.30,
        'OPV' => 3.60,
        'PCV' => 3.30,
        'IPV' => 2.30,
        'MMR' => 2.40,
    ];

    private const VACCINE_CODES = [
        'BCG' => 'BCG',
        'Hepatitis B' => 'HEPB_BIRTH',
        'Pentavalent' => 'PENTAVALENT',
        'OPV' => 'OPV',
        'PCV' => 'PCV',
        'IPV' => 'IPV',
        'MMR' => 'MMR',
    ];

    private const FIRST_NAMES = [
        'Aira', 'Althea', 'Amihan', 'Angelo', 'Anika', 'Apolinario', 'Arnel', 'Bea',
        'Benjie', 'Carla', 'Celine', 'Christian', 'Daniel', 'Danica', 'Darius', 'Diana',
        'Elias', 'Elena', 'Emmanuel', 'Erika', 'Fernando', 'Francis', 'Gabriel', 'Grace',
        'Hannah', 'Ian', 'Irene', 'Janelle', 'Jasper', 'Jericho', 'Joy', 'Julius',
        'Katrina', 'Lara', 'Leandro', 'Liam', 'Lourdes', 'Marco', 'Mariel', 'Mika',
        'Nico', 'Noel', 'Paolo', 'Rafael', 'Ramon', 'Rosario', 'Sofia', 'Teresa',
        'Tomas', 'Victoria', 'Wilfredo', 'Yolanda',
    ];

    private const LAST_NAMES = [
        'Abellar', 'Abesamis', 'Abordo', 'Alcantara', 'Almendral', 'Amparo', 'Bacalso',
        'Bañez', 'Barredo', 'Bautista', 'Belen', 'Bernardo', 'Cabacang', 'Caballero',
        'Cabrera', 'Cajandig', 'Calumpiano', 'Canillas', 'Cañete', 'Casas', 'Castillo',
        'Ceniza', 'Coronado', 'Dacuycuy', 'Dela Cruz', 'Delos Santos', 'Dumlao',
        'Esguerra', 'Estrella', 'Fabian', 'Fernandez', 'Gabay', 'Gonzaga', 'Guinto',
        'Hernandez', 'Ibañez', 'Javier', 'Labro', 'Labrador', 'Lacaba', 'Lim',
        'Lorenzo', 'Mabini', 'Maceda', 'Magallanes', 'Malate', 'Manalo', 'Mendoza',
        'Montejo', 'Morales', 'Nicolas', 'Ocampo', 'Ortega', 'Pabalan', 'Pacheco',
        'Panganiban', 'Quijano', 'Ramos', 'Reyes', 'Roa', 'Salazar', 'Sarmiento',
        'Tabora', 'Tiu', 'Torres', 'Uy', 'Valencia', 'Villanueva',
    ];

    private const MIDDLE_NAMES = [
        'Abanilla', 'Aguirre', 'Alcala', 'Andrada', 'Aquino', 'Bantugan', 'Borja',
        'Cajipe', 'Carpio', 'Castañeda', 'Dela Peña', 'Espina', 'Galvez', 'Gomez',
        'Luna', 'Magsino', 'Mercado', 'Navarro', 'Pascual', 'Pineda', 'Ramos',
        'Rivera', 'Santos', 'Tugade', 'Villareal',
    ];

    private const HOSPITALS = [
        'Eastern Visayas Medical Center (EVMC) - Magsaysay Blvd, Downtown',
        'Tacloban City Hospital - Marasbaras',
        'ACE Medical Center-Tacloban - Tabuan National Hwy, Brgy. 78 (Marasbaras)',
        'Divine Word Hospital - M.H. Del Pilar St, Downtown',
        'Mother of Mercy Hospital - Ninoy Aquino Ave',
        'Remedios Trinidad Romualdez (RTR) Hospital - Calanipawan Rd',
        'United Shalom Hospital - Real St',
        'Tacloban Maternity Hospital - Justice Romualdez St, Downtown',
    ];

    private const BIRTHING_FACILITIES = [
        'Sagkahan District Health and Birthing Facility - 647 Real St, Brgy. 61 (Sagkahan)',
        'Abucay District Health Center & Birthing Facility - Tacloban-Babatngon Rd, Abucay',
        'V&G District Health Center - Birthing Facility - Brgy. 95-A, V&G Subdivision',
        'Mercy Grace Birthing Clinic - Jones St, Downtown',
        'Montana-Merin Birthing Clinic - Phase 4, Los Angeles St, V&G Subdivision',
        'Holy Child Maternity and Ultrasound Clinic - P&M Subdivision, Brgy. 91 (Abucay)',
        'Divine Rays Family Health Care Center - Malaki Subd, Abucay',
    ];

    private const PROTOCOL_DOSES = [
        'BCG' => [0],
        'Hepatitis B' => [0],
        'Pentavalent' => [42, 70, 98],
        'OPV' => [42, 70, 98],
        'PCV' => [42, 70, 98],
        'IPV' => [98, 270],
        'MMR' => [270, 365],
    ];

    private const QUARTERS = [
        ['year' => 2023, 'quarter' => 4, 'cohort' => 0, 'received_at' => '2023-12-01'],
        ['year' => 2024, 'quarter' => 1, 'cohort' => 0, 'received_at' => '2024-01-01'],
        ['year' => 2024, 'quarter' => 2, 'cohort' => 0, 'received_at' => '2024-04-01'],
        ['year' => 2024, 'quarter' => 3, 'cohort' => 0, 'received_at' => '2024-07-01'],
        ['year' => 2024, 'quarter' => 4, 'cohort' => 1, 'received_at' => '2024-10-01'],
        ['year' => 2025, 'quarter' => 1, 'cohort' => 1, 'received_at' => '2025-01-01'],
        ['year' => 2025, 'quarter' => 2, 'cohort' => 1, 'received_at' => '2025-04-01'],
        ['year' => 2025, 'quarter' => 3, 'cohort' => 1, 'received_at' => '2025-07-01'],
        ['year' => 2025, 'quarter' => 4, 'cohort' => 2, 'received_at' => '2025-10-01'],
        ['year' => 2026, 'quarter' => 1, 'cohort' => 2, 'received_at' => '2026-01-01'],
        ['year' => 2026, 'quarter' => 2, 'cohort' => 2, 'received_at' => '2026-04-01'],
        ['year' => 2026, 'quarter' => 3, 'cohort' => 2, 'received_at' => '2026-07-01'],
        ['year' => 2026, 'quarter' => 4, 'cohort' => 2, 'received_at' => '2026-11-01', 'active' => true],
    ];

    public function run(): void
    {
        if (DB::table('children')->where('baby_book_id', 'like', 'BB-%')->count() >= 3300) {
            $this->command?->warn('The historical dataset was not seeded: 3,300 or more BB patient IDs already exist.');

            return;
        }

        DB::transaction(function (): void {
            $stations = $this->loadStations();
            $vaccines = $this->ensureVaccines();
            [$stationActors, $choAdminId] = $this->loadActors($stations);
            $nextSequence = $this->nextBabyBookSequence();
            $patients = $this->buildPatients($stations, $stationActors, $nextSequence);

            $this->insertPatients($patients);
            $childIds = $this->childIdsByBabyBook($patients);
            foreach ($patients as &$patient) {
                $patient['child_id'] = $childIds[$patient['baby_book_id']];
            }
            unset($patient);

            [$consumption, $recordRows] = $this->buildImmunizationRows($patients, $vaccines);
            $scheduleRows = $this->buildScheduleRows($patients, $vaccines, $recordRows);
            $this->insertInChunks('immunization_records', $recordRows);
            $this->insertInChunks('vaccination_schedules', $scheduleRows);
            $this->insertUpcomingReminders($patients);
            $this->seedInventoryLedger($stations, $vaccines, $consumption, $stationActors, $choAdminId);
        });
    }

    private function loadStations(): array
    {
        $stations = HealthStation::query()
            ->with('barangays')
            ->where('status', 'ACTIVE')
            ->whereIn('name', array_keys(self::QUOTAS))
            ->get()
            ->keyBy('name');

        foreach (self::QUOTAS as $name => $annualQuotas) {
            $station = $stations->get($name);
            if (! $station) {
                throw new RuntimeException("Required active health station is missing: {$name}");
            }

            $barangays = $station->barangays->pluck('official_name')->all();
            $eligible = array_values(array_diff($barangays, self::SHARED_BARANGAYS[$name] ?? []));
            if ($eligible === []) {
                throw new RuntimeException("Health station has no eligible configured barangays: {$name}");
            }

            $station->setAttribute('seed_barangays', $eligible);
            if (array_sum($annualQuotas) < 1) {
                throw new RuntimeException("Invalid patient quota for health station: {$name}");
            }
        }

        $total = array_sum(array_map('array_sum', self::QUOTAS));
        if ($total !== 3300) {
            throw new RuntimeException("Historical dataset quotas total {$total}; expected 3,300.");
        }

        return $stations->all();
    }

    private function ensureVaccines(): array
    {
        $vaccines = [];
        foreach (self::VACCINE_CODES as $name => $epiCode) {
            $vaccine = Vaccine::query()->firstOrCreate(
                ['name' => $name],
                ['epi_code' => $epiCode, 'is_active' => true]
            );
            if ($vaccine->epi_code !== $epiCode || ! $vaccine->is_active) {
                $vaccine->update(['epi_code' => $epiCode, 'is_active' => true]);
            }
            $vaccines[$name] = $vaccine->fresh();
        }

        return $vaccines;
    }

    private function loadActors(array $stations): array
    {
        $choAdminId = User::query()
            ->whereIn('role', ['CHO_ADMIN', 'CHO'])
            ->where('account_status', 'ACTIVE')
            ->orderBy('id')
            ->value('id');
        if (! $choAdminId) {
            throw new RuntimeException('An active CHO user is required to record the historical stock allocations.');
        }

        $stationActors = [];
        foreach ($stations as $station) {
            $stationActors[$station->id] = User::query()
                ->where('role', 'BHW')
                ->where('account_status', 'ACTIVE')
                ->where('health_station_id', $station->id)
                ->orderBy('id')
                ->value('id') ?: $choAdminId;
        }

        return [$stationActors, (int) $choAdminId];
    }

    private function nextBabyBookSequence(): int
    {
        $sequence = 0;
        foreach (DB::table('children')->whereNotNull('baby_book_id')->pluck('baby_book_id') as $babyBookId) {
            if (preg_match('/^BB-(\d{6})$/', $babyBookId, $matches)) {
                $sequence = max($sequence, (int) $matches[1]);
            }
        }

        if ($sequence + 3300 > 999999) {
            throw new RuntimeException('Not enough six-digit BB patient IDs remain for the historical dataset.');
        }

        return $sequence + 1;
    }

    private function buildPatients(array $stations, array $stationActors, int $nextSequence): array
    {
        $yearRanges = [
            ['2023-12-01', '2024-11-30'],
            ['2024-12-01', '2025-11-30'],
            ['2025-12-01', min('2026-11-30', today()->toDateString())],
        ];
        $datePools = array_map(fn (array $range) => $this->weightedDatePool($range[0], $range[1]), $yearRanges);
        $birthTypeQuotas = $this->birthTypeQuotas();
        $existingPhones = array_fill_keys(DB::table('guardians')->pluck('contact_number')->all(), true);
        $phoneCounter = 100000000 + $nextSequence;
        $timestamp = now()->toDateTimeString();
        $patients = [];
        $position = 0;

        foreach (self::QUOTAS as $name => $annualQuotas) {
            $station = collect($stations)->firstWhere('name', $name);
            foreach ($annualQuotas as $yearIndex => $count) {
                if ($datePools[$yearIndex] === []) {
                    throw new RuntimeException('The selected historical date range is empty for year '.($yearIndex + 1).'.');
                }

                $birthTypeSequence = $this->birthTypeSequence($birthTypeQuotas[$name.'|'.$yearIndex]);
                $observedBirthTypes = ['Hospital' => 0, 'Birthing Facility' => 0, 'Other' => 0];
                for ($stationPosition = 0; $stationPosition < $count; $stationPosition++) {
                    $sequence = $nextSequence + $position;
                    $babyBookId = 'BB-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
                    $birthIndex = ($stationPosition * 7919 + $station->id * 37 + $yearIndex * 97) % count($datePools[$yearIndex]);
                    $dateOfBirth = $datePools[$yearIndex][$birthIndex];
                    $birthType = $birthTypeSequence[$stationPosition];
                    $observedBirthTypes[$birthType]++;
                    [$placeOfBirthType, $facility, $adminFacilityType, $verificationSource] = $this->birthFacility(
                        $birthType,
                        $position
                    );
                    $barangays = $station->seed_barangays;
                    $barangay = $barangays[($stationPosition + $yearIndex * 13) % count($barangays)];
                    $purok = 'Purok '.(($sequence % 8) + 1);
                    $street = ['Rizal St.', 'Mabini St.', 'San Jose St.', 'Real St.', 'Magsaysay Blvd.'][$sequence % 5];
                    $address = "{$purok}, {$street}, {$barangay}, Tacloban City";

                    while (isset($existingPhones['09'.str_pad((string) $phoneCounter, 9, '0', STR_PAD_LEFT)])) {
                        $phoneCounter++;
                    }
                    $phone = '09'.str_pad((string) $phoneCounter++, 9, '0', STR_PAD_LEFT);
                    $existingPhones[$phone] = true;

                    $patients[] = [
                        'baby_book_id' => $babyBookId,
                        'station_id' => (int) $station->id,
                        'station_name' => $name,
                        'actor_id' => (int) $stationActors[$station->id],
                        'annual_cohort' => $yearIndex,
                        'date_of_birth' => $dateOfBirth,
                        'birth_type' => $birthType,
                        'place_of_birth_type' => $placeOfBirthType,
                        'birth_facility' => $facility,
                        'admin_facility_type' => $adminFacilityType,
                        'verification_source' => $verificationSource,
                        'barangay' => $barangay,
                        'phone' => $phone,
                        'guardian_id' => null,
                        'child_id' => null,
                        'guardian_row' => [
                            'first_name' => self::FIRST_NAMES[($sequence * 3 + 11) % count(self::FIRST_NAMES)],
                            'middle_name' => strtoupper(substr(
                                self::MIDDLE_NAMES[$sequence % count(self::MIDDLE_NAMES)],
                                0,
                                1
                            )).'.',
                            'last_name' => self::LAST_NAMES[($sequence * 5 + $yearIndex) % count(self::LAST_NAMES)],
                            'relationship' => ['Mother', 'Father', 'Grandparent', 'Legal Guardian'][$sequence % 4],
                            'contact_number' => $phone,
                            'alternative_contact_number' => null,
                            'occupation' => null,
                            'address' => $address,
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ],
                        'child_row' => [
                            'baby_book_id' => $babyBookId,
                            'first_name' => self::FIRST_NAMES[($sequence * 7 + 3) % count(self::FIRST_NAMES)],
                            'middle_name' => self::MIDDLE_NAMES[($sequence * 11 + $yearIndex) % count(self::MIDDLE_NAMES)],
                            'last_name' => self::LAST_NAMES[($sequence * 5 + $yearIndex) % count(self::LAST_NAMES)],
                            'sex' => $sequence % 2 === 0 ? 'Male' : 'Female',
                            'date_of_birth' => $dateOfBirth,
                            'time_of_birth' => sprintf('%02d:%02d:00', $sequence % 24, ($sequence * 7) % 60),
                            'place_of_birth' => $placeOfBirthType,
                            'place_of_birth_type' => $placeOfBirthType,
                            'place_of_birth_details' => $placeOfBirthType === 'Other' ? 'Home Birth' : null,
                            'birth_facility' => $facility,
                            'birth_weight' => number_format(2.5 + (($sequence * 17) % 161) / 100, 2, '.', ''),
                            'purok' => $purok,
                            'street' => $street,
                            'barangay' => $barangay,
                            'address' => $address,
                            'health_station_id' => $station->id,
                            'status' => 'ACTIVE',
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ],
                    ];
                    $position++;
                }
                if ($observedBirthTypes !== $birthTypeQuotas[$name.'|'.$yearIndex]) {
                    throw new RuntimeException("Birth-facility counts do not match the cohort for {$name}.");
                }
            }
        }

        return $patients;
    }

    private function birthTypeSequence(array $counts): array
    {
        $slots = [];
        $categoryOrder = array_flip(array_keys($counts));
        foreach ($counts as $category => $count) {
            for ($index = 0; $index < $count; $index++) {
                $slots[] = [
                    'category' => $category,
                    'position' => ($index + 0.5) / $count,
                    'order' => $categoryOrder[$category],
                ];
            }
        }

        usort($slots, fn (array $left, array $right) => ($left['position'] <=> $right['position']) ?: ($left['order'] <=> $right['order'])
        );

        return array_column($slots, 'category');
    }

    private function birthTypeQuotas(): array
    {
        $percentages = ['Hospital' => 0.65, 'Birthing Facility' => 0.23, 'Other' => 0.12];
        $targets = ['Hospital' => 2145, 'Birthing Facility' => 759, 'Other' => 396];
        $groups = [];
        $allocated = array_fill_keys(array_keys($percentages), 0);

        foreach (self::QUOTAS as $stationName => $annualQuotas) {
            foreach ($annualQuotas as $yearIndex => $count) {
                $counts = [];
                $fractions = [];
                foreach ($percentages as $category => $percentage) {
                    $raw = $count * $percentage;
                    $counts[$category] = (int) floor($raw);
                    $fractions[$category] = $raw - $counts[$category];
                    $allocated[$category] += $counts[$category];
                }
                $groups[$stationName.'|'.$yearIndex] = [
                    'remaining' => $count - array_sum($counts),
                    'counts' => $counts,
                    'fractions' => $fractions,
                ];
            }
        }

        $categoryRemaining = [];
        foreach ($targets as $category => $target) {
            $categoryRemaining[$category] = $target - $allocated[$category];
        }

        $groups = $this->allocateBirthTypeRemainders($groups, $categoryRemaining);

        return array_map(fn (array $group) => $group['counts'], $groups);
    }

    private function allocateBirthTypeRemainders(array $groups, array $categoryRemaining): array
    {
        $groupKeys = array_keys($groups);
        $categories = array_keys($categoryRemaining);
        $source = 0;
        $firstGroupNode = 1;
        $firstCategoryNode = $firstGroupNode + count($groupKeys);
        $sink = $firstCategoryNode + count($categories);
        $graph = array_fill(0, $sink + 1, []);
        $categoryNodes = array_flip($categories);
        $addEdge = function (int $from, int $to, int $capacity) use (&$graph): void {
            $forwardIndex = count($graph[$from]);
            $reverseIndex = count($graph[$to]);
            $graph[$from][] = ['to' => $to, 'reverse' => $reverseIndex, 'capacity' => $capacity];
            $graph[$to][] = ['to' => $from, 'reverse' => $forwardIndex, 'capacity' => 0];
        };

        foreach ($groupKeys as $index => $key) {
            $groupNode = $firstGroupNode + $index;
            $addEdge($source, $groupNode, $groups[$key]['remaining']);
            foreach ($categories as $category) {
                if ($groups[$key]['fractions'][$category] > 0) {
                    $addEdge($groupNode, $firstCategoryNode + $categoryNodes[$category], 1);
                }
            }
        }
        foreach ($categories as $index => $category) {
            $addEdge($firstCategoryNode + $index, $sink, $categoryRemaining[$category]);
        }

        $flow = 0;
        $requiredFlow = array_sum(array_column($groups, 'remaining'));
        while (true) {
            $parents = array_fill(0, count($graph), null);
            $parents[$source] = [$source, -1];
            $queue = [$source];
            for ($cursor = 0; $cursor < count($queue) && $parents[$sink] === null; $cursor++) {
                $node = $queue[$cursor];
                foreach ($graph[$node] as $edgeIndex => $edge) {
                    if ($edge['capacity'] > 0 && $parents[$edge['to']] === null) {
                        $parents[$edge['to']] = [$node, $edgeIndex];
                        $queue[] = $edge['to'];
                    }
                }
            }
            if ($parents[$sink] === null) {
                break;
            }

            $pathFlow = PHP_INT_MAX;
            for ($node = $sink; $node !== $source;) {
                [$previous, $edgeIndex] = $parents[$node];
                $pathFlow = min($pathFlow, $graph[$previous][$edgeIndex]['capacity']);
                $node = $previous;
            }
            for ($node = $sink; $node !== $source;) {
                [$previous, $edgeIndex] = $parents[$node];
                $reverseIndex = $graph[$previous][$edgeIndex]['reverse'];
                $graph[$previous][$edgeIndex]['capacity'] -= $pathFlow;
                $graph[$node][$reverseIndex]['capacity'] += $pathFlow;
                $node = $previous;
            }
            $flow += $pathFlow;
        }

        if ($flow !== $requiredFlow) {
            throw new RuntimeException('Could not distribute exact birth-facility percentages.');
        }

        foreach ($groupKeys as $index => $key) {
            $groupNode = $firstGroupNode + $index;
            foreach ($graph[$groupNode] as $edge) {
                $categoryIndex = $edge['to'] - $firstCategoryNode;
                if ($categoryIndex >= 0 && $categoryIndex < count($categories) && $edge['capacity'] === 0) {
                    $category = $categories[$categoryIndex];
                    $groups[$key]['counts'][$category]++;
                    $groups[$key]['remaining']--;
                }
            }
            if ($groups[$key]['remaining'] !== 0) {
                throw new RuntimeException('Could not allocate each patient to a birth-facility category.');
            }
        }

        return $groups;
    }

    private function birthFacility(string $birthType, int $position): array
    {
        if ($birthType === 'Hospital') {
            return [
                'Hospital',
                self::HOSPITALS[$position % count(self::HOSPITALS)],
                'HOSPITAL',
                'HOSPITAL_RECORD',
            ];
        }

        if ($birthType === 'Birthing Facility') {
            $facility = self::BIRTHING_FACILITIES[$position % count(self::BIRTHING_FACILITIES)];
            $publicFacility = str_contains($facility, 'District Health');

            return [
                'Birthing Facility',
                $facility,
                $publicFacility ? 'BARANGAY_HEALTH_CENTER' : 'PRIVATE_CLINIC',
                $publicFacility ? 'HEALTH_CENTER_RECORD' : 'OTHER_DOCUMENT',
            ];
        }

        return ['Other', 'Home Birth', 'BARANGAY_HEALTH_CENTER', 'HEALTH_CENTER_RECORD'];
    }

    private function weightedDatePool(string $startDate, string $endDate): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();
        $pool = [];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $weight = $date->month >= 8 && $date->month <= 11 ? 6 : 5;
            for ($copy = 0; $copy < $weight; $copy++) {
                $pool[] = $date->toDateString();
            }
        }

        return $pool;
    }

    private function insertPatients(array &$patients): void
    {
        $guardianRows = array_column($patients, 'guardian_row');
        $this->insertInChunks('guardians', $guardianRows);

        $contactNumbers = array_column($guardianRows, 'contact_number');
        $guardianIds = $this->idMap('guardians', 'contact_number', $contactNumbers);
        $childRows = [];
        foreach ($patients as &$patient) {
            $patient['guardian_id'] = $guardianIds[$patient['phone']];
            $patient['child_row']['guardian_id'] = $patient['guardian_id'];
            $childRows[] = $patient['child_row'];
        }
        unset($patient);

        $this->insertInChunks('children', $childRows);
    }

    private function childIdsByBabyBook(array $patients): array
    {
        return $this->idMap('children', 'baby_book_id', array_column($patients, 'baby_book_id'));
    }

    private function idMap(string $table, string $key, array $values): array
    {
        $map = [];
        foreach (array_chunk($values, 500) as $chunk) {
            foreach (DB::table($table)->whereIn($key, $chunk)->get([$key, 'id']) as $row) {
                $map[$row->{$key}] = (int) $row->id;
            }
        }

        if (count($map) !== count(array_unique($values))) {
            throw new RuntimeException("Could not resolve all inserted {$table} IDs.");
        }

        return $map;
    }

    private function buildImmunizationRows(array $patients, array $vaccines): array
    {
        $rows = [];
        $consumption = [];
        $timestamp = now()->toDateTimeString();

        foreach ($patients as $patient) {
            foreach (self::PROTOCOL_DOSES as $vaccineName => $doseAges) {
                $vaccine = $vaccines[$vaccineName];
                foreach ($doseAges as $index => $ageDays) {
                    $administeredAt = Carbon::parse($patient['date_of_birth'])
                        ->addDays($ageDays)
                        ->toDateString();
                    if ($administeredAt > '2026-11-29') {
                        continue;
                    }

                    $isBirthDose = $ageDays === 0;
                    $isHistorical = $isBirthDose && $patient['birth_type'] !== 'Other';
                    $batchCode = $isHistorical
                        ? null
                        : $this->batchCode($administeredAt, $vaccineName, $patient['station_id']);
                    $row = [
                        'child_id' => $patient['child_id'],
                        'vaccine_id' => $vaccine->id,
                        'vaccine' => $vaccineName,
                        'dose_number' => $index + 1,
                        'administered_at' => $administeredAt,
                        'administered_month' => null,
                        'administered_year' => null,
                        'date_precision' => 'DAY',
                        'record_type' => $isHistorical ? 'HISTORICAL' : 'LIVE',
                        'history_status' => 'ADMINISTERED',
                        'administering_facility_type' => $isBirthDose
                            ? $patient['admin_facility_type']
                            : 'BARANGAY_HEALTH_CENTER',
                        'administering_facility_name' => $isBirthDose
                            ? ($patient['birth_type'] === 'Other' ? $patient['station_name'] : $patient['birth_facility'])
                            : $patient['station_name'],
                        'verification_source' => $isHistorical ? $patient['verification_source'] : null,
                        'guardian_reported' => false,
                        'vaccine_brand' => null,
                        'manufacturer' => null,
                        'batch_number' => $batchCode,
                        'validation_status' => 'VALID',
                        'verified_by' => $isHistorical ? $patient['actor_id'] : null,
                        'verified_at' => $isHistorical ? $timestamp : null,
                        'recorded_by' => $patient['actor_id'],
                        'status' => 'COMPLETED',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                    $rows[] = $row;

                    if ($batchCode !== null) {
                        $key = $batchCode;
                        $consumption[$key] = ($consumption[$key] ?? 0) + 1;
                    }
                }
            }
        }

        foreach (array_unique(array_column($patients, 'station_id')) as $stationId) {
            $expectedBirthDoses = count(array_filter(
                $patients,
                fn (array $patient) => $patient['station_id'] === $stationId && $patient['birth_type'] === 'Other'
            ));
            $actualBirthDoses = array_sum(array_map(
                fn (string $code, int $count) => str_ends_with($code, '-BCG-'.$stationId) ? $count : 0,
                array_keys($consumption),
                array_values($consumption)
            ));
            if ($expectedBirthDoses !== $actualBirthDoses) {
                throw new RuntimeException(
                    "BHS BCG dose generation mismatch for station {$stationId}: "
                    ."{$expectedBirthDoses} home births, {$actualBirthDoses} batch doses."
                );
            }
        }

        return [$consumption, $rows];
    }

    private function buildScheduleRows(array $patients, array $vaccines, array $recordRows): array
    {
        $rows = [];
        $timestamp = now()->toDateTimeString();
        foreach ($patients as $patient) {
            foreach (self::PROTOCOL_DOSES as $vaccineName => $doseAges) {
                foreach ($doseAges as $index => $ageDays) {
                    $scheduledDate = Carbon::parse($patient['date_of_birth'])
                        ->addDays($ageDays)
                        ->toDateString();
                    $completed = $scheduledDate <= '2026-11-29';
                    $rows[] = [
                        'child_id' => $patient['child_id'],
                        'vaccine_id' => $vaccines[$vaccineName]->id,
                        'vaccine' => $vaccineName,
                        'dose_number' => $index + 1,
                        'scheduled_date' => $scheduledDate,
                        'due_date' => $scheduledDate,
                        'generated_by_protocol' => true,
                        'review_required' => false,
                        'status' => $completed ? 'COMPLETED' : 'UPCOMING',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }
            }
        }

        if (count($rows) !== count($patients) * 15 || count($recordRows) > count($rows)) {
            throw new RuntimeException('Generated routine schedule and immunization counts are inconsistent.');
        }

        return $rows;
    }

    private function insertUpcomingReminders(array $patients): void
    {
        $childIds = array_column($patients, 'child_id');
        $timestamp = now()->toDateTimeString();
        $reminders = [];

        foreach (array_chunk($childIds, 250) as $chunk) {
            $schedules = DB::table('vaccination_schedules')
                ->whereIn('child_id', $chunk)
                ->where('status', 'UPCOMING')
                ->get(['id', 'child_id', 'scheduled_date']);
            foreach ($schedules as $schedule) {
                foreach ([7, 3, 1] as $days) {
                    $reminders[] = [
                        'child_id' => $schedule->child_id,
                        'vaccination_schedule_id' => $schedule->id,
                        'reminder_days' => $days,
                        'scheduled_date' => $schedule->scheduled_date,
                        'status' => 'PENDING',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }
            }
        }

        $this->insertInChunks('sms_notifications', $reminders);
    }

    private function seedInventoryLedger(
        array $stations,
        array $vaccines,
        array $consumption,
        array $stationActors,
        int $choAdminId
    ): void {
        $timestamp = now()->toDateTimeString();
        $stationIds = array_map(fn (HealthStation $station) => (int) $station->id, $stations);
        $vaccineIds = array_map(fn (Vaccine $vaccine) => (int) $vaccine->id, $vaccines);
        $stockRows = [];

        foreach ($stations as $station) {
            foreach ($vaccines as $vaccine) {
                $stockRows[] = [
                    'health_station_id' => $station->id,
                    'vaccine_id' => $vaccine->id,
                    'vaccine' => $vaccine->name,
                    'quantity' => 0,
                    'reorder_level' => 20,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
        }
        foreach (array_chunk($stockRows, 500) as $chunk) {
            DB::table('vaccine_inventory')->insertOrIgnore($chunk);
        }

        $stocks = DB::table('vaccine_inventory')
            ->whereIn('health_station_id', $stationIds)
            ->whereIn('vaccine_id', $vaccineIds)
            ->get()
            ->keyBy(fn ($stock) => $this->stockKey((int) $stock->health_station_id, (int) $stock->vaccine_id));

        $plans = [];
        foreach (array_values($stations) as $stationIndex => $station) {
            $quotas = self::QUOTAS[$station->name];
            foreach (array_values($vaccines) as $vaccineIndex => $vaccine) {
                $vaccineName = $vaccine->name;
                $quarterSplits = [];
                foreach ($quotas as $cohortIndex => $infants) {
                    $annualDoses = (int) round($infants * self::VACCINE_MULTIPLIERS[$vaccineName]);
                    $quarterSplits[$cohortIndex] = $this->splitQuarterly($annualDoses, in_array($vaccineName, ['BCG', 'Hepatitis B'], true));
                }

                foreach (self::QUARTERS as $quarter) {
                    $code = $this->batchCodeForQuarter(
                        $quarter['year'],
                        $quarter['quarter'],
                        $vaccineName,
                        (int) $station->id
                    );
                    $active = $quarter['active'] ?? false;
                    $actual = $consumption[$code] ?? 0;
                    $baseAllocation = $quarterSplits[$quarter['cohort']][$quarter['quarter']];

                    if ($active) {
                        [$allocation, $remaining] = $this->activeBatchQuantities(
                            $baseAllocation,
                            $actual,
                            60 + (($stationIndex * 7 + $vaccineIndex * 11) % 26)
                        );
                    } else {
                        $allocation = max($baseAllocation, $actual);
                        $remaining = 0;
                    }

                    $stockKey = $this->stockKey((int) $station->id, (int) $vaccine->id);
                    $stock = $stocks->get($stockKey);
                    if (! $stock) {
                        throw new RuntimeException("Inventory row is missing for {$station->name} / {$vaccineName}.");
                    }

                    $receivedAt = Carbon::parse($quarter['received_at']);
                    $expiresAt = $active
                        ? '2027-11-30'
                        : $receivedAt->copy()->addYear()->endOfMonth()->toDateString();
                    $plans[] = [
                        'stock_key' => $stockKey,
                        'inventory_id' => (int) $stock->id,
                        'station_id' => (int) $station->id,
                        'station_name' => $station->name,
                        'vaccine_id' => (int) $vaccine->id,
                        'vaccine_name' => $vaccineName,
                        'batch_code' => $code,
                        'received_at' => $quarter['received_at'],
                        'closeout_at' => $this->quarterCloseoutDate($quarter),
                        'expires_at' => $expiresAt,
                        'base_allocation' => $baseAllocation,
                        'allocated_quantity' => $allocation,
                        'remaining_quantity' => $remaining,
                        'actual_consumption' => $actual,
                        'active' => $active,
                        'performed_by' => $choAdminId,
                        'station_actor_id' => $stationActors[$station->id],
                    ];
                }
            }
        }

        $planIndexesByStock = [];
        foreach ($plans as $index => $plan) {
            if (! $plan['active']) {
                $planIndexesByStock[$plan['stock_key']][] = $index;
            }
        }
        foreach ($planIndexesByStock as $indexes) {
            $target = array_sum(array_map(fn (int $index) => $plans[$index]['base_allocation'], $indexes));
            $allocated = array_sum(array_map(fn (int $index) => $plans[$index]['allocated_quantity'], $indexes));
            $excess = $allocated - $target;
            if ($excess < 1) {
                continue;
            }

            // Shift doses between quarters where possible, but never underfund a recorded dose or minimum stock.
            usort($indexes, fn (int $left, int $right) => ($plans[$right]['allocated_quantity'] - max(1, $plans[$right]['actual_consumption']))
                <=> ($plans[$left]['allocated_quantity'] - max(1, $plans[$left]['actual_consumption']))
            );
            foreach ($indexes as $index) {
                $minimum = max(1, $plans[$index]['actual_consumption']);
                $reducible = $plans[$index]['allocated_quantity'] - $minimum;
                $reduction = min($excess, $reducible);
                $plans[$index]['allocated_quantity'] -= $reduction;
                $excess -= $reduction;
                if ($excess === 0) {
                    break;
                }
            }

        }

        $batchRows = array_map(fn (array $plan) => [
            'vaccine_inventory_id' => $plan['inventory_id'],
            'batch_code' => $plan['batch_code'],
            'received_at' => $plan['received_at'],
            'expires_at' => $plan['expires_at'],
            'allocated_quantity' => $plan['allocated_quantity'],
            'remaining_quantity' => $plan['remaining_quantity'],
            'source' => 'CHO_MANUAL',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], $plans);
        $this->insertInChunks('vaccine_inventory_batches', $batchRows);

        $batchIds = [];
        foreach (array_chunk(array_values(array_unique(array_column($plans, 'inventory_id'))), 250) as $chunk) {
            foreach (DB::table('vaccine_inventory_batches')
                ->whereIn('vaccine_inventory_id', $chunk)
                ->get(['id', 'vaccine_inventory_id', 'batch_code']) as $batch) {
                $batchIds[$batch->vaccine_inventory_id.'|'.$batch->batch_code] = (int) $batch->id;
            }
        }

        $plansByStock = [];
        foreach ($plans as $plan) {
            $plan['batch_id'] = $batchIds[$plan['inventory_id'].'|'.$plan['batch_code']];
            $plansByStock[$plan['stock_key']][] = $plan;
        }

        $movementRows = [];
        foreach ($plansByStock as $stockKey => $stockPlans) {
            $stock = $stocks->get($stockKey);
            $inventoryBalance = (int) $stock->quantity;
            foreach ($stockPlans as $plan) {
                $allocation = $plan['allocated_quantity'];
                $actual = $plan['actual_consumption'];
                $batchBalance = $allocation;
                $allocationBefore = $inventoryBalance;
                $inventoryBalance += $allocation;
                $movementRows[] = $this->movementRow(
                    $plan,
                    'SEED_ALLOCATION',
                    $allocation,
                    $allocationBefore,
                    $inventoryBalance,
                    0,
                    $batchBalance,
                    $plan['received_at'],
                    'Quarterly CHO manual stock allocation.'
                );

                if ($actual > 0) {
                    $before = $inventoryBalance;
                    $inventoryBalance -= $actual;
                    $batchBefore = $batchBalance;
                    $batchBalance -= $actual;
                    $movementRows[] = $this->movementRow(
                        $plan,
                        'SEED_ADMINISTRATION',
                        -$actual,
                        $before,
                        $inventoryBalance,
                        $batchBefore,
                        $batchBalance,
                        $plan['closeout_at'],
                        'BHS-administered doses linked to this batch.',
                        $plan['station_actor_id']
                    );
                }

                if ($plan['active']) {
                    $reconciliation = $batchBalance - $plan['remaining_quantity'];
                    if ($reconciliation > 0) {
                        $before = $inventoryBalance;
                        $inventoryBalance -= $reconciliation;
                        $batchBefore = $batchBalance;
                        $batchBalance -= $reconciliation;
                        $movementRows[] = $this->movementRow(
                            $plan,
                            'SEED_BALANCE_RECONCILIATION',
                            -$reconciliation,
                            $before,
                            $inventoryBalance,
                            $batchBefore,
                            $batchBalance,
                            $plan['received_at'],
                            'Synthetic non-patient stock use to produce the requested live balance.'
                        );
                    }
                } elseif ($batchBalance > 0) {
                    $closeout = $batchBalance;
                    $before = $inventoryBalance;
                    $inventoryBalance -= $closeout;
                    $movementRows[] = $this->movementRow(
                        $plan,
                        'SEED_HISTORICAL_CLOSEOUT',
                        -$closeout,
                        $before,
                        $inventoryBalance,
                        $batchBalance,
                        0,
                        $plan['closeout_at'],
                        'Historical batch closed with zero remaining stock.'
                    );
                    $batchBalance = 0;
                }
            }

            DB::table('vaccine_inventory')->where('id', $stock->id)->update([
                'quantity' => $inventoryBalance,
                'updated_at' => $timestamp,
            ]);
        }

        $this->insertInChunks('vaccine_inventory_movements', $movementRows);
    }

    private function splitQuarterly(int $annualDoses, bool $minimumOne): array
    {
        $weights = [1 => 0.9, 2 => 0.9, 3 => 1.15, 4 => 1.15];
        $weightTotal = array_sum($weights);
        $allocations = [];
        $remainders = [];
        foreach ($weights as $quarter => $weight) {
            $raw = $annualDoses * $weight / $weightTotal;
            $allocations[$quarter] = (int) floor($raw);
            $remainders[$quarter] = $raw - $allocations[$quarter];
        }

        $left = $annualDoses - array_sum($allocations);
        arsort($remainders);
        foreach (array_keys($remainders) as $quarter) {
            if ($left < 1) {
                break;
            }
            $allocations[$quarter]++;
            $left--;
        }

        if ($minimumOne) {
            foreach ($allocations as $quarter => $allocation) {
                if ($allocation < 1) {
                    $allocations[$quarter] = 1;
                }
            }
        }

        return $allocations;
    }

    private function activeBatchQuantities(int $baseAllocation, int $actualConsumption, int $retentionPercent): array
    {
        $allocation = max(4, $baseAllocation, $actualConsumption);
        while (true) {
            $minimumRemaining = (int) ceil($allocation * 0.60);
            $maximumRemaining = (int) floor($allocation * 0.85);
            if ($maximumRemaining >= $minimumRemaining && $allocation - $actualConsumption >= $minimumRemaining) {
                break;
            }
            $allocation++;
        }

        $remaining = (int) round($allocation * $retentionPercent / 100);
        $remaining = max($minimumRemaining, min($maximumRemaining, $remaining, $allocation - $actualConsumption));

        return [$allocation, $remaining];
    }

    private function movementRow(
        array $plan,
        string $type,
        int $change,
        int $inventoryBefore,
        int $inventoryAfter,
        ?int $batchBefore,
        ?int $batchAfter,
        string $occurredAt,
        string $notes,
        ?int $performedBy = null
    ): array {
        return [
            'vaccine_inventory_id' => $plan['inventory_id'],
            'vaccine_inventory_batch_id' => $plan['batch_id'],
            'immunization_record_id' => null,
            'performed_by' => $performedBy ?? $plan['performed_by'],
            'movement_type' => $type,
            'quantity_change' => $change,
            'inventory_quantity_before' => $inventoryBefore,
            'inventory_quantity_after' => $inventoryAfter,
            'batch_quantity_before' => $batchBefore,
            'batch_quantity_after' => $batchAfter,
            'occurred_at' => Carbon::parse($occurredAt)->endOfDay()->toDateTimeString(),
            'notes' => $notes,
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ];
    }

    private function batchCode(string $date, string $vaccineName, int $stationId): string
    {
        $carbon = Carbon::parse($date);

        return $this->batchCodeForQuarter(
            $carbon->year,
            (int) ceil($carbon->month / 3),
            $vaccineName,
            $stationId
        );
    }

    private function quarterCloseoutDate(array $quarter): string
    {
        if ($quarter['active'] ?? false) {
            return '2026-11-29';
        }

        return Carbon::create(
            (int) $quarter['year'],
            (int) $quarter['quarter'] * 3,
            1
        )->endOfMonth()->toDateString();
    }

    private function batchCodeForQuarter(int $year, int $quarter, string $vaccineName, int $stationId): string
    {
        $vaccineCode = strtoupper(str_replace(' ', '-', $vaccineName));

        return sprintf('CHO-TAC-%dQ%d-%s-%d', $year, $quarter, $vaccineCode, $stationId);
    }

    private function stockKey(int $stationId, int $vaccineId): string
    {
        return $stationId.'|'.$vaccineId;
    }

    private function insertInChunks(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $driver = DB::connection()->getDriverName();
        $columns = count($rows[0]);
        $chunkSize = $driver === 'sqlite' ? max(1, intdiv(900, $columns)) : 500;
        foreach (array_chunk($rows, $chunkSize) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
