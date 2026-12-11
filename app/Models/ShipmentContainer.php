<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentContainer extends Model
{
    protected $fillable = [
        'shipment_id',
        'sequence',
        'container_number',
        'container_type',
        'size_code',
        'seal_number',
        'package_count',
        'gross_weight_kg',
        'cbm',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'package_count' => 'integer',
            'gross_weight_kg' => 'float',
            'cbm' => 'float',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }
}
