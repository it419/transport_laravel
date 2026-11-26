<div class="w-full max-w-[25rem]">
    <div class="relative overflow-hidden rounded-2xl border border-white/10 bg-white/[0.035] p-7 shadow-[0_30px_80px_-20px_rgb(0_0_0/0.8)] backdrop-blur-xl animate-fade-up [animation-delay:150ms] sm:p-9">
        {{-- Hairline of light along the top edge --}}
        <div class="pointer-events-none absolute inset-x-8 top-0 h-px bg-gradient-to-r from-transparent via-gold-300/60 to-transparent" aria-hidden="true"></div>

        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-start overflow-hidden rounded-xl bg-navy-950 ring-1 ring-gold-400/30">
                <img src="{{ asset('images/logo.png') }}" alt="" class="ml-1.5 h-7 w-auto max-w-none">
            </span>
            <span class="text-xs font-semibold uppercase tracking-[0.18em] text-zinc-400">Transport</span>
        </div>

        @if (! $unlocked)
            <h1 class="mt-6 text-2xl font-semibold tracking-tight text-white">Restricted sign-in</h1>
            <p class="mt-1.5 text-sm leading-relaxed text-zinc-400">Enter the access password to continue to password sign-in.</p>
        @else
            <h1 class="mt-6 text-2xl font-semibold tracking-tight text-white">Sign in with password</h1>
            <p class="mt-1.5 text-sm leading-relaxed text-zinc-400">Use your username, email or employee ID and the password you use in the current system.</p>
        @endif

        <div class="mt-6 space-y-2 empty:hidden">
            @if ($error)
                <x-ui.alert tone="danger" class="animate-shake" wire:key="error-{{ md5($error.microtime()) }}">{{ $error }}</x-ui.alert>
            @endif
        </div>

        @if (! $unlocked)
            {{-- Step 1: the access password (CI3 adminlogin/password). Only its hash exists, in .env. --}}
            <form wire:submit="unlock" wire:key="gate" class="mt-5 space-y-4 animate-step-in" x-data="{ show: false }">
                <div>
                    <label for="access" class="block text-[13px] font-medium text-zinc-300">Access password</label>
                    <div class="mt-1.5 flex overflow-hidden rounded-xl border border-white/10 bg-white/[0.04] transition-[border-color,box-shadow] duration-200 focus-within:border-gold-400/70 focus-within:shadow-[0_0_0_4px_rgb(231_170_58/0.14)]">
                        <span class="inline-flex items-center pl-3.5 text-zinc-500"><x-ui.icon name="shield-check" class="h-4 w-4" /></span>
                        <input id="access" wire:model="accessPassword" autocomplete="off" required autofocus
                               :type="show ? 'text' : 'password'" type="password"
                               class="block h-12 w-full min-w-0 flex-1 border-0 bg-transparent px-3 text-[15px] tracking-wide text-white placeholder:text-zinc-500 focus:outline-none focus:ring-0"
                               placeholder="Access password">
                        <button type="button" @click="show = ! show" class="inline-flex items-center px-3.5 text-zinc-400 hover:text-gold-300"
                                :aria-label="show ? 'Hide password' : 'Show password'" :aria-pressed="show">
                            <x-ui.icon name="eye" class="h-4.5 w-4.5" x-show="! show" />
                            <x-ui.icon name="eye-off" class="h-4.5 w-4.5" x-show="show" x-cloak />
                        </button>
                    </div>
                </div>
                <button type="submit" wire:loading.attr="disabled" wire:target="unlock"
                        class="group relative flex h-12 w-full items-center justify-center gap-2 overflow-hidden rounded-xl bg-gold-400 text-[15px] font-semibold text-navy-950 shadow-[0_10px_30px_-10px_rgb(231_170_58/0.6)] transition hover:bg-gold-300 active:scale-[0.99] disabled:opacity-70">
                    <span wire:loading.remove wire:target="unlock" class="relative inline-flex items-center gap-2">Continue <x-ui.icon name="arrow-right" class="h-4 w-4" /></span>
                    <span wire:loading wire:target="unlock" class="relative">Checking…</span>
                </button>
            </form>
        @else
        <form wire:submit="login" wire:key="sign-in" class="mt-5 space-y-4 animate-step-in" x-data="{ show: false }">
            <div>
                <label for="identifier" class="block text-[13px] font-medium text-zinc-300">Username, email or employee ID</label>
                <div class="mt-1.5 flex overflow-hidden rounded-xl border border-white/10 bg-white/[0.04] transition-[border-color,box-shadow] duration-200 focus-within:border-gold-400/70 focus-within:shadow-[0_0_0_4px_rgb(231_170_58/0.14)]">
                    <span class="inline-flex items-center pl-3.5 text-zinc-500"><x-ui.icon name="user" class="h-4 w-4" /></span>
                    <input id="identifier" type="text" wire:model="identifier" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus
                           class="block h-12 w-full min-w-0 flex-1 border-0 bg-transparent px-3 text-[15px] text-white placeholder:text-zinc-500 focus:outline-none focus:ring-0"
                           placeholder="e.g. pargat.singh">
                </div>
            </div>

            <div>
                <label for="password" class="block text-[13px] font-medium text-zinc-300">Password</label>
                <div class="mt-1.5 flex overflow-hidden rounded-xl border border-white/10 bg-white/[0.04] transition-[border-color,box-shadow] duration-200 focus-within:border-gold-400/70 focus-within:shadow-[0_0_0_4px_rgb(231_170_58/0.14)]">
                    <span class="inline-flex items-center pl-3.5 text-zinc-500"><x-ui.icon name="shield-check" class="h-4 w-4" /></span>
                    <input id="password" wire:model="password" autocomplete="current-password" required
                           :type="show ? 'text' : 'password'" type="password"
                           class="block h-12 w-full min-w-0 flex-1 border-0 bg-transparent px-3 text-[15px] tracking-wide text-white placeholder:text-zinc-500 focus:outline-none focus:ring-0"
                           placeholder="Your password">
                    <button type="button" @click="show = ! show" class="inline-flex items-center px-3.5 text-zinc-400 hover:text-gold-300"
                            :aria-label="show ? 'Hide password' : 'Show password'" :aria-pressed="show">
                        <x-ui.icon name="eye" class="h-4.5 w-4.5" x-show="! show" />
                        <x-ui.icon name="eye-off" class="h-4.5 w-4.5" x-show="show" x-cloak />
                    </button>
                </div>
            </div>

            <button type="submit" wire:loading.attr="disabled" wire:target="login"
                    class="group relative flex h-12 w-full items-center justify-center gap-2 overflow-hidden rounded-xl bg-gold-400 text-[15px] font-semibold text-navy-950 shadow-[0_10px_30px_-10px_rgb(231_170_58/0.6)] transition hover:bg-gold-300 active:scale-[0.99] disabled:opacity-70">
                <span class="motion-decor pointer-events-none absolute inset-y-0 left-0 w-1/3 bg-gradient-to-r from-transparent via-white/45 to-transparent opacity-0 transition-opacity group-hover:opacity-100 group-hover:animate-shimmer" aria-hidden="true"></span>
                <span wire:loading.remove wire:target="login" class="relative">Sign in</span>
                <span wire:loading wire:target="login" class="relative inline-flex items-center gap-2">
                    <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                    Signing in…
                </span>
            </button>
        </form>
        @endif

        <div class="mt-5 border-t border-white/10 pt-4 text-center text-sm">
            <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 font-medium text-gold-300 hover:text-gold-200 hover:underline">
                <x-ui.icon name="message" class="h-4 w-4" />Use a WhatsApp code instead
            </a>
        </div>
    </div>

    <p class="mt-6 text-center text-xs leading-relaxed text-zinc-500 animate-fade-up [animation-delay:400ms]">
        Only registered staff can sign in. Trouble signing in? Contact your administrator.
    </p>
</div>
