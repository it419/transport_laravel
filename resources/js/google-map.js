/*
 * x-ui.google-map: a Google Maps map fed by JSON the server renders (the root's data-gmap attribute, morphed in place by
 * Livewire), so a re-render or a poll redraws the markers without reloading the map. The Maps script is loaded once,
 * on first use, only when the page was given a key (options.src).
 *
 * Data: {
 *   points: [{ id, lat, lng, title, lines: [text], state: moving|idle|offline|start|end|event, course, url, urlLabel }],
 *   path:   [[lat, lng], ...]  (history route, drawn as a line),
 *   fit:    true|false         (fit the view to everything on the next draw),
 *   focus:  id | null          (centre on this point)
 * }
 * All text is set with textContent: names and addresses come from the GPS system and are never HTML.
 */
const COLOURS = { moving: '#15803d', idle: '#b45309', offline: '#b91c1c', start: '#1d4ed8', end: '#7c3aed', event: '#0f766e', academy: '#0c1424', stop: '#1d4ed8', school: '#7c3aed', self: '#0891b2' };

let loading = null;
const loadGoogle = (src) => {
    if (window.google?.maps) {
        return Promise.resolve(window.google.maps);
    }
    if (!loading) {
        loading = new Promise((resolve, reject) => {
            const callback = '__gmapReady' + Math.random().toString(36).slice(2);
            window[callback] = () => resolve(window.google.maps);
            const script = document.createElement('script');
            script.src = `${src}&callback=${callback}`;
            script.async = true;
            script.onerror = () => {
                loading = null; // the next map on the page may try again
                script.remove();
                reject(new Error('Google Maps did not load'));
            };
            document.head.appendChild(script);
        });
    }
    return loading;
};

const icon = (maps, point) => {
    const colour = point.color ?? COLOURS[point.state] ?? COLOURS.idle;
    if (point.state === 'academy') {
        return { path: 'M -8,-8 8,-8 8,8 -8,8 z', scale: 1, fillColor: COLOURS.academy, fillOpacity: 1, strokeColor: '#e0b44c', strokeWeight: 2 };
    }
    if (point.state === 'moving' && typeof point.course === 'number') {
        return { path: maps.SymbolPath.FORWARD_CLOSED_ARROW, scale: 5, rotation: point.course, fillColor: colour, fillOpacity: 1, strokeColor: '#ffffff', strokeWeight: 1.5 };
    }
    const scale = point.state === 'event' ? 5 : (point.label ? 9 : 7);
    return { path: maps.SymbolPath.CIRCLE, scale, fillColor: colour, fillOpacity: 1, strokeColor: '#ffffff', strokeWeight: 2 };
};

const popup = (point) => {
    const box = document.createElement('div');
    box.className = 'gmap-popup';
    const title = document.createElement('strong');
    title.textContent = point.title ?? '';
    box.appendChild(title);
    for (const line of point.lines ?? []) {
        const p = document.createElement('div');
        p.textContent = line;
        box.appendChild(p);
    }
    if (point.url) {
        const a = document.createElement('a');
        a.href = point.url;
        a.textContent = point.urlLabel ?? 'Open';
        box.appendChild(a);
    }
    return box;
};

