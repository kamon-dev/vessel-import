@extends('layouts.app')

@section('title', 'Master Part Number / Material')
@section('breadcrumb', 'Master Data / Part Number')

@section('content')
<div class="page-header">
    <div>
        <h1>Master Part Number &amp; Material Import</h1>
        <p class="page-subtitle">Katalog part number, supplier asal, HS code, dan berat standar untuk digunakan saat konfirmasi Part List shipment.</p>
    </div>
</div>

<div class="grid-main-side">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Daftar Part Number ({{ $parts->total() }})</h2>
            </div>
            <form action="{{ route('master.parts') }}" method="GET" style="display:flex; gap:8px;">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control" style="width:230px; padding:6px 10px;" placeholder="Cari Part No, Nama, HS Code...">
                <button type="submit" class="btn btn-secondary btn-sm">Cari</button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Part Number</th>
                        <th>Nama Material / Part</th>
                        <th>Kategori</th>
                        <th>Supplier &amp; Negara</th>
                        <th>HS Code</th>
                        <th>Unit / Berat</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($parts as $part)
                        <tr>
                            <td class="mono" style="font-weight:700;">{{ $part->part_number }}</td>
                            <td style="font-weight:600;">{{ $part->part_name }}</td>
                            <td><span class="badge badge-neutral">{{ $part->category }}</span></td>
                            <td style="font-size:12.5px;">
                                <div>{{ $part->supplier_name ?: '-' }}</div>
                                <div style="font-size:11.5px; color:var(--ink-muted);">{{ $part->origin_country ?: '-' }}</div>
                            </td>
                            <td class="mono" style="font-size:12px;">{{ $part->hs_code ?: '-' }}</td>
                            <td class="mono" style="font-size:12px;">{{ $part->unit }} · {{ number_format($part->unit_weight_kg, 2) }} kg</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty-state">Belum ada master part number.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($parts->hasPages())
            <div class="pagination-bar">
                <span style="font-size:12.5px; color:var(--ink-muted);">Total {{ $parts->total() }} part</span>
                {{ $parts->links() }}
            </div>
        @endif
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">+ Tambah Master Part Number</h2>
        </div>
        <form action="{{ route('master.parts.store') }}" method="POST" class="card-body" style="display:flex; flex-direction:column; gap:12px;">
            @csrf
            <div class="form-field">
                <label class="form-label" for="part_number">Part Number <span class="req">*</span></label>
                <input type="text" name="part_number" id="part_number" class="form-control mono" required placeholder="PN-MTR-9001">
            </div>
            <div class="form-field">
                <label class="form-label" for="part_name">Nama Part / Material <span class="req">*</span></label>
                <input type="text" name="part_name" id="part_name" class="form-control" required placeholder="Stepper Motor Driver 24V">
            </div>
            <div class="form-field">
                <label class="form-label" for="category">Kategori <span class="req">*</span></label>
                <input type="text" name="category" id="category" class="form-control" required value="Automation & Drive">
            </div>
            <div class="form-field">
                <label class="form-label" for="supplier_name">Nama Supplier</label>
                <input type="text" name="supplier_name" id="supplier_name" class="form-control" placeholder="Oriental Motor Japan">
            </div>
            <div class="form-grid">
                <div class="form-field">
                    <label class="form-label" for="origin_country">Negara Asal</label>
                    <input type="text" name="origin_country" id="origin_country" class="form-control" placeholder="Japan">
                </div>
                <div class="form-field">
                    <label class="form-label" for="hs_code">HS Code</label>
                    <input type="text" name="hs_code" id="hs_code" class="form-control mono" placeholder="8501.10.20">
                </div>
                <div class="form-field">
                    <label class="form-label" for="unit">Satuan <span class="req">*</span></label>
                    <input type="text" name="unit" id="unit" class="form-control mono" required value="PCS">
                </div>
                <div class="form-field">
                    <label class="form-label" for="unit_weight_kg">Berat / Unit (kg)</label>
                    <input type="number" step="0.01" min="0" name="unit_weight_kg" id="unit_weight_kg" class="form-control mono" value="1.5">
                </div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top:4px;">Simpan Master Part</button>
        </form>
    </section>
</div>
@endsection
