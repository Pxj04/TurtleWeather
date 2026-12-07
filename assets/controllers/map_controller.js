import { Controller } from '@hotwired/stimulus';
import L from 'leaflet';
import 'leaflet/dist/leaflet.min.css';

/*
 * Mapa pogody (SRS 3.4) — draft v2.
 *
 *  - podkład: OpenStreetMap przez Leaflet (kafelki pobiera przeglądarka, SRS 2.1),
 *  - kolorowa warstwa temperatura / opady / wiatr (WF-13): każdy piksel liczony z maks. 3 najbliższych
 *    stacji w promieniu 150 km, waga 1/odległość² (ta sama reguła co WF-10/WF-11 i WeatherInterpolator.php),
 *    przycięta do granic PL/CZ/GR,
 *  - suwak czasu co 3 h na 5 dni (WF-14),
 *  - kliknięcie w dowolny punkt → pogoda w tym punkcie (WF-15),
 *  - przyciski krajów: płynny przelot do Polski / Czech / Grecji.
 */

const MAX_STATIONS = 3;
const RADIUS_KM = 150;
const SAME_POINT_KM = 0.5;

const TIMEZONES = { PL: 'Europe/Warsaw', CZ: 'Europe/Prague', GR: 'Europe/Athens' };

// Polskie nazwy regionów (w bazie są angielskie nazwy z GeoNames).
const REGION_PL = {
    'Greater Poland': 'wielkopolskie', 'Kujawsko-Pomorskie': 'kujawsko-pomorskie', 'Lesser Poland': 'małopolskie',
    'Lower Silesia': 'dolnośląskie', Lublin: 'lubelskie', Lubusz: 'lubuskie', Mazovia: 'mazowieckie',
    'Opole Voivodeship': 'opolskie', Podlasie: 'podlaskie', Pomerania: 'pomorskie', Silesia: 'śląskie',
    Subcarpathia: 'podkarpackie', 'Warmia-Masuria': 'warmińsko-mazurskie', 'West Pomerania': 'zachodniopomorskie',
    'Łódź Voivodeship': 'łódzkie', 'Świętokrzyskie': 'świętokrzyskie',
    'Carlsbad Region': 'kraj karlowarski', 'Central Bohemia': 'kraj środkowoczeski', 'Hradec Králové Region': 'kraj hradecki',
    'Liberec Region': 'kraj liberecki', 'Moravian-Silesian Region': 'kraj morawsko-śląski', 'Olomouc Region': 'kraj ołomuniecki',
    'Pardubice Region': 'kraj pardubicki', 'Plzeň Region': 'kraj pilzneński', Prague: 'Praga',
    'South Bohemian Region': 'kraj południowoczeski', 'South Moravian': 'kraj południowomorawski', Vysocina: 'kraj Wysoczyna',
    'Zlín': 'kraj zliński', 'Ústí nad Labem Region': 'kraj usteński',
    Attica: 'Attyka', 'Central Greece': 'Grecja Środkowa', 'Central Macedonia': 'Macedonia Środkowa', Crete: 'Kreta',
    'East Macedonia and Thrace': 'Macedonia Wschodnia i Tracja', Epirus: 'Epir', 'Ionian Islands': 'Wyspy Jońskie',
    'North Aegean': 'Wyspy Egejskie Północne', Peloponnese: 'Peloponez', 'South Aegean': 'Wyspy Egejskie Południowe',
    Thessaly: 'Tesalia', 'West Greece': 'Grecja Zachodnia', 'West Macedonia': 'Macedonia Zachodnia',
};
const COND_EMOJI = { clear: '☀️', clouds: '☁️', rain: '🌧️', snow: '🌨️', storm: '⛈️', fog: '🌫️', wind: '💨' };

// Indeksy w tablicy wartości z /map/data.json
const V = { temp: 0, feels: 1, wind: 2, rain: 3, cond: 4, src: 5, hum: 6, pres: 7 };

// Jednostki użytkownika (WF-32) — dane z serwera są zawsze w °C i km/h, przeliczamy tylko do wyświetlenia.
const UNITS = { temp: 'C', wind: 'kmh' };
const toTemp = (c) => (UNITS.temp === 'F' ? c * 9 / 5 + 32 : c);
const toWind = (kmh) => (UNITS.wind === 'ms' ? kmh / 3.6 : kmh);
const windUnit = () => (UNITS.wind === 'ms' ? 'm/s' : 'km/h');

// Skale kolorów: [wartość, r, g, b, alfa]
const SCALES = {
    temp: {
        get unit() { return UNITS.temp === 'F' ? '°F' : '°C'; },
        conv: toTemp,
        index: V.temp,
        stops: [[-15, 44, 62, 150, 1], [-5, 59, 111, 182, 1], [0, 89, 165, 201, 1], [5, 159, 211, 168, 1],
            [12, 242, 208, 107, 1], [20, 233, 138, 58, 1], [28, 200, 69, 47, 1], [36, 142, 42, 42, 1]],
        format: (v) => `${Math.round(toTemp(v))}°`,
    },
    rain: {
        unit: 'mm/3h',
        conv: (v) => v,
        index: V.rain,
        stops: [[0, 205, 222, 232, 0.22], [0.2, 150, 200, 225, 0.55], [1, 90, 160, 210, 0.85], [3, 50, 110, 190, 1],
            [6, 40, 60, 150, 1], [10, 110, 40, 140, 1]],
        format: (v) => `${v >= 0.05 ? v.toFixed(1).replace('.0', '') : '0'} mm`,
    },
    wind: {
        get unit() { return windUnit(); },
        conv: toWind,
        index: V.wind,
        stops: [[0, 238, 243, 234, 0.25], [10, 191, 227, 194, 0.8], [20, 124, 196, 154, 1], [35, 59, 154, 138, 1],
            [50, 34, 87, 107, 1], [70, 90, 40, 110, 1]],
        format: (v) => `${Math.round(toWind(v))} ${windUnit()}`,
    },
};

/**
 * Rozciąga skalę na zakres danych z całych 5 dni (np. -8…+18 °C zamiast -15…36 °C),
 * żeby różnice były widoczne. Zakres jest stały dla całego suwaka, więc kolory między godzinami da się porównać.
 */
