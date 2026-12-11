@extends('layouts.app')

@section('title', 'Konfirmasi Booking — ' . $shipment->shipment_code)
@section('breadcrumb', $shipment->shipment_code . ' / Konfirmasi Booking')

@section('content')
<div class="page-header">
    <div>
        <h1>Tahap 2: Konfirmasi Booking Kontainer, Cut-Off, Free Storage &amp; Auto-Route</h1>
        <p class="page-subtitle">
            Shipment <strong class="mono">{{ $shipment->shipment_code }}</strong> — Masukkan nomor booking &amp; kontainer, batas cut-off, periode free storage warehouse, serta penentuan jalur otomatis ETD &amp; ETA.
        </p>
    </div>
    <div class="header-actions">
        <a href="{{ route('shipments.show', $shipment) }}" class="btn btn-secondary">← Kembali ke Detail</a>
    </div>
</div>

@php
    $existingLegs = $shipment->legs->map(fn ($l) => [
        'from_port_id' => $l->from_port_id,
        'to_port_id' => $l->to_port_id,
        'leg_type' => $l->leg_type,
        'vessel_name' => $l->vessel_name ?: $shipment->display_vessel_name,
        'voyage_number' => $l->voyage_number ?: $shipment->voyage_number,
        'etd' => $l->etd?->format('Y-m-d\TH:i'),
        'eta' => $l->eta?->format('Y-m-d\TH:i'),
    ])->values()->all();

    $bootstrapLegs = !empty($existingLegs) ? $existingLegs : ($initialSuggestion['legs'] ?? []);

    $oldContainers = old('containers');
    if (is_array($oldContainers) && count($oldContainers) > 0) {
        $bootstrapContainers = array_values($oldContainers);
    } elseif ($shipment->containers->isNotEmpty()) {
        $bootstrapContainers = $shipment->containers->map(fn ($c) => [
            'container_number' => $c->container_number ?? '',
            'container_type' => $c->container_type ?: ($shipment->container_type ?: '40HC'),
            'size_code' => $c->size_code ?? '',
            'seal_number' => $c->seal_number ?? '',
        ])->values()->all();
    } else {
        $rawNums = array_values(array_filter(array_map(
            static fn (string $v): string => strtoupper(trim($v)),
            preg_split('/[\s,;]+/', (string) ($shipment->container_number ?? '')) ?: []
        )));
        $fallbackCount = max((int) ($shipment->container_count ?: 1), count($rawNums), 1);
        $fallbackType = $shipment->container_type ?: '40HC';
        $bootstrapContainers = [];
        for ($i = 0; $i < $fallbackCount; $i++) {
            $bootstrapContainers[] = [
                'container_number' => $rawNums[$i] ?? '',
                'container_type' => $fallbackType,
                'size_code' => '',
                'seal_number' => '',
            ];
        }
    }

    $defaultEtd = old('etd_origin', $shipment->etd_origin?->format('Y-m-d\TH:i') ?? ($initialSuggestion['etd_origin'] ?? now()->addDays(4)->setTime(18, 0)->format('Y-m-d\TH:i')));
    $defaultEta = old('eta_destination', $shipment->eta_destination?->format('Y-m-d\TH:i') ?? ($initialSuggestion['eta_destination'] ?? ''));
    $defaultCutDoc = old('cutoff_doc_at', $shipment->cutoff_doc_at?->format('Y-m-d\TH:i') ?? ($initialSuggestion['suggested_cutoff_doc_at'] ?? ''));
    $defaultCutCy = old('cutoff_cy_at', $shipment->cutoff_cy_at?->format('Y-m-d\TH:i') ?? ($initialSuggestion['suggested_cutoff_cy_at'] ?? ''));
    $defaultFsStart = old('free_storage_start', $shipment->free_storage_start?->format('Y-m-d') ?? ($initialSuggestion['suggested_free_storage_start'] ?? ''));
    $defaultFsEnd = old('free_storage_end', $shipment->free_storage_end?->format('Y-m-d') ?? ($initialSuggestion['suggested_free_storage_end'] ?? ''));
@endphp

