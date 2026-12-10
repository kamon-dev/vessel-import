<?php

namespace App\Console\Commands;

use App\Services\ShipmentAutomationService;
use Illuminate\Console\Command;

class SyncShipmentStatusesCommand extends Command
{
    protected $signature = 'shipments:sync-status {--source=scheduler : Trigger source label}';

    protected $description = 'Sinkronisasi otomatis status perjalanan vessel (ETD/ATD/Transit/ETA) dan deteksi alert keterlambatan';

    public function handle(ShipmentAutomationService $automation): int
    {
        $summary = $automation->syncAllActive($this->option('source') ?: 'scheduler');

        $this->info('Sinkronisasi Shipment Vessel selesai:');
        $this->table(
            ['Scanned Active', 'Status Updated', 'New Alerts', 'Resolved Alerts', 'Delayed'],
            [[
                $summary['scanned'],
                $summary['status_updated'],
                $summary['alerts_created'],
                $summary['alerts_resolved'],
                $summary['delayed_shipments'],
            ]],
        );

        return self::SUCCESS;
    }
}
