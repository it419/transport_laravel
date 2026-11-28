/*
 * x-ui.map: a Leaflet map fed by JSON the server renders (so Livewire updates redraw it), optionally used to pick a
 * point. Leaflet is loaded on first use, so pages without a map never download it.
 *
 * Data (the root's data-map attribute, JSON, morphed in place by Livewire on every render):
 *   { points: [{ lat, lng, label, kind }], circle: { lat, lng, metres } | null, fit: true|false }
 * kinds: place (parking location), vehicle (GPS position), report (last-parking report), pick (the chosen point),
 * near (a location close to the chosen point).
 */
// Colours come from the design tokens (--color-map-* in app.css), so the legends and the markers always agree.
const KINDS = ['place', 'vehicle', 'report', 'pick', 'near'];
const colours = () => {
    const style = getComputedStyle(document.documentElement);
    return Object.fromEntries(KINDS.map((kind) => [kind, style.getPropertyValue(`--color-map-${kind}`).trim() || '#1e3a8a']));
};

let leaflet = null;
const loadLeaflet = async () => {
    if (!leaflet) {
        const [module] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);
        leaflet = module.default ?? module;
    }
    return leaflet;
};

export function registerMap(Alpine) {
    // Options come from the element's data-options (JSON). Not as an x-data argument: for an array Blade's Js::from
    // writes JSON.parse(…), a global that the CSP-safe Alpine refuses (security review S8).
    Alpine.data('mapView', () => {
        let options = {};

        return {
        map: null,
        layer: null,
        observer: null,
        ready: false,
        failed: false,

        async init() {
            try {
                options = JSON.parse(this.$el.dataset.options || '{}');
            } catch (e) {}
            let L;
            try {
                L = await loadLeaflet();
            } catch (e) {
                this.failed = true;
                return;
            }
            const data = this.read();
            const start = data.points[0] ?? { lat: options.lat ?? 30.7333, lng: options.lng ?? 76.7794 };
            this.map = L.map(this.$refs.canvas, { scrollWheelZoom: false, attributionControl: true }).setView([start.lat, start.lng], options.zoom ?? 15);
            if (options.tiles) {
                L.tileLayer(options.tiles, { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(this.map);
            }
            this.layer = L.layerGroup().addTo(this.map);

            if (options.pick) {
                this.map.on('click', (event) => this.pick(event.latlng));
            }

            this.draw(data, true);
            this.ready = true;

            // Livewire re-renders the JSON; draw again, keeping the view unless the points moved off screen.
            this.observer = new MutationObserver(() => this.draw(this.read(), false));
            this.observer.observe(this.$el, { attributes: true, attributeFilter: ['data-map'] });
        },

        // Alpine calls this when the map leaves the page (e.g. inside an @if): free Leaflet and the observer.
        destroy() {
            this.observer?.disconnect();
            this.map?.remove();
            this.map = null;
        },

        read() {
            try {
                return { points: [], circle: null, ...JSON.parse(this.$el.dataset.map || '{}') };
            } catch (e) {
                return { points: [], circle: null };
            }
        },

        draw(data, first) {
            const L = leaflet;
            if (!L || !this.map) {
                return;
            }
            this.layer.clearLayers();
            const COLOURS = colours();
            const bounds = [];
            if (data.circle) {
                L.circle([data.circle.lat, data.circle.lng], { radius: data.circle.metres, color: COLOURS.pick, weight: 1, fillOpacity: 0.08 }).addTo(this.layer);
            }
            for (const point of data.points) {
                const colour = COLOURS[point.kind] ?? COLOURS.place;
                const marker = point.kind === 'pick' && options.pick
                    ? L.marker([point.lat, point.lng], { draggable: true, title: point.label ?? '', icon: L.divIcon({ className: 'map-pin', iconSize: [20, 20], iconAnchor: [10, 10] }) })
                    : L.circleMarker([point.lat, point.lng], { radius: point.kind === 'vehicle' ? 9 : 7, color: '#ffffff', weight: 2, fillColor: colour, fillOpacity: 1 });
                if (point.kind === 'pick' && options.pick) {
                    marker.on('dragend', (event) => this.pick(event.target.getLatLng()));
                }
                if (point.label) {
                    // Leaflet puts a string tooltip in as HTML; names are typed by users, so pass a text node.
                    const tip = document.createElement('span');
                    tip.textContent = point.label;
                    marker.bindTooltip(tip);
                }
                marker.addTo(this.layer);
                bounds.push([point.lat, point.lng]);
            }
            // Move the view only when needed: on the first draw, when asked to fit, when nothing drawn is in view, or
            // when the chosen point has left the view (keeps the user's own panning and zoom otherwise).
            const view = this.map.getBounds();
            const pick = data.points.find((p) => p.kind === 'pick');
            const noneVisible = bounds.length > 0 && !bounds.some((b) => view.contains(b));
            if (bounds.length > 1 && (first || data.fit || noneVisible)) {
                this.map.fitBounds(bounds, { padding: [32, 32], maxZoom: 17 });
            } else if (bounds.length === 1 && (first || noneVisible)) {
                this.map.setView(bounds[0], Math.max(this.map.getZoom(), 15));
            } else if (pick && !view.contains([pick.lat, pick.lng])) {
                this.map.panTo([pick.lat, pick.lng]);
            }
        },

        // Pick mode: the chosen point goes to the Livewire properties named in the options (7 decimals, about 1 cm).
        pick(latlng) {
            const round = (n) => Math.round(n * 1e7) / 1e7;
            this.$wire.set(options.latModel, String(round(latlng.lat)), false);
            this.$wire.set(options.lngModel, String(round(latlng.lng)));
        },
        };
    });
}
