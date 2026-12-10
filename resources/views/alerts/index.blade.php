@extends('layouts.app')

@section('title', 'Notifikasi & Delay Alerts')
@section('breadcrumb', 'Notifikasi & Delay Alerts')

@section('content')
<div class="page-header">
    <div>
        <h1>Tahap 6: Pusat Notifikasi &amp; Alert Ketidaksesuaian Jadwal</h1>
        <p class="page-subtitle">Deteksi otomatis delay ETD/ETA, transshipment terlambat, CY/Doc cut-off mendekat/lewat, serta free storage hampir habis atau expired.</p>
    </div>
    <div class="header-actions">
        <form action="{{ route('alerts.scan') }}" method="POST" style="margin:0;">
            @csrf
            <button type="submit" class="btn btn-primary" id="scanAlertsBtn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/></svg>
                <span>Scan Jadwal &amp; Deteksi Delay Sekarang</span>
            </button>
        </form>
    </div>
</div>

<section class="kpi-grid">
    <div class="kpi-card">
        <span class="kpi-label">Alert Belum Dibaca</span>
        <span class="kpi-value {{ $counts['unread'] > 0 ? 'danger' : 'success' }}">{{ $counts['unread'] }}</span>
        <span class="kpi-meta">Memerlukan verifikasi operator</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Critical Aktif</span>
        <span class="kpi-value {{ $counts['critical'] > 0 ? 'danger' : 'success' }}">{{ $counts['critical'] }}</span>
        <span class="kpi-meta">Delay berat / free storage expired</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Acknowledged</span>
        <span class="kpi-value amber">{{ $counts['acknowledged'] }}</span>
        <span class="kpi-meta">Sudah diketahui, dalam pemantauan</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Resolved</span>
        <span class="kpi-value success">{{ $counts['resolved'] }}</span>
        <span class="kpi-meta">Sudah selesai / kembali normal</span>
    </div>
</section>

<div class="filter-bar">
    <div class="filter-pills">
        @php $st = request('status', 'open'); @endphp
        <a href="{{ route('alerts.index', ['status' => 'open']) }}" class="filter-pill {{ $st === 'open' ? 'active' : '' }}">Aktif ({{ $counts['unread'] + $counts['acknowledged'] }})</a>
        <a href="{{ route('alerts.index', ['status' => 'unread']) }}" class="filter-pill {{ $st === 'unread' ? 'active' : '' }}">Belum Dibaca ({{ $counts['unread'] }})</a>
        <a href="{{ route('alerts.index', ['status' => 'acknowledged']) }}" class="filter-pill {{ $st === 'acknowledged' ? 'active' : '' }}">Acknowledged ({{ $counts['acknowledged'] }})</a>
        <a href="{{ route('alerts.index', ['status' => 'resolved']) }}" class="filter-pill {{ $st === 'resolved' ? 'active' : '' }}">Resolved ({{ $counts['resolved'] }})</a>
    </div>

    <form action="{{ route('alerts.index') }}" method="GET" style="display:flex; gap:8px;">
        <input type="hidden" name="status" value="{{ $st }}">
        <select name="severity" class="form-select" style="width:155px; padding:7px 10px;" onchange="this.form.submit()">
            <option value="">Semua Severity</option>
            <option value="critical" {{ request('severity') === 'critical' ? 'selected' : '' }}>Critical</option>
            <option value="warning" {{ request('severity') === 'warning' ? 'selected' : '' }}>Warning</option>
        </select>
        <select name="type" class="form-select" style="width:200px; padding:7px 10px;" onchange="this.form.submit()">
            <option value="">Semua Jenis Alert</option>
            <option value="etd_delay" {{ request('type') === 'etd_delay' ? 'selected' : '' }}>ETD Delay</option>
            <option value="eta_delay" {{ request('type') === 'eta_delay' ? 'selected' : '' }}>ETA Delay</option>
            <option value="cutoff_warning" {{ request('type') === 'cutoff_warning' ? 'selected' : '' }}>Cut-Off Mendekat</option>
            <option value="cutoff_missed" {{ request('type') === 'cutoff_missed' ? 'selected' : '' }}>Cut-Off Terlewat</option>
            <option value="free_storage_warning" {{ request('type') === 'free_storage_warning' ? 'selected' : '' }}>Free Storage Warning</option>
            <option value="free_storage_expired" {{ request('type') === 'free_storage_expired' ? 'selected' : '' }}>Free Storage Expired</option>
        </select>
    </form>
