<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentPart extends Model
{
    protected $fillable = [
        'shipment_id',
        'part_id',
        'po_number',
        'invoice_number',
        'quantity',
        'unit',
        'package_count',
        'package_type',
        'gross_weight_kg',
        'cbm',
        'confirmation_status',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'package_count' => 'integer',
            'gross_weight_kg' => 'float',
            'cbm' => 'float',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
