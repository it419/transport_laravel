/*
 * Alpine components that used to be written inline in the views (security review S8). The CSP has no 'unsafe-eval',
 * so Alpine runs in Livewire's CSP-safe mode: a view's Alpine attribute may hold ONE expression only (no `if`, `;`,
 * arrow functions, inline methods, template strings, window/document/Math/Date/confirm). Logic lives here instead and
 * the view calls it by name. tests/Feature/Security/CspSafeAlpineTest.php keeps the views that way.
 */
export function registerCspComponents(Alpine) {
    // x-ui.modal: opened / closed by name with $dispatch('open-modal', 'name'). Livewire sends ['name'], Alpine 'name',
    // both (and {name: 'name'}) are accepted. Focus moves to the first field or button when it opens.
    Alpine.data('modal', (name) => ({
        open: false,
        is(detail) {
            const d = Array.isArray(detail) ? detail[0] : detail;
            return (d !== null && typeof d === 'object' ? d.name : d) === name;
        },
        show(event) {
            if (!this.is(event.detail)) return;
            this.open = true;
            this.$nextTick(() => this.$refs.panel.querySelector('[autofocus], input, select, textarea, button')?.focus());
        },
        hide(event) {
            if (this.is(event.detail)) this.open = false;
        },
    }));

    // x-ui.toasts: $dispatch('toast', { message, tone }) or a flash ['message' => …, 'tone' => …] in data-flash.
    Alpine.data('toasts', () => ({
        toasts: [],
        init() {
            const flash = this.$el.dataset.flash;
            if (flash) {
                try {
                    this.add(JSON.parse(flash));
                } catch (e) {}
            }
        },
        add(detail) {
            const d = Array.isArray(detail) ? detail[0] : detail;
            const toast = { id: Date.now() + Math.random(), message: d?.message ?? String(d), tone: d?.tone ?? 'info' };
            this.toasts.push(toast);
            if (toast.tone !== 'danger') setTimeout(() => this.remove(toast.id), 5000);
        },
        remove(id) {
            this.toasts = this.toasts.filter((t) => t.id !== id);
        },
    }));

    // x-ui.file-drop: drop a file or browse; shows the chosen file's name and size.
    Alpine.data('fileDrop', () => ({
        over: false,
        name: null,
        size: null,
        pick(file) {
            this.name = file ? file.name : null;
            this.size = file ? (file.size >= 1048576 ? (file.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(file.size / 1024)) + ' KB') : null;
        },
        drop(event) {
            this.over = false;
            if (!event.dataTransfer.files.length) return;
            this.$refs.input.files = event.dataTransfer.files;
            this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
        },
    }));

    // x-ui.theme-toggle: light / dark, kept in localStorage (partials/head applies it before paint).
    Alpine.data('themeToggle', () => ({
        dark: document.documentElement.classList.contains('dark'),
        toggle() {
            this.dark = !this.dark;
            document.documentElement.classList.toggle('dark', this.dark);
            try {
                localStorage.setItem('theme', this.dark ? 'dark' : 'light');
            } catch (e) {}
        },
    }));

    // x-ui.search-select: type to search on the server; ↓ ↑ move, Enter chooses, Esc closes.
    Alpine.data('searchSelect', () => ({
        open: false,
        active: 0,
        options() {
            return [...this.$refs.list.querySelectorAll('[role=option]')];
        },
        typed() {
            this.open = true;
            this.active = 0;
        },
        move(step) {
            const options = this.options();
            this.open = true;
            if (!options.length) return;
            this.active = (this.active + step + options.length) % options.length;
            options[this.active].scrollIntoView({ block: 'nearest' });
        },
        pick() {
            this.options()[this.active]?.click();
        },
    }));

    // Sidebar area: on the collapsed icon strip, hovering or focusing an area shows its flyout.
    Alpine.data('flyout', () => ({
        fly: false,
        leave(event) {
            if (!this.$el.contains(event.relatedTarget)) this.fly = false;
        },
    }));

    // Login, code step: the resend countdown and the six-digit box that signs in by itself once complete.
    Alpine.data('otpCode', () => ({
        code: '',
        focused: false,
        sentFor: null,
        left: 30,
        timer: null,
        init() {
            this.countdown();
            this.$nextTick(() => this.$refs.otp.focus());
        },
        countdown() {
            clearInterval(this.timer);
            this.left = 30;
            this.timer = setInterval(() => {
                if (this.left > 0) this.left--;
                else clearInterval(this.timer);
            }, 1000);
        },
        get resendLabel() {
            return this.left > 0 ? `Resend code in 0:${String(this.left).padStart(2, '0')}` : 'Resend code';
        },
        type(event) {
            this.code = event.target.value.replace(/\D/g, '').slice(0, 6);
            event.target.value = this.code;
            this.$wire.otp = this.code;
            if (this.code.length === 6 && this.sentFor !== this.code) {
                this.sentFor = this.code;
                this.$wire.verify();
            }
        },
    }));

    // Documents and Service Schedule: warn before leaving or switching category with unsaved changes. `marker` is the
    // attribute of the area whose fields count as changes; the server's $unsaved counts too ("apply to all").
    Alpine.data('unsavedGuard', (marker) => ({
        changed: false,
        downloading: false,
        get dirty() {
            return this.changed || this.$wire.unsaved;
        },
        mark(event) {
            if (event.target.closest(`[${marker}]`)) this.changed = true;
        },
        switchCategory(event) {
            if (event.target.id !== 'categoryId' || !this.dirty) return;
            if (confirm('Your changes to this category are not saved. Switch category and lose them?')) return;
            event.stopImmediatePropagation();
            event.target.value = this.$wire.categoryId ?? '';
        },
        leaving(event) {
            if (this.dirty && !this.downloading) {
                event.preventDefault();
                event.returnValue = '';
            }
        },
        download() {
            this.downloading = true;
            setTimeout(() => (this.downloading = false), 2000);
        },
    }));

    // All vehicle map: add a student to a stop, or remove one by admission number (after confirming).
    Alpine.data('stopStudents', () => ({
        addVehicle: '',
        addStop: '',
        addStudent: '',
        removeVehicle: '',
        removeAdm: '',
        add() {
            this.$wire.addStudent(Number(this.addVehicle), Number(this.addStop), Number(this.addStudent));
        },
        remove() {
            if (confirm('Remove this student from the stop? If they are its only student, the stop is removed too.')) {
                this.$wire.removeStudent(Number(this.removeVehicle), this.removeAdm);
            }
        },
    }));

    // Parking report: a photo missing from the upload folder becomes a short note instead of a broken image.
    Alpine.data('missingPhoto', () => ({
        failed() {
            const note = document.createElement('p');
            note.className = 'text-sm text-ink-subtle';
            note.textContent = 'The photo could not be found in the upload folder.';
            this.$el.closest('a').replaceWith(note);
        },
    }));

    // Home: filter the management blocks by their names and page names.
    Alpine.data('managementFilter', () => ({
        q: '',
        hit(text) {
            return text.includes(this.q.trim().toLowerCase());
        },
        any(el) {
            return [...el.querySelectorAll('[data-search]')].some((e) => this.hit(e.dataset.search));
        },
    }));
}
