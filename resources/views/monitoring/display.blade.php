<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Display Monitoring Vessel — VessTrack Control Tower</title>
    <meta name="description" content="Display monitoring real-time jadwal kapal import material/part number, peta rute pelayaran, status ETD/ATD/ETA/ATA, dan ticker alert keterlambatan.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/monitoring.css') }}">
</head>
<body>
<header class="tv-header">
    <div class="tv-brand">
        <div class="tv-brand-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 20c2 0 3-1 5-1s3 1 5 1 3-1 5-1 3 1 5 1"/>
                <path d="M4 17l-1.5-5.5L12 8l9.5 3.5L20 17"/>
                <path d="M12 8V3h4l-1.5 2.5L16 8"/>
            </svg>
        </div>
        <div>
            <h1>VESSTRACK — VESSEL IMPORT MONITORING DISPLAY</h1>
            <p>Live Schedule Board · Import Material &amp; Part Number Control Tower · <span id="lastUpdatedText">Update: {{ $payload['generated_at'] }}</span></p>
        </div>
    </div>

    <div class="tv-controls">
        <select id="filterDestination" class="tv-select" aria-label="Filter Pelabuhan Tujuan">
            <option value="">Semua POD</option>
            @foreach($ports->where('port_type', 'destination') as $p)
                <option value="{{ $p->code }}" {{ $selectedPort === $p->code ? 'selected' : '' }}>{{ $p->code }} — {{ $p->name }}</option>
            @endforeach
        </select>

        <select id="filterStatus" class="tv-select" aria-label="Filter Kondisi">
            <option value="" {{ $selectedFilter === '' ? 'selected' : '' }}>Semua Aktif</option>
            <option value="sailing" {{ $selectedFilter === 'sailing' ? 'selected' : '' }}>Berlayar / Transit</option>
            <option value="port" {{ $selectedFilter === 'port' ? 'selected' : '' }}>Tiba POD / Clearance</option>
            <option value="delayed" {{ $selectedFilter === 'delayed' ? 'selected' : '' }}>Hanya Delay</option>
        </select>

        <button type="button" class="tv-btn" id="refreshNowBtn">↻ Sync (<span id="refreshCountdown" class="mono">30</span>s)</button>
        <button type="button" class="tv-btn" id="fullscreenBtn">⛶ Fullscreen</button>
        <div class="tv-clock" id="liveClock">--:--:-- WIB</div>
        <a href="{{ route('dashboard') }}" class="tv-btn primary">← Panel Admin</a>
    </div>
</header>

