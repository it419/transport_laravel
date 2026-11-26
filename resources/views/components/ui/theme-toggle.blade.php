@props(['onDark' => false])
{{-- Light / dark switch. The choice is kept in localStorage; partials/head applies it before paint. --}}
<button type="button"
        x-data="{
            dark: document.documentElement.classList.contains('dark'),
            toggle() {
                this.dark = ! this.dark;
                document.documentElement.classList.toggle('dark', this.dark);
                try { localStorage.setItem('theme', this.dark ? 'dark' : 'light'); } catch (e) {}
            },
        }"
        @click="toggle()"
        :aria-label="dark ? 'Switch to light mode' : 'Switch to dark mode'"
        :title="dark ? 'Light mode' : 'Dark mode'"
        {{ $attributes->merge(['class' => 'inline-flex h-9 w-9 items-center justify-center rounded-lg transition-colors '.($onDark ? 'text-navy-300 hover:bg-white/10 hover:text-white' : 'text-ink-subtle hover:bg-surface-muted hover:text-ink')]) }}>
    <x-ui.icon name="moon" class="h-4.5 w-4.5" x-show="! dark" />
    <x-ui.icon name="sun" class="h-4.5 w-4.5" x-show="dark" x-cloak />
</button>
