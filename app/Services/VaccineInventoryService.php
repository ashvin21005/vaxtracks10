<?php

namespace App\Services;

use App\Models\ImmunizationRecord;
use App\Models\User;
use App\Models\Vaccine;
use App\Models\VaccineInventory;
use App\Models\VaccineInventoryBatch;
use App\Models\VaccineInventoryMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VaccineInventoryService
{
    public const REVERSAL = 'ADMINISTRATION_REVERSAL';

    public function receiveStock(
        VaccineInventory $stock,
        int $quantity,
        ?User $performedBy = null,
        ?string $notes = null,
        ?string $batchCode = null,
        ?string $expiresAt = null
    ): VaccineInventory {
        return DB::transaction(function () use ($stock, $quantity, $performedBy, $notes, $batchCode, $expiresAt) {
            $locked = VaccineInventory::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $before = (int) $locked->quantity;
            $locked->quantity = $before + $quantity;
            $locked->save();

            $batch = null;
            $batchBefore = null;
            $batchAfter = null;
            if ($batchCode !== null) {
                $batch = VaccineInventoryBatch::query()
                    ->where('vaccine_inventory_id', $locked->id)
                    ->where('batch_code', $batchCode)
                    ->lockForUpdate()
                    ->first();

                if ($batch && $batch->expires_at?->toDateString() !== $expiresAt) {
                    throw ValidationException::withMessages([
                        'batch_number' => 'This batch number is already recorded with a different expiry date. Use a unique batch number.',
                    ]);
                }

                if (! $batch) {
                    $batch = VaccineInventoryBatch::create([
                        'vaccine_inventory_id' => $locked->id,
                        'batch_code' => $batchCode,
                        'received_at' => today(),
                        'expires_at' => $expiresAt,
                        'allocated_quantity' => $quantity,
                        'remaining_quantity' => $quantity,
                        'source' => 'MANUAL',
                    ]);
                    $batchBefore = 0;
                    $batchAfter = $quantity;
                } else {
                    $batchBefore = (int) $batch->remaining_quantity;
                    $batch->increment('allocated_quantity', $quantity);
                    $batch->increment('remaining_quantity', $quantity);
                    $batchAfter = (int) $batch->remaining_quantity;
                }
            }

            VaccineInventoryMovement::create([
                'vaccine_inventory_id' => $locked->id,
                'vaccine_inventory_batch_id' => $batch?->id,
                'performed_by' => $performedBy?->id,
                'movement_type' => 'RECEIPT',
                'quantity_change' => $quantity,
                'inventory_quantity_before' => $before,
                'inventory_quantity_after' => (int) $locked->quantity,
                'batch_quantity_before' => $batchBefore,
                'batch_quantity_after' => $batchAfter,
                'occurred_at' => now(),
                'notes' => $this->receiptNotes($notes, $batch, $expiresAt),
            ]);

            return $locked->refresh();
        });
    }

    private function receiptNotes(?string $notes, ?VaccineInventoryBatch $batch, ?string $expiresAt): ?string
    {
        if (! $batch) {
            return $notes;
        }

        $trace = 'Batch '.$batch->batch_code;
        if ($expiresAt !== null) {
            $trace .= ' expires '.$expiresAt;
        }

        return trim(($notes ? $notes.' · ' : '').$trace);
    }

    public function deductDose(
        int $healthStationId,
        Vaccine $vaccine,
        ?User $performedBy = null,
        ?ImmunizationRecord $record = null
    ): ?VaccineInventoryBatch {
        $stock = VaccineInventory::query()
            ->where('health_station_id', $healthStationId)
            ->where('vaccine_id', $vaccine->id)
            ->lockForUpdate()
            ->first();

        if (! $stock || $stock->quantity < 1) {
            throw ValidationException::withMessages([
                'inventory' => $stock
                    ? "Not enough {$vaccine->name} stock is available at your health station."
                    : "No {$vaccine->name} stock is recorded for your health station.",
            ]);
        }

        $batch = VaccineInventoryBatch::query()
            ->where('vaccine_inventory_id', $stock->id)
            ->where('remaining_quantity', '>', 0)
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_at')
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        $inventoryBefore = (int) $stock->quantity;
        $stock->quantity = $inventoryBefore - 1;
        $stock->save();

        $batchBefore = $batch ? (int) $batch->remaining_quantity : null;
        if ($batch) {
            $batch->remaining_quantity = $batchBefore - 1;
            $batch->save();
        }

        VaccineInventoryMovement::create([
            'vaccine_inventory_id' => $stock->id,
            'vaccine_inventory_batch_id' => $batch?->id,
            'immunization_record_id' => $record?->id,
            'performed_by' => $performedBy?->id,
            'movement_type' => 'ADMINISTRATION',
            'quantity_change' => -1,
            'inventory_quantity_before' => $inventoryBefore,
            'inventory_quantity_after' => (int) $stock->quantity,
            'batch_quantity_before' => $batchBefore,
            'batch_quantity_after' => $batch ? (int) $batch->remaining_quantity : null,
            'occurred_at' => $record?->administered_at ?? now(),
        ]);

        return $batch;
    }

    /**
     * Return the dose deducted for an immunization record to the stock (and batch) it came from.
     * Records with no traceable, still-outstanding deduction are left untouched. Call inside a transaction.
     */
    public function reverseAdministration(
        ImmunizationRecord $record,
        ?User $performedBy = null,
        string $reason = 'Immunization record deleted'
    ): bool {
        $administration = $this->outstandingAdministration($record);
        if (! $administration) {
            return false;
        }

        $stock = VaccineInventory::query()
            ->whereKey($administration->vaccine_inventory_id)
            ->lockForUpdate()
            ->first();
        if (! $stock) {
            return false;
        }

        $batch = $administration->vaccine_inventory_batch_id
            ? VaccineInventoryBatch::query()->whereKey($administration->vaccine_inventory_batch_id)->lockForUpdate()->first()
            : null;

        $inventoryBefore = (int) $stock->quantity;
        $stock->quantity = $inventoryBefore + 1;
        $stock->save();

        $batchBefore = $batch ? (int) $batch->remaining_quantity : null;
        if ($batch) {
            $batch->remaining_quantity = $batchBefore + 1;
            $batch->save();
        }

        VaccineInventoryMovement::create([
            'vaccine_inventory_id' => $stock->id,
            'vaccine_inventory_batch_id' => $batch?->id,
            'immunization_record_id' => $record->id,
            'performed_by' => $performedBy?->id,
            'movement_type' => self::REVERSAL,
            'quantity_change' => 1,
            'inventory_quantity_before' => $inventoryBefore,
            'inventory_quantity_after' => (int) $stock->quantity,
            'batch_quantity_before' => $batchBefore,
            'batch_quantity_after' => $batch ? (int) $batch->remaining_quantity : null,
            'occurred_at' => now(),
            'notes' => $reason,
        ]);

        return true;
    }

    /**
     * Move a recorded dose's deduction when an edit changes its vaccine or health station.
     * Returns ['moved' => bool, 'batch' => ?VaccineInventoryBatch]. Call inside a transaction.
     */
    public function reassignAdministration(
        ImmunizationRecord $record,
        int $healthStationId,
        Vaccine $vaccine,
        ?User $performedBy = null
    ): array {
        $administration = $this->outstandingAdministration($record);
        $inventory = $administration
            ? VaccineInventory::query()->find($administration->vaccine_inventory_id)
            : null;

        if (
            ! $inventory
            || ((int) $inventory->health_station_id === $healthStationId && (int) $inventory->vaccine_id === (int) $vaccine->id)
        ) {
            return ['moved' => false, 'batch' => null];
        }

        $this->reverseAdministration($record, $performedBy, 'Immunization record corrected');
        $batch = $this->deductDose($healthStationId, $vaccine, $performedBy, $record);

        return ['moved' => true, 'batch' => $batch];
    }

    /**
     * The latest administration movement for the record, if its deductions outnumber its reversals.
     */
    private function outstandingAdministration(ImmunizationRecord $record): ?VaccineInventoryMovement
    {
        $movements = VaccineInventoryMovement::query()
            ->where('immunization_record_id', $record->id)
            ->whereIn('movement_type', ['ADMINISTRATION', self::REVERSAL])
            ->orderBy('id')
            ->get();

        if ((int) $movements->sum('quantity_change') >= 0) {
            return null;
        }

        return $movements->where('movement_type', 'ADMINISTRATION')->last();
    }
}
