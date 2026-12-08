// School Network Map components (Prompt 14, §8.8.1, §8.8.4, MAP-03, MAP-04). Registered on Livewire's Alpine; MapLibre
// GL JS (pinned, BSD-3-Clause) is loaded with a dynamic import ONLY when a map component starts, so no other page
// downloads it (low-end Android and slow connections, §8.8.4). If the tile service or WebGL fails, the component shows
// "Map unavailable"; the list view and typed coordinates always remain (§8.8.4 "Mapping is never a single point of
// failure"). Points come only from the authorized GeoJSON endpoint for the visible area and filters; the server applies
// scope and field minimisation (§8.8.1 "never by hiding markers in the browser").

const LIBERIA = [[-11.6, 4.3], [-7.3, 8.6]];
const LOAD_TIMEOUT_MS = 15000;
const DEBOUNCE_MS = 400;

let maplibrePromise = null;
// MapLibre draws tiles in a web worker that it loads from a separate file. Vite bundles that worker as its own ES-module
// chunk (?worker&url); MapLibre is told where it is. Both are downloaded only by a page with a map.
function loadMapLibre() {
    maplibrePromise ??= Promise.all([
        import('maplibre-gl'),
        import('maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url'),
        import('maplibre-gl/dist/maplibre-gl.css'),
    ]).then(([m, worker]) => {
        const maplibregl = m.default ?? m;
        maplibregl.setWorkerUrl(worker.default);

        return maplibregl;
    });

    return maplibrePromise;
}

function webglAvailable() {
    try {
        const canvas = document.createElement('canvas');

        return !!(canvas.getContext('webgl2') || canvas.getContext('webgl'));
    } catch {
        return false;
    }
}

/**
 * Starts a MapLibre map in `container`. Resolves with the map once its style has loaded (tiles then stream in, which can
 * take a while on a slow connection); rejects when WebGL is missing or the style cannot be loaded in time. `onBroken`
 * is called if the base map stops answering later (network error or 5xx, e.g. the tile service is stopped). A single
 * missing tile or glyph is not a failure.
 */
async function startMap(container, styleUrl, onBroken = () => {}) {
    if (!webglAvailable()) throw new Error('webgl');
    const maplibregl = await loadMapLibre();
    const map = new maplibregl.Map({
        container,
        style: styleUrl,
        bounds: LIBERIA,
        fitBoundsOptions: { padding: 20 },
        attributionControl: { compact: false },
        cooperativeGestures: false,
        maxZoom: 17,
    });
    map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');

    await new Promise((resolve, reject) => {
        let started = false;
        const timer = setTimeout(() => { if (!started) reject(new Error('timeout')); }, LOAD_TIMEOUT_MS);
        map.once('style.load', () => { started = true; clearTimeout(timer); resolve(); });
        map.on('error', (e) => {
            const status = e?.error?.status;
            const basemapDown = e?.sourceId === 'basemap' && (status === undefined || status === 0 || status >= 500);
            if (!started) {
                clearTimeout(timer);
                reject(e?.error ?? new Error('map'));
            } else if (basemapDown) {
                onBroken();
            }
        });
    });

    return { map, maplibregl };
}

const COLOURS = { verified: '#166534', pending: '#b45309', rejected: '#b91c1c' };

export function altSchoolMap({ geoUrl, styleUrl, query = '' } = {}) {
    let map = null;
    let maplibregl = null;
    let timer = null;
    let controller = null;

    return {
        state: 'loading', // loading | ready | unavailable
        selected: null,
        meta: null,
        query,
        failed: false,

        async init() {
            try {
                ({ map, maplibregl } = await startMap(this.$refs.canvas, styleUrl, () => { this.state = 'unavailable'; }));
            } catch {
                this.state = 'unavailable';

                return;
            }
            this.addLayers();
            this.state = 'ready';
            map.on('moveend', () => this.schedule());
            this.load();
        },

        destroy() {
            controller?.abort();
            map?.remove();
        },

        filtersChanged(detail) {
            this.query = detail?.query ?? '';
            this.selected = null;
            this.schedule();
        },

        schedule() {
            clearTimeout(timer);
            timer = setTimeout(() => this.load(), DEBOUNCE_MS);
        },

        async load() {
            if (!map) return;
            controller?.abort();
            controller = new AbortController();
            const b = map.getBounds();
            const bbox = [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()].map((n) => Math.max(-180, Math.min(180, n)).toFixed(4));
            bbox[1] = Math.max(-90, bbox[1]); bbox[3] = Math.min(90, bbox[3]);
            const url = `${geoUrl}?bbox=${bbox.join(',')}${this.query ? `&${this.query}` : ''}`;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/geo+json' }, credentials: 'same-origin', signal: controller.signal });
                if (!response.ok) throw new Error(String(response.status));
                const data = await response.json();
                this.meta = data.meta;
                this.failed = false;
                map.getSource('schools')?.setData(data);
            } catch (e) {
                if (e?.name !== 'AbortError') this.failed = true;
            }
        },

        addLayers() {
            map.addSource('schools', { type: 'geojson', data: { type: 'FeatureCollection', features: [] }, cluster: true, clusterMaxZoom: 11, clusterRadius: 45 });
            map.addLayer({ id: 'clusters', type: 'circle', source: 'schools', filter: ['has', 'point_count'],
                paint: { 'circle-color': '#1e3a5f', 'circle-opacity': 0.85, 'circle-stroke-color': '#ffffff', 'circle-stroke-width': 2,
                    'circle-radius': ['step', ['get', 'point_count'], 14, 10, 18, 50, 24] } });
            map.addLayer({ id: 'cluster-count', type: 'symbol', source: 'schools', filter: ['has', 'point_count'],
                layout: { 'text-field': ['get', 'point_count_abbreviated'], 'text-font': ['Noto Sans Regular'], 'text-size': 12 },
                paint: { 'text-color': '#ffffff' } });
            map.addLayer({ id: 'school', type: 'circle', source: 'schools', filter: ['!', ['has', 'point_count']],
                paint: {
                    'circle-radius': 8,
                    'circle-color': ['match', ['coalesce', ['get', 'verification'], 'verified'], 'pending', COLOURS.pending, 'rejected', COLOURS.rejected, COLOURS.verified],
                    // Not colour alone: unverified points have a thick white ring, verified ones a thin one (§30.5).
                    'circle-stroke-color': '#ffffff',
                    'circle-stroke-width': ['match', ['coalesce', ['get', 'verification'], 'verified'], 'verified', 1.5, 4],
                } });
            map.on('click', 'clusters', async (e) => {
                const feature = map.queryRenderedFeatures(e.point, { layers: ['clusters'] })[0];
                const zoom = await map.getSource('schools').getClusterExpansionZoom(feature.properties.cluster_id);
                map.easeTo({ center: feature.geometry.coordinates, zoom });
            });
            map.on('click', 'school', (e) => {
                const p = { ...e.features[0].properties };
                if (typeof p.levels === 'string') {
                    try { p.levels = JSON.parse(p.levels); } catch { p.levels = []; }
                }
                this.selected = p;
                this.$nextTick(() => this.$refs.detail?.focus());
            });
            for (const layer of ['clusters', 'school']) {
                map.on('mouseenter', layer, () => { map.getCanvas().style.cursor = 'pointer'; });
                map.on('mouseleave', layer, () => { map.getCanvas().style.cursor = ''; });
            }
        },

        statusLabel(status) {
            return { verified: 'Verified', pending: 'Not verified yet', rejected: 'Rejected', none: 'No location' }[status] ?? status;
        },
    };
}

