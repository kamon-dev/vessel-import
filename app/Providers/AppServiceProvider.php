<?php

namespace App\Providers;

use App\Models\ShipmentAlert;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        View::composer('layouts.app', function ($view) {
            $unreadCount = 0;
            $recentAlerts = collect();

            if (Schema::hasTable('shipment_alerts')) {
                $unreadCount = ShipmentAlert::where('status', ShipmentAlert::STATUS_UNREAD)->count();
                $recentAlerts = ShipmentAlert::with('shipment')
                    ->whereIn('status', [ShipmentAlert::STATUS_UNREAD, ShipmentAlert::STATUS_ACKNOWLEDGED])
                    ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END")
                    ->orderByDesc('triggered_at')
                    ->limit(5)
                    ->get();
            }

            $view->with([
                'navUnreadAlertsCount' => $unreadCount,
                'navRecentAlerts' => $recentAlerts,
            ]);
        });
    }
}
