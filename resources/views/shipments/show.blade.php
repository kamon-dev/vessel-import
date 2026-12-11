@extends('layouts.app')

@section('title', $shipment->shipment_code . ' — Detail Shipment')
@section('breadcrumb', 'Shipments / ' . $shipment->shipment_code)

@section('content')
@php
    $tab = request('tab', 'overview');
    $fs = $shipment->freeStorageBadge();
    $openAlerts = $shipment->alerts->whereIn('status', ['unread', 'acknowledged']);
    $steps = [
        1 => 'Draft Booking',
        2 => 'Booking Confirmed',
        3 => 'Part List OK',
        4 => 'Departed (ATD)',
        5 => 'In Transit',
        6 => 'Arrived POD',
        7 => 'Customs & WH',
        8 => 'Completed',
    ];
    $curStep = $shipment->status_step;
@endphp

<div class="page-header">
    <div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <h1 class="mono">{{ $shipment->shipment_code }}</h1>
            <span class="badge badge-{{ $shipment->status_tone }}" style="font-size:12.5px; padding:4px 11px;">
                <span class="status-dot"></span>
                {{ $shipment->status_label }}
            </span>
            @if($shipment->is_delayed)
                <span class="badge badge-danger" style="font-size:12.5px; padding:4px 11px;">
                    DELAY +{{ $shipment->delay_days }} HARI
                </span>
            @endif
            @if($shipment->auto_status_enabled && $shipment->isActive())
                <span class="badge badge-ocean">Auto-Status ON</span>
            @endif
        </div>
        <p class="page-subtitle">
            <strong>{{ $shipment->display_vessel_name }}</strong> ({{ $shipment->voyage_number ?: 'Voy TBA' }}) ·
            @if($shipment->effective_imo)
                <span class="mono">IMO {{ $shipment->effective_imo }}</span> ·
            @endif
            {{ $shipment->carrier ?: 'Carrier TBA' }} ·
            <span class="mono">{{ $shipment->route_chain }}</span> ·
            <span class="mono">{{ $shipment->container_summary }}</span> ({{ $shipment->containers->count() ?: $shipment->container_count }} CTRS)
        </p>
    </div>

    <div class="header-actions">
        <a href="{{ route('shipments.confirm-booking.form', $shipment) }}" class="btn {{ $shipment->status === 'draft' ? 'btn-primary' : 'btn-secondary' }}" id="detail-confirm-booking-btn">
            {{ $shipment->status === 'draft' ? 'Tahap 2: Konfirmasi Booking →' : 'Edit Booking & Rute' }}
        </a>
        <form action="{{ route('shipments.auto-sync', $shipment) }}" method="POST" style="margin:0;">
            @csrf
            <button type="submit" class="btn btn-secondary" id="detail-auto-sync-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5M3 21v-5h5"/></svg>
                <span>Evaluasi Auto-Status</span>
            </button>
        </form>
        <a href="{{ route('shipments.index') }}" class="btn btn-ghost">← Daftar</a>
    </div>
</div>

<!-- 8-Stage Workflow Stepper -->
<section class="stepper" aria-label="Tahapan Proses Shipment">
    @foreach($steps as $num => $label)
        @php
            $state = $curStep > $num ? 'done' : ($curStep === $num ? 'current' : '');
        @endphp
        <div class="step-item {{ $state }}">
            <span class="step-num">{{ $state === 'done' ? '✓' : '0'.$num }}</span>
            <span class="step-title">{{ $label }}</span>
        </div>
    @endforeach
</section>

<!-- Active Delay / Alert Banner on Detail -->
@if($openAlerts->isNotEmpty())
    <div class="flash-banner flash-error" style="align-items:flex-start;">
        <div>
            <strong>Perhatian — {{ $openAlerts->count() }} Alert Jadwal Aktif pada Shipment ini:</strong>
            <ul style="margin:5px 0 0 18px; padding:0; font-size:13px;">
                @foreach($openAlerts->take(3) as $oa)
                    <li><strong>[{{ strtoupper($oa->severity) }}]</strong> {{ $oa->title }} — {{ $oa->message }}</li>
                @endforeach
            </ul>
        </div>
        <a href="{{ route('shipments.show', [$shipment, 'tab' => 'alerts']) }}" class="btn btn-danger btn-sm">Kelola Alert</a>
    </div>
@endif

<!-- Navigation Tabs -->
<nav class="tabs" aria-label="Tab Detail Shipment">
    <a href="{{ route('shipments.show', [$shipment, 'tab' => 'overview']) }}" class="tab-link {{ $tab === 'overview' ? 'active' : '' }}" id="tab-overview">
        Ringkasan &amp; Rute
        <span class="tab-count">{{ $shipment->legs->count() }}</span>
    </a>
    <a href="{{ route('shipments.show', [$shipment, 'tab' => 'parts']) }}" class="tab-link {{ $tab === 'parts' ? 'active' : '' }}" id="tab-parts">
        Part List
        <span class="tab-count">{{ $shipment->parts->count() }}</span>
    </a>
    <a href="{{ route('shipments.show', [$shipment, 'tab' => 'status']) }}" class="tab-link {{ $tab === 'status' ? 'active' : '' }}" id="tab-status">
        Update Status &amp; Jadwal
    </a>
    <a href="{{ route('shipments.show', [$shipment, 'tab' => 'logs']) }}" class="tab-link {{ $tab === 'logs' ? 'active' : '' }}" id="tab-logs">
        Histori Perjalanan
        <span class="tab-count">{{ $shipment->logs->count() }}</span>
    </a>
    <a href="{{ route('shipments.show', [$shipment, 'tab' => 'alerts']) }}" class="tab-link {{ $tab === 'alerts' ? 'active' : '' }}" id="tab-alerts">
        Alerts &amp; Delay
        <span class="tab-count" style="{{ $openAlerts->count() > 0 ? 'background:#fee2e2; color:#991b1b;' : '' }}">{{ $openAlerts->count() }}</span>
    </a>
