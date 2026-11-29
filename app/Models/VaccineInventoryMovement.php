<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VaccineInventoryMovement extends Model
{
    protected $fillable = [
        'vaccine_inventory_id',
        'vaccine_inventory_batch_id',
        'immunization_record_id',
        'performed_by',
        'movement_type',
        'quantity_change',
        'inventory_quantity_before',
        'inventory_quantity_after',
        'batch_quantity_before',
        'batch_quantity_after',
        'occurred_at',
        'notes',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function inventory()
    {
        return $this->belongsTo(VaccineInventory::class, 'vaccine_inventory_id');
    }

    public function batch()
    {
        return $this->belongsTo(VaccineInventoryBatch::class, 'vaccine_inventory_batch_id');
    }

    public function immunizationRecord()
    {
        return $this->belongsTo(ImmunizationRecord::class);
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
