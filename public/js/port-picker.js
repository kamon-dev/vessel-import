(function () {
    'use strict';

    // Curated catalog of major Asia-Pacific & global container seaports for quick lookup & nearby coordinate suggestions
    const PORT_CATALOG = [
        // Japan
        { code: 'JPTYO', name: 'Tokyo Port', country: 'Japan', port_type: 'origin', lat: 35.6225, lng: 139.7760, timezone: 'Asia/Tokyo' },
        { code: 'JPYOK', name: 'Yokohama Port', country: 'Japan', port_type: 'origin', lat: 35.4437, lng: 139.6380, timezone: 'Asia/Tokyo' },
        { code: 'JPOSA', name: 'Osaka Port', country: 'Japan', port_type: 'origin', lat: 34.6512, lng: 135.4290, timezone: 'Asia/Tokyo' },
        { code: 'JPUKB', name: 'Kobe Port', country: 'Japan', port_type: 'origin', lat: 34.6780, lng: 135.2250, timezone: 'Asia/Tokyo' },
        { code: 'JPNGO', name: 'Nagoya Port', country: 'Japan', port_type: 'origin', lat: 35.0833, lng: 136.8833, timezone: 'Asia/Tokyo' },
        { code: 'JPHKT', name: 'Hakata Port (Fukuoka)', country: 'Japan', port_type: 'origin', lat: 33.6104, lng: 130.3980, timezone: 'Asia/Tokyo' },
        { code: 'JPSMZ', name: 'Shimizu Port', country: 'Japan', port_type: 'origin', lat: 35.0167, lng: 138.4980, timezone: 'Asia/Tokyo' },
        { code: 'JPMOJ', name: 'Moji Port (Kitakyushu)', country: 'Japan', port_type: 'origin', lat: 33.9470, lng: 130.9610, timezone: 'Asia/Tokyo' },
        // South Korea
        { code: 'KRPUS', name: 'Busan New Port', country: 'South Korea', port_type: 'origin', lat: 35.0794, lng: 128.8315, timezone: 'Asia/Seoul' },
        { code: 'KRINC', name: 'Incheon Port', country: 'South Korea', port_type: 'origin', lat: 37.4500, lng: 126.6000, timezone: 'Asia/Seoul' },
        { code: 'KRKAN', name: 'Gwangyang Port', country: 'South Korea', port_type: 'origin', lat: 34.9060, lng: 127.6740, timezone: 'Asia/Seoul' },
        { code: 'KRUSN', name: 'Ulsan Port', country: 'South Korea', port_type: 'origin', lat: 35.5050, lng: 129.3830, timezone: 'Asia/Seoul' },
        // China
        { code: 'CNSHA', name: 'Shanghai Yangshan', country: 'China', port_type: 'origin', lat: 30.6265, lng: 122.0650, timezone: 'Asia/Shanghai' },
        { code: 'CNNGB', name: 'Ningbo Zhoushan', country: 'China', port_type: 'origin', lat: 29.8683, lng: 121.8440, timezone: 'Asia/Shanghai' },
        { code: 'CNSZX', name: 'Shenzhen Yantian', country: 'China', port_type: 'origin', lat: 22.5700, lng: 114.2700, timezone: 'Asia/Shanghai' },
        { code: 'CNTAO', name: 'Qingdao Port', country: 'China', port_type: 'origin', lat: 36.0671, lng: 120.3150, timezone: 'Asia/Shanghai' },
        { code: 'CNTXG', name: 'Tianjin Xingang Port', country: 'China', port_type: 'origin', lat: 38.9860, lng: 117.7520, timezone: 'Asia/Shanghai' },
        { code: 'CNCAN', name: 'Guangzhou Nansha Port', country: 'China', port_type: 'origin', lat: 22.6580, lng: 113.6660, timezone: 'Asia/Shanghai' },
        { code: 'CNXMN', name: 'Xiamen Port', country: 'China', port_type: 'origin', lat: 24.4860, lng: 118.0670, timezone: 'Asia/Shanghai' },
        { code: 'CNDLC', name: 'Dalian Port', country: 'China', port_type: 'origin', lat: 38.9320, lng: 121.6620, timezone: 'Asia/Shanghai' },
        { code: 'CNLYG', name: 'Lianyungang Port', country: 'China', port_type: 'origin', lat: 34.7460, lng: 119.4560, timezone: 'Asia/Shanghai' },
        // Hong Kong & Taiwan
        { code: 'HKHKG', name: 'Hong Kong Kwai Tsing', country: 'Hong Kong', port_type: 'hub', lat: 22.3370, lng: 114.1220, timezone: 'Asia/Hong_Kong' },
        { code: 'TWKHH', name: 'Kaohsiung Port', country: 'Taiwan', port_type: 'origin', lat: 22.6163, lng: 120.2830, timezone: 'Asia/Taipei' },
        { code: 'TWKEL', name: 'Keelung Port', country: 'Taiwan', port_type: 'origin', lat: 25.1340, lng: 121.7440, timezone: 'Asia/Taipei' },
        { code: 'TWTXG', name: 'Taichung Port', country: 'Taiwan', port_type: 'origin', lat: 24.2630, lng: 120.5170, timezone: 'Asia/Taipei' },
        { code: 'TWTPE', name: 'Taipei Port', country: 'Taiwan', port_type: 'origin', lat: 25.1540, lng: 121.3870, timezone: 'Asia/Taipei' },
        // Southeast Asia
        { code: 'SGSIN', name: 'Singapore PSA Hub', country: 'Singapore', port_type: 'hub', lat: 1.2644, lng: 103.8220, timezone: 'Asia/Singapore' },
        { code: 'MYPKG', name: 'Port Klang Westports', country: 'Malaysia', port_type: 'hub', lat: 2.9510, lng: 101.3090, timezone: 'Asia/Kuala_Lumpur' },
        { code: 'MYTPP', name: 'Tanjung Pelepas (PTP)', country: 'Malaysia', port_type: 'hub', lat: 1.3620, lng: 103.5480, timezone: 'Asia/Kuala_Lumpur' },
        { code: 'MYPEN', name: 'Penang Port', country: 'Malaysia', port_type: 'origin', lat: 5.4140, lng: 100.3540, timezone: 'Asia/Kuala_Lumpur' },
        { code: 'MYPGU', name: 'Pasir Gudang Port', country: 'Malaysia', port_type: 'origin', lat: 1.4360, lng: 103.9040, timezone: 'Asia/Kuala_Lumpur' },
        { code: 'THLCH', name: 'Laem Chabang', country: 'Thailand', port_type: 'origin', lat: 13.0827, lng: 100.8830, timezone: 'Asia/Bangkok' },
        { code: 'THBKK', name: 'Bangkok Port (Klong Toey)', country: 'Thailand', port_type: 'origin', lat: 13.7040, lng: 100.5730, timezone: 'Asia/Bangkok' },
        { code: 'VNSGN', name: 'Ho Chi Minh Cat Lai', country: 'Vietnam', port_type: 'origin', lat: 10.7680, lng: 106.7940, timezone: 'Asia/Ho_Chi_Minh' },
        { code: 'VNHPH', name: 'Haiphong Port', country: 'Vietnam', port_type: 'origin', lat: 20.8650, lng: 106.7050, timezone: 'Asia/Ho_Chi_Minh' },
        { code: 'VNDAD', name: 'Da Nang Port', country: 'Vietnam', port_type: 'origin', lat: 16.1180, lng: 108.2180, timezone: 'Asia/Ho_Chi_Minh' },
        { code: 'PHMNL', name: 'Manila South / MICT', country: 'Philippines', port_type: 'origin', lat: 14.6020, lng: 120.9550, timezone: 'Asia/Manila' },
        { code: 'PHCEB', name: 'Cebu Port', country: 'Philippines', port_type: 'origin', lat: 10.3050, lng: 123.9120, timezone: 'Asia/Manila' },
        // Indonesia (Destination PODs)
        { code: 'IDTPP', name: 'Tanjung Priok (Jakarta)', country: 'Indonesia', port_type: 'destination', lat: -6.1025, lng: 106.8806, timezone: 'Asia/Jakarta' },
        { code: 'IDSUB', name: 'Tanjung Perak (Surabaya)', country: 'Indonesia', port_type: 'destination', lat: -7.2008, lng: 112.7330, timezone: 'Asia/Jakarta' },
        { code: 'IDSRG', name: 'Tanjung Emas (Semarang)', country: 'Indonesia', port_type: 'destination', lat: -6.9490, lng: 110.4260, timezone: 'Asia/Jakarta' },
        { code: 'IDBLW', name: 'Belawan Port (Medan)', country: 'Indonesia', port_type: 'destination', lat: 3.7840, lng: 98.6930, timezone: 'Asia/Jakarta' },
        { code: 'IDMAK', name: 'Makassar New Port', country: 'Indonesia', port_type: 'destination', lat: -5.1150, lng: 119.4060, timezone: 'Asia/Makassar' },
        { code: 'IDPNJ', name: 'Panjang Port (Lampung)', country: 'Indonesia', port_type: 'destination', lat: -5.4740, lng: 105.3170, timezone: 'Asia/Jakarta' },
        { code: 'IDBPN', name: 'Kariangau Port (Balikpapan)', country: 'Indonesia', port_type: 'destination', lat: -1.2130, lng: 116.8090, timezone: 'Asia/Makassar' },
        // South Asia, Middle East, Europe, Australia, USA
        { code: 'INNSA', name: 'Nhava Sheva (JNPT Mumbai)', country: 'India', port_type: 'origin', lat: 18.9500, lng: 72.9500, timezone: 'Asia/Kolkata' },
        { code: 'INMAA', name: 'Chennai Port', country: 'India', port_type: 'origin', lat: 13.0890, lng: 80.2920, timezone: 'Asia/Kolkata' },
        { code: 'LKCMB', name: 'Colombo Port', country: 'Sri Lanka', port_type: 'hub', lat: 6.9490, lng: 79.8440, timezone: 'Asia/Colombo' },
        { code: 'AEJEA', name: 'Jebel Ali Port (Dubai)', country: 'UAE', port_type: 'hub', lat: 24.9960, lng: 55.0600, timezone: 'Asia/Dubai' },
        { code: 'NLRTM', name: 'Rotterdam Port', country: 'Netherlands', port_type: 'origin', lat: 51.9490, lng: 4.1420, timezone: 'Europe/Amsterdam' },
        { code: 'DEHAM', name: 'Hamburg Port', country: 'Germany', port_type: 'origin', lat: 53.5320, lng: 9.9350, timezone: 'Europe/Berlin' },
        { code: 'AUMEL', name: 'Melbourne Port', country: 'Australia', port_type: 'origin', lat: -37.8260, lng: 144.9130, timezone: 'Australia/Melbourne' },
        { code: 'USLAX', name: 'Los Angeles Port', country: 'United States', port_type: 'origin', lat: 33.7400, lng: -118.2700, timezone: 'America/Los_Angeles' },
    ];

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function haversineKm(lat1, lng1, lat2, lng2) {
        const toRad = (d) => (d * Math.PI) / 180;
        const R = 6371;
        const dLat = toRad(lat2 - lat1);
        const dLng = toRad(lng2 - lng1);
        const a = Math.sin(dLat / 2) ** 2 +
            Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function formatKm(km) {
        if (km < 1) return '<1 km';
        if (km < 100) return `${Math.round(km)} km`;
        return `${Math.round(km).toLocaleString('id-ID')} km`;
    }

    function mount(opts) {
        const mapEl = typeof opts.mapEl === 'string' ? document.getElementById(opts.mapEl) : opts.mapEl;
        const searchEl = opts.searchEl ? document.getElementById(opts.searchEl) : null;
        const suggestEl = opts.suggestEl ? document.getElementById(opts.suggestEl) : null;
        const suggestHeadingEl = opts.suggestHeadingEl ? document.getElementById(opts.suggestHeadingEl) : null;
        const statusEl = opts.statusEl ? document.getElementById(opts.statusEl) : null;

        const codeInput = opts.codeInput ? document.getElementById(opts.codeInput) : null;
        const nameInput = opts.nameInput ? document.getElementById(opts.nameInput) : null;
        const countryInput = opts.countryInput ? document.getElementById(opts.countryInput) : null;
        const typeInput = opts.typeInput ? document.getElementById(opts.typeInput) : null;
        const latInput = opts.latInput ? document.getElementById(opts.latInput) : null;
        const lngInput = opts.lngInput ? document.getElementById(opts.lngInput) : null;
        const tzInput = opts.tzInput ? document.getElementById(opts.tzInput) : null;

        let existingPorts = Array.isArray(opts.existingPorts) ? [...opts.existingPorts] : [];
        let map = null;
        let existingLayer = null;
        let selectedPin = null;

        function existingCodesSet() {
            return new Set(existingPorts.map(p => String(p.code || '').toUpperCase()));
        }

        function combinedSearchPool() {
            const byCode = new Map();
            PORT_CATALOG.forEach(p => {
                byCode.set(p.code, { ...p, registered: false });
            });
            existingPorts.forEach(p => {
                const code = String(p.code || '').toUpperCase();
                if (!code || p.lat == null || p.lng == null) return;
                const existing = byCode.get(code);
                byCode.set(code, {
                    code,
                    name: p.name || existing?.name || code,
                    country: p.country || existing?.country || '',
                    port_type: p.port_type || existing?.port_type || 'origin',
                    lat: Number(p.lat),
                    lng: Number(p.lng),
                    timezone: p.timezone || existing?.timezone || '',
                    registered: true,
                });
            });
            return Array.from(byCode.values());
        }

        function setStatus(text, tone = 'info') {
            if (!statusEl) return;
            statusEl.textContent = text;
            statusEl.className = `port-picker-hint ${tone}`;
        }

        function placePin(lat, lng, options = {}) {
            const { pan = false, zoom = null, updateInputs = true, updateNearby = true } = options;
            const cLat = Number(lat);
            const cLng = Number(lng);
            if (!Number.isFinite(cLat) || !Number.isFinite(cLng)) return;

            if (updateInputs) {
                if (latInput) latInput.value = cLat.toFixed(4);
                if (lngInput) lngInput.value = cLng.toFixed(4);
            }

            if (map) {
                if (!selectedPin) {
                    const pinIcon = L.divIcon({
                        className: 'picker-pin-icon',
                        html: '<div class="picker-pin-ring"></div><div class="picker-pin-dot"></div>',
                        iconSize: [26, 26],
                        iconAnchor: [13, 13],
                    });
                    selectedPin = L.marker([cLat, cLng], {
                        icon: pinIcon,
                        draggable: true,
                        zIndexOffset: 1000,
                    }).addTo(map);

                    selectedPin.on('dragend', () => {
                        const pos = selectedPin.getLatLng();
                        if (latInput) latInput.value = pos.lat.toFixed(4);
                        if (lngInput) lngInput.value = pos.lng.toFixed(4);
                        renderNearbySuggestions(pos.lat, pos.lng);
                        setStatus(`Titik digeser ke ${pos.lat.toFixed(4)}, ${pos.lng.toFixed(4)}. Pilih saran pelabuhan terdekat di bawah atau simpan koordinat ini.`, 'info');
                    });
                } else {
                    selectedPin.setLatLng([cLat, cLng]);
                }

                if (pan) {
                    const targetZoom = zoom != null ? Math.max(map.getZoom(), zoom) : map.getZoom();
                    map.setView([cLat, cLng], targetZoom, { animate: true });
                }
            }

            if (updateNearby) {
                renderNearbySuggestions(cLat, cLng);
            }
        }

        function applySuggestion(port) {
            const isRegistered = existingCodesSet().has(port.code);

            placePin(port.lat, port.lng, { pan: true, zoom: 6, updateInputs: true, updateNearby: true });

            if (!isRegistered) {
                if (codeInput) codeInput.value = port.code;
                if (nameInput) nameInput.value = port.name;
                if (countryInput) countryInput.value = port.country;
                if (typeInput && !opts.lockPortType && port.port_type) {
                    typeInput.value = port.port_type;
                }
                if (tzInput && port.timezone) tzInput.value = port.timezone;
                setStatus(`Saran ${port.code} — ${port.name} diterapkan (${port.lat.toFixed(4)}, ${port.lng.toFixed(4)}). Anda tetap bisa menggeser pin jika perlu.`, 'success');
            } else {
                // Already registered: snap coordinates nearby as reference, warn user so they know it already exists
                if (countryInput && !countryInput.value) countryInput.value = port.country;
                if (tzInput && port.timezone) tzInput.value = port.timezone;
                setStatus(`Koordinat dipusatkan ke sekitar ${port.code} — ${port.name} (sudah terdaftar di Master Port). Geser pin di peta untuk titik pelabuhan baru di dekatnya.`, 'warn');
            }
        }

        function renderChips(items, mode) {
            if (!suggestEl) return;
            if (suggestHeadingEl) {
                suggestHeadingEl.textContent = mode === 'search'
                    ? 'Hasil pencarian pelabuhan (klik untuk isi otomatis & geser peta):'
                    : (mode === 'nearby'
                        ? 'Saran pelabuhan / koordinat terdekat dari titik klik:'
                        : 'Saran populer belum terdaftar (klik peta atau pilih salah satu):');
            }

            if (!items.length) {
                suggestEl.innerHTML = '<span style="font-size:12px; color:var(--ink-muted);">Tidak ada saran cocok — klik langsung lokasi pelabuhan di peta untuk menentukan koordinat.</span>';
                return;
            }

            suggestEl.innerHTML = items.map((p, idx) => {
                const distText = p.distanceKm != null ? ` · ${formatKm(p.distanceKm)}` : '';
                const tag = p.registered
                    ? '<span class="port-chip-tag existing">Terdaftar</span>'
                    : '<span class="port-chip-tag new">Pakai</span>';
                return `
                    <button type="button" class="port-suggest-chip ${p.registered ? 'is-registered' : ''}" data-suggest-idx="${idx}">
                        <span class="mono" style="font-weight:700;">${escHtml(p.code)}</span>
                        <span>${escHtml(p.name)}</span>
                        <span style="color:var(--ink-muted); font-size:11px;">${escHtml(p.country)}${distText}</span>
                        ${tag}
                    </button>
                `;
            }).join('');

            suggestEl.querySelectorAll('button[data-suggest-idx]').forEach(btn => {
                btn.addEventListener('click', () => {
                    const item = items[Number(btn.dataset.suggestIdx)];
                    if (item) applySuggestion(item);
                });
            });
        }

        function renderNearbySuggestions(lat, lng) {
            const pool = combinedSearchPool();
            const ranked = pool
                .map(p => ({ ...p, distanceKm: haversineKm(lat, lng, p.lat, p.lng) }))
                .sort((a, b) => a.distanceKm - b.distanceKm)
                .slice(0, 5);
            renderChips(ranked, 'nearby');
        }

        function renderDefaultSuggestions() {
            const registered = existingCodesSet();
            const priorityCodes = ['JPOSA', 'JPUKB', 'JPTYO', 'CNTAO', 'CNXMN', 'HKHKG', 'VNSGN', 'MYPEN', 'IDSRG', 'IDBLW'];
            const pool = combinedSearchPool();
            const picks = [];

            priorityCodes.forEach(code => {
                const found = pool.find(p => p.code === code && !registered.has(p.code));
                if (found) picks.push(found);
            });

            if (picks.length < 6) {
                pool.filter(p => !registered.has(p.code) && !picks.some(x => x.code === p.code))
                    .slice(0, 6 - picks.length)
                    .forEach(p => picks.push(p));
            }

            renderChips(picks.slice(0, 6), 'default');
        }

        function renderExistingDots() {
            if (!existingLayer) return;
            existingLayer.clearLayers();
            existingPorts.forEach(p => {
                if (p.lat == null || p.lng == null) return;
                const isDest = p.port_type === 'destination';
                L.circleMarker([Number(p.lat), Number(p.lng)], {
                    radius: 4.5,
                    fillColor: isDest ? '#10b981' : '#4f6ef7',
                    fillOpacity: 0.9,
                    color: '#ffffff',
                    weight: 1.5,
                })
                    .bindTooltip(`<strong class="mono">${escHtml(p.code)}</strong> — ${escHtml(p.name)} (${escHtml(p.country)}) · <em>Terdaftar</em>`, {
                        direction: 'top',
                        offset: [0, -6],
                    })
                    .addTo(existingLayer);
            });
        }

        function initLeaflet() {
            if (!mapEl) return;
            if (typeof L === 'undefined') {
                mapEl.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:100%;color:#94a3b8;font-size:12.5px;padding:16px;text-align:center;">Peta Leaflet gagal dimuat. Anda tetap dapat memilih saran pelabuhan di bawah atau mengetik Latitude/Longitude manual.</div>';
                return;
            }

            map = L.map(mapEl, {
                center: [16.5, 117.0],
                zoom: 3.5,
                minZoom: 2,
                maxZoom: 15,
                zoomSnap: 0.5,
                worldCopyJump: true,
            });

            map.createPane('pickerRefPane');
            map.getPane('pickerRefPane').style.zIndex = 250;
            map.getPane('pickerRefPane').style.pointerEvents = 'none';

            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}', {
                attribution: 'Tiles &copy; Esri',
                maxZoom: 16,
                minZoom: 2,
            }).addTo(map);

            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Reference/MapServer/tile/{z}/{y}/{x}', {
                maxZoom: 16,
                minZoom: 5,
                opacity: 0.9,
                pane: 'pickerRefPane',
            }).addTo(map);

            existingLayer = L.layerGroup().addTo(map);
            renderExistingDots();

            map.on('click', (e) => {
                const { lat, lng } = e.latlng;
                placePin(lat, lng, { pan: false, updateInputs: true, updateNearby: true });
                setStatus(`Koordinat dipilih: ${lat.toFixed(4)}, ${lng.toFixed(4)}. Klik saran pelabuhan terdekat di bawah untuk snap & isi otomatis.`, 'info');
            });

            // Restore old form values if validation failed and reloaded
            if (latInput && lngInput && latInput.value !== '' && lngInput.value !== '') {
                placePin(parseFloat(latInput.value), parseFloat(lngInput.value), {
                    pan: true,
                    zoom: 5,
                    updateInputs: false,
                    updateNearby: true,
                });
            }
        }

        if (searchEl) {
            searchEl.addEventListener('input', () => {
                const q = searchEl.value.trim().toLowerCase();
                if (!q) {
                    if (latInput && lngInput && latInput.value !== '' && lngInput.value !== '') {
                        renderNearbySuggestions(parseFloat(latInput.value), parseFloat(lngInput.value));
                    } else {
                        renderDefaultSuggestions();
                    }
                    return;
                }
                const matches = combinedSearchPool()
                    .filter(p =>
                        p.code.toLowerCase().includes(q) ||
                        p.name.toLowerCase().includes(q) ||
                        p.country.toLowerCase().includes(q)
                    )
                    .slice(0, 6);
                renderChips(matches, 'search');
            });
        }

        function syncManualCoords() {
            if (!latInput || !lngInput) return;
            const lat = parseFloat(latInput.value);
            const lng = parseFloat(lngInput.value);
            if (Number.isFinite(lat) && Number.isFinite(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
                placePin(lat, lng, { pan: true, zoom: 5, updateInputs: false, updateNearby: true });
            }
        }

        latInput?.addEventListener('change', syncManualCoords);
        lngInput?.addEventListener('change', syncManualCoords);

        if (codeInput) {
            codeInput.addEventListener('input', () => {
                codeInput.value = codeInput.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
            });
        }

        initLeaflet();
        if (!(latInput && lngInput && latInput.value !== '' && lngInput.value !== '')) {
            renderDefaultSuggestions();
        }

        return {
            invalidateSize() {
                if (map) {
                    map.invalidateSize({ animate: false });
                }
            },
            addExistingPort(port) {
                existingPorts.push({
                    code: port.code,
                    name: port.name,
                    country: port.country,
                    port_type: port.port_type,
                    lat: port.latitude ?? port.lat,
                    lng: port.longitude ?? port.lng,
                    timezone: port.timezone,
                });
                renderExistingDots();
            },
            reset() {
                if (searchEl) searchEl.value = '';
                if (selectedPin && map) {
                    map.removeLayer(selectedPin);
                    selectedPin = null;
                }
                if (map) {
                    map.setView([16.5, 117.0], 3.5, { animate: false });
                }
                renderDefaultSuggestions();
                setStatus('Klik titik pelabuhan di peta atau cari nama pelabuhan untuk saran koordinat terdekat.', 'info');
            },
        };
    }

    window.VessTrackPortPicker = { mount, catalog: PORT_CATALOG };
})();