function fitScale(base, lo, hi) {
    const from = base.stops[0][0];
    const to = base.stops[base.stops.length - 1][0];
    const stops = base.stops.map(([v, ...rgba]) => [lo + ((v - from) / (to - from)) * (hi - lo), ...rgba]);
    return { ...base, stops };
}

function colorAt(scale, v) {
    const s = scale.stops;
    if (v <= s[0][0]) return s[0].slice(1);
    for (let i = 1; i < s.length; i++) {
        if (v <= s[i][0]) {
            const a = s[i - 1];
            const b = s[i];
            const t = (v - a[0]) / (b[0] - a[0]);
            return [1, 2, 3, 4].map((k) => a[k] + (b[k] - a[k]) * t);
        }
    }
    return s[s.length - 1].slice(1);
}

function haversineKm(lat1, lng1, lat2, lng2) {
    const r = Math.PI / 180;
    const a = Math.sin(((lat2 - lat1) * r) / 2) ** 2
        + Math.cos(lat1 * r) * Math.cos(lat2 * r) * Math.sin(((lng2 - lng1) * r) / 2) ** 2;
    return 2 * 6371 * Math.asin(Math.min(1, Math.sqrt(a)));
}

function esc(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function storageGet(key) {
    try { return window.localStorage.getItem(key); } catch { return null; }
}
function storageSet(key, value) {
    try { window.localStorage.setItem(key, value); } catch { /* tryb prywatny itp. */ }
}

/* ---------- Warstwa kolorów liczona w przeglądarce (canvas) ---------- */
const FieldLayer = L.Layer.extend({
    initialize(controller) {
        this.ctrl = controller;
        this.cell = 6; // rozdzielczość obliczeń w px — obraz jest potem wygładzany przy skalowaniu
    },

    onAdd(map) {
        this._map = map;
        this.canvas = L.DomUtil.create('canvas', 'field-layer');
        map.getPane('fieldPane').appendChild(this.canvas);
        this.off = document.createElement('canvas');
        map.on('moveend zoomend resize viewreset', this.redraw, this);
        map.on('zoomstart', this.hide, this);
        this.redraw();
    },

    onRemove(map) {
        map.off('moveend zoomend resize viewreset', this.redraw, this);
        map.off('zoomstart', this.hide, this);
        this.canvas.remove();
    },

    hide() {
        this.canvas.style.visibility = 'hidden';
    },

    redraw() {
        const map = this._map;
        if (!map) return;
        const size = map.getSize();
        const { canvas } = this;
        L.DomUtil.setPosition(canvas, map.containerPointToLayerPoint([0, 0]));
        canvas.width = size.x;
        canvas.height = size.y;
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, size.x, size.y);

        const pts = this.ctrl.currentValues();
        if (!pts.length) {
            canvas.style.visibility = 'visible';
            return;
        }

        // Tryb „obszary stacji” (WF-13): każdy piksel ma kolor NAJBLIŻSZEJ stacji, widać granice obszarów.
        const areas = this.ctrl.areas;
        const cell = areas ? 3 : this.cell;
        const w = Math.ceil(size.x / cell) + 1;
        const h = Math.ceil(size.y / cell) + 1;
        this.off.width = w;
        this.off.height = h;
        const octx = this.off.getContext('2d');
        const img = octx.createImageData(w, h);
        const data = img.data;

        // W Merkatorze długość zależy tylko od x, a szerokość tylko od y.
        const lngs = new Float64Array(w);
        const lats = new Float64Array(h);
        for (let i = 0; i < w; i++) lngs[i] = map.containerPointToLatLng([i * cell, 0]).lng;
        for (let j = 0; j < h; j++) lats[j] = map.containerPointToLatLng([0, j * cell]).lat;

        const scale = this.ctrl.scale();
        const n = pts.length;
        const r2max = RADIUS_KM * RADIUS_KM;

        if (areas) {
            const owner = new Int16Array(w * h).fill(-1);
            for (let j = 0; j < h; j++) {
                const lat = lats[j];
                const kx = 111.32 * Math.cos((lat * Math.PI) / 180);
                for (let i = 0; i < w; i++) {
                    let best = -1; let bd = r2max;
                    for (let k = 0; k < n; k++) {
                        const dx = (lngs[i] - pts[k].lng) * kx;
                        const dy = (lat - pts[k].lat) * 110.57;
                        const d = dx * dx + dy * dy;
                        if (d < bd) { bd = d; best = k; }
                    }
                    owner[j * w + i] = best;
                }
            }
            for (let j = 0; j < h; j++) {
                for (let i = 0; i < w; i++) {
                    const k = owner[j * w + i];
                    if (k < 0) continue;
                    const o = (j * w + i) * 4;
                    const edge = (i + 1 < w && owner[j * w + i + 1] !== k) || (j + 1 < h && owner[(j + 1) * w + i] !== k);
                    if (edge) {
                        data[o] = 255; data[o + 1] = 255; data[o + 2] = 255; data[o + 3] = 230;
                    } else {
                        const c = colorAt(scale, pts[k].v);
                        data[o] = c[0]; data[o + 1] = c[1]; data[o + 2] = c[2]; data[o + 3] = Math.max(c[3], 0.35) * 255;
                    }
                }
            }
        }

        for (let j = 0; j < h && !areas; j++) {
            const lat = lats[j];
            const kx = 111.32 * Math.cos((lat * Math.PI) / 180);
            for (let i = 0; i < w; i++) {
                const lng = lngs[i];
                // 3 najbliższe stacje (odległość² w km², przybliżenie równoodległościowe — wystarczy do kolorowania)
                let d0 = Infinity; let d1 = Infinity; let d2 = Infinity;
                let v0 = 0; let v1 = 0; let v2 = 0;
                for (let k = 0; k < n; k++) {
                    const p = pts[k];
                    const dx = (lng - p.lng) * kx;
                    const dy = (lat - p.lat) * 110.57;
                    const d = dx * dx + dy * dy;
                    if (d > r2max || d >= d2) continue;
                    if (d < d0) { d2 = d1; v2 = v1; d1 = d0; v1 = v0; d0 = d; v0 = p.v; } else if (d < d1) { d2 = d1; v2 = v1; d1 = d; v1 = p.v; } else { d2 = d; v2 = p.v; }
                }
                if (d0 === Infinity) continue;
                let value;
                if (d0 < SAME_POINT_KM * SAME_POINT_KM) {
                    value = v0;
                } else {
                    // waga = 1 / odległość²  → 1 / d (bo d to już odległość²)
                    const w0 = 1 / d0; const w1 = d1 === Infinity ? 0 : 1 / d1; const w2 = d2 === Infinity ? 0 : 1 / d2;
                    value = (v0 * w0 + v1 * w1 + v2 * w2) / (w0 + w1 + w2);
                }
                const c = colorAt(scale, value);
                const o = (j * w + i) * 4;
                data[o] = c[0]; data[o + 1] = c[1]; data[o + 2] = c[2]; data[o + 3] = c[3] * 255;
            }
        }
        octx.putImageData(img, 0, 0);

        // Przycinamy do granic krajów, w których mamy dane.
        ctx.save();
        ctx.beginPath();
        for (const poly of this.ctrl.polygons) {
            for (const ring of poly.rings) {
                ring.forEach(([lng, lat], idx) => {
                    const p = map.latLngToContainerPoint([lat, lng]);
                    if (idx === 0) ctx.moveTo(p.x, p.y); else ctx.lineTo(p.x, p.y);
                });
                ctx.closePath();
            }
        }
        ctx.clip('evenodd');
        ctx.imageSmoothingEnabled = !areas;
        ctx.imageSmoothingQuality = 'high';
        ctx.globalAlpha = areas ? 0.7 : 0.62;
        ctx.drawImage(this.off, 0, 0, w, h, 0, 0, w * cell, h * cell);
        ctx.restore();
        canvas.style.visibility = 'visible';
    },
});

