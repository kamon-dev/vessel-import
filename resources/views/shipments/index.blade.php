@extends('layouts.app')

@section('title', 'Daftar Schedule Shipments')
@section('breadcrumb', 'Schedule Shipments')

@section('content')
<div class="page-header">
    <div>
        <h1>Manajemen Schedule Shipment &amp; Vessel</h1>
        <p class="page-subtitle">Kelola seluruh siklus shipment import dari draft booking, konfirmasi kontainer &amp; rute, part list, hingga completed.</p>
    </div>
    <div class="header-actions">
        <a href="{{ route('shipments.create') }}" class="btn btn-primary" id="list-create-draft">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
            <span>+ Draft Booking Baru</span>
        </a>
    </div>
</div>

<!-- Filter & Search Bar -->
<div class="filter-bar">
    <div class="filter-pills">
        @php $cur = request('status', ''); @endphp
        <a href="{{ route('shipments.index') }}" class="filter-pill {{ $cur === '' ? 'active' : '' }}">Semua ({{ $statusCounts['all'] }})</a>
        <a href="{{ route('shipments.index', ['status' => 'draft']) }}" class="filter-pill {{ $cur === 'draft' ? 'active' : '' }}">1. Draft ({{ $statusCounts['draft'] }})</a>
        <a href="{{ route('shipments.index', ['status' => 'booking_confirmed']) }}" class="filter-pill {{ $cur === 'booking_confirmed' ? 'active' : '' }}">2. Booked ({{ $statusCounts['booking_confirmed'] }})</a>
        <a href="{{ route('shipments.index', ['status' => 'part_confirmed']) }}" class="filter-pill {{ $cur === 'part_confirmed' ? 'active' : '' }}">3. Part OK ({{ $statusCounts['part_confirmed'] }})</a>
        <a href="{{ route('shipments.index', ['status' => 'in_transit']) }}" class="filter-pill {{ $cur === 'in_transit' ? 'active' : '' }}">In Transit ({{ $statusCounts['in_transit'] }})</a>
        <a href="{{ route('shipments.index', ['status' => 'delayed']) }}" class="filter-pill {{ $cur === 'delayed' ? 'active' : '' }}" style="{{ $statusCounts['delayed'] > 0 && $cur !== 'delayed' ? 'color:#b91c1c; border-color:#fecaca;' : '' }}">Delay ({{ $statusCounts['delayed'] }})</a>
        <a href="{{ route('shipments.index', ['status' => 'completed']) }}" class="filter-pill {{ $cur === 'completed' ? 'active' : '' }}">Completed ({{ $statusCounts['completed'] }})</a>
    </div>

    <form action="{{ route('shipments.index') }}" method="GET" style="display:flex; gap:8px; align-items:center;">
        @if($cur)
            <input type="hidden" name="status" value="{{ $cur }}">
        @endif
        <input type="search" name="q" value="{{ request('q') }}" class="form-control" style="width:280px; padding:7px 12px;"
               placeholder="Cari Booking, B/L, Container, Seal, Vessel, Part..." id="shipmentSearchInput">
        <button type="submit" class="btn btn-secondary btn-sm">Cari</button>
        @if(request('q'))
            <a href="{{ route('shipments.index', $cur ? ['status' => $cur] : []) }}" class="btn btn-ghost btn-sm">Reset</a>
        @endif
    </form>
</div>

