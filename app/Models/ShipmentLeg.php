<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentLeg extends Model
{
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_DEPARTED = 'departed';
    public const STATUS_IN_TRANSIT = 'in_transit';
    public const STATUS_ARRIVED = 'arrived';
    public const STATUS_DELAYED = 'delayed';

    protected $fillable = [
        'shipment_id',
        'sequence',
        'from_port_id',
        'to_port_id',
        'leg_type',
        'vessel_name',
        'voyage_number',
        'etd',
        'atd',
        'eta',
        'ata',
        'status',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'etd' => 'datetime',
            'atd' => 'datetime',
            'eta' => 'datetime',
            'ata' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function fromPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'from_port_id');
    }

    public function toPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'to_port_id');
    }
}
