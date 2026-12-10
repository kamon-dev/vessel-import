<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Models\ShipmentLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LogController extends Controller
{
    public function index(Request $request): View
    {
        $query = ShipmentLog::with('shipment');

        if ($shipmentId = $request->integer('shipment_id')) {
            $query->where('shipment_id', $shipmentId);
        }

        if ($eventType = $request->string('event_type')->toString()) {
            $query->where('event_type', $eventType);
        }

        if ($source = $request->string('source')->toString()) {
            $query->where('source', $source);
        }

        if ($search = trim($request->string('q')->toString())) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('actor_name', 'like', "%{$search}%")
                    ->orWhereHas('shipment', fn ($sq) => $sq->where('shipment_code', 'like', "%{$search}%")
                        ->orWhere('booking_number', 'like', "%{$search}%"));
            });
        }

        $logs = $query
            ->orderByDesc('logged_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $shipments = Shipment::orderByDesc('created_at')->get(['id', 'shipment_code', 'vessel_name', 'booking_number']);

        return view('logs.index', compact('logs', 'shipments'));
    }
}