export default class extends Controller {
    static targets = ['map', 'slider', 'track', 'bubble', 'ticks', 'playButton', 'playIcon',
        'countryBox', 'countryToggle', 'countryLabel', 'countryMenu', 'countryOption',
        'layers', 'layersToggle', 'layerItem', 'warnings', 'warningsBadge',
        'cityPanel', 'frame', 'status', 'legendSample', 'legendValue'];

    static values = {
        dataUrl: String,
        bordersUrl: String,
        regionsUrl: String,
        panelUrl: String,
        rankingUrl: String,
        locale: String,
        city: Number,
        cityLat: Number,
        cityLng: Number,
        cityCountry: String,
        i18n: Object,
        tempUnit: { type: String, default: 'C' },
        windUnit: { type: String, default: 'kmh' },
    };

    async connect() {
        UNITS.temp = this.tempUnitValue;
        UNITS.wind = this.windUnitValue;
        this.layer = 'temp';
        this.areas = false;
        this.regions = [];
        this.warnings = [];
        this.step = 0;
        this.country = storageGet('tw.country') || 'PL';
        this.polygons = [];
        this.countryBounds = {};
        this.stations = [];
        this.steps = [];
        this.timer = null;
        this.pointLayer = L.layerGroup();
        this.cityMarker = null;

        this.map = L.map(this.mapTarget, {
            zoomControl: false,
            zoomSnap: 0.25,
            minZoom: 4,
            maxZoom: 12,
            worldCopyJump: false,
        });
        // Zastrzeżenie (WNF-11) i źródła danych (SRS 8) — w stopce atrybucji mapy.
        this.map.attributionControl.setPrefix(`<span class="attr-warn">⚠ ${esc(this.i18nValue.disclaimer)}</span>`);
        L.control.zoom({ position: 'bottomright' }).addTo(this.map);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '<a href="https://openweathermap.org" rel="noopener">OpenWeatherMap</a> · '
                + '<a href="https://www.geonames.org" rel="noopener">GeoNames</a> · '
                + '© <a href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap</a> · '
                + '<a href="https://www.naturalearthdata.com" rel="noopener">Natural Earth</a> · '
                + '<a href="https://leafletjs.com" rel="noopener">Leaflet</a>',
        }).addTo(this.map);
        this.map.createPane('fieldPane').style.zIndex = 350;

        // Na telefonie panel warstw startuje zwinięty, żeby nie zasłaniał mapy.
        if (!window.matchMedia('(min-width: 600px)').matches) {
            this.layersTarget.classList.add('is-collapsed');
            this.layersToggleTarget.setAttribute('aria-expanded', 'false');
        }

        // Widok startowy zanim przyjdą dane (żeby nie było szarego ekranu).
        this.map.setView([50.5, 19], 6);

        this.onFrameLoad = this.onFrameLoad.bind(this);
        this.frameTarget.addEventListener('turbo:frame-load', this.onFrameLoad);

        this.showStatus('…');
        try {
            const [borders, data, regions] = await Promise.all([
                fetch(this.bordersUrlValue).then((r) => r.json()),
                fetch(this.dataUrlValue, { headers: { Accept: 'application/json' } }).then((r) => {
                    if (!r.ok) throw new Error(`HTTP ${r.status}`);
                    return r.json();
                }),
                // Granice regionów (do ostrzeżeń) — bez nich mapa nadal działa.
                fetch(this.regionsUrlValue).then((r) => r.json()).catch(() => ({ features: [] })),
            ]);
            if (!this.map) return; // strona zdążyła się zmienić
            this.regions = regions.features || [];
            this.setupBorders(borders);
            this.setupData(data);
            this.hideStatus();
        } catch (e) {
            console.error(e);
            this.showStatus(this.i18nValue.loadError);
            return;
        }

        this.field = new FieldLayer(this).addTo(this.map);
        this.map.createPane('warnPane').style.zIndex = 420;
        this.warnLayer = L.layerGroup().addTo(this.map);
        this.stationLayer = L.layerGroup().addTo(this.map);
        this.pointLayer.addTo(this.map);
        this.buildStationMarkers();
        this.renderStep();
        this.renderLegends();
        this.updateLegend();
        this.renderWarnings();

        this.map.on('click', (e) => this.showPoint(e.latlng.lat, e.latlng.lng));
        this.map.on('moveend', () => this.syncCountryFromView());
        this.map.on('zoomend', () => this.mapTarget.classList.toggle('is-zoomed-out', this.map.getZoom() < 6));
        this.mapTarget.classList.toggle('is-zoomed-out', this.map.getZoom() < 6);

        this.initialView();
    }

    disconnect() {
        this.stopPlay();
        this.frameTarget.removeEventListener('turbo:frame-load', this.onFrameLoad);
        if (this.map) {
            this.map.remove();
            this.map = null;
        }
    }

    /* ---------- Dane ---------- */

    setupBorders(geojson) {
        for (const f of geojson.features) {
            const c = f.properties.country;
            const polys = f.geometry.type === 'Polygon' ? [f.geometry.coordinates] : f.geometry.coordinates;
            polys.forEach((rings) => this.polygons.push({ country: c, rings }));
            this.countryBounds[c] = L.geoJSON(f).getBounds();
        }

        const all = Object.values(this.countryBounds).reduce((acc, b) => acc.extend(b), L.latLngBounds([]));
        this.allBounds = all;
        this.map.setMaxBounds(all.pad(0.25));
        this.map.setMinZoom(Math.max(3, Math.floor(this.map.getBoundsZoom(all) * 4) / 4 - 0.25));

        // Przygaszenie wszystkiego poza naszymi krajami.
        const world = [[85, -180], [85, 180], [-85, 180], [-85, -180]];
        const holes = this.polygons.map((p) => p.rings[0].map(([lng, lat]) => [lat, lng]));
        L.polygon([world, ...holes], {
            stroke: false, fillColor: '#133E62', fillOpacity: 0.3, interactive: false,
        }).addTo(this.map);
        L.geoJSON(geojson, {
            style: { color: '#133E62', weight: 1.8, opacity: 0.85, fill: false },
            interactive: false,
        }).addTo(this.map);
    }

    setupData(data) {
        this.steps = data.steps;
        this.stations = data.stations;
        this.warnings = data.warnings || [];
        this.scales = { ...SCALES };
        const all = (idx) => this.stations.flatMap((s) => s.v.filter(Boolean).map((v) => v[idx]));
        const temps = all(V.temp);
        if (temps.length) {
            let lo = Math.floor(Math.min(...temps)) - 1;
            let hi = Math.ceil(Math.max(...temps)) + 1;
            if (hi - lo < 12) { const mid = (lo + hi) / 2; lo = Math.floor(mid - 6); hi = Math.ceil(mid + 6); }
            this.scales.temp = fitScale(SCALES.temp, lo, hi);
        }
        const winds = all(V.wind);
        if (winds.length) {
            this.scales.wind = fitScale(SCALES.wind, 0, Math.max(25, Math.ceil(Math.max(...winds) / 5) * 5));
        }
        this.sliderTarget.max = Math.max(0, this.steps.length - 1);
        this.sliderTarget.value = 0;
        this.renderTicks();
    }

    /** Stacje z wartością wybranej warstwy w bieżącym kroku. */
    currentValues() {
        const idx = this.scale().index;
        const out = [];
        for (const s of this.stations) {
            const v = s.v[this.step];
            if (v) out.push({ lat: s.lat, lng: s.lng, v: v[idx] });
        }
        return out;
    }

    scale() {
        return (this.scales || SCALES)[this.layer];
    }

    /* ---------- Widok startowy, kraje ---------- */

    initialView() {
        if (this.cityValue) {
            this.map.setView([this.cityLatValue, this.cityLngValue], 9, { animate: false });
            this.placeCityMarker(this.cityLatValue, this.cityLngValue);
            if (this.cityCountryValue) this.country = this.cityCountryValue;
        } else {
            this.map.fitBounds(this.countryBounds[this.country] || this.countryBounds.PL, { ...this.fitPadding(), animate: false });
        }
        this.updateCountry();
    }

    flyToCountry({ params: { country } }) {
        const b = this.countryBounds[country];
        this.closeMenus();
        if (!b) return;
        this.country = country;
        storageSet('tw.country', country);
        this.updateCountry();
        this.renderStep();
        this.map.flyToBounds(b, { ...this.fitPadding(), duration: 1.2 });
    }

    toggleCountryMenu() {
        const open = this.countryMenuTarget.hidden;
        this.countryMenuTarget.hidden = !open;
        this.countryToggleTarget.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) (this.countryMenuTarget.querySelector('[aria-checked="true"]') || this.countryOptionTargets[0])?.focus();
    }

    closeMenus() {
        if (!this.countryMenuTarget.hidden) {
            this.countryMenuTarget.hidden = true;
            this.countryToggleTarget.setAttribute('aria-expanded', 'false');
        }
    }

    outsideClick(e) {
        if (!this.countryBoxTarget.contains(e.target)) this.closeMenus();
    }

    fitPadding() {
        const desktop = window.matchMedia('(min-width: 900px)').matches;
        const cityOpen = !this.cityPanelTarget.hidden;
        return desktop
            ? { paddingTopLeft: [cityOpen ? 440 : 30, 110], paddingBottomRight: [250, 90] }
            : { paddingTopLeft: [10, 140], paddingBottomRight: [10, 110] };
    }

    syncCountryFromView() {
        const c = this.map.getCenter();
        const found = this.countryAt(c.lat, c.lng)
            || Object.keys(this.countryBounds).find((k) => this.countryBounds[k].contains(c));
        if (found && found !== this.country) {
            this.country = found;
            storageSet('tw.country', found);
            this.updateCountry();
            this.renderStep();
        }
    }

    updateCountry() {
        this.countryLabelTarget.textContent = this.i18nValue.countries[this.country] || this.country;
        this.countryOptionTargets.forEach((b) => b.setAttribute('aria-checked', b.dataset.country === this.country ? 'true' : 'false'));
        this.renderTicks();
    }

    /* ---------- Panel warstw (akordeon) ---------- */

    selectLayer({ params: { layer } }) {
        const item = this.layerItemTargets.find((li) => li.dataset.layer === layer);
        if (!item) return;
        const isMapLayer = layer !== 'warnings';

        if (isMapLayer && this.layer !== layer) {
            // Nowa warstwa: włączamy ją i rozwijamy jej szczegóły.
            this.layer = layer;
            this.renderStep();
            this.updateLegend();
            this.setOpen(item, true);
        } else {
            // Ponowne kliknięcie zwija / rozwija szczegóły.
            this.setOpen(item, !item.classList.contains('is-open'));
        }
        this.layerItemTargets.forEach((li) => li.classList.toggle('is-active', li.dataset.layer === this.layer));
    }

    /** Legenda na mapie: przykładowa stacja z jednostką aktywnej warstwy. */
    updateLegend() {
        const sample = { temp: 12, rain: 0.4, wind: 14 }[this.layer];
        const text = this.scale().format(sample);
        this.element.querySelectorAll('.st-pill--sample').forEach((el) => { el.textContent = text; });
        if (this.hasLegendValueTarget) this.legendValueTarget.textContent = this.i18nValue.legendValue[this.layer];
    }

    setOpen(item, open) {
        // W trakcie animacji chowamy paski przewijania (inaczej na ułamek sekundy migają strzałki).
        this.layersTarget.classList.add('is-animating');
        clearTimeout(this.animTimer);
        this.animTimer = setTimeout(() => this.layersTarget.classList.remove('is-animating'), 380);
        this.layerItemTargets.forEach((li) => {
            const o = li === item ? open : false;
            li.classList.toggle('is-open', o);
            li.querySelector('.layer__btn')?.setAttribute('aria-expanded', o ? 'true' : 'false');
        });
    }

    toggleLayers() {
        const collapsed = this.layersTarget.classList.toggle('is-collapsed');
        this.layersToggleTarget.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    }

    /** WF-13: przełącznik „Obszary stacji” — mozaika najbliższych stacji zamiast płynnego gradientu. */
    toggleAreas(e) {
        this.areas = e.target.checked;
        this.field?.redraw();
    }

    toggleStations(e) {
        if (e.target.checked) this.stationLayer.addTo(this.map); else this.stationLayer.remove();
    }

    /* ---------- Suwak czasu ---------- */

    changeStep() {
        this.step = Number(this.sliderTarget.value);
        this.renderStep();
    }

    prevStep() {
        this.stopPlay();
        this.goTo(this.step - 1);
    }

    nextStep() {
        this.stopPlay();
        this.goTo(this.step + 1);
    }

    goTo(i) {
        const n = this.steps.length;
        if (!n) return;
        this.step = (i + n) % n;
        this.sliderTarget.value = this.step;
        this.renderStep();
    }

    togglePlay() {
        if (this.timer) {
            this.stopPlay();
            return;
        }
        this.playIconTarget.innerHTML = '<path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/>';
        this.playButtonTarget.setAttribute('aria-label', this.i18nValue.pause);
        this.timer = setInterval(() => this.goTo(this.step + 1), 900);
    }

    stopPlay() {
        clearInterval(this.timer);
        this.timer = null;
        if (this.hasPlayIconTarget) {
            this.playIconTarget.innerHTML = '<path d="M8 5v14l11-7Z"/>';
            this.playButtonTarget.setAttribute('aria-label', this.i18nValue.play);
        }
    }

    renderStep() {
        if (!this.steps.length) return;
        const n = this.steps.length;
        const ts = this.steps[this.step];
        const tz = TIMEZONES[this.country] || TIMEZONES.PL;
        const day = new Intl.DateTimeFormat(this.localeValue, { weekday: 'long', day: '2-digit', month: '2-digit', timeZone: tz }).format(new Date(ts * 1000));
        const hour = new Intl.DateTimeFormat(this.localeValue, { hour: '2-digit', minute: '2-digit', timeZone: tz }).format(new Date(ts * 1000));
        this.bubbleTarget.innerHTML = `${esc(day)} <b>${esc(hour)}</b>`;
        // Dymek nad uchwytem suwaka (uchwyt ma 18 px, więc korygujemy o jego połowę).
        const pct = n > 1 ? this.step / (n - 1) : 0;
        this.bubbleTarget.style.left = `calc(${pct * 100}% + ${9 - pct * 18}px)`;
        this.sliderTarget.setAttribute('aria-valuetext', `${day} ${hour}`);
        this.field?.redraw();
        this.renderWarningAreas();
        this.updateStationMarkers();
        if (this.lastPoint) this.showPoint(...this.lastPoint, true);
    }

    formatTime(ts) {
        return new Intl.DateTimeFormat(this.localeValue, {
            weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
            timeZone: TIMEZONES[this.country] || TIMEZONES.PL,
        }).format(new Date(ts * 1000));
    }

    /** Kreski co 3 h (dłuższe o północy) i podpisy dni pod suwakiem. */
    renderTicks() {
        if (!this.hasTicksTarget) return;
        const n = this.steps.length;
        this.ticksTarget.innerHTML = '';
        if (n < 2) return;
        const tz = TIMEZONES[this.country] || TIMEZONES.PL;
        const hourFmt = new Intl.DateTimeFormat('en-GB', { hour: 'numeric', hourCycle: 'h23', timeZone: tz });
        const dayFmt = new Intl.DateTimeFormat(this.localeValue, { weekday: 'short', day: '2-digit', timeZone: tz });
        this.steps.forEach((ts, i) => {
            const d = new Date(ts * 1000);
            const newDay = Number(hourFmt.format(d)) < 3;
            const tick = document.createElement('span');
            tick.className = `timebar__tick${newDay ? ' timebar__tick--day' : ''}`;
            tick.style.left = `calc(${(i / (n - 1)) * 100}% + ${9 - (i / (n - 1)) * 18}px)`;
            this.ticksTarget.append(tick);
            if (newDay && i < n - 2) {
                const label = document.createElement('span');
                label.className = 'timebar__day';
                label.style.left = tick.style.left;
                label.textContent = dayFmt.format(d);
                this.ticksTarget.append(label);
            }
        });
    }

    renderLegends() {
        this.layerItemTargets.forEach((li) => {
            const s = (this.scales || SCALES)[li.dataset.layer];
            const bar = li.querySelector('[data-legend-bar]');
            if (!s || !bar) return;
            const min = s.stops[0][0];
            const max = s.stops[s.stops.length - 1][0];
            const grad = s.stops.map(([v, r, g, b, a]) => `rgba(${r},${g},${b},${Math.max(a, 0.2)}) ${((v - min) / (max - min)) * 100}%`).join(',');
            bar.style.background = `linear-gradient(90deg, ${grad})`;
            const fmt = (v) => (Math.abs(v) < 10 && !Number.isInteger(v) ? v.toFixed(1) : Math.round(v));
            li.querySelector('[data-legend-min]').textContent = `${fmt(s.conv(min))}`;
            li.querySelector('[data-legend-mid]').textContent = s.unit;
            li.querySelector('[data-legend-max]').textContent = `${fmt(s.conv(max))}`;
        });
    }

    renderWarnings() {
        const ul = this.warningsTarget;
        ul.innerHTML = '';
        this.warningsBadgeTarget.hidden = !this.warnings.length;
        this.warningsBadgeTarget.textContent = String(this.warnings.length);
        if (!this.warnings.length) {
            const li = document.createElement('li');
            li.className = 'warning-empty';
            li.textContent = this.i18nValue.noWarnings;
            ul.append(li);
            return;
        }
        this.warnings.forEach((w, i) => {
            const li = document.createElement('li');
            li.className = `warning-item warning-item--l${w.level}`;
            li.tabIndex = 0;
            li.setAttribute('role', 'button');
            const when = this.warningWhen(w);
            li.innerHTML = `<span class="warning-item__level">${esc(this.i18nValue.warningLevel.replace('%level%', w.level))}</span>`
                + `<strong>${esc(w.title)}</strong>`
                + `<small>${esc(this.warningWhere(w))}</small>`
                + `<small class="warning-item__when"><b>${esc(when.status)}</b> ${esc(when.text)}</small>`;
            const go = () => this.focusWarning(i);
            li.addEventListener('click', go);
            li.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
            ul.append(li);
        });
    }

    /* ---------- Ostrzeżenia na mapie (WF-22): obszar regionu w kolorze stopnia + znaczek ⚠ ---------- */

    warningFeatures(w) {
        // Ostrzeżenie bez regionu dotyczy całego kraju.
        const list = w.region
            ? this.regions.filter((f) => f.properties.country === w.country && f.properties.region === w.region)
            : this.regions.filter((f) => f.properties.country === w.country);
        return list;
    }

    regionLabel(region) {
        return this.localeValue === 'pl' ? (REGION_PL[region] || region) : region;
    }

    warningWhere(w) {
        return [this.i18nValue.countries[w.country], w.region ? this.regionLabel(w.region) : null].filter(Boolean).join(', ');
    }

    /** „Trwa do …” albo „Od … do …” (czas lokalny kraju ostrzeżenia). */
    warningWhen(w) {
        const tz = TIMEZONES[w.country] || TIMEZONES.PL;
        const fmt = (ts) => new Intl.DateTimeFormat(this.localeValue, {
            weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: tz,
        }).format(new Date(ts * 1000));
        const t = this.i18nValue.warn;
        const now = Date.now() / 1000;
        return w.startsAt <= now
            ? { status: t.active, text: `${t.until}: ${fmt(w.endsAt)}` }
            : { status: t.upcoming, text: `${t.from}: ${fmt(w.startsAt)}, ${t.until}: ${fmt(w.endsAt)}` };
    }

    warningPopup(w) {
        const t = this.i18nValue.warn;
        const when = this.warningWhen(w);
        const desc = (w.description || '').replace(/^\[(PRZYKŁAD|SAMPLE)\]\s*/, '');
        return `<div class="pp pp--warn pp--l${w.level}">
            <div class="pw__head">${esc(this.i18nValue.warningLevel.replace('%level%', w.level))}</div>
            <div class="pw__title">${esc(w.title)}</div>
            <div class="pw__row">${esc(this.warningWhere(w))}</div>
            <div class="pw__row"><b class="pw__status">${esc(when.status)}</b> ${esc(when.text)}</div>
            ${desc ? `<div class="pw__desc"><div class="pw__desc-label">${esc(t.content)}</div><p>${esc(desc)}</p></div>` : ''}
        </div>`;
    }

    /** Rysuje ostrzeżenia obowiązujące w godzinie wybranej na suwaku. */
    renderWarningAreas() {
        if (!this.warnLayer || !this.steps.length) return;
        this.warnLayer.clearLayers();
        this.warnShapes = {};
        const ts = this.steps[this.step];
        const colors = { 1: '#FFC933', 2: '#FF9A3C', 3: '#FF5A4E' };
        this.warnings.forEach((w, i) => {
            if (w.startsAt > ts + 3 * 3600 || w.endsAt < ts) return;
            const feats = this.warningFeatures(w);
            if (!feats.length) return;
            const color = colors[w.level] || colors[1];
            const shape = L.geoJSON({ type: 'FeatureCollection', features: feats }, {
                pane: 'warnPane',
                interactive: false,
                style: { color, weight: 2.5, dashArray: '7 5', fillColor: color, fillOpacity: 0.22 },
            }).addTo(this.warnLayer);
            const center = this.badgeSpot(feats, shape.getBounds());
            const marker = L.marker(center, {
                icon: L.divIcon({ className: 'warn-marker', html: `<span class="warn-badge warn-badge--l${w.level}">⚠ ${w.level}</span>`, iconSize: null }),
                zIndexOffset: 2000,
            }).addTo(this.warnLayer);
            marker.bindPopup(this.warningPopup(w), { minWidth: 280, maxWidth: 320 });
            marker.on('click', (e) => L.DomEvent.stopPropagation(e));
            this.warnShapes[i] = { shape, marker };
        });
    }

    /**
     * Miejsce na znaczek ⚠: punkt wewnątrz regionu możliwie daleko od znaczników stacji
     * (żeby się nie nakładały), ale blisko środka regionu.
     */
    badgeSpot(feats, bounds) {
        const key = feats.map((f) => f.properties.region).join('|');
        this.badgeCache ??= {};
        if (this.badgeCache[key]) return this.badgeCache[key];

        const inside = (lat, lng) => feats.some((f) => f.geometry.coordinates.some((poly) => {
            let hit = false;
            poly.forEach((ring) => {
                for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
                    const [xi, yi] = ring[i]; const [xj, yj] = ring[j];
                    if ((yi > lat) !== (yj > lat) && lng < ((xj - xi) * (lat - yi)) / (yj - yi) + xi) hit = !hit;
                }
            });
            return hit;
        }));
        const c = bounds.getCenter();
        const sw = bounds.getSouthWest(); const ne = bounds.getNorthEast();
        let best = null; let bestScore = -Infinity;
        const N = 14;
        for (let a = 1; a < N; a++) {
            for (let b = 1; b < N; b++) {
                const lat = sw.lat + ((ne.lat - sw.lat) * a) / N;
                const lng = sw.lng + ((ne.lng - sw.lng) * b) / N;
                if (!inside(lat, lng)) continue;
                const near = Math.min(...this.stations.map((s) => haversineKm(lat, lng, s.lat, s.lng)));
                // Odstęp od stacji liczy się do ~25 km, dalej ważniejsze jest bycie blisko środka.
                const score = Math.min(near, 25) - 0.35 * haversineKm(lat, lng, c.lat, c.lng);
                if (score > bestScore) { bestScore = score; best = L.latLng(lat, lng); }
            }
        }
        this.badgeCache[key] = best || c;
        return this.badgeCache[key];
    }

    /** Kliknięcie ostrzeżenia na liście: lot do regionu i otwarcie opisu. */
    focusWarning(i) {
        const w = this.warnings[i];
        if (!w) return;
        // Jeśli ostrzeżenie zaczyna się później — przesuwamy suwak na jego początek.
        const ts = this.steps[this.step];
        if (w.startsAt > ts + 3 * 3600 || w.endsAt < ts) {
            const idx = this.steps.findIndex((s) => s + 3 * 3600 > w.startsAt && s <= w.endsAt);
            if (idx >= 0) this.goTo(idx);
        }
        const item = this.warnShapes?.[i];
        if (!item) return;
        if (TIMEZONES[w.country]) { this.country = w.country; this.updateCountry(); }
        this.map.flyToBounds(item.shape.getBounds(), { ...this.fitPadding(), duration: 1.1, maxZoom: 8 });
        this.map.once('moveend', () => item.marker.openPopup());
    }

    /* ---------- Stacje ---------- */

    buildStationMarkers() {
        this.markers = this.stations.map((s) => {
            const m = L.marker([s.lat, s.lng], { icon: this.stationIcon(s), keyboard: false, riseOnHover: true });
            m.bindTooltip(`📡 ${esc(s.name)}`, { direction: 'top', offset: [0, -14] });
            m.on('click', (e) => {
                L.DomEvent.stopPropagation(e);
                this.showPoint(s.lat, s.lng);
            });
            m.addTo(this.stationLayer);
            return m;
        });
    }

    stationIcon(s) {
        const v = s.v[this.step];
        const scale = this.scale();
        let html;
        if (!v) {
            html = '<span class="st-pill st-pill--empty">–</span>';
        } else {
            const val = scale.format(v[scale.index]);
            const mark = v[V.src] !== 'api' ? ` st-pill--${v[V.src]}` : '';
            html = `<span class="st-pill${mark}"><span class="st-pill__icon">${COND_EMOJI[v[V.cond]] || ''}</span>${val}</span>`;
        }
        return L.divIcon({ className: 'st-marker', html, iconSize: null });
    }

    updateStationMarkers() {
        if (!this.markers) return;
        this.markers.forEach((m, i) => m.setIcon(this.stationIcon(this.stations[i])));
    }

    /* ---------- Pogoda w klikniętym punkcie (WF-15) ---------- */

    countryAt(lat, lng) {
        for (const poly of this.polygons) {
            let inside = false;
            poly.rings.forEach((ring) => {
                for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
                    const [xi, yi] = ring[i];
                    const [xj, yj] = ring[j];
                    if ((yi > lat) !== (yj > lat) && lng < ((xj - xi) * (lat - yi)) / (yj - yi) + xi) inside = !inside;
                }
            });
            if (inside) return poly.country;
        }
        return null;
    }

    showPoint(lat, lng, refresh = false) {
        this.pointLayer.clearLayers();
        this.lastPoint = [lat, lng];
        const t = this.i18nValue;
        const country = this.countryAt(lat, lng);

        if (!country) {
            this.openPopup(lat, lng, `<div class="pp"><strong>${esc(t.outside)}</strong><p>${esc(t.outsideText)}</p></div>`, refresh);
            return;
        }

        const near = this.stations
            .filter((s) => s.v[this.step])
            .map((s) => ({ s, d: haversineKm(lat, lng, s.lat, s.lng) }))
            .filter((x) => x.d <= RADIUS_KM)
            .sort((a, b) => a.d - b.d)
            .slice(0, MAX_STATIONS);

        if (!near.length) {
            this.openPopup(lat, lng, `<div class="pp"><strong>${esc(t.noData)}</strong></div>`, refresh);
            return;
        }

        let weights;
        if (near[0].d < SAME_POINT_KM) {
            weights = near.map((_, i) => (i === 0 ? 1 : 0));
        } else {
            const raw = near.map((x) => 1 / x.d ** 2);
            const sum = raw.reduce((a, b) => a + b, 0);
            weights = raw.map((w) => w / sum);
        }

        const avg = (idx) => near.reduce((acc, x, i) => acc + x.s.v[this.step][idx] * weights[i], 0);
        const best = near[weights.indexOf(Math.max(...weights))].s.v[this.step];
        const sources = [...new Set(near.filter((_, i) => weights[i] > 0).map((x) => x.s.v[this.step][V.src]))];

        near.forEach((x, i) => {
            if (weights[i] < 0.005) return;
            L.polyline([[lat, lng], [x.s.lat, x.s.lng]], { color: '#133E62', weight: 2, dashArray: '6 6', interactive: false }).addTo(this.pointLayer);
        });
        L.circleMarker([lat, lng], { radius: 6, color: '#fff', weight: 2, fillColor: '#FFC933', fillOpacity: 1, interactive: false }).addTo(this.pointLayer);

        const stationsHtml = near.map((x, i) => `<li><span class="pp__st-name">${esc(x.s.name)}</span>`
            + `<span class="pp__st-km">${Math.round(x.d)} km</span>`
            + `<span class="pp__st-bar"><i style="width:${Math.round(weights[i] * 100)}%"></i></span>`
            + `<span class="pp__st-pct">${Math.round(weights[i] * 100)}%</span></li>`).join('');
        const srcHtml = sources.map((s) => `<span class="src src--${esc(s)}">${esc(t.sources[s] || s)}</span>`).join(' ');
        const stat = (icon, value, label) => `<div class="pp__stat"><b>${value}</b><small>${esc(label)}</small></div>`;

        const html = `<div class="pp pp--point">
            <div class="pp__time">${esc(this.formatTime(this.steps[this.step]))}</div>
            <div class="pp__main"><span class="pp__temp">${Math.round(toTemp(avg(V.temp)))}°</span>
              <span class="pp__icon">${COND_EMOJI[best[V.cond]] || ''}</span><span class="pp__cond"><b>${esc(t.conditions[best[V.cond]] || '')}</b>
              <small>${esc(t.feelsLike)} ${Math.round(toTemp(avg(V.feels)))}°</small></span></div>
            <div class="pp__stats">
              ${stat('<path d="M3 9h11a3 3 0 1 0-3-3"/><path d="M3 15h15a3 3 0 1 1-3 3"/><path d="M3 12h7"/>', `${Math.round(toWind(avg(V.wind)))} ${windUnit()}`, t.wind)}
              ${stat('<path d="M4 12a8 8 0 0 1 16 0Z"/><path d="M12 12v7a2 2 0 0 1-4 0"/>', `${avg(V.rain).toFixed(1).replace('.', ',')} mm`, t.precipitation)}
              ${stat('<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11Z"/>', `${Math.round(avg(V.hum))}%`, t.humidity)}
              ${stat('<circle cx="12" cy="13" r="8"/><path d="M12 13l4-4M8 5.5 7 4M16 5.5 17 4"/>', `${Math.round(avg(V.pres))} hPa`, t.pressure)}
            </div>
            <div class="pp__origin">
              <div class="pp__label">${esc(t.stations)}</div>
              <ul>${stationsHtml}</ul>
              <div class="pp__src">${esc(t.source)}: ${srcHtml}</div>
            </div>
          </div>`;
        this.openPopup(lat, lng, html, refresh);
    }

    openPopup(lat, lng, html, refresh) {
        if (refresh && this.popup?.isOpen()) {
            this.popup.setContent(html);
            return;
        }
        this.popup = L.popup({ maxWidth: 340, minWidth: 300, autoPanPaddingTopLeft: [20, 120], autoPanPaddingBottomRight: [20, 140] })
            .setLatLng([lat, lng])
            .setContent(html)
            .openOn(this.map);
        this.popup.on('remove', () => {
            this.pointLayer.clearLayers();
            this.lastPoint = null;
        });
    }

    /* ---------- Okienko miejscowości ---------- */

    selectCity(event) {
        event.preventDefault(); // obsłużone na tej stronie (search_controller nie przeładuje strony)
        const c = event.detail;
        this.openCity(c.id);
        this.placeCityMarker(c.lat, c.lng);
        if (TIMEZONES[c.country]) {
            this.country = c.country;
            this.updateCountry();
            this.renderStep();
        }
        const desktop = window.matchMedia('(min-width: 900px)').matches;
        // Na desktopie przesuwamy środek w prawo, żeby miejscowość nie chowała się pod okienkiem.
        const target = desktop
            ? this.map.unproject(this.map.project([c.lat, c.lng], 9).subtract([200, 0]), 9)
            : this.map.unproject(this.map.project([c.lat, c.lng], 9).add([0, 140]), 9);
        this.map.flyTo(target, 9, { duration: 1.2 });
    }

    openCity(id) {
        this.cityPanelTarget.hidden = false;
        // Na telefonie zwijamy panel warstw, żeby nie zasłaniał okienka.
        if (!window.matchMedia('(min-width: 900px)').matches) {
            this.layersTarget.classList.add('is-collapsed');
            this.layersToggleTarget.setAttribute('aria-expanded', 'false');
        }
        const src = this.panelUrlValue.replace('__ID__', id);
        if (this.frameTarget.getAttribute('src') === src && this.frameTarget.reload) this.frameTarget.reload();
        else this.frameTarget.setAttribute('src', src);
        const url = new URL(window.location.href);
        url.searchParams.set('city', id);
        window.history.replaceState(window.history.state, '', url);
    }

    /** Ranking (SRS 3.6) w tym samym okienku co pogoda miasta — dla kraju wybranego na mapie. */
    openRanking() {
        this.closeCity();
        this.cityPanelTarget.hidden = false;
        this.frameTarget.setAttribute('src', `${this.rankingUrlValue}?country=${this.country}`);
    }

    /** Kliknięcie miasta w rankingu = jak wybór z wyszukiwarki. */
    pickCity({ params }) {
        this.selectCity({ preventDefault() {}, detail: params });
    }

    onFrameLoad() {
        const article = this.frameTarget.querySelector('[data-city-lat]');
        if (!article) return;
        const lat = Number(article.dataset.cityLat);
        const lng = Number(article.dataset.cityLng);
        this.placeCityMarker(lat, lng);
    }

    placeCityMarker(lat, lng) {
        this.cityMarker?.remove();
        this.cityMarker = L.marker([lat, lng], {
            icon: L.divIcon({
                className: 'city-marker',
                html: '<svg viewBox="0 0 24 32" aria-hidden="true"><path d="M12 31s10-11.2 10-19A10 10 0 0 0 2 12c0 7.8 10 19 10 19Z"/><circle cx="12" cy="12" r="4"/></svg>',
                iconSize: [28, 36],
                iconAnchor: [14, 35],
            }),
            interactive: false,
            zIndexOffset: 1000,
        }).addTo(this.map);
    }

    closeCity() {
        if (this.cityPanelTarget.hidden) return;
        this.cityPanelTarget.hidden = true;
        this.cityMarker?.remove();
        this.cityMarker = null;
        const url = new URL(window.location.href);
        url.searchParams.delete('city');
        window.history.replaceState(window.history.state, '', url);
    }

    /* ---------- Status ---------- */

    showStatus(text) {
        this.statusTarget.textContent = text;
        this.statusTarget.hidden = false;
    }

    hideStatus() {
        this.statusTarget.hidden = true;
    }
}