<form action="{{ route('shipments.confirm-booking.store', $shipment) }}" method="POST" class="stack-20" id="confirmBookingForm">
    @csrf

    <!-- Section 1: Booking & Multi-Container Details -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">1. Konfirmasi Booking, Daftar Kontainer &amp; Kapal</h2>
                <p class="card-subtitle">Data resmi dari Booking Confirmation (BC) atau Bill of Lading (B/L) shipping line / forwarder.</p>
            </div>
            <span class="badge badge-info">Tahap 2 dari 7</span>
        </div>
        <div class="card-body">
            <div class="form-grid-3">
                <div class="form-field">
                    <label class="form-label" for="booking_number">Nomor Booking Kontainer <span class="req">*</span></label>
                    <input type="text" name="booking_number" id="booking_number" class="form-control mono" required
                           value="{{ old('booking_number', $shipment->booking_number) }}" placeholder="Contoh: ONEYNGO65091800">
                </div>

                <div class="form-field">
                    <label class="form-label" for="bl_number">Nomor Bill of Lading (B/L)</label>
                    <input type="text" name="bl_number" id="bl_number" class="form-control mono"
                           value="{{ old('bl_number', $shipment->bl_number) }}" placeholder="Contoh: 022G553926">
                </div>

                <div class="form-field">
                    <label class="form-label" for="carrier">Carrier / Shipping Line</label>
                    <input type="text" name="carrier" id="carrier" class="form-control"
                           value="{{ old('carrier', $shipment->carrier) }}" placeholder="Contoh: Wan Hai Lines, ONE, Evergreen">
                </div>

                <div class="form-field">
                    <label class="form-label" for="vessel_id">Master Vessel</label>
                    <select name="vessel_id" id="vessel_id" class="form-select">
                        <option value="">-- Pilih Master Vessel --</option>
                        @foreach($vessels as $v)
                            <option value="{{ $v->id }}" data-name="{{ $v->name }}" data-carrier="{{ $v->carrier }}" data-imo="{{ $v->imo_number }}" data-mmsi="{{ $v->mmsi }}"
                                    {{ old('vessel_id', $shipment->vessel_id) == $v->id ? 'selected' : '' }}>
                                {{ $v->name }} ({{ $v->carrier }}){{ $v->imo_number ? ' · ' . $v->imo_number : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-field">
                    <label class="form-label" for="vessel_name">Nama Vessel <span class="req">*</span></label>
                    <input type="text" name="vessel_name" id="vessel_name" class="form-control" required
                           value="{{ old('vessel_name', $shipment->display_vessel_name) }}">
                </div>

                <div class="form-field">
                    <label class="form-label" for="voyage_number">Nomor Voyage <span class="req">*</span></label>
                    <input type="text" name="voyage_number" id="voyage_number" class="form-control mono" required
                           value="{{ old('voyage_number', $shipment->voyage_number) }}" placeholder="Contoh: S049 / V.2615S">
                </div>

                <div class="form-field">
                    <label class="form-label" for="vessel_imo">IMO Number (Live AIS)</label>
                    <input type="text" name="vessel_imo" id="vessel_imo" class="form-control mono"
                           value="{{ old('vessel_imo', $shipment->vessel_imo ?: $shipment->vessel?->imo_number) }}" placeholder="Contoh: 9553995 / IMO9553995">
                    <span class="form-hint">7 digit IMO untuk tarik posisi aktual kapal via VesselAPI.com.</span>
                </div>

                <div class="form-field">
                    <label class="form-label" for="vessel_mmsi">MMSI (Opsional)</label>
                    <input type="text" name="vessel_mmsi" id="vessel_mmsi" class="form-control mono"
                           value="{{ old('vessel_mmsi', $shipment->vessel_mmsi ?: $shipment->vessel?->mmsi) }}" placeholder="9 digit MMSI (auto dari AIS)">
                </div>

                <div class="form-field" style="justify-content:center;">
                    <span class="kv-label">Integrasi Live AIS</span>
                    <div class="form-hint" style="margin-top:4px; line-height:1.45;">
                        Setelah IMO diisi, Anda bisa menarik koordinat GPS, kecepatan (knot), dan arah haluan aktual kapal langsung dari <strong>VesselAPI.com</strong>.
                    </div>
                </div>
            </div>

            <!-- Multi-Container & Seal Repeater -->
            <div class="container-builder-box" style="margin-top:18px;">
                <div class="container-builder-head">
                    <div>
                        <strong style="font-size:13.5px; color:var(--ink-primary);">Daftar Kontainer &amp; Seal (Bisa Banyak &amp; Campur Tipe) <span style="color:#dc2626;">*</span></strong>
                        <div class="form-hint">Masukkan 1 baris per kontainer sesuai B/L atau BC (misal <strong>1x20GP + 2x40HC</strong> lengkap dengan nomor kontainer, ISO size, dan nomor seal).</div>
                    </div>
                    <div class="container-builder-actions">
                        <span class="badge badge-ocean mono" id="confirmContainerSummaryBadge" style="font-size:12px; padding:5px 10px;">
                            Total: {{ count($bootstrapContainers) }} Kontainer · {{ $shipment->container_summary }}
                        </span>
                        <button type="button" class="btn btn-secondary btn-sm" id="addContainerRowBtn">+ Tambah Kontainer</button>
                    </div>
                </div>

                <div class="container-entry-head" aria-hidden="true">
                    <span>#</span>
                    <span>Nomor Kontainer *</span>
                    <span>Tipe Kontainer *</span>
                    <span>ISO / Size</span>
                    <span>Nomor Seal</span>
                    <span style="text-align:right;">Aksi</span>
                </div>
                <div class="container-entry-list" id="containersRepeaterList"></div>
            </div>
        </div>
    </section>

    <!-- Section 2: Auto-Route & Multi-Leg ETD/ETA Calculator -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">2. Penentuan Rute Otomatis &amp; Jadwal ETD–ETA Port Awal hingga Akhir</h2>
                <p class="card-subtitle">Sistem dapat menentukan jalur transit (via Hub Singapore/Port Klang atau Direct) dan menghitung ETD/ETA tiap port secara otomatis.</p>
            </div>
            <button type="button" class="btn btn-primary btn-sm" id="autoRouteBtn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/></svg>
                <span>Auto-Tentukan Rute &amp; Hitung ETD/ETA</span>
            </button>
        </div>
        <div class="card-body">
            <div class="form-grid-3" style="margin-bottom:16px;">
                <div class="form-field">
                    <div class="label-with-action">
                        <label class="form-label" for="origin_port_id">Port Awal (POL) <span class="req">*</span></label>
                        <button type="button" class="inline-add-link" id="openQuickAddPolBtn">+ Tambah POL Baru</button>
                    </div>
                    <select name="origin_port_id" id="origin_port_id" class="form-select" required>
                        @foreach($ports as $p)
                            <option value="{{ $p->id }}" {{ old('origin_port_id', $shipment->origin_port_id) == $p->id ? 'selected' : '' }}>
                                {{ $p->code }} — {{ $p->name }} ({{ $p->country }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-field">
                    <div class="label-with-action">
                        <label class="form-label" for="destination_port_id">Port Akhir (POD) <span class="req">*</span></label>
                        <button type="button" class="inline-add-link" id="openQuickAddPodBtn">+ Tambah POD Baru</button>
                    </div>
                    <select name="destination_port_id" id="destination_port_id" class="form-select" required>
                        @foreach($ports as $p)
                            <option value="{{ $p->id }}" {{ old('destination_port_id', $shipment->destination_port_id) == $p->id ? 'selected' : '' }}>
                                {{ $p->code }} — {{ $p->name }} ({{ $p->country }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-field">
                    <label class="form-label" for="route_template_id">Template Jalur (Opsional / Auto)</label>
                    <select name="route_template_id" id="route_template_id" class="form-select">
                        <option value="">-- Deteksi Otomatis Berdasarkan POL &amp; POD --</option>
                        @foreach($routeTemplates as $rt)
                            <option value="{{ $rt->id }}" {{ old('route_template_id', $shipment->route_template_id ?? ($initialSuggestion['route_template_id'] ?? '')) == $rt->id ? 'selected' : '' }}>
                                {{ $rt->name }} ({{ $rt->route_chain }} · {{ $rt->total_transit_days }}H)
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-field">
                    <label class="form-label" for="etd_origin">ETD Port Awal <span class="req">*</span></label>
                    <input type="datetime-local" name="etd_origin" id="etd_origin" class="form-control mono" required value="{{ $defaultEtd }}">
                </div>

                <div class="form-field">
                    <label class="form-label" for="eta_destination">ETA Port Akhir <span class="req">*</span></label>
                    <input type="datetime-local" name="eta_destination" id="eta_destination" class="form-control mono" required value="{{ $defaultEta }}">
                </div>

                <div class="form-field" style="justify-content:center;">
                    <span class="kv-label">Ringkasan Jalur Terdeteksi</span>
                    <div id="routePreviewBadge" style="margin-top:4px;">
                        <span class="badge badge-ocean mono" style="font-size:12.5px; padding:6px 11px;">
                            {{ $initialSuggestion['route_summary'] ?? $shipment->route_chain }}
                        </span>
                    </div>
                </div>
            </div>

            <div id="autoRouteStatus" style="display:none; margin-bottom:14px;" class="flash-banner flash-success"></div>

            <!-- Dynamic Multi-Leg Route Table -->
            <div style="display:flex; align-items:center; justify-content:space-between; margin:16px 0 10px;">
                <div>
                    <strong style="font-size:13.5px;">Detail Segmen Rute (Port Awal → Transit/Transshipment → Port Akhir)</strong>
                    <div class="form-hint">Anda dapat menyesuaikan setiap leg rute, jadwal ETD/ETA port transit, atau mengganti kapal feeder.</div>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" id="addLegBtn">+ Tambah Leg Transit</button>
            </div>

            <div id="legsContainer"></div>
        </div>
    </section>

    <!-- Section 3: Cut-Off & Free Storage Warehouse -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">3. Jadwal Cut-Off &amp; Free Storage Warehouse (Start – End)</h2>
                <p class="card-subtitle">Digunakan oleh Alert Engine untuk memberi peringatan otomatis sebelum batas cut-off dan bebas biaya storage berakhir.</p>
            </div>
        </div>
        <div class="card-body">
            <div class="form-grid-3">
                <div class="form-field">
                    <label class="form-label" for="cutoff_doc_at">Document Cut-Off (SI / VGM)</label>
                    <input type="datetime-local" name="cutoff_doc_at" id="cutoff_doc_at" class="form-control mono" value="{{ $defaultCutDoc }}">
                </div>

                <div class="form-field">
                    <label class="form-label" for="cutoff_cy_at">CY / Container Cut-Off <span class="req">*</span></label>
                    <input type="datetime-local" name="cutoff_cy_at" id="cutoff_cy_at" class="form-control mono" required value="{{ $defaultCutCy }}">
                </div>

                <div class="form-field">
                    <label class="form-label" for="warehouse_name">Warehouse / TPS Free Storage <span class="req">*</span></label>
                    <input type="text" name="warehouse_name" id="warehouse_name" class="form-control" required
                           value="{{ old('warehouse_name', $shipment->warehouse_name ?: 'Cikarang Bonded Warehouse (KIIC)') }}">
                </div>

                <div class="form-field">
                    <label class="form-label" for="free_storage_start">Free Storage Start <span class="req">*</span></label>
                    <input type="date" name="free_storage_start" id="free_storage_start" class="form-control mono" required value="{{ $defaultFsStart }}">
                </div>

                <div class="form-field">
                    <label class="form-label" for="free_storage_end">Free Storage End <span class="req">*</span></label>
                    <input type="date" name="free_storage_end" id="free_storage_end" class="form-control mono" required value="{{ $defaultFsEnd }}">
                </div>

                <div class="form-field">
                    <label class="form-label" for="actor_name">Dikonfirmasi Oleh</label>
                    <input type="text" name="actor_name" id="actor_name" class="form-control" value="{{ old('actor_name', 'Exim Planner') }}">
                </div>
            </div>

            <div style="margin-top:16px;">
                <label class="form-check">
                    <input type="checkbox" name="auto_status_enabled" value="1" {{ old('auto_status_enabled', $shipment->auto_status_enabled) ? 'checked' : '' }}>
                    <span>Aktifkan Auto-Update Status Pelayaran (ETD → Departed → In Transit → Transshipment → Arrived POD)</span>
                </label>
            </div>

            <div style="display:flex; align-items:center; justify-content:flex-end; gap:10px; margin-top:22px; padding-top:18px; border-top:1px solid var(--border-subtle);">
                <a href="{{ route('shipments.show', $shipment) }}" class="btn btn-secondary">Batal</a>
                <button type="submit" class="btn btn-primary" id="submitConfirmBookingBtn">
                    Konfirmasi Booking &amp; Lanjut Part List →
                </button>
            </div>
        </div>
    </section>
</form>

@include('partials.port-quick-add-modal', ['existingPorts' => $ports])
@endsection

@push('scripts')
@php
    $portsJson = $ports->map(function ($p) {
        return [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'country' => $p->country,
        ];
    })->values()->all();
@endphp
<script>
(function () {
    const ports = @json($portsJson);
    const initialLegs = @json($bootstrapLegs);
    const legsContainer = document.getElementById('legsContainer');
    const suggestUrl = "{{ route('api.routes.suggest', [], false) }}";

    function portOptions(selectedId) {
        return ports.map(p =>
            `<option value="${p.id}" ${Number(selectedId) === Number(p.id) ? 'selected' : ''}>${p.code} — ${p.name}</option>`
        ).join('');
    }

    function renderLegs(legs) {
        legsContainer.innerHTML = '';
        if (!legs || legs.length === 0) {
            legs = [{
                from_port_id: document.getElementById('origin_port_id').value,
                to_port_id: document.getElementById('destination_port_id').value,
                leg_type: 'main',
                vessel_name: document.getElementById('vessel_name').value,
                voyage_number: document.getElementById('voyage_number').value,
                etd: document.getElementById('etd_origin').value,
                eta: document.getElementById('eta_destination').value,
            }];
        }

        legs.forEach((leg, idx) => {
            const row = document.createElement('div');
            row.className = 'leg-row';
            row.innerHTML = `
                <div class="leg-row-header">
                    <strong style="font-size:13px;">Leg #${idx + 1} ${idx === 0 ? '(Port Awal)' : (idx === legs.length - 1 ? '(Ke Port Akhir)' : '(Transit)')}</strong>
                    ${legs.length > 1 ? `<button type="button" class="btn btn-ghost btn-sm remove-leg-btn" data-idx="${idx}" style="color:#b91c1c;">Hapus Leg</button>` : ''}
                </div>
                <div class="form-grid-3">
                    <div class="form-field">
                        <label class="form-label">Dari Port</label>
                        <select name="legs[${idx}][from_port_id]" class="form-select leg-from" required>${portOptions(leg.from_port_id)}</select>
                    </div>
                    <div class="form-field">
                        <label class="form-label">Ke Port</label>
                        <select name="legs[${idx}][to_port_id]" class="form-select leg-to" required>${portOptions(leg.to_port_id)}</select>
                    </div>
                    <div class="form-field">
                        <label class="form-label">Tipe Leg</label>
                        <select name="legs[${idx}][leg_type]" class="form-select">
                            <option value="main" ${leg.leg_type === 'main' ? 'selected' : ''}>Mother Vessel (Main)</option>
                            <option value="transshipment" ${leg.leg_type === 'transshipment' ? 'selected' : ''}>Transshipment</option>
                            <option value="feeder" ${leg.leg_type === 'feeder' ? 'selected' : ''}>Feeder Vessel</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label class="form-label">ETD Leg #${idx + 1}</label>
                        <input type="datetime-local" name="legs[${idx}][etd]" class="form-control mono leg-etd" value="${leg.etd || ''}" required>
                    </div>
                    <div class="form-field">
                        <label class="form-label">ETA Leg #${idx + 1}</label>
                        <input type="datetime-local" name="legs[${idx}][eta]" class="form-control mono leg-eta" value="${leg.eta || ''}" required>
                    </div>
                    <div class="form-field">
                        <label class="form-label">Vessel / Feeder Leg</label>
                        <input type="text" name="legs[${idx}][vessel_name]" class="form-control" value="${leg.vessel_name || document.getElementById('vessel_name').value || ''}" placeholder="Nama kapal leg ini">
                        <input type="hidden" name="legs[${idx}][voyage_number]" value="${leg.voyage_number || document.getElementById('voyage_number').value || ''}">
                    </div>
                </div>
            `;
            legsContainer.appendChild(row);
        });

        bindLegEvents();
        updateRoutePreview();
    }

    function collectCurrentLegs() {
        const rows = legsContainer.querySelectorAll('.leg-row');
        return Array.from(rows).map(row => ({
            from_port_id: row.querySelector('.leg-from')?.value,
            to_port_id: row.querySelector('.leg-to')?.value,
            leg_type: row.querySelector('select[name*="[leg_type]"]')?.value || 'main',
            etd: row.querySelector('.leg-etd')?.value || '',
            eta: row.querySelector('.leg-eta')?.value || '',
            vessel_name: row.querySelector('input[name*="[vessel_name]"]')?.value || '',
            voyage_number: row.querySelector('input[name*="[voyage_number]"]')?.value || '',
        }));
    }

    function updateRoutePreview() {
        const current = collectCurrentLegs();
        if (!current.length) return;
        const portById = Object.fromEntries(ports.map(p => [String(p.id), p.code]));
        const chain = [portById[String(current[0].from_port_id)] || '?'];
        current.forEach(l => chain.push(portById[String(l.to_port_id)] || '?'));
        document.getElementById('routePreviewBadge').innerHTML =
            `<span class="badge badge-ocean mono" style="font-size:12.5px; padding:6px 11px;">${chain.join(' → ')}</span>`;

        if (current[0].etd) document.getElementById('etd_origin').value = current[0].etd;
        const last = current[current.length - 1];
        if (last.eta) document.getElementById('eta_destination').value = last.eta;
    }

    function bindLegEvents() {
        legsContainer.querySelectorAll('.remove-leg-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.idx);
                const legs = collectCurrentLegs();
                legs.splice(idx, 1);
                renderLegs(legs);
            });
        });
        legsContainer.querySelectorAll('.leg-from, .leg-to, .leg-etd, .leg-eta').forEach(el => {
            el.addEventListener('change', updateRoutePreview);
        });
    }

    document.getElementById('addLegBtn').addEventListener('click', () => {
        const legs = collectCurrentLegs();
        const last = legs[legs.length - 1];
        const destId = document.getElementById('destination_port_id').value;
        legs.push({
            from_port_id: last ? last.to_port_id : destId,
            to_port_id: destId,
            leg_type: 'feeder',
            etd: last ? last.eta : '',
            eta: '',
            vessel_name: document.getElementById('vessel_name').value,
            voyage_number: document.getElementById('voyage_number').value,
        });
        renderLegs(legs);
    });

    document.getElementById('vessel_id')?.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        if (opt && opt.value) {
            document.getElementById('vessel_name').value = opt.dataset.name || '';
            document.getElementById('carrier').value = opt.dataset.carrier || '';
            const imoEl = document.getElementById('vessel_imo');
            const mmsiEl = document.getElementById('vessel_mmsi');
            if (imoEl && opt.dataset.imo) {
                imoEl.value = opt.dataset.imo;
            }
            if (mmsiEl && opt.dataset.mmsi) {
                mmsiEl.value = opt.dataset.mmsi;
            }
        }
    });

    async function runAutoRoute() {
        const originId = document.getElementById('origin_port_id').value;
        const destId = document.getElementById('destination_port_id').value;
        const etdOrigin = document.getElementById('etd_origin').value;
        const carrier = document.getElementById('carrier').value;
        const templateId = document.getElementById('route_template_id').value;
        const statusEl = document.getElementById('autoRouteStatus');

        if (!originId || !destId || originId === destId) {
            alert('Pilih Port Awal (POL) dan Port Akhir (POD) yang berbeda terlebih dahulu.');
            return;
        }

        const params = new URLSearchParams({
            origin_port_id: originId,
            destination_port_id: destId,
            etd_origin: etdOrigin,
            carrier: carrier,
        });
        if (templateId) params.set('route_template_id', templateId);

        const btn = document.getElementById('autoRouteBtn');
        btn.disabled = true;

        try {
            const res = await fetch(`${suggestUrl}?${params.toString()}`, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || 'Gagal menghitung rute otomatis');

            if (data.route_template_id) {
                document.getElementById('route_template_id').value = data.route_template_id;
            }
            document.getElementById('etd_origin').value = data.etd_origin;
            document.getElementById('eta_destination').value = data.eta_destination;
            document.getElementById('cutoff_doc_at').value = data.suggested_cutoff_doc_at;
            document.getElementById('cutoff_cy_at').value = data.suggested_cutoff_cy_at;
            document.getElementById('free_storage_start').value = data.suggested_free_storage_start;
            document.getElementById('free_storage_end').value = data.suggested_free_storage_end;

            const vesselName = document.getElementById('vessel_name').value;
            const voyageNo = document.getElementById('voyage_number').value;
            const mappedLegs = (data.legs || []).map(l => ({
                ...l,
                vessel_name: vesselName,
                voyage_number: voyageNo,
            }));
            renderLegs(mappedLegs);

            statusEl.style.display = 'flex';
            statusEl.innerHTML = `<span><strong>Auto-Route Berhasil:</strong> ${data.route_name} (${data.route_summary}) — Estimasi total ${data.total_transit_days} hari pelayaran. Cut-Off &amp; Free Storage (7 hari) turut dihitung otomatis.</span>`;
        } catch (err) {
            alert(err.message);
        } finally {
            btn.disabled = false;
        }
    }

    function registerCreatedPort(port, targetSelectId) {
        ports.push({
            id: port.id,
            code: port.code,
            name: port.name,
            country: port.country,
        });

        ['origin_port_id', 'destination_port_id'].forEach(selId => {
            const sel = document.getElementById(selId);
            if (!sel) return;
            const opt = document.createElement('option');
            opt.value = String(port.id);
            opt.textContent = `${port.code} — ${port.name} (${port.country})`;
            sel.appendChild(opt);
            if (selId === targetSelectId) {
                sel.value = String(port.id);
            }
        });

        // Also update existing multi-leg port dropdowns in place
        legsContainer.querySelectorAll('select.leg-from, select.leg-to').forEach(sel => {
            const opt = document.createElement('option');
            opt.value = String(port.id);
            opt.textContent = `${port.code} — ${port.name}`;
            sel.appendChild(opt);
        });

        const statusEl = document.getElementById('autoRouteStatus');
        if (statusEl) {
            statusEl.style.display = 'flex';
            statusEl.innerHTML = `<span><strong>Port Baru Tersimpan:</strong> ${port.code} — ${port.name} (${port.country}) telah ditambahkan &amp; dipilih. Klik <strong>Auto-Tentukan Rute</strong> untuk menghitung ulang jadwal ETD/ETA.</span>`;
        }
    }

    document.getElementById('openQuickAddPolBtn')?.addEventListener('click', () => {
        window.openQuickAddPortModal?.({
            defaultType: 'origin',
            onCreated(port) {
                registerCreatedPort(port, 'origin_port_id');
            },
        });
    });

    document.getElementById('openQuickAddPodBtn')?.addEventListener('click', () => {
        window.openQuickAddPortModal?.({
            defaultType: 'destination',
            onCreated(port) {
                registerCreatedPort(port, 'destination_port_id');
            },
        });
    });

    document.getElementById('autoRouteBtn').addEventListener('click', runAutoRoute);
    renderLegs(initialLegs);

    // Multi-Container & Seal Repeater (Stage 2 Confirm Booking)
    const containerTypes = @json(\App\Models\Shipment::CONTAINER_TYPES);
    const initialContainers = @json($bootstrapContainers);
    const containersListEl = document.getElementById('containersRepeaterList');
    const containerSummaryBadge = document.getElementById('confirmContainerSummaryBadge');
    const addContainerBtn = document.getElementById('addContainerRowBtn');
    const sizePlaceholders = {
        '20GP': '20SD86',
        '40GP': '40SD86',
        '40HC': '40SD96',
        '20RF': '22R1',
        '40RF': '45R1',
        '45HC': '45G1',
        'LCL': 'LCL',
    };

    let containerRows = (Array.isArray(initialContainers) && initialContainers.length > 0
        ? initialContainers
        : [{ container_number: '', container_type: '40HC', size_code: '', seal_number: '' }]
    ).map(c => ({
        container_number: c.container_number || '',
        container_type: c.container_type || '40HC',
        size_code: c.size_code || '',
        seal_number: c.seal_number || '',
    }));

    function containerTypeOptions(selectedCode) {
        return Object.entries(containerTypes).map(([code, label]) =>
            `<option value="${code}" ${selectedCode === code ? 'selected' : ''}>${code} — ${label.replace(/\s*\([^)]*\)$/, '')}</option>`
        ).join('');
    }

    function updateContainerSummary() {
        const grouped = new Map();
        containerRows.forEach(row => {
            const type = row.container_type || '40HC';
            grouped.set(type, (grouped.get(type) || 0) + 1);
        });
        const parts = Array.from(grouped.entries()).map(([type, qty]) => `${qty}x${type}`);
        if (containerSummaryBadge) {
            containerSummaryBadge.textContent = `Total: ${containerRows.length} Kontainer · ${parts.join(' + ')}`;
        }
    }

    function renderContainers(focusLast = false) {
        if (!containersListEl) return;
        containersListEl.innerHTML = '';

        containerRows.forEach((item, idx) => {
            const row = document.createElement('div');
            row.className = 'container-entry-row';
            const sizePlaceholder = sizePlaceholders[item.container_type] || '40SD96';

            row.innerHTML = `
                <span class="container-seq-pill">${String(idx + 1).padStart(2, '0')}</span>
                <div>
                    <div class="container-mobile-label">Nomor Kontainer *</div>
                    <input type="text" name="containers[${idx}][container_number]" class="form-control mono ctr-number-input"
                           maxlength="40" required placeholder="WHSU0246114">
                </div>
                <div>
                    <div class="container-mobile-label">Tipe Kontainer *</div>
                    <select name="containers[${idx}][container_type]" class="form-select ctr-type-input" required>
                        ${containerTypeOptions(item.container_type)}
                    </select>
                </div>
                <div>
                    <div class="container-mobile-label">ISO / Size</div>
                    <input type="text" name="containers[${idx}][size_code]" class="form-control mono ctr-size-input"
                           maxlength="20" placeholder="${sizePlaceholder}">
                </div>
                <div>
                    <div class="container-mobile-label">Nomor Seal</div>
                    <input type="text" name="containers[${idx}][seal_number]" class="form-control mono ctr-seal-input"
                           maxlength="60" placeholder="WHA3377121">
                </div>
                <div style="text-align:right;">
                    ${containerRows.length > 1
                        ? `<button type="button" class="btn btn-ghost btn-sm remove-ctr-btn" data-idx="${idx}" style="color:#b91c1c; padding:5px 8px;">Hapus</button>`
                        : `<span style="font-size:11px; color:var(--ink-muted);">Min. 1</span>`}
                </div>
            `;

            const numInput = row.querySelector('.ctr-number-input');
            const typeSelect = row.querySelector('.ctr-type-input');
            const sizeInput = row.querySelector('.ctr-size-input');
            const sealInput = row.querySelector('.ctr-seal-input');

            numInput.value = item.container_number;
            sizeInput.value = item.size_code;
            sealInput.value = item.seal_number;

            numInput.addEventListener('input', () => {
                containerRows[idx].container_number = numInput.value;
            });
            numInput.addEventListener('blur', () => {
                numInput.value = numInput.value.trim().toUpperCase();
                containerRows[idx].container_number = numInput.value;
            });

            typeSelect.addEventListener('change', () => {
                containerRows[idx].container_type = typeSelect.value;
                sizeInput.placeholder = sizePlaceholders[typeSelect.value] || '40SD96';
                updateContainerSummary();
            });

            sizeInput.addEventListener('input', () => {
                containerRows[idx].size_code = sizeInput.value;
            });
            sizeInput.addEventListener('blur', () => {
                sizeInput.value = sizeInput.value.trim().toUpperCase();
                containerRows[idx].size_code = sizeInput.value;
            });

            sealInput.addEventListener('input', () => {
                containerRows[idx].seal_number = sealInput.value;
            });
            sealInput.addEventListener('blur', () => {
                sealInput.value = sealInput.value.trim().toUpperCase();
                containerRows[idx].seal_number = sealInput.value;
            });

            containersListEl.appendChild(row);
        });

        containersListEl.querySelectorAll('.remove-ctr-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.idx);
                if (containerRows.length > 1) {
                    containerRows.splice(idx, 1);
                    renderContainers(false);
                }
            });
        });

        updateContainerSummary();

        if (focusLast) {
            const inputs = containersListEl.querySelectorAll('.ctr-number-input');
            inputs[inputs.length - 1]?.focus();
        }
    }

    addContainerBtn?.addEventListener('click', () => {
        const lastType = containerRows[containerRows.length - 1]?.container_type || '40HC';
        containerRows.push({
            container_number: '',
            container_type: lastType,
            size_code: '',
            seal_number: '',
        });
        renderContainers(true);
    });

    renderContainers(false);
})();
</script>
@endpush
