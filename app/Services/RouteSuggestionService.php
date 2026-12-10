<?php

namespace App\Services;

use App\Models\Port;
use App\Models\RouteTemplate;
use Carbon\Carbon;

class RouteSuggestionService
{
    /**
     * Suggest an automated shipping route and calculate multi-leg ETD & ETA from origin to destination.
     */
    public function suggest(
        int $originPortId,
        int $destinationPortId,
        ?string $etdOrigin = null,
        ?string $carrier = null,
        ?int $routeTemplateId = null,
    ): array {
        $origin = Port::findOrFail($originPortId);
        $destination = Port::findOrFail($destinationPortId);
        $startEtd = $etdOrigin ? Carbon::parse($etdOrigin) : now()->addDays(4)->setTime(18, 0);

        $template = null;
        if ($routeTemplateId) {
            $template = RouteTemplate::with(['legs.fromPort', 'legs.toPort'])
                ->where('id', $routeTemplateId)
                ->where('is_active', true)
                ->first();
        }

        if (! $template) {
            $query = RouteTemplate::with(['legs.fromPort', 'legs.toPort'])
                ->where('origin_port_id', $originPortId)
                ->where('destination_port_id', $destinationPortId)
                ->where('is_active', true);

            if ($carrier) {
                $carrierMatch = (clone $query)
                    ->where('carrier', 'like', '%'.$carrier.'%')
                    ->first();
                $template = $carrierMatch;
            }

            if (! $template) {
                $template = $query->orderByDesc('is_default')->first();
            }
        }

        $legs = [];
        $routeName = '';
        $isAutoFallback = false;

        if ($template && $template->legs->isNotEmpty()) {
            $routeName = $template->name;
            $cursor = $startEtd->copy();

            foreach ($template->legs as $index => $tLeg) {
                if ($index > 0) {
                    $prevStay = $template->legs[$index - 1]->port_stay_days ?? 1;
                    $cursor = $cursor->copy()->addDays(max(1, $prevStay));
                }

                $legEtd = $cursor->copy();
                $legEta = $legEtd->copy()->addDays(max(1, $tLeg->transit_days));
                $cursor = $legEta->copy();

                $legs[] = [
                    'sequence' => $index + 1,
                    'from_port_id' => $tLeg->from_port_id,
                    'from_port_code' => $tLeg->fromPort->code,
                    'from_port_name' => $tLeg->fromPort->name,
                    'to_port_id' => $tLeg->to_port_id,
                    'to_port_code' => $tLeg->toPort->code,
                    'to_port_name' => $tLeg->toPort->name,
                    'leg_type' => $tLeg->leg_type,
                    'transit_days' => $tLeg->transit_days,
                    'etd' => $legEtd->format('Y-m-d\TH:i'),
                    'eta' => $legEta->format('Y-m-d\TH:i'),
                ];
            }
        } else {
            // Smart geographic fallback via Singapore Hub (SGSIN) when long-haul East Asia -> Indonesia
            $isAutoFallback = true;
            $singapore = Port::where('code', 'SGSIN')->first();
            $needsHub = $singapore
                && $origin->id !== $singapore->id
                && $destination->id !== $singapore->id
                && in_array($origin->country, ['Japan', 'South Korea', 'China', 'Taiwan'], true);

            if ($needsHub) {
                $routeName = "Auto-Route: {$origin->name} → Singapore Hub → {$destination->name}";
                $leg1Days = in_array($origin->country, ['Japan', 'South Korea'], true) ? 8 : 5;
                $leg2Days = $destination->code === 'IDSUB' ? 3 : 2;

                $leg1Etd = $startEtd->copy();
                $leg1Eta = $leg1Etd->copy()->addDays($leg1Days);
                $leg2Etd = $leg1Eta->copy()->addDays(1); // 1 day transshipment stay
                $leg2Eta = $leg2Etd->copy()->addDays($leg2Days);

                $legs = [
                    [
                        'sequence' => 1,
                        'from_port_id' => $origin->id,
                        'from_port_code' => $origin->code,
                        'from_port_name' => $origin->name,
                        'to_port_id' => $singapore->id,
                        'to_port_code' => $singapore->code,
                        'to_port_name' => $singapore->name,
                        'leg_type' => 'main',
                        'transit_days' => $leg1Days,
                        'etd' => $leg1Etd->format('Y-m-d\TH:i'),
                        'eta' => $leg1Eta->format('Y-m-d\TH:i'),
                    ],
                    [
                        'sequence' => 2,
                        'from_port_id' => $singapore->id,
                        'from_port_code' => $singapore->code,
                        'from_port_name' => $singapore->name,
                        'to_port_id' => $destination->id,
                        'to_port_code' => $destination->code,
                        'to_port_name' => $destination->name,
                        'leg_type' => 'feeder',
                        'transit_days' => $leg2Days,
                        'etd' => $leg2Etd->format('Y-m-d\TH:i'),
                        'eta' => $leg2Eta->format('Y-m-d\TH:i'),
                    ],
                ];
            } else {
                $routeName = "Auto-Route Direct: {$origin->name} → {$destination->name}";
                $directDays = 5;
                $legEtd = $startEtd->copy();
                $legEta = $legEtd->copy()->addDays($directDays);

                $legs = [
                    [
                        'sequence' => 1,
                        'from_port_id' => $origin->id,
                        'from_port_code' => $origin->code,
                        'from_port_name' => $origin->name,
                        'to_port_id' => $destination->id,
                        'to_port_code' => $destination->code,
                        'to_port_name' => $destination->name,
                        'leg_type' => 'main',
                        'transit_days' => $directDays,
                        'etd' => $legEtd->format('Y-m-d\TH:i'),
                        'eta' => $legEta->format('Y-m-d\TH:i'),
                    ],
                ];
            }
        }

        $finalEta = Carbon::parse($legs[count($legs) - 1]['eta']);
        $totalDays = (int) max(1, ceil($startEtd->diffInHours($finalEta) / 24));

        $codes = [$legs[0]['from_port_code']];
        foreach ($legs as $leg) {
            $codes[] = $leg['to_port_code'];
        }

        // Standard logistics defaults for Cut-Off & Free Storage
        $cutoffDoc = $startEtd->copy()->subDays(3)->setTime(17, 0);
        $cutoffCy = $startEtd->copy()->subDays(2)->setTime(16, 0);
        $freeStorageStart = $finalEta->copy()->addDay();
        $freeStorageEnd = $freeStorageStart->copy()->addDays(6); // Standard 7 days free time

        $availableTemplates = RouteTemplate::with(['legs.fromPort', 'legs.toPort'])
            ->where('origin_port_id', $originPortId)
            ->where('destination_port_id', $destinationPortId)
            ->where('is_active', true)
            ->get()
            ->map(fn (RouteTemplate $rt) => [
                'id' => $rt->id,
                'code' => $rt->code,
                'name' => $rt->name,
                'carrier' => $rt->carrier,
                'total_transit_days' => $rt->total_transit_days,
                'route_chain' => $rt->route_chain,
            ])
            ->values()
            ->all();

        return [
            'route_template_id' => $template?->id,
            'route_name' => $routeName,
            'route_summary' => implode(' → ', $codes),
            'is_auto_fallback' => $isAutoFallback,
            'total_transit_days' => $totalDays,
            'etd_origin' => $startEtd->format('Y-m-d\TH:i'),
            'eta_destination' => $finalEta->format('Y-m-d\TH:i'),
            'suggested_cutoff_doc_at' => $cutoffDoc->format('Y-m-d\TH:i'),
            'suggested_cutoff_cy_at' => $cutoffCy->format('Y-m-d\TH:i'),
            'suggested_free_storage_start' => $freeStorageStart->format('Y-m-d'),
            'suggested_free_storage_end' => $freeStorageEnd->format('Y-m-d'),
            'legs' => $legs,
            'available_templates' => $availableTemplates,
        ];
    }
}
