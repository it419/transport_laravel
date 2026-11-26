@php
    // "9876543210" -> "98765 43210" for the code step
    $digits = preg_replace('/\D/', '', $phone);
    $shownPhone = strlen($digits) === 10 ? substr($digits, 0, 5).' '.substr($digits, 5) : $phone;
@endphp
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

        <h1 class="mt-6 text-2xl font-semibold tracking-tight text-white">Welcome back</h1>
        <p class="mt-1.5 text-sm leading-relaxed text-zinc-400">
            @if ($otpSent)
                Enter the 6-digit code we sent on WhatsApp.
            @else
                Sign in with your registered mobile number. We'll send a one-time code on WhatsApp.
            @endif
        </p>

        {{-- Steps: the line between them fills when the code is sent --}}
        <ol class="mt-6 flex items-center gap-3 text-xs font-medium" aria-label="Sign-in steps">
            <li class="flex items-center gap-2 {{ $otpSent ? 'text-zinc-400' : 'text-white' }}">
                <span @class([
                    'flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-semibold transition-colors duration-300',
                    'bg-emerald-500 text-white' => $otpSent,
                    'bg-gold-400 text-navy-950' => ! $otpSent,
                ])>
                    @if ($otpSent)<x-ui.icon name="check" class="h-3.5 w-3.5" stroke-width="3" />@else 1 @endif
                </span>
                Mobile number
            </li>
            {{-- A small road between the steps: when the code is sent, the bus drives to step 2 and the road fills behind it.
                 The elements stay in place across Livewire updates, so the change in left/width is a CSS transition. --}}
            <li class="relative mx-1 h-[3px] flex-1 self-center rounded-full bg-white/10" aria-hidden="true">
                <span class="absolute inset-y-0 left-0 rounded-full bg-gold-400 transition-[width] duration-[1100ms] ease-in-out" style="width: {{ $otpSent ? '100%' : '0%' }}"></span>
                <span class="absolute -top-[13px] transition-[left] duration-[1100ms] ease-in-out drop-shadow-[0_0_6px_rgb(244_198_106/0.5)]" style="left: {{ $otpSent ? 'calc(100% - 1.5rem)' : '0px' }}">
                    <x-brand.bus class="h-3 w-auto" />
                </span>
            </li>
            <li class="flex items-center gap-2 {{ $otpSent ? 'text-white' : 'text-zinc-500' }}" @if ($otpSent) aria-current="step" @endif>
                <span @class([
                    'flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-semibold transition-colors duration-300',
                    'bg-gold-400 text-navy-950' => $otpSent,
                    'bg-white/5 text-zinc-500 ring-1 ring-white/10' => ! $otpSent,
                ])>2</span>
                Enter code
            </li>
        </ol>

        {{-- Messages (the CI3 wording is kept); errors shake once when they appear --}}
        <div class="mt-6 space-y-2 empty:hidden">
            @if (session('error'))
                <x-ui.alert tone="danger" class="animate-shake" wire:key="flash-{{ md5(session('error')) }}">{{ session('error') }}</x-ui.alert>
            @endif
            @if ($notice)
                <x-ui.alert tone="success" class="animate-fade-up" wire:key="notice-{{ md5($notice) }}">{{ $notice }}</x-ui.alert>
            @endif
            @if ($error)
                <x-ui.alert tone="danger" class="animate-shake" wire:key="error-{{ md5($error.microtime()) }}">{{ $error }}</x-ui.alert>
            @endif
        </div>

        {{-- Enter sends the code first, then signs in once a code has been sent --}}
        <form wire:submit="{{ $otpSent ? 'verify' : 'sendOtp' }}" class="mt-5">
            @if (! $otpSent)
                <div wire:key="step-phone" class="space-y-4 animate-step-in">
                    <div>
                        <label for="phone" class="block text-[13px] font-medium text-zinc-300">Mobile number</label>
                        <div class="group mt-1.5 flex overflow-hidden rounded-xl border border-white/10 bg-white/[0.04] transition-[border-color,box-shadow] duration-200 focus-within:border-gold-400/70 focus-within:shadow-[0_0_0_4px_rgb(231_170_58/0.14)]">
                            <span class="inline-flex items-center border-r border-white/10 px-3.5 text-sm text-zinc-400">+91</span>
                            <input id="phone" type="tel" wire:model="phone" inputmode="numeric" autocomplete="tel" required autofocus maxlength="10"
                                   placeholder="10-digit mobile number"
                                   class="block h-12 w-full min-w-0 flex-1 border-0 bg-transparent px-3.5 text-[15px] tracking-wide text-white tabular-nums placeholder:text-zinc-500 focus:outline-none focus:ring-0">
                        </div>
                    </div>

                    <button type="submit" wire:loading.attr="disabled" wire:target="sendOtp"
                            class="group relative flex h-12 w-full items-center justify-center gap-2 overflow-hidden rounded-xl bg-gold-400 text-[15px] font-semibold text-navy-950 shadow-[0_10px_30px_-10px_rgb(231_170_58/0.6)] transition hover:bg-gold-300 active:scale-[0.99] disabled:opacity-70">
                        <span class="motion-decor pointer-events-none absolute inset-y-0 left-0 w-1/3 bg-gradient-to-r from-transparent via-white/45 to-transparent opacity-0 transition-opacity group-hover:opacity-100 group-hover:animate-shimmer" aria-hidden="true"></span>
                        <span wire:loading.remove wire:target="sendOtp" class="relative inline-flex items-center gap-2"><x-ui.icon name="message" class="h-4.5 w-4.5" />Send code on WhatsApp</span>
                        <span wire:loading wire:target="sendOtp" class="relative inline-flex items-center gap-2">
                            <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                            Sending…
                        </span>
                    </button>
                </div>
            @else
                <div wire:key="step-code" class="space-y-4 animate-step-in"
                     x-data="{
                        code: '',
                        focused: false,
                        sentFor: null,
                        left: 30,
                        timer: null,
                        countdown() {
                            clearInterval(this.timer);
                            this.left = 30;
                            this.timer = setInterval(() => { if (this.left > 0) this.left--; else clearInterval(this.timer); }, 1000);
                        },
                        type(e) {
                            this.code = e.target.value.replace(/\D/g, '').slice(0, 6);
                            e.target.value = this.code;
                            this.$wire.otp = this.code;
                            if (this.code.length === 6 && this.sentFor !== this.code) {
                                this.sentFor = this.code;
                                this.$wire.verify();
                            }
                        },
                     }"
                     x-init="countdown(); $nextTick(() => $refs.otp.focus())"
                     @otp-sent.window="countdown()">
                    {{-- Signs in by itself once all six digits are in (once per code, so Enter cannot double-submit it) --}}
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span class="text-zinc-400">Code sent to <span class="font-medium text-white tabular-nums">+91 {{ $shownPhone }}</span></span>
                        <button type="button" wire:click="changeNumber" class="font-medium text-gold-300 hover:text-gold-200 hover:underline">Change</button>
                    </div>

                    {{-- One real input (autofill, paste, keyboard) drawn as six boxes --}}
                    <div>
                        <label for="otp" class="sr-only">6-digit code</label>
                        <div class="relative" @click="$refs.otp.focus()">
                            {{-- Without JavaScript this stays a normal visible field; Alpine turns it into the invisible layer over the boxes --}}
                            <input id="otp" x-ref="otp" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required
                                   wire:model="otp" placeholder="6-digit code"
                                   @input="type($event)" @focus="focused = true" @blur="focused = false"
                                   class="block h-14 w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 text-center text-xl tracking-[0.5em] text-white focus:outline-none"
                                   :class="'absolute! inset-0! z-10! h-full! w-full! cursor-text! border-0! bg-transparent! text-transparent! caret-transparent! opacity-0!'">
                            <div class="grid grid-cols-6 gap-2" aria-hidden="true" x-cloak>
                                <template x-for="i in 6" :key="i">
                                    <div class="flex h-14 items-center justify-center rounded-xl border text-xl font-semibold tabular-nums text-white transition-all duration-200"
                                         :class="focused && code.length === i - 1
                                            ? 'border-gold-400 bg-white/[0.06] shadow-[0_0_0_4px_rgb(231_170_58/0.14)]'
                                            : (code[i - 1] ? 'border-white/25 bg-white/[0.06] scale-[1.02]' : 'border-white/10 bg-white/[0.03]')">
                                        <span x-text="code[i - 1] ?? ''"></span>
                                        <span x-show="focused && code.length === i - 1" class="h-6 w-px bg-gold-300 animate-caret"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                        <p class="mt-2 flex items-center gap-1.5 text-xs text-zinc-500"><x-ui.icon name="shield-check" class="h-3.5 w-3.5" />The code is valid for 10 minutes.</p>
                    </div>

                    <button type="submit" wire:loading.attr="disabled" wire:target="verify"
                            class="group relative flex h-12 w-full items-center justify-center gap-2 overflow-hidden rounded-xl bg-gold-400 text-[15px] font-semibold text-navy-950 shadow-[0_10px_30px_-10px_rgb(231_170_58/0.6)] transition hover:bg-gold-300 active:scale-[0.99] disabled:opacity-70">
                        <span class="motion-decor pointer-events-none absolute inset-y-0 left-0 w-1/3 bg-gradient-to-r from-transparent via-white/45 to-transparent opacity-0 transition-opacity group-hover:opacity-100 group-hover:animate-shimmer" aria-hidden="true"></span>
                        <span wire:loading.remove wire:target="verify" class="relative">Sign in</span>
                        <span wire:loading wire:target="verify" class="relative inline-flex items-center gap-2">
                            <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                            Signing in…
                        </span>
                    </button>

                    <div class="text-center text-sm">
                        <button type="button" wire:click="sendOtp" wire:loading.attr="disabled" wire:target="sendOtp" :disabled="left > 0"
                                class="font-medium text-gold-300 transition-colors hover:text-gold-200 disabled:cursor-not-allowed disabled:text-zinc-500">
                            <span wire:loading.remove wire:target="sendOtp" x-text="left > 0 ? `Resend code in 0:${String(left).padStart(2, '0')}` : 'Resend code'">Resend code</span>
                            <span wire:loading wire:target="sendOtp">Sending…</span>
                        </button>
                    </div>
                </div>
            @endif
        </form>
    </div>

    <p class="mt-6 text-center text-xs leading-relaxed text-zinc-500 animate-fade-up [animation-delay:400ms]">
        Only registered staff can sign in. Trouble signing in? Contact your administrator.
    </p>
</div>
