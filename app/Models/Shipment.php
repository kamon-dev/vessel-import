<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shipment extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_BOOKING_CONFIRMED = 'booking_confirmed';

    public const STATUS_PART_CONFIRMED = 'part_confirmed';

    public const STATUS_DEPARTED = 'departed';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_TRANSSHIPMENT = 'transshipment';

    public const STATUS_ARRIVED_POD = 'arrived_pod';

    public const STATUS_CUSTOMS_CLEARANCE = 'customs_clearance';

    public const STATUS_WAREHOUSE_DELIVERY = 'warehouse_delivery';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT => [
            'label' => 'Draft Booking',
            'short' => 'Draft',
            'step' => 1,
            'tone' => 'neutral',
        ],
        self::STATUS_BOOKING_CONFIRMED => [
            'label' => 'Booking Confirmed',
            'short' => 'Booked',
            'step' => 2,
            'tone' => 'info',
        ],
        self::STATUS_PART_CONFIRMED => [
            'label' => 'Part List Confirmed',
            'short' => 'Part OK',
            'step' => 3,
            'tone' => 'teal',
        ],
        self::STATUS_DEPARTED => [
            'label' => 'Departed (ATD)',
            'short' => 'Departed',
            'step' => 4,
            'tone' => 'ocean',
        ],
        self::STATUS_IN_TRANSIT => [
            'label' => 'In Transit (Sailing)',
            'short' => 'In Transit',
            'step' => 5,
            'tone' => 'ocean',
        ],
        self::STATUS_TRANSSHIPMENT => [
            'label' => 'At Transshipment Port',
            'short' => 'Transit Port',
            'step' => 5,
            'tone' => 'amber',
        ],
        self::STATUS_ARRIVED_POD => [
            'label' => 'Arrived at POD (ATA)',
            'short' => 'Arrived POD',
            'step' => 6,
            'tone' => 'success',
        ],
        self::STATUS_CUSTOMS_CLEARANCE => [
            'label' => 'Customs Clearance',
            'short' => 'Customs',
            'step' => 7,
            'tone' => 'amber',
        ],
        self::STATUS_WAREHOUSE_DELIVERY => [
            'label' => 'Warehouse Delivery',
            'short' => 'Delivery',
            'step' => 7,
            'tone' => 'teal',
        ],
        self::STATUS_COMPLETED => [
            'label' => 'Completed / Received',
            'short' => 'Completed',
            'step' => 8,
            'tone' => 'success',
        ],
        self::STATUS_CANCELLED => [
            'label' => 'Cancelled',
            'short' => 'Cancelled',
            'step' => 0,
            'tone' => 'danger',
        ],
    ];

    public const CONTAINER_TYPES = [
        '20GP' => '20ft General Purpose (20GP / 20SD)',
        '40GP' => '40ft General Purpose (40GP / 40SD)',
        '40HC' => '40ft High Cube (40HC / 40SD96)',
        '20RF' => '20ft Reefer (20RF)',
        '40RF' => '40ft Reefer (40RF)',
        '45HC' => '45ft High Cube (45HC)',
        'LCL' => 'LCL Consolidated Cargo',
    ];

    protected $fillable = [
        'shipment_code',
        'vessel_id',
        'vessel_name',
        'voyage_number',
        'carrier',
        'container_type',
        'container_count',
        'booking_number',
        'container_number',
        'bl_number',
        'origin_port_id',
        'destination_port_id',
        'route_template_id',
        'route_summary',
        'cutoff_doc_at',
        'cutoff_cy_at',
        'free_storage_start',
        'free_storage_end',
        'warehouse_name',
        'etd_origin',
        'atd_origin',
        'eta_destination',
        'revised_eta_destination',
        'ata_destination',
        'status',
        'auto_status_enabled',
        'is_delayed',
        'delay_days',
        'delay_reason',
        'booking_confirmed_at',
        'part_confirmed_at',
        'completed_at',
        'notes',
        'created_by_name',
    ];

    protected function casts(): array
    {
        return [
            'container_count' => 'integer',
            'cutoff_doc_at' => 'datetime',
            'cutoff_cy_at' => 'datetime',
            'free_storage_start' => 'date',
            'free_storage_end' => 'date',
            'etd_origin' => 'datetime',
            'atd_origin' => 'datetime',
            'eta_destination' => 'datetime',
            'revised_eta_destination' => 'datetime',
            'ata_destination' => 'datetime',
            'auto_status_enabled' => 'boolean',
            'is_delayed' => 'boolean',
            'delay_days' => 'integer',
            'booking_confirmed_at' => 'datetime',
            'part_confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }

    public function originPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'origin_port_id');
    }

    public function destinationPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'destination_port_id');
    }

    public function routeTemplate(): BelongsTo
    {
        return $this->belongsTo(RouteTemplate::class);
    }

    public function containers(): HasMany
    {
        return $this->hasMany(ShipmentContainer::class)->orderBy('sequence');
    }

    public function legs(): HasMany
    {
        return $this->hasMany(ShipmentLeg::class)->orderBy('sequence');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(ShipmentPart::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ShipmentLog::class)->orderByDesc('logged_at')->orderByDesc('id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(ShipmentAlert::class)->orderByDesc('triggered_at');
    }

    public function activeAlerts(): HasMany
    {
        return $this->hasMany(ShipmentAlert::class)
            ->whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED])
            ->orderByDesc('triggered_at');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status]['label'] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    public function getStatusShortAttribute(): string
    {
        return self::STATUSES[$this->status]['short'] ?? ucfirst($this->status);
    }

    public function getStatusToneAttribute(): string
    {
        return self::STATUSES[$this->status]['tone'] ?? 'neutral';
    }

    public function getStatusStepAttribute(): int
    {
        return self::STATUSES[$this->status]['step'] ?? 1;
    }

    public function getDisplayVesselNameAttribute(): string
    {
        return $this->vessel_name ?: ($this->vessel?->name ?? 'TBA Vessel');
    }

    /**
     * Human-readable multi-type container spec summary (e.g. "1x20GP + 2x40HC").
     */
    public function getContainerSummaryAttribute(): string
    {
        $containers = $this->relationLoaded('containers') ? $this->containers : $this->containers()->get();

        if ($containers->isEmpty()) {
            return "{$this->container_count}x{$this->container_type}";
        }

        $countsByType = [];
        foreach ($containers as $container) {
            $type = $container->container_type ?: '40HC';
            $countsByType[$type] = ($countsByType[$type] ?? 0) + 1;
        }

        $parts = [];
        foreach ($countsByType as $type => $qty) {
            $parts[] = "{$qty}x{$type}";
        }

        return implode(' + ', $parts);
    }

    /**
     * Comma-separated list of all assigned container numbers.
     */
    public function getContainerNumbersDisplayAttribute(): ?string
    {
        $containers = $this->relationLoaded('containers') ? $this->containers : $this->containers()->get();

        if ($containers->isNotEmpty()) {
            $numbers = $containers
                ->pluck('container_number')
                ->filter(static fn (?string $num): bool => $num !== null && trim($num) !== '')
                ->values()
                ->all();

            if (! empty($numbers)) {
                return implode(', ', $numbers);
            }
        }

        return $this->container_number ?: null;
    }

    /**
     * Keep legacy summary columns on shipments table in sync with shipment_containers rows.
     */
    public function syncContainerSummary(): void
    {
        $containers = $this->containers()->get();

        if ($containers->isEmpty()) {
            return;
        }

        $numbers = $containers
            ->pluck('container_number')
            ->filter(static fn (?string $num): bool => $num !== null && trim($num) !== '')
            ->values()
            ->all();

        $joinedNumbers = ! empty($numbers) ? mb_substr(implode(', ', $numbers), 0, 160) : null;

        $this->update([
            'container_count' => $containers->count(),
            'container_type' => $containers->first()->container_type ?: $this->container_type,
            'container_number' => $joinedNumbers,
        ]);
    }

    public function effectiveEtd(): ?Carbon
    {
        return $this->atd_origin ?? $this->etd_origin;
    }

    public function effectiveEta(): ?Carbon
    {
        return $this->ata_destination ?? $this->revised_eta_destination ?? $this->eta_destination;
    }

    public function getRouteChainAttribute(): string
    {
        if ($this->route_summary) {
            return $this->route_summary;
        }

        if ($this->relationLoaded('legs') && $this->legs->isNotEmpty()) {
            $codes = [$this->legs->first()->fromPort?->code ?? '?'];
            foreach ($this->legs as $leg) {
                $codes[] = $leg->toPort?->code ?? '?';
            }

            return implode(' → ', $codes);
        }

        return ($this->originPort?->code ?? '?').' → '.($this->destinationPort?->code ?? '?');
    }

    public function getVoyageProgressAttribute(): int
    {
        if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_WAREHOUSE_DELIVERY, self::STATUS_CUSTOMS_CLEARANCE, self::STATUS_ARRIVED_POD], true)) {
            return 100;
        }

        if (in_array($this->status, [self::STATUS_DRAFT, self::STATUS_BOOKING_CONFIRMED, self::STATUS_PART_CONFIRMED, self::STATUS_CANCELLED], true)) {
            return 0;
        }

        $start = $this->effectiveEtd();
        $end = $this->effectiveEta();

        if (! $start || ! $end || $end->lessThanOrEqualTo($start)) {
            return $this->status === self::STATUS_TRANSSHIPMENT ? 55 : 25;
        }

        $totalSeconds = max(1, $start->diffInSeconds($end, false));
        $elapsedSeconds = $start->diffInSeconds(now(), false);

        return (int) max(5, min(96, round(($elapsedSeconds / $totalSeconds) * 100)));
    }

    public function freeStorageRemainingDays(): ?int
    {
        if (! $this->free_storage_end) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->free_storage_end->copy()->startOfDay(), false);
    }

    public function freeStorageBadge(): array
    {
        if (! $this->free_storage_end) {
            return ['label' => 'Belum diatur', 'tone' => 'neutral', 'days' => null];
        }

        if ($this->status === self::STATUS_COMPLETED) {
            return ['label' => 'Selesai / Clear', 'tone' => 'success', 'days' => 0];
        }

        $days = $this->freeStorageRemainingDays();

        if ($days < 0) {
            return ['label' => 'EXPIRED '.abs($days).' hari', 'tone' => 'danger', 'days' => $days];
        }

        if ($days === 0) {
            return ['label' => 'Berakhir Hari Ini', 'tone' => 'danger', 'days' => 0];
        }

        if ($days <= 2) {
            return ['label' => "Sisa {$days} hari", 'tone' => 'amber', 'days' => $days];
        }

        return ['label' => "Sisa {$days} hari", 'tone' => 'success', 'days' => $days];
    }

    public static function generateCode(): string
    {
        $year = now()->format('Y');
        $prefix = "SHP-{$year}-";
        $latest = self::where('shipment_code', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('shipment_code');

        $nextNumber = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function isActive(): bool
    {
        return ! in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true);
    }
}
