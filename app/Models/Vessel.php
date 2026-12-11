<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vessel extends Model
{
    public const NAV_STATUS_LABELS = [
        0 => 'Under Way Using Engine',
        1 => 'At Anchor',
        2 => 'Not Under Command',
        3 => 'Restricted Manoeuvrability',
        4 => 'Constrained by Draught',
        5 => 'Moored',
        6 => 'Aground',
        7 => 'Engaged in Fishing',
        8 => 'Under Way Sailing',
        15 => 'Not Defined',
    ];

    protected $fillable = [
        'name',
        'imo_number',
        'mmsi',
        'carrier',
        'flag',
        'capacity_teu',
        'is_active',
        'last_lat',
        'last_lng',
        'last_cog',
        'last_sog',
        'last_heading',
        'last_nav_status',
        'ais_destination',
        'ais_eta',
        'last_position_at',
        'ais_synced_at',
        'ais_source',
    ];

    protected function casts(): array
    {
        return [
            'capacity_teu' => 'integer',
            'is_active' => 'boolean',
            'last_lat' => 'float',
            'last_lng' => 'float',
            'last_cog' => 'float',
            'last_sog' => 'float',
            'last_heading' => 'integer',
            'last_nav_status' => 'integer',
            'ais_eta' => 'datetime',
            'last_position_at' => 'datetime',
            'ais_synced_at' => 'datetime',
        ];
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /**
     * Extract a clean 7-digit IMO number (e.g. "IMO9553995" -> "9553995").
     */
    public static function normalizeImo(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return strlen($digits) === 7 ? $digits : null;
    }

    /**
     * Extract a clean 9-digit MMSI number.
     */
    public static function normalizeMmsi(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return strlen($digits) === 9 ? $digits : null;
    }

    public static function navStatusLabel(?int $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return self::NAV_STATUS_LABELS[$code] ?? "AIS Status ({$code})";
    }

    public function getCleanImoAttribute(): ?string
    {
        return self::normalizeImo($this->imo_number);
    }

    public function getCleanMmsiAttribute(): ?string
    {
        return self::normalizeMmsi($this->mmsi);
    }

    public function getHasLiveAisAttribute(): bool
    {
        return $this->last_lat !== null && $this->last_lng !== null;
    }
}