<section class="card">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kode &amp; Booking</th>
                    <th>Vessel &amp; Kontainer</th>
                    <th>Rute Jalur</th>
                    <th>Cut-Off &amp; Free Storage</th>
                    <th>ETD / ATD &amp; ETA / ATA</th>
                    <th>Part Number</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($shipments as $shipment)
                    @php $fs = $shipment->freeStorageBadge(); @endphp
                    <tr class="{{ $shipment->is_delayed ? 'row-delayed' : '' }}">
                        <td>
                            <div style="display:flex; align-items:center; gap:6px;">
                                <a href="{{ route('shipments.show', $shipment) }}" class="mono" style="font-weight:700; color:var(--ink-primary);">
                                    {{ $shipment->shipment_code }}
                                </a>
                                @if($shipment->is_delayed)
                                    <span class="badge badge-danger">+{{ $shipment->delay_days }}H DELAY</span>
                                @endif
                            </div>
                            <div class="mono" style="font-size:11.5px; color:var(--ink-secondary); margin-top:2px;">
                                BKG: {{ $shipment->booking_number ?: '— (Draft)' }}
                            </div>
                            @if($shipment->bl_number)
                                <div class="mono" style="font-size:11px; color:var(--ink-muted);">B/L: {{ $shipment->bl_number }}</div>
                            @endif
                        </td>
                        <td>
                            <div style="font-weight:600;">{{ $shipment->display_vessel_name }}</div>
                            <div style="font-size:12px; color:var(--ink-muted);">{{ $shipment->carrier ?: '-' }} · {{ $shipment->voyage_number ?: 'Voy TBA' }}</div>
                            <div class="mono" style="font-size:11.5px; color:var(--ink-secondary); margin-top:2px;" title="{{ $shipment->container_numbers_display ?: '' }}">
                                <strong>{{ $shipment->container_summary }}</strong>
                                @if($shipment->container_numbers_display)
                                    · {{ \Illuminate\Support\Str::limit($shipment->container_numbers_display, 26) }}
                                @endif
                            </div>
                        </td>
                        <td>
                            <div class="mono" style="font-weight:600; font-size:12px;">{{ $shipment->route_chain }}</div>
                            <div style="font-size:11.5px; color:var(--ink-muted); margin-top:2px;">
                                {{ $shipment->legs->count() > 0 ? $shipment->legs->count().' segmen pelayaran' : 'Rute belum dikunci' }}
                            </div>
                        </td>
                        <td style="font-size:12px;">
                            <div>
                                <span style="color:var(--ink-muted);">CY Cut-Off:</span>
                                <span class="mono">{{ $shipment->cutoff_cy_at?->format('d M H:i') ?? 'TBA' }}</span>
                            </div>
                            <div style="margin-top:4px;">
                                <span class="badge badge-{{ $fs['tone'] }}">FS: {{ $fs['label'] }}</span>
                            </div>
                        </td>
                        <td class="mono" style="font-size:12px; white-space:nowrap;">
                            <div>
                                <span style="color:var(--ink-muted);">{{ $shipment->atd_origin ? 'ATD' : 'ETD' }}:</span>
                                {{ ($shipment->atd_origin ?? $shipment->etd_origin)?->format('d M Y H:i') ?? 'TBA' }}
                            </div>
                            <div style="margin-top:2px;">
                                <span style="color:var(--ink-muted);">{{ $shipment->ata_destination ? 'ATA' : ($shipment->revised_eta_destination ? 'REV ETA' : 'ETA') }}:</span>
                                <strong style="{{ $shipment->revised_eta_destination ? 'color:#b91c1c;' : '' }}">
                                    {{ ($shipment->ata_destination ?? $shipment->revised_eta_destination ?? $shipment->eta_destination)?->format('d M Y H:i') ?? 'TBA' }}
                                </strong>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight:600;">{{ $shipment->parts->count() }} Part</div>
                            <div class="mono" style="font-size:11px; color:var(--ink-muted);">
                                {{ $shipment->parts->take(2)->pluck('part.part_number')->filter()->implode(', ') ?: 'Belum ada part' }}
                            </div>
                        </td>
                        <td>
                            <span class="badge badge-{{ $shipment->status_tone }}">
                                <span class="status-dot"></span>
                                {{ $shipment->status_label }}
                            </span>
                            @if($shipment->auto_status_enabled && $shipment->isActive())
                                <div style="font-size:11px; color:var(--accent-primary); margin-top:3px; font-weight:600;">Auto-Track ON</div>
                            @endif
                        </td>
                        <td>
                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <a href="{{ route('shipments.show', $shipment) }}" class="btn btn-secondary btn-sm">Detail</a>
                                @if($shipment->status === \App\Models\Shipment::STATUS_DRAFT)
                                    <a href="{{ route('shipments.confirm-booking.form', $shipment) }}" class="btn btn-primary btn-sm">Konfirmasi</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <h3>Tidak ada data shipment yang cocok</h3>
                                <p>Coba ubah filter pencarian atau buat draft booking shipment baru.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($shipments->hasPages())
        <div class="pagination-bar">
            <span style="font-size:12.5px; color:var(--ink-muted);">
                Menampilkan {{ $shipments->firstItem() }}–{{ $shipments->lastItem() }} dari {{ $shipments->total() }} shipment
            </span>
            {{ $shipments->links() }}
        </div>
    @endif
</section>
@endsection