export function registerGoogleMap(Alpine) {
    // Options come from the element's data-options (JSON), not an x-data argument (see map.js: CSP-safe Alpine, S8).
    Alpine.data('googleMap', () => {
        let options = {};

        return {
        map: null,
        maps: null,
        markers: new Map(),
        line: null,
        lines: [],
        circles: [],
        info: null,
        failed: false,
        observer: null,
        focused: null,

        async init() {
            try {
                options = JSON.parse(this.$el.dataset.options || '{}');
            } catch (e) {}
            if (!options.src) {
                return;
            }
            try {
                this.maps = await loadGoogle(options.src);
            } catch (e) {
                this.failed = true;
                return;
            }
            const data = this.read();
            const first = data.points[0] ?? { lat: 30.539, lng: 75.955 };
            this.map = new this.maps.Map(this.$refs.canvas, { center: { lat: first.lat, lng: first.lng }, zoom: options.zoom ?? 9, mapTypeControl: true, streetViewControl: false, fullscreenControl: true });
            this.info = new this.maps.InfoWindow();
            this.draw(data, true);
            this.observer = new MutationObserver(() => this.draw(this.read(), false));
            this.observer.observe(this.$el, { attributes: true, attributeFilter: ['data-gmap'] });
            window.addEventListener('gmap-focus', (e) => this.focus(e.detail?.id ?? e.detail));
        },

        destroy() {
            this.observer?.disconnect();
        },

        read() {
            try {
                return JSON.parse(this.$el.dataset.gmap || '{}');
            } catch (e) {
                return { points: [] };
            }
        },

        draw(data, first) {
            const maps = this.maps;
            const seen = new Set();
            for (const point of data.points ?? []) {
                seen.add(String(point.id));
                let marker = this.markers.get(String(point.id));
                if (!marker) {
                    marker = new maps.Marker({ map: this.map });
                    marker.addListener('click', () => this.open(String(point.id)));
                    this.markers.set(String(point.id), marker);
                }
                marker.point = point;
                marker.setPosition({ lat: point.lat, lng: point.lng });
                marker.setIcon(icon(maps, point));
                marker.setTitle(point.title ?? '');
                marker.setLabel(point.label ? { text: String(point.label), color: '#ffffff', fontSize: '10px', fontWeight: '600' } : null);
            }
            for (const [id, marker] of this.markers) {
                if (!seen.has(id)) {
                    marker.setMap(null);
                    this.markers.delete(id);
                }
            }

            this.line?.setMap(null);
            this.line = null;
            if ((data.path ?? []).length > 1) {
                this.line = new maps.Polyline({ map: this.map, path: data.path.map(([lat, lng]) => ({ lat, lng })), strokeColor: '#1d4ed8', strokeOpacity: 0.85, strokeWeight: 4 });
            }
            // Heat: translucent circles (CI3 drew its own canvas heat layer).
            this.circles.forEach((c) => c.setMap(null));
            this.circles = (data.circles ?? []).map((c) => new maps.Circle({ map: this.map, center: { lat: c.lat, lng: c.lng }, radius: c.radius, fillColor: c.color ?? '#dc2626', fillOpacity: 0.18, strokeOpacity: 0, clickable: false }));
            // Route lines: an encoded road shape (saved road legs) or a straight segment (leg not fetched yet, dashed).
            this.lines.forEach((l) => l.setMap(null));
            this.lines = (data.lines ?? []).map((l) => {
                const path = l.encoded ? maps.geometry.encoding.decodePath(l.encoded) : (l.path ?? []).map(([lat, lng]) => ({ lat, lng }));
                return new maps.Polyline(l.straight
                    ? { map: this.map, path, strokeOpacity: 0, icons: [{ icon: { path: 'M 0,-1 0,1', strokeOpacity: 0.8, strokeColor: l.color, scale: 3 }, offset: '0', repeat: '12px' }] }
                    : { map: this.map, path, strokeColor: l.color ?? '#1d4ed8', strokeOpacity: 0.85, strokeWeight: 4 });
            });

            if (first || data.fit) {
                const bounds = new maps.LatLngBounds();
                let any = false;
                for (const marker of this.markers.values()) { bounds.extend(marker.getPosition()); any = true; }
                for (const [lat, lng] of data.path ?? []) { bounds.extend({ lat, lng }); any = true; }
                for (const l of this.lines) { l.getPath().forEach((p) => { bounds.extend(p); any = true; }); }
                if (any) {
                    this.map.fitBounds(bounds, 40);
                    if (this.markers.size === 1 && (data.path ?? []).length < 2) {
                        this.map.setZoom(15);
                    }
                }
            }
            // Centre only when the focus changes, so a poll does not undo the user's zoom or reopen the pop-up (review).
            if (data.focus != null && String(data.focus) !== this.focused) {
                this.focused = String(data.focus);
                this.focus(data.focus);
            }
        },

        open(id) {
            const marker = this.markers.get(id);
            if (marker) {
                this.info.setContent(popup(marker.point));
                this.info.open({ map: this.map, anchor: marker });
            }
        },

        focus(id) {
            const marker = this.markers.get(String(id));
            if (marker && this.map) {
                this.map.panTo(marker.getPosition());
                if (this.map.getZoom() < 14) this.map.setZoom(15);
                this.open(String(id));
            }
        },
        };
    });
}
