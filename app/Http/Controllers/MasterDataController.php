<?php

namespace App\Http\Controllers;

use App\Models\ContractLiner;
use App\Models\Part;
use App\Models\Port;
use App\Models\RouteTemplate;
use App\Models\RouteTemplateLeg;
use App\Models\Vessel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MasterDataController extends Controller
{
    public function parts(Request $request): View
    {
        $query = Part::query();
        if ($search = trim($request->string('q')->toString())) {
            $query->where(function ($q) use ($search) {
                $q->where('part_number', 'like', "%{$search}%")
                    ->orWhere('part_name', 'like', "%{$search}%")
                    ->orWhere('supplier_name', 'like', "%{$search}%")
                    ->orWhere('hs_code', 'like', "%{$search}%");
            });
        }

        $parts = $query->orderBy('part_number')->paginate(20)->withQueryString();

        return view('master.parts', compact('parts'));
    }

    public function storePart(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'part_number' => ['required', 'string', 'max:60', 'unique:parts,part_number'],
            'part_name' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'max:80'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'origin_country' => ['nullable', 'string', 'max:80'],
            'hs_code' => ['nullable', 'string', 'max:30'],
            'unit' => ['required', 'string', 'max:20'],
            'unit_weight_kg' => ['nullable', 'numeric', 'min:0'],
        ]);

        $validated['part_number'] = strtoupper(trim($validated['part_number']));
        $validated['unit'] = strtoupper(trim($validated['unit']));
        $validated['unit_weight_kg'] = $validated['unit_weight_kg'] ?? 0;

        Part::create($validated);

        return back()->with('success', "Master Part {$validated['part_number']} berhasil ditambahkan.");
    }

    public function vesselsAndRoutes(): View
    {
        $vessels = Vessel::orderBy('name')->get();
        $ports = Port::orderBy('port_type')->orderBy('country')->orderBy('name')->get();
        $routes = RouteTemplate::with(['originPort', 'destinationPort', 'legs.fromPort', 'legs.toPort'])
            ->orderBy('name')
            ->get();
        $contractLiners = ContractLiner::with(['originPort', 'transshipPort', 'destinationPort'])
            ->where('is_active', true)
            ->orderedForSuggestion()
            ->get();

        return view('master.vessels-routes', compact('vessels', 'ports', 'routes', 'contractLiners'));
    }

    public function storePort(Request $request): RedirectResponse|JsonResponse
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code', ''))),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:10', 'regex:/^[A-Z0-9]+$/', 'unique:ports,code'],
            'name' => ['required', 'string', 'max:150'],
            'country' => ['required', 'string', 'max:100'],
            'port_type' => ['required', 'string', 'in:origin,hub,destination'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'timezone' => ['nullable', 'string', 'max:64'],
        ], [
            'code.unique' => 'Kode port (UN/LOCODE) ini sudah terdaftar di Master Port.',
            'code.regex' => 'Kode port hanya boleh huruf kapital & angka (contoh: JPOSA, CNTAO).',
            'latitude.required' => 'Silakan klik peta atau isi koordinat Latitude terlebih dahulu.',
            'longitude.required' => 'Silakan klik peta atau isi koordinat Longitude terlebih dahulu.',
        ]);

        $validated['name'] = trim($validated['name']);
        $validated['country'] = trim($validated['country']);
        $validated['timezone'] = trim((string) ($validated['timezone'] ?? '')) ?: $this->inferTimezone($validated['country']);
        $validated['is_active'] = true;

        $port = Port::create($validated);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Port {$port->code} — {$port->name} berhasil ditambahkan.",
                'port' => [
                    'id' => $port->id,
                    'code' => $port->code,
                    'name' => $port->name,
                    'country' => $port->country,
                    'port_type' => $port->port_type,
                    'latitude' => $port->latitude,
                    'longitude' => $port->longitude,
                    'timezone' => $port->timezone,
                ],
            ], 201);
        }

        return back()->with('success', "Master Port {$port->code} — {$port->name} berhasil ditambahkan.");
    }

    public function storeVessel(Request $request): RedirectResponse
    {
        $rawImo = Vessel::normalizeImo($request->input('imo_number'));
        $rawMmsi = Vessel::normalizeMmsi($request->input('mmsi'));

        if ($rawImo) {
            $request->merge(['imo_number' => 'IMO'.$rawImo]);
        }
        if ($rawMmsi) {
            $request->merge(['mmsi' => $rawMmsi]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'imo_number' => ['nullable', 'string', 'max:30', 'unique:vessels,imo_number'],
            'mmsi' => ['nullable', 'string', 'max:20'],
            'carrier' => ['required', 'string', 'max:120'],
            'flag' => ['nullable', 'string', 'max:80'],
            'capacity_teu' => ['nullable', 'integer', 'min:1'],
        ]);

        Vessel::create($validated);

        return back()->with('success', "Vessel {$validated['name']} berhasil ditambahkan.");
    }

    protected function inferTimezone(string $country): string
    {
        $normalized = strtolower($country);

        return match (true) {
            str_contains($normalized, 'japan') => 'Asia/Tokyo',
            str_contains($normalized, 'korea') => 'Asia/Seoul',
            str_contains($normalized, 'china') => 'Asia/Shanghai',
            str_contains($normalized, 'hong kong') => 'Asia/Hong_Kong',
            str_contains($normalized, 'taiwan') => 'Asia/Taipei',
            str_contains($normalized, 'singapore') => 'Asia/Singapore',
            str_contains($normalized, 'malaysia') => 'Asia/Kuala_Lumpur',
            str_contains($normalized, 'thailand') => 'Asia/Bangkok',
            str_contains($normalized, 'vietnam') => 'Asia/Ho_Chi_Minh',
            str_contains($normalized, 'philippines') => 'Asia/Manila',
            str_contains($normalized, 'india') => 'Asia/Kolkata',
            str_contains($normalized, 'indonesia') => 'Asia/Jakarta',
            str_contains($normalized, 'australia') => 'Australia/Sydney',
            str_contains($normalized, 'netherlands'), str_contains($normalized, 'germany'), str_contains($normalized, 'belgium') => 'Europe/Amsterdam',
            str_contains($normalized, 'united states'), str_contains($normalized, 'usa') => 'America/Los_Angeles',
            default => 'UTC',
        };
    }

    public function storeRouteTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:route_templates,code'],
            'name' => ['required', 'string', 'max:200'],
            'origin_port_id' => ['required', 'exists:ports,id'],
            'transit_port_id' => ['nullable', 'exists:ports,id'],
            'destination_port_id' => ['required', 'exists:ports,id', 'different:origin_port_id'],
            'carrier' => ['nullable', 'string', 'max:120'],
            'leg1_days' => ['required', 'integer', 'min:1', 'max:60'],
            'transit_stay_days' => ['nullable', 'integer', 'min:0', 'max:14'],
            'leg2_days' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        DB::transaction(function () use ($validated) {
            $hasTransit = ! empty($validated['transit_port_id']);
            $stayDays = $hasTransit ? (int) ($validated['transit_stay_days'] ?? 1) : 0;
            $leg2Days = $hasTransit ? (int) ($validated['leg2_days'] ?? 3) : 0;
            $totalDays = (int) $validated['leg1_days'] + $stayDays + $leg2Days;

            $rt = RouteTemplate::create([
                'code' => strtoupper(trim($validated['code'])),
                'name' => $validated['name'],
                'origin_port_id' => $validated['origin_port_id'],
                'destination_port_id' => $validated['destination_port_id'],
                'carrier' => $validated['carrier'] ?? null,
                'total_transit_days' => $totalDays,
                'is_default' => true,
                'is_active' => true,
            ]);

            if ($hasTransit) {
                RouteTemplateLeg::create([
                    'route_template_id' => $rt->id,
                    'sequence' => 1,
                    'from_port_id' => $validated['origin_port_id'],
                    'to_port_id' => $validated['transit_port_id'],
                    'transit_days' => (int) $validated['leg1_days'],
                    'port_stay_days' => $stayDays,
                    'leg_type' => 'main',
                ]);
                RouteTemplateLeg::create([
                    'route_template_id' => $rt->id,
                    'sequence' => 2,
                    'from_port_id' => $validated['transit_port_id'],
                    'to_port_id' => $validated['destination_port_id'],
                    'transit_days' => $leg2Days,
                    'port_stay_days' => 0,
                    'leg_type' => 'feeder',
                ]);
            } else {
                RouteTemplateLeg::create([
                    'route_template_id' => $rt->id,
                    'sequence' => 1,
                    'from_port_id' => $validated['origin_port_id'],
                    'to_port_id' => $validated['destination_port_id'],
                    'transit_days' => (int) $validated['leg1_days'],
                    'port_stay_days' => 0,
                    'leg_type' => 'main',
                ]);
            }
        });

        return back()->with('success', "Template rute {$validated['name']} berhasil ditambahkan untuk fitur Auto-Route.");
    }

    public function storeContractLiner(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'origin_port_id' => ['required', 'exists:ports,id'],
            'transship_port_id' => ['nullable', 'exists:ports,id'],
            'destination_port_id' => ['required', 'exists:ports,id', 'different:origin_port_id'],
            'carrier' => ['required', 'string', 'max:120'],
            'service_name' => ['nullable', 'string', 'max:80'],
            'nomination' => ['required', 'string', 'in:main,sub'],
            'shipper' => ['nullable', 'string', 'max:120'],
            'shipper_country' => ['nullable', 'string', 'max:80'],
            'consignee' => ['nullable', 'string', 'max:100'],
            'place_of_delivery' => ['nullable', 'string', 'max:120'],
            'destination_country' => ['nullable', 'string', 'max:80'],
        ]);

        $origin = Port::find($validated['origin_port_id']);
        $transship = ! empty($validated['transship_port_id']) ? Port::find($validated['transship_port_id']) : null;
        $dest = Port::find($validated['destination_port_id']);

        ContractLiner::create([
            'origin_port_id' => $validated['origin_port_id'],
            'transship_port_id' => $transship?->id,
            'transship_label' => $transship ? $transship->code : 'DIRECT',
            'destination_port_id' => $validated['destination_port_id'],
            'carrier' => trim($validated['carrier']),
            'service_name' => trim((string) ($validated['service_name'] ?? '')) ?: null,
            'nomination' => $validated['nomination'],
            'shipper' => trim((string) ($validated['shipper'] ?? '')) ?: null,
            'shipper_country' => trim((string) ($validated['shipper_country'] ?? '')) ?: $origin?->country,
            'consignee' => trim((string) ($validated['consignee'] ?? '')) ?: 'YEMI',
            'place_of_delivery' => trim((string) ($validated['place_of_delivery'] ?? '')) ?: $dest?->name,
            'destination_country' => trim((string) ($validated['destination_country'] ?? '')) ?: $dest?->country,
            'is_active' => true,
        ]);

        return back()->with('success', "Contract Liner {$validated['carrier']} ({$origin?->code} → {$dest?->code}) berhasil ditambahkan.");
    }

    public function destroyContractLiner(ContractLiner $contractLiner): RedirectResponse
    {
        $label = $contractLiner->carrier.' ('.$contractLiner->route_chain.')';
        $contractLiner->delete();

        return back()->with('success', "Contract Liner {$label} berhasil dihapus.");
    }
}
