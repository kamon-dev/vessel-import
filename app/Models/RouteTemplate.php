<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RouteTemplate extends Model
{
    protected $fillable = [
        'code',
        'name',
        'origin_port_id',
        'destination_port_id',
        'carrier',
        'total_transit_days',
        'is_default',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_transit_days' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function originPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'origin_port_id');
    }

    public function destinationPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'destination_port_id');
    }

    public function legs(): HasMany
    {
        return $this->hasMany(RouteTemplateLeg::class)->orderBy('sequence');
    }

    public function getRouteChainAttribute(): string
    {
        $legs = $this->relationLoaded('legs') ? $this->legs : $this->legs()->with(['fromPort', 'toPort'])->get();
        if ($legs->isEmpty()) {
            return trim(($this->originPort?->code ?? '?').' → '.($this->destinationPort?->code ?? '?'));
        }

        $codes = [$legs->first()->fromPort?->code ?? '?'];
        foreach ($legs as $leg) {
            $codes[] = $leg->toPort?->code ?? '?';
        }

        return implode(' → ', $codes);
    }
}
