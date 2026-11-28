import { registerMap } from './map.js';
import { registerGoogleMap } from './google-map.js';
import { registerCspComponents } from './csp-components.js';

/*
 * Alpine components for the shell. Alpine itself comes with Livewire; register before it starts.
 */
document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;
    registerMap(Alpine);
    registerGoogleMap(Alpine);
    registerCspComponents(Alpine);

    // Sidebar: collapsed to an icon strip on large screens (remembered), slide-in drawer on small ones.
    // The choice is kept in a cookie so the server renders the right width (no resize on every page load).
    Alpine.data('shell', (collapsed = false) => ({
        collapsed,
        drawer: false,

        toggleCollapsed() {
            this.collapsed = !this.collapsed;
            document.cookie = `tp_sidebar=${this.collapsed ? 'mini' : 'full'}; path=/; max-age=31536000; SameSite=Lax`;
        },

        // Ctrl/Cmd+K, "/", or any element dispatching "open-search": the cursor goes into the sidebar's search box
        // (user, 2026-11-25: search in the sidebar, no pop-up). A collapsed sidebar opens up; on phones the drawer opens.
        openSearch() {
            if (window.matchMedia('(min-width: 1024px)').matches) {
                if (this.collapsed) this.toggleCollapsed();
            } else {
                this.drawer = true;
            }
            this.$nextTick(() => window.dispatchEvent(new CustomEvent('focus-sidebar-search')));
        },

        slashSearch(event) {
            const t = event.target;
            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName) || t.isContentEditable) return;
            event.preventDefault();
            this.openSearch();
        },
    }));

    // Navigation data, printed once by the layout as JSON (App\Shell\Navigation::clientData). CI3 pages carry
    // only their path; url() turns it into the SSO link. Used by the palette and the collapsed-sidebar flyouts.
    const source = document.getElementById('nav-data');
    const nav = source ? JSON.parse(source.textContent) : { base: '', areas: [] };
    // An item is [label, path] for a CI3 page, or [label, url, 1] for a page ported to Laravel (App\Shell\PortedPages).
    const toUrl = (item) => (item[2] ? item[1] : nav.base + encodeURIComponent(item[1]));
    Alpine.store('nav', {
        ...nav,
        href: toUrl,
        current(item) {
            return toUrl(item) === location.origin + location.pathname ? 'page' : null;
        },
        area(key) {
            return nav.areas.find((a) => a.k === key) ?? { l: '', links: [], g: [] };
        },
    });

    // Home: a management block opens its sheet (pages, figure) without leaving Home. Data: the #home-modules JSON
    // (App\Livewire\Shell\HomePage): m = { key: { l, a (area), d (area dot), t (area tile), i (icon), f (figure), p: [{ l, u, p }] } }.
    Alpine.data('homeLauncher', () => ({
        open: null,
        q: '',
        trigger: null,
        data: { m: {} },
        init() {
            try {
                this.data = JSON.parse(this.$refs.modules.textContent);
            } catch (e) {}
        },
        show(key, el) {
            this.q = '';
            this.trigger = el;
            this.open = key;
        },
        close() {
            if (this.open === null) return;
            this.open = null;
            this.$nextTick(() => this.trigger?.focus({ preventScroll: true }));
        },
        get mod() {
            return this.open !== null ? (this.data.m[this.open] ?? null) : null;
        },
        get list() {
            const words = this.q.toLowerCase().split(/\s+/).filter(Boolean);
            return (this.mod?.p ?? []).filter((page) => words.every((w) => page.l.toLowerCase().includes(w)));
        },
        get ported() {
            return (this.mod?.p ?? []).filter((page) => page.p).length;
        },
        get label() {
            return this.mod?.l ?? '';
        },
        // each page tile fades in a little after the one before (at most 14 steps)
        delay(i) {
            return `animation-delay: ${Math.min(i, 14) * 25}ms; animation-duration: 0.45s`;
        },
    }));

    // Every page as one flat list for the sidebar search, built the first time someone types.
    let pages = null;
    const allPages = () => (pages ??= nav.areas.flatMap((area) => [
        ...area.links.map(([label, url]) => ({ label, context: area.l, url, ported: true })),
        ...area.g.flatMap(([group, items]) => items.map((item) => ({
            label: item[0],
            context: `${area.l} › ${group}`,
            url: toUrl(item),
            ported: !!item[2],
        }))),
    ]).map((page) => ({ ...page, search: `${page.label} ${page.context}`.toLowerCase() })));

    // A number that counts up from 0 on first render. The real value is already in the HTML (no JavaScript,
    // tests, reduced motion all see it); this only animates the text, formatted like PHP's number_format.
    Alpine.data('countUp', (to) => ({
        init() {
            if (!Number.isFinite(to) || to <= 0 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }
            const el = this.$el;
            const fmt = new Intl.NumberFormat('en-US');
            const duration = 900;
            const start = performance.now();
            const tick = (now) => {
                const t = Math.min(1, (now - start) / duration);
                el.textContent = fmt.format(Math.round(to * (1 - Math.pow(1 - t, 3))));
                if (t < 1) requestAnimationFrame(tick);
            };
            el.textContent = '0';
            requestAnimationFrame(tick);
        },
    }));

    // Sidebar search: typing replaces the menu with the matching pages (every term must match the page name or its
    // area / module); arrows move, Enter opens, Escape clears. No pop-up (user, 2026-11-25).
    Alpine.data('sidebarSearch', () => ({
        q: '',
        active: 0,

        get searching() {
            return this.q.trim() !== '';
        },

        get results() {
            const terms = this.q.toLowerCase().trim().split(/\s+/).filter(Boolean);

            return terms.length ? allPages().filter((page) => terms.every((term) => page.search.includes(term))).slice(0, 80) : [];
        },

        focusSearch() {
            this.$refs.search?.focus();
            this.$refs.search?.select();
        },

        // "focus-sidebar-search" arrives before the sidebar has opened: focus on the next tick
        focusSoon() {
            this.$nextTick(() => this.focusSearch());
        },

        clear() {
            this.q = '';
            this.active = 0;
        },

        clearAndFocus() {
            this.clear();
            this.$refs.search?.focus();
        },

        // collapsing the sidebar on a large screen hides the search box: forget what was typed
        clearWhenCollapsed(collapsed) {
            if (collapsed && window.matchMedia('(min-width: 1024px)').matches) this.clear();
        },

        move(step) {
            const count = this.results.length;
            if (!count) return;
            this.active = (this.active + step + count) % count;
            this.$nextTick(() => this.$refs.results?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' }));
        },

        go(index = this.active) {
            const page = this.results[index];
            if (page) window.location.href = page.url;
        },
    }));
});
