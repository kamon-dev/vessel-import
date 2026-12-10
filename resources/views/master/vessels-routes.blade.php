@extends('layouts.app')

@section('title', 'Master Vessel, Port & Template Rute')
@section('breadcrumb', 'Master Data / Vessel & Rute')

@section('content')
<div class="page-header">
    <div>
        <h1>Master Vessel, Pelabuhan &amp; Template Rute Otomatis</h1>
        <p class="page-subtitle">Template jalur pelayaran di sini digunakan oleh fitur Auto-Route pada Tahap 2 (Konfirmasi Booking) untuk menghitung transit &amp; ETD/ETA secara otomatis.</p>
    </div>
</div>

<div class="stack-20">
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
                            <th>IMO Number</th>
                            <th>Carrier / Shipping Line</th>
                            <th>Bendera</th>
                            <th>Kapasitas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($vessels as $v)
                            <tr>
                                <td style="font-weight:700;">{{ $v->name }}</td>
                                <td class="mono" style="font-size:12px;">{{ $v->imo_number ?: '-' }}</td>
                                <td>{{ $v->carrier }}</td>
                                <td>{{ $v->flag ?: '-' }}</td>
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
                    <input type="text" name="name" class="form-control" required placeholder="MV MSC Gulsun">
                </div>
                <div class="form-field">
                    <label class="form-label">Carrier / Shipping Line <span class="req">*</span></label>
                    <input type="text" name="carrier" class="form-control" required placeholder="MSC Mediterranean Shipping">
                </div>
                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label">IMO Number</label>
                        <input type="text" name="imo_number" class="form-control mono" placeholder="IMO9839430">
                    </div>
                    <div class="form-field">
                        <label class="form-label">Bendera</label>
                        <input type="text" name="flag" class="form-control" placeholder="Panama">
                    </div>
                </div>
                <div class="form-field">
                    <label class="form-label">Kapasitas (TEU)</label>
                    <input type="number" name="capacity_teu" class="form-control mono" placeholder="23756">
                </div>
                <button type="submit" class="btn btn-primary">Simpan Vessel</button>
            </form>
        </section>
    </div>
</div>
@endsection
