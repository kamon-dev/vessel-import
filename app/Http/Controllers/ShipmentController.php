<?php

namespace App\Http\Controllers;

use App\Models\ContractLiner;
use App\Models\Part;
use App\Models\Port;
use App\Models\RouteTemplate;
use App\Models\Shipment;
use App\Models\ShipmentContainer;
use App\Models\ShipmentLeg;
use App\Models\ShipmentPart;
use App\Models\Vessel;
use App\Services\RouteSuggestionService;
use App\Services\ShipmentAutomationService;
use App\Services\ShipmentLoggerService;
use App\Services\VesselApiService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShipmentController extends Controller
{
    public function __construct(
        protected ShipmentLoggerService $logger,
        protected ShipmentAutomationService $automation,
        protected RouteSuggestionService $routeSuggest,
        protected VesselApiService $vesselApi,
    ) {}

    public function index(Request $request): View
    {
        $query = Shipment::with(['originPort', 'destinationPort', 'containers', 'legs.fromPort', 'legs.toPort', 'parts.part', 'activeAlerts']);

        if ($status = $request->string('status')->toString()) {
            if ($status === 'delayed') {
                $query->where('is_delayed', true);
            } elseif ($status === 'active') {
                $query->whereNotIn('status', [Shipment::STATUS_COMPLETED, Shipment::STATUS_CANCELLED]);
            } else {
                $query->where('status', $status);
            }
        }

        if ($search = trim($request->string('q')->toString())) {
            $query->where(function ($q) use ($search) {
                $q->where('shipment_code', 'like', "%{$search}%")
                    ->orWhere('booking_number', 'like', "%{$search}%")
                    ->orWhere('bl_number', 'like', "%{$search}%")
                    ->orWhere('container_number', 'like', "%{$search}%")
                    ->orWhere('vessel_name', 'like', "%{$search}%")
                    ->orWhere('voyage_number', 'like', "%{$search}%")
                    ->orWhere('route_summary', 'like', "%{$search}%")
                    ->orWhereHas('containers', function ($cq) use ($search) {
                        $cq->where('container_number', 'like', "%{$search}%")
                            ->orWhere('seal_number', 'like', "%{$search}%")
                            ->orWhere('size_code', 'like', "%{$search}%");
                    })
                    ->orWhereHas('parts.part', function ($pq) use ($search) {
                        $pq->where('part_number', 'like', "%{$search}%")
                            ->orWhere('part_name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('parts', function ($spq) use ($search) {
                        $spq->where('po_number', 'like', "%{$search}%");
                    });
            });
        }

        $shipments = $query
            ->orderByDesc('is_delayed')
            ->orderByDesc('created_at')
            ->paginate(12)
            ->withQueryString();

        $statusCounts = [
            'all' => Shipment::count(),
            'draft' => Shipment::where('status', Shipment::STATUS_DRAFT)->count(),
            'booking_confirmed' => Shipment::where('status', Shipment::STATUS_BOOKING_CONFIRMED)->count(),
            'part_confirmed' => Shipment::where('status', Shipment::STATUS_PART_CONFIRMED)->count(),
            'in_transit' => Shipment::whereIn('status', [Shipment::STATUS_DEPARTED, Shipment::STATUS_IN_TRANSIT, Shipment::STATUS_TRANSSHIPMENT])->count(),
            'arrived' => Shipment::whereIn('status', [Shipment::STATUS_ARRIVED_POD, Shipment::STATUS_CUSTOMS_CLEARANCE, Shipment::STATUS_WAREHOUSE_DELIVERY])->count(),
            'delayed' => Shipment::where('is_delayed', true)->count(),
            'completed' => Shipment::where('status', Shipment::STATUS_COMPLETED)->count(),
        ];

        return view('shipments.index', compact('shipments', 'statusCounts'));
    }

    /**
     * Step 1: Create Draft Booking Shipment (Container & Vessel).
     */
    public function create(): View
    {
        $allPorts = Port::where('is_active', true)->orderBy('country')->orderBy('name')->get();
        $originPorts = $allPorts->whereIn('port_type', ['origin', 'hub'])->values();
        $destinationPorts = $allPorts->whereIn('port_type', ['destination', 'hub'])->sortBy('name')->values();

        $contractLiners = ContractLiner::with(['originPort', 'transshipPort', 'destinationPort'])
            ->where('is_active', true)
            ->orderedForSuggestion()
            ->get();

        $routeTemplates = RouteTemplate::with(['originPort', 'destinationPort', 'legs.fromPort', 'legs.toPort'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $contractKeys = [];
        $shipmentSuggestions = [];

        foreach ($contractLiners as $cl) {
            if (! $cl->originPort || ! $cl->destinationPort) {
                continue;
            }

            $carrierKey = ContractLiner::normalizeCarrierKey($cl->carrier);
            $contractKeys["{$cl->origin_port_id}:{$cl->destination_port_id}:{$carrierKey}"] = true;

            $tier = $cl->nomination === ContractLiner::NOMINATION_MAIN ? 'main' : 'sub';

            $shipmentSuggestions[] = [
                'id' => 'contract-'.$cl->id,
                'tier' => $tier,
                'tier_rank' => $tier === 'main' ? 0 : 1,
                'tier_label' => $tier === 'main' ? 'Main Contract' : 'Sub Contract',
                'origin_port_id' => $cl->origin_port_id,
                'origin_code' => $cl->originPort->code,
                'origin_name' => $cl->originPort->name,
                'destination_port_id' => $cl->destination_port_id,
                'destination_code' => $cl->destinationPort->code,
                'destination_name' => $cl->destinationPort->name,
                'transship' => $cl->transship_display,
                'route_chain' => $cl->route_chain,
                'carrier' => $cl->carrier,
                'carrier_key' => $carrierKey,
                'service_name' => $cl->service_name,
                'shipper' => $cl->shipper,
                'shipper_country' => $cl->shipper_country,
                'consignee' => $cl->consignee,
            ];
        }

        foreach ($routeTemplates as $rt) {
            if (! $rt->originPort || ! $rt->destinationPort || ! $rt->carrier) {
                continue;
            }

            $carrierKey = ContractLiner::normalizeCarrierKey($rt->carrier);
            if (isset($contractKeys["{$rt->origin_port_id}:{$rt->destination_port_id}:{$carrierKey}"])) {
                continue;
            }

            $transitPort = $rt->legs->count() > 1 ? $rt->legs->first()?->toPort?->code : null;

            $shipmentSuggestions[] = [
                'id' => 'route-'.$rt->id,
                'tier' => 'non_contract',
                'tier_rank' => 2,
                'tier_label' => 'Non-Contract',
                'origin_port_id' => $rt->origin_port_id,
                'origin_code' => $rt->originPort->code,
                'origin_name' => $rt->originPort->name,
                'destination_port_id' => $rt->destination_port_id,
                'destination_code' => $rt->destinationPort->code,
                'destination_name' => $rt->destinationPort->name,
                'transship' => $transitPort ?: 'DIRECT',
                'route_chain' => $rt->route_chain,
                'carrier' => $rt->carrier,
                'carrier_key' => $carrierKey,
                'service_name' => $rt->code,
                'shipper' => null,
                'shipper_country' => $rt->originPort->country,
                'consignee' => null,
            ];
        }

        usort($shipmentSuggestions, static function (array $a, array $b): int {
            return [$a['tier_rank'], $a['origin_code'], $a['destination_code'], $a['carrier']]
                <=> [$b['tier_rank'], $b['origin_code'], $b['destination_code'], $b['carrier']];
        });

        // Deduplicated list of known liners (contract names take precedence for cleaner labels)
        $carriersByKey = [];
        foreach ($contractLiners->pluck('carrier') as $c) {
            $key = ContractLiner::normalizeCarrierKey($c);
            if ($key !== '' && ! isset($carriersByKey[$key])) {
                $carriersByKey[$key] = trim($c);
            }
        }
        $otherCarriers = Vessel::where('is_active', true)->whereNotNull('carrier')->pluck('carrier')
            ->merge($routeTemplates->pluck('carrier')->filter());
        foreach ($otherCarriers as $c) {
            $key = ContractLiner::normalizeCarrierKey($c);
            if ($key !== '' && ! isset($carriersByKey[$key])) {
                $carriersByKey[$key] = trim($c);
            }
        }
        asort($carriersByKey);
        $carriers = array_values($carriersByKey);
        $knownLiners = collect($carriersByKey)
            ->map(static fn (string $label, string $key): array => ['carrier' => $label, 'carrier_key' => $key])
            ->values()
            ->all();

        return view('shipments.create', compact(
            'originPorts',
            'destinationPorts',
            'allPorts',
            'carriers',
            'shipmentSuggestions',
            'knownLiners',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validTypes = array_keys(Shipment::CONTAINER_TYPES);

        $validated = $request->validate([
            'vessel_id' => ['nullable', 'exists:vessels,id'],
            'vessel_name' => ['nullable', 'string', 'max:150'],
            'vessel_imo' => ['nullable', 'string', 'max:30'],
            'vessel_mmsi' => ['nullable', 'string', 'max:20'],
            'voyage_number' => ['nullable', 'string', 'max:60'],
            'carrier' => ['nullable', 'string', 'max:120'],
            'container_specs' => ['nullable', 'array', 'min:1'],
            'container_specs.*.container_type' => ['required_with:container_specs', 'string', Rule::in($validTypes)],
            'container_specs.*.quantity' => ['required_with:container_specs', 'integer', 'min:1', 'max:50'],
            'container_type' => ['nullable', 'string', Rule::in($validTypes)],
            'container_count' => ['nullable', 'integer', 'min:1', 'max:50'],
            'origin_port_id' => ['required', 'exists:ports,id'],
            'destination_port_id' => ['required', 'exists:ports,id', 'different:origin_port_id'],
            'etd_origin' => ['nullable', 'date'],
            'eta_destination' => $request->filled('etd_origin')
                ? ['nullable', 'date', 'after_or_equal:etd_origin']
                : ['nullable', 'date'],
            'warehouse_name' => ['nullable', 'string', 'max:150'],
            'auto_status_enabled' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
            'created_by_name' => ['nullable', 'string', 'max:100'],
        ]);

        // Normalize container specs into individual planned container slots
        $specs = ! empty($validated['container_specs'])
            ? $validated['container_specs']
            : [[
                'container_type' => $validated['container_type'] ?? '40HC',
                'quantity' => (int) ($validated['container_count'] ?? 1),
            ]];

        $totalCount = collect($specs)->sum(static fn (array $s): int => (int) $s['quantity']);
        $primaryType = $specs[0]['container_type'] ?? '40HC';

        $vessel = ! empty($validated['vessel_id']) ? Vessel::find($validated['vessel_id']) : null;
        $cleanImo = Vessel::normalizeImo($validated['vessel_imo'] ?? null);
        $cleanMmsi = Vessel::normalizeMmsi($validated['vessel_mmsi'] ?? null);
        $originPort = Port::find($validated['origin_port_id']);
        $destPort = Port::find($validated['destination_port_id']);

        $shipment = DB::transaction(function () use ($validated, $request, $vessel, $cleanImo, $cleanMmsi, $originPort, $destPort, $specs, $totalCount, $primaryType): Shipment {
            $carrier = trim((string) ($validated['carrier'] ?? ''));

            $shipment = Shipment::create([
                'shipment_code' => Shipment::generateCode(),
                'vessel_id' => $vessel?->id,
                'vessel_name' => ($validated['vessel_name'] ?? null) ?: ($vessel?->name ?? 'TBA Vessel'),
                'vessel_imo' => $cleanImo ? 'IMO'.$cleanImo : ($vessel?->imo_number ?? null),
                'vessel_mmsi' => $cleanMmsi ?: ($vessel?->mmsi ?? null),
                'voyage_number' => $validated['voyage_number'] ?? null,
                'carrier' => $carrier !== '' ? $carrier : ($vessel?->carrier ?? null),
                'container_type' => $primaryType,
                'container_count' => $totalCount,
                'origin_port_id' => $validated['origin_port_id'],
                'destination_port_id' => $validated['destination_port_id'],
                'route_summary' => "{$originPort->code} → {$destPort->code} (Draft)",
                'etd_origin' => ! empty($validated['etd_origin']) ? Carbon::parse($validated['etd_origin']) : null,
                'eta_destination' => ! empty($validated['eta_destination']) ? Carbon::parse($validated['eta_destination']) : null,
                'warehouse_name' => ($validated['warehouse_name'] ?? null) ?: 'Cikarang Bonded Warehouse (KIIC)',
                'status' => Shipment::STATUS_DRAFT,
                'auto_status_enabled' => $request->boolean('auto_status_enabled', true),
                'notes' => $validated['notes'] ?? null,
                'created_by_name' => ($validated['created_by_name'] ?? null) ?: 'Exim Planner',
            ]);

            $seq = 1;
            foreach ($specs as $spec) {
                $qty = (int) $spec['quantity'];
                for ($i = 0; $i < $qty; $i++) {
                    ShipmentContainer::create([
                        'shipment_id' => $shipment->id,
                        'sequence' => $seq++,
                        'container_type' => $spec['container_type'],
                    ]);
                }
            }

            $shipment->load('containers');
            $containerSummary = $shipment->container_summary;

            $this->logger->log(
                shipment: $shipment,
                eventType: 'draft_created',
                title: 'Draft Booking Shipment Dibuat',
                description: "Draft {$containerSummary} ({$shipment->display_vessel_name}) rute {$originPort->code} → {$destPort->code}.",
                fromStatus: null,
                toStatus: Shipment::STATUS_DRAFT,
                location: $originPort->name,
                source: 'manual',
                actorName: $shipment->created_by_name,
                metadata: [
                    'container' => $containerSummary,
                    'container_count' => $totalCount,
                    'vessel' => $shipment->display_vessel_name,
                ],
            );

            return $shipment;
        });

        if ($request->input('next_action') === 'confirm_booking') {
            return redirect()
                ->route('shipments.confirm-booking.form', $shipment)
                ->with('success', "Draft {$shipment->shipment_code} berhasil dibuat. Lanjutkan ke Tahap 2: Konfirmasi Booking & Rute.");
        }

        return redirect()
            ->route('shipments.show', $shipment)
            ->with('success', "Draft booking {$shipment->shipment_code} berhasil dibuat.");
    }

    public function show(Shipment $shipment): View
    {
        $shipment->load([
            'vessel',
            'originPort',
            'destinationPort',
            'routeTemplate',
            'containers',
            'legs.fromPort',
            'legs.toPort',
            'parts.part',
            'logs',
            'alerts',
        ]);

        $masterParts = Part::where('is_active', true)->orderBy('part_number')->get();
        $aisConfig = [
            'configured' => $this->vesselApi->isConfigured(),
            'remaining_quota' => $this->vesselApi->getLastRateLimitRemaining(),
        ];

        return view('shipments.show', compact('shipment', 'masterParts', 'aisConfig'));
    }

    /**
     * Step 2: Booking Confirmation Form (Booking No, Container No, Cut-Off, Free Storage, Auto-Route + ETD/ETA).
     */
    public function confirmBookingForm(Shipment $shipment): View
    {
        $shipment->load(['originPort', 'destinationPort', 'containers', 'legs.fromPort', 'legs.toPort', 'vessel']);
        $vessels = Vessel::where('is_active', true)->orderBy('name')->get();
        $ports = Port::where('is_active', true)->orderBy('country')->orderBy('name')->get();
        $routeTemplates = RouteTemplate::with(['legs.fromPort', 'legs.toPort'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Pre-compute an automatic route suggestion if shipment has no legs yet
        $initialSuggestion = null;
        if ($shipment->legs->isEmpty()) {
            $initialSuggestion = $this->routeSuggest->suggest(
                originPortId: $shipment->origin_port_id,
                destinationPortId: $shipment->destination_port_id,
                etdOrigin: $shipment->etd_origin?->format('Y-m-d\TH:i'),
                carrier: $shipment->carrier,
            );
        }

        return view('shipments.confirm-booking', compact(
            'shipment',
            'vessels',
            'ports',
            'routeTemplates',
            'initialSuggestion',
        ));
    }

    public function confirmBooking(Request $request, Shipment $shipment): RedirectResponse
    {
        $validTypes = array_keys(Shipment::CONTAINER_TYPES);

        $validated = $request->validate([
            'booking_number' => ['required', 'string', 'max:80'],
            'bl_number' => ['nullable', 'string', 'max:80'],
            'vessel_id' => ['nullable', 'exists:vessels,id'],
            'vessel_name' => ['required', 'string', 'max:150'],
            'vessel_imo' => ['nullable', 'string', 'max:30'],
            'vessel_mmsi' => ['nullable', 'string', 'max:20'],
            'voyage_number' => ['required', 'string', 'max:60'],
            'carrier' => ['nullable', 'string', 'max:120'],
            'containers' => ['nullable', 'array', 'min:1'],
            'containers.*.container_number' => ['required_with:containers', 'string', 'max:40'],
            'containers.*.container_type' => ['required_with:containers', 'string', Rule::in($validTypes)],
            'containers.*.size_code' => ['nullable', 'string', 'max:20'],
            'containers.*.seal_number' => ['nullable', 'string', 'max:60'],
            'container_number' => ['required_without:containers', 'nullable', 'string', 'max:160'],
            'container_type' => ['required_without:containers', 'nullable', 'string', Rule::in($validTypes)],
            'container_count' => ['required_without:containers', 'nullable', 'integer', 'min:1', 'max:50'],
            'origin_port_id' => ['required', 'exists:ports,id'],
            'destination_port_id' => ['required', 'exists:ports,id', 'different:origin_port_id'],
            'route_template_id' => ['nullable', 'exists:route_templates,id'],
            'cutoff_doc_at' => ['nullable', 'date'],
            'cutoff_cy_at' => ['required', 'date'],
            'free_storage_start' => ['required', 'date'],
            'free_storage_end' => ['required', 'date', 'after_or_equal:free_storage_start'],
            'warehouse_name' => ['required', 'string', 'max:150'],
            'etd_origin' => ['required', 'date'],
            'eta_destination' => ['required', 'date', 'after_or_equal:etd_origin'],
            'auto_status_enabled' => ['nullable', 'boolean'],
            'legs' => ['required', 'array', 'min:1'],
            'legs.*.from_port_id' => ['required', 'exists:ports,id'],
            'legs.*.to_port_id' => ['required', 'exists:ports,id'],
            'legs.*.leg_type' => ['required', 'string', 'in:main,feeder,transshipment'],
            'legs.*.vessel_name' => ['nullable', 'string', 'max:150'],
            'legs.*.voyage_number' => ['nullable', 'string', 'max:60'],
            'legs.*.etd' => ['required', 'date'],
            'legs.*.eta' => ['required', 'date'],
            'actor_name' => ['nullable', 'string', 'max:100'],
        ]);

        // Build normalized container rows (supporting both multi-container repeater & legacy single inputs)
        $containerRows = [];
        if (! empty($validated['containers'])) {
            foreach ($validated['containers'] as $row) {
                $containerRows[] = [
                    'container_number' => strtoupper(trim($row['container_number'])),
                    'container_type' => $row['container_type'],
                    'size_code' => ! empty($row['size_code']) ? strtoupper(trim($row['size_code'])) : null,
                    'seal_number' => ! empty($row['seal_number']) ? strtoupper(trim($row['seal_number'])) : null,
                ];
            }
        } else {
            $rawNums = array_values(array_filter(array_map(
                static fn (string $v): string => strtoupper(trim($v)),
                preg_split('/[\s,;]+/', (string) ($validated['container_number'] ?? '')) ?: []
            )));
            $legacyCount = max((int) ($validated['container_count'] ?? 1), count($rawNums), 1);
            $legacyType = $validated['container_type'] ?? '40HC';
            for ($i = 0; $i < $legacyCount; $i++) {
                $containerRows[] = [
                    'container_number' => $rawNums[$i] ?? null,
                    'container_type' => $legacyType,
                    'size_code' => null,
                    'seal_number' => null,
                ];
            }
        }

        $previousStatus = $shipment->status;
        $newStatus = $previousStatus === Shipment::STATUS_DRAFT
            ? Shipment::STATUS_BOOKING_CONFIRMED
            : $previousStatus;

        $selectedVessel = ! empty($validated['vessel_id']) ? Vessel::find($validated['vessel_id']) : null;
        $cleanImo = Vessel::normalizeImo($validated['vessel_imo'] ?? null);
        $cleanMmsi = Vessel::normalizeMmsi($validated['vessel_mmsi'] ?? null);

        DB::transaction(function () use ($validated, $request, $shipment, $newStatus, $previousStatus, $containerRows, $selectedVessel, $cleanImo, $cleanMmsi) {
            $portMap = Port::whereIn('id', collect($validated['legs'])->flatMap(fn ($l) => [$l['from_port_id'], $l['to_port_id']])->unique())->pluck('code', 'id');

            $routeCodes = [];
            foreach ($validated['legs'] as $idx => $legData) {
                if ($idx === 0) {
                    $routeCodes[] = $portMap[$legData['from_port_id']] ?? '?';
                }
                $routeCodes[] = $portMap[$legData['to_port_id']] ?? '?';
            }
            $routeSummary = implode(' → ', $routeCodes);

            $firstLegEtd = Carbon::parse($validated['legs'][0]['etd']);
            $lastLegEta = Carbon::parse($validated['legs'][count($validated['legs']) - 1]['eta']);

            $resolvedImo = $cleanImo
                ? 'IMO'.$cleanImo
                : ($request->has('vessel_imo') && trim((string) $request->input('vessel_imo')) === ''
                    ? ($selectedVessel?->imo_number ?? null)
                    : ($selectedVessel?->imo_number ?? $shipment->vessel_imo));

            $resolvedMmsi = $cleanMmsi
                ?: ($selectedVessel?->mmsi ?? $shipment->vessel_mmsi);

            $shipment->update([
                'booking_number' => strtoupper(trim($validated['booking_number'])),
                'bl_number' => ! empty($validated['bl_number']) ? strtoupper(trim($validated['bl_number'])) : null,
                'vessel_id' => $validated['vessel_id'] ?? $shipment->vessel_id,
                'vessel_name' => $validated['vessel_name'],
                'vessel_imo' => $resolvedImo,
                'vessel_mmsi' => $resolvedMmsi,
                'voyage_number' => $validated['voyage_number'],
                'carrier' => $validated['carrier'] ?? $shipment->carrier,
                'origin_port_id' => $validated['origin_port_id'],
                'destination_port_id' => $validated['destination_port_id'],
                'route_template_id' => $validated['route_template_id'] ?? null,
                'route_summary' => $routeSummary,
                'cutoff_doc_at' => ! empty($validated['cutoff_doc_at']) ? Carbon::parse($validated['cutoff_doc_at']) : null,
                'cutoff_cy_at' => Carbon::parse($validated['cutoff_cy_at']),
                'free_storage_start' => $validated['free_storage_start'],
                'free_storage_end' => $validated['free_storage_end'],
                'warehouse_name' => $validated['warehouse_name'],
                'etd_origin' => $firstLegEtd,
                'eta_destination' => $lastLegEta,
                'status' => $newStatus,
                'auto_status_enabled' => $request->boolean('auto_status_enabled', true),
                'booking_confirmed_at' => $shipment->booking_confirmed_at ?? now(),
            ]);

            $shipment->containers()->delete();
            foreach ($containerRows as $index => $containerData) {
                ShipmentContainer::create([
                    'shipment_id' => $shipment->id,
                    'sequence' => $index + 1,
                    'container_number' => $containerData['container_number'],
                    'container_type' => $containerData['container_type'],
                    'size_code' => $containerData['size_code'],
                    'seal_number' => $containerData['seal_number'],
                ]);
            }
            $shipment->syncContainerSummary();
            $shipment->load('containers');

            $shipment->legs()->delete();
            foreach ($validated['legs'] as $index => $legData) {
                ShipmentLeg::create([
                    'shipment_id' => $shipment->id,
                    'sequence' => $index + 1,
                    'from_port_id' => $legData['from_port_id'],
                    'to_port_id' => $legData['to_port_id'],
                    'leg_type' => $legData['leg_type'],
                    'vessel_name' => ($legData['vessel_name'] ?? null) ?: $validated['vessel_name'],
                    'voyage_number' => ($legData['voyage_number'] ?? null) ?: $validated['voyage_number'],
                    'etd' => Carbon::parse($legData['etd']),
                    'eta' => Carbon::parse($legData['eta']),
                    'status' => ShipmentLeg::STATUS_SCHEDULED,
                ]);
            }

            $originPort = Port::find($validated['origin_port_id']);
            $containerSummary = $shipment->container_summary;
            $containerNumbers = $shipment->container_numbers_display ?: '-';

            $this->logger->log(
                shipment: $shipment,
                eventType: 'booking_confirmed',
                title: $previousStatus === Shipment::STATUS_DRAFT
                    ? 'Konfirmasi Booking Kontainer & Rute Vessel'
                    : 'Pembaruan Data Booking & Rute Pelayaran',
                description: "Booking No: {$shipment->booking_number}, Spek: {$containerSummary} ({$containerNumbers}), Rute: {$routeSummary}, CY Cut-Off: {$shipment->cutoff_cy_at->format('d M Y H:i')}, Free Storage: {$shipment->free_storage_start->format('d M Y')} s/d {$shipment->free_storage_end->format('d M Y')}.",
                fromStatus: $previousStatus,
                toStatus: $newStatus,
                location: $originPort?->name,
                source: 'manual',
                actorName: ($validated['actor_name'] ?? null) ?: 'Exim Planner',
                metadata: [
                    'booking_number' => $shipment->booking_number,
                    'container_summary' => $containerSummary,
                    'container_number' => $containerNumbers,
                    'containers_count' => count($containerRows),
                    'route_summary' => $routeSummary,
                    'legs_count' => count($validated['legs']),
                    'etd_origin' => $firstLegEtd->toDateTimeString(),
                    'eta_destination' => $lastLegEta->toDateTimeString(),
                    'free_storage_end' => $shipment->free_storage_end->toDateString(),
                ],
            );
        });

        $this->automation->evaluateShipment($shipment->fresh(), 'auto_engine');

        return redirect()
            ->route('shipments.show', [$shipment, 'tab' => 'parts'])
            ->with('success', "Booking {$shipment->booking_number} & rute ({$shipment->fresh()->route_summary}) berhasil dikonfirmasi. Lanjutkan ke Tahap 3: Konfirmasi Part List.");
    }

    /**
     * Step 3a: Add part item to shipment manifest.
     */
    public function addPart(Request $request, Shipment $shipment): RedirectResponse
    {
        $validated = $request->validate([
            'part_id' => ['required', 'exists:parts,id'],
            'po_number' => ['required', 'string', 'max:80'],
            'invoice_number' => ['nullable', 'string', 'max:80'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'unit' => ['nullable', 'string', 'max:20'],
            'package_count' => ['required', 'integer', 'min:1'],
            'package_type' => ['required', 'string', 'max:40'],
            'gross_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'cbm' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $part = Part::findOrFail($validated['part_id']);
        $weight = isset($validated['gross_weight_kg']) && $validated['gross_weight_kg'] !== ''
            ? (float) $validated['gross_weight_kg']
            : round($part->unit_weight_kg * (float) $validated['quantity'], 2);

        $item = ShipmentPart::create([
            'shipment_id' => $shipment->id,
            'part_id' => $part->id,
            'po_number' => strtoupper(trim($validated['po_number'])),
            'invoice_number' => ! empty($validated['invoice_number']) ? strtoupper(trim($validated['invoice_number'])) : null,
            'quantity' => $validated['quantity'],
            'unit' => ($validated['unit'] ?? null) ?: $part->unit,
            'package_count' => $validated['package_count'],
            'package_type' => $validated['package_type'],
            'gross_weight_kg' => $weight,
            'cbm' => ($validated['cbm'] ?? null) ?: 0,
            'confirmation_status' => $shipment->status_step >= 3 ? 'confirmed' : 'draft',
            'remarks' => $validated['remarks'] ?? null,
        ]);

        $this->logger->log(
            shipment: $shipment,
            eventType: 'part_added',
            title: "Part Ditambahkan: {$part->part_number}",
            description: "{$part->part_name} — Qty {$item->quantity} {$item->unit} (PO: {$item->po_number}, {$item->package_count} {$item->package_type}).",
            fromStatus: $shipment->status,
            toStatus: $shipment->status,
            location: $shipment->originPort?->name,
            source: 'manual',
            actorName: 'PPIC / Exim',
            metadata: ['part_number' => $part->part_number, 'po_number' => $item->po_number, 'quantity' => $item->quantity],
        );

        return redirect()
            ->route('shipments.show', [$shipment, 'tab' => 'parts'])
            ->with('success', "Part {$part->part_number} berhasil ditambahkan ke shipment.");
    }

    /**
     * Step 3b: Remove part from shipment manifest.
     */
    public function removePart(Shipment $shipment, ShipmentPart $shipmentPart): RedirectResponse
    {
        abort_unless($shipmentPart->shipment_id === $shipment->id, 404);

        $partCode = $shipmentPart->part?->part_number ?? '#'.$shipmentPart->part_id;
        $poNo = $shipmentPart->po_number;
        $shipmentPart->delete();

        $this->logger->log(
            shipment: $shipment,
            eventType: 'part_removed',
            title: "Part Dihapus: {$partCode}",
            description: "Item {$partCode} (PO: {$poNo}) dihapus dari daftar manifest shipment.",
            fromStatus: $shipment->status,
            toStatus: $shipment->status,
            location: $shipment->originPort?->name,
            source: 'manual',
            actorName: 'PPIC / Exim',
        );

        return redirect()
            ->route('shipments.show', [$shipment, 'tab' => 'parts'])
            ->with('success', "Part {$partCode} telah dihapus dari manifest.");
    }

    /**
     * Step 3c: Confirm entire part list for the shipment.
     */
    public function confirmParts(Request $request, Shipment $shipment): RedirectResponse
    {
        if ($shipment->parts()->count() === 0) {
            return redirect()
                ->route('shipments.show', [$shipment, 'tab' => 'parts'])
                ->with('error', 'Tambahkan minimal 1 Part Number terlebih dahulu sebelum konfirmasi Part List.');
        }

        $previousStatus = $shipment->status;
        $nextStatus = in_array($previousStatus, [Shipment::STATUS_DRAFT, Shipment::STATUS_BOOKING_CONFIRMED], true)
            ? Shipment::STATUS_PART_CONFIRMED
            : $previousStatus;

        $shipment->parts()->update(['confirmation_status' => 'confirmed']);
        $shipment->update([
            'status' => $nextStatus,
            'part_confirmed_at' => now(),
        ]);

        $partCount = $shipment->parts()->count();
        $totalQty = $shipment->parts()->sum('quantity');
        $actor = $request->input('actor_name') ?: 'PPIC Material Control';

        $this->logger->log(
            shipment: $shipment,
            eventType: 'part_list_confirmed',
            title: "Konfirmasi Part List ({$partCount} Item)",
            description: "Seluruh {$partCount} Part Number (total qty {$totalQty}) telah dikonfirmasi siap ikut shipment {$shipment->shipment_code}.",
            fromStatus: $previousStatus,
            toStatus: $nextStatus,
            location: $shipment->originPort?->name,
            source: 'manual',
            actorName: $actor,
            metadata: ['part_items' => $partCount, 'total_qty' => $totalQty],
        );

        $this->automation->evaluateShipment($shipment->fresh(), 'auto_engine');

        return redirect()
            ->route('shipments.show', [$shipment, 'tab' => 'parts'])
            ->with('success', "Part List ({$partCount} item) berhasil dikonfirmasi! Status shipment sekarang: {$shipment->fresh()->status_label}.");
    }

    /**
     * Step 4: Manual or Milestone Status & ETD/ATD/ETA/ATA Update.
     */
    public function updateStatus(Request $request, Shipment $shipment): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_keys(Shipment::STATUSES))],
            'atd_origin' => ['nullable', 'date'],
            'revised_eta_destination' => ['nullable', 'date'],
            'ata_destination' => ['nullable', 'date'],
            'free_storage_start' => ['nullable', 'date'],
            'free_storage_end' => ['nullable', 'date'],
            'auto_status_enabled' => ['nullable', 'boolean'],
            'delay_reason' => ['nullable', 'string', 'max:500'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:150'],
            'actor_name' => ['nullable', 'string', 'max:100'],
        ]);

        $previousStatus = $shipment->status;
        $before = [
            'status' => $shipment->status,
            'atd_origin' => $shipment->atd_origin?->toDateTimeString(),
            'revised_eta_destination' => $shipment->revised_eta_destination?->toDateTimeString(),
            'ata_destination' => $shipment->ata_destination?->toDateTimeString(),
        ];

        $shipment->update([
            'status' => $validated['status'],
            'atd_origin' => ! empty($validated['atd_origin']) ? Carbon::parse($validated['atd_origin']) : $shipment->atd_origin,
            'revised_eta_destination' => array_key_exists('revised_eta_destination', $validated)
                ? (! empty($validated['revised_eta_destination']) ? Carbon::parse($validated['revised_eta_destination']) : null)
                : $shipment->revised_eta_destination,
            'ata_destination' => ! empty($validated['ata_destination']) ? Carbon::parse($validated['ata_destination']) : $shipment->ata_destination,
            'free_storage_start' => ($validated['free_storage_start'] ?? null) ?: $shipment->free_storage_start,
            'free_storage_end' => ($validated['free_storage_end'] ?? null) ?: $shipment->free_storage_end,
            'auto_status_enabled' => $request->boolean('auto_status_enabled', $shipment->auto_status_enabled),
            'delay_reason' => $validated['delay_reason'] ?? $shipment->delay_reason,
            'completed_at' => $validated['status'] === Shipment::STATUS_COMPLETED ? ($shipment->completed_at ?? now()) : $shipment->completed_at,
        ]);

        // Synchronize first leg ATD & last leg ATA when updated at shipment level
        $legs = $shipment->legs()->orderBy('sequence')->get();
        if ($legs->isNotEmpty()) {
            if ($shipment->atd_origin && ! $legs->first()->atd) {
                $legs->first()->update(['atd' => $shipment->atd_origin, 'status' => ShipmentLeg::STATUS_IN_TRANSIT]);
            }
            if ($shipment->ata_destination && ! $legs->last()->ata) {
                $legs->last()->update(['ata' => $shipment->ata_destination, 'status' => ShipmentLeg::STATUS_ARRIVED]);
            }
        }

        if ($validated['status'] === Shipment::STATUS_COMPLETED) {
            $shipment->parts()->update(['confirmation_status' => 'received']);
        } elseif (in_array($validated['status'], [Shipment::STATUS_DEPARTED, Shipment::STATUS_IN_TRANSIT], true)) {
            $shipment->parts()->where('confirmation_status', 'confirmed')->update(['confirmation_status' => 'loaded']);
        }

        $actor = ($validated['actor_name'] ?? null) ?: 'Exim Operator';
        $descParts = [];
        if ($previousStatus !== $validated['status']) {
            $descParts[] = sprintf(
                'Status diubah dari %s → %s.',
                Shipment::STATUSES[$previousStatus]['label'] ?? $previousStatus,
                Shipment::STATUSES[$validated['status']]['label'] ?? $validated['status'],
            );
        }
        if (! empty($validated['atd_origin'])) {
            $descParts[] = 'ATD Origin: '.Carbon::parse($validated['atd_origin'])->format('d M Y H:i').'.';
        }
        if (! empty($validated['revised_eta_destination'])) {
            $descParts[] = 'Revised ETA POD: '.Carbon::parse($validated['revised_eta_destination'])->format('d M Y H:i').'.';
        }
        if (! empty($validated['ata_destination'])) {
            $descParts[] = 'ATA POD: '.Carbon::parse($validated['ata_destination'])->format('d M Y H:i').'.';
        }
        if (! empty($validated['remarks'])) {
            $descParts[] = 'Catatan: '.$validated['remarks'];
        }

        $this->logger->log(
            shipment: $shipment,
            eventType: $previousStatus !== $validated['status'] ? 'status_changed' : 'schedule_updated',
            title: $previousStatus !== $validated['status']
                ? "Status Diperbarui: {$shipment->status_label}"
                : 'Pembaruan Jadwal ETD/ATD/ETA/ATA',
            description: implode(' ', $descParts) ?: 'Pembaruan milestone shipment.',
            fromStatus: $previousStatus,
            toStatus: $validated['status'],
            location: ($validated['location'] ?? null) ?: ($shipment->destinationPort?->name),
            source: 'manual',
            actorName: $actor,
            metadata: [
                'before' => $before,
                'after' => [
                    'status' => $shipment->status,
                    'atd_origin' => $shipment->atd_origin?->toDateTimeString(),
                    'revised_eta_destination' => $shipment->revised_eta_destination?->toDateTimeString(),
                    'ata_destination' => $shipment->ata_destination?->toDateTimeString(),
                ],
            ],
        );

        // Immediately run automation engine to re-check delays and auto-sync legs/alerts
        $this->automation->evaluateShipment($shipment->fresh(), 'auto_engine');

        return redirect()
            ->route('shipments.show', [$shipment, 'tab' => 'status'])
            ->with('success', "Status & jadwal shipment {$shipment->shipment_code} berhasil diperbarui dan diverifikasi.");
    }

    /**
     * Step 4b: Update specific multi-port route leg (ETD/ATD/ETA/ATA at origin/transit/destination).
     */
    public function updateLeg(Request $request, Shipment $shipment, ShipmentLeg $leg): RedirectResponse
    {
        abort_unless($leg->shipment_id === $shipment->id, 404);

        $validated = $request->validate([
            'vessel_name' => ['nullable', 'string', 'max:150'],
            'voyage_number' => ['nullable', 'string', 'max:60'],
            'etd' => ['nullable', 'date'],
            'atd' => ['nullable', 'date'],
            'eta' => ['nullable', 'date'],
            'ata' => ['nullable', 'date'],
            'status' => ['required', 'string', 'in:scheduled,departed,in_transit,arrived,delayed'],
            'remarks' => ['nullable', 'string', 'max:400'],
        ]);

        $leg->update([
            'vessel_name' => ($validated['vessel_name'] ?? null) ?: $leg->vessel_name,
            'voyage_number' => ($validated['voyage_number'] ?? null) ?: $leg->voyage_number,
            'etd' => ! empty($validated['etd']) ? Carbon::parse($validated['etd']) : $leg->etd,
            'atd' => ! empty($validated['atd']) ? Carbon::parse($validated['atd']) : null,
            'eta' => ! empty($validated['eta']) ? Carbon::parse($validated['eta']) : $leg->eta,
            'ata' => ! empty($validated['ata']) ? Carbon::parse($validated['ata']) : null,
            'status' => $validated['status'],
            'remarks' => $validated['remarks'] ?? null,
        ]);

        // Bubble up Leg 1 ATD and Final Leg ATA to parent shipment
        $allLegs = $shipment->legs()->orderBy('sequence')->get();
        if ($leg->id === $allLegs->first()?->id && $leg->atd) {
            $shipment->update(['atd_origin' => $leg->atd]);
        }
        if ($leg->id === $allLegs->last()?->id && $leg->ata) {
            $shipment->update(['ata_destination' => $leg->ata]);
        }

        $this->logger->log(
            shipment: $shipment,
            eventType: 'leg_updated',
            title: "Update Leg #{$leg->sequence}: {$leg->fromPort?->code} → {$leg->toPort?->code}",
            description: trim(sprintf(
                'Status leg: %s. ATD: %s | ATA: %s. %s',
                strtoupper($leg->status),
                $leg->atd?->format('d M Y H:i') ?? '-',
                $leg->ata?->format('d M Y H:i') ?? '-',
                $leg->remarks ?? '',
            )),
            fromStatus: $shipment->status,
            toStatus: $shipment->status,
            location: $leg->ata ? $leg->toPort?->name : $leg->fromPort?->name,
            source: 'manual',
            actorName: 'Exim Operator',
        );

        $this->automation->evaluateShipment($shipment->fresh(), 'auto_engine');

        return redirect()
            ->route('shipments.show', [$shipment, 'tab' => 'overview'])
            ->with('success', "Leg #{$leg->sequence} ({$leg->fromPort?->code} → {$leg->toPort?->code}) berhasil diperbarui.");
    }

    /**
     * Trigger Auto-Status & Delay Check for one shipment.
     */
    public function autoSync(Shipment $shipment): RedirectResponse
    {
        $result = $this->automation->evaluateShipment($shipment, 'auto_engine');

        $msg = $result['status_changed']
            ? "Auto-Sync selesai: status diperbarui ke {$shipment->fresh()->status_label}."
            : 'Auto-Sync selesai: jadwal & alert sudah dievaluasi.';

        if ($result['alerts_created'] > 0) {
            $msg .= " ({$result['alerts_created']} alert baru terdeteksi!)";
        }

        return back()->with('success', $msg);
    }

    /**
     * Fetch live AIS position for a single shipment's vessel via VesselAPI.com.
     */
    public function syncAis(Request $request, Shipment $shipment): RedirectResponse|JsonResponse
    {
        // Allow optional inline IMO update right from the sync form if user supplies one
        if ($request->filled('vessel_imo')) {
            $cleanImo = Vessel::normalizeImo((string) $request->input('vessel_imo'));
            if ($cleanImo) {
                $shipment->update(['vessel_imo' => 'IMO'.$cleanImo]);
            }
        }

        $result = $this->vesselApi->syncShipment($shipment->fresh(['vessel']), force: true);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $result['ok'],
                'status' => $result['status'] ?? null,
                'message' => $result['message'] ?? '',
                'api_calls' => $result['api_calls'] ?? 0,
                'remaining_quota' => $result['remaining_quota'] ?? $this->vesselApi->getLastRateLimitRemaining(),
                'position' => $result['position'] ?? $shipment->fresh(['vessel'])->resolvedAisPosition(),
            ], $result['ok'] ? 200 : 422);
        }

        return back()->with($result['ok'] ? 'success' : 'error', $result['message'] ?? 'Sinkronisasi AIS selesai.');
    }

    /**
     * Trigger Auto-Status & Delay Check across all active shipments.
     */
    public function syncAll(): RedirectResponse
    {
        $summary = $this->automation->syncAllActive('manual_trigger');

        return back()->with(
            'success',
            "Auto-Sync selesai: {$summary['scanned']} shipment dipindai, {$summary['status_updated']} status diperbarui otomatis, {$summary['alerts_created']} alert baru, {$summary['delayed_shipments']} shipment terdeteksi delay."
        );
    }

    public function destroy(Shipment $shipment): RedirectResponse
    {
        $code = $shipment->shipment_code;
        $shipment->delete();

        return redirect()
            ->route('shipments.index')
            ->with('success', "Shipment {$code} berhasil dihapus.");
    }
}
