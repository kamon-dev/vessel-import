<?php

namespace App\Services;

use App\Models\Shipment;
use App\Models\ShipmentAlert;
use App\Models\ShipmentLeg;
use Illuminate\Support\Facades\Log;

class ShipmentAutomationService
{
    public function __construct(
        protected ShipmentLoggerService $logger,
    ) {}

    /**
     * Evaluate all active shipments for automatic status progression and schedule/delay alerts.
     */
    public function syncAllActive(string $source = 'scheduler'): array
    {
        $shipments = Shipment::with(['originPort', 'destinationPort', 'legs.fromPort', 'legs.toPort', 'parts', 'alerts'])
            ->whereNotIn('status', [Shipment::STATUS_COMPLETED, Shipment::STATUS_CANCELLED])
            ->get();

        $summary = [
            'scanned' => $shipments->count(),
            'status_updated' => 0,
            'alerts_created' => 0,
            'alerts_resolved' => 0,
            'delayed_shipments' => 0,
        ];

        foreach ($shipments as $shipment) {
            $result = $this->evaluateShipment($shipment, $source);
            if ($result['status_changed']) {
                $summary['status_updated']++;
            }
            $summary['alerts_created'] += $result['alerts_created'];
            $summary['alerts_resolved'] += $result['alerts_resolved'];
            if ($result['is_delayed']) {
                $summary['delayed_shipments']++;
            }
        }

        return $summary;
    }

    /**
     * Evaluate one shipment: auto-advance status when eligible and run all delay/schedule checks.
     */
    public function evaluateShipment(Shipment $shipment, string $source = 'auto_engine'): array
    {
        $shipment->loadMissing(['originPort', 'destinationPort', 'legs.fromPort', 'legs.toPort', 'parts']);

        $now = now();
        $statusChanged = false;
        $alertsCreated = 0;
        $alertsResolved = 0;

        if (! $shipment->isActive()) {
            // Auto-resolve any open operational alerts if shipment is completed or cancelled
            $resolved = ShipmentAlert::where('shipment_id', $shipment->id)
                ->whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED])
                ->update([
                    'status' => ShipmentAlert::STATUS_RESOLVED,
                    'resolved_at' => $now,
                    'resolution_note' => 'Auto-resolved karena shipment sudah '.$shipment->status_label,
                ]);

