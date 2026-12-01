<?php

namespace App\Services;

use App\Models\Child;
use App\Models\ImmunizationRecord;
use App\Models\User;
use App\Models\Vaccine;
use App\Models\VaccineInventory;
use App\Models\VaccineInventoryBatch;
use Illuminate\Support\Facades\DB;

/**
 * Records a live (administered today or on a given date) vaccine dose: the domain logic behind
 * the BHW "Confirm vaccinated" action. Callers run EpiScheduleService::syncChild() afterwards.
 */
class ImmunizationRecordingService
{
    public function __construct(
        private readonly EpiScheduleService $schedules,
        private readonly VaccineInventoryService $inventory,
    ) {}

    /**
     * @param  bool  $allowWithoutStock  When false (the BHW UI), a station with no stock blocks the
     *                                   recording with a validation error. When true, the dose is
     *                                   recorded without deducting stock and never drives it negative.
     * @return array{record: ImmunizationRecord, batch: ?VaccineInventoryBatch, deducted: bool}
     */
    public function recordLiveDose(
        Child $child,
        Vaccine $vaccine,
        int $doseNumber,
        string $administeredAt,
        User $recordedBy,
        bool $allowWithoutStock = false
    ): array {
        return DB::transaction(function () use ($child, $vaccine, $doseNumber, $administeredAt, $recordedBy, $allowWithoutStock) {
            $validation = $this->schedules->validationForLiveDose($child, $vaccine, $doseNumber, $administeredAt);
            $record = $child->immunizationRecords()->create([
                'vaccine_id' => $vaccine->id,
                'vaccine' => $vaccine->name,
                'dose_number' => $doseNumber,
                'administered_at' => $administeredAt,
                'recorded_by' => $recordedBy->id,
                'validation_status' => $validation['status'],
                'status' => $validation['status'] === 'INVALID' ? 'INVALID' : 'COMPLETED',
            ]);

            $hasStock = VaccineInventory::query()
                ->where('health_station_id', $child->health_station_id)
                ->where('vaccine_id', $vaccine->id)
                ->where('quantity', '>', 0)
                ->exists();
            if (! $hasStock && $allowWithoutStock) {
                return ['record' => $record, 'batch' => null, 'deducted' => false];
            }

            $batch = $this->inventory->deductDose($child->health_station_id, $vaccine, $recordedBy, $record);
            if ($batch) {
                $record->update(['batch_number' => $batch->batch_code]);
            }

            return ['record' => $record, 'batch' => $batch, 'deducted' => true];
        });
    }
}
