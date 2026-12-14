<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractLiner extends Model
{
    public const NOMINATION_MAIN = 'main';

    public const NOMINATION_SUB = 'sub';

    public const NOMINATIONS = [
        self::NOMINATION_MAIN => 'Main',
        self::NOMINATION_SUB => 'Sub',
    ];

    protected $fillable = [
        'shipper_country',
        'shipper',
        'origin_port_id',
        'consignee',
        'transship_port_id',
        'transship_label',
        'destination_port_id',
        'place_of_delivery',
        'destination_country',
        'carrier',
        'service_name',
        'nomination',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function originPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'origin_port_id');
    }

    public function transshipPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'transship_port_id');
    }

    public function destinationPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'destination_port_id');
    }

    public function scopeOrderedForSuggestion(Builder $query): Builder
    {
        return $query
            ->orderByRaw("CASE WHEN nomination = 'main' THEN 0 WHEN nomination = 'sub' THEN 1 ELSE 2 END")
            ->orderBy('origin_port_id')
            ->orderBy('destination_port_id')
            ->orderBy('carrier');
    }

    public function getRouteChainAttribute(): string
    {
        $origin = $this->originPort?->code ?? '?';
        $dest = $this->destinationPort?->code ?? '?';

        if ($this->transshipPort) {
            return "{$origin} → {$this->transshipPort->code} → {$dest}";
        }

        return "{$origin} → {$dest}";
    }

    public function getTransshipDisplayAttribute(): string
    {
        if ($this->transshipPort) {
            return $this->transshipPort->code;
        }

        return $this->transship_label ?: 'DIRECT';
    }

    /**
     * Normalize carrier name for deduplicating contract vs non-contract liners
     * (e.g. "ONE (Ocean Network Express)" -> "one", "Wan Hai Lines" -> "wan hai").
     */
    public static function normalizeCarrierKey(?string $carrier): string
    {
        $clean = strtolower(trim((string) $carrier));
        $clean = preg_replace('/\([^)]*\)/', '', $clean) ?? $clean;
        $clean = preg_replace('/\b(container lines|shipping|lines|line)\b/', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', ' ', trim($clean)) ?? trim($clean);

        return $clean;
    }
}