<main class="tv-main">
    <!-- KPI Strip -->
    <section class="tv-kpis" aria-label="KPI Monitoring Vessel">
        <div class="tv-kpi">
            <div class="tv-kpi-label">Active Shipments</div>
            <div class="tv-kpi-val cyan" id="kpiActive">{{ $payload['kpis']['active_vessels'] }}</div>
        </div>
        <div class="tv-kpi">
            <div class="tv-kpi-label">On Schedule</div>
            <div class="tv-kpi-val emerald" id="kpiOnSchedule">{{ $payload['kpis']['on_schedule'] }}</div>
        </div>
        <div class="tv-kpi">
            <div class="tv-kpi-label">Delayed</div>
            <div class="tv-kpi-val red" id="kpiDelayed">{{ $payload['kpis']['delayed'] }}</div>
        </div>
        <div class="tv-kpi">
            <div class="tv-kpi-label">Sailing / Transit</div>
            <div class="tv-kpi-val cyan" id="kpiSailing">{{ $payload['kpis']['sailing'] }}</div>
        </div>
        <div class="tv-kpi">
            <div class="tv-kpi-label">At POD / Clearance</div>
            <div class="tv-kpi-val emerald" id="kpiPort">{{ $payload['kpis']['arrived_port'] }}</div>
        </div>
        <div class="tv-kpi">
            <div class="tv-kpi-label">Free Storage Urgent</div>
            <div class="tv-kpi-val amber" id="kpiFreeStorage">{{ $payload['kpis']['free_storage_urgent'] }}</div>
        </div>
    </section>

    <!-- Maritime Route Map + Focused Vessel Inspector -->
    <section class="tv-map-section">
        <div class="tv-panel">
            <div class="tv-panel-head">
                <h2 class="tv-panel-title">Peta Jalur Pelayaran Asia – Indonesia (Live Progress)</h2>
                <div class="tv-legend">
                    <span><i class="legend-dot" style="background:#22d3ee;"></i>Sailing</span>
                    <span><i class="legend-dot" style="background:#f59e0b;"></i>Transshipment / Warning</span>
                    <span><i class="legend-dot" style="background:#10b981;"></i>Arrived POD</span>
                    <span><i class="legend-dot" style="background:#ef4444;"></i>Delayed</span>
                </div>
            </div>
            <div class="map-canvas">
                <svg id="maritimeMap" class="map-svg" viewBox="0 0 860 320" role="img" aria-label="Peta Jalur Pelayaran Vessel Import"></svg>
            </div>
        </div>

        <div class="tv-panel">
            <div class="tv-panel-head">
                <h2 class="tv-panel-title">Inspeksi Vessel Terpilih</h2>
                <a id="focusDetailLink" href="#" class="tv-btn" style="padding:4px 10px; font-size:11.5px;">Buka Detail →</a>
            </div>
            <div class="focus-body" id="focusInspector">
                <div style="color:var(--tv-ink-sub);">Klik kapal pada peta atau baris pada tabel untuk melihat detail rute dan manifest part.</div>
            </div>
        </div>
    </section>

    <!-- Live Vessel Arrival & Departure Board -->
    <section class="tv-panel">
        <div class="tv-panel-head">
            <h2 class="tv-panel-title">Live Vessel Import Schedule Board</h2>
            <span class="mono" style="font-size:12px; color:var(--tv-ink-sub);" id="boardCountText">{{ count($payload['shipments']) }} Shipment Aktif</span>
        </div>
        <div class="tv-table-wrap">
            <table class="tv-table">
                <thead>
                    <tr>
                        <th>Shipment / Booking</th>
                        <th>Vessel &amp; Voyage</th>
                        <th>Kontainer</th>
                        <th>Jalur Rute</th>
                        <th>ETD / ATD</th>
                        <th>ETA / REV / ATA</th>
                        <th>Part List</th>
                        <th>Free Storage</th>
                        <th>Progres &amp; Status</th>
                    </tr>
                </thead>
                <tbody id="scheduleBoardBody"></tbody>
            </table>
        </div>
    </section>
</main>

<!-- Bottom Live Alert Ticker -->
<footer class="tv-ticker" aria-live="polite">
    <div class="ticker-label {{ count($payload['alerts']) === 0 ? 'ok' : '' }}" id="tickerBadge">
        <span>●</span>
        <span id="tickerBadgeText">{{ count($payload['alerts']) > 0 ? 'ALERT JADWAL (' . count($payload['alerts']) . ')' : 'ALL SCHEDULES NORMAL' }}</span>
    </div>
    <div class="ticker-track">
        <div class="ticker-items" id="tickerItems"></div>
    </div>
</footer>