</nav>

{{-- ===================================================================== --}}
{{-- TAB 1: OVERVIEW & MULTI-LEG ROUTE                                     --}}
{{-- ===================================================================== --}}
@if($tab === 'overview')
@php $ais = $shipment->resolvedAisPosition(); @endphp
<div class="stack-20">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Data Booking, Kontainer, Cut-Off &amp; Free Storage Warehouse</h2>
            <span class="badge badge-{{ $fs['tone'] }}">Free Storage: {{ $fs['label'] }}</span>
        </div>
        <div class="card-body">
            <div class="kv-grid">
                <div class="kv-item">
                    <span class="kv-label">Nomor Booking</span>
                    <span class="kv-value mono">{{ $shipment->booking_number ?: 'Belum Dikonfirmasi' }}</span>
                </div>
                <div class="kv-item">
                    <span class="kv-label">Nomor Kontainer</span>
                    <span class="kv-value mono">{{ $shipment->container_numbers_display ?: 'TBA' }}</span>
                </div>
                <div class="kv-item">
                    <span class="kv-label">Nomor B/L</span>
                    <span class="kv-value mono">{{ $shipment->bl_number ?: '-' }}</span>
                </div>
                <div class="kv-item">
                    <span class="kv-label">Spek Kontainer</span>
                    <span class="kv-value mono">{{ $shipment->container_summary }}</span>
                    <span style="font-size:12px; color:var(--ink-secondary);">
                        Total {{ $shipment->containers->count() ?: $shipment->container_count }} Kontainer
                    </span>
                </div>
                <div class="kv-item">
                    <span class="kv-label">Doc Cut-Off (SI/VGM)</span>
                    <span class="kv-value mono">{{ $shipment->cutoff_doc_at?->format('d M Y H:i') ?? 'TBA' }}</span>
                </div>
                <div class="kv-item">
                    <span class="kv-label">CY Cut-Off</span>
                    <span class="kv-value mono">{{ $shipment->cutoff_cy_at?->format('d M Y H:i') ?? 'TBA' }}</span>
                </div>
                <div class="kv-item">
                    <span class="kv-label">Free Storage Warehouse</span>
                    <span class="kv-value">{{ $shipment->warehouse_name ?: '-' }}</span>
                    <span class="mono" style="font-size:12px; color:var(--ink-secondary);">
                        {{ $shipment->free_storage_start?->format('d M Y') ?? 'TBA' }} s/d {{ $shipment->free_storage_end?->format('d M Y') ?? 'TBA' }}
                    </span>
                </div>
                <div class="kv-item">
                    <span class="kv-label">ETD / ATD Origin</span>
                    <span class="kv-value mono">ETD: {{ $shipment->etd_origin?->format('d M Y H:i') ?? 'TBA' }}</span>
                    @if($shipment->atd_origin)
                        <span class="mono" style="font-size:12px; color:#0e7490; font-weight:700;">ATD: {{ $shipment->atd_origin->format('d M Y H:i') }}</span>
                    @endif
                </div>
                <div class="kv-item">
                    <span class="kv-label">ETA / ATA Destination</span>
                    <span class="kv-value mono">ETA: {{ $shipment->eta_destination?->format('d M Y H:i') ?? 'TBA' }}</span>
                    @if($shipment->revised_eta_destination)
                        <span class="mono" style="font-size:12px; color:#b91c1c; font-weight:700;">REV: {{ $shipment->revised_eta_destination->format('d M Y H:i') }}</span>
                    @endif
                    @if($shipment->ata_destination)
                        <span class="mono" style="font-size:12px; color:#047857; font-weight:700;">ATA: {{ $shipment->ata_destination->format('d M Y H:i') }}</span>
                    @endif
                </div>
                <div class="kv-item">
                    <span class="kv-label">Progres Pelayaran</span>
                    <span class="kv-value mono">{{ $shipment->voyage_progress }}%</span>
                    <div class="progress-track" style="margin-top:4px;">
                        <div class="progress-fill {{ $shipment->is_delayed ? 'delayed' : ($shipment->voyage_progress >= 100 ? 'success' : '') }}" style="width:{{ $shipment->voyage_progress }}%;"></div>
                    </div>
                </div>
            </div>

            @if($shipment->notes || $shipment->delay_reason)
                <div style="margin-top:16px; padding-top:14px; border-top:1px solid var(--border-subtle); display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:14px;">
                    @if($shipment->notes)
                        <div>
                            <span class="kv-label">Catatan Shipment</span>
                            <p style="margin:4px 0 0; font-size:13px; color:var(--ink-secondary);">{{ $shipment->notes }}</p>
                        </div>
                    @endif
                    @if($shipment->delay_reason)
                        <div>
                            <span class="kv-label" style="color:#b91c1c;">Alasan / Analisis Delay</span>
                            <p style="margin:4px 0 0; font-size:13px; color:#991b1b; font-weight:600;">{{ $shipment->delay_reason }}</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </section>

    <!-- Live AIS Actual Vessel Position Card (VesselAPI.com) -->
    <section class="card">
        <div class="card-header">
            <div>
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <h2 class="card-title">Posisi Aktual Kapal (Live AIS — VesselAPI.com)</h2>
                    @if($ais)
                        <span class="badge badge-success"><span class="status-dot"></span>LIVE AIS</span>
                    @else
                        <span class="badge badge-neutral">Estimasi Jadwal (Belum Sync AIS)</span>
                    @endif
                    @if(!empty($aisConfig['remaining_quota']))
                        <span class="badge badge-info mono">Sisa Kuota: {{ $aisConfig['remaining_quota'] }} call</span>
                    @endif
                </div>
                <p class="card-subtitle">Tarik koordinat GPS, kecepatan (SOG), arah haluan (COG), dan ETA aktual kapal berdasarkan 7 digit IMO via VesselAPI.com (Free Tier 150 call/bulan).</p>
            </div>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                @if($shipment->vessel_finder_url)
                    <a href="{{ $shipment->vessel_finder_url }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                        Verifikasi di VesselFinder ↗
                    </a>
                @endif
            </div>
        </div>
        <div class="card-body">
            @if($ais)
                <div class="kv-grid" style="margin-bottom:16px;">
                    <div class="kv-item">
                        <span class="kv-label">Koordinat Aktual (GPS AIS)</span>
                        <span class="kv-value mono" style="color:#047857;">{{ number_format($ais['lat'], 5) }}°, {{ number_format($ais['lng'], 5) }}°</span>
                        <span style="font-size:11.5px; color:var(--ink-muted);">IMO {{ $ais['imo'] ?: '-' }}{{ $ais['mmsi'] ? ' · MMSI '.$ais['mmsi'] : '' }}</span>
                    </div>
                    <div class="kv-item">
                        <span class="kv-label">Kecepatan &amp; Haluan (SOG / COG)</span>
                        <span class="kv-value mono">
                            {{ $ais['sog'] !== null ? number_format($ais['sog'], 1).' kn' : '-' }} ·
                            {{ $ais['cog'] !== null ? number_format($ais['cog'], 1).'°' : ($ais['heading'] !== null ? $ais['heading'].'°' : '-') }}
                        </span>
                        <span style="font-size:11.5px; color:var(--ink-muted);">{{ $ais['nav_status_label'] ?: 'Status AIS normal' }}</span>
                    </div>
                    <div class="kv-item">
                        <span class="kv-label">Destinasi &amp; ETA Laporan Kapal (AIS)</span>
                        <span class="kv-value mono">{{ $ais['destination'] ?: '-' }}</span>
                        <span style="font-size:11.5px; color:var(--ink-muted);">ETA AIS: {{ $ais['eta_formatted'] ?: '-' }}</span>
                    </div>
                    <div class="kv-item">
                        <span class="kv-label">Sinyal AIS Terakhir</span>
                        <span class="kv-value mono">{{ $ais['position_at_formatted'] ?: '-' }}</span>
                        <span style="font-size:11.5px; color:var(--ink-muted);">{{ $ais['position_age'] ?: '-' }} ({{ strtoupper($ais['source']) }})</span>
                    </div>
                </div>
            @endif

            <form action="{{ route('shipments.sync-ais', $shipment) }}" method="POST" style="display:flex; align-items:flex-end; gap:10px; flex-wrap:wrap; {{ $ais ? 'padding-top:14px; border-top:1px solid var(--border-subtle);' : '' }}">
                @csrf
                <div class="form-field" style="min-width:220px; flex:0 1 260px;">
                    <label class="form-label" for="inline_vessel_imo">IMO Number Kapal (7 digit)</label>
                    <input type="text" name="vessel_imo" id="inline_vessel_imo" class="form-control mono"
                           value="{{ $shipment->effective_imo }}" placeholder="Contoh: 9553995">
                </div>
                <button type="submit" class="btn btn-primary" id="syncSingleAisBtn">
                    Tarik Posisi AIS Aktual (1 API Call)
                </button>
                @if(empty($aisConfig['configured']))
                    <span class="form-hint" style="color:#b45309; flex:1; min-width:260px;">
                        <strong>VESSELAPI_KEY</strong> belum diisi di file <code class="mono">.env</code>. Daftar gratis di <a href="https://vesselapi.com/" target="_blank" rel="noopener">vesselapi.com</a> (150 call/bulan, tanpa kartu kredit) lalu isi <code class="mono">VESSELAPI_KEY=...</code>.
                    </span>
                @else
                    <span class="form-hint" style="flex:1; min-width:240px;">
                        Menggunakan 1 call endpoint <code class="mono">/v1/vessel/{imo}/position</code> (riwayat 80 jam terakhir + destinasi &amp; ETA AIS).
                    </span>
                @endif
            </form>
        </div>
    </section>

    <!-- Multi-Container & Seal Manifest Table -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Daftar Kontainer &amp; Seal ({{ $shipment->containers->count() ?: $shipment->container_count }} Kontainer · {{ $shipment->container_summary }})</h2>
                <p class="card-subtitle">Rincian masing-masing kontainer dalam satu B/L / shipment ini (mendukung kombinasi tipe campuran seperti 20ft &amp; 40ft).</p>
            </div>
            <a href="{{ route('shipments.confirm-booking.form', $shipment) }}" class="btn btn-secondary btn-sm">
                {{ $shipment->status === 'draft' ? 'Input Nomor Kontainer' : 'Edit Kontainer & Seal' }}
            </a>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:56px;">#</th>
                        <th>Nomor Kontainer</th>
                        <th>Tipe Kontainer</th>
                        <th>ISO / Size Code</th>
                        <th>Nomor Seal</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($shipment->containers as $ctr)
                        <tr>
                            <td class="mono" style="font-weight:700; color:var(--ink-muted);">{{ str_pad((string) $ctr->sequence, 2, '0', STR_PAD_LEFT) }}</td>
                            <td class="mono" style="font-weight:700;">
                                @if($ctr->container_number)
                                    {{ $ctr->container_number }}
                                @else
                                    <span class="badge badge-neutral">TBA (Menunggu Konfirmasi Booking)</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge badge-ocean mono">{{ $ctr->container_type }}</span>
                                <span style="font-size:12px; color:var(--ink-secondary); margin-left:6px;">
                                    {{ \App\Models\Shipment::CONTAINER_TYPES[$ctr->container_type] ?? $ctr->container_type }}
                                </span>
                            </td>
                            <td class="mono">{{ $ctr->size_code ?: '-' }}</td>
                            <td class="mono">{{ $ctr->seal_number ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state" style="padding:20px;">
                                    <p style="margin:0;">Belum ada rincian kontainer individual. Klik <strong>Edit Kontainer &amp; Seal</strong> untuk menambahkan.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <!-- Multi-Leg Route & Per-Leg ETD/ATD/ETA/ATA Tracker -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Rute Perjalanan Multi-Port &amp; Update ETD/ATD/ETA/ATA per Leg</h2>
                <p class="card-subtitle">Jalur pelayaran dari Port Awal → Port Transit/Transshipment → Port Akhir ({{ $shipment->route_chain }}).</p>
            </div>
            <a href="{{ route('shipments.confirm-booking.form', $shipment) }}" class="btn btn-secondary btn-sm">Ubah Struktur Rute</a>
        </div>
        <div class="card-body">
            @forelse($shipment->legs as $leg)
                <form action="{{ route('shipments.legs.update', [$shipment, $leg]) }}" method="POST" class="leg-row">
                    @csrf
                    <div class="leg-row-header">
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span class="badge badge-ocean mono">LEG #{{ $leg->sequence }}</span>
                            <strong>{{ $leg->fromPort?->code }} ({{ $leg->fromPort?->name }}) → {{ $leg->toPort?->code }} ({{ $leg->toPort?->name }})</strong>
                            <span class="badge badge-neutral">{{ strtoupper($leg->leg_type) }}</span>
                        </div>
                        <span class="badge {{ $leg->status === 'arrived' ? 'badge-success' : ($leg->status === 'delayed' ? 'badge-danger' : ($leg->status === 'in_transit' ? 'badge-ocean' : 'badge-neutral')) }}">
                            {{ strtoupper($leg->status) }}
                        </span>
                    </div>
                    <div class="form-grid-3">
                        <div class="form-field">
                            <label class="form-label">Vessel / Feeder</label>
                            <input type="text" name="vessel_name" class="form-control" value="{{ $leg->vessel_name ?: $shipment->display_vessel_name }}">
                        </div>
                        <div class="form-field">
                            <label class="form-label">Voyage</label>
                            <input type="text" name="voyage_number" class="form-control mono" value="{{ $leg->voyage_number ?: $shipment->voyage_number }}">
                        </div>
                        <div class="form-field">
                            <label class="form-label">Status Leg</label>
                            <select name="status" class="form-select">
                                @foreach(['scheduled' => 'Scheduled', 'departed' => 'Departed', 'in_transit' => 'In Transit', 'arrived' => 'Arrived', 'delayed' => 'Delayed'] as $st => $stLabel)
                                    <option value="{{ $st }}" {{ $leg->status === $st ? 'selected' : '' }}>{{ $stLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-field">
                            <label class="form-label">ETD ({{ $leg->fromPort?->code }})</label>
                            <input type="datetime-local" name="etd" class="form-control mono" value="{{ $leg->etd?->format('Y-m-d\TH:i') }}">
                        </div>
                        <div class="form-field">
                            <label class="form-label">ATD Aktual ({{ $leg->fromPort?->code }})</label>
                            <input type="datetime-local" name="atd" class="form-control mono" value="{{ $leg->atd?->format('Y-m-d\TH:i') }}">
                        </div>
                        <div class="form-field">
                            <label class="form-label">ETA ({{ $leg->toPort?->code }})</label>
                            <input type="datetime-local" name="eta" class="form-control mono" value="{{ $leg->eta?->format('Y-m-d\TH:i') }}">
                        </div>
                        <div class="form-field">
                            <label class="form-label">ATA Aktual ({{ $leg->toPort?->code }})</label>
                            <input type="datetime-local" name="ata" class="form-control mono" value="{{ $leg->ata?->format('Y-m-d\TH:i') }}">
                        </div>
                        <div class="form-field" style="grid-column: span 2;">
                            <label class="form-label">Keterangan Leg</label>
                            <div style="display:flex; gap:8px;">
                                <input type="text" name="remarks" class="form-control" value="{{ $leg->remarks }}" placeholder="Catatan sandar / transshipment / delay...">
                                <button type="submit" class="btn btn-primary btn-sm">Simpan Leg</button>
                            </div>
                        </div>
                    </div>
                </form>
            @empty
                <div class="empty-state">
                    <h3>Rute Pelayaran Belum Dikonfirmasi</h3>
                    <p>Lakukan Tahap 2 (Konfirmasi Booking &amp; Auto-Route) untuk menentukan jalur pelayaran dan jadwal ETD/ETA tiap port.</p>
                    <a href="{{ route('shipments.confirm-booking.form', $shipment) }}" class="btn btn-primary" style="margin-top:8px;">Konfirmasi Booking &amp; Auto-Route →</a>
                </div>
            @endforelse
        </div>
    </section>
</div>

{{-- ===================================================================== --}}
{{-- TAB 2: PART LIST MANIFEST & CONFIRMATION (STEP 3)                     --}}
{{-- ===================================================================== --}}
@elseif($tab === 'parts')
<div class="stack-20">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Daftar Part Number / Material pada Shipment Ini</h2>
                <p class="card-subtitle">
                    Total {{ $shipment->parts->count() }} Part Item ·
                    {{ number_format($shipment->parts->sum('quantity'), 0) }} total qty ·
                    {{ number_format($shipment->parts->sum('gross_weight_kg'), 1) }} kg ·
                    {{ number_format($shipment->parts->sum('cbm'), 2) }} CBM
                </p>
            </div>
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                @if($shipment->part_confirmed_at)
                    <span class="badge badge-success">Part List Terkonfirmasi ({{ $shipment->part_confirmed_at->format('d M Y H:i') }})</span>
                @endif
                <form action="{{ route('shipments.parts.confirm', $shipment) }}" method="POST" style="margin:0;">
                    @csrf
                    <button type="submit" class="btn btn-success" id="confirmPartListBtn" {{ $shipment->parts->isEmpty() ? 'disabled' : '' }}>
                        ✓ Konfirmasi Part List Shipment
                    </button>
                </form>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Part Number &amp; Material</th>
                        <th>Supplier / HS Code</th>
                        <th>PO &amp; Invoice</th>
                        <th>Qty</th>
                        <th>Kemasan</th>
                        <th>Berat / CBM</th>
                        <th>Status Part</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($shipment->parts as $sp)
                        <tr>
                            <td>
                                <div class="mono" style="font-weight:700;">{{ $sp->part?->part_number }}</div>
                                <div style="font-size:12.5px; color:var(--ink-secondary);">{{ $sp->part?->part_name }}</div>
                            </td>
                            <td style="font-size:12px;">
                                <div>{{ $sp->part?->supplier_name ?: '-' }}</div>
                                <div class="mono" style="color:var(--ink-muted);">HS: {{ $sp->part?->hs_code ?: '-' }}</div>
                            </td>
                            <td class="mono" style="font-size:12px;">
                                <div><strong>{{ $sp->po_number ?: '-' }}</strong></div>
                                <div style="color:var(--ink-muted);">{{ $sp->invoice_number ?: '-' }}</div>
                            </td>
                            <td class="mono" style="font-weight:700;">
                                {{ number_format($sp->quantity, 0) }} {{ $sp->unit }}
                            </td>
                            <td style="font-size:12.5px;">
                                {{ $sp->package_count }} {{ $sp->package_type }}
                            </td>
                            <td class="mono" style="font-size:12px;">
                                <div>{{ number_format($sp->gross_weight_kg, 1) }} kg</div>
                                <div style="color:var(--ink-muted);">{{ number_format($sp->cbm, 2) }} CBM</div>
                            </td>
                            <td>
                                <span class="badge {{ $sp->confirmation_status === 'received' || $sp->confirmation_status === 'confirmed' ? 'badge-success' : ($sp->confirmation_status === 'loaded' ? 'badge-ocean' : 'badge-amber') }}">
                                    {{ strtoupper($sp->confirmation_status) }}
                                </span>
                            </td>
                            <td>
                                <form action="{{ route('shipments.parts.remove', [$shipment, $sp]) }}" method="POST" style="margin:0;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-ghost btn-sm" style="color:#b91c1c;" onclick="return confirm('Hapus part ini dari shipment?')">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state">
                                    <h3>Belum ada Part Number di shipment ini</h3>
                                    <p>Gunakan form di bawah untuk menambahkan material/part number yang akan ikut kontainer ini.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <!-- Add Part to Shipment Form -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">+ Tambah Part Number ke Shipment</h2>
                <p class="card-subtitle">Pilih dari Master Part Number (<a href="{{ route('master.parts') }}">kelola master part</a>) lalu masukkan PO, Qty, dan kemasan.</p>
            </div>
        </div>
        <form action="{{ route('shipments.parts.add', $shipment) }}" method="POST" class="card-body" id="addPartForm">
            @csrf
            <div class="form-grid-3">
                <div class="form-field" style="grid-column: span 2;">
                    <label class="form-label" for="part_id">Pilih Part Number / Material <span class="req">*</span></label>
                    <select name="part_id" id="part_id" class="form-select" required>
                        <option value="">-- Pilih Part Number --</option>
                        @foreach($masterParts as $mp)
                            <option value="{{ $mp->id }}" data-unit="{{ $mp->unit }}" data-weight="{{ $mp->unit_weight_kg }}">
                                {{ $mp->part_number }} — {{ $mp->part_name }} ({{ $mp->supplier_name }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-field">
                    <label class="form-label" for="po_number">Nomor PO <span class="req">*</span></label>
                    <input type="text" name="po_number" id="po_number" class="form-control mono" required placeholder="PO-IMP-2026-4501">
                </div>

                <div class="form-field">
                    <label class="form-label" for="invoice_number">Nomor Invoice</label>
                    <input type="text" name="invoice_number" id="invoice_number" class="form-control mono" placeholder="INV-2026-0091">
                </div>

                <div class="form-field">
                    <label class="form-label" for="quantity">Quantity <span class="req">*</span></label>
                    <input type="number" step="0.01" min="0.01" name="quantity" id="quantity" class="form-control mono" required value="100">
                </div>

                <div class="form-field">
                    <label class="form-label" for="unit">Satuan (Unit)</label>
                    <input type="text" name="unit" id="unit" class="form-control mono" value="PCS">
                </div>

                <div class="form-field">
                    <label class="form-label" for="package_count">Jumlah Kemasan <span class="req">*</span></label>
                    <input type="number" min="1" name="package_count" id="package_count" class="form-control mono" required value="10">
                </div>

                <div class="form-field">
                    <label class="form-label" for="package_type">Tipe Kemasan <span class="req">*</span></label>
                    <select name="package_type" id="package_type" class="form-select" required>
                        @foreach(['Carton', 'Pallet', 'Wooden Crate', 'Steel Coil', 'Bundle', 'Cable Drum'] as $pkg)
                            <option value="{{ $pkg }}">{{ $pkg }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-field">
                    <label class="form-label" for="gross_weight_kg">Gross Weight (kg)</label>
                    <input type="number" step="0.1" min="0" name="gross_weight_kg" id="gross_weight_kg" class="form-control mono" placeholder="Otomatis jika dikosongkan">
                </div>

                <div class="form-field">
                    <label class="form-label" for="cbm">Volume (CBM)</label>
                    <input type="number" step="0.01" min="0" name="cbm" id="cbm" class="form-control mono" value="4.5">
                </div>

                <div class="form-field" style="grid-column: span 2;">
                    <label class="form-label" for="remarks">Catatan Item</label>
                    <div style="display:flex; gap:10px;">
                        <input type="text" name="remarks" id="remarks" class="form-control" placeholder="Opsional: batch number / spesifikasi khusus">
                        <button type="submit" class="btn btn-primary" id="submitAddPartBtn">+ Tambah Part</button>
                    </div>
                </div>
            </div>
        </form>
    </section>
</div>

{{-- ===================================================================== --}}
{{-- TAB 3: STATUS & SCHEDULE UPDATE (STEP 4)                              --}}
{{-- ===================================================================== --}}
@elseif($tab === 'status')
<div class="grid-main-side">
    <form action="{{ route('shipments.status.update', $shipment) }}" method="POST" class="card" id="updateStatusForm">
        @csrf
        <div class="card-header">
            <div>
                <h2 class="card-title">Tahap 4: Update Status Shipment &amp; Milestone ETD / ATD / ETA / ATA</h2>
                <p class="card-subtitle">Setiap perubahan langsung tercatat ke Histori Perjalanan dan memicu pemeriksaan delay otomatis.</p>
            </div>
        </div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-field">
                    <label class="form-label" for="status">Status Shipment <span class="req">*</span></label>
                    <select name="status" id="status" class="form-select" required>
                        @foreach(\App\Models\Shipment::STATUSES as $key => $meta)
                            <option value="{{ $key }}" {{ $shipment->status === $key ? 'selected' : '' }}>
                                {{ $meta['label'] }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-field">
                    <label class="form-label" for="location">Lokasi / Port Saat Ini</label>
                    <input type="text" name="location" id="location" class="form-control"
                           value="{{ $shipment->destinationPort?->name }}" placeholder="Contoh: Singapore PSA Hub / Tanjung Priok">
                </div>

                <div class="form-field">
                    <label class="form-label" for="atd_origin">ATD Aktual Port Awal ({{ $shipment->originPort?->code }})</label>
                    <input type="datetime-local" name="atd_origin" id="atd_origin" class="form-control mono"
                           value="{{ $shipment->atd_origin?->format('Y-m-d\TH:i') }}">
                    <span class="form-hint">ETD Rencana: {{ $shipment->etd_origin?->format('d M Y H:i') ?? 'TBA' }}</span>
                </div>

                <div class="form-field">
                    <label class="form-label" for="revised_eta_destination">Revised ETA POD ({{ $shipment->destinationPort?->code }})</label>
                    <input type="datetime-local" name="revised_eta_destination" id="revised_eta_destination" class="form-control mono"
                           value="{{ $shipment->revised_eta_destination?->format('Y-m-d\TH:i') }}">
                    <span class="form-hint">ETA Awal: {{ $shipment->eta_destination?->format('d M Y H:i') ?? 'TBA' }} (isi jika ada perubahan jadwal/delay)</span>
                </div>

                <div class="form-field">
                    <label class="form-label" for="ata_destination">ATA Aktual Port Tujuan ({{ $shipment->destinationPort?->code }})</label>
                    <input type="datetime-local" name="ata_destination" id="ata_destination" class="form-control mono"
                           value="{{ $shipment->ata_destination?->format('Y-m-d\TH:i') }}">
                </div>

                <div class="form-field">
                    <label class="form-label" for="actor_name">Diperbarui Oleh</label>
                    <input type="text" name="actor_name" id="actor_name" class="form-control" value="Exim Operator">
                </div>

                <div class="form-field">
                    <label class="form-label" for="free_storage_start">Free Storage Start</label>
                    <input type="date" name="free_storage_start" id="free_storage_start" class="form-control mono"
                           value="{{ $shipment->free_storage_start?->format('Y-m-d') }}">
                </div>

                <div class="form-field">
                    <label class="form-label" for="free_storage_end">Free Storage End</label>
                    <input type="date" name="free_storage_end" id="free_storage_end" class="form-control mono"
                           value="{{ $shipment->free_storage_end?->format('Y-m-d') }}">
                </div>

                <div class="form-field full">
                    <label class="form-label" for="delay_reason">Alasan Delay (jika ada keterlambatan)</label>
                    <input type="text" name="delay_reason" id="delay_reason" class="form-control"
                           value="{{ $shipment->delay_reason }}" placeholder="Contoh: Port congestion di transshipment hub, cuaca buruk, jalur merah bea cukai...">
                </div>

                <div class="form-field full">
                    <label class="form-label" for="remarks">Catatan Update untuk Log Histori</label>
                    <textarea name="remarks" id="remarks" class="form-textarea" placeholder="Detail perkembangan pengiriman yang akan dicatat dalam histori perjalanan..."></textarea>
                </div>

                <div class="form-field full">
                    <label class="form-check">
                        <input type="checkbox" name="auto_status_enabled" value="1" {{ $shipment->auto_status_enabled ? 'checked' : '' }}>
                        <span>Aktifkan Auto-Update Status oleh Scheduler (otomatis bergerak mengikuti ETD/ATD/Transshipment/ETA)</span>
                    </label>
                </div>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px; padding-top:16px; border-top:1px solid var(--border-subtle);">
                <button type="submit" class="btn btn-primary" id="submitStatusUpdateBtn">Simpan Pembaruan Status &amp; Jadwal</button>
            </div>
        </div>
    </form>

    <div class="stack-20">
        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Cara Kerja Auto-Update Status</h2>
            </div>
            <div class="card-body" style="font-size:13px; color:var(--ink-secondary); display:flex; flex-direction:column; gap:10px;">
                <p style="margin:0;">Engine otomatisasi berjalan setiap 15 menit melalui Laravel Scheduler (<code class="mono">shipments:sync-status</code>) maupun saat tombol <strong>Auto-Sync Status</strong> diklik:</p>
                <ul style="margin:0 0 0 18px; padding:0; display:flex; flex-direction:column; gap:6px;">
                    <li><strong>Departed / In Transit:</strong> Otomatis berpindah saat ETD/ATD tercapai (khusus shipment yang Part List-nya sudah dikonfirmasi).</li>
                    <li><strong>Transshipment:</strong> Otomatis terdeteksi saat kapal berada pada jendela transit di hub (mis. Singapore/Port Klang).</li>
                    <li><strong>Arrived POD:</strong> Otomatis terupdate saat ATA terisi atau ETA tiba tanpa delay.</li>
                    <li><strong>Auto Delay Alert:</strong> Jika ETD/ETA mundur, cut-off mendekat/lewat, atau free storage hampir habis/expired, sistem langsung mencatat log &amp; membunyikan alert!</li>
                </ul>
                <form action="{{ route('shipments.auto-sync', $shipment) }}" method="POST" style="margin-top:6px;">
                    @csrf
                    <button type="submit" class="btn btn-secondary" style="width:100%;">Jalankan Evaluasi Auto-Status Sekarang</button>
                </form>
            </div>
        </section>
    </div>
</div>

{{-- ===================================================================== --}}
{{-- TAB 4: JOURNEY HISTORY LOGS (STEP 5)                                  --}}
{{-- ===================================================================== --}}
@elseif($tab === 'logs')
<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Log Histori Perjalanan Shipment ({{ $shipment->logs->count() }} Rekaman)</h2>
            <p class="card-subtitle">Jejak audit kronologis lengkap dari pembuatan draft hingga kondisi terakhir.</p>
        </div>
        <a href="{{ route('logs.index', ['shipment_id' => $shipment->id]) }}" class="btn btn-secondary btn-sm">Buka di Halaman Audit Log</a>
    </div>
    <div class="card-body">
        <div class="timeline">
            @forelse($shipment->logs as $log)
                @php $eb = $log->event_badge; @endphp
                <div class="timeline-item">
                    <span class="timeline-dot {{ $eb['tone'] === 'danger' ? 'danger' : ($eb['tone'] === 'success' ? 'success' : ($eb['tone'] === 'amber' ? 'amber' : '')) }}"></span>
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span class="badge badge-{{ $eb['tone'] }}">{{ $eb['label'] }}</span>
                            <strong style="font-size:13.5px;">{{ $log->title }}</strong>
                            @if($log->from_status && $log->to_status && $log->from_status !== $log->to_status)
                                <span class="mono" style="font-size:11.5px; color:var(--ink-muted);">({{ $log->from_status }} → {{ $log->to_status }})</span>
                            @endif
                        </div>
                        <span class="mono" style="font-size:12px; color:var(--ink-muted);">{{ $log->logged_at?->format('d M Y H:i:s') }}</span>
                    </div>
                    @if($log->description)
                        <p style="margin:6px 0 0; font-size:13px; color:var(--ink-secondary);">{{ $log->description }}</p>
                    @endif
                    <div style="margin-top:7px; font-size:11.5px; color:var(--ink-muted); display:flex; gap:14px; flex-wrap:wrap;">
                        <span>Lokasi: <strong>{{ $log->location ?: '-' }}</strong></span>
                        <span>Aktor: <strong>{{ $log->actor_name }}</strong></span>
                        <span>Sumber: <span class="mono">{{ $log->source }}</span></span>
                    </div>
                </div>
            @empty
                <div class="empty-state">Belum ada log histori pada shipment ini.</div>
            @endforelse
        </div>
    </div>
</section>

{{-- ===================================================================== --}}
{{-- TAB 5: ALERTS & DELAY NOTIFICATIONS (STEP 6)                          --}}
{{-- ===================================================================== --}}
@elseif($tab === 'alerts')
<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Notifikasi &amp; Alert Ketidaksesuaian Jadwal</h2>
            <p class="card-subtitle">Riwayat seluruh alert keterlambatan ETD/ETA, cut-off, dan free storage pada shipment ini.</p>
        </div>
        <form action="{{ route('shipments.auto-sync', $shipment) }}" method="POST" style="margin:0;">
            @csrf
            <button type="submit" class="btn btn-secondary btn-sm">Scan Ulang Jadwal</button>
        </form>
    </div>
    <div class="card-body" style="display:flex; flex-direction:column; gap:12px;">
        @forelse($shipment->alerts as $alert)
            <div class="alert-card {{ $alert->status === 'resolved' ? '' : $alert->severity }}">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
                    <div style="display:flex; align-items:center; gap:8px;">
                        <span class="badge {{ $alert->severity === 'critical' ? 'badge-danger' : ($alert->severity === 'warning' ? 'badge-amber' : 'badge-info') }}">
                            {{ strtoupper($alert->severity) }} · {{ $alert->type_label }}
                        </span>
                        <span class="badge {{ $alert->status === 'resolved' ? 'badge-success' : ($alert->status === 'acknowledged' ? 'badge-neutral' : 'badge-danger') }}">
                            {{ strtoupper($alert->status) }}
                        </span>
                    </div>
                    <span class="mono" style="font-size:11.5px; color:var(--ink-muted);">Terdeteksi: {{ $alert->triggered_at?->format('d M Y H:i') }}</span>
                </div>
                <strong style="font-size:14px;">{{ $alert->title }}</strong>
                <p style="margin:0; font-size:13px; color:var(--ink-secondary);">{{ $alert->message }}</p>

                @if($alert->status !== 'resolved')
                    <div style="display:flex; align-items:center; gap:8px; margin-top:6px; flex-wrap:wrap;">
                        @if($alert->status === 'unread')
                            <form action="{{ route('alerts.acknowledge', $alert) }}" method="POST" style="margin:0;">
                                @csrf
                                <button type="submit" class="btn btn-secondary btn-sm">Acknowledge</button>
                            </form>
                        @endif
                        <form action="{{ route('alerts.resolve', $alert) }}" method="POST" style="margin:0; display:flex; gap:6px; flex:1; max-width:460px;">
                            @csrf
                            <input type="text" name="resolution_note" class="form-control" style="padding:5px 10px; font-size:12px;" placeholder="Catatan tindak lanjut / penyelesaian...">
                            <button type="submit" class="btn btn-success btn-sm">Resolve</button>
                        </form>
                    </div>
                @else
                    <div style="font-size:12px; color:#047857; margin-top:4px;">
                        ✓ Diselesaikan pada {{ $alert->resolved_at?->format('d M Y H:i') }} — {{ $alert->resolution_note }}
                    </div>
                @endif
            </div>
        @empty
            <div class="empty-state">
                <h3>Tidak Ada Alert pada Shipment Ini</h3>
                <p>Jadwal ETD, ETA, Cut-Off, dan Free Storage sesuai rencana.</p>
            </div>
        @endforelse
    </div>
</section>
@endif
@endsection

@push('scripts')
<script>
    document.getElementById('part_id')?.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        if (opt && opt.value) {
            const unitEl = document.getElementById('unit');
            if (unitEl && opt.dataset.unit) unitEl.value = opt.dataset.unit;
            const qty = parseFloat(document.getElementById('quantity')?.value || '0');
            const uw = parseFloat(opt.dataset.weight || '0');
            const wEl = document.getElementById('gross_weight_kg');
            if (wEl && qty > 0 && uw > 0) {
                wEl.value = (qty * uw).toFixed(1);
            }
        }
    });
</script>
@endpush
