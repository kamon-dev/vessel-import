<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vessel extends Model
{
    protected $fillable = [
        'name',
        'imo_number',
        'carrier',
        'flag',
        'capacity_teu',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'capacity_teu' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }
}
