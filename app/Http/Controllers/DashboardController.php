<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Shipment;
use App\Models\ShipmentAlert;
use App\Models\ShipmentLog;
use App\Models\Vessel;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $activeShipments = Shipment::with(['originPort', 'destinationPort', 'containers', 'legs.fromPort', 'legs.toPort', 'parts.part', 'activeAlerts'])
            ->whereNotIn('status', [Shipment::STATUS_COMPLETED, Shipment::STATUS_CANCELLED])
            ->orderByDesc('is_delayed')
            ->orderBy('eta_destination')
            ->get();

        $stats = [
            'active_total' => $activeShipments->count(),
            'in_transit' => $activeShipments->whereIn('status', [
                Shipment::STATUS_DEPARTED,
                Shipment::STATUS_IN_TRANSIT,
                Shipment::STATUS_TRANSSHIPMENT,
            ])->count(),
            'delayed' => $activeShipments->where('is_delayed', true)->count(),
            'at_port_clearance' => $activeShipments->whereIn('status', [
                Shipment::STATUS_ARRIVED_POD,
                Shipment::STATUS_CUSTOMS_CLEARANCE,
                Shipment::STATUS_WAREHOUSE_DELIVERY,
            ])->count(),
            'pre_departure' => $activeShipments->whereIn('status', [
                Shipment::STATUS_DRAFT,
                Shipment::STATUS_BOOKING_CONFIRMED,
                Shipment::STATUS_PART_CONFIRMED,
            ])->count(),
            'completed_total' => Shipment::where('status', Shipment::STATUS_COMPLETED)->count(),
            'unread_alerts' => ShipmentAlert::where('status', ShipmentAlert::STATUS_UNREAD)->count(),
            'critical_alerts' => ShipmentAlert::whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED])
                ->where('severity', ShipmentAlert::SEVERITY_CRITICAL)
                ->count(),
            'total_parts_master' => Part::count(),
            'total_vessels_master' => Vessel::count(),
        ];

        $priorityAlerts = ShipmentAlert::with(['shipment.originPort', 'shipment.destinationPort'])
            ->whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED])
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END")
            ->orderByDesc('triggered_at')
            ->limit(6)
            ->get();

        $freeStorageWatch = $activeShipments
            ->filter(fn (Shipment $s) => $s->free_storage_end !== null)
            ->sortBy('free_storage_end')
            ->take(5);

        $recentLogs = ShipmentLog::with('shipment')
            ->orderByDesc('logged_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return view('dashboard', compact(
            'stats',
            'activeShipments',
            'priorityAlerts',
            'freeStorageWatch',
            'recentLogs',
        ));
    }
}
