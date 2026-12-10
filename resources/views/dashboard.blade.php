@extends('layouts.app')

@section('title', 'Dashboard Operasional')
@section('breadcrumb', 'Dashboard')

@section('content')
<div class="page-header">
    <div>
        <h1>Vessel Import Control Center</h1>
        <p class="page-subtitle">Pantau jadwal kapal import material/part number dari draft booking hingga penerimaan gudang.</p>
    </div>
    <div class="header-actions">
        <a href="{{ route('monitoring.display') }}" class="btn btn-secondary" id="dash-open-monitoring">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
            <span>Buka Display Monitoring</span>
        </a>
        <a href="{{ route('shipments.create') }}" class="btn btn-primary" id="dash-create-draft">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
            <span>Buat Draft Booking</span>
        </a>
    </div>
</div>

<!-- KPI Summary Strip -->
<section class="kpi-grid" aria-label="Ringkasan KPI">
    <div class="kpi-card">
        <span class="kpi-label">Shipment Aktif</span>
        <span class="kpi-value">{{ $stats['active_total'] }}</span>
        <span class="kpi-meta">{{ $stats['pre_departure'] }} pra-keberangkatan · {{ $stats['completed_total'] }} selesai</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Berlayar / Transit</span>
        <span class="kpi-value ocean">{{ $stats['in_transit'] }}</span>
        <span class="kpi-meta">Sedang di laut atau transshipment</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Tiba POD / Clearance</span>
        <span class="kpi-value success">{{ $stats['at_port_clearance'] }}</span>
        <span class="kpi-meta">Di pelabuhan tujuan &amp; proses keluar</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Terdeteksi Delay</span>
        <span class="kpi-value {{ $stats['delayed'] > 0 ? 'danger' : 'success' }}">{{ $stats['delayed'] }}</span>
        <span class="kpi-meta">ETD/ETA mundur atau free storage lewat</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Alert Belum Dibaca</span>
        <span class="kpi-value {{ $stats['unread_alerts'] > 0 ? 'amber' : 'success' }}">{{ $stats['unread_alerts'] }}</span>
        <span class="kpi-meta">{{ $stats['critical_alerts'] }} critical aktif perlu tindakan</span>
    </div>
</section>

