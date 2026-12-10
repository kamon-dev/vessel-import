<?php

namespace App\Services;

use App\Models\Shipment;
use App\Models\ShipmentLog;
use Carbon\Carbon;

class ShipmentLoggerService
{
    public function log(
        Shipment $shipment,
        string $eventType,
        string $title,
        ?string $description = null,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?string $location = null,
        string $source = 'manual',
        string $actorName = 'Exim Planner',
        array $metadata = [],
        ?Carbon $loggedAt = null,
    ): ShipmentLog {
        return ShipmentLog::create([
            'shipment_id' => $shipment->id,
            'event_type' => $eventType,
            'title' => $title,
            'description' => $description,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'location' => $location,
            'source' => $source,
            'actor_name' => $actorName,
            'metadata' => empty($metadata) ? null : $metadata,
            'logged_at' => $loggedAt ?? now(),
        ]);
    }
}
