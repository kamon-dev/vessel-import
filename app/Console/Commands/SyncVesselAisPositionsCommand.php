<?php

namespace App\Console\Commands;

use App\Models\Shipment;
use App\Models\Vessel;
use App\Services\VesselApiService;
use Illuminate\Console\Command;

class SyncVesselAisPositionsCommand extends Command
{
    protected $signature = 'vessels:sync-ais {--imo= : Sinkronkan satu kapal berdasarkan IMO 7 digit} {--force : Abaikan cooldown sinkronisasi}';

    protected $description = 'Tarik posisi AIS aktual kapal aktif dari VesselAPI.com (hemat kuota batch request)';

    public function handle(VesselApiService $vesselApi): int
    {
        $force = (bool) $this->option('force');
        $imoOpt = $this->option('imo');

        if ($imoOpt) {
            $cleanImo = Vessel::normalizeImo((string) $imoOpt);
            if (! $cleanImo) {
                $this->error('Format IMO tidak valid. Masukkan 7 digit nomor IMO (contoh: 9553995).');

                return self::FAILURE;
            }

            $shipment = Shipment::with('vessel')
                ->whereNotIn('status', [Shipment::STATUS_COMPLETED, Shipment::STATUS_CANCELLED])
                ->where(function ($q) use ($cleanImo) {
                    $q->whereIn('vessel_imo', [$cleanImo, 'IMO'.$cleanImo])
                        ->orWhereHas('vessel', fn ($vq) => $vq->whereIn('imo_number', [$cleanImo, 'IMO'.$cleanImo]));
                })
                ->first();

            if (! $shipment) {
                $this->warn("Tidak ditemukan shipment aktif dengan IMO {$cleanImo}.");

                return self::SUCCESS;
            }

            $result = $vesselApi->syncShipment($shipment, $force);
            if ($result['ok']) {
                $this->info($result['message']);

                return self::SUCCESS;
            }

            $this->warn($result['message']);

            return self::FAILURE;
        }

        $result = $vesselApi->syncActiveShipments($force);

        if ($result['ok']) {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        $this->warn($result['message']);

        return self::FAILURE;
    }
}
