<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VaccineInventoryBatch extends Model
{
    protected $fillable = [
        'vaccine_inventory_id',
        'batch_code',
        'received_at',
        'expires_at',
        'allocated_quantity',
        'remaining_quantity',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'date',
            'expires_at' => 'date',
        ];
    }

    public function inventory()
    {
        return $this->belongsTo(VaccineInventory::class, 'vaccine_inventory_id');
    }

    public function movements()
    {
        return $this->hasMany(VaccineInventoryMovement::class);
    }
}
