<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Part extends Model
{
    protected $fillable = [
        'part_number',
        'part_name',
        'category',
        'supplier_name',
        'origin_country',
        'hs_code',
        'unit',
        'unit_weight_kg',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'unit_weight_kg' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function shipmentParts(): HasMany
    {
        return $this->hasMany(ShipmentPart::class);
    }
}
