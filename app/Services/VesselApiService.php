<?php

namespace App\Services;

use App\Models\Shipment;
use App\Models\Vessel;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class VesselApiService
{
    public const RATE_LIMIT_CACHE_KEY = 'vesselapi:rate_limit_remaining';

    public function __construct(
        protected ShipmentLoggerService $logger,
    ) {}

    public function isConfigured(): bool
    {
        return trim((string) config('services.vesselapi.key', '')) !== '';
    }

    public function getLastRateLimitRemaining(): ?string
    {
        $value = Cache::get(self::RATE_LIMIT_CACHE_KEY);

        return $value !== null && $value !== '' ? (string) $value : null;
    }

    /**
     * Sync live AIS position for a single shipment using GET /v1/vessel/{id}/position (1 API call).
     * Automatically falls back to /v1/search/vessels if the shipment has a vessel name but no IMO/MMSI yet.
     *
     * @return array<string, mixed>
     */
    public function syncShipment(Shipment $shipment, bool $force = false): array
    {
        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'status' => 'not_configured',
                'message' => 'VESSELAPI_KEY belum diatur di file .env. Daftar gratis di https://vesselapi.com (150 request/bulan tanpa kartu kredit) lalu isi VESSELAPI_KEY di .env.',
            ];
        }

        $shipment->loadMissing('vessel');

        $cooldownMinutes = max(0, (int) config('services.vesselapi.cooldown_minutes', 30));
        if (! $force && $cooldownMinutes > 0 && $shipment->ais_synced_at && $shipment->ais_synced_at->diffInMinutes(now()) < $cooldownMinutes) {
            $nextIn = $cooldownMinutes - (int) $shipment->ais_synced_at->diffInMinutes(now());

            return [
                'ok' => true,
                'status' => 'cached',
                'api_calls' => 0,
                'remaining_quota' => $this->getLastRateLimitRemaining(),
                'message' => "Posisi AIS {$shipment->display_vessel_name} masih baru (sinkron terakhir {$shipment->ais_synced_at->diffForHumans()}). Coba lagi dalam ~{$nextIn} menit atau gunakan force sync.",
            ];
        }

        $imo = $shipment->effective_imo;
        $mmsi = $shipment->effective_mmsi;
        $apiCalls = 0;

        // If neither IMO nor MMSI is recorded yet, attempt a 1-call VesselAPI name search to discover IMO/MMSI
        if (! $imo && ! $mmsi) {
            $vesselName = trim((string) $shipment->display_vessel_name);
            if ($vesselName === '' || strtoupper($vesselName) === 'TBA VESSEL') {
                return [
                    'ok' => false,
                    'status' => 'missing_identifier',
                    'message' => 'Masukkan IMO Number (7 digit, mis. 9553995) atau MMSI (9 digit) kapal terlebih dahulu sebelum sinkronisasi AIS.',
                ];
            }

            $lookup = $this->searchVesselByName($vesselName);
            $apiCalls++;

            if (! $lookup['ok']) {
                return $lookup;
            }

            $imo = $lookup['imo'];
            $mmsi = $lookup['mmsi'];

            if ($imo || $mmsi) {
                $shipment->update([
                    'vessel_imo' => $imo ? 'IMO'.$imo : $shipment->vessel_imo,
                    'vessel_mmsi' => $mmsi ?: $shipment->vessel_mmsi,
                ]);
                if ($shipment->vessel) {
                    $shipment->vessel->update([
                        'imo_number' => $shipment->vessel->imo_number ?: ($imo ? 'IMO'.$imo : null),
                        'mmsi' => $shipment->vessel->mmsi ?: $mmsi,
                    ]);
                }
            } else {
                return [
                    'ok' => false,
                    'status' => 'not_found',
                    'api_calls' => $apiCalls,
                    'remaining_quota' => $this->getLastRateLimitRemaining(),
                    'message' => "Kapal \"{$vesselName}\" tidak ditemukan di VesselAPI. Silakan isi IMO Number 7 digit (contoh: 9553995) secara manual pada Edit Booking atau Master Vessel.",
                ];
            }
        }

        $idType = $imo ? 'imo' : 'mmsi';
        $idValue = $imo ?: $mmsi;

        try {
            $response = $this->client()->get("/vessel/{$idValue}/position", [
                'filter.idType' => $idType,
            ]);
            $apiCalls++;
            $this->captureRateLimit($response);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => 'network_error',
                'api_calls' => $apiCalls,
                'message' => $this->formatNetworkError($e, 'Gagal menghubungi server VesselAPI'),
            ];
        }

        if ($response->status() === 404) {
            return [
                'ok' => false,
                'status' => 'no_recent_ais',
                'api_calls' => $apiCalls,
                'remaining_quota' => $this->getLastRateLimitRemaining(),
                'message' => "VesselAPI belum menerima sinyal AIS terestrial untuk {$shipment->display_vessel_name} (".strtoupper($idType)." {$idValue}) dalam 80 jam terakhir (kemungkinan kapal sedang di tengah laut lepas di luar jangkauan stasiun pantai).",
            ];
        }

        if ($error = $this->mapErrorResponse($response, $apiCalls)) {
            return $error;
        }

        $payload = $response->json();
        $position = is_array($payload['vesselPosition'] ?? null) ? $payload['vesselPosition'] : null;

        if (! $position || ! isset($position['latitude'], $position['longitude'])) {
            return [
                'ok' => false,
                'status' => 'empty_position',
                'api_calls' => $apiCalls,
                'remaining_quota' => $this->getLastRateLimitRemaining(),
                'message' => 'Respons VesselAPI tidak berisi koordinat posisi yang valid.',
            ];
        }

        if (! empty($position['suspected_glitch'])) {
            return [
                'ok' => false,
                'status' => 'suspected_glitch',
                'api_calls' => $apiCalls,
                'remaining_quota' => $this->getLastRateLimitRemaining(),
                'message' => "Sinyal AIS terbaru untuk {$shipment->display_vessel_name} ditandai suspected_glitch oleh VesselAPI sehingga koordinat lama tetap dipertahankan.",
            ];
        }

        $etaData = is_array($payload['vesselEta'] ?? null) ? $payload['vesselEta'] : [];
        $vesselMeta = is_array($payload['vessel'] ?? null) ? $payload['vessel'] : [];

        $appliedCount = $this->applyPositionUpdate(
            position: $position,
            etaData: $etaData,
            vesselMeta: $vesselMeta,
            primaryShipment: $shipment,
        );

        $lat = number_format((float) $position['latitude'], 4);
        $lng = number_format((float) $position['longitude'], 4);
        $sog = isset($position['sog']) ? number_format((float) $position['sog'], 1).' kn' : '-';
        $cog = isset($position['cog']) ? number_format((float) $position['cog'], 1).'°' : '-';
        $remaining = $this->getLastRateLimitRemaining();
        $quotaHint = $remaining !== null ? " (Sisa kuota VesselAPI: {$remaining} call)" : '';

        return [
            'ok' => true,
            'status' => 'updated',
            'api_calls' => $apiCalls,
            'updated_shipments' => $appliedCount,
            'remaining_quota' => $remaining,
            'position' => $shipment->fresh(['vessel'])->resolvedAisPosition(),
            'message' => "Posisi AIS aktual {$shipment->display_vessel_name} diperbarui: {$lat}°, {$lng}° · {$sog} · Haluan {$cog}.{$quotaHint}",
        ];
    }

    /**
     * Quota-saving batch sync for all active shipments with an IMO number.
     * Uses 1 single VesselAPI call (/v1/vessels/positions) when syncing multiple vessels.
     *
     * @return array<string, mixed>
     */
    public function syncActiveShipments(bool $force = false): array
    {
        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'status' => 'not_configured',
                'api_calls' => 0,
                'message' => 'VESSELAPI_KEY belum diatur di file .env. Daftar gratis di https://vesselapi.com (150 request/bulan) lalu tambahkan VESSELAPI_KEY di .env.',
            ];
        }

        $activeShipments = Shipment::with('vessel')
            ->whereNotIn('status', [Shipment::STATUS_COMPLETED, Shipment::STATUS_CANCELLED])
            ->get();

        $shipmentsByImo = [];
        foreach ($activeShipments as $shipment) {
            $imo = $shipment->effective_imo;
            if ($imo) {
                $shipmentsByImo[$imo][] = $shipment;
            }
        }

        if (empty($shipmentsByImo)) {
            return [
                'ok' => false,
                'status' => 'no_imo_configured',
                'api_calls' => 0,
                'message' => 'Belum ada shipment aktif yang memiliki IMO Number (7 digit). Isi IMO kapal pada Master Vessel atau Edit Booking terlebih dahulu.',
            ];
        }

        // If only 1 unique active vessel has an IMO, use the richer single-vessel endpoint (still 1 API call, 80h horizon + AIS ETA)
        if (count($shipmentsByImo) === 1) {
            $onlyGroup = reset($shipmentsByImo);

            return $this->syncShipment($onlyGroup[0], $force);
        }

        $cooldownMinutes = max(0, (int) config('services.vesselapi.cooldown_minutes', 30));
        $targetImos = [];
        foreach ($shipmentsByImo as $imo => $group) {
            $latestSync = collect($group)->map(fn (Shipment $s) => $s->ais_synced_at)->filter()->max();
            if ($force || $cooldownMinutes === 0 || ! $latestSync || $latestSync->diffInMinutes(now()) >= $cooldownMinutes) {
                $targetImos[] = $imo;
            }
        }

        if (empty($targetImos)) {
            return [
                'ok' => true,
                'status' => 'cached',
                'api_calls' => 0,
                'tracked_vessels' => count($shipmentsByImo),
                'updated_vessels' => 0,
                'updated_shipments' => 0,
                'remaining_quota' => $this->getLastRateLimitRemaining(),
                'message' => 'Seluruh kapal aktif sudah disinkronkan dalam '.$cooldownMinutes.' menit terakhir (hemat kuota free tier).',
            ];
        }

        // Chunk by 50 IDs per batch request (typically just 1 call for entire active fleet)
        $apiCalls = 0;
        $latestByImo = [];
        $timeFrom = now()->subHours(2)->utc()->format('Y-m-d\TH:i:s\Z');
        $timeTo = now()->utc()->format('Y-m-d\TH:i:s\Z');

        foreach (array_chunk($targetImos, 50) as $chunk) {
            try {
                $response = $this->client()->get('/vessels/positions', [
                    'filter.ids' => implode(',', $chunk),
                    'filter.idType' => 'imo',
                    'time.from' => $timeFrom,
                    'time.to' => $timeTo,
                    'pagination.limit' => 50,
                ]);
                $apiCalls++;
                $this->captureRateLimit($response);
            } catch (Throwable $e) {
                return [
                    'ok' => false,
                    'status' => 'network_error',
                    'api_calls' => $apiCalls,
                    'message' => $this->formatNetworkError($e, 'Gagal menghubungi VesselAPI batch endpoint'),
                ];
            }

            if ($error = $this->mapErrorResponse($response, $apiCalls)) {
                return $error;
            }

            $positions = $response->json('vesselPositions');
            if (! is_array($positions)) {
                continue;
            }

            foreach ($positions as $pos) {
                if (! is_array($pos) || ! empty($pos['suspected_glitch'])) {
                    continue;
                }
                if (! isset($pos['latitude'], $pos['longitude'])) {
                    continue;
                }
                $imoKey = Vessel::normalizeImo(isset($pos['imo']) ? (string) $pos['imo'] : null);
                if (! $imoKey) {
                    continue;
                }

                $posTime = isset($pos['timestamp']) ? Carbon::parse($pos['timestamp']) : now();
                if (! isset($latestByImo[$imoKey]) || $posTime->greaterThan($latestByImo[$imoKey]['_parsed_at'])) {
                    $pos['_parsed_at'] = $posTime;
                    $latestByImo[$imoKey] = $pos;
                }
            }
        }

        $updatedVessels = 0;
        $updatedShipments = 0;
        foreach ($latestByImo as $imoKey => $pos) {
            unset($pos['_parsed_at']);
            $primary = $shipmentsByImo[$imoKey][0] ?? null;
            $updatedShipments += $this->applyPositionUpdate($pos, [], [], $primary);
            $updatedVessels++;
        }

        $missingImos = array_values(array_diff($targetImos, array_keys($latestByImo)));
        $remaining = $this->getLastRateLimitRemaining();
        $quotaHint = $remaining !== null ? " Sisa kuota: {$remaining} call." : '';

        $message = $updatedVessels > 0
            ? "Batch Sync AIS selesai ({$apiCalls} API call): {$updatedVessels} dari ".count($targetImos)." kapal ({$updatedShipments} shipment) berhasil diperbarui.{$quotaHint}"
            : "Batch Sync AIS selesai ({$apiCalls} API call): belum ada sinyal AIS terestrial dalam 2 jam terakhir untuk ".count($targetImos)." kapal aktif. Klik Sync AIS pada kapal spesifik untuk pencarian 80 jam terakhir.{$quotaHint}";

        if ($updatedVessels > 0 && ! empty($missingImos)) {
            $message .= ' ('.count($missingImos).' kapal lainnya belum terdeteksi dalam 2 jam terakhir — gunakan Sync AIS per kapal untuk pencarian 80 jam).';
        }

        return [
            'ok' => true,
            'status' => $updatedVessels > 0 ? 'updated' : 'no_recent_ais',
            'api_calls' => $apiCalls,
            'tracked_vessels' => count($targetImos),
            'updated_vessels' => $updatedVessels,
            'updated_shipments' => $updatedShipments,
            'missing_imos' => $missingImos,
            'remaining_quota' => $remaining,
            'message' => $message,
        ];
    }

    /**
     * Search VesselAPI registry by vessel name to resolve IMO/MMSI.
     *
     * @return array<string, mixed>
     */
    protected function searchVesselByName(string $vesselName): array
    {
        $cleanName = preg_replace('/^(MV|M\/V|MS|MT)\s+/i', '', trim($vesselName)) ?? trim($vesselName);

        try {
            $response = $this->client()->get('/search/vessels', [
                'filter.name' => $cleanName,
                'pagination.limit' => 5,
            ]);
            $this->captureRateLimit($response);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => 'network_error',
                'message' => $this->formatNetworkError($e, 'Gagal mencari kapal di VesselAPI'),
            ];
        }

        if ($error = $this->mapErrorResponse($response, 1)) {
            return $error;
        }

        $vessels = $response->json('vessels');
        if (! is_array($vessels) || empty($vessels)) {
            return ['ok' => true, 'imo' => null, 'mmsi' => null];
        }

        // Prefer exact name match, otherwise take the first record that has an IMO or MMSI
        $normalizedTarget = strtoupper($cleanName);
        $best = null;
        foreach ($vessels as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }
            $candName = strtoupper(trim((string) ($candidate['name'] ?? '')));
            if ($candName === $normalizedTarget) {
                $best = $candidate;
                break;
            }
            if ($best === null && (! empty($candidate['imo']) || ! empty($candidate['mmsi']))) {
                $best = $candidate;
            }
        }

        return [
            'ok' => true,
            'imo' => Vessel::normalizeImo(isset($best['imo']) ? (string) $best['imo'] : null),
            'mmsi' => Vessel::normalizeMmsi(isset($best['mmsi']) ? (string) $best['mmsi'] : null),
        ];
    }

    /**
     * Persist decoded AIS position onto the Vessel master record and all active Shipments carrying that vessel.
     *
     * @param  array<string, mixed>  $position
     * @param  array<string, mixed>  $etaData
     * @param  array<string, mixed>  $vesselMeta
     */
    protected function applyPositionUpdate(
        array $position,
        array $etaData = [],
        array $vesselMeta = [],
        ?Shipment $primaryShipment = null,
    ): int {
        $lat = round((float) $position['latitude'], 6);
        $lng = round((float) $position['longitude'], 6);
        $cog = isset($position['cog']) && is_numeric($position['cog']) ? round((float) $position['cog'], 1) : null;
        $sog = isset($position['sog']) && is_numeric($position['sog']) ? round((float) $position['sog'], 1) : null;
        $heading = isset($position['heading']) && is_numeric($position['heading']) && (int) $position['heading'] <= 360
            ? (int) $position['heading']
            : null;
        $navStatus = isset($position['nav_status']) && is_numeric($position['nav_status']) ? (int) $position['nav_status'] : null;
        $positionAt = ! empty($position['timestamp']) ? Carbon::parse($position['timestamp']) : now();
        $syncedAt = now();

        $imo = Vessel::normalizeImo(isset($position['imo']) ? (string) $position['imo'] : (isset($vesselMeta['imo']) ? (string) $vesselMeta['imo'] : null));
        $mmsi = Vessel::normalizeMmsi(isset($position['mmsi']) ? (string) $position['mmsi'] : (isset($vesselMeta['mmsi']) ? (string) $vesselMeta['mmsi'] : null));

        $aisDestination = trim((string) ($etaData['destination'] ?? $etaData['destination_port'] ?? '')) ?: null;
        $aisEta = ! empty($etaData['eta']) ? Carbon::parse($etaData['eta']) : null;

        // 1. Update matching Master Vessel(s)
        $vesselIds = [];
        if ($primaryShipment?->vessel_id) {
            $vesselIds[] = $primaryShipment->vessel_id;
        }
        if ($imo) {
            $matchedVessels = Vessel::whereIn('imo_number', [$imo, 'IMO'.$imo])->pluck('id')->all();
            $vesselIds = array_values(array_unique(array_merge($vesselIds, $matchedVessels)));
        }
        if (! empty($vesselIds)) {
            $vesselPayload = [
                'last_lat' => $lat,
                'last_lng' => $lng,
                'last_cog' => $cog,
                'last_sog' => $sog,
                'last_heading' => $heading,
                'last_nav_status' => $navStatus,
                'last_position_at' => $positionAt,
                'ais_synced_at' => $syncedAt,
                'ais_source' => 'vesselapi',
            ];
            if ($mmsi) {
                $vesselPayload['mmsi'] = $mmsi;
            }
            if ($aisDestination !== null) {
                $vesselPayload['ais_destination'] = $aisDestination;
            }
            if ($aisEta !== null) {
                $vesselPayload['ais_eta'] = $aisEta;
            }

            Vessel::whereIn('id', $vesselIds)->update($vesselPayload);
        }

        // 2. Update all active Shipments sharing this vessel/IMO
        $shipmentQuery = Shipment::whereNotIn('status', [Shipment::STATUS_COMPLETED, Shipment::STATUS_CANCELLED])
            ->where(function ($q) use ($primaryShipment, $vesselIds, $imo, $mmsi) {
                if ($primaryShipment) {
                    $q->orWhere('id', $primaryShipment->id);
                }
                if (! empty($vesselIds)) {
                    $q->orWhereIn('vessel_id', $vesselIds);
                }
                if ($imo) {
                    $q->orWhereIn('vessel_imo', [$imo, 'IMO'.$imo]);
                }
                if ($mmsi) {
                    $q->orWhere('vessel_mmsi', $mmsi);
                }
            });

        $targets = $shipmentQuery->get();
        $updatedCount = 0;

        foreach ($targets as $target) {
            $coordsChanged = $target->ais_lat === null
                || $target->ais_lng === null
                || abs((float) $target->ais_lat - $lat) > 0.005
                || abs((float) $target->ais_lng - $lng) > 0.005;

            $updateData = [
                'ais_lat' => $lat,
                'ais_lng' => $lng,
                'ais_cog' => $cog,
                'ais_sog' => $sog,
                'ais_heading' => $heading,
                'ais_nav_status' => $navStatus,
                'ais_position_at' => $positionAt,
                'ais_synced_at' => $syncedAt,
                'ais_source' => 'vesselapi',
            ];
            if ($imo && ! $target->vessel_imo) {
                $updateData['vessel_imo'] = 'IMO'.$imo;
            }
            if ($mmsi) {
                $updateData['vessel_mmsi'] = $mmsi;
            }
            if ($aisDestination !== null) {
                $updateData['ais_destination'] = $aisDestination;
            }
            if ($aisEta !== null) {
                $updateData['ais_eta'] = $aisEta;
            }

            $target->update($updateData);
            $updatedCount++;

            if ($coordsChanged) {
                $desc = sprintf(
                    'Koordinat AIS aktual: %s°, %s° | Kecepatan: %s | Haluan (COG): %s%s.',
                    number_format($lat, 4),
                    number_format($lng, 4),
                    $sog !== null ? number_format($sog, 1).' kn' : '-',
                    $cog !== null ? number_format($cog, 1).'°' : '-',
                    $aisDestination ? " | Destinasi AIS: {$aisDestination}" : '',
                );

                $this->logger->log(
                    shipment: $target,
                    eventType: 'ais_synced',
                    title: 'Update Posisi AIS Aktual (VesselAPI)',
                    description: $desc,
                    fromStatus: $target->status,
                    toStatus: $target->status,
                    location: number_format($lat, 4).', '.number_format($lng, 4),
                    source: 'vesselapi',
                    actorName: 'VesselAPI AIS',
                    metadata: [
                        'imo' => $imo,
                        'mmsi' => $mmsi,
                        'lat' => $lat,
                        'lng' => $lng,
                        'sog' => $sog,
                        'cog' => $cog,
                        'ais_destination' => $aisDestination,
                        'ais_position_at' => $positionAt->toIso8601String(),
                    ],
                );
            }
        }

        return $updatedCount;
    }

    protected function client()
    {
        $request = Http::baseUrl((string) config('services.vesselapi.base_url', 'https://api.vesselapi.com/v1'))
            ->withToken((string) config('services.vesselapi.key'))
            ->acceptJson()
            ->timeout((int) config('services.vesselapi.timeout', 15));

        $caBundle = trim((string) config('services.vesselapi.ca_bundle', ''));
        $localCert = storage_path('certs/cacert.pem');
        $verifySsl = (bool) config('services.vesselapi.verify_ssl', true);

        if ($caBundle !== '' && is_file($caBundle)) {
            $request = $request->withOptions(['verify' => $caBundle]);
        } elseif (! $verifySsl) {
            $request = $request->withoutVerifying();
        } elseif (is_file($localCert)) {
            $request = $request->withOptions(['verify' => $localCert]);
        }

        return $request;
    }

    protected function formatNetworkError(Throwable $e, string $prefix): string
    {
        $raw = $e->getMessage();

        if (str_contains($raw, 'cURL error 60')) {
            return "{$prefix}: Sertifikat SSL CA lokal PHP belum terkonfigurasi (cURL error 60). Unduh cacert.pem lalu atur curl.cainfo di php.ini / VESSELAPI_CA_BUNDLE di .env, atau set VESSELAPI_VERIFY_SSL=false khusus pengujian lokal.";
        }

        return "{$prefix}: {$raw}";
    }

    protected function captureRateLimit(Response $response): void
    {
        $remaining = $response->header('X-RateLimit-Remaining');
        if ($remaining !== '') {
            Cache::put(self::RATE_LIMIT_CACHE_KEY, $remaining, now()->addDays(31));
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function mapErrorResponse(Response $response, int $apiCalls): ?array
    {
        if ($response->successful()) {
            return null;
        }

        $status = $response->status();
        $remaining = $this->getLastRateLimitRemaining();

        if ($status === 401 || $status === 403) {
            return [
                'ok' => false,
                'status' => 'unauthorized',
                'api_calls' => $apiCalls,
                'message' => 'VESSELAPI_KEY tidak valid atau ditolak oleh VesselAPI (HTTP '.$status.'). Periksa kembali API key di file .env.',
            ];
        }

        if ($status === 429) {
            return [
                'ok' => false,
                'status' => 'rate_limited',
                'api_calls' => $apiCalls,
                'remaining_quota' => $remaining,
                'message' => 'Kuota bulanan VesselAPI Free Tier (150 call/bulan) telah habis atau terkena rate-limit (HTTP 429).',
            ];
        }

        return [
            'ok' => false,
            'status' => 'api_error',
            'api_calls' => $apiCalls,
            'remaining_quota' => $remaining,
            'message' => 'VesselAPI mengembalikan error HTTP '.$status.'. Coba beberapa saat lagi.',
        ];
    }
}