/**
 * Location picker for capture and correction forms (§8.8.2): the device's location (with a plain explanation that it
 * can be unavailable or inaccurate), a pin to place or drag, or typed coordinates. The Livewire form holds the values
 * and the server validates them; if the map cannot load, typing still works.
 */
export function altLocationPicker({ latitude, longitude, method, accuracy, styleUrl } = {}) {
    let map = null;
    let marker = null;

    return {
        latitude,
        longitude,
        method,
        accuracy,
        busy: false,
        message: '',
        mapState: 'closed', // closed | loading | ready | unavailable

        useDevice() {
            this.message = '';
            if (!('geolocation' in navigator)) {
                this.message = 'This device cannot share its location. Place a pin or type the coordinates.';

                return;
            }
            this.busy = true;
            navigator.geolocation.getCurrentPosition((position) => {
                this.busy = false;
                this.set(position.coords.latitude, position.coords.longitude, 'device');
                this.accuracy = position.coords.accuracy ? position.coords.accuracy.toFixed(1) : '';
                this.message = `Location received (accuracy about ${Math.round(position.coords.accuracy)} m). Check it on the map if you can.`;
            }, (error) => {
                this.busy = false;
                this.message = {
                    1: 'Location permission was refused. Place a pin or type the coordinates instead.',
                    2: 'The device could not find its location here. Place a pin or type the coordinates.',
                    3: 'Finding the location took too long. Try again outside, or place a pin or type the coordinates.',
                }[error.code] ?? 'The location is not available. Place a pin or type the coordinates.';
            }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
        },

        typed() {
            this.method = 'manual';
            this.accuracy = '';
            this.moveMarker();
        },

        async openMap() {
            if (this.mapState === 'ready' || this.mapState === 'loading') return;
            this.mapState = 'loading';
            try {
                const started = await startMap(this.$refs.canvas, styleUrl, () => { this.mapState = 'unavailable'; });
                map = started.map;
                marker = new started.maplibregl.Marker({ draggable: true, color: '#1e3a5f' });
                marker.on('dragend', () => {
                    const p = marker.getLngLat();
                    this.set(p.lat, p.lng, 'pin');
                });
                map.on('click', (e) => this.set(e.lngLat.lat, e.lngLat.lng, 'pin'));
                this.mapState = 'ready';
                this.moveMarker(true);
            } catch {
                this.mapState = 'unavailable';
            }
        },

        set(lat, lon, how) {
            this.latitude = Number(lat).toFixed(6);
            this.longitude = Number(lon).toFixed(6);
            this.method = how;
            if (how !== 'device') this.accuracy = '';
            this.moveMarker(how === 'device');
        },

        moveMarker(fly = false) {
            if (!map || !marker) return;
            const lat = Number(this.latitude);
            const lon = Number(this.longitude);
            if (!Number.isFinite(lat) || !Number.isFinite(lon) || (lat === 0 && lon === 0) || Math.abs(lat) > 90 || Math.abs(lon) > 180) return;
            marker.setLngLat([lon, lat]).addTo(map);
            if (fly) map.flyTo({ center: [lon, lat], zoom: Math.max(map.getZoom(), 14) });
        },

        destroy() {
            map?.remove();
        },
    };
}

export function registerAltMap(Alpine) {
    Alpine.data('altSchoolMap', altSchoolMap);
    Alpine.data('altLocationPicker', altLocationPicker);
}

if (window.Alpine) {
    registerAltMap(window.Alpine);
} else {
    document.addEventListener('alpine:init', () => registerAltMap(window.Alpine));
}
