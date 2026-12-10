<?php

namespace App\Http\Controllers;

use App\Models\ShipmentAlert;
use App\Services\ShipmentAutomationService;
use App\Services\ShipmentLoggerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AlertController extends Controller
{
    public function __construct(
        protected ShipmentAutomationService $automation,
        protected ShipmentLoggerService $logger,
    ) {}

    public function index(Request $request): View
    {
        $query = ShipmentAlert::with(['shipment.originPort', 'shipment.destinationPort']);

        if ($status = $request->string('status')->toString()) {
            if ($status === 'open') {
                $query->whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED]);
            } else {
                $query->where('status', $status);
            }
        } else {
            $query->whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED]);
        }

        if ($severity = $request->string('severity')->toString()) {
            $query->where('severity', $severity);
        }

        if ($type = $request->string('type')->toString()) {
            $query->where('alert_type', $type);
        }

        $alerts = $query
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END")
            ->orderByDesc('triggered_at')
            ->paginate(15)
            ->withQueryString();

        $counts = [
            'unread' => ShipmentAlert::where('status', ShipmentAlert::STATUS_UNREAD)->count(),
            'acknowledged' => ShipmentAlert::where('status', ShipmentAlert::STATUS_ACKNOWLEDGED)->count(),
            'resolved' => ShipmentAlert::where('status', ShipmentAlert::STATUS_RESOLVED)->count(),
            'critical' => ShipmentAlert::whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED])
                ->where('severity', ShipmentAlert::SEVERITY_CRITICAL)->count(),
        ];

        return view('alerts.index', compact('alerts', 'counts'));
    }

    public function acknowledge(ShipmentAlert $alert): RedirectResponse
    {
        $alert->update([
            'status' => ShipmentAlert::STATUS_ACKNOWLEDGED,
            'acknowledged_at' => now(),
        ]);

        return back()->with('success', "Alert \"{$alert->title}\" ditandai sudah dibaca (Acknowledged).");
    }

    public function resolve(Request $request, ShipmentAlert $alert): RedirectResponse
    {
        $note = $request->input('resolution_note') ?: 'Ditandai selesai oleh operator.';

        $alert->update([
            'status' => ShipmentAlert::STATUS_RESOLVED,
            'resolved_at' => now(),
            'resolution_note' => $note,
        ]);

        if ($alert->shipment) {
            $this->logger->log(
                shipment: $alert->shipment,
                eventType: 'alert_resolved',
                title: "Alert Diselesaikan: {$alert->type_label}",
                description: $note,
                fromStatus: $alert->shipment->status,
                toStatus: $alert->shipment->status,
                location: $alert->shipment->destinationPort?->name,
                source: 'manual',
                actorName: 'Exim Operator',
            );
        }

        return back()->with('success', "Alert \"{$alert->title}\" telah diselesaikan.");
    }

    public function scan(): RedirectResponse
    {
        $summary = $this->automation->syncAllActive('alert_scan');

        return back()->with(
            'success',
            "Pemindaian selesai: {$summary['scanned']} shipment aktif dicek, {$summary['alerts_created']} alert baru, {$summary['alerts_resolved']} alert terselesaikan otomatis."
        );
    }
}
