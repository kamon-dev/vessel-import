<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Monitoring 2 (Full Map) - VessTrack Control Tower</title>
    <meta name="description" content="Display monitoring 2 peta layar penuh jadwal kapal import, posisi AIS, ETA port tujuan (DD-MMM-YYYY), dan ticker alert keterlambatan.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="{{ asset('css/monitoring.css') }}">
</head>
<body class="tv2-mode">
<header class="tv2-header">
    <div class="tv-brand">
        <div class="tv-brand-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 20c2 0 3-1 5-1s3 1 5 1 3-1 5-1 3 1 5 1"/>
                <path d="M4 17l-1.5-5.5L12 8l9.5 3.5L20 17"/>
                <path d="M12 8V3h4l-1.5 2.5L16 8"/>
            </svg>
        </div>
        <div style="min-width:0;">
            <h1>VESSTRACK MONITORING 2</h1>
            <p><span id="lastUpdatedText">Update: {{ $payload['generated_at'] }}</span></p>
        </div>
    </div>

    <div class="tv-controls">
        <select id="filterDestination" class="tv-select" aria-label="Filter Pelabuhan Tujuan">
            <option value="">Semua POD</option>
            @foreach($ports->where('port_type', 'destination') as $p)
                <option value="{{ $p->code }}" {{ $selectedPort === $p->code ? 'selected' : '' }}>{{ $p->code }} - {{ $p->name }}</option>
            @endforeach
        </select>

        <select id="filterStatus" class="tv-select" aria-label="Filter Kondisi">
            <option value="" {{ $selectedFilter === '' ? 'selected' : '' }}>Semua Aktif</option>
            <option value="sailing" {{ $selectedFilter === 'sailing' ? 'selected' : '' }}>Berlayar / Transit</option>
            <option value="port" {{ $selectedFilter === 'port' ? 'selected' : '' }}>Tiba POD / Clearance</option>
            <option value="delayed" {{ $selectedFilter === 'delayed' ? 'selected' : '' }}>Hanya Delay</option>
        </select>

        <button type="button" class="tv-btn ais" id="syncAisBtn" title="Tarik posisi AIS aktual kapal dari VesselAPI.com (1 batch API call)">
            ● Sync AIS
        </button>
        <button type="button" class="tv-btn" id="refreshNowBtn">↻ Sync (<span id="refreshCountdown" class="mono">30</span>s)</button>
        <button type="button" class="tv-btn" id="fullscreenBtn">⛶ Fullscreen</button>
        <div class="tv-clock" id="liveClock">--:--:-- WIB</div>
        <a href="{{ route('dashboard') }}" class="tv-btn primary">← Panel Admin</a>
    </div>
</header>

<main class="tv2-main">
    <div class="tv2-map-bar">
        <h2 class="tv-panel-title">
            Peta Jalur Pelayaran Asia - Indonesia
            <span id="mapAisSummary" class="mono" style="font-size:11px; color:#6ee7b7; font-weight:700; margin-left:6px;"></span>
        </h2>
        <div class="tv-legend">
            <span><i class="legend-dot" style="background:#4f6ef7; border:1.5px solid #fff;"></i>Port Awal</span>
            <span><i class="legend-dot" style="background:#f59e0b; border:1.5px solid #fff;"></i>Port Transit</span>
            <span><i class="legend-dot" style="background:#10b981; border:1.5px solid #fff;"></i>Port Tujuan</span>
            <span>
                <i class="legend-ship" style="color:#22d3ee;" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="12" height="12" fill="currentColor" style="transform:rotate(32deg);">
                        <path d="M12 2L20 22L12 15.5L4 22Z"/>
                    </svg>
                </i>Sailing
            </span>
            <span><i class="legend-dot" style="background:#ef4444;"></i>Delayed</span>
        </div>
    </div>

    <div class="tv2-map-stage">
        <div id="aisToast" class="tv-ais-toast tv2-toast-float" role="status" aria-live="polite">
            <span id="aisToastMsg"></span>
            <button type="button" class="ais-mini-btn" id="closeAisToastBtn">Tutup</button>
        </div>

        <div id="maritimeMap" class="map-leaflet" role="region" aria-label="Peta Full Screen Jalur Pelayaran Vessel Import"></div>

        <!-- Simple Floating Status & Selected Vessel Overlay (Top-Right inside Map) -->
        <aside class="tv2-overlay" id="mapOverlayCard" aria-label="Ringkasan Status dan Vessel Terpilih">
            <div class="tv2-overlay-head">
                <span class="tv2-overlay-title">Ringkasan Kapal</span>
                <div style="display:flex; align-items:center; gap:6px;">
                    <span class="mono" id="overlayCounter" style="font-size:10.5px; color:var(--tv-ink-sub);"></span>
                    <button type="button" class="ais-mini-btn" id="toggleOverlayBtn" aria-expanded="true" aria-label="Ciutkan panel ringkasan">−</button>
                </div>
            </div>
            <div class="tv2-overlay-body">
                <div class="tv2-mini-kpis" aria-label="Jumlah Status Kapal">
                    <div class="tv2-mini-kpi">
                        <div class="tv2-mini-kpi-label">Aktif</div>
                        <div class="tv2-mini-kpi-val cyan" id="kpiActive">{{ $payload['kpis']['active_vessels'] }}</div>
                    </div>
                    <div class="tv2-mini-kpi">
                        <div class="tv2-mini-kpi-label">Sailing</div>
                        <div class="tv2-mini-kpi-val cyan" id="kpiSailing">{{ $payload['kpis']['sailing'] }}</div>
                    </div>
                    <div class="tv2-mini-kpi">
                        <div class="tv2-mini-kpi-label">Delay</div>
                        <div class="tv2-mini-kpi-val red" id="kpiDelayed">{{ $payload['kpis']['delayed'] }}</div>
                    </div>
                    <div class="tv2-mini-kpi">
                        <div class="tv2-mini-kpi-label">POD</div>
                        <div class="tv2-mini-kpi-val emerald" id="kpiPort">{{ $payload['kpis']['arrived_port'] }}</div>
                    </div>
                </div>

                <div class="tv2-vessel-card" id="focusOverlayBody">
                    <div style="font-size:11.5px; color:var(--tv-ink-sub);">Klik kapal pada peta untuk melihat ringkasan.</div>
                </div>
            </div>
        </aside>
    </div>
</main>