<div class="stack-20">
    <!-- Full-Width Active Vessel Schedule Table -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Jadwal Vessel Import Aktif</h2>
                <p class="card-subtitle">Diurutkan berdasarkan prioritas delay dan ETA terdekat ke pelabuhan tujuan.</p>
            </div>
            <a href="{{ route('shipments.index') }}" class="btn btn-secondary btn-sm">Lihat Semua ({{ $stats['active_total'] + $stats['completed_total'] }})</a>
        </div>
        <div class="table-wrap">
            <table class="data-table" style="font-size:12.5px;">
                <thead>
                    <tr>
                        <th style="padding:10px 11px;">Shipment &amp; Vessel</th>
                        <th style="padding:10px 11px;">Rute &amp; Progres</th>
                        <th style="padding:10px 11px;">ETD / ETA</th>
                        <th style="padding:10px 11px;">Part</th>
                        <th style="padding:10px 11px;">Free Storage</th>
                        <th style="padding:10px 11px;">Status</th>
                        <th style="padding:10px 11px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($activeShipments as $shipment)
                        @php $fs = $shipment->freeStorageBadge(); @endphp
                        <tr class="{{ $shipment->is_delayed ? 'row-delayed' : '' }}">
                            <td style="padding:10px 11px; white-space:nowrap;">
                                <div style="display:flex; align-items:center; gap:6px;">
                                    <a href="{{ route('shipments.show', $shipment) }}" class="mono" style="font-weight:700; color:var(--ink-primary);">
                                        {{ $shipment->shipment_code }}
                                    </a>
                                    @if($shipment->is_delayed)
                                        <span class="badge badge-danger">DELAY +{{ $shipment->delay_days }}H</span>
                                    @endif
                                </div>
                                <div style="font-weight:600; font-size:12px; margin-top:2px;">{{ $shipment->display_vessel_name }} <span style="color:var(--ink-muted); font-weight:500;">{{ $shipment->voyage_number }}</span></div>
                                <div class="mono" style="font-size:11px; color:var(--ink-muted);">
                                    {{ $shipment->booking_number ?: 'Draft' }} · {{ $shipment->container_count }}x{{ $shipment->container_type }}
                                </div>
                            </td>
                            <td style="padding:10px 11px; min-width:138px;">
                                <div class="mono" style="font-size:11.5px; font-weight:600; white-space:nowrap;">{{ $shipment->route_chain }}</div>
                                <div style="display:flex; align-items:center; gap:6px; margin-top:5px;">
                                    <div class="progress-track">
                                        <div class="progress-fill {{ $shipment->is_delayed ? 'delayed' : ($shipment->voyage_progress >= 100 ? 'success' : '') }}"
                                             style="width:{{ $shipment->voyage_progress }}%;"></div>
                                    </div>
                                    <span class="mono" style="font-size:11px; color:var(--ink-muted);">{{ $shipment->voyage_progress }}%</span>
                                </div>
                            </td>
                            <td class="mono" style="font-size:12px; white-space:nowrap;">
                                <div>
                                    <span style="color:var(--ink-muted);">{{ $shipment->atd_origin ? 'ATD' : 'ETD' }}:</span>
                                    {{ ($shipment->atd_origin ?? $shipment->etd_origin)?->format('d M H:i') ?? 'TBA' }}
                                </div>
                                <div style="margin-top:2px;">
                                    <span style="color:var(--ink-muted);">{{ $shipment->ata_destination ? 'ATA' : ($shipment->revised_eta_destination ? 'REV' : 'ETA') }}:</span>
                                    <strong style="{{ $shipment->revised_eta_destination ? 'color:#b91c1c;' : '' }}">
                                        {{ ($shipment->ata_destination ?? $shipment->revised_eta_destination ?? $shipment->eta_destination)?->format('d M H:i') ?? 'TBA' }}
                                    </strong>
                                </div>
                            </td>
                            <td style="white-space:nowrap;">
                                <div style="font-weight:600; font-size:12.5px;">{{ $shipment->parts->count() }} Item</div>
                                <div style="font-size:11.5px; color:var(--ink-muted);">
                                    {{ $shipment->part_confirmed_at ? 'Terkonfirmasi' : 'Draft / Menunggu' }}
                                </div>
                            </td>
                            <td style="white-space:nowrap;">
                                <span class="badge badge-{{ $fs['tone'] }}">{{ $fs['label'] }}</span>
                                @if($shipment->free_storage_end)
                                    <div class="mono" style="font-size:11px; color:var(--ink-muted); margin-top:2px;">
                                        s/d {{ $shipment->free_storage_end->format('d M Y') }}
                                    </div>
                                @endif
                            </td>
                            <td style="white-space:nowrap;">
                                <span class="badge badge-{{ $shipment->status_tone }}">
                                    <span class="status-dot"></span>
                                    {{ $shipment->status_short }}
                                </span>
                            </td>
                            <td style="white-space:nowrap;">
                                @if($shipment->status === \App\Models\Shipment::STATUS_DRAFT)
                                    <a href="{{ route('shipments.confirm-booking.form', $shipment) }}" class="btn btn-primary btn-sm">Konfirmasi Booking</a>
                                @elseif($shipment->status === \App\Models\Shipment::STATUS_BOOKING_CONFIRMED)
                                    <a href="{{ route('shipments.show', [$shipment, 'tab' => 'parts']) }}" class="btn btn-amber btn-sm">Konfirmasi Part</a>
                                @else
                                    <a href="{{ route('shipments.show', $shipment) }}" class="btn btn-secondary btn-sm">Detail</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <h3>Belum ada shipment aktif</h3>
                                    <p>Mulai dengan membuat Draft Booking shipment container &amp; vessel baru.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid-main-side">
        <!-- Bottom Left: Recent Journey History Logs -->
        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Log Histori Perjalanan Terbaru</h2>
                    <p class="card-subtitle">Rekaman kronologis otomatis maupun manual dari seluruh pergerakan shipment.</p>
                </div>
                <a href="{{ route('logs.index') }}" class="btn btn-secondary btn-sm">Semua Histori</a>
            </div>
            <div class="card-body">
                <div class="timeline">
                    @forelse($recentLogs as $log)
                        @php $eb = $log->event_badge; @endphp
                        <div class="timeline-item">
                            <span class="timeline-dot {{ $eb['tone'] === 'danger' ? 'danger' : ($eb['tone'] === 'success' ? 'success' : ($eb['tone'] === 'amber' ? 'amber' : '')) }}"></span>
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                    @if($log->shipment)
                                        <a href="{{ route('shipments.show', $log->shipment) }}" class="mono" style="font-weight:700; font-size:12.5px;">{{ $log->shipment->shipment_code }}</a>
                                    @endif
                                    <span class="badge badge-{{ $eb['tone'] }}">{{ $eb['label'] }}</span>
                                    <strong style="font-size:13px;">{{ $log->title }}</strong>
                                </div>
                                <span class="mono" style="font-size:11.5px; color:var(--ink-muted);">{{ $log->logged_at?->format('d M Y H:i') }}</span>
                            </div>
                            @if($log->description)
                                <p style="margin:5px 0 0; font-size:12.5px; color:var(--ink-secondary);">{{ $log->description }}</p>
                            @endif
                            <div style="margin-top:6px; font-size:11.5px; color:var(--ink-muted); display:flex; gap:12px; flex-wrap:wrap;">
                                <span>Lokasi: <strong>{{ $log->location ?: '-' }}</strong></span>
                                <span>Oleh: <strong>{{ $log->actor_name }}</strong></span>
                                <span>Sumber: <span class="mono">{{ $log->source }}</span></span>
                            </div>
                        </div>
                    @empty
                        <div class="empty-state">Belum ada log histori tercatat.</div>
                    @endforelse
                </div>
            </div>
        </section>

        <!-- Bottom Right: Priority Alerts & Free Storage Watch -->
        <div class="stack-20">
        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Notifikasi &amp; Delay Alert</h2>
                    <p class="card-subtitle">Anomali jadwal yang memerlukan tindak lanjut segera.</p>
                </div>
                <a href="{{ route('alerts.index') }}" class="btn btn-secondary btn-sm">Kelola</a>
            </div>
            <div class="card-body" style="display:flex; flex-direction:column; gap:10px;">
                @forelse($priorityAlerts as $alert)
                    <div class="alert-card {{ $alert->severity }}">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                            <span class="badge {{ $alert->severity === 'critical' ? 'badge-danger' : 'badge-amber' }}">
                                {{ strtoupper($alert->severity) }} · {{ $alert->type_label }}
                            </span>
                            <span style="font-size:11px; color:var(--ink-muted);">{{ $alert->triggered_at?->diffForHumans() }}</span>
                        </div>
                        <div style="font-size:13px; font-weight:700; color:var(--ink-primary);">{{ $alert->title }}</div>
                        <p style="margin:0; font-size:12px; color:var(--ink-secondary);">{{ $alert->message }}</p>
                        <div style="display:flex; align-items:center; justify-content:space-between; margin-top:4px;">
                            @if($alert->shipment)
                                <a href="{{ route('shipments.show', [$alert->shipment, 'tab' => 'alerts']) }}" style="font-size:12px; font-weight:600;">Buka {{ $alert->shipment->shipment_code }} →</a>
                            @endif
                            @if($alert->status === 'unread')
                                <form action="{{ route('alerts.acknowledge', $alert) }}" method="POST" style="margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-secondary btn-sm">Acknowledge</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="empty-state" style="padding:22px 10px;">
                        <h3>Semua Jadwal Normal</h3>
                        <p style="margin:0;">Tidak ada keterlambatan atau peringatan cut-off/free storage aktif.</p>
                    </div>
                @endforelse
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Pantauan Free Storage Warehouse</h2>
                    <p class="card-subtitle">Batas bebas biaya penumpukan / demurrage kontainer.</p>
                </div>
            </div>
            <div class="card-body" style="display:flex; flex-direction:column; gap:10px;">
                @forelse($freeStorageWatch as $fsItem)
                    @php $badge = $fsItem->freeStorageBadge(); @endphp
                    <a href="{{ route('shipments.show', $fsItem) }}" style="display:flex; align-items:center; justify-content:space-between; gap:10px; padding:10px 12px; border:1px solid var(--border-subtle); border-radius:9px; color:inherit; background:var(--bg-subtle);">
                        <div>
                            <div class="mono" style="font-weight:700; font-size:12.5px;">{{ $fsItem->shipment_code }}</div>
                            <div style="font-size:12px; color:var(--ink-secondary);">{{ $fsItem->warehouse_name ?: 'Warehouse' }}</div>
                            <div class="mono" style="font-size:11px; color:var(--ink-muted);">
                                {{ $fsItem->free_storage_start?->format('d M') }} — {{ $fsItem->free_storage_end?->format('d M Y') }}
                            </div>
                        </div>
                        <span class="badge badge-{{ $badge['tone'] }}">{{ $badge['label'] }}</span>
                    </a>
                @empty
                    <div class="empty-state" style="padding:20px 10px;">Belum ada jadwal free storage aktif.</div>
                @endforelse
            </div>
        </section>
        </div>
    </div>
</div>
@endsection