<script>
(function () {
    const feedUrl = "{{ route('api.monitoring.feed') }}";
    let state = @json($payload);
    let selectedShipmentId = state.shipments.length ? state.shipments[0].id : null;
    let countdown = 30;

    // Geo projection for East & Southeast Asia -> Indonesia (lng: 95..145, lat: -12..40)
    function project(lat, lng) {
        const minLng = 95, maxLng = 144;
        const minLat = -11, maxLat = 40;
        const x = 44 + ((lng - minLng) / (maxLng - minLng)) * 772;
        const y = 24 + ((maxLat - lat) / (maxLat - minLat)) * 272;
        return { x, y };
    }

    function toneColor(item) {
        if (item.is_delayed) return '#ef4444';
        if (['arrived_pod', 'customs_clearance', 'warehouse_delivery'].includes(item.status)) return '#10b981';
        if (item.status === 'transshipment') return '#f59e0b';
        if (['departed', 'in_transit'].includes(item.status)) return '#22d3ee';
        return '#94a3b8';
    }

    function statusBadgeClass(item) {
        if (item.is_delayed) return 'red';
        if (['arrived_pod', 'completed'].includes(item.status)) return 'emerald';
        if (['transshipment', 'customs_clearance'].includes(item.status)) return 'amber';
        if (['departed', 'in_transit', 'warehouse_delivery'].includes(item.status)) return 'cyan';
        return 'slate';
    }

    function fsBadgeClass(tone) {
        if (tone === 'danger') return 'red';
        if (tone === 'amber') return 'amber';
        if (tone === 'success') return 'emerald';
        return 'slate';
    }

    function interpolateAlongWaypoints(waypoints, progressPct) {
        if (!waypoints || waypoints.length === 0) return { x: 400, y: 160 };
        const pts = waypoints.map(w => project(w.lat, w.lng));
        if (pts.length === 1 || progressPct <= 0) return pts[0];
        if (progressPct >= 100) return pts[pts.length - 1];

        const segLengths = [];
        let total = 0;
        for (let i = 0; i < pts.length - 1; i++) {
            const d = Math.hypot(pts[i + 1].x - pts[i].x, pts[i + 1].y - pts[i].y);
            segLengths.push(d);
            total += d;
        }
        let target = (progressPct / 100) * total;
        for (let i = 0; i < segLengths.length; i++) {
            if (target <= segLengths[i] || i === segLengths.length - 1) {
                const ratio = segLengths[i] > 0 ? target / segLengths[i] : 0;
                return {
                    x: pts[i].x + (pts[i + 1].x - pts[i].x) * ratio,
                    y: pts[i].y + (pts[i + 1].y - pts[i].y) * ratio,
                };
            }
            target -= segLengths[i];
        }
        return pts[pts.length - 1];
    }

    function renderMap() {
        const svg = document.getElementById('maritimeMap');
        const ns = 'http://www.w3.org/2000/svg';
        svg.innerHTML = '';

        // Subtle simplified regional landmass silhouettes for spatial context
        const landmasses = [
            // East China / Korea / Indochina
            'M 60 110 L 145 92 L 210 135 L 250 110 L 340 60 L 470 30 L 560 40 L 565 78 L 495 105 L 430 135 L 330 145 L 265 160 L 210 205 L 160 225 L 145 190 L 115 160 Z',
            // Japan archipelago
            'M 635 68 L 690 46 L 758 34 L 772 52 L 724 72 L 664 88 Z',
            // Taiwan
            'M 438 118 L 448 112 L 452 132 L 442 136 Z',
            // Philippines
            'M 472 150 L 502 152 L 516 198 L 490 212 L 472 184 Z',
            // Sumatra
            'M 95 210 L 148 242 L 195 278 L 178 290 L 122 260 L 82 224 Z',
            // Java
            'M 196 286 L 280 292 L 346 298 L 344 308 L 268 304 L 194 297 Z',
            // Kalimantan / Borneo
            'M 255 216 L 325 204 L 352 240 L 322 268 L 262 258 Z',
            // Sulawesi
            'M 378 228 L 414 224 L 406 258 L 382 268 Z',
        ];

        landmasses.forEach(d => {
            const p = document.createElementNS(ns, 'path');
            p.setAttribute('d', d);
            p.setAttribute('fill', '#132a42');
            p.setAttribute('stroke', 'rgba(148,163,184,0.22)');
            p.setAttribute('stroke-width', '1');
            svg.appendChild(p);
        });

        // Draw shipping routes
        state.shipments.forEach(item => {
            if (!item.waypoints || item.waypoints.length < 2) return;
            const pts = item.waypoints.map(w => project(w.lat, w.lng));
            let d = `M ${pts[0].x.toFixed(1)} ${pts[0].y.toFixed(1)}`;
            for (let i = 1; i < pts.length; i++) {
                const mx = (pts[i - 1].x + pts[i].x) / 2;
                const my = (pts[i - 1].y + pts[i].y) / 2 + 12;
                d += ` Q ${mx.toFixed(1)} ${my.toFixed(1)} ${pts[i].x.toFixed(1)} ${pts[i].y.toFixed(1)}`;
            }
            const isSel = item.id === selectedShipmentId;
            const path = document.createElementNS(ns, 'path');
            path.setAttribute('d', d);
            path.setAttribute('fill', 'none');
            path.setAttribute('stroke', toneColor(item));
            path.setAttribute('stroke-width', isSel ? '2.8' : '1.5');
            path.setAttribute('stroke-opacity', isSel ? '0.95' : '0.45');
            path.setAttribute('stroke-dasharray', item.is_delayed ? '6 4' : (isSel ? '' : '4 4'));
            svg.appendChild(path);
        });

        // Draw ports with smart non-overlapping label offsets
        const labelOffsets = {
            CNSHA: { dx: 8, dy: -6, anchor: 'start' },
            CNNGB: { dx: -8, dy: 11, anchor: 'end' },
            JPYOK: { dx: 8, dy: -4, anchor: 'start' },
            JPNGO: { dx: -8, dy: 11, anchor: 'end' },
            KRPUS: { dx: -8, dy: -5, anchor: 'end' },
            TWKHH: { dx: 8, dy: 4, anchor: 'start' },
            CNSZX: { dx: -8, dy: 4, anchor: 'end' },
            SGSIN: { dx: 8, dy: 4, anchor: 'start' },
            MYPKG: { dx: -8, dy: -4, anchor: 'end' },
            IDTPP: { dx: -8, dy: 14, anchor: 'end' },
            IDSUB: { dx: 8, dy: 13, anchor: 'start' },
        };

        state.ports.forEach(port => {
            if (port.lat == null || port.lng == null) return;
            const { x, y } = project(port.lat, port.lng);
            const isDest = port.port_type === 'destination';
            const isHub = port.port_type === 'hub';
            const off = labelOffsets[port.code] || { dx: 7, dy: -4, anchor: 'start' };

            const dot = document.createElementNS(ns, 'circle');
            dot.setAttribute('cx', x);
            dot.setAttribute('cy', y);
            dot.setAttribute('r', isDest ? '4.5' : (isHub ? '4' : '3'));
            dot.setAttribute('fill', isDest ? '#10b981' : (isHub ? '#f59e0b' : '#cbd5e1'));
            dot.setAttribute('stroke', '#07121e');
            dot.setAttribute('stroke-width', '1.5');
            svg.appendChild(dot);

            const label = document.createElementNS(ns, 'text');
            label.setAttribute('x', x + off.dx);
            label.setAttribute('y', y + off.dy);
            label.setAttribute('text-anchor', off.anchor);
            label.setAttribute('fill', isDest ? '#6ee7b7' : '#94a3b8');
            label.setAttribute('font-size', isDest ? '10.5' : '9.5');
            label.setAttribute('font-family', 'JetBrains Mono, monospace');
            label.setAttribute('font-weight', isDest ? '700' : '600');
            label.textContent = port.code;
            svg.appendChild(label);
        });

        // Draw active vessel markers (draw selected last so it stays on top)
        const orderedShipments = [...state.shipments].sort((a, b) => (a.id === selectedShipmentId ? 1 : (b.id === selectedShipmentId ? -1 : 0)));
        orderedShipments.forEach((item, idx) => {
            const pos = interpolateAlongWaypoints(item.waypoints, item.progress);
            const jitterX = (idx % 3 - 1) * 4;
            const jitterY = (Math.floor(idx / 3) % 2) * 4;
            const cx = pos.x + jitterX;
            const cy = pos.y + jitterY;
            const color = toneColor(item);
            const isSel = item.id === selectedShipmentId;

            const g = document.createElementNS(ns, 'g');
            g.style.cursor = 'pointer';
            g.addEventListener('click', () => {
                selectedShipmentId = item.id;
                renderAll();
            });

            if (isSel || item.is_delayed) {
                const ring = document.createElementNS(ns, 'circle');
                ring.setAttribute('cx', cx);
                ring.setAttribute('cy', cy);
                ring.setAttribute('r', isSel ? '12' : '9.5');
                ring.setAttribute('fill', color);
                ring.setAttribute('fill-opacity', '0.22');
                g.appendChild(ring);
            }

            const marker = document.createElementNS(ns, 'circle');
            marker.setAttribute('cx', cx);
            marker.setAttribute('cy', cy);
            marker.setAttribute('r', isSel ? '6.5' : '5');
            marker.setAttribute('fill', color);
            marker.setAttribute('stroke', '#ffffff');
            marker.setAttribute('stroke-width', isSel ? '2' : '1.2');
            g.appendChild(marker);

            if (isSel) {
                const pillW = 94;
                const pillH = 18;
                const pillX = Math.min(758, Math.max(8, cx - pillW / 2));
                const pillY = Math.max(6, cy - 26);

                const bg = document.createElementNS(ns, 'rect');
                bg.setAttribute('x', pillX);
                bg.setAttribute('y', pillY);
                bg.setAttribute('width', pillW);
                bg.setAttribute('height', pillH);
                bg.setAttribute('rx', '5');
                bg.setAttribute('fill', '#07121e');
                bg.setAttribute('fill-opacity', '0.92');
                bg.setAttribute('stroke', color);
                bg.setAttribute('stroke-width', '1');
                g.appendChild(bg);

                const tag = document.createElementNS(ns, 'text');
                tag.setAttribute('x', pillX + pillW / 2);
                tag.setAttribute('y', pillY + 12.5);
                tag.setAttribute('text-anchor', 'middle');
                tag.setAttribute('fill', '#ffffff');
                tag.setAttribute('font-size', '10');
                tag.setAttribute('font-family', 'JetBrains Mono, monospace');
                tag.setAttribute('font-weight', '700');
                tag.textContent = item.shipment_code;
                g.appendChild(tag);
            }

            svg.appendChild(g);
        });
    }

    function renderFocus() {
        const box = document.getElementById('focusInspector');
        const link = document.getElementById('focusDetailLink');
        const item = state.shipments.find(s => s.id === selectedShipmentId) || state.shipments[0];

        if (!item) {
            link.style.display = 'none';
            box.innerHTML = '<div style="color:var(--tv-ink-sub);">Tidak ada shipment aktif pada filter ini.</div>';
            return;
        }

        selectedShipmentId = item.id;
        link.style.display = 'inline-flex';
        link.href = item.detail_url;

        const delayBanner = item.is_delayed
            ? `<div style="background:rgba(239,68,68,0.16); border:1px solid rgba(239,68,68,0.35); color:#fecaca; padding:8px 10px; border-radius:8px; font-size:12px;">
                    <strong>DELAY +${item.delay_days} HARI:</strong> ${item.delay_reason || 'Keterlambatan jadwal terdeteksi.'}
               </div>`
            : '';

        box.innerHTML = `
            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                <div>
                    <div class="mono" style="font-size:15px; font-weight:800; color:#22d3ee;">${item.shipment_code}</div>
                    <div style="font-size:14px; font-weight:700; color:#fff;">${item.vessel_name} <span style="color:var(--tv-ink-sub); font-weight:500;">${item.voyage_number}</span></div>
                </div>
                <span class="tv-badge ${statusBadgeClass(item)}">${item.status_label}</span>
            </div>
            ${delayBanner}
            <div class="focus-kv">
                <div class="focus-box">
                    <div class="focus-box-label">Jalur Rute</div>
                    <div class="focus-box-val mono">${item.route_chain}</div>
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">Kontainer / Booking</div>
                    <div class="focus-box-val mono">${item.container_spec} · ${item.booking_number}</div>
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">${item.atd_formatted ? 'ATD Aktual' : 'ETD Origin'}</div>
                    <div class="focus-box-val mono">${item.atd_formatted || item.etd_formatted}</div>
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">${item.ata_formatted ? 'ATA POD' : (item.revised_eta_formatted ? 'Revised ETA' : 'ETA POD')}</div>
                    <div class="focus-box-val mono" style="${item.revised_eta_formatted ? 'color:#fca5a5;' : ''}">${item.ata_formatted || item.revised_eta_formatted || item.eta_formatted}</div>
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">Part Manifest</div>
                    <div class="focus-box-val">${item.parts_count} Part (${item.parts_preview.join(', ') || 'Draft'})</div>
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">Free Storage</div>
                    <div class="focus-box-val"><span class="tv-badge ${fsBadgeClass(item.free_storage_badge.tone)}">${item.free_storage_badge.label}</span></div>
                </div>
            </div>
            <div>
                <div style="display:flex; justify-content:space-between; font-size:11.5px; color:var(--tv-ink-sub); margin-bottom:4px;">
                    <span>Voyage Progress</span>
                    <strong class="mono" style="color:#fff;">${item.progress}%</strong>
                </div>
                <div class="tv-progress" style="width:100%; height:8px;">
                    <div class="tv-progress-bar ${item.is_delayed ? 'delayed' : (item.progress >= 100 ? 'done' : '')}" style="width:${item.progress}%;"></div>
                </div>
            </div>
        `;
    }

    function renderTable() {
        const tbody = document.getElementById('scheduleBoardBody');
        document.getElementById('boardCountText').textContent = `${state.shipments.length} Shipment Aktif`;

        if (!state.shipments.length) {
            tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding:32px; color:var(--tv-ink-sub);">Tidak ada vessel aktif yang sesuai filter.</td></tr>';
            return;
        }

        tbody.innerHTML = state.shipments.map(item => {
            const trClass = [
                item.id === selectedShipmentId ? 'selected' : '',
                item.is_delayed ? 'delayed-row' : '',
            ].join(' ');
            const etaDisplay = item.ata_formatted
                ? `<span style="color:#34d399;">ATA ${item.ata_formatted}</span>`
                : (item.revised_eta_formatted
                    ? `<div style="color:#fca5a5; font-weight:700;">REV ${item.revised_eta_formatted}</div><div style="color:var(--tv-ink-sub); font-size:11px; text-decoration:line-through;">ETA ${item.eta_formatted}</div>`
                    : `<span>ETA ${item.eta_formatted}</span>`);

            return `
                <tr class="${trClass}" data-id="${item.id}">
                    <td>
                        <div class="mono" style="font-weight:800; color:#ffffff;">${item.shipment_code}</div>
                        <div class="mono" style="font-size:11.5px; color:var(--tv-ink-sub);">${item.booking_number}</div>
                    </td>
                    <td>
                        <div style="font-weight:700; color:#fff;">${item.vessel_name}</div>
                        <div style="font-size:11.5px; color:var(--tv-ink-sub);">${item.carrier} · ${item.voyage_number}</div>
                    </td>
                    <td class="mono" style="font-size:12px;">
                        <div style="font-weight:700;">${item.container_spec}</div>
                        <div style="font-size:11px; color:var(--tv-ink-sub); max-width:155px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${item.container_number}</div>
                    </td>
                    <td class="mono" style="font-weight:700; color:#67e8f9; font-size:12px;">${item.route_chain}</td>
                    <td class="mono" style="font-size:12px; white-space:nowrap;">
                        ${item.atd_formatted ? `<span style="color:#67e8f9;">ATD ${item.atd_formatted}</span>` : `ETD ${item.etd_formatted}`}
                    </td>
                    <td class="mono" style="font-size:12px; white-space:nowrap;">${etaDisplay}</td>
                    <td style="font-size:12px;">
                        <div style="font-weight:700;">${item.parts_count} Part</div>
                        <div class="mono" style="font-size:11px; color:var(--tv-ink-sub);">${item.parts_preview.slice(0, 2).join(', ') || 'Draft'}</div>
                    </td>
                    <td>
                        <span class="tv-badge ${fsBadgeClass(item.free_storage_badge.tone)}">${item.free_storage_badge.label}</span>
                        ${item.free_storage_end ? `<div class="mono" style="font-size:11px; color:var(--tv-ink-sub); margin-top:2px;">s/d ${item.free_storage_end}</div>` : ''}
                    </td>
                    <td>
                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                            <span class="tv-badge ${statusBadgeClass(item)}">${item.status_short}</span>
                            ${item.is_delayed ? `<span class="tv-badge red">DELAY +${item.delay_days}H</span>` : ''}
                        </div>
                        <div class="tv-progress">
                            <div class="tv-progress-bar ${item.is_delayed ? 'delayed' : (item.progress >= 100 ? 'done' : '')}" style="width:${item.progress}%;"></div>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        tbody.querySelectorAll('tr[data-id]').forEach(row => {
            row.addEventListener('click', () => {
                selectedShipmentId = Number(row.dataset.id);
                renderAll();
            });
        });
    }

    function renderKpisAndTicker() {
        document.getElementById('kpiActive').textContent = state.kpis.active_vessels;
        document.getElementById('kpiOnSchedule').textContent = state.kpis.on_schedule;
        document.getElementById('kpiDelayed').textContent = state.kpis.delayed;
        document.getElementById('kpiSailing').textContent = state.kpis.sailing;
        document.getElementById('kpiPort').textContent = state.kpis.arrived_port;
        document.getElementById('kpiFreeStorage').textContent = state.kpis.free_storage_urgent;
        document.getElementById('lastUpdatedText').textContent = `Update: ${state.generated_at}`;

        const badge = document.getElementById('tickerBadge');
        const badgeText = document.getElementById('tickerBadgeText');
        const track = document.getElementById('tickerItems');

        if (!state.alerts.length) {
            badge.classList.add('ok');
            badgeText.textContent = 'ALL SCHEDULES NORMAL';
            track.innerHTML = '<span class="ticker-item">Tidak ada delay atau peringatan cut-off / free storage saat ini. Seluruh vessel berlayar sesuai jadwal.</span>';
            track.style.animation = 'none';
            return;
        }

        badge.classList.remove('ok');
        badgeText.textContent = `ALERT JADWAL (${state.alerts.length})`;
        const html = state.alerts.map(a => `
            <span class="ticker-item">
                <span class="tv-badge ${a.severity === 'critical' ? 'red' : 'amber'}">${a.type_label.toUpperCase()}</span>
                <strong class="mono">${a.shipment_code || ''}</strong>
                <span>${a.title} — ${a.message}</span>
            </span>
        `).join('');
        // Duplicate for seamless marquee loop
        track.innerHTML = html + html;
        track.style.animation = '';
    }

    function renderAll() {
        renderKpisAndTicker();
        renderMap();
        renderFocus();
        renderTable();
    }

    async function fetchFeed() {
        const dest = document.getElementById('filterDestination').value;
        const filter = document.getElementById('filterStatus').value;
        const params = new URLSearchParams();
        if (dest) params.set('destination', dest);
        if (filter) params.set('filter', filter);

        try {
            const res = await fetch(`${feedUrl}?${params.toString()}`, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            state = await res.json();
            countdown = 30;
            renderAll();
        } catch (e) {
            console.error('Monitoring refresh error', e);
        }
    }

    function updateClock() {
        const now = new Date();
        const text = now.toLocaleTimeString('id-ID', {
            timeZone: 'Asia/Jakarta',
            hour12: false,
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        });
        document.getElementById('liveClock').textContent = `${text} WIB`;
    }

    document.getElementById('filterDestination').addEventListener('change', fetchFeed);
    document.getElementById('filterStatus').addEventListener('change', fetchFeed);
    document.getElementById('refreshNowBtn').addEventListener('click', fetchFeed);
    document.getElementById('fullscreenBtn').addEventListener('click', () => {
        if (!document.fullscreenElement) {
            document.documentElement.requestFullscreen?.();
        } else {
            document.exitFullscreen?.();
        }
    });

    setInterval(() => {
        updateClock();
        countdown--;
        if (countdown <= 0) {
            fetchFeed();
        }
        document.getElementById('refreshCountdown').textContent = countdown;
    }, 1000);

    updateClock();
    renderAll();
})();
</script>
</body>
</html>
