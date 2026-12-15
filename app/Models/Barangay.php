<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Barangay extends Model
{
    protected $fillable = ['official_name', 'name', 'city', 'province'];

    /** Compact label for pills: "Barangay 110" becomes "Brgy. 110". */
    public function getShortLabelAttribute(): string
    {
        return (string) preg_replace('/^Barangay\s+/i', 'Brgy. ', (string) $this->official_name);
    }

    public function historicalIndicators()
    {
        return $this->hasMany(HistoricalIndicator::class);
    }
}
