@extends('layouts.app')

@section('title', 'Log Histori Perjalanan Shipment')
@section('breadcrumb', 'Histori Perjalanan')

@section('content')
<div class="page-header">
    <div>
        <h1>Tahap 5: Log Histori Perjalanan Shipment</h1>
        <p class="page-subtitle">Seluruh riwayat perubahan status, konfirmasi booking, part list, revisi ETD/ATD/ETA/ATA, dan deteksi delay tercatat permanen.</p>
    </div>
</div>

<section class="card" style="margin-bottom:18px;">
    <form action="{{ route('logs.index') }}" method="GET" class="card-body" style="padding:14px 18px;">
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <select name="shipment_id" class="form-select" style="width:230px; padding:7px 10px;">
                <option value="">Semua Shipment</option>
                @foreach($shipments as $s)
                    <option value="{{ $s->id }}" {{ request('shipment_id') == $s->id ? 'selected' : '' }}>
                        {{ $s->shipment_code }} — {{ $s->vessel_name }}
                    </option>
                @endforeach
            </select>

            <select name="event_type" class="form-select" style="width:190px; padding:7px 10px;">
                <option value="">Semua Tipe Event</option>
                <option value="draft_created" {{ request('event_type') === 'draft_created' ? 'selected' : '' }}>Draft Dibuat</option>
                <option value="booking_confirmed" {{ request('event_type') === 'booking_confirmed' ? 'selected' : '' }}>Booking Confirmed</option>
                <option value="part_list_confirmed" {{ request('event_type') === 'part_list_confirmed' ? 'selected' : '' }}>Part List Confirmed</option>
                <option value="status_changed" {{ request('event_type') === 'status_changed' ? 'selected' : '' }}>Update Status</option>
                <option value="schedule_updated" {{ request('event_type') === 'schedule_updated' ? 'selected' : '' }}>Update Jadwal</option>
                <option value="leg_updated" {{ request('event_type') === 'leg_updated' ? 'selected' : '' }}>Update Leg Rute</option>
                <option value="delay_detected" {{ request('event_type') === 'delay_detected' ? 'selected' : '' }}>Delay Terdeteksi</option>
                <option value="alert_resolved" {{ request('event_type') === 'alert_resolved' ? 'selected' : '' }}>Alert Diselesaikan</option>
            </select>

            <select name="source" class="form-select" style="width:165px; padding:7px 10px;">
                <option value="">Semua Sumber</option>
                <option value="manual" {{ request('source') === 'manual' ? 'selected' : '' }}>Manual Operator</option>
                <option value="auto_engine" {{ request('source') === 'auto_engine' ? 'selected' : '' }}>Auto-Engine</option>
                <option value="scheduler" {{ request('source') === 'scheduler' ? 'selected' : '' }}>Scheduler</option>
            </select>

            <input type="search" name="q" value="{{ request('q') }}" class="form-control" style="flex:1; min-width:200px; padding:7px 10px;" placeholder="Cari judul, deskripsi, lokasi, aktor...">

            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="{{ route('logs.index') }}" class="btn btn-secondary btn-sm">Reset</a>
        </div>
    </form>
</section>

<section class="card">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Shipment</th>
                    <th>Event</th>
                    <th>Detail Aktivitas</th>
                    <th>Transisi Status</th>
                    <th>Lokasi</th>
                    <th>Aktor &amp; Sumber</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    @php $eb = $log->event_badge; @endphp
                    <tr>
                        <td class="mono" style="font-size:12px; white-space:nowrap;">
                            {{ $log->logged_at?->format('d M Y') }}<br>
                            <span style="color:var(--ink-muted);">{{ $log->logged_at?->format('H:i:s') }}</span>
                        </td>
                        <td>
                            @if($log->shipment)
                                <a href="{{ route('shipments.show', $log->shipment) }}" class="mono" style="font-weight:700;">{{ $log->shipment->shipment_code }}</a>
                                <div style="font-size:11.5px; color:var(--ink-muted);">{{ $log->shipment->display_vessel_name }}</div>
                            @else
                                -
                            @endif
                        </td>
                        <td><span class="badge badge-{{ $eb['tone'] }}">{{ $eb['label'] }}</span></td>
                        <td style="max-width:360px;">
                            <div style="font-weight:600; font-size:13px;">{{ $log->title }}</div>
                            @if($log->description)
                                <div style="font-size:12px; color:var(--ink-secondary); margin-top:2px;">{{ $log->description }}</div>
                            @endif
                        </td>
                        <td class="mono" style="font-size:11.5px; white-space:nowrap;">
                            @if($log->from_status || $log->to_status)
                                {{ $log->from_status ?: '—' }} → <strong>{{ $log->to_status ?: '—' }}</strong>
                            @else
                                —
                            @endif
                        </td>
                        <td style="font-size:12.5px;">{{ $log->location ?: '-' }}</td>
                        <td style="font-size:12px;">
                            <div style="font-weight:600;">{{ $log->actor_name }}</div>
                            <span class="mono" style="font-size:11px; color:var(--ink-muted);">{{ $log->source }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7"><div class="empty-state">Tidak ada rekaman log histori yang cocok.</div></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($logs->hasPages())
        <div class="pagination-bar">
            <span style="font-size:12.5px; color:var(--ink-muted);">Total {{ $logs->total() }} entri log</span>
            {{ $logs->links() }}
        </div>
    @endif
</section>
@endsection
