<?php

namespace App\Http\Controllers;

use App\Models\Port;
use App\Models\Shipment;
use App\Models\ShipmentAlert;
use App\Services\RouteSuggestionService;
use App\Services\VesselApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    public function __construct(
        protected RouteSuggestionService $routeSuggest,
        protected VesselApiService $vesselApi,
    ) {}

    /**
     * Step 7: Dedicated Vessel Monitoring Display (Control Tower / TV Board).
     */
    public function index(Request $request): View
    {
        $payload = $this->buildMonitoringPayload($request);
        $ports = Port::where('is_active', true)->orderBy('name')->get();

        return view('monitoring.display', [
            'payload' => $payload,
            'ports' => $ports,
            'selectedPort' => $request->string('destination')->toString(),
            'selectedFilter' => $request->string('filter')->toString(),
        ]);
    }

    /**
     * Step 7b: Full-screen Map Vessel Monitoring Display (Monitoring 2).
     */
    public function display2(Request $request): View
    {
        $payload = $this->buildMonitoringPayload($request);
        $ports = Port::where('is_active', true)->orderBy('name')->get();

        return view('monitoring.display2', [
            'payload' => $payload,
            'ports' => $ports,
            'selectedPort' => $request->string('destination')->toString(),
            'selectedFilter' => $request->string('filter')->toString(),
        ]);
    }

    /**
     * Live JSON feed consumed by Monitoring TV Display auto-refresh every 30s.
     */
    public function feed(Request $request): JsonResponse
    {
        return response()->json($this->buildMonitoringPayload($request));
    }

    /**
     * Trigger quota-saving batch AIS position sync via VesselAPI.com for active shipments.
     */
    public function syncAisAll(Request $request): JsonResponse|RedirectResponse
    {
        $result = $this->vesselApi->syncActiveShipments(force: $request->boolean('force', true));

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $result['ok'],
                'status' => $result['status'] ?? null,
                'message' => $result['message'] ?? '',
                'api_calls' => $result['api_calls'] ?? 0,
                'remaining_quota' => $result['remaining_quota'] ?? $this->vesselApi->getLastRateLimitRemaining(),
                'payload' => $this->buildMonitoringPayload($request),
            ], $result['ok'] ? 200 : 422);
        }

        return back()->with($result['ok'] ? 'success' : 'error', $result['message'] ?? 'Sinkronisasi AIS selesai.');
    }

    /**
     * Auto-route & ETD/ETA calculator API used in Booking Confirmation form.
     */
    public function suggestRoute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'origin_port_id' => ['required', 'exists:ports,id'],
            'destination_port_id' => ['required', 'exists:ports,id', 'different:origin_port_id'],
            'etd_origin' => ['nullable', 'date'],
            'carrier' => ['nullable', 'string', 'max:120'],
            'route_template_id' => ['nullable', 'exists:route_templates,id'],
        ]);

        $suggestion = $this->routeSuggest->suggest(
            originPortId: (int) $validated['origin_port_id'],
            destinationPortId: (int) $validated['destination_port_id'],
            etdOrigin: $validated['etd_origin'] ?? null,
            carrier: $validated['carrier'] ?? null,
            routeTemplateId: isset($validated['route_template_id']) ? (int) $validated['route_template_id'] : null,
        );

        return response()->json($suggestion);
    }

    protected function buildMonitoringPayload(Request $request): array
    {
        $query = Shipment::with([
            'vessel',
            'originPort',
            'destinationPort',
            'containers',
            'legs.fromPort',
            'legs.toPort',
            'parts.part',
            'activeAlerts',
        ])->whereNotIn('status', [Shipment::STATUS_COMPLETED, Shipment::STATUS_CANCELLED]);

        if ($dest = $request->string('destination')->toString()) {
            $query->whereHas('destinationPort', fn ($q) => $q->where('code', $dest));
        }

        if ($filter = $request->string('filter')->toString()) {
            if ($filter === 'delayed') {
                $query->where('is_delayed', true);
            } elseif ($filter === 'sailing') {
                $query->whereIn('status', [Shipment::STATUS_DEPARTED, Shipment::STATUS_IN_TRANSIT, Shipment::STATUS_TRANSSHIPMENT]);
            } elseif ($filter === 'port') {
                $query->whereIn('status', [Shipment::STATUS_ARRIVED_POD, Shipment::STATUS_CUSTOMS_CLEARANCE, Shipment::STATUS_WAREHOUSE_DELIVERY]);
            }
        }

        $shipments = $query
            ->orderByDesc('is_delayed')
            ->orderBy('eta_destination')
            ->get();

        $alerts = ShipmentAlert::with('shipment')
            ->whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED])
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END")
            ->orderByDesc('triggered_at')
            ->limit(10)
            ->get();

        $ports = Port::where('is_active', true)->get()->map(fn (Port $p) => [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'country' => $p->country,
            'port_type' => $p->port_type,
            'lat' => $p->latitude,
            'lng' => $p->longitude,
        ])->values();

        $items = $shipments->map(function (Shipment $s) {
            $freeBadge = $s->freeStorageBadge();
            $ais = $s->resolvedAisPosition();
            $waypoints = [];

            if ($s->legs->isNotEmpty()) {
                $firstFrom = $s->legs->first()->fromPort;
                if ($firstFrom) {
                    $waypoints[] = [
                        'code' => $firstFrom->code,
                        'name' => $firstFrom->name,
                        'lat' => $firstFrom->latitude,
                        'lng' => $firstFrom->longitude,
                    ];
                }
                foreach ($s->legs as $leg) {
                    if ($leg->toPort) {
                        $waypoints[] = [
                            'code' => $leg->toPort->code,
                            'name' => $leg->toPort->name,
                            'lat' => $leg->toPort->latitude,
                            'lng' => $leg->toPort->longitude,
                        ];
                    }
                }
            } else {
                if ($s->originPort) {
                    $waypoints[] = [
                        'code' => $s->originPort->code,
                        'name' => $s->originPort->name,
                        'lat' => $s->originPort->latitude,
                        'lng' => $s->originPort->longitude,
                    ];
                }
                if ($s->destinationPort) {
                    $waypoints[] = [
                        'code' => $s->destinationPort->code,
                        'name' => $s->destinationPort->name,
                        'lat' => $s->destinationPort->latitude,
                        'lng' => $s->destinationPort->longitude,
                    ];
                }
            }

            $transitPortCode = null;
            if ($s->legs->count() >= 2) {
                $intermediateLegs = $s->legs->slice(0, $s->legs->count() - 1);
                $arrivedHubLeg = $intermediateLegs
                    ->filter(static fn ($leg): bool => $leg->status === 'arrived' || $leg->ata !== null)
                    ->last();

                $transitPortCode = $arrivedHubLeg?->toPort?->code
                    ?? $intermediateLegs->first()?->toPort?->code;
            } elseif (count($waypoints) >= 3) {
                $transitPortCode = $waypoints[1]['code'] ?? null;
            }

            [$mapPortCode, $mapPortRole] = match ($s->status) {
                Shipment::STATUS_DRAFT,
                Shipment::STATUS_BOOKING_CONFIRMED,
                Shipment::STATUS_PART_CONFIRMED => [$s->originPort?->code ?? ($waypoints[0]['code'] ?? null), 'origin'],
                Shipment::STATUS_TRANSSHIPMENT => $transitPortCode !== null
                    ? [$transitPortCode, 'transit']
                    : [$s->destinationPort?->code ?? ($waypoints[count($waypoints) - 1]['code'] ?? null), 'destination'],
                Shipment::STATUS_ARRIVED_POD,
                Shipment::STATUS_CUSTOMS_CLEARANCE,
                Shipment::STATUS_WAREHOUSE_DELIVERY,
                Shipment::STATUS_COMPLETED => [$s->destinationPort?->code ?? ($waypoints[count($waypoints) - 1]['code'] ?? null), 'destination'],
                default => [null, null],
            };

            if ($mapPortCode === null) {
                $mapPortRole = null;
            }

            return [
                'id' => $s->id,
                'shipment_code' => $s->shipment_code,
                'detail_url' => route('shipments.show', $s),
                'sync_ais_url' => route('shipments.sync-ais', $s, false),
                'vessel_name' => $s->display_vessel_name,
                'vessel_imo' => $s->effective_imo,
                'vessel_mmsi' => $s->effective_mmsi,
                'vesselfinder_url' => $s->vessel_finder_url,
                'voyage_number' => $s->voyage_number ?? '-',
                'carrier' => $s->carrier ?? '-',
                'booking_number' => $s->booking_number ?? 'TBA',
                'bl_number' => $s->bl_number ?? '-',
                'container_number' => $s->container_numbers_display ?? 'TBA',
                'container_spec' => $s->container_summary,
                'containers_count' => $s->containers->isNotEmpty() ? $s->containers->count() : $s->container_count,
                'containers' => $s->containers->map(fn ($c) => [
                    'container_number' => $c->container_number,
                    'container_type' => $c->container_type,
                    'size_code' => $c->size_code,
                    'seal_number' => $c->seal_number,
                ])->values()->all(),
                'origin_code' => $s->originPort?->code,
                'origin_name' => $s->originPort?->name,
                'destination_code' => $s->destinationPort?->code,
                'destination_name' => $s->destinationPort?->name,
                'transit_port_code' => $transitPortCode,
                'map_port_code' => $mapPortCode,
                'map_port_role' => $mapPortRole,
                'route_chain' => $s->route_chain,
                'status' => $s->status,
                'status_label' => $s->status_label,
                'status_short' => $s->status_short,
                'status_tone' => $s->status_tone,
                'progress' => $s->voyage_progress,
                'schedule_progress' => $s->schedule_progress,
                'position_mode' => $ais !== null ? 'ais' : 'estimated',
                'ais' => $ais,
                'is_delayed' => (bool) $s->is_delayed,
                'delay_days' => (int) $s->delay_days,
                'delay_reason' => $s->delay_reason,
                'etd_formatted' => $s->etd_origin?->format('d M H:i') ?? 'TBA',
                'atd_formatted' => $s->atd_origin?->format('d M H:i'),
                'eta_formatted' => $s->eta_destination?->format('d M H:i') ?? 'TBA',
                'revised_eta_formatted' => $s->revised_eta_destination?->format('d M H:i'),
                'ata_formatted' => $s->ata_destination?->format('d M H:i'),
                'eta_date_formatted' => $s->effectiveEta()?->format('d-M-Y') ?? 'TBA',
                'eta_date_prefix' => $s->ata_destination ? 'ATA' : ($s->revised_eta_destination ? 'REV ETA' : 'ETA'),
                'free_storage_end' => $s->free_storage_end?->format('d M Y'),
                'free_storage_badge' => $freeBadge,
                'parts_count' => $s->parts->count(),
                'parts_total_qty' => (float) $s->parts->sum('quantity'),
                'parts_preview' => $s->parts->take(3)->map(fn ($sp) => $sp->part?->part_number)->filter()->values()->all(),
                'active_alerts_count' => $s->activeAlerts->count(),
                'waypoints' => $waypoints,
            ];
        })->values();

        $kpis = [
            'active_vessels' => $shipments->count(),
            'on_schedule' => $shipments->where('is_delayed', false)->count(),
            'delayed' => $shipments->where('is_delayed', true)->count(),
            'sailing' => $shipments->whereIn('status', [Shipment::STATUS_DEPARTED, Shipment::STATUS_IN_TRANSIT, Shipment::STATUS_TRANSSHIPMENT])->count(),
            'arrived_port' => $shipments->whereIn('status', [Shipment::STATUS_ARRIVED_POD, Shipment::STATUS_CUSTOMS_CLEARANCE, Shipment::STATUS_WAREHOUSE_DELIVERY])->count(),
            'free_storage_urgent' => $shipments->filter(function (Shipment $s) {
                $days = $s->freeStorageRemainingDays();

                return $days !== null && $days <= 2;
            })->count(),
        ];

        $aisStatus = [
            'configured' => $this->vesselApi->isConfigured(),
            'provider' => 'VesselAPI.com',
            'remaining_quota' => $this->vesselApi->getLastRateLimitRemaining(),
            'live_count' => $items->where('position_mode', 'ais')->count(),
            'tracked_imo_count' => $items->filter(fn (array $item): bool => ! empty($item['vessel_imo']))->count(),
        ];

        return [
            'generated_at' => now()->format('d M Y H:i:s').' WIB',
            'ais_status' => $aisStatus,
            'kpis' => $kpis,
            'ports' => $ports,
            'shipments' => $items,
            'alerts' => $alerts->map(fn (ShipmentAlert $a) => [
                'id' => $a->id,
                'shipment_code' => $a->shipment?->shipment_code,
                'severity' => $a->severity,
                'type_label' => $a->type_label,
                'title' => $a->title,
                'message' => $a->message,
                'triggered_at' => $a->triggered_at?->diffForHumans(),
            ])->values(),
        ];
    }
}
