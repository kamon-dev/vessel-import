@once
    @push('head')
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    @endpush
    @push('scripts')
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
        <script src="{{ asset('js/port-picker.js') }}"></script>
    @endpush
@endonce

@php
    $existingPortsForModal = ($existingPorts ?? collect())->map(fn ($p) => [
        'code' => $p->code,
        'name' => $p->name,
        'country' => $p->country,
        'port_type' => $p->port_type,
        'lat' => $p->latitude,
        'lng' => $p->longitude,
        'timezone' => $p->timezone,
    ])->values()->all();
@endphp

<div class="vt-modal-backdrop" id="quickAddPortBackdrop" role="dialog" aria-modal="true" aria-labelledby="quickAddPortTitle">
    <div class="vt-modal">
        <div class="vt-modal-head">
            <div>
                <h3 id="quickAddPortTitle">+ Tambah Pelabuhan Baru (POL / Hub / POD)</h3>
                <div style="font-size:12px; color:var(--ink-muted); margin-top:2px;">Klik lokasi pada peta atau pilih saran pelabuhan terdekat untuk mengisi koordinat secara otomatis.</div>
            </div>
            <button type="button" class="vt-modal-close" id="quickAddPortCloseBtn" aria-label="Tutup">&times;</button>
        </div>

        <form id="quickAddPortForm">
            @csrf
            <div class="vt-modal-body">
                <div id="quickAddPortErrors" class="flash-banner flash-error" style="display:none; margin-bottom:0;"></div>

                <div class="port-picker-box">
                    <div class="form-field">
                        <label class="form-label" for="qp_search">Cari Pelabuhan / Negara (Saran Cepat)</label>
                        <input type="text" id="qp_search" class="form-control" placeholder="Ketik contoh: Osaka, Qingdao, Hong Kong, Ho Chi Minh, Semarang...">
                    </div>

                    <div id="qp_map" class="port-picker-map" role="region" aria-label="Peta Pemilih Koordinat Pelabuhan"></div>

                    <div id="qp_status" class="port-picker-hint info">
                        Klik titik pelabuhan di peta atau cari nama pelabuhan untuk saran koordinat terdekat.
                    </div>

                    <div>
                        <div class="port-suggest-heading" id="qp_suggest_heading">Saran pelabuhan / koordinat terdekat:</div>
                        <div class="port-suggest-list" id="qp_suggest_list"></div>
                    </div>
                </div>

                <div class="form-grid-3">
                    <div class="form-field">
                        <label class="form-label" for="qp_code">Kode UN/LOCODE <span class="req">*</span></label>
                        <input type="text" name="code" id="qp_code" class="form-control mono" required maxlength="10" placeholder="JPOSA">
                    </div>

                    <div class="form-field" style="grid-column: span 2;">
                        <label class="form-label" for="qp_name">Nama Pelabuhan <span class="req">*</span></label>
                        <input type="text" name="name" id="qp_name" class="form-control" required maxlength="150" placeholder="Osaka Port">
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="qp_country">Negara <span class="req">*</span></label>
                        <input type="text" name="country" id="qp_country" class="form-control" required maxlength="100" placeholder="Japan">
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="qp_port_type">Tipe Pelabuhan <span class="req">*</span></label>
                        <select name="port_type" id="qp_port_type" class="form-select" required>
                            <option value="origin">POL / Origin (Asal)</option>
                            <option value="hub">Transshipment Hub</option>
                            <option value="destination">POD / Destination (Tujuan)</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="qp_timezone">Timezone</label>
                        <input type="text" name="timezone" id="qp_timezone" class="form-control mono" placeholder="Otomatis dari negara">
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="qp_latitude">Latitude <span class="req">*</span></label>
                        <input type="number" step="0.0001" min="-90" max="90" name="latitude" id="qp_latitude" class="form-control mono" required placeholder="34.6512">
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="qp_longitude">Longitude <span class="req">*</span></label>
                        <input type="number" step="0.0001" min="-180" max="180" name="longitude" id="qp_longitude" class="form-control mono" required placeholder="135.4290">
                    </div>

                    <div class="form-field" style="justify-content:flex-end;">
                        <span class="form-hint">Koordinat digunakan untuk memplot posisi pelabuhan &amp; jalur kapal pada peta Monitoring TV.</span>
                    </div>
                </div>
            </div>

            <div class="vt-modal-foot">
                <button type="button" class="btn btn-secondary" id="quickAddPortCancelBtn">Batal</button>
                <button type="submit" class="btn btn-primary" id="quickAddPortSubmitBtn">Simpan &amp; Gunakan Pelabuhan</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const backdrop = document.getElementById('quickAddPortBackdrop');
    const form = document.getElementById('quickAddPortForm');
    const errorBox = document.getElementById('quickAddPortErrors');
    const submitBtn = document.getElementById('quickAddPortSubmitBtn');
    const storeUrl = "{{ route('master.ports.store', [], false) }}";
    const existingPorts = @json($existingPortsForModal);

    if (!backdrop || !form) return;

    let picker = null;
    let currentOnCreated = null;

    function ensurePicker() {
        if (picker || !window.VessTrackPortPicker) return;
        picker = window.VessTrackPortPicker.mount({
            mapEl: 'qp_map',
            searchEl: 'qp_search',
            suggestEl: 'qp_suggest_list',
            suggestHeadingEl: 'qp_suggest_heading',
            statusEl: 'qp_status',
            codeInput: 'qp_code',
            nameInput: 'qp_name',
            countryInput: 'qp_country',
            typeInput: 'qp_port_type',
            latInput: 'qp_latitude',
            lngInput: 'qp_longitude',
            tzInput: 'qp_timezone',
            existingPorts,
        });
    }

    function openModal(options = {}) {
        currentOnCreated = typeof options.onCreated === 'function' ? options.onCreated : null;
        form.reset();
        errorBox.style.display = 'none';
        errorBox.innerHTML = '';

        const typeSelect = document.getElementById('qp_port_type');
        if (typeSelect && options.defaultType) {
            typeSelect.value = options.defaultType;
        }

        backdrop.classList.add('open');
        ensurePicker();
        if (picker) {
            picker.reset();
            setTimeout(() => picker.invalidateSize(), 80);
        }
        document.getElementById('qp_search')?.focus();
    }

    function closeModal() {
        backdrop.classList.remove('open');
        currentOnCreated = null;
    }

    document.getElementById('quickAddPortCloseBtn')?.addEventListener('click', closeModal);
    document.getElementById('quickAddPortCancelBtn')?.addEventListener('click', closeModal);
    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) closeModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && backdrop.classList.contains('open')) closeModal();
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        errorBox.style.display = 'none';
        errorBox.innerHTML = '';

        const origLabel = submitBtn.textContent;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Menyimpan...';

        try {
            const fd = new FormData(form);
            const res = await fetch(storeUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': fd.get('_token'),
                },
                body: fd,
            });

            const data = await res.json();
            if (!res.ok) {
                const messages = data.errors
                    ? Object.values(data.errors).flat()
                    : [data.message || 'Gagal menyimpan pelabuhan baru.'];
                errorBox.innerHTML = `<div><strong>Periksa input:</strong><ul style="margin:4px 0 0 18px; padding:0;">${messages.map(m => `<li>${m}</li>`).join('')}</ul></div>`;
                errorBox.style.display = 'flex';
                return;
            }

            if (picker && data.port) {
                picker.addExistingPort(data.port);
            }
            if (currentOnCreated && data.port) {
                currentOnCreated(data.port, data.message);
            }
            closeModal();
        } catch (err) {
            errorBox.textContent = 'Terjadi gangguan koneksi saat menyimpan pelabuhan.';
            errorBox.style.display = 'flex';
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = origLabel;
        }
    });

    window.openQuickAddPortModal = openModal;
})();
</script>
@endpush
