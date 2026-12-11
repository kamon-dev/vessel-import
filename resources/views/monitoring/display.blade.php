<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Display Monitoring Vessel — VessTrack Control Tower</title>
    <meta name="description" content="Display monitoring real-time jadwal kapal import material/part number, peta rute pelayaran, status ETD/ATD/ETA/ATA, dan ticker alert keterlambatan.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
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

        <button type="button" class="tv-btn ais" id="syncAisBtn" title="Tarik posisi AIS aktual kapal dari VesselAPI.com (1 batch API call)">
            ● Sync AIS
        </button>
        <button type="button" class="tv-btn" id="refreshNowBtn">↻ Sync (<span id="refreshCountdown" class="mono">30</span>s)</button>
        <button type="button" class="tv-btn" id="fullscreenBtn">⛶ Fullscreen</button>
        <div class="tv-clock" id="liveClock">--:--:-- WIB</div>
        <a href="{{ route('dashboard') }}" class="tv-btn primary">← Panel Admin</a>
    </div>
</header>

<main class="tv-main">
    <div id="aisToast" class="tv-ais-toast" role="status" aria-live="polite">
        <span id="aisToastMsg"></span>
        <button type="button" class="ais-mini-btn" id="closeAisToastBtn">Tutup</button>
    </div>

    <!-- Expanded Maritime Route Map (Left) + Compact KPI Strip & Vessel Inspector (Right) -->
    <section class="tv-map-section">
        <div class="tv-panel tv-map-panel">
            <div class="tv-panel-head">
                <h2 class="tv-panel-title">Peta Jalur Pelayaran Asia – Indonesia <span id="mapAisSummary" class="mono" style="font-size:11px; color:#6ee7b7; font-weight:700; margin-left:6px;"></span></h2>
                <div class="tv-legend">
                    <span><i class="legend-dot" style="background:#4f6ef7; border:1.5px solid #fff;"></i>Port Awal</span>
                    <span><i class="legend-dot" style="background:#f59e0b; border:1.5px solid #fff;"></i>Port Transit</span>
                    <span><i class="legend-dot" style="background:#10b981; border:1.5px solid #fff;"></i>Port Tujuan</span>
                    <span>
                        <i class="legend-ship" style="color:#22d3ee;" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="currentColor" style="transform:rotate(32deg);">
                                <path d="M12 2L20 22L12 15.5L4 22Z"/>
                            </svg>
                        </i>Sailing
                    </span>
                    <span><i class="legend-dot" style="background:#ef4444;"></i>Delayed</span>
                </div>
            </div>
            <div class="map-canvas">
                <div id="maritimeMap" class="map-leaflet" role="region" aria-label="Peta Jalur Pelayaran Vessel Import"></div>
            </div>
        </div>

        <div class="tv-side-stack">
            <!-- Compact KPI Strip aligned to Inspector width -->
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

            <div class="tv-panel tv-focus-panel">
                <div class="tv-panel-head">
                    <h2 class="tv-panel-title">Inspeksi Vessel Terpilih</h2>
                    <a id="focusDetailLink" href="#" class="tv-btn" style="padding:4px 10px; font-size:11.5px;">Buka Detail →</a>
                </div>
                <div class="focus-body" id="focusInspector">
                    <div style="color:var(--tv-ink-sub);">Klik kapal pada peta atau baris pada tabel untuk melihat detail rute dan manifest part.</div>
                </div>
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

    // Asia - Indonesia navigable maritime sea-lane graph (open-sea junctions & straits).
    // Routes ANY POL/Hub/POD pair (including newly added ports like HKHKG -> IDSUB) strictly over water.
    const SEA_GRAPH_NODES = {
        // Northeast Asia
        JP_E:     [34.3, 139.6],   // Off Tokyo Bay / Yokohama
        JP_MID:   [33.3, 135.8],   // Off Nagoya / Osaka / Kobe
        JP_SW:    [30.8, 131.5],   // South of Kyushu
        KR_ST:    [34.3, 129.0],   // Korea Strait (Busan)
        YELLOW:   [35.2, 122.8],   // Yellow Sea (Qingdao / Tianjin / Incheon)
        ECS_N:    [30.4, 123.3],   // East China Sea (Shanghai / Ningbo)
        ECS_S:    [26.5, 121.6],   // North of Taiwan Strait
        TW_ST:    [23.8, 119.3],   // Taiwan Strait (Xiamen / Keelung)
        TW_S:     [21.6, 119.6],   // South of Taiwan (Kaohsiung)
        LUZON_ST: [21.0, 121.0],   // Bashi Channel / Luzon Strait

        // South China Sea & Mainland SE Asia
        HK_OFF:   [21.6, 114.6],   // Off Hong Kong / Shenzhen / Guangzhou
        VN_N:     [19.5, 108.2],   // Gulf of Tonkin (Haiphong)
        HAINAN_S: [17.4, 109.8],   // South of Hainan Island
        SCS_N:    [18.0, 114.2],   // Northern South China Sea
        SCS_M:    [12.6, 112.0],   // Central South China Sea
        SCS_S:    [7.5,  109.0],   // Southern South China Sea (well west of Borneo)
        VN_S:     [9.8,  107.6],   // Off Ho Chi Minh / Vung Tau
        TH_GULF:  [11.4, 101.0],   // Upper Gulf of Thailand (Laem Chabang)
        TH_S:     [7.8,  103.0],   // Lower Gulf of Thailand
        MY_E:     [4.2,  104.6],   // East coast Malay Peninsula

        // Singapore & Malacca Strait
        SG_E:     [1.30, 104.45],  // Eastern Singapore Strait
        SG_W:     [1.16, 103.65],  // Western Singapore Strait
        MLC_S:    [1.90, 102.35],  // Southern Malacca Strait
        MLC_M:    [2.85, 101.15],  // Off Port Klang
        MLC_N:    [4.90, 99.60],   // Northern Malacca Strait (Penang / Belawan)

        // Natuna, Riau, Gaspar Strait, Karimata Strait & Java Sea
        NATUNA_W: [3.2,  106.4],   // West of Natuna (open SCS -> Karimata)
        RIAU_E:   [0.4,  105.3],   // East of Bintan / Lingga
        KRM_N:    [0.6,  107.0],   // North Karimata Strait (strictly west of Kalimantan)
        GASPAR_N: [-0.8, 106.4],   // North of Bangka / Gaspar Strait
        GASPAR_S: [-2.7, 107.15],  // Gaspar Strait (between Bangka 106.8 & Belitung 107.55)
        KRM_M:    [-1.8, 108.7],   // Karimata Strait (between Belitung 108.3 & Kalimantan 109.9)
        KRM_S:    [-3.9, 109.2],   // South Karimata (south of Belitung & west of Tg. Puting)
        JAVA_W:   [-5.2, 107.0],   // Western Java Sea (north of Jakarta / Tanjung Priok)
        JAVA_M:   [-5.8, 110.4],   // Central Java Sea (north of Semarang)
        JAVA_E:   [-6.6, 112.75],  // Eastern Java Sea (approach to Tanjung Perak / Surabaya)
        MKSR_S:   [-5.4, 118.4],   // South Makassar Strait
    };

    const SEA_GRAPH_EDGES = [
        ['JP_E', 'JP_MID'],
        ['JP_MID', 'JP_SW'],
        ['JP_SW', 'LUZON_ST'],
        ['JP_SW', 'ECS_N'],
        ['YELLOW', 'ECS_N'],
        ['KR_ST', 'ECS_N'],
        ['ECS_N', 'ECS_S'],
        ['ECS_S', 'TW_ST'],
        ['TW_ST', 'TW_S'],
        ['TW_S', 'LUZON_ST'],
        ['TW_ST', 'HK_OFF'],
        ['TW_S', 'HK_OFF'],
        ['TW_S', 'SCS_N'],
        ['LUZON_ST', 'SCS_N'],
        ['HK_OFF', 'SCS_N'],
        ['VN_N', 'HAINAN_S'],
        ['HAINAN_S', 'SCS_N'],
        ['HAINAN_S', 'SCS_M'],
        ['SCS_N', 'SCS_M'],
        ['SCS_M', 'SCS_S'],
        ['SCS_S', 'VN_S'],
        ['SCS_S', 'NATUNA_W'],
        ['SCS_S', 'MY_E'],
        ['TH_GULF', 'TH_S'],
        ['TH_S', 'MY_E'],
        ['MY_E', 'SG_E'],
        ['MY_E', 'NATUNA_W'],
        ['NATUNA_W', 'SG_E'],
        ['NATUNA_W', 'KRM_N'],
        ['SG_E', 'SG_W'],
        ['SG_W', 'MLC_S'],
        ['MLC_S', 'MLC_M'],
        ['MLC_M', 'MLC_N'],
        ['SG_E', 'RIAU_E'],
        ['RIAU_E', 'GASPAR_N'],
        ['RIAU_E', 'KRM_N'],
        ['KRM_N', 'GASPAR_N'],
        ['GASPAR_N', 'GASPAR_S'],
        ['GASPAR_S', 'JAVA_W'],
        ['KRM_N', 'KRM_M'],
        ['KRM_M', 'KRM_S'],
        ['KRM_S', 'JAVA_W'],
        ['KRM_S', 'JAVA_M'],
        ['JAVA_W', 'JAVA_M'],
        ['JAVA_M', 'JAVA_E'],
        ['JAVA_E', 'MKSR_S'],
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
        // Allow connecting to a close secondary sea node (e.g., SGSIN connects to both SG_W and SG_E)
        if (ranked[1] && ranked[1].dist <= 0.9) {
            anchors.push(ranked[1]);
        }
        return anchors;
    }

    function findSeaRouteBetween(fromPt, toPt) {
        // Very short coastal hop doesn't need open-ocean routing
        if (geoDegDist(fromPt, toPt) < 1.2) {
            return [];
        }

        const startAnchors = findAnchorNodes(fromPt);
        const endAnchors = findAnchorNodes(toPt);
        if (!startAnchors.length || !endAnchors.length) {
            const midLat = (fromPt[0] + toPt[0]) / 2;
            const midLng = (fromPt[1] + toPt[1]) / 2;
            const dLat = toPt[0] - fromPt[0];
            const dLng = toPt[1] - fromPt[1];
            return [[midLat - dLng * 0.08, midLng + dLat * 0.08]];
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
                if (d < best) {
                    best = d;
                    cur = node;
                }
            });

            if (cur === null || cur === '__END__' || best === Infinity) break;
            unvisited.delete(cur);

            const neighbors = [];
            if (cur === '__START__') {
                startAnchors.forEach(a => neighbors.push({ to: a.id, w: a.dist }));
            } else {
                (SEA_GRAPH_ADJ[cur] || []).forEach(n => neighbors.push(n));
                if (endMap.has(cur)) {
                    neighbors.push({ to: '__END__', w: endMap.get(cur) });
                }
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

    function fsBadgeClass(tone) {
        if (tone === 'danger') return 'red';
        if (tone === 'amber') return 'amber';
        if (tone === 'success') return 'emerald';
        return 'slate';
    }

    function portTypeLabel(type) {
        if (type === 'destination') return 'POD Indonesia (Tujuan)';
        if (type === 'hub') return 'Transshipment Hub';
        return 'Origin Port (POL)';
    }

    // Centripetal Catmull-Rom smoothing (alpha = 0.5) prevents cusps & overshoot across narrow straits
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
                    return [
                        ((tb - t) / denom) * a[0] + ((t - ta) / denom) * b[0],
                        ((tb - t) / denom) * a[1] + ((t - ta) / denom) * b[1],
                    ];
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
            const seaPts = findSeaRouteBetween(fromPt, toPt);
            seaPts.forEach(pt => {
                const last = raw[raw.length - 1];
                if (!last || geoDegDist(last, pt) > 0.15) {
                    raw.push(pt);
                }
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
                const remaining = [pt, ...latlngs.slice(i + 1)];
                const ahead = latlngs[Math.min(latlngs.length - 1, i + 2)];
                const behind = latlngs[Math.max(0, i - 1)];
                const bearingDeg = computeBearingDeg(behind, ahead);
                return { point: pt, completed, remaining, bearingDeg, progressPct };
            }
            completed.push(latlngs[i + 1]);
            target -= segLengths[i];
        }

        const last = latlngs[latlngs.length - 1];
        const prev = latlngs[Math.max(0, latlngs.length - 3)];
        return { point: last, completed: latlngs, remaining: [last], bearingDeg: computeBearingDeg(prev, last), progressPct: 100 };
    }

    /**
     * Project a live AIS GPS point onto the curved maritime sea-lane track.
     * Ensures the bright completed line ends EXACTLY at the actual vessel position and progress % matches reality.
     */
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

        if (total <= 1e-5) {
            return { point: targetPt, completed: [], remaining: latlngs, bearingDeg: 0, progressPct: 0 };
        }

        let bestIdx = 0;
        let bestT = 0;
        let bestDistSq = Infinity;
        let bestTraveled = 0;
        let cumulative = 0;

        for (let i = 0; i < latlngs.length - 1; i++) {
            const ax = latlngs[i][1] * cosRef;
            const ay = latlngs[i][0];
            const bx = latlngs[i + 1][1] * cosRef;
            const by = latlngs[i + 1][0];
            const px = targetPt[1] * cosRef;
            const py = targetPt[0];

            const abx = bx - ax;
            const aby = by - ay;
            const abLenSq = abx * abx + aby * aby;
            const t = abLenSq > 0 ? Math.max(0, Math.min(1, ((px - ax) * abx + (py - ay) * aby) / abLenSq)) : 0;

            const projX = ax + t * abx;
            const projY = ay + t * aby;
            const distSq = (px - projX) ** 2 + (py - projY) ** 2;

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

        // If ship is still parked/anchored right at origin or far away before reaching POL, keep completed stub short/empty
        let completed = [];
        if (progressPct > 0 || offTrackDeg < 0.8) {
            completed = [...latlngs.slice(0, bestIdx + 1), projPt];
            if (offTrackDeg < 1.8 && geoDegDist(projPt, targetPt) > 0.02) {
                completed.push(targetPt);
            }
        }

        const remaining = [targetPt, ...latlngs.slice(bestIdx + 1)];
        const ahead = latlngs[Math.min(latlngs.length - 1, bestIdx + 2)];
        const behind = latlngs[Math.max(0, bestIdx - 1)];
        const bearingDeg = computeBearingDeg(behind, ahead);

        return { point: targetPt, completed, remaining, bearingDeg, progressPct };
    }

    const PRE_DEPARTURE_STATUSES = ['draft', 'booking_confirmed', 'part_confirmed'];
    const SAILING_STATUSES = ['departed', 'in_transit'];
    const ARRIVED_POD_STATUSES = ['arrived_pod', 'customs_clearance', 'warehouse_delivery', 'completed'];

    function resolveVisiblePortForShipment(item) {
        // Saat sedang berlayar atau dibatalkan: titik port awal & tujuan tidak ditampilkan
        if (!item || SAILING_STATUSES.includes(item.status) || item.status === 'cancelled') {
            return null;
        }

        const waypoints = Array.isArray(item.waypoints) ? item.waypoints : [];

        if (item.map_port_code && item.map_port_role) {
            const matchedWp = waypoints.find(w => w.code === item.map_port_code) || null;
            return { code: item.map_port_code, role: item.map_port_role, fallbackWaypoint: matchedWp };
        }

        // Mau berangkat: hanya tampilkan titik port awal (POL)
        if (PRE_DEPARTURE_STATUSES.includes(item.status)) {
            const code = item.origin_code || waypoints[0]?.code || null;
            return code ? { code, role: 'origin', fallbackWaypoint: waypoints[0] || null } : null;
        }

        // Sudah sampai di port transit: hanya tampilkan titik port transit
        if (item.status === 'transshipment') {
            const transitWp = waypoints.find(w => w.code === item.transit_port_code)
                || (waypoints.length >= 3 ? waypoints[1] : null);
            const code = item.transit_port_code || transitWp?.code || item.destination_code || null;
            return code
                ? { code, role: transitWp ? 'transit' : 'destination', fallbackWaypoint: transitWp || waypoints[waypoints.length - 1] || null }
                : null;
        }

        // Sudah sampai di port tujuan (POD): hanya tampilkan titik port tujuan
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
        const isPreDeparture = PRE_DEPARTURE_STATUSES.includes(item.status) || item.status === 'cancelled';
        const isArrived = ARRIVED_POD_STATUSES.includes(item.status);
        const isTransshipment = item.status === 'transshipment';

        if (isPreDeparture) {
            const slice = sliceTrackAtProgress(track, 0);
            return { track, slice, effectiveProgress: 0, progressSource: 'schedule' };
        }

        if (isArrived) {
            const slice = sliceTrackAtProgress(track, 100);
            return { track, slice, effectiveProgress: 100, progressSource: 'schedule' };
        }

        if (isTransshipment) {
            const waypoints = Array.isArray(item.waypoints) ? item.waypoints : [];
            const transitWp = waypoints.find(w => w.code === item.transit_port_code)
                || (waypoints.length >= 3 ? waypoints[1] : null);
            if (transitWp && transitWp.lat != null && transitWp.lng != null && track.length >= 2) {
                const slice = projectPointOntoTrack(track, [Number(transitWp.lat), Number(transitWp.lng)]);
                return { track, slice, effectiveProgress: slice.progressPct, progressSource: 'schedule' };
            }
        }

        if (hasAis && track.length >= 2) {
            const slice = projectPointOntoTrack(track, [Number(item.ais.lat), Number(item.ais.lng)]);
            return { track, slice, effectiveProgress: slice.progressPct, progressSource: 'ais' };
        }

        const slice = sliceTrackAtProgress(track, item.progress);
        return { track, slice, effectiveProgress: item.progress, progressSource: 'schedule' };
    }

    function fitAsiaIndonesiaView(animate = true) {
        if (!map) return;
        map.invalidateSize({ animate: false });
        const pts = state.ports
            .filter(p => p.lat != null && p.lng != null)
            .map(p => [p.lat, p.lng]);

        if (pts.length >= 2) {
            const bounds = L.latLngBounds(pts);
            const fittedZoom = map.getBoundsZoom(bounds, false, L.point(28, 30));
            // Keep zoom >= 3.5 so Leaflet loads Esri zoom-4 tiles with clean country labels while fitting Japan to Indonesia
            const targetZoom = Math.min(4.25, Math.max(3.5, fittedZoom));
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

        // Pane for Esri Dark Gray country/ocean labels above base tiles, below shipping lanes & markers
        map.createPane('referencePane');
        map.getPane('referencePane').style.zIndex = 250;
        map.getPane('referencePane').style.pointerEvents = 'none';

        // Esri World Dark Gray Canvas (exact realistic dark basemap + reference labels)
        L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles &copy; Esri &mdash; Esri, HERE, Garmin, &copy; OpenStreetMap contributors',
            maxZoom: 16,
            minZoom: 3,
        }).addTo(map);

        L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Reference/MapServer/tile/{z}/{y}/{x}', {
            maxZoom: 16,
            minZoom: 6,
            opacity: 0.88,
            pane: 'referencePane',
        }).addTo(map);

        // Reset View control matching the dark zoom bar
        const ResetViewControl = L.Control.extend({
            options: { position: 'topleft' },
            onAdd: function () {
                const wrap = L.DomUtil.create('div', 'leaflet-bar leaflet-control leaflet-control-reset');
                const btn = L.DomUtil.create('a', '', wrap);
                btn.href = '#';
                btn.title = 'Reset Tampilan Asia – Indonesia';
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

        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(() => map?.invalidateSize({ animate: false })).observe(container);
        }

        routesLayer = L.layerGroup().addTo(map);
        portsLayer = L.layerGroup().addTo(map);
        vesselsLayer = L.layerGroup().addTo(map);

        map.on('zoomend', () => {
            if (hasInitialFit) {
                renderMap();
            }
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

        // Keep selection valid if current filter removed the selected shipment
        if (state.shipments.length && !state.shipments.some(s => s.id === selectedShipmentId)) {
            selectedShipmentId = state.shipments[0].id;
        }

        // 1. Precompute sea-lane tracks & AIS-projected (or schedule-based) slices for all active shipments
        tracksById.clear();
        state.shipments.forEach(item => {
            tracksById.set(item.id, computeShipmentTrackData(item));
        });

        // 2. Draw shipping lanes (selected shipment drawn last so it sits on top)
        const orderedForRoutes = [...state.shipments].sort((a, b) =>
            a.id === selectedShipmentId ? 1 : (b.id === selectedShipmentId ? -1 : 0)
        );

        orderedForRoutes.forEach(item => {
            const data = tracksById.get(item.id);
            if (!data || data.track.length < 2) return;

            const color = toneColor(item);
            const isSel = item.id === selectedShipmentId;

            if (isSel) {
                // Planned remaining / full corridor (subtle dashed)
                const plannedLine = L.polyline(data.track, {
                    color,
                    weight: 2.2,
                    opacity: 0.42,
                    dashArray: '6 6',
                    lineCap: 'round',
                    lineJoin: 'round',
                });
                plannedLine.on('click', () => {
                    selectedShipmentId = item.id;
                    renderAll();
                });
                plannedLine.addTo(routesLayer);

                // Completed voyage progress (crisp solid glowing track ending at actual AIS / estimated vessel)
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

        // 3. Draw port markers ONLY when active shipments require them:
        //    - 0 shipments -> 0 port dots
        //    - Pre-departure (draft/booked/part_confirmed) -> origin port dot only
        //    - Sailing (departed/in_transit) -> no origin/destination/transit port dots
        //    - Transshipment -> active transit hub port dot only
        //    - Arrived POD / Customs / Warehouse Delivery -> destination port dot only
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
                {
                    direction: 'top',
                    offset: [0, -8],
                    className: 'vesstrack-tooltip',
                }
            );

            marker.addTo(portsLayer);

            // Show compact port code badge only for the focused shipment's active port
            if (entry.isSelected) {
                const labelMarker = L.circleMarker([portMeta.lat, portMeta.lng], {
                    radius: 0,
                    opacity: 0,
                    fillOpacity: 0,
                    interactive: false,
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

        // 4. Draw active vessel markers with screen-pixel anti-overlap (preferring horizontal side-by-side placement)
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
                const minDist = (isSailing && p.isSailing) ? 32 : (isSailing || p.isSailing ? 24 : 16);
                return Math.hypot(cand.x - p.x, cand.y - p.y) < minDist;
            });

            if (isTooClosePx(ptPx)) {
                const gap = isSailing ? 32 : 18;
                const offsets = [
                    [gap, 0],
                    [-gap, 0],
                    [gap, gap * 0.75],
                    [-gap, gap * 0.75],
                    [gap, -gap * 0.75],
                    [-gap, -gap * 0.75],
                    [gap * 1.65, 0],
                    [-gap * 1.65, 0],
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
            if (isSel) {
                const topBlocked = placedPixels.some(p =>
                    p !== placedPixels[placedPixels.length - 1] &&
                    Math.abs(p.x - ptPx.x) < 62 &&
                    p.y < ptPx.y &&
                    p.y > ptPx.y - 54
                );
                if (topBlocked) {
                    const rightBlocked = placedPixels.some(p =>
                        p !== placedPixels[placedPixels.length - 1] &&
                        p.x > ptPx.x &&
                        p.x < ptPx.x + 115 &&
                        Math.abs(p.y - ptPx.y) < 26
                    );
                    tagPosClass = rightBlocked ? 'tag-left' : 'tag-right';
                }
            }

            const iconHtml = `
                <div class="vessel-beacon ${isSailing ? 'sailing' : ''} ${isSel ? 'selected' : ''}">
                    ${showPulse ? `<span class="vessel-pulse" style="background:${color};"></span>` : ''}
                    ${markerInner}
                    ${isSel ? `<span class="vessel-tag ${tagPosClass}" style="color:${color};">${escHtml(item.shipment_code)}${useAisCoords ? ' · AIS' : ''}</span>` : ''}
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
                ? `<div class="mono" style="color:#6ee7b7; font-size:10px; font-weight:700; margin-top:2px;">● LIVE AIS · ${Number(item.ais.lat).toFixed(4)}°, ${Number(item.ais.lng).toFixed(4)}°${aisSog !== null ? ` · ${aisSog.toFixed(1)} kn` : ''}${aisBearing != null ? ` · ${bearingDeg}°` : ''}</div>`
                : (isSailing ? `<div style="color:#94a3b8; font-size:10px; margin-top:2px;">Estimasi Jadwal (belum sync AIS)</div>` : '');

            const delayInfo = item.is_delayed
                ? `<div style="color:#fca5a5; font-weight:700; margin-top:2px;">⚠ DELAY +${item.delay_days} HARI</div>`
                : '';

            vesselMarker.bindTooltip(
                `<div class="mono" style="font-weight:800; color:${color};">${escHtml(item.shipment_code)}</div>` +
                `<div style="font-weight:700; color:#fff;">${escHtml(item.vessel_name)} <span style="color:#94a3b8; font-weight:500;">${escHtml(item.voyage_number)}</span></div>` +
                `<div class="mono" style="color:#67e8f9; font-size:10.5px;">${escHtml(item.route_chain)}</div>` +
                `<div style="color:#cbd5e1; font-size:10.5px; margin-top:2px;">${escHtml(item.status_label)} · <strong>${data.effectiveProgress}%</strong></div>` +
                aisTooltipLine +
                delayInfo,
                {
                    direction: 'top',
                    offset: isSailing ? [0, -16] : [0, -14],
                    className: 'vesstrack-tooltip',
                }
            );

            vesselMarker.on('click', () => {
                selectedShipmentId = item.id;
                renderAll();
            });

            vesselMarker.addTo(vesselsLayer);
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

        const hasAis = Boolean(item.ais && item.ais.lat != null && item.ais.lng != null);
        const trackData = tracksById.get(item.id) || computeShipmentTrackData(item);
        const effectiveProgress = trackData.effectiveProgress;
        const scheduleProgress = item.schedule_progress ?? item.progress;
        const showScheduleDiff = hasAis && trackData.progressSource === 'ais' && Math.abs(scheduleProgress - effectiveProgress) >= 10;

        const delayBanner = item.is_delayed
            ? `<div style="background:rgba(239,68,68,0.16); border:1px solid rgba(239,68,68,0.35); color:#fecaca; padding:8px 10px; border-radius:8px; font-size:12px;">
                    <strong>DELAY +${item.delay_days} HARI:</strong> ${escHtml(item.delay_reason || 'Keterlambatan jadwal terdeteksi.')}
               </div>`
            : '';

        const vfBtn = item.vesselfinder_url
            ? `<a href="${escHtml(item.vesselfinder_url)}" target="_blank" rel="noopener" class="ais-mini-btn">VesselFinder ↗</a>`
            : '';

        const aisBar = hasAis
            ? `<div class="ais-telemetry-bar">
                    <div class="ais-telemetry-top">
                        <span class="tv-badge emerald">● LIVE AIS${item.vessel_imo ? ` · IMO ${escHtml(item.vessel_imo)}` : ''}</span>
                        <div class="ais-telemetry-actions">
                            <button type="button" class="ais-mini-btn primary" id="focusSyncAisBtn">↻ Sync AIS</button>
                            ${vfBtn}
                        </div>
                    </div>
                    <div class="mono" style="font-size:11.5px; color:#e2e8f0; display:flex; gap:10px; flex-wrap:wrap;">
                        <span>${Number(item.ais.lat).toFixed(4)}°, ${Number(item.ais.lng).toFixed(4)}°</span>
                        <span>${item.ais.sog != null ? `${Number(item.ais.sog).toFixed(1)} kn` : '-'}</span>
                        <span>COG ${item.ais.cog != null ? `${Number(item.ais.cog).toFixed(1)}°` : '-'}</span>
                        ${item.ais.destination ? `<span>→ ${escHtml(item.ais.destination)}</span>` : ''}
                    </div>
                    <div style="font-size:10.5px; color:var(--tv-ink-sub);">
                        Sinyal: ${escHtml(item.ais.position_at_formatted || '-')} (${escHtml(item.ais.position_age || '-')})
                    </div>
               </div>`
            : `<div class="ais-telemetry-bar estimated">
                    <div class="ais-telemetry-top">
                        <span class="tv-badge slate">ESTIMASI JADWAL${item.vessel_imo ? ` · IMO ${escHtml(item.vessel_imo)}` : ''}</span>
                        <div class="ais-telemetry-actions">
                            <button type="button" class="ais-mini-btn primary" id="focusSyncAisBtn">● Tarik AIS</button>
                            ${vfBtn}
                        </div>
                    </div>
                    <div style="font-size:11px; color:var(--tv-ink-sub);">
                        ${item.vessel_imo
                            ? 'Klik Tarik AIS untuk mengambil koordinat GPS & haluan aktual dari VesselAPI.com (1 API call).'
                            : 'Isi 7 digit IMO kapal pada Edit Booking / Detail untuk mengaktifkan posisi AIS aktual.'}
                    </div>
               </div>`;

        box.innerHTML = `
            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                <div>
                    <div class="mono" style="font-size:15px; font-weight:800; color:#22d3ee;">${escHtml(item.shipment_code)}</div>
                    <div style="font-size:14px; font-weight:700; color:#fff;">${escHtml(item.vessel_name)} <span style="color:var(--tv-ink-sub); font-weight:500;">${escHtml(item.voyage_number)}</span></div>
                </div>
                <span class="tv-badge ${statusBadgeClass(item)}">${escHtml(item.status_label)}</span>
            </div>
            ${delayBanner}
            ${aisBar}
            <div class="focus-kv">
                <div class="focus-box">
                    <div class="focus-box-label">Jalur Rute</div>
                    <div class="focus-box-val mono">${escHtml(item.route_chain)}</div>
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">Kontainer / Booking</div>
                    <div class="focus-box-val mono">${escHtml(item.container_spec)} · ${escHtml(item.booking_number)}</div>
                    ${item.container_number && item.container_number !== 'TBA'
                        ? `<div class="mono" style="font-size:10.5px; color:var(--tv-ink-sub); margin-top:2px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${escHtml(item.container_number)}">${escHtml(item.container_number)}</div>`
                        : ''}
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">${item.atd_formatted ? 'ATD Aktual' : 'ETD Origin'}</div>
                    <div class="focus-box-val mono">${escHtml(item.atd_formatted || item.etd_formatted)}</div>
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">${item.ata_formatted ? 'ATA POD' : (item.revised_eta_formatted ? 'Revised ETA' : 'ETA POD')}</div>
                    <div class="focus-box-val mono" style="${item.revised_eta_formatted ? 'color:#fca5a5;' : ''}">${escHtml(item.ata_formatted || item.revised_eta_formatted || item.eta_formatted)}</div>
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">Part Manifest</div>
                    <div class="focus-box-val">${item.parts_count} Part (${escHtml(item.parts_preview.join(', ') || 'Draft')})</div>
                </div>
                <div class="focus-box">
                    <div class="focus-box-label">Free Storage</div>
                    <div class="focus-box-val"><span class="tv-badge ${fsBadgeClass(item.free_storage_badge.tone)}">${escHtml(item.free_storage_badge.label)}</span></div>
                </div>
            </div>
            <div>
                <div style="display:flex; justify-content:space-between; font-size:11.5px; color:var(--tv-ink-sub); margin-bottom:4px; gap:8px;">
                    <span>Voyage Progress ${trackData.progressSource === 'ais' ? '(Aktual AIS)' : '(Jadwal)'}</span>
                    <span class="mono">
                        <strong style="color:#fff;">${effectiveProgress}%</strong>
                        ${showScheduleDiff ? `<span style="color:#fbbf24; font-size:10.5px; margin-left:4px;">(Jadwal: ${scheduleProgress}%)</span>` : ''}
                    </span>
                </div>
                <div class="tv-progress" style="width:100%; height:8px;">
                    <div class="tv-progress-bar ${item.is_delayed ? 'delayed' : (effectiveProgress >= 100 ? 'done' : '')}" style="width:${effectiveProgress}%;"></div>
                </div>
            </div>
        `;

        document.getElementById('focusSyncAisBtn')?.addEventListener('click', () => syncAisSingle(item));
    }

    function renderTable() {
        const tbody = document.getElementById('scheduleBoardBody');
        document.getElementById('boardCountText').textContent = `${state.shipments.length} Shipment Aktif`;

        if (!state.shipments.length) {
            tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding:32px; color:var(--tv-ink-sub);">Tidak ada vessel aktif yang sesuai filter.</td></tr>';
            return;
        }

        tbody.innerHTML = state.shipments.map(item => {
            const effProgress = tracksById.get(item.id)?.effectiveProgress ?? item.progress;
            const trClass = [
                item.id === selectedShipmentId ? 'selected' : '',
                item.is_delayed ? 'delayed-row' : '',
            ].join(' ');
            const etaDisplay = item.ata_formatted
                ? `<span style="color:#34d399;">ATA ${escHtml(item.ata_formatted)}</span>`
                : (item.revised_eta_formatted
                    ? `<div style="color:#fca5a5; font-weight:700;">REV ${escHtml(item.revised_eta_formatted)}</div><div style="color:var(--tv-ink-sub); font-size:11px; text-decoration:line-through;">ETA ${escHtml(item.eta_formatted)}</div>`
                    : `<span>ETA ${escHtml(item.eta_formatted)}</span>`);

            const aisChip = item.position_mode === 'ais'
                ? `<span class="tv-badge emerald" style="font-size:10px; padding:1px 6px; margin-left:4px;">LIVE AIS</span>`
                : '';

            return `
                <tr class="${trClass}" data-id="${item.id}">
                    <td>
                        <div class="mono" style="font-weight:800; color:#ffffff;">${escHtml(item.shipment_code)}</div>
                        <div class="mono" style="font-size:11.5px; color:var(--tv-ink-sub);">${escHtml(item.booking_number)}</div>
                    </td>
                    <td>
                        <div style="font-weight:700; color:#fff;">${escHtml(item.vessel_name)}${aisChip}</div>
                        <div style="font-size:11.5px; color:var(--tv-ink-sub);">${escHtml(item.carrier)} · ${escHtml(item.voyage_number)}${item.vessel_imo ? ` · IMO ${escHtml(item.vessel_imo)}` : ''}</div>
                    </td>
                    <td class="mono" style="font-size:12px;">
                        <div style="font-weight:700;">${escHtml(item.container_spec)}</div>
                        <div style="font-size:11px; color:var(--tv-ink-sub); max-width:165px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${escHtml(item.container_number)}">${escHtml(item.container_number)}</div>
                    </td>
                    <td class="mono" style="font-weight:700; color:#67e8f9; font-size:12px;">${escHtml(item.route_chain)}</td>
                    <td class="mono" style="font-size:12px; white-space:nowrap;">
                        ${item.atd_formatted ? `<span style="color:#67e8f9;">ATD ${escHtml(item.atd_formatted)}</span>` : `ETD ${escHtml(item.etd_formatted)}`}
                    </td>
                    <td class="mono" style="font-size:12px; white-space:nowrap;">${etaDisplay}</td>
                    <td style="font-size:12px;">
                        <div style="font-weight:700;">${item.parts_count} Part</div>
                        <div class="mono" style="font-size:11px; color:var(--tv-ink-sub);">${escHtml(item.parts_preview.slice(0, 2).join(', ') || 'Draft')}</div>
                    </td>
                    <td>
                        <span class="tv-badge ${fsBadgeClass(item.free_storage_badge.tone)}">${escHtml(item.free_storage_badge.label)}</span>
                        ${item.free_storage_end ? `<div class="mono" style="font-size:11px; color:var(--tv-ink-sub); margin-top:2px;">s/d ${escHtml(item.free_storage_end)}</div>` : ''}
                    </td>
                    <td>
                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                            <span class="tv-badge ${statusBadgeClass(item)}">${escHtml(item.status_short)}</span>
                            ${item.is_delayed ? `<span class="tv-badge red">DELAY +${item.delay_days}H</span>` : ''}
                        </div>
                        <div class="tv-progress">
                            <div class="tv-progress-bar ${item.is_delayed ? 'delayed' : (effProgress >= 100 ? 'done' : '')}" style="width:${effProgress}%;"></div>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        tbody.querySelectorAll('tr[data-id]').forEach(row => {
            row.addEventListener('click', () => {
                selectedShipmentId = Number(row.dataset.id);
                renderAll();
                const pos = vesselPositionsById.get(selectedShipmentId);
                if (map && pos && !map.getBounds().pad(-0.1).contains(pos)) {
                    map.panTo(pos, { animate: true, duration: 0.45 });
                }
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

        const aisSummaryEl = document.getElementById('mapAisSummary');
        if (aisSummaryEl && state.ais_status) {
            const liveCount = state.ais_status.live_count || 0;
            const quotaText = state.ais_status.remaining_quota ? ` · Kuota ${state.ais_status.remaining_quota}` : '';
            aisSummaryEl.textContent = liveCount > 0
                ? `(● ${liveCount} Live AIS${quotaText})`
                : `(Estimasi Jadwal${quotaText})`;
            aisSummaryEl.style.color = liveCount > 0 ? '#6ee7b7' : '#94a3b8';
        }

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
                <span>${escHtml(a.title)} — ${escHtml(a.message)}</span>
            </span>
        `).join('');
        // Duplicate for seamless marquee loop
        track.innerHTML = html + html;
        track.style.animation = '';
    }

    function showAisToast(message, isOk) {
        const toast = document.getElementById('aisToast');
        const msg = document.getElementById('aisToastMsg');
        if (!toast || !msg) return;
        msg.textContent = message;
        toast.className = `tv-ais-toast show ${isOk ? 'ok' : 'warn'}`;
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
        btn.textContent = '⏳ Sync AIS...';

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
            btn.textContent = '⏳ Sync...';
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
                if (map && pos) {
                    map.panTo(pos, { animate: true, duration: 0.45 });
                }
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
        if (countdown <= 0) {
            fetchFeed();
        }
        document.getElementById('refreshCountdown').textContent = countdown;
    }, 1000);

    initMap();
    updateClock();
    renderAll();
})();
</script>
</body>
</html>
