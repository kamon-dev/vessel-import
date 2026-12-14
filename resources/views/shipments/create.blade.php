@extends('layouts.app')

@section('title', 'Buat Draft Booking Shipment')
@section('breadcrumb', 'Tahap 1: Draft Booking')

@section('content')
<div class="page-header">
    <div>
        <h1>Buat Draft Booking Shipment</h1>
        <p class="page-subtitle">Klik saran shipment berdasarkan Contract Liner (Main, Sub, lalu Non-Contract) untuk mengisi otomatis, atau pilih port awal dan tujuan secara manual.</p>
    </div>
    <div class="header-actions">
        <a href="{{ route('master.vessels-routes') }}#contract-liners" class="btn btn-secondary">Kelola Contract Liner</a>
        <a href="{{ route('shipments.index') }}" class="btn btn-secondary">Kembali ke Daftar</a>
    </div>
</div>

<div class="draft-booking-layout">
    <!-- Panel Saran Shipment: Urutan Main -> Sub -> Non-Contract -->
    <section class="card" aria-labelledby="suggestPanelTitle">
        <div class="card-header">
            <div>
                <h2 class="card-title" id="suggestPanelTitle">Saran Shipment (Contract Liner)</h2>
                <p class="card-subtitle" id="suggestPanelSub">Urutan: Main Contract paling atas, lalu Sub Contract, lalu Non-Contract. Klik untuk isi form.</p>
            </div>
            <button type="button" class="inline-add-link" id="resetSuggestFilterBtn" style="display:none;">Tampilkan Semua</button>
        </div>

        <div class="card-body">
            <div class="suggest-toolbar">
                <label class="form-label" for="suggestSearchInput" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0,0,0,0);">Cari saran shipment</label>
                <input type="search" id="suggestSearchInput" class="form-control" placeholder="Cari port, shipper, liner, atau service (mis. Penang, ONE, OOCL, CIM)...">
                <div class="suggest-filter-tabs" role="tablist" aria-label="Filter kategori kontrak">
                    <button type="button" class="suggest-tab active" data-tier="all" role="tab" aria-selected="true">Semua</button>
                    <button type="button" class="suggest-tab" data-tier="main" role="tab" aria-selected="false">Main Contract</button>
                    <button type="button" class="suggest-tab" data-tier="sub" role="tab" aria-selected="false">Sub Contract</button>
                    <button type="button" class="suggest-tab" data-tier="non_contract" role="tab" aria-selected="false">Non-Contract</button>
                </div>
            </div>

            <div class="suggest-list" id="shipmentSuggestionsList" role="list">
                @foreach($shipmentSuggestions as $item)
                    @php
                        $badgeClass = $item['tier'] === 'main'
                            ? 'badge-success'
                            : ($item['tier'] === 'sub' ? 'badge-amber' : 'badge-neutral');
                    @endphp
                    <button type="button"
                            class="suggest-card"
                            role="listitem"
                            data-id="{{ $item['id'] }}"
                            data-tier="{{ $item['tier'] }}"
                            data-origin-id="{{ $item['origin_port_id'] }}"
                            data-dest-id="{{ $item['destination_port_id'] }}"
                            data-carrier="{{ $item['carrier'] }}">
                        <div class="suggest-card-top">
                            <span class="suggest-route">{{ $item['route_chain'] }}</span>
                            <span class="badge {{ $badgeClass }}">{{ $item['tier_label'] }}</span>
                        </div>
                        <div class="suggest-meta">
                            <span class="suggest-carrier">{{ $item['carrier'] }}</span>
                            @if($item['service_name'])
                                <span class="mono">Service: {{ $item['service_name'] }}</span>
                            @endif
                            <span>{{ $item['origin_name'] }} &rarr; {{ $item['destination_name'] }}</span>
                            @if($item['shipper'])
                                <span>Shipper: {{ $item['shipper'] }}</span>
                            @endif
                        </div>
                    </button>
                @endforeach
            </div>
        </div>
    </section>

    <!-- Form Draft Booking -->
    <form action="{{ route('shipments.store') }}" method="POST" class="card" id="draftBookingForm">
        @csrf
        <div class="card-header">
            <div>
                <h2 class="card-title">Detail Draft Shipment</h2>
                <p class="card-subtitle">Field wajib hanya Port Awal dan Port Tujuan.</p>
            </div>
            <span class="badge badge-neutral">Tahap 1 dari 7</span>
        </div>

        <div class="card-body">
            <div class="suggest-selected-banner" id="selectedSuggestionBanner" role="status" aria-live="polite">
                <span id="selectedSuggestionText"></span>
                <button type="button" class="inline-add-link" id="clearSelectedSuggestionBtn">Reset</button>
            </div>

            <div class="form-grid">
                <div class="form-field">
                    <div class="label-with-action">
                        <label class="form-label" for="origin_port_id">Port Awal (POL) <span class="req">*</span></label>
                        <button type="button" class="inline-add-link" id="openQuickAddPolBtn">+ Tambah POL Baru</button>
                    </div>
                    <select name="origin_port_id" id="origin_port_id" class="form-select" required>
                        <option value="">-- Pilih Port Awal --</option>
                        @foreach($originPorts as $p)
                            <option value="{{ $p->id }}" data-code="{{ $p->code }}" data-name="{{ $p->name }}" {{ old('origin_port_id') == $p->id ? 'selected' : '' }}>
                                {{ $p->code }} - {{ $p->name }} ({{ $p->country }})
                            </option>
                        @endforeach
                    </select>
                    <span class="form-hint" id="quickAddPolNotice">Belum ada di daftar? Klik <strong>+ Tambah POL Baru</strong>.</span>
                </div>

                <div class="form-field">
                    <div class="label-with-action">
                        <label class="form-label" for="destination_port_id">Port Tujuan (POD) <span class="req">*</span></label>
                        <button type="button" class="inline-add-link" id="openQuickAddPodBtn">+ Tambah POD Baru</button>
                    </div>
                    <select name="destination_port_id" id="destination_port_id" class="form-select" required>
                        <option value="">-- Pilih Port Tujuan --</option>
                        @foreach($destinationPorts as $p)
                            <option value="{{ $p->id }}" data-code="{{ $p->code }}" data-name="{{ $p->name }}" {{ old('destination_port_id') == $p->id ? 'selected' : '' }}>
                                {{ $p->code }} - {{ $p->name }} ({{ $p->country }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="margin-top:20px; padding-top:18px; border-top:1px solid var(--border-subtle);">
                <div style="margin-bottom:12px;">
                    <strong style="font-size:13px; color:var(--ink-primary);">Opsional</strong>
                    <span class="form-hint" style="margin-left:6px;">Terisi otomatis jika memilih saran, atau boleh dikosongkan.</span>
                </div>

                <div class="form-grid-3">
                    <div class="form-field">
                        <label class="form-label" for="etd_origin">ETD (Perkiraan Berangkat)</label>
                        <input type="datetime-local" name="etd_origin" id="etd_origin" class="form-control mono"
                               value="{{ old('etd_origin') }}">
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="eta_destination">ETA (Perkiraan Tiba)</label>
                        <input type="datetime-local" name="eta_destination" id="eta_destination" class="form-control mono"
                               value="{{ old('eta_destination') }}">
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="carrier">Liner</label>
                        <input type="text" name="carrier" id="carrier" class="form-control" list="linerOptions"
                               value="{{ old('carrier') }}" placeholder="Contoh: ONE, Evergreen, OOCL">
                        <datalist id="linerOptions">
                            @foreach($carriers as $liner)
                                <option value="{{ $liner }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                </div>
            </div>

            <div style="display:flex; align-items:center; justify-content:flex-end; gap:10px; margin-top:22px; padding-top:18px; border-top:1px solid var(--border-subtle); flex-wrap:wrap;">
                <a href="{{ route('shipments.index') }}" class="btn btn-secondary">Batal</a>
                <button type="submit" name="next_action" value="stay" class="btn btn-secondary" id="saveDraftBtn">
                    Simpan sebagai Draft
                </button>
                <button type="submit" name="next_action" value="confirm_booking" class="btn btn-primary" id="saveAndConfirmBtn">
                    Simpan &amp; Lanjut Konfirmasi Booking
                </button>
            </div>
        </div>
    </form>
</div>

@include('partials.port-quick-add-modal', ['existingPorts' => $allPorts])
@endsection

@push('scripts')
<script>
    (function () {
        const baseSuggestions = @json($shipmentSuggestions);
        const knownLiners = @json($knownLiners);

        const originSel = document.getElementById('origin_port_id');
        const destSel = document.getElementById('destination_port_id');
        const carrierInp = document.getElementById('carrier');
        const listEl = document.getElementById('shipmentSuggestionsList');
        const searchEl = document.getElementById('suggestSearchInput');
        const resetFilterBtn = document.getElementById('resetSuggestFilterBtn');
        const subtitleEl = document.getElementById('suggestPanelSub');
        const selectedBanner = document.getElementById('selectedSuggestionBanner');
        const selectedText = document.getElementById('selectedSuggestionText');
        const clearSelectedBtn = document.getElementById('clearSelectedSuggestionBtn');
        const tabBtns = Array.from(document.querySelectorAll('.suggest-tab'));

        let activeTier = 'all';
        let selectedId = null;

        const tierMeta = {
            main: { label: 'Main Contract', heading: '1. Main Contract', badge: 'badge-success' },
            sub: { label: 'Sub Contract', heading: '2. Sub Contract', badge: 'badge-amber' },
            non_contract: { label: 'Non-Contract', heading: '3. Non-Contract', badge: 'badge-neutral' },
        };

        function getSelectedPortMeta(selectEl) {
            if (!selectEl || !selectEl.value) return null;
            const opt = selectEl.options[selectEl.selectedIndex];
            return {
                id: Number(selectEl.value),
                code: opt?.dataset?.code || '',
                name: opt?.dataset?.name || opt?.textContent?.trim() || '',
            };
        }

        function computeItems() {
            const origin = getSelectedPortMeta(originSel);
            const dest = getSelectedPortMeta(destSel);
            const query = (searchEl?.value || '').trim().toLowerCase();

            let items = baseSuggestions.filter(item => {
                if (origin && item.origin_port_id !== origin.id) return false;
                if (dest && item.destination_port_id !== dest.id) return false;
                return true;
            });

            // When both POL and POD are chosen, include remaining known liners as Non-Contract options at the bottom
            if (origin && dest && origin.id !== dest.id) {
                const usedCarrierKeys = new Set(items.map(i => i.carrier_key));
                knownLiners.forEach(liner => {
                    if (!usedCarrierKeys.has(liner.carrier_key)) {
                        items.push({
                            id: `non-contract-${origin.id}-${dest.id}-${liner.carrier_key}`,
                            tier: 'non_contract',
                            tier_rank: 2,
                            tier_label: 'Non-Contract',
                            origin_port_id: origin.id,
                            origin_code: origin.code,
                            origin_name: origin.name,
                            destination_port_id: dest.id,
                            destination_code: dest.code,
                            destination_name: dest.name,
                            transship: 'DIRECT / TBA',
                            route_chain: `${origin.code} → ${dest.code}`,
                            carrier: liner.carrier,
                            carrier_key: liner.carrier_key,
                            service_name: null,
                            shipper: null,
                            shipper_country: null,
                            consignee: null,
                        });
                    }
                });
            }

            if (activeTier !== 'all') {
                items = items.filter(item => item.tier === activeTier);
            }

            if (query !== '') {
                items = items.filter(item => {
                    const haystack = [
                        item.origin_code,
                        item.origin_name,
                        item.destination_code,
                        item.destination_name,
                        item.carrier,
                        item.service_name,
                        item.shipper,
                        item.shipper_country,
                        item.transship,
                        item.tier_label,
                    ].filter(Boolean).join(' ').toLowerCase();
                    return haystack.includes(query);
                });
            }

            items.sort((a, b) => {
                if (a.tier_rank !== b.tier_rank) return a.tier_rank - b.tier_rank;
                if (a.origin_code !== b.origin_code) return a.origin_code.localeCompare(b.origin_code);
                if (a.destination_code !== b.destination_code) return a.destination_code.localeCompare(b.destination_code);
                return a.carrier.localeCompare(b.carrier);
            });

            return { items, origin, dest, query };
        }

        function applySuggestion(item) {
            selectedId = item.id;
            if (originSel) originSel.value = String(item.origin_port_id);
            if (destSel) destSel.value = String(item.destination_port_id);
            if (carrierInp) carrierInp.value = item.carrier || '';

            if (selectedBanner && selectedText) {
                const details = [
                    item.route_chain,
                    item.carrier,
                    item.tier_label,
                    item.service_name ? `Service ${item.service_name}` : null,
                    item.shipper ? `Shipper ${item.shipper}` : null,
                ].filter(Boolean).join(' · ');
                selectedText.textContent = `Dipilih: ${details}`;
                selectedBanner.classList.add('visible');
            }

            renderSuggestions();
        }

        function renderSuggestions() {
            if (!listEl) return;
            const { items, origin, dest, query } = computeItems();

            const hasFilter = Boolean(origin || dest || query !== '' || activeTier !== 'all');
            if (resetFilterBtn) {
                resetFilterBtn.style.display = hasFilter ? 'inline-flex' : 'none';
            }

            if (subtitleEl) {
                if (origin && dest) {
                    subtitleEl.textContent = `Menampilkan saran rute ${origin.code} → ${dest.code} (urutan: Main, Sub, Non-Contract).`;
                } else if (origin) {
                    subtitleEl.textContent = `Menampilkan saran dari ${origin.code} (urutan: Main, Sub, Non-Contract).`;
                } else if (dest) {
                    subtitleEl.textContent = `Menampilkan saran ke ${dest.code} (urutan: Main, Sub, Non-Contract).`;
                } else {
                    subtitleEl.textContent = 'Urutan: Main Contract paling atas, lalu Sub Contract, lalu Non-Contract. Klik untuk isi form.';
                }
            }

            listEl.innerHTML = '';

            if (items.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'form-hint';
                empty.style.padding = '16px 8px';
                empty.style.textAlign = 'center';
                empty.textContent = 'Tidak ada saran shipment yang cocok. Anda tetap dapat mengisi form secara manual.';
                listEl.appendChild(empty);
                return;
            }

            let lastTier = null;
            items.forEach(item => {
                if (item.tier !== lastTier) {
                    const heading = document.createElement('div');
                    heading.className = 'suggest-group-label';
                    heading.textContent = tierMeta[item.tier]?.heading || item.tier_label;
                    listEl.appendChild(heading);
                    lastTier = item.tier;
                }

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'suggest-card' + (selectedId === item.id ? ' selected' : '');
                btn.setAttribute('role', 'listitem');
                btn.dataset.id = item.id;
                btn.dataset.tier = item.tier;

                const top = document.createElement('div');
                top.className = 'suggest-card-top';

                const routeSpan = document.createElement('span');
                routeSpan.className = 'suggest-route';
                routeSpan.textContent = item.route_chain;

                const badge = document.createElement('span');
                badge.className = `badge ${tierMeta[item.tier]?.badge || 'badge-neutral'}`;
                badge.textContent = item.tier_label;

                top.appendChild(routeSpan);
                top.appendChild(badge);

                const meta = document.createElement('div');
                meta.className = 'suggest-meta';

                const carrierSpan = document.createElement('span');
                carrierSpan.className = 'suggest-carrier';
                carrierSpan.textContent = item.carrier;
                meta.appendChild(carrierSpan);

                if (item.service_name) {
                    const svc = document.createElement('span');
                    svc.className = 'mono';
                    svc.textContent = `Service: ${item.service_name}`;
                    meta.appendChild(svc);
                }

                const portNames = document.createElement('span');
                portNames.textContent = `${item.origin_name} → ${item.destination_name}`;
                meta.appendChild(portNames);

                if (item.shipper) {
                    const shipper = document.createElement('span');
                    shipper.textContent = `Shipper: ${item.shipper}`;
                    meta.appendChild(shipper);
                }

                btn.appendChild(top);
                btn.appendChild(meta);
                btn.addEventListener('click', () => applySuggestion(item));
                listEl.appendChild(btn);
            });
        }

        tabBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                activeTier = btn.dataset.tier || 'all';
                tabBtns.forEach(t => {
                    const isActive = t === btn;
                    t.classList.toggle('active', isActive);
                    t.setAttribute('aria-selected', isActive ? 'true' : 'false');
                });
                renderSuggestions();
            });
        });

        searchEl?.addEventListener('input', renderSuggestions);
        originSel?.addEventListener('change', () => {
            selectedId = null;
            selectedBanner?.classList.remove('visible');
            renderSuggestions();
        });
        destSel?.addEventListener('change', () => {
            selectedId = null;
            selectedBanner?.classList.remove('visible');
            renderSuggestions();
        });

        resetFilterBtn?.addEventListener('click', () => {
            selectedId = null;
            activeTier = 'all';
            if (searchEl) searchEl.value = '';
            if (originSel) originSel.value = '';
            if (destSel) destSel.value = '';
            if (carrierInp) carrierInp.value = '';
            selectedBanner?.classList.remove('visible');
            tabBtns.forEach(t => {
                const isAll = t.dataset.tier === 'all';
                t.classList.toggle('active', isAll);
                t.setAttribute('aria-selected', isAll ? 'true' : 'false');
            });
            renderSuggestions();
        });

        clearSelectedBtn?.addEventListener('click', () => {
            selectedId = null;
            if (carrierInp) carrierInp.value = '';
            selectedBanner?.classList.remove('visible');
            renderSuggestions();
        });

        function appendPortOption(selectEl, port, shouldSelect) {
            if (!selectEl) return;
            const opt = document.createElement('option');
            opt.value = String(port.id);
            opt.dataset.code = port.code;
            opt.dataset.name = port.name;
            opt.textContent = `${port.code} - ${port.name} (${port.country})`;
            selectEl.appendChild(opt);
            if (shouldSelect) {
                selectEl.value = String(port.id);
            }
        }

        document.getElementById('openQuickAddPolBtn')?.addEventListener('click', () => {
            window.openQuickAddPortModal?.({
                defaultType: 'origin',
                onCreated(port) {
                    if (port.port_type === 'origin' || port.port_type === 'hub') {
                        appendPortOption(originSel, port, true);
                    }
                    if (port.port_type === 'destination' || port.port_type === 'hub') {
                        appendPortOption(destSel, port, false);
                    }
                    const notice = document.getElementById('quickAddPolNotice');
                    if (notice) {
                        notice.textContent = `${port.code} - ${port.name} ditambahkan ke Master Port dan dipilih.`;
                        notice.style.color = '#065f46';
                        notice.style.fontWeight = '600';
                    }
                    renderSuggestions();
                },
            });
        });

        document.getElementById('openQuickAddPodBtn')?.addEventListener('click', () => {
            window.openQuickAddPortModal?.({
                defaultType: 'destination',
                onCreated(port) {
                    if (port.port_type === 'destination' || port.port_type === 'hub') {
                        appendPortOption(destSel, port, true);
                    }
                    if (port.port_type === 'origin' || port.port_type === 'hub') {
                        appendPortOption(originSel, port, false);
                    }
                    renderSuggestions();
                },
            });
        });

        renderSuggestions();
    })();
</script>
@endpush
