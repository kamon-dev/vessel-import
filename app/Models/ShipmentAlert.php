<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentAlert extends Model
{
    public const STATUS_UNREAD = 'unread';
    public const STATUS_ACKNOWLEDGED = 'acknowledged';
    public const STATUS_RESOLVED = 'resolved';

    public const SEVERITY_INFO = 'info';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_CRITICAL = 'critical';

    protected $fillable = [
        'shipment_id',
        'alert_key',
        'alert_type',
        'severity',
        'title',
        'message',
        'delay_hours',
        'delay_days',
        'status',
        'triggered_at',
        'acknowledged_at',
        'resolved_at',
        'resolution_note',
    ];

    protected function casts(): array
    {
        return [
            'delay_hours' => 'integer',
            'delay_days' => 'integer',
            'triggered_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->alert_type) {
            'etd_delay' => 'ETD Delay',
            'eta_delay' => 'ETA Delay',
            'transshipment_delay' => 'Transshipment Delay',
            'cutoff_warning' => 'Cut-Off Mendekat',
            'cutoff_missed' => 'Cut-Off Terlewat',
            'free_storage_warning' => 'Free Storage Hampir Habis',
            'free_storage_expired' => 'Free Storage Expired',
            default => ucfirst(str_replace('_', ' ', $this->alert_type)),
        };
    }
}