<!-- Bottom Live Alert Ticker (Preserved) -->
<footer class="tv-ticker" aria-live="polite">
    <div class="ticker-label {{ count($payload['alerts']) === 0 ? 'ok' : '' }}" id="tickerBadge">
        <span>●</span>
        <span id="tickerBadgeText">{{ count($payload['alerts']) > 0 ? 'ALERT JADWAL (' . count($payload['alerts']) . ')' : 'ALL SCHEDULES NORMAL' }}</span>
    </div>
    <div class="ticker-track">
        <div class="ticker-items" id="tickerItems"></div>
    </div>
</footer>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(function () {
    const feedUrl = "{{ route('api.monitoring.feed', [], false) }}";
    const syncAisAllUrl = "{{ route('monitoring.sync-ais', [], false) }}";
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let state = @json($payload);
    let selectedShipmentId = state.shipments.length ? state.shipments[0].id : null;
    let countdown = 30;
    let map = null;
    let routesLayer = null;
    let portsLayer = null;
    let vesselsLayer = null;
    let hasInitialFit = false;
    let vesselPositionsById = new Map();
    let tracksById = new Map();

    const SEA_GRAPH_NODES = {
        JP_E:     [34.3, 139.6],
        JP_MID:   [33.3, 135.8],
        JP_SW:    [30.8, 131.5],
        KR_ST:    [34.3, 129.0],
        YELLOW:   [35.2, 122.8],
        ECS_N:    [30.4, 123.3],
        ECS_S:    [26.5, 121.6],
        TW_ST:    [23.8, 119.3],
        TW_S:     [21.6, 119.6],
        LUZON_ST: [21.0, 121.0],
        HK_OFF:   [21.6, 114.6],
        VN_N:     [19.5, 108.2],
        HAINAN_S: [17.4, 109.8],
        SCS_N:    [18.0, 114.2],
        SCS_M:    [12.6, 112.0],
        SCS_S:    [7.5,  109.0],
        VN_S:     [9.8,  107.6],
        TH_GULF:  [11.4, 101.0],
        TH_S:     [7.8,  103.0],
        MY_E:     [4.2,  104.6],
        SG_E:     [1.30, 104.45],
        SG_W:     [1.16, 103.65],
        MLC_S:    [1.90, 102.35],
        MLC_M:    [2.85, 101.15],
        MLC_N:    [4.90, 99.60],
        NATUNA_W: [3.2,  106.4],
        RIAU_E:   [0.4,  105.3],
        KRM_N:    [0.6,  107.0],
        GASPAR_N: [-0.8, 106.4],
        GASPAR_S: [-2.7, 107.15],
        KRM_M:    [-1.8, 108.7],
        KRM_S:    [-3.9, 109.2],
        JAVA_W:   [-5.2, 107.0],
        JAVA_M:   [-5.8, 110.4],
        JAVA_E:   [-6.6, 112.75],
        MKSR_S:   [-5.4, 118.4],
    };

    const SEA_GRAPH_EDGES = [
        ['JP_E', 'JP_MID'], ['JP_MID', 'JP_SW'], ['JP_SW', 'LUZON_ST'], ['JP_SW', 'ECS_N'],
        ['YELLOW', 'ECS_N'], ['KR_ST', 'ECS_N'], ['ECS_N', 'ECS_S'], ['ECS_S', 'TW_ST'],
        ['TW_ST', 'TW_S'], ['TW_S', 'LUZON_ST'], ['TW_ST', 'HK_OFF'], ['TW_S', 'HK_OFF'],
        ['TW_S', 'SCS_N'], ['LUZON_ST', 'SCS_N'], ['HK_OFF', 'SCS_N'], ['VN_N', 'HAINAN_S'],
        ['HAINAN_S', 'SCS_N'], ['HAINAN_S', 'SCS_M'], ['SCS_N', 'SCS_M'], ['SCS_M', 'SCS_S'],
        ['SCS_S', 'VN_S'], ['SCS_S', 'NATUNA_W'], ['SCS_S', 'MY_E'], ['TH_GULF', 'TH_S'],
        ['TH_S', 'MY_E'], ['MY_E', 'SG_E'], ['MY_E', 'NATUNA_W'], ['NATUNA_W', 'SG_E'],
        ['NATUNA_W', 'KRM_N'], ['SG_E', 'SG_W'], ['SG_W', 'MLC_S'], ['MLC_S', 'MLC_M'],
        ['MLC_M', 'MLC_N'], ['SG_E', 'RIAU_E'], ['RIAU_E', 'GASPAR_N'], ['RIAU_E', 'KRM_N'],
        ['KRM_N', 'GASPAR_N'], ['GASPAR_N', 'GASPAR_S'], ['GASPAR_S', 'JAVA_W'],
        ['KRM_N', 'KRM_M'], ['KRM_M', 'KRM_S'], ['KRM_S', 'JAVA_W'], ['KRM_S', 'JAVA_M'],
        ['JAVA_W', 'JAVA_M'], ['JAVA_M', 'JAVA_E'], ['JAVA_E', 'MKSR_S'],
    ];

    function geoDegDist(a, b) {
        const avgLatRad = ((a[0] + b[0]) / 2) * (Math.PI / 180);
        const dLat = b[0] - a[0];
        const dLng = (b[1] - a[1]) * Math.cos(avgLatRad);
        return Math.hypot(dLat, dLng);
    }

    const SEA_GRAPH_ADJ = (() => {
        const adj = {};
        Object.keys(SEA_GRAPH_NODES).forEach(k => { adj[k] = []; });
        SEA_GRAPH_EDGES.forEach(([u, v]) => {
            const w = geoDegDist(SEA_GRAPH_NODES[u], SEA_GRAPH_NODES[v]);
            adj[u].push({ to: v, w });
            adj[v].push({ to: u, w });
        });
        return adj;
    })();

    function findAnchorNodes(pt) {
        const ranked = Object.entries(SEA_GRAPH_NODES)
            .map(([id, coord]) => ({ id, dist: geoDegDist(pt, coord) }))
            .sort((a, b) => a.dist - b.dist);
        if (!ranked.length || ranked[0].dist > 20) return [];
        const anchors = [ranked[0]];
        if (ranked[1] && ranked[1].dist <= 0.9) anchors.push(ranked[1]);
        return anchors;
    }

    function findSeaRouteBetween(fromPt, toPt) {
        if (geoDegDist(fromPt, toPt) < 1.2) return [];
        const startAnchors = findAnchorNodes(fromPt);
        const endAnchors = findAnchorNodes(toPt);
        if (!startAnchors.length || !endAnchors.length) {
            const midLat = (fromPt[0] + toPt[0]) / 2;
            const midLng = (fromPt[1] + toPt[1]) / 2;
            return [[midLat - (toPt[1] - fromPt[1]) * 0.08, midLng + (toPt[0] - fromPt[0]) * 0.08]];
        }

        const dist = { __START__: 0 };
        const prev = {};
        const unvisited = new Set(['__START__', '__END__', ...Object.keys(SEA_GRAPH_NODES)]);
        const endMap = new Map(endAnchors.map(a => [a.id, a.dist]));

        while (unvisited.size > 0) {
            let cur = null;
            let best = Infinity;
            unvisited.forEach(node => {
                const d = dist[node] ?? Infinity;
                if (d < best) { best = d; cur = node; }
            });
            if (cur === null || cur === '__END__' || best === Infinity) break;
            unvisited.delete(cur);

            const neighbors = [];
            if (cur === '__START__') {
                startAnchors.forEach(a => neighbors.push({ to: a.id, w: a.dist }));
            } else {
                (SEA_GRAPH_ADJ[cur] || []).forEach(n => neighbors.push(n));
                if (endMap.has(cur)) neighbors.push({ to: '__END__', w: endMap.get(cur) });
            }

            neighbors.forEach(({ to, w }) => {
                if (!unvisited.has(to)) return;
                const alt = best + w;
                if (alt < (dist[to] ?? Infinity)) {
                    dist[to] = alt;
                    prev[to] = cur;
                }
            });
        }

        if (!prev.__END__) return [];
        const nodeIds = [];
        let cursor = prev.__END__;
        while (cursor && cursor !== '__START__') {
            nodeIds.push(cursor);
            cursor = prev[cursor];
        }
        nodeIds.reverse();
        return nodeIds.map(id => SEA_GRAPH_NODES[id]);
    }

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function toneColor(item) {
        if (item.is_delayed) return '#ef4444';
        if (['arrived_pod', 'customs_clearance', 'warehouse_delivery'].includes(item.status)) return '#10b981';
        if (item.status === 'transshipment') return '#f59e0b';
        if (['departed', 'in_transit'].includes(item.status)) return '#22d3ee';
        return '#60a5fa';
    }

    function statusBadgeClass(item) {
        if (item.is_delayed) return 'red';
        if (['arrived_pod', 'completed'].includes(item.status)) return 'emerald';
        if (['transshipment', 'customs_clearance'].includes(item.status)) return 'amber';
        if (['departed', 'in_transit', 'warehouse_delivery'].includes(item.status)) return 'cyan';
        return 'slate';
    }

    function smoothLatLngs(points, stepsPerSegment = 6) {
        if (points.length < 3) return points;
        const out = [points[0]];
        const alpha = 0.5;
        const dist = (a, b) => Math.hypot(b[0] - a[0], b[1] - a[1]);
        for (let i = 0; i < points.length - 1; i++) {
            const p0 = points[Math.max(0, i - 1)];
            const p1 = points[i];
            const p2 = points[i + 1];
            const p3 = points[Math.min(points.length - 1, i + 2)];
            const d01 = Math.max(dist(p0, p1), 1e-4);
            const d12 = Math.max(dist(p1, p2), 1e-4);
            const d23 = Math.max(dist(p2, p3), 1e-4);
            const t0 = 0;
            const t1 = t0 + Math.pow(d01, alpha);
            const t2 = t1 + Math.pow(d12, alpha);
            const t3 = t2 + Math.pow(d23, alpha);
            for (let s = 1; s <= stepsPerSegment; s++) {
                const t = t1 + ((t2 - t1) * s) / stepsPerSegment;
                const blend = (a, b, ta, tb) => {
                    const denom = tb - ta || 1;
                    return [((tb - t) / denom) * a[0] + ((t - ta) / denom) * b[0], ((tb - t) / denom) * a[1] + ((t - ta) / denom) * b[1]];
                };
                const A1 = blend(p0, p1, t0, t1);
                const A2 = blend(p1, p2, t1, t2);
                const A3 = blend(p2, p3, t2, t3);
                const B1 = blend(A1, A2, t0, t2);
                const B2 = blend(A2, A3, t1, t3);
                out.push(blend(B1, B2, t1, t2));
            }
        }
        return out;
    }

    function buildMaritimeTrack(waypoints) {
        if (!waypoints || waypoints.length === 0) return [];
        const valid = waypoints.filter(w => w.lat != null && w.lng != null);
        if (valid.length === 0) return [];
        if (valid.length === 1) return [[valid[0].lat, valid[0].lng]];

        const raw = [[valid[0].lat, valid[0].lng]];
        for (let i = 0; i < valid.length - 1; i++) {
            const fromPt = [valid[i].lat, valid[i].lng];
            const toPt = [valid[i + 1].lat, valid[i + 1].lng];
            findSeaRouteBetween(fromPt, toPt).forEach(pt => {
                const last = raw[raw.length - 1];
                if (!last || geoDegDist(last, pt) > 0.15) raw.push(pt);
            });
            raw.push(toPt);
        }
        return smoothLatLngs(raw, 5);
    }

    function computeBearingDeg(fromPt, toPt) {
        if (!fromPt || !toPt) return 0;
        const avgLatRad = ((fromPt[0] + toPt[0]) / 2) * (Math.PI / 180);
        const dLat = toPt[0] - fromPt[0];
        const dLng = (toPt[1] - fromPt[1]) * Math.cos(avgLatRad);
        if (Math.abs(dLat) < 1e-6 && Math.abs(dLng) < 1e-6) return 0;
        return Math.atan2(dLng, dLat) * (180 / Math.PI);
    }

    function sliceTrackAtProgress(latlngs, progressPct) {
        if (!latlngs || latlngs.length === 0) {
            return { point: [6.0, 112.0], completed: [], remaining: [], bearingDeg: 0, progressPct: 0 };
        }
        if (latlngs.length === 1 || progressPct <= 0) {
            const bearingDeg = latlngs.length > 1 ? computeBearingDeg(latlngs[0], latlngs[Math.min(2, latlngs.length - 1)]) : 0;
            return { point: latlngs[0], completed: [], remaining: latlngs, bearingDeg, progressPct: 0 };
        }
        if (progressPct >= 100) {
            const last = latlngs[latlngs.length - 1];
            const prev = latlngs[Math.max(0, latlngs.length - 3)];
            return { point: last, completed: latlngs, remaining: [last], bearingDeg: computeBearingDeg(prev, last), progressPct: 100 };
        }

        const segLengths = [];
        let total = 0;
        for (let i = 0; i < latlngs.length - 1; i++) {
            const d = geoDegDist(latlngs[i], latlngs[i + 1]);
            segLengths.push(d);
            total += d;
        }
        let target = (progressPct / 100) * total;
        const completed = [latlngs[0]];
        for (let i = 0; i < segLengths.length; i++) {
            if (target <= segLengths[i] || i === segLengths.length - 1) {
                const ratio = segLengths[i] > 0 ? target / segLengths[i] : 0;
                const pt = [
                    latlngs[i][0] + (latlngs[i + 1][0] - latlngs[i][0]) * ratio,
                    latlngs[i][1] + (latlngs[i + 1][1] - latlngs[i][1]) * ratio,
                ];
                completed.push(pt);
                const ahead = latlngs[Math.min(latlngs.length - 1, i + 2)];
                const behind = latlngs[Math.max(0, i - 1)];
                return { point: pt, completed, remaining: [pt, ...latlngs.slice(i + 1)], bearingDeg: computeBearingDeg(behind, ahead), progressPct };
            }
            completed.push(latlngs[i + 1]);
            target -= segLengths[i];
        }
        const last = latlngs[latlngs.length - 1];
        const prev = latlngs[Math.max(0, latlngs.length - 3)];
        return { point: last, completed: latlngs, remaining: [last], bearingDeg: computeBearingDeg(prev, last), progressPct: 100 };
    }

    function projectPointOntoTrack(latlngs, targetPt) {
        if (!latlngs || latlngs.length < 2) {
            return { point: targetPt, completed: [], remaining: latlngs || [], bearingDeg: 0, progressPct: 0 };
        }
        const cosRef = Math.cos(targetPt[0] * (Math.PI / 180));
        const segLengths = [];
        let total = 0;
        for (let i = 0; i < latlngs.length - 1; i++) {
            const d = geoDegDist(latlngs[i], latlngs[i + 1]);
            segLengths.push(d);
            total += d;
        }
        if (total <= 1e-5) return { point: targetPt, completed: [], remaining: latlngs, bearingDeg: 0, progressPct: 0 };

        let bestIdx = 0, bestT = 0, bestDistSq = Infinity, bestTraveled = 0, cumulative = 0;
        for (let i = 0; i < latlngs.length - 1; i++) {
            const ax = latlngs[i][1] * cosRef, ay = latlngs[i][0];
            const bx = latlngs[i + 1][1] * cosRef, by = latlngs[i + 1][0];
            const px = targetPt[1] * cosRef, py = targetPt[0];
            const abx = bx - ax, aby = by - ay;
            const abLenSq = abx * abx + aby * aby;
            const t = abLenSq > 0 ? Math.max(0, Math.min(1, ((px - ax) * abx + (py - ay) * aby) / abLenSq)) : 0;
            const distSq = (px - (ax + t * abx)) ** 2 + (py - (ay + t * aby)) ** 2;
            if (distSq < bestDistSq) {
                bestDistSq = distSq;
                bestIdx = i;
                bestT = t;
                bestTraveled = cumulative + t * segLengths[i];
            }
            cumulative += segLengths[i];
        }
        const offTrackDeg = Math.sqrt(bestDistSq);
        const progressPct = Math.max(0, Math.min(99, Math.round((bestTraveled / total) * 100)));
        const projPt = [
            latlngs[bestIdx][0] + (latlngs[bestIdx + 1][0] - latlngs[bestIdx][0]) * bestT,
            latlngs[bestIdx][1] + (latlngs[bestIdx + 1][1] - latlngs[bestIdx][1]) * bestT,
        ];
        let completed = [];
        if (progressPct > 0 || offTrackDeg < 0.8) {
            completed = [...latlngs.slice(0, bestIdx + 1), projPt];
            if (offTrackDeg < 1.8 && geoDegDist(projPt, targetPt) > 0.02) completed.push(targetPt);
        }
        const ahead = latlngs[Math.min(latlngs.length - 1, bestIdx + 2)];
        const behind = latlngs[Math.max(0, bestIdx - 1)];
        return { point: targetPt, completed, remaining: [targetPt, ...latlngs.slice(bestIdx + 1)], bearingDeg: computeBearingDeg(behind, ahead), progressPct };
    }

    const PRE_DEPARTURE_STATUSES = ['draft', 'booking_confirmed', 'part_confirmed'];
    const SAILING_STATUSES = ['departed', 'in_transit'];
    const ARRIVED_POD_STATUSES = ['arrived_pod', 'customs_clearance', 'warehouse_delivery', 'completed'];

    function resolveVisiblePortForShipment(item) {
        if (!item || SAILING_STATUSES.includes(item.status) || item.status === 'cancelled') return null;
        const waypoints = Array.isArray(item.waypoints) ? item.waypoints : [];
        if (item.map_port_code && item.map_port_role) {
            const matchedWp = waypoints.find(w => w.code === item.map_port_code) || null;
            return { code: item.map_port_code, role: item.map_port_role, fallbackWaypoint: matchedWp };
        }
        if (PRE_DEPARTURE_STATUSES.includes(item.status)) {
            const code = item.origin_code || waypoints[0]?.code || null;
            return code ? { code, role: 'origin', fallbackWaypoint: waypoints[0] || null } : null;
        }
        if (item.status === 'transshipment') {
            const transitWp = waypoints.find(w => w.code === item.transit_port_code) || (waypoints.length >= 3 ? waypoints[1] : null);
            const code = item.transit_port_code || transitWp?.code || item.destination_code || null;
            return code ? { code, role: transitWp ? 'transit' : 'destination', fallbackWaypoint: transitWp || waypoints[waypoints.length - 1] || null } : null;
        }
        if (ARRIVED_POD_STATUSES.includes(item.status)) {
            const lastWp = waypoints.length ? waypoints[waypoints.length - 1] : null;
            const code = item.destination_code || lastWp?.code || null;
            return code ? { code, role: 'destination', fallbackWaypoint: lastWp } : null;
        }
        return null;
    }

    function computeShipmentTrackData(item) {
        const track = buildMaritimeTrack(item.waypoints);
        const hasAis = Boolean(item.ais && item.ais.lat != null && item.ais.lng != null);
        if (PRE_DEPARTURE_STATUSES.includes(item.status) || item.status === 'cancelled') {
            return { track, slice: sliceTrackAtProgress(track, 0), effectiveProgress: 0, progressSource: 'schedule' };
        }
        if (ARRIVED_POD_STATUSES.includes(item.status)) {
            return { track, slice: sliceTrackAtProgress(track, 100), effectiveProgress: 100, progressSource: 'schedule' };
        }
        if (item.status === 'transshipment') {
            const waypoints = Array.isArray(item.waypoints) ? item.waypoints : [];
            const transitWp = waypoints.find(w => w.code === item.transit_port_code) || (waypoints.length >= 3 ? waypoints[1] : null);
            if (transitWp && transitWp.lat != null && transitWp.lng != null && track.length >= 2) {
                const slice = projectPointOntoTrack(track, [Number(transitWp.lat), Number(transitWp.lng)]);
                return { track, slice, effectiveProgress: slice.progressPct, progressSource: 'schedule' };
            }
        }
        if (hasAis && track.length >= 2) {
            const slice = projectPointOntoTrack(track, [Number(item.ais.lat), Number(item.ais.lng)]);
            return { track, slice, effectiveProgress: slice.progressPct, progressSource: 'ais' };
        }
        return { track, slice: sliceTrackAtProgress(track, item.progress), effectiveProgress: item.progress, progressSource: 'schedule' };
    }

    function fitAsiaIndonesiaView(animate = true) {
        if (!map) return;
        map.invalidateSize({ animate: false });
        const pts = state.ports.filter(p => p.lat != null && p.lng != null).map(p => [p.lat, p.lng]);
        if (pts.length >= 2) {
            const bounds = L.latLngBounds(pts);
            const fittedZoom = map.getBoundsZoom(bounds, false, L.point(40, 40));
            const targetZoom = Math.min(4.5, Math.max(3.75, fittedZoom));
            const nw = map.project(bounds.getNorthWest(), targetZoom);
            const se = map.project(bounds.getSouthEast(), targetZoom);
            const center = map.unproject(nw.add(se).divideBy(2), targetZoom);
            map.setView(center, targetZoom, { animate });
        } else {
            map.setView([14.5, 116.5], 4, { animate });
        }
    }

    function initMap() {
        const container = document.getElementById('maritimeMap');
        if (!container) return;
        if (typeof L === 'undefined') {
            container.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:100%;color:#94a3b8;font-size:13px;">Peta Leaflet gagal dimuat. Periksa koneksi internet Anda.</div>';
            return;
        }

        map = L.map(container, {
            center: [14.5, 116.5],
            zoom: 4,
            minZoom: 3,
            maxZoom: 16,
            zoomSnap: 0.25,
            zoomDelta: 0.5,
            worldCopyJump: true,
            maxBounds: [[-65, -180], [80, 180]],
            maxBoundsViscosity: 0.85,
        });

        map.createPane('referencePane');
        map.getPane('referencePane').style.zIndex = 250;
        map.getPane('referencePane').style.pointerEvents = 'none';

        L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles &copy; Esri - Esri, HERE, Garmin, &copy; OpenStreetMap contributors',
            maxZoom: 16,
            minZoom: 3,
        }).addTo(map);

        L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Reference/MapServer/tile/{z}/{y}/{x}', {
            maxZoom: 16,
            minZoom: 6,
            opacity: 0.88,
            pane: 'referencePane',
        }).addTo(map);

        const ResetViewControl = L.Control.extend({
            options: { position: 'topleft' },
            onAdd: function () {
                const wrap = L.DomUtil.create('div', 'leaflet-bar leaflet-control leaflet-control-reset');
                const btn = L.DomUtil.create('a', '', wrap);
                btn.href = '#';
                btn.title = 'Reset Tampilan Asia - Indonesia';
                btn.setAttribute('role', 'button');
                btn.setAttribute('aria-label', 'Reset Tampilan Peta');
                btn.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="7"/><line x1="12" y1="2" x2="12" y2="5"/><line x1="12" y1="19" x2="12" y2="22"/><line x1="2" y1="12" x2="5" y2="12"/><line x1="19" y1="12" x2="22" y2="12"/></svg>';
                L.DomEvent.disableClickPropagation(wrap);
                L.DomEvent.on(btn, 'click', function (e) {
                    L.DomEvent.preventDefault(e);
                    fitAsiaIndonesiaView(true);
                });
                return wrap;
            },
        });
        map.addControl(new ResetViewControl());

        const overlayCard = document.getElementById('mapOverlayCard');
        if (overlayCard) {
            L.DomEvent.disableClickPropagation(overlayCard);
            L.DomEvent.disableScrollPropagation(overlayCard);
        }

        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(() => map?.invalidateSize({ animate: false })).observe(container);
        }

        routesLayer = L.layerGroup().addTo(map);
        portsLayer = L.layerGroup().addTo(map);
        vesselsLayer = L.layerGroup().addTo(map);

        map.on('zoomend', () => {
            if (hasInitialFit) renderMap();
        });
    }

    function renderMap() {
        if (!map) return;
        if (!hasInitialFit) {
            hasInitialFit = true;
            fitAsiaIndonesiaView(false);
        }

        routesLayer.clearLayers();
        portsLayer.clearLayers();
        vesselsLayer.clearLayers();
        vesselPositionsById.clear();

        if (state.shipments.length && !state.shipments.some(s => s.id === selectedShipmentId)) {
            selectedShipmentId = state.shipments[0].id;
        }

        tracksById.clear();
        state.shipments.forEach(item => {
            tracksById.set(item.id, computeShipmentTrackData(item));
        });

        const orderedForRoutes = [...state.shipments].sort((a, b) =>
            a.id === selectedShipmentId ? 1 : (b.id === selectedShipmentId ? -1 : 0)
        );

        orderedForRoutes.forEach(item => {
            const data = tracksById.get(item.id);
            if (!data || data.track.length < 2) return;
            const color = toneColor(item);
            const isSel = item.id === selectedShipmentId;

            if (isSel) {
                const plannedLine = L.polyline(data.track, {
                    color,
                    weight: 2.2,
                    opacity: 0.44,
                    dashArray: '6 6',
                    lineCap: 'round',
                    lineJoin: 'round',
                });
                plannedLine.on('click', () => {
                    selectedShipmentId = item.id;
                    renderAll();
                });
                plannedLine.addTo(routesLayer);

                if (data.slice.completed.length >= 2) {
                    L.polyline(data.slice.completed, {
                        color,
                        weight: 3.4,
                        opacity: 0.95,
                        dashArray: item.is_delayed ? '8 5' : null,
                        lineCap: 'round',
                        lineJoin: 'round',
                        interactive: false,
                    }).addTo(routesLayer);
                }
            } else {
                const line = L.polyline(data.track, {
                    color,
                    weight: 1.6,
                    opacity: 0.34,
                    dashArray: item.is_delayed ? '6 5' : '4 6',
                    lineCap: 'round',
                    lineJoin: 'round',
                });
                line.on('click', () => {
                    selectedShipmentId = item.id;
                    renderAll();
                });
                line.addTo(routesLayer);
            }
        });

        const portsByCode = new Map(state.ports.map(p => [p.code, p]));
        const visiblePortsMap = new Map();

        state.shipments.forEach(item => {
            const visiblePort = resolveVisiblePortForShipment(item);
            if (!visiblePort || !visiblePort.code) return;
            const existing = visiblePortsMap.get(visiblePort.code);
            const isSel = item.id === selectedShipmentId;
            if (!existing) {
                visiblePortsMap.set(visiblePort.code, {
                    code: visiblePort.code,
                    role: visiblePort.role,
                    fallbackWaypoint: visiblePort.fallbackWaypoint,
                    isSelected: isSel,
                });
            } else if (isSel) {
                existing.isSelected = true;
                existing.role = visiblePort.role;
            }
        });

        visiblePortsMap.forEach(entry => {
            const portMeta = portsByCode.get(entry.code) || entry.fallbackWaypoint;
            if (!portMeta || portMeta.lat == null || portMeta.lng == null) return;
            const isDest = entry.role === 'destination';
            const isTransit = entry.role === 'transit';
            const fillColor = isDest ? '#10b981' : (isTransit ? '#f59e0b' : '#4f6ef7');
            const codeColor = isDest ? '#6ee7b7' : (isTransit ? '#fcd34d' : '#93c5fd');
            const roleLabel = isDest ? 'Port Tujuan (POD)' : (isTransit ? 'Port Transit' : 'Port Awal (POL)');
            const baseRadius = isDest ? 7 : 6.5;

            const marker = L.circleMarker([portMeta.lat, portMeta.lng], {
                radius: entry.isSelected ? baseRadius + 1.5 : baseRadius,
                fillColor,
                fillOpacity: 1,
                color: '#ffffff',
                weight: 2,
                opacity: 1,
            });

            marker.bindTooltip(
                `<div class="mono" style="font-weight:800; color:${codeColor};">${escHtml(portMeta.code)}</div>` +
                `<div style="font-weight:700; color:#fff;">${escHtml(portMeta.name || portMeta.code)}</div>` +
                `<div style="color:#94a3b8; font-size:10.5px;">${escHtml(portMeta.country || '')}${portMeta.country ? ' · ' : ''}${roleLabel}</div>`,
                { direction: 'top', offset: [0, -8], className: 'vesstrack-tooltip' }
            );
            marker.addTo(portsLayer);

            if (entry.isSelected) {
                const labelMarker = L.circleMarker([portMeta.lat, portMeta.lng], {
                    radius: 0, opacity: 0, fillOpacity: 0, interactive: false,
                });
                const labelClass = isDest ? 'dest' : (isTransit ? 'transit' : '');
                labelMarker.bindTooltip(escHtml(portMeta.code), {
                    permanent: true,
                    direction: isDest ? 'bottom' : 'right',
                    offset: isDest ? [0, 10] : [10, 0],
                    className: `port-code-label ${labelClass}`.trim(),
                });
                labelMarker.addTo(portsLayer);
            }
        });

        const placedPixels = [];
        const orderedVessels = [...state.shipments].sort((a, b) =>
            a.id === selectedShipmentId ? 1 : (b.id === selectedShipmentId ? -1 : 0)
        );

        orderedVessels.forEach(item => {
            const data = tracksById.get(item.id);
            if (!data) return;

            const hasAis = Boolean(item.ais && item.ais.lat != null && item.ais.lng != null);
            const aisSog = hasAis && item.ais.sog != null ? Number(item.ais.sog) : null;
            const isSailing = SAILING_STATUSES.includes(item.status);
            const useAisCoords = hasAis && isSailing;

            let [lat, lng] = useAisCoords
                ? [Number(item.ais.lat), Number(item.ais.lng)]
                : data.slice.point;
            let ptPx = map.latLngToContainerPoint([lat, lng]);

            const isTooClosePx = (cand) => placedPixels.some(p => {
                const minDist = (isSailing && p.isSailing) ? 38 : (isSailing || p.isSailing ? 28 : 20);
                return Math.hypot(cand.x - p.x, cand.y - p.y) < minDist;
            });

            if (isTooClosePx(ptPx)) {
                const gap = isSailing ? 38 : 22;
                const offsets = [
                    [gap, 0], [-gap, 0], [gap, gap * 0.8], [-gap, gap * 0.8],
                    [gap, -gap * 0.8], [-gap, -gap * 0.8], [gap * 1.7, 0], [-gap * 1.7, 0],
                ];
                for (const [dx, dy] of offsets) {
                    const cand = L.point(ptPx.x + dx, ptPx.y + dy);
                    if (!isTooClosePx(cand)) {
                        ptPx = cand;
                        const adj = map.containerPointToLatLng(cand);
                        lat = adj.lat;
                        lng = adj.lng;
                        break;
                    }
                }
            }

            placedPixels.push({ x: ptPx.x, y: ptPx.y, isSailing });
            vesselPositionsById.set(item.id, [lat, lng]);

            const color = toneColor(item);
            const isSel = item.id === selectedShipmentId;
            const showPulse = isSel || item.is_delayed;
            const aisBearing = useAisCoords ? (item.ais.cog ?? item.ais.heading) : null;
            const bearingDeg = Number((aisBearing != null ? aisBearing : (data.slice.bearingDeg ?? 0)).toFixed(1));
            const arrowGlow = isSel
                ? `drop-shadow(0 0 7px ${color}) drop-shadow(0 2px 5px rgba(0,0,0,0.85))`
                : `drop-shadow(0 2px 4px rgba(0,0,0,0.8))`;

            const markerInner = isSailing
                ? `<span class="vessel-arrow-wrap">
                        <svg class="vessel-arrow-svg" viewBox="0 0 24 24" style="transform:rotate(${bearingDeg}deg); filter:${arrowGlow};" aria-hidden="true">
                            <path d="M12 2L20 22L12 15.5L4 22Z" fill="${color}" stroke="#ffffff" stroke-width="${isSel ? '1.6' : '1.15'}" stroke-linejoin="miter"/>
                        </svg>
                   </span>`
                : `<span class="vessel-dot" style="background:${color};"></span>`;

            let tagPosClass = '';
            const topBlocked = placedPixels.some(p =>
                p !== placedPixels[placedPixels.length - 1] &&
                Math.abs(p.x - ptPx.x) < 72 &&
                p.y < ptPx.y &&
                p.y > ptPx.y - 62
            );
            if (topBlocked) {
                const rightBlocked = placedPixels.some(p =>
                    p !== placedPixels[placedPixels.length - 1] &&
                    p.x > ptPx.x &&
                    p.x < ptPx.x + 130 &&
                    Math.abs(p.y - ptPx.y) < 34
                );
                tagPosClass = rightBlocked ? 'tag-left' : 'tag-right';
            }

            const etaDate = item.eta_date_formatted || 'TBA';
            const etaPrefix = item.eta_date_prefix || 'ETA';
            const etaClass = item.ata_formatted ? 'arrived' : (item.revised_eta_formatted || item.is_delayed ? 'delayed' : '');
            const tagHtml = `
                <span class="vessel-tag tv2-tag ${tagPosClass} ${isSel ? '' : 'muted'}" style="color:${color};">
                    <span>${escHtml(item.shipment_code)}${useAisCoords ? ' · AIS' : ''}</span>
                    <span class="vessel-tag-eta ${etaClass}">${escHtml(etaPrefix)} ${escHtml(etaDate)}</span>
                </span>
            `;

            const iconHtml = `
                <div class="vessel-beacon ${isSailing ? 'sailing' : ''} ${isSel ? 'selected' : ''}">
                    ${showPulse ? `<span class="vessel-pulse" style="background:${color};"></span>` : ''}
                    ${markerInner}
                    ${tagHtml}
                </div>
            `;

            const icon = L.divIcon({
                className: 'vessel-marker-icon',
                html: iconHtml,
                iconSize: isSailing ? [30, 30] : [24, 24],
                iconAnchor: isSailing ? [15, 15] : [12, 12],
            });

            const vesselMarker = L.marker([lat, lng], {
                icon,
                zIndexOffset: isSel ? 1000 : (isSailing ? 700 : (item.is_delayed ? 500 : 100)),
            });

            const aisTooltipLine = useAisCoords
                ? `<div class="mono" style="color:#6ee7b7; font-size:10px; font-weight:700; margin-top:2px;">● LIVE AIS · ${Number(item.ais.lat).toFixed(4)}°, ${Number(item.ais.lng).toFixed(4)}°${aisSog !== null ? ` · ${aisSog.toFixed(1)} kn` : ''}</div>`
                : '';
            const delayInfo = item.is_delayed
                ? `<div style="color:#fca5a5; font-weight:700; margin-top:2px;">DELAY +${item.delay_days} HARI</div>`
                : '';

            vesselMarker.bindTooltip(
                `<div class="mono" style="font-weight:800; color:${color};">${escHtml(item.shipment_code)}</div>` +
                `<div style="font-weight:700; color:#fff;">${escHtml(item.vessel_name)} <span style="color:#94a3b8; font-weight:500;">${escHtml(item.voyage_number)}</span></div>` +
                `<div class="mono" style="color:#67e8f9; font-size:10.5px;">${escHtml(item.route_chain)}</div>` +
                `<div class="mono" style="color:#e2e8f0; font-size:10.5px; margin-top:2px;">${escHtml(etaPrefix)} POD: <strong>${escHtml(etaDate)}</strong></div>` +
                `<div style="color:#cbd5e1; font-size:10.5px;">${escHtml(item.status_label)} · <strong>${data.effectiveProgress}%</strong></div>` +
                aisTooltipLine +
                delayInfo,
                { direction: 'top', offset: isSailing ? [0, -18] : [0, -14], className: 'vesstrack-tooltip' }
            );

            vesselMarker.on('click', () => {
                selectedShipmentId = item.id;
                renderAll();
            });

            vesselMarker.addTo(vesselsLayer);
        });
    }

    function renderOverlay() {
        document.getElementById('kpiActive').textContent = state.kpis.active_vessels;
        document.getElementById('kpiSailing').textContent = state.kpis.sailing;
        document.getElementById('kpiDelayed').textContent = state.kpis.delayed;
        document.getElementById('kpiPort').textContent = state.kpis.arrived_port;
        document.getElementById('lastUpdatedText').textContent = `Update: ${state.generated_at}`;

        const aisSummaryEl = document.getElementById('mapAisSummary');
        if (aisSummaryEl && state.ais_status) {
            const liveCount = state.ais_status.live_count || 0;
            const quotaText = state.ais_status.remaining_quota ? ` · Kuota ${state.ais_status.remaining_quota}` : '';
            aisSummaryEl.textContent = liveCount > 0
                ? `(● ${liveCount} Live AIS${quotaText})`
                : `(Estimasi Jadwal${quotaText})`;
            aisSummaryEl.style.color = liveCount > 0 ? '#6ee7b7' : '#94a3b8';
        }

        const box = document.getElementById('focusOverlayBody');
        const counter = document.getElementById('overlayCounter');
        const idx = state.shipments.findIndex(s => s.id === selectedShipmentId);
        const item = idx >= 0 ? state.shipments[idx] : state.shipments[0];

        if (!item) {
            if (counter) counter.textContent = '0/0';
            box.innerHTML = '<div style="font-size:11.5px; color:var(--tv-ink-sub);">Tidak ada shipment aktif pada filter ini.</div>';
            return;
        }

        selectedShipmentId = item.id;
        const activeIdx = state.shipments.findIndex(s => s.id === item.id);
        if (counter) counter.textContent = `${activeIdx + 1}/${state.shipments.length}`;

        const etaDate = item.eta_date_formatted || 'TBA';
        const etaPrefix = item.eta_date_prefix || 'ETA';
        const hasAis = Boolean(item.ais && item.ais.lat != null && item.ais.lng != null);
        const etaStyle = item.revised_eta_formatted || item.is_delayed ? 'color:#fca5a5;' : (item.ata_formatted ? 'color:#6ee7b7;' : 'color:#ffffff;');
        const delayPill = item.is_delayed ? `<span class="tv-badge red" style="font-size:10px; padding:1px 6px;">+${item.delay_days}H</span>` : '';
        const aisText = hasAis
            ? `<span style="color:#6ee7b7;">● AIS ${item.ais.sog != null ? `${Number(item.ais.sog).toFixed(1)} kn` : 'Live'}</span>`
            : `<span style="color:var(--tv-ink-sub);">Estimasi</span>`;

        const pagerHtml = state.shipments.length > 1
            ? `<div class="tv2-pager">
                    <button type="button" class="ais-mini-btn" id="prevVesselBtn" aria-label="Kapal sebelumnya">‹</button>
                    <button type="button" class="ais-mini-btn" id="nextVesselBtn" aria-label="Kapal berikutnya">›</button>
               </div>`
            : '<span></span>';

        box.innerHTML = `
            <div class="tv2-vessel-top">
                <span class="tv2-vessel-code">${escHtml(item.shipment_code)}</span>
                <div style="display:flex; align-items:center; gap:4px;">
                    ${delayPill}
                    <span class="tv-badge ${statusBadgeClass(item)}" style="font-size:10px; padding:2px 6px;">${escHtml(item.status_short)}</span>
                </div>
            </div>
            <div class="tv2-vessel-name" title="${escHtml(item.vessel_name)}">${escHtml(item.vessel_name)}</div>
            <div class="tv2-vessel-meta">
                <div class="tv2-vessel-row">
                    <span>Rute</span>
                    <strong class="mono" style="color:#67e8f9;">${escHtml(item.route_chain)}</strong>
                </div>
                <div class="tv2-vessel-row">
                    <span>${escHtml(etaPrefix)} POD</span>
                    <strong class="mono" style="${etaStyle}">${escHtml(etaDate)}</strong>
                </div>
                <div class="tv2-vessel-row">
                    <span>Liner</span>
                    <span style="color:#e2e8f0; max-width:165px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${escHtml(item.carrier)}</span>
                </div>
                <div class="tv2-vessel-row">
                    <span>Tracking</span>
                    <span class="mono">${aisText}</span>
                </div>
            </div>
            <div class="tv2-vessel-actions">
                ${pagerHtml}
                <div style="display:flex; align-items:center; gap:5px;">
                    <button type="button" class="ais-mini-btn primary" id="focusSyncAisBtn">↻ AIS</button>
                    <a href="${escHtml(item.detail_url)}" class="ais-mini-btn">Detail →</a>
                </div>
            </div>
        `;

        document.getElementById('focusSyncAisBtn')?.addEventListener('click', () => syncAisSingle(item));
        document.getElementById('prevVesselBtn')?.addEventListener('click', () => cycleVessel(-1));
        document.getElementById('nextVesselBtn')?.addEventListener('click', () => cycleVessel(1));
    }

    function cycleVessel(step) {
        if (state.shipments.length < 2) return;
        const idx = state.shipments.findIndex(s => s.id === selectedShipmentId);
        const nextIdx = (idx + step + state.shipments.length) % state.shipments.length;
        selectedShipmentId = state.shipments[nextIdx].id;
        renderAll();
        const pos = vesselPositionsById.get(selectedShipmentId);
        if (map && pos && !map.getBounds().pad(-0.12).contains(pos)) {
            map.panTo(pos, { animate: true, duration: 0.45 });
        }
    }

    function renderTicker() {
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
                <span class="tv-badge ${a.severity === 'critical' ? 'red' : 'amber'}">${escHtml(a.type_label.toUpperCase())}</span>
                <strong class="mono">${escHtml(a.shipment_code || '')}</strong>
                <span>${escHtml(a.title)} - ${escHtml(a.message)}</span>
            </span>
        `).join('');
        track.innerHTML = html + html;
        track.style.animation = '';
    }

    function showAisToast(message, isOk) {
        const toast = document.getElementById('aisToast');
        const msg = document.getElementById('aisToastMsg');
        if (!toast || !msg) return;
        msg.textContent = message;
        toast.className = `tv-ais-toast tv2-toast-float show ${isOk ? 'ok' : 'warn'}`;
    }

    function renderAll() {
        renderOverlay();
        renderTicker();
        renderMap();
    }

    async function fetchFeed() {
        const dest = document.getElementById('filterDestination').value;
        const filter = document.getElementById('filterStatus').value;
        const params = new URLSearchParams();
        if (dest) params.set('destination', dest);
        if (filter) params.set('filter', filter);
        const query = params.toString();
        const url = query ? `${feedUrl}?${query}` : feedUrl;

        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            state = await res.json();
            renderAll();
        } catch (e) {
            console.error('Monitoring refresh error', e);
        } finally {
            countdown = 30;
            document.getElementById('refreshCountdown').textContent = countdown;
        }
    }

    async function syncAisBatch() {
        const btn = document.getElementById('syncAisBtn');
        if (!btn) return;
        btn.disabled = true;
        btn.textContent = 'Sync AIS...';

        const dest = document.getElementById('filterDestination').value;
        const filter = document.getElementById('filterStatus').value;
        const params = new URLSearchParams();
        if (dest) params.set('destination', dest);
        if (filter) params.set('filter', filter);
        const url = params.toString() ? `${syncAisAllUrl}?${params.toString()}` : syncAisAllUrl;

        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ force: true }),
            });
            const data = await res.json();
            if (data.payload) {
                state = data.payload;
                renderAll();
            }
            showAisToast(data.message || 'Sinkronisasi AIS selesai.', Boolean(data.ok));
        } catch (err) {
            showAisToast('Gagal menghubungi endpoint Sync AIS.', false);
        } finally {
            btn.disabled = false;
            btn.textContent = '● Sync AIS';
        }
    }

    async function syncAisSingle(item) {
        if (!item?.sync_ais_url) return;
        const btn = document.getElementById('focusSyncAisBtn');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Sync...';
        }

        try {
            const res = await fetch(item.sync_ais_url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({}),
            });
            const data = await res.json();
            showAisToast(data.message || 'Sinkronisasi AIS kapal selesai.', Boolean(data.ok));
            if (data.ok) {
                await fetchFeed();
                const pos = vesselPositionsById.get(item.id);
                if (map && pos) map.panTo(pos, { animate: true, duration: 0.45 });
            }
        } catch (err) {
            showAisToast('Gagal menarik posisi AIS kapal.', false);
        } finally {
            const latestBtn = document.getElementById('focusSyncAisBtn');
            if (latestBtn) latestBtn.disabled = false;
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

    document.getElementById('toggleOverlayBtn')?.addEventListener('click', function () {
        const card = document.getElementById('mapOverlayCard');
        if (!card) return;
        const isCollapsed = card.classList.toggle('collapsed');
        this.textContent = isCollapsed ? '+' : '−';
        this.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
        this.setAttribute('aria-label', isCollapsed ? 'Buka panel ringkasan' : 'Ciutkan panel ringkasan');
    });

    document.getElementById('filterDestination').addEventListener('change', fetchFeed);
    document.getElementById('filterStatus').addEventListener('change', fetchFeed);
    document.getElementById('refreshNowBtn').addEventListener('click', fetchFeed);
    document.getElementById('syncAisBtn')?.addEventListener('click', syncAisBatch);
    document.getElementById('closeAisToastBtn')?.addEventListener('click', () => {
        document.getElementById('aisToast')?.classList.remove('show');
    });
    document.getElementById('fullscreenBtn').addEventListener('click', () => {
        if (!document.fullscreenElement) {
            document.documentElement.requestFullscreen?.();
        } else {
            document.exitFullscreen?.();
        }
    });

    document.addEventListener('fullscreenchange', () => {
        setTimeout(() => map?.invalidateSize(), 150);
    });
    window.addEventListener('resize', () => {
        map?.invalidateSize();
    });

    setInterval(() => {
        updateClock();
        countdown--;
        if (countdown <= 0) fetchFeed();
        document.getElementById('refreshCountdown').textContent = countdown;
    }, 1000);

    initMap();
    updateClock();
    renderAll();
})();
</script>
</body>
</html>
