@extends('layouts.app')

@section('title', 'Buat Draft Booking Shipment')
@section('breadcrumb', 'Tahap 1 — Draft Booking')

@section('content')
<div class="page-header">
    <div>
        <h1>Tahap 1: Draft Booking Shipment Container &amp; Vessel</h1>
        <p class="page-subtitle">Buat rencana pengiriman awal sebelum nomor booking, kontainer, dan rute final diterbitkan forwarder/shipping line.</p>
    </div>
    <div class="header-actions">
        <a href="{{ route('shipments.index') }}" class="btn btn-secondary">← Kembali ke Daftar</a>
    </div>
</div>

<form action="{{ route('shipments.store') }}" method="POST" class="card" id="draftBookingForm">
    @csrf
    <div class="card-header">
        <div>
            <h2 class="card-title">Informasi Rencana Vessel &amp; Kontainer</h2>
            <p class="card-subtitle">Nomor booking &amp; kontainer aktual akan diinput pada Tahap 2 (Konfirmasi Booking).</p>
        </div>
        <span class="badge badge-neutral">Tahap 1 dari 7</span>
    </div>

    <div class="card-body">
        <div class="form-grid">
            <div class="form-field">
                <label class="form-label" for="vessel_id">Pilih Master Vessel (Opsional)</label>
                <select name="vessel_id" id="vessel_id" class="form-select">
                    <option value="">-- Pilih Kapal atau Isi Manual di Bawah --</option>
                    @foreach($vessels as $v)
                        <option value="{{ $v->id }}"
                                data-name="{{ $v->name }}"
                                data-carrier="{{ $v->carrier }}"
                                {{ old('vessel_id') == $v->id ? 'selected' : '' }}>
                            {{ $v->name }} ({{ $v->carrier }})
                        </option>
                    @endforeach
                </select>
                <span class="form-hint">Memilih vessel otomatis mengisi nama kapal &amp; shipping line.</span>
            </div>

            <div class="form-field">
                <label class="form-label" for="vessel_name">Nama Vessel / Kapal</label>
                <input type="text" name="vessel_name" id="vessel_name" class="form-control"
                       value="{{ old('vessel_name') }}" placeholder="Contoh: MV ONE Apus (atau TBA Vessel)">
            </div>

            <div class="form-field">
                <label class="form-label" for="carrier">Shipping Line / Carrier</label>
                <input type="text" name="carrier" id="carrier" class="form-control"
                       value="{{ old('carrier') }}" placeholder="Contoh: ONE, Maersk Line, Evergreen Line">
            </div>

            <div class="form-field">
                <label class="form-label" for="voyage_number">Nomor Voyage (Perkiraan)</label>
                <input type="text" name="voyage_number" id="voyage_number" class="form-control mono"
                       value="{{ old('voyage_number') }}" placeholder="Contoh: V.2618S">
            </div>

            <div class="form-field">
                <label class="form-label" for="container_type">Tipe Kontainer <span class="req">*</span></label>
                <select name="container_type" id="container_type" class="form-select" required>
                    @foreach(\App\Models\Shipment::CONTAINER_TYPES as $code => $label)
                        <option value="{{ $code }}" {{ old('container_type', '40HC') === $code ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label class="form-label" for="container_count">Jumlah Kontainer <span class="req">*</span></label>
                <input type="number" name="container_count" id="container_count" class="form-control mono"
                       min="1" max="50" value="{{ old('container_count', 1) }}" required>
            </div>

            <div class="form-field">
                <div class="label-with-action">
                    <label class="form-label" for="origin_port_id">Port of Loading (POL / Port Awal) <span class="req">*</span></label>
                    <button type="button" class="inline-add-link" id="openQuickAddPolBtn">+ Tambah POL Baru</button>
                </div>
                <select name="origin_port_id" id="origin_port_id" class="form-select" required>
                    <option value="">-- Pilih Port Awal --</option>
                    @foreach($originPorts as $p)
                        <option value="{{ $p->id }}" {{ old('origin_port_id') == $p->id ? 'selected' : '' }}>
                            {{ $p->code }} — {{ $p->name }} ({{ $p->country }})
                        </option>
                    @endforeach
                </select>
                <span class="form-hint" id="quickAddPolNotice">POL tidak ada di daftar? Klik <strong>+ Tambah POL Baru</strong> untuk memilih titik di peta.</span>
            </div>

            <div class="form-field">
                <div class="label-with-action">
                    <label class="form-label" for="destination_port_id">Port of Discharge (POD / Port Tujuan) <span class="req">*</span></label>
                    <button type="button" class="inline-add-link" id="openQuickAddPodBtn">+ Tambah POD Baru</button>
                </div>
                <select name="destination_port_id" id="destination_port_id" class="form-select" required>
                    <option value="">-- Pilih Port Tujuan --</option>
                    @foreach($destinationPorts as $p)
                        <option value="{{ $p->id }}" {{ old('destination_port_id') == $p->id ? 'selected' : '' }}>
                            {{ $p->code }} — {{ $p->name }} ({{ $p->country }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label class="form-label" for="etd_origin">Perkiraan ETD Port Awal</label>
                <input type="datetime-local" name="etd_origin" id="etd_origin" class="form-control mono"
                       value="{{ old('etd_origin', now()->addDays(6)->setTime(18, 0)->format('Y-m-d\TH:i')) }}">
                <span class="form-hint">Digunakan sebagai acuan kalkulasi rute &amp; ETA otomatis pada Tahap 2.</span>
            </div>

            <div class="form-field">
                <label class="form-label" for="warehouse_name">Tujuan Gudang / Warehouse Penerima</label>
                <input type="text" name="warehouse_name" id="warehouse_name" class="form-control"
                       value="{{ old('warehouse_name', 'Cikarang Bonded Warehouse (KIIC)') }}" placeholder="Nama warehouse / TPS">
            </div>

            <div class="form-field">
                <label class="form-label" for="created_by_name">Dibuat Oleh (PIC Exim / PPIC)</label>
                <input type="text" name="created_by_name" id="created_by_name" class="form-control"
                       value="{{ old('created_by_name', 'Exim Planner') }}">
            </div>

            <div class="form-field" style="justify-content:center; padding-top:18px;">
                <label class="form-check">
                    <input type="checkbox" name="auto_status_enabled" value="1" {{ old('auto_status_enabled', true) ? 'checked' : '' }}>
                    <span>Aktifkan Auto-Update Status (ETD/ATD/Transit/ETA) &amp; Auto Delay Alert</span>
                </label>
            </div>

            <div class="form-field full">
                <label class="form-label" for="notes">Catatan Rencana Shipment</label>
                <textarea name="notes" id="notes" class="form-textarea" placeholder="Contoh: Rencana impor komponen untuk produksi bulan depan, prioritas line assembly...">{{ old('notes') }}</textarea>
            </div>
        </div>

        <div style="display:flex; align-items:center; justify-content:flex-end; gap:10px; margin-top:22px; padding-top:18px; border-top:1px solid var(--border-subtle); flex-wrap:wrap;">
            <a href="{{ route('shipments.index') }}" class="btn btn-secondary">Batal</a>
            <button type="submit" name="next_action" value="stay" class="btn btn-secondary" id="saveDraftBtn">
                Simpan sebagai Draft
            </button>
            <button type="submit" name="next_action" value="confirm_booking" class="btn btn-primary" id="saveAndConfirmBtn">
                Simpan &amp; Lanjut Konfirmasi Booking →
            </button>
        </div>
    </div>
</form>

@include('partials.port-quick-add-modal', ['existingPorts' => $allPorts])
@endsection

@push('scripts')
<script>
    document.getElementById('vessel_id')?.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        if (opt && opt.value) {
            document.getElementById('vessel_name').value = opt.dataset.name || '';
            document.getElementById('carrier').value = opt.dataset.carrier || '';
        }
    });

    function appendPortOption(selectEl, port, shouldSelect) {
        if (!selectEl) return;
        const opt = document.createElement('option');
        opt.value = String(port.id);
        opt.textContent = `${port.code} — ${port.name} (${port.country})`;
        selectEl.appendChild(opt);
        if (shouldSelect) {
            selectEl.value = String(port.id);
        }
    }

    document.getElementById('openQuickAddPolBtn')?.addEventListener('click', () => {
        window.openQuickAddPortModal?.({
            defaultType: 'origin',
            onCreated(port) {
                const originSel = document.getElementById('origin_port_id');
                const destSel = document.getElementById('destination_port_id');
                if (port.port_type === 'origin' || port.port_type === 'hub') {
                    appendPortOption(originSel, port, true);
                }
                if (port.port_type === 'destination' || port.port_type === 'hub') {
                    appendPortOption(destSel, port, false);
                }
                const notice = document.getElementById('quickAddPolNotice');
                if (notice) {
                    notice.innerHTML = `<span style="color:#065f46; font-weight:600;">✓ ${port.code} — ${port.name} berhasil ditambahkan ke Master Port &amp; dipilih.</span>`;
                }
            },
        });
    });

    document.getElementById('openQuickAddPodBtn')?.addEventListener('click', () => {
        window.openQuickAddPortModal?.({
            defaultType: 'destination',
            onCreated(port) {
                const originSel = document.getElementById('origin_port_id');
                const destSel = document.getElementById('destination_port_id');
                if (port.port_type === 'destination' || port.port_type === 'hub') {
                    appendPortOption(destSel, port, true);
                }
                if (port.port_type === 'origin' || port.port_type === 'hub') {
                    appendPortOption(originSel, port, false);
                }
            },
        });
    });
</script>
@endpush
