<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Port;
use App\Models\RouteTemplate;
use App\Models\RouteTemplateLeg;
use App\Models\Vessel;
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

        return view('master.vessels-routes', compact('vessels', 'ports', 'routes'));
    }

    public function storeVessel(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'imo_number' => ['nullable', 'string', 'max:30', 'unique:vessels,imo_number'],
            'carrier' => ['required', 'string', 'max:120'],
            'flag' => ['nullable', 'string', 'max:80'],
            'capacity_teu' => ['nullable', 'integer', 'min:1'],
        ]);

        Vessel::create($validated);

        return back()->with('success', "Vessel {$validated['name']} berhasil ditambahkan.");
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
}
