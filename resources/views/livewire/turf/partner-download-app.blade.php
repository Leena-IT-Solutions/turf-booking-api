<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public string $handoverCode = '';

    public function mount(): void
    {
        $user = auth()->user();
        if (! $user) {
            $this->redirect(route('register', ['role' => 'owner']), navigate: true);

            return;
        }

        $existing = (string) session('partner_app_handover_code', '');
        if ($existing !== '' && Cache::has('app_handover_'.$existing)) {
            $this->handoverCode = $existing;
        } else {
            $code = Str::upper(Str::random(24));
            Cache::put('app_handover_'.$code, $user->id, now()->addHours(24));
            session(['partner_app_handover_code' => $code]);
            $this->handoverCode = $code;
        }
    }
}; ?>

<div x-data="{
        ua: navigator.userAgent || '',
        get isIOS() { return /iPhone|iPad|iPod/i.test(this.ua); },
        get isAndroid() { return /Android/i.test(this.ua); },
        copied: false,
        copyHandoverToken() {
            const token = 'TURFBOOKING_AUTH:{{ $handoverCode }}';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(token).catch(() => {});
            }
            this.copied = true;
        }
    }"
    class="space-y-6 text-left">

    @php
        $user = auth()->user();
        $playStoreUrl = config('deeplink.play_store_url', 'https://play.google.com/store/apps/details?id=com.infoleena.turf.booking');
        $appStoreUrl = config('deeplink.app_store_url', 'https://apps.apple.com/in/app/turf-booking/id6788572230');
        $deepLinkUrl = 'turfbooking://onboard?handover=' . urlencode($handoverCode);
        $waBotUrl = 'https://wa.me/918080324209?text=' . urlencode('Onboard My Turf');
    @endphp

    <!-- Success Badge & Greeting -->
    <div class="text-center space-y-2.5">
        <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[11px] font-extrabold text-emerald-700 uppercase tracking-wider">
            <span>✓ Partner Account Ready</span>
            @if($user?->onTrial())
                <span>· {{ $user->trialDaysLeft() }}-Day Free Trial (0% Commission)</span>
            @endif
        </div>

        <h1 class="text-xl sm:text-2xl font-black text-slate-950 tracking-tight leading-snug">
            Welcome, {{ $user?->name }}! <br>
            <span class="text-emerald-600">Download the App to Onboard Your Turf</span>
        </h1>

        <p class="text-xs text-slate-600 leading-relaxed">
            Add your turf GPS pin, camera photos, operating hours &amp; slot prices in <strong>2 minutes</strong> inside the TurfBooking Partner App—and get instant booking alerts on your phone.
        </p>
    </div>

    <!-- Primary Smart App Store / Play Store Call-to-Action -->
    <div class="rounded-2xl bg-slate-950 text-white p-5 space-y-4 shadow-xl">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-500/20 border border-emerald-400/30 flex items-center justify-center text-lg shrink-0" aria-hidden="true">
                📲
            </div>
            <div class="space-y-0.5">
                <p class="text-xs font-extrabold text-emerald-400 uppercase tracking-wider">Step 1 of 2 · Install Partner App</p>
                <p class="text-xs text-slate-300 leading-relaxed">
                    Tap below to install <strong>TurfBooking</strong>. When you open the app, it auto-connects your verified number <strong>+91 {{ $user?->mobile }}</strong> (or log in with 1-tap WhatsApp OTP).
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-2.5">
            <!-- Google Play Button (highlighted first on Android/Desktop) -->
            <a x-show="!isIOS"
               @click="copyHandoverToken()"
               href="{{ $playStoreUrl }}"
               target="_blank" rel="noopener noreferrer"
               class="w-full inline-flex items-center justify-center gap-3 px-4 py-3.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black text-xs uppercase tracking-wider shadow-lg transition">
                <svg aria-hidden="true" class="w-5 h-5 fill-current shrink-0" viewBox="0 0 24 24">
                    <path d="M5 3.23v17.54c0 .54.37.93.88.97l9.47-9.47L5.88 2.26c-.51.04-.88.43-.88.97zm11.2 8.77l3.66-3.66c.38-.38.38-1 0-1.38L5.88 2.26l10.32 9.74zm4.14 1.38L15.47 9l-9.59 9.59c.51.04.88.43.88.97l13.58-6.19c.38-.17.38-.81 0-.99z"></path>
                </svg>
                <span>Download on Google Play (Android)</span>
            </a>

            <!-- Apple App Store Button (highlighted first on iPhone/iPad, also shown on Desktop) -->
            <a x-show="isIOS || !isAndroid"
               @click="copyHandoverToken()"
               href="{{ $appStoreUrl }}"
               target="_blank" rel="noopener noreferrer"
               :class="isIOS ? 'bg-emerald-500 hover:bg-emerald-400 text-slate-950' : 'bg-white/10 hover:bg-white/15 text-white border border-white/15'"
               class="w-full inline-flex items-center justify-center gap-3 px-4 py-3.5 rounded-xl font-black text-xs uppercase tracking-wider shadow-lg transition">
                <svg aria-hidden="true" class="w-5 h-5 fill-current shrink-0" viewBox="0 0 24 24">
                    <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 4.17c.66-.81 1.11-1.93.99-3.06-.96.04-2.13.64-2.82 1.45-.6.69-1.12 1.83-.98 2.94.88.08 1.97-.52 2.81-1.33z"></path>
                </svg>
                <span>Download on the App Store (iPhone)</span>
            </a>

            <!-- Already Installed Deep Link -->
            <a @click="copyHandoverToken()"
               href="{{ $deepLinkUrl }}"
               class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-emerald-400/30 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-300 font-bold text-xs transition">
                <span>Already have the app? Open &amp; Start Turf Onboarding →</span>
            </a>
        </div>
    </div>

    <!-- Quick What Happens Next Checklist -->
    <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4 space-y-2.5">
        <p class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Step 2 of 2 · Inside the App</p>
        <ol class="space-y-2 text-xs text-slate-700 font-medium list-decimal list-inside">
            <li>Open the app — tap <strong>Onboard Your Turf</strong> right on the Home screen (or in the Left Menu).</li>
            <li>Pin your turf's GPS location, pick sports, snap photos from your phone, and set hourly rates.</li>
            <li>Submit for verification &amp; share your instant <strong>QR Booking Link</strong> with players!</li>
        </ol>
    </div>

    <!-- Zero-Drop-Off Fallbacks (WhatsApp Bot & Web Wizard) -->
    <div class="pt-2 border-t border-slate-200/80 space-y-2.5 text-center">
        <p class="text-[11px] font-semibold text-slate-500">
            On a laptop or prefer not to install right now?
        </p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <a href="{{ $waBotUrl }}" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-xs transition">
                <span>💬 Onboard on WhatsApp</span>
            </a>
            <a href="{{ route('turf.setup-wizard') }}" wire:navigate
               class="inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs transition">
                <span>💻 Continue on Web</span>
            </a>
        </div>
    </div>
</div>
