<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouteTemplateLeg extends Model
{
    protected $fillable = [
        'route_template_id',
        'sequence',
        'from_port_id',
        'to_port_id',
        'transit_days',
        'port_stay_days',
        'leg_type',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'transit_days' => 'integer',
            'port_stay_days' => 'integer',
        ];
    }

    public function routeTemplate(): BelongsTo
    {
        return $this->belongsTo(RouteTemplate::class);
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
