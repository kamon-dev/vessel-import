@extends('layouts.app')

@section('title', 'Master Vessel, Port & Template Rute')
@section('breadcrumb', 'Master Data / Vessel & Rute')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@section('content')
<div class="page-header">
    <div>
        <h1>Master Vessel, Pelabuhan &amp; Template Rute Otomatis</h1>
        <p class="page-subtitle">Kelola daftar pelabuhan (POL/Hub/POD) lengkap dengan titik koordinat peta, master kapal, dan template jalur pelayaran otomatis.</p>
    </div>
</div>

<div class="stack-20">
    <!-- Master Contract Liners (Main / Sub Nomination) -->
    <div class="grid-main-side" id="contract-liners">
        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Daftar Contract Liner ({{ $contractLiners->count() }})</h2>
                    <p class="card-subtitle">Acuan prioritas saran shipment pada Draft Booking (Main Contract di urutan teratas, diikuti Sub Contract).</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Nomination</th>
                            <th>Rute (POL / Transit / POD)</th>
                            <th>Liner &amp; Service</th>
                            <th>Shipper / Consignee</th>
                            <th style="text-align:right;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($contractLiners as $cl)
                            <tr>
                                <td>
                                    <span class="badge {{ $cl->nomination === 'main' ? 'badge-success' : 'badge-amber' }}">
                                        {{ strtoupper($cl->nomination) }}
                                    </span>
                                </td>
                                <td>
                                    <div class="mono" style="font-weight:700; color:var(--accent-primary);">{{ $cl->route_chain }}</div>
                                    <div style="font-size:11.5px; color:var(--ink-muted);">
                                        {{ $cl->originPort?->name }} &rarr; {{ $cl->destinationPort?->name }} ({{ $cl->transship_display }})
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight:700;">{{ $cl->carrier }}</div>
                                    <div class="mono" style="font-size:11.5px; color:var(--ink-muted);">{{ $cl->service_name ?: '-' }}</div>
                                </td>
                                <td style="font-size:12px;">
                                    <div>{{ $cl->shipper ?: '-' }}{{ $cl->shipper_country ? ' ('.$cl->shipper_country.')' : '' }}</div>
                                    <div style="font-size:11.5px; color:var(--ink-muted);">Consignee: {{ $cl->consignee ?: '-' }}</div>
                                </td>
                                <td style="text-align:right;">
                                    <form action="{{ route('master.contract-liners.destroy', $cl) }}" method="POST" style="margin:0;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-ghost btn-sm" style="color:#b91c1c;">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="text-align:center; color:var(--ink-muted); padding:20px;">
                                    Belum ada data Contract Liner.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">+ Tambah Contract Liner</h2>
                    <p class="card-subtitle">Tambahkan kontrak Main atau Sub untuk rute tertentu.</p>
                </div>
            </div>
            <form action="{{ route('master.contract-liners.store') }}" method="POST" class="card-body" style="display:flex; flex-direction:column; gap:12px;">
                @csrf
                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label" for="cl_carrier">Liner / Carrier <span class="req">*</span></label>
                        <input type="text" name="carrier" id="cl_carrier" class="form-control" required placeholder="ONE / Evergreen / OOCL / Wan Hai">
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="cl_nomination">Nomination <span class="req">*</span></label>
                        <select name="nomination" id="cl_nomination" class="form-select" required>
                            <option value="main">Main Contract</option>
                            <option value="sub">Sub Contract</option>
                        </select>
                    </div>
                </div>
                <div class="form-field">
                    <label class="form-label" for="cl_origin_port_id">Port of Loading (POL) <span class="req">*</span></label>
                    <select name="origin_port_id" id="cl_origin_port_id" class="form-select" required>
                        @foreach($ports->whereIn('port_type', ['origin', 'hub']) as $p)
                            <option value="{{ $p->id }}">{{ $p->code }} - {{ $p->name }} ({{ $p->country }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label class="form-label" for="cl_transship_port_id">Transship Port (Kosongkan jika Direct)</label>
                    <select name="transship_port_id" id="cl_transship_port_id" class="form-select">
                        <option value="">-- DIRECT --</option>
                        @foreach($ports as $p)
                            <option value="{{ $p->id }}">{{ $p->code }} - {{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label class="form-label" for="cl_destination_port_id">Port of Discharge (POD) <span class="req">*</span></label>
                    <select name="destination_port_id" id="cl_destination_port_id" class="form-select" required>
                        @foreach($ports->whereIn('port_type', ['destination', 'hub']) as $p)
                            <option value="{{ $p->id }}" {{ $p->code === 'IDSUB' ? 'selected' : '' }}>{{ $p->code }} - {{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label" for="cl_service_name">Service Name</label>
                        <input type="text" name="service_name" id="cl_service_name" class="form-control mono" placeholder="CIM / JPI / SI8">
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="cl_shipper">Shipper</label>
                        <input type="text" name="shipper" id="cl_shipper" class="form-control" placeholder="Sankyu HK / TASCO">
                    </div>
                </div>
                <div class="form-field">
                    <label class="form-label" for="cl_consignee">Consignee</label>
                    <input type="text" name="consignee" id="cl_consignee" class="form-control" value="YEMI" placeholder="YEMI">
                </div>
                <button type="submit" class="btn btn-primary">Simpan Contract Liner</button>
            </form>
        </section>
    </div>

    <!-- Master Ports (POL / Transit Hub / POD) -->
    <div class="grid-main-side">
        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Daftar Master Pelabuhan / Port ({{ $ports->count() }})</h2>
                    <p class="card-subtitle">Pelabuhan asal (POL), hub transshipment, dan pelabuhan tujuan Indonesia (POD) yang tampil di form booking &amp; peta monitoring.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Pelabuhan</th>
                            <th>Negara</th>
                            <th>Tipe</th>
                            <th>Koordinat (Lat, Lng)</th>
                            <th>Timezone</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ports as $p)
                            @php
                                $typeTone = $p->port_type === 'destination' ? 'success' : ($p->port_type === 'hub' ? 'amber' : 'info');
                                $typeLabel = $p->port_type === 'destination' ? 'POD' : ($p->port_type === 'hub' ? 'HUB' : 'POL');
                            @endphp
                            <tr>
                                <td class="mono" style="font-weight:700; color:var(--accent-primary);">{{ $p->code }}</td>
                                <td style="font-weight:600;">{{ $p->name }}</td>
                                <td>{{ $p->country }}</td>
                                <td><span class="badge badge-{{ $typeTone }}">{{ $typeLabel }}</span></td>
                                <td class="mono" style="font-size:12px;">
                                    @if($p->latitude !== null && $p->longitude !== null)
                                        {{ number_format((float) $p->latitude, 4) }}, {{ number_format((float) $p->longitude, 4) }}
                                    @else
                                        <span style="color:var(--ink-muted);">-</span>
                                    @endif
                                </td>
                                <td class="mono" style="font-size:11.5px; color:var(--ink-muted);">{{ $p->timezone }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">+ Tambah Master Port (POL / Hub / POD)</h2>
                    <p class="card-subtitle">Klik lokasi di peta atau cari pelabuhan untuk saran koordinat terdekat.</p>
                </div>
            </div>
            <form action="{{ route('master.ports.store') }}" method="POST" class="card-body" id="masterAddPortForm" style="display:flex; flex-direction:column; gap:12px;">
                @csrf
                <div class="port-picker-box">
                    <div class="form-field">
                        <label class="form-label" for="mp_search">Cari Pelabuhan / Negara (Saran Cepat)</label>
                        <input type="text" id="mp_search" class="form-control" placeholder="Contoh: Osaka, Qingdao, Hong Kong, Semarang...">
                    </div>

                    <div id="mp_map" class="port-picker-map compact" role="region" aria-label="Peta Pemilih Koordinat Master Port"></div>

                    <div id="mp_status" class="port-picker-hint info">
                        Klik titik pelabuhan di peta atau cari nama pelabuhan untuk saran koordinat terdekat.
                    </div>

                    <div>
                        <div class="port-suggest-heading" id="mp_suggest_heading">Saran pelabuhan / koordinat terdekat:</div>
                        <div class="port-suggest-list" id="mp_suggest_list"></div>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label" for="mp_code">Kode UN/LOCODE <span class="req">*</span></label>
                        <input type="text" name="code" id="mp_code" class="form-control mono" required maxlength="10" value="{{ old('code') }}" placeholder="JPOSA">
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="mp_port_type">Tipe Port <span class="req">*</span></label>
                        <select name="port_type" id="mp_port_type" class="form-select" required>
                            <option value="origin" {{ old('port_type', 'origin') === 'origin' ? 'selected' : '' }}>POL / Origin (Asal)</option>
                            <option value="hub" {{ old('port_type') === 'hub' ? 'selected' : '' }}>Transshipment Hub</option>
                            <option value="destination" {{ old('port_type') === 'destination' ? 'selected' : '' }}>POD / Destination (Tujuan)</option>
                        </select>
                    </div>
                </div>

                <div class="form-field">
                    <label class="form-label" for="mp_name">Nama Pelabuhan <span class="req">*</span></label>
                    <input type="text" name="name" id="mp_name" class="form-control" required maxlength="150" value="{{ old('name') }}" placeholder="Osaka Port">
                </div>

                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label" for="mp_country">Negara <span class="req">*</span></label>
                        <input type="text" name="country" id="mp_country" class="form-control" required maxlength="100" value="{{ old('country') }}" placeholder="Japan">
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="mp_timezone">Timezone</label>
                        <input type="text" name="timezone" id="mp_timezone" class="form-control mono" value="{{ old('timezone') }}" placeholder="Otomatis">
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label" for="mp_latitude">Latitude <span class="req">*</span></label>
                        <input type="number" step="0.0001" min="-90" max="90" name="latitude" id="mp_latitude" class="form-control mono" required value="{{ old('latitude') }}" placeholder="34.6512">
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="mp_longitude">Longitude <span class="req">*</span></label>
                        <input type="number" step="0.0001" min="-180" max="180" name="longitude" id="mp_longitude" class="form-control mono" required value="{{ old('longitude') }}" placeholder="135.4290">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" id="submitMasterPortBtn">Simpan Master Port</button>
            </form>
        </section>
    </div>

    <!-- Auto-Route Templates -->
    <div class="grid-main-side">
        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Template Jalur Pelayaran Otomatis ({{ $routes->count() }})</h2>
                    <p class="card-subtitle">Jalur standar lengkap dengan port transshipment dan estimasi hari layar per segmen.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Kode &amp; Nama Jalur</th>
                            <th>Rute Chain</th>
                            <th>Carrier</th>
                            <th>Total Transit</th>
                            <th>Segmen</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($routes as $rt)
                            <tr>
                                <td>
                                    <div class="mono" style="font-weight:700; font-size:12px;">{{ $rt->code }}</div>
                                    <div style="font-weight:600;">{{ $rt->name }}</div>
                                </td>
                                <td class="mono" style="font-weight:700; color:var(--accent-primary);">{{ $rt->route_chain }}</td>
                                <td style="font-size:12.5px;">{{ $rt->carrier ?: 'All Carriers' }}</td>
                                <td class="mono" style="font-weight:700;">{{ $rt->total_transit_days }} Hari</td>
                                <td style="font-size:12px;">
                                    @foreach($rt->legs as $l)
                                        <div class="mono">{{ $l->fromPort?->code }}→{{ $l->toPort?->code }} ({{ $l->transit_days }}H{{ $l->port_stay_days > 0 ? ' +'.$l->port_stay_days.'H stay' : '' }})</div>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <h2 class="card-title">+ Tambah Template Auto-Route</h2>
            </div>
            <form action="{{ route('master.routes.store') }}" method="POST" class="card-body" style="display:flex; flex-direction:column; gap:12px;">
                @csrf
                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label">Kode Rute <span class="req">*</span></label>
                        <input type="text" name="code" class="form-control mono" required placeholder="RT-OSA-SG-JKT">
                    </div>
                    <div class="form-field">
                        <label class="form-label">Carrier</label>
                        <input type="text" name="carrier" class="form-control" placeholder="ONE / Maersk">
                    </div>
                </div>
                <div class="form-field">
                    <label class="form-label">Nama Jalur <span class="req">*</span></label>
                    <input type="text" name="name" class="form-control" required placeholder="Yokohama–Surabaya via Port Klang">
                </div>
                <div class="form-field">
                    <label class="form-label">Port Awal (POL) <span class="req">*</span></label>
                    <select name="origin_port_id" class="form-select" required>
                        @foreach($ports as $p)
                            <option value="{{ $p->id }}">{{ $p->code }} — {{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label class="form-label">Port Transit / Hub (Kosongkan jika Direct)</label>
                    <select name="transit_port_id" class="form-select">
                        <option value="">-- Direct (Tanpa Transit) --</option>
                        @foreach($ports as $p)
                            <option value="{{ $p->id }}">{{ $p->code }} — {{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label class="form-label">Port Tujuan (POD) <span class="req">*</span></label>
                    <select name="destination_port_id" class="form-select" required>
                        @foreach($ports->where('port_type', 'destination') as $p)
                            <option value="{{ $p->id }}">{{ $p->code }} — {{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-grid-3">
                    <div class="form-field">
                        <label class="form-label">Leg 1 (Hari)</label>
                        <input type="number" name="leg1_days" class="form-control mono" min="1" value="6" required>
                    </div>
                    <div class="form-field">
                        <label class="form-label">Stay Transit</label>
                        <input type="number" name="transit_stay_days" class="form-control mono" min="0" value="1">
                    </div>
                    <div class="form-field">
                        <label class="form-label">Leg 2 (Hari)</label>
                        <input type="number" name="leg2_days" class="form-control mono" min="1" value="2">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Simpan Template Rute</button>
            </form>
        </section>
    </div>

    <!-- Master Vessels -->
    <div class="grid-main-side">
        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Daftar Master Vessel ({{ $vessels->count() }})</h2>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Nama Vessel</th>
                            <th>IMO / MMSI</th>
                            <th>Carrier / Shipping Line</th>
                            <th>Posisi AIS Terakhir</th>
                            <th>Kapasitas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($vessels as $v)
                            <tr>
                                <td>
                                    <div style="font-weight:700;">{{ $v->name }}</div>
                                    <div style="font-size:11.5px; color:var(--ink-muted);">{{ $v->flag ?: '-' }}</div>
                                </td>
                                <td class="mono" style="font-size:12px;">
                                    <div>{{ $v->imo_number ?: '-' }}</div>
                                    @if($v->mmsi)
                                        <div style="font-size:11px; color:var(--ink-muted);">MMSI: {{ $v->mmsi }}</div>
                                    @endif
                                    @if($v->clean_imo)
                                        <a href="https://www.vesselfinder.com/?imo={{ $v->clean_imo }}" target="_blank" rel="noopener" style="font-size:11px; font-weight:600;">VesselFinder ↗</a>
                                    @endif
                                </td>
                                <td>{{ $v->carrier }}</td>
                                <td class="mono" style="font-size:11.5px;">
                                    @if($v->has_live_ais)
                                        <span class="badge badge-success" style="font-size:10.5px;">LIVE AIS</span>
                                        <div style="margin-top:3px;">{{ number_format($v->last_lat, 4) }}°, {{ number_format($v->last_lng, 4) }}°</div>
                                        <div style="font-size:10.5px; color:var(--ink-muted);">
                                            {{ $v->last_sog !== null ? number_format($v->last_sog, 1).' kn' : '-' }}
                                            · {{ $v->last_position_at?->diffForHumans() ?? '-' }}
                                        </div>
                                    @else
                                        <span style="color:var(--ink-muted);">Belum disinkronkan</span>
                                    @endif
                                </td>
                                <td class="mono">{{ $v->capacity_teu ? number_format($v->capacity_teu) . ' TEU' : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <h2 class="card-title">+ Tambah Master Vessel</h2>
            </div>
            <form action="{{ route('master.vessels.store') }}" method="POST" class="card-body" style="display:flex; flex-direction:column; gap:12px;">
                @csrf
                <div class="form-field">
                    <label class="form-label">Nama Vessel <span class="req">*</span></label>
                    <input type="text" name="name" class="form-control" required placeholder="WAN HAI 352">
                </div>
                <div class="form-field">
                    <label class="form-label">Carrier / Shipping Line <span class="req">*</span></label>
                    <input type="text" name="carrier" class="form-control" required placeholder="Wan Hai Lines">
                </div>
                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label">IMO Number (7 digit)</label>
                        <input type="text" name="imo_number" class="form-control mono" placeholder="9553995 / IMO9553995">
                    </div>
                    <div class="form-field">
                        <label class="form-label">MMSI (9 digit, Opsional)</label>
                        <input type="text" name="mmsi" class="form-control mono" placeholder="563123456">
                    </div>
                </div>
                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label">Bendera</label>
                        <input type="text" name="flag" class="form-control" placeholder="Singapore">
                    </div>
                    <div class="form-field">
                        <label class="form-label">Kapasitas (TEU)</label>
                        <input type="number" name="capacity_teu" class="form-control mono" placeholder="3055">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Simpan Vessel</button>
            </form>
        </section>
    </div>
</div>
@endsection

@push('scripts')
@php
    $masterPortsJson = $ports->map(fn ($p) => [
        'code' => $p->code,
        'name' => $p->name,
        'country' => $p->country,
        'port_type' => $p->port_type,
        'lat' => $p->latitude,
        'lng' => $p->longitude,
        'timezone' => $p->timezone,
    ])->values()->all();
@endphp
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="{{ asset('js/port-picker.js') }}"></script>
<script>
    (function () {
        if (!window.VessTrackPortPicker) return;
        window.VessTrackPortPicker.mount({
            mapEl: 'mp_map',
            searchEl: 'mp_search',
            suggestEl: 'mp_suggest_list',
            suggestHeadingEl: 'mp_suggest_heading',
            statusEl: 'mp_status',
            codeInput: 'mp_code',
            nameInput: 'mp_name',
            countryInput: 'mp_country',
            typeInput: 'mp_port_type',
            latInput: 'mp_latitude',
            lngInput: 'mp_longitude',
            tzInput: 'mp_timezone',
            existingPorts: @json($masterPortsJson),
        });
    })();
</script>
@endpush