</div>

<div class="stack-20">
    @forelse($alerts as $alert)
        <article class="alert-card {{ $alert->status === 'resolved' ? '' : $alert->severity }}">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <span class="badge {{ $alert->severity === 'critical' ? 'badge-danger' : 'badge-amber' }}">
                        {{ strtoupper($alert->severity) }} · {{ $alert->type_label }}
                    </span>
                    <span class="badge {{ $alert->status === 'resolved' ? 'badge-success' : ($alert->status === 'acknowledged' ? 'badge-neutral' : 'badge-danger') }}">
                        {{ strtoupper($alert->status) }}
                    </span>
                    @if($alert->delay_days > 0)
                        <span class="badge badge-danger mono">+{{ $alert->delay_days }} HARI</span>
                    @endif
                    @if($alert->shipment)
                        <a href="{{ route('shipments.show', $alert->shipment) }}" class="mono" style="font-weight:700; font-size:13px;">
                            {{ $alert->shipment->shipment_code }} ({{ $alert->shipment->display_vessel_name }})
                        </a>
                    @endif
                </div>
                <span class="mono" style="font-size:12px; color:var(--ink-muted);">{{ $alert->triggered_at?->format('d M Y H:i') }}</span>
            </div>

            <div style="font-size:14.5px; font-weight:700; color:var(--ink-primary); margin-top:2px;">{{ $alert->title }}</div>
            <p style="margin:0; font-size:13px; color:var(--ink-secondary);">{{ $alert->message }}</p>

            @if($alert->status !== 'resolved')
                <div style="display:flex; align-items:center; gap:8px; margin-top:8px; flex-wrap:wrap;">
                    @if($alert->shipment)
                        <a href="{{ route('shipments.show', [$alert->shipment, 'tab' => 'status']) }}" class="btn btn-secondary btn-sm">Update Jadwal Shipment</a>
                    @endif
                    @if($alert->status === 'unread')
                        <form action="{{ route('alerts.acknowledge', $alert) }}" method="POST" style="margin:0;">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-sm">Acknowledge</button>
                        </form>
                    @endif
                    <form action="{{ route('alerts.resolve', $alert) }}" method="POST" style="margin:0; display:flex; gap:6px; flex:1; max-width:440px;">
                        @csrf
                        <input type="text" name="resolution_note" class="form-control" style="padding:5px 10px; font-size:12px;" placeholder="Catatan tindak lanjut...">
                        <button type="submit" class="btn btn-success btn-sm">Resolve</button>
                    </form>
                </div>
            @else
                <div style="font-size:12px; color:#047857; margin-top:4px;">
                    ✓ Selesai {{ $alert->resolved_at?->format('d M Y H:i') }} — {{ $alert->resolution_note }}
                </div>
            @endif
        </article>
    @empty
        <section class="card">
            <div class="empty-state">
                <h3>Tidak Ada Alert pada Filter Ini</h3>
                <p>Semua jadwal vessel, cut-off, dan free storage berada dalam batas normal.</p>
            </div>
        </section>
    @endforelse

    @if($alerts->hasPages())
        <div class="card">
            <div class="pagination-bar">
                <span style="font-size:12.5px; color:var(--ink-muted);">Total {{ $alerts->total() }} alert</span>
                {{ $alerts->links() }}
            </div>
        </div>
    @endif
</div>
@endsection