            return [
                'status_changed' => false,
                'alerts_created' => 0,
                'alerts_resolved' => $resolved,
                'is_delayed' => false,
            ];
        }

        // 1. AUTO-STATUS PROGRESSION (only when enabled or actual ATD/ATA milestones exist)
        $previousStatus = $shipment->status;
        $computedStatus = $this->computeNextAutoStatus($shipment, $now);

        if ($computedStatus && $computedStatus !== $previousStatus) {
            $shipment->status = $computedStatus;
            $shipment->save();
            $statusChanged = true;

            $location = $this->resolveCurrentLocation($shipment, $computedStatus);
            $this->logger->log(
                shipment: $shipment,
                eventType: 'status_changed',
                title: "Auto-Update Status: {$shipment->status_label}",
                description: sprintf(
                    'Sistem otomatis memperbarui status dari %s ke %s berdasarkan milestone ETD/ATD/ETA/ATA.',
                    Shipment::STATUSES[$previousStatus]['label'] ?? $previousStatus,
                    $shipment->status_label,
                ),
                fromStatus: $previousStatus,
                toStatus: $computedStatus,
                location: $location,
                source: $source,
                actorName: 'System Auto-Tracker',
                metadata: [
                    'etd_origin' => $shipment->etd_origin?->toDateTimeString(),
                    'atd_origin' => $shipment->atd_origin?->toDateTimeString(),
                    'eta_destination' => $shipment->eta_destination?->toDateTimeString(),
                    'ata_destination' => $shipment->ata_destination?->toDateTimeString(),
                ],
            );
        }

        // Sync leg statuses automatically
        $this->syncLegStatuses($shipment, $now);

        // 2. SCHEDULE ANOMALY & DELAY DETECTION
        $activeAlertKeys = [];
        $maxDelayHours = 0;
        $delayReasons = [];

        // Check A: Cut-Off Warning / Missed when parts are not confirmed yet
        if (in_array($shipment->status, [Shipment::STATUS_DRAFT, Shipment::STATUS_BOOKING_CONFIRMED], true)) {
            $cutoff = $shipment->cutoff_cy_at ?? $shipment->cutoff_doc_at;
            if ($cutoff) {
                $hoursToCutoff = (int) round($now->diffInHours($cutoff, false));
                if ($hoursToCutoff < 0) {
                    $overdueHours = abs($hoursToCutoff);
                    $overdueDays = max(1, (int) ceil($overdueHours / 24));
                    $maxDelayHours = max($maxDelayHours, $overdueHours);
                    $delayReasons[] = 'CY/Doc Cut-Off terlewat sebelum part list dikonfirmasi';
                    $key = "shipment:{$shipment->id}:cutoff_missed";
                    $activeAlertKeys[] = $key;
                    if ($this->upsertAlert(
                        $shipment,
                        $key,
                        'cutoff_missed',
                        ShipmentAlert::SEVERITY_CRITICAL,
                        "Cut-Off Terlewat — {$shipment->shipment_code}",
                        "Jadwal Cut-Off ({$cutoff->format('d M Y H:i')}) telah terlewat {$overdueDays} hari, tetapi Part List belum dikonfirmasi.",
                        $overdueHours,
                        $overdueDays,
                        $source,
                    )) {
                        $alertsCreated++;
                    }
                } elseif ($hoursToCutoff <= 48) {
                    $hoursLabel = max(1, $hoursToCutoff);
                    $key = "shipment:{$shipment->id}:cutoff_warning";
                    $activeAlertKeys[] = $key;
                    if ($this->upsertAlert(
                        $shipment,
                        $key,
                        'cutoff_warning',
                        ShipmentAlert::SEVERITY_WARNING,
                        "Cut-Off Mendekat ({$hoursLabel} jam lagi) — {$shipment->shipment_code}",
                        "Batas CY/Doc Cut-Off pada {$cutoff->format('d M Y H:i')} tinggal {$hoursLabel} jam lagi. Segera konfirmasi Part List & dokumen.",
                        0,
                        0,
                        $source,
                    )) {
                        $alertsCreated++;
                    }
                }
            }
        }

        // Check B: ETD Delay (Actual ATD late OR ETD passed while still pre-departure)
        if ($shipment->etd_origin) {
            if ($shipment->atd_origin && $shipment->atd_origin->greaterThan($shipment->etd_origin->copy()->addHours(6))) {
                $delayHours = (int) $shipment->etd_origin->diffInHours($shipment->atd_origin);
                $delayDays = max(1, (int) ceil($delayHours / 24));
                $maxDelayHours = max($maxDelayHours, $delayHours);
                $delayReasons[] = "Keberangkatan (ATD) terlambat +{$delayDays} hari dari ETD";
                $key = "shipment:{$shipment->id}:etd_delay";
                $activeAlertKeys[] = $key;
                if ($this->upsertAlert(
                    $shipment,
                    $key,
                    'etd_delay',
                    $delayDays >= 2 ? ShipmentAlert::SEVERITY_CRITICAL : ShipmentAlert::SEVERITY_WARNING,
                    "Delay Keberangkatan (ETD +{$delayDays}H) — {$shipment->shipment_code}",
                    "Kapal {$shipment->display_vessel_name} berangkat (ATD {$shipment->atd_origin->format('d M Y H:i')}) terlambat dari ETD {$shipment->etd_origin->format('d M Y H:i')}.",
                    $delayHours,
                    $delayDays,
                    $source,
                )) {
                    $alertsCreated++;
                }
            } elseif (
                in_array($shipment->status, [Shipment::STATUS_DRAFT, Shipment::STATUS_BOOKING_CONFIRMED, Shipment::STATUS_PART_CONFIRMED], true)
                && $now->greaterThan($shipment->etd_origin->copy()->addHours(6))
            ) {
                $delayHours = (int) $shipment->etd_origin->diffInHours($now);
                $delayDays = max(1, (int) ceil($delayHours / 24));
                $maxDelayHours = max($maxDelayHours, $delayHours);
                $delayReasons[] = "Belum berangkat (melewati ETD +{$delayDays} hari)";
                $key = "shipment:{$shipment->id}:etd_delay";
                $activeAlertKeys[] = $key;
                if ($this->upsertAlert(
                    $shipment,
                    $key,
                    'etd_delay',
                    ShipmentAlert::SEVERITY_CRITICAL,
                    "Belum Berangkat / ETD Overdue (+{$delayDays}H) — {$shipment->shipment_code}",
                    "ETD ({$shipment->etd_origin->format('d M Y H:i')}) telah terlewati {$delayDays} hari namun status masih {$shipment->status_label} dan ATD belum tercatat.",
                    $delayHours,
                    $delayDays,
                    $source,
                )) {
                    $alertsCreated++;
                }
            }
        }

        // Check C: ETA Delay (Revised ETA > ETA, ATA > ETA, or Now > Effective ETA while not arrived)
        if ($shipment->eta_destination) {
            $comparisonEta = $shipment->ata_destination ?? $shipment->revised_eta_destination;
            $hasArrived = in_array($shipment->status, [
                Shipment::STATUS_ARRIVED_POD,
                Shipment::STATUS_CUSTOMS_CLEARANCE,
                Shipment::STATUS_WAREHOUSE_DELIVERY,
                Shipment::STATUS_COMPLETED,
            ], true);

            if ($comparisonEta && $comparisonEta->greaterThan($shipment->eta_destination->copy()->addHours(6))) {
                $delayHours = (int) $shipment->eta_destination->diffInHours($comparisonEta);
                $delayDays = max(1, (int) ceil($delayHours / 24));
                $maxDelayHours = max($maxDelayHours, $delayHours);
                $label = $shipment->ata_destination ? 'ATA' : 'Revised ETA';
                $delayReasons[] = "{$label} POD terlambat +{$delayDays} hari dari ETA awal";
                $key = "shipment:{$shipment->id}:eta_delay";
                $activeAlertKeys[] = $key;
                if ($this->upsertAlert(
                    $shipment,
                    $key,
                    'eta_delay',
                    $delayDays >= 2 ? ShipmentAlert::SEVERITY_CRITICAL : ShipmentAlert::SEVERITY_WARNING,
                    "Delay Kedatangan POD (+{$delayDays}H) — {$shipment->shipment_code}",
                    "Kapal {$shipment->display_vessel_name} ({$shipment->route_chain}) mengalami keterlambatan {$label} {$comparisonEta->format('d M Y H:i')} vs ETA awal {$shipment->eta_destination->format('d M Y H:i')}.",
                    $delayHours,
                    $delayDays,
                    $source,
                )) {
                    $alertsCreated++;
                }
            } elseif (! $hasArrived && $now->greaterThan($shipment->eta_destination->copy()->addHours(6))) {
                $delayHours = (int) $shipment->eta_destination->diffInHours($now);
                $delayDays = max(1, (int) ceil($delayHours / 24));
                $maxDelayHours = max($maxDelayHours, $delayHours);
                $delayReasons[] = "Melewati ETA POD (+{$delayDays} hari) belum tiba";
                $key = "shipment:{$shipment->id}:eta_delay";
                $activeAlertKeys[] = $key;
                if ($this->upsertAlert(
                    $shipment,
                    $key,
                    'eta_delay',
                    ShipmentAlert::SEVERITY_CRITICAL,
                    "ETA POD Overdue (+{$delayDays}H) — {$shipment->shipment_code}",
                    "ETA tujuan {$shipment->destinationPort?->name} ({$shipment->eta_destination->format('d M Y H:i')}) telah terlewat {$delayDays} hari, kapal belum berstatus tiba (ATA kosong).",
                    $delayHours,
                    $delayDays,
                    $source,
                )) {
                    $alertsCreated++;
                }
            }
        }

        // Check D: Transshipment / Leg Delays
        foreach ($shipment->legs as $leg) {
            if ($leg->eta && $leg->ata && $leg->ata->greaterThan($leg->eta->copy()->addHours(6))) {
                $legDelayHours = (int) $leg->eta->diffInHours($leg->ata);
                $legDelayDays = max(1, (int) ceil($legDelayHours / 24));
                $maxDelayHours = max($maxDelayHours, $legDelayHours);
                $delayReasons[] = "Delay di leg {$leg->fromPort?->code}→{$leg->toPort?->code} (+{$legDelayDays}H)";
                $key = "shipment:{$shipment->id}:leg_delay:{$leg->id}";
                $activeAlertKeys[] = $key;
                if ($this->upsertAlert(
                    $shipment,
                    $key,
                    'transshipment_delay',
                    ShipmentAlert::SEVERITY_WARNING,
                    "Delay Leg {$leg->fromPort?->code}→{$leg->toPort?->code} (+{$legDelayDays}H)",
                    "ATA di {$leg->toPort?->name} ({$leg->ata->format('d M Y H:i')}) terlambat dari ETA ({$leg->eta->format('d M Y H:i')}).",
                    $legDelayHours,
                    $legDelayDays,
                    $source,
                )) {
                    $alertsCreated++;
                }
            }
        }

        // Check E: Free Storage Warehouse Warning / Expired
        if ($shipment->free_storage_end) {
            $remainingDays = $shipment->freeStorageRemainingDays();
            if ($remainingDays !== null && $remainingDays < 0) {
                $expiredDays = abs($remainingDays);
                $maxDelayHours = max($maxDelayHours, $expiredDays * 24);
                $delayReasons[] = "Free Storage Warehouse sudah lewat {$expiredDays} hari (risiko demurrage/storage)";
                $key = "shipment:{$shipment->id}:free_storage_expired";
                $activeAlertKeys[] = $key;
                if ($this->upsertAlert(
                    $shipment,
                    $key,
                    'free_storage_expired',
                    ShipmentAlert::SEVERITY_CRITICAL,
                    "FREE STORAGE EXPIRED (+{$expiredDays}H) — {$shipment->shipment_code}",
                    "Batas Free Storage Warehouse ({$shipment->warehouse_name}) berakhir pada {$shipment->free_storage_end->format('d M Y')} (lewat {$expiredDays} hari). Segera percepat pengeluaran kontainer untuk menghindari biaya storage/demurrage!",
                    $expiredDays * 24,
                    $expiredDays,
                    $source,
                )) {
                    $alertsCreated++;
                }
            } elseif ($remainingDays !== null && $remainingDays <= 2) {
                $key = "shipment:{$shipment->id}:free_storage_warning";
                $activeAlertKeys[] = $key;
                $label = $remainingDays === 0 ? 'Hari Ini' : "{$remainingDays} hari lagi";
                if ($this->upsertAlert(
                    $shipment,
                    $key,
                    'free_storage_warning',
                    ShipmentAlert::SEVERITY_WARNING,
                    "Free Storage Hampir Habis ({$label}) — {$shipment->shipment_code}",
                    "Periode Free Storage Warehouse ({$shipment->warehouse_name}) akan berakhir {$shipment->free_storage_end->format('d M Y')} ({$label}). Pastikan dokumen kepabeanan & trucking siap.",
                    0,
                    0,
                    $source,
                )) {
                    $alertsCreated++;
                }
            }
        }

        // Auto-resolve stale alerts whose condition no longer holds
        $staleAlerts = ShipmentAlert::where('shipment_id', $shipment->id)
            ->whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED])
            ->when(! empty($activeAlertKeys), fn ($q) => $q->whereNotIn('alert_key', $activeAlertKeys))
            ->get();

        foreach ($staleAlerts as $stale) {
            $stale->update([
                'status' => ShipmentAlert::STATUS_RESOLVED,
                'resolved_at' => $now,
                'resolution_note' => 'Kondisi jadwal sudah kembali sesuai / teratasi secara otomatis.',
            ]);
            $alertsResolved++;
        }

        // Update shipment delay flags
        $isDelayed = $maxDelayHours > 0;
        $delayDays = $isDelayed ? max(1, (int) ceil($maxDelayHours / 24)) : 0;

        $wasDelayed = (bool) $shipment->is_delayed;
        $shipment->is_delayed = $isDelayed;
        $shipment->delay_days = $delayDays;
        if ($isDelayed && ! $shipment->delay_reason && ! empty($delayReasons)) {
            $shipment->delay_reason = implode('; ', array_unique($delayReasons));
        } elseif (! $isDelayed) {
            $shipment->delay_reason = null;
        }
        $shipment->save();

        if ($isDelayed && ! $wasDelayed) {
            $this->logger->log(
                shipment: $shipment,
                eventType: 'delay_detected',
                title: "Delay Terdeteksi (+{$delayDays} Hari)",
                description: $shipment->delay_reason,
                fromStatus: $shipment->status,
                toStatus: $shipment->status,
                location: $this->resolveCurrentLocation($shipment, $shipment->status),
                source: $source,
                actorName: 'System Alert Engine',
                metadata: ['delay_days' => $delayDays, 'delay_hours' => $maxDelayHours],
            );
        }

        return [
            'status_changed' => $statusChanged,
            'alerts_created' => $alertsCreated,
            'alerts_resolved' => $alertsResolved,
            'is_delayed' => $isDelayed,
        ];
    }

    protected function computeNextAutoStatus(Shipment $shipment, \Carbon\Carbon $now): ?string
    {
        // Do not downgrade post-arrival manual operational statuses
        if (in_array($shipment->status, [
            Shipment::STATUS_CUSTOMS_CLEARANCE,
            Shipment::STATUS_WAREHOUSE_DELIVERY,
            Shipment::STATUS_COMPLETED,
            Shipment::STATUS_CANCELLED,
        ], true)) {
            return null;
        }

        // If actual ATA at POD is already recorded, shipment has arrived at POD
        if ($shipment->ata_destination && $shipment->ata_destination->lessThanOrEqualTo($now)) {
            return Shipment::STATUS_ARRIVED_POD;
        }

        // Only auto-advance from schedules if auto_status_enabled is true AND shipment has confirmed parts (or already departed)
        $hasStartedVoyage = in_array($shipment->status, [
            Shipment::STATUS_PART_CONFIRMED,
            Shipment::STATUS_DEPARTED,
            Shipment::STATUS_IN_TRANSIT,
            Shipment::STATUS_TRANSSHIPMENT,
        ], true);

        if (! $hasStartedVoyage) {
            // Even if in booking_confirmed, if actual ATD was explicitly entered by user, advance to departed/in_transit
            if ($shipment->atd_origin && $shipment->atd_origin->lessThanOrEqualTo($now)) {
                return $now->diffInHours($shipment->atd_origin) >= 12
                    ? Shipment::STATUS_IN_TRANSIT
                    : Shipment::STATUS_DEPARTED;
            }

            return null;
        }

        if (! $shipment->auto_status_enabled && ! $shipment->atd_origin) {
            return null;
        }

        $effectiveEtd = $shipment->effectiveEtd();
        $effectiveEta = $shipment->effectiveEta();

        if (! $effectiveEtd) {
            return null;
        }

        // If auto tracking is enabled and effective ETA reached without explicit delay override
        if ($shipment->auto_status_enabled && $effectiveEta && $now->greaterThanOrEqualTo($effectiveEta) && ! $shipment->revised_eta_destination) {
            return Shipment::STATUS_ARRIVED_POD;
        }

        // Check multi-leg transshipment window
        $legs = $shipment->legs->sortBy('sequence')->values();
        if ($legs->count() > 1) {
            for ($i = 0; $i < $legs->count() - 1; $i++) {
                $arrivingLeg = $legs[$i];
                $nextLeg = $legs[$i + 1];
                $legEta = $arrivingLeg->ata ?? $arrivingLeg->eta;
                $nextEtd = $nextLeg->atd ?? $nextLeg->etd;

                if ($legEta && $nextEtd && $now->between($legEta, $nextEtd)) {
                    return Shipment::STATUS_TRANSSHIPMENT;
                }
            }
        }

        // Check departure / in transit
        if ($now->greaterThanOrEqualTo($effectiveEtd)) {
            $hoursSinceDepart = $effectiveEtd->diffInHours($now);

            return $hoursSinceDepart >= 12
                ? Shipment::STATUS_IN_TRANSIT
                : Shipment::STATUS_DEPARTED;
        }

        return null;
    }

    protected function syncLegStatuses(Shipment $shipment, \Carbon\Carbon $now): void
    {
        if ($shipment->legs->isEmpty()) {
            return;
        }

        foreach ($shipment->legs as $leg) {
            $newStatus = $leg->status;

            if ($leg->ata) {
                $newStatus = ShipmentLeg::STATUS_ARRIVED;
            } elseif ($leg->atd) {
                $newStatus = ($leg->eta && $now->greaterThan($leg->eta->copy()->addHours(6)))
                    ? ShipmentLeg::STATUS_DELAYED
                    : ShipmentLeg::STATUS_IN_TRANSIT;
            } elseif ($shipment->auto_status_enabled && $shipment->status_step >= 4) {
                if ($leg->eta && $now->greaterThanOrEqualTo($leg->eta) && ! $shipment->is_delayed) {
                    $newStatus = ShipmentLeg::STATUS_ARRIVED;
                } elseif ($leg->etd && $now->greaterThanOrEqualTo($leg->etd)) {
                    $newStatus = ShipmentLeg::STATUS_IN_TRANSIT;
                } else {
                    $newStatus = ShipmentLeg::STATUS_SCHEDULED;
                }
            }

            if ($newStatus !== $leg->status) {
                $leg->status = $newStatus;
                $leg->save();
            }
        }
    }

    protected function upsertAlert(
        Shipment $shipment,
        string $alertKey,
        string $alertType,
        string $severity,
        string $title,
        string $message,
        int $delayHours,
        int $delayDays,
        string $source,
    ): bool {
        $existing = ShipmentAlert::where('alert_key', $alertKey)
            ->whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED])
            ->first();

        if ($existing) {
            $existing->update([
                'severity' => $severity,
                'title' => $title,
                'message' => $message,
                'delay_hours' => $delayHours,
                'delay_days' => $delayDays,
            ]);

            return false;
        }

        $alert = ShipmentAlert::create([
            'shipment_id' => $shipment->id,
            'alert_key' => $alertKey,
            'alert_type' => $alertType,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'delay_hours' => $delayHours,
            'delay_days' => $delayDays,
            'status' => ShipmentAlert::STATUS_UNREAD,
            'triggered_at' => now(),
        ]);

        Log::warning("[VessTrack Alert] [{$severity}] {$title}: {$message}", [
            'shipment_code' => $shipment->shipment_code,
            'alert_id' => $alert->id,
            'source' => $source,
        ]);

        return true;
    }

    protected function resolveCurrentLocation(Shipment $shipment, string $status): string
    {
        return match ($status) {
            Shipment::STATUS_DRAFT,
            Shipment::STATUS_BOOKING_CONFIRMED,
            Shipment::STATUS_PART_CONFIRMED,
            Shipment::STATUS_DEPARTED => $shipment->originPort?->name ?? 'Origin Port',
            Shipment::STATUS_TRANSSHIPMENT => $shipment->legs->first()?->toPort?->name ?? 'Transshipment Hub',
            Shipment::STATUS_IN_TRANSIT => 'At Sea ('.$shipment->route_chain.')',
            Shipment::STATUS_ARRIVED_POD,
            Shipment::STATUS_CUSTOMS_CLEARANCE => $shipment->destinationPort?->name ?? 'Destination Port',
            Shipment::STATUS_WAREHOUSE_DELIVERY,
            Shipment::STATUS_COMPLETED => $shipment->warehouse_name ?: ($shipment->destinationPort?->name ?? 'Warehouse'),
            default => $shipment->originPort?->name ?? 'N/A',
        };
    }
}
