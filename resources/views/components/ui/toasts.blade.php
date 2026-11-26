{{--
    Toast notifications (mounted once in the app layout). Show one with:
      Livewire:  $this->dispatch('toast', message: 'Vehicle saved', tone: 'success');
      Alpine:    $dispatch('toast', { message: 'Copied', tone: 'info' })
      Redirect:  return redirect()->route('x')->with('toast', ['message' => 'Saved', 'tone' => 'success']);
    Tones: success, info, warning, danger. They close after 5 s (danger stays until closed).
--}}
@php($flash = session('toast'))
<div x-data="{
        toasts: [],
        add(detail) {
            const d = Array.isArray(detail) ? detail[0] : detail;
            const toast = { id: Date.now() + Math.random(), message: d.message ?? String(d), tone: d.tone ?? 'info' };
            this.toasts.push(toast);
            if (toast.tone !== 'danger') setTimeout(() => this.remove(toast.id), 5000);
        },
        remove(id) { this.toasts = this.toasts.filter(t => t.id !== id); },
     }"
     @toast.window="add($event.detail)"
     @if (is_array($flash)) x-init="add(@js($flash))" @endif
     class="pointer-events-none fixed inset-x-0 bottom-0 z-[70] flex flex-col items-center gap-2 p-4 sm:items-end"
     role="status" aria-live="polite">
    <template x-for="toast in toasts" :key="toast.id">
        <div x-transition.opacity class="pointer-events-auto flex w-full max-w-sm items-start gap-2.5 rounded-lg border border-line bg-surface px-3.5 py-3 text-sm text-ink shadow-lg">
            <span class="mt-0.5 h-2 w-2 shrink-0 rounded-full"
                  :class="{ 'bg-emerald-500': toast.tone === 'success', 'bg-amber-500': toast.tone === 'warning', 'bg-red-500': toast.tone === 'danger', 'bg-primary-500': toast.tone === 'info' }"></span>
            <p class="min-w-0 flex-1" x-text="toast.message"></p>
            <button type="button" class="-mr-1 rounded p-0.5 text-ink-subtle hover:bg-surface-muted hover:text-ink" @click="remove(toast.id)" aria-label="Dismiss">
                <x-ui.icon name="x" class="h-3.5 w-3.5" />
            </button>
        </div>
    </template>
</div>
