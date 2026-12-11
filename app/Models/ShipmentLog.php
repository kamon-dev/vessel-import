<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentLog extends Model
{
    protected $fillable = [
        'shipment_id',
        'event_type',
        'title',
        'description',
        'from_status',
        'to_status',
        'location',
        'source',
        'actor_name',
        'metadata',
        'logged_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'logged_at' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function getEventBadgeAttribute(): array
    {
        return match ($this->event_type) {
            'draft_created' => ['label' => 'Draft', 'tone' => 'neutral'],
            'booking_confirmed' => ['label' => 'Booking Confirmed', 'tone' => 'info'],
            'route_updated' => ['label' => 'Rute Diperbarui', 'tone' => 'info'],
            'part_added', 'part_removed' => ['label' => 'Part Manifest', 'tone' => 'teal'],
            'part_list_confirmed' => ['label' => 'Part Confirmed', 'tone' => 'teal'],
            'status_changed' => ['label' => 'Update Status', 'tone' => 'ocean'],
            'schedule_updated', 'leg_updated' => ['label' => 'Jadwal ETD/ETA', 'tone' => 'ocean'],
            'delay_detected', 'alert_triggered' => ['label' => 'Delay / Alert', 'tone' => 'danger'],
            'alert_resolved' => ['label' => 'Alert Resolved', 'tone' => 'success'],
            'auto_sync' => ['label' => 'Auto-Sync', 'tone' => 'amber'],
            'ais_synced' => ['label' => 'AIS Live', 'tone' => 'success'],
            default => ['label' => ucfirst(str_replace('_', ' ', $this->event_type)), 'tone' => 'neutral'],
        };
    }
}
