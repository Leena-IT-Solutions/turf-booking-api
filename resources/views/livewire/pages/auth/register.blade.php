<?php

use App\Models\Role;
use App\Models\User;
use App\Services\CrmLeadSyncService;
use App\Services\WhatsAppService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public int $step = 1;
    public string $accountType = 'customer'; // 'owner' | 'customer'

    #[Url(as: 'role')]
    public string $role = '';

    #[Url(as: 'utm_source')]
    public string $utmSource = '';

    public string $name = '';
    public string $email = '';
    public string $mobile = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $otp = '';
    public string $statusMessage = '';
    public bool $showPassword = false;

    public function mount(): void
    {
        $roleParam = strtolower((string) ($this->role ?: request()->query('role') ?? request()->query('type') ?? request()->query('intent') ?? ''));
        $utmSource = strtolower((string) ($this->utmSource ?: request()->query('utm_source', '')));
        $referer = strtolower((string) request()->headers->get('referer', ''));

        if (
            in_array($roleParam, ['owner', 'turf-owner', 'turf_owner', 'partner', 'turf-admin'], true)
            || request()->is('register-turf')
            || request()->is('partner/register')
            || str_contains($referer, 'for-turf-owners')
            || str_contains($referer, 'list-your-turf')
            || ($utmSource !== '' && preg_match('/(facebook|fb|instagram|ig|meta)/', $utmSource))
        ) {
            $this->accountType = 'owner';
        }
    }

    /**
     * Send WhatsApp OTP for registration.
     */
    public function sendOtp(): void
    {
        $isOwner = $this->accountType === 'owner';

        if ($isOwner) {
            // Keep partner signup fast on mobile: no redundant Confirm Password required, email optional!
            $this->password_confirmation = $this->password;
        }

        $rules = [
            'accountType' => ['required', 'in:owner,customer'],
            'name' => ['required', 'string', 'max:255'],
            'email' => $isOwner
                ? ['nullable', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class]
                : ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'mobile' => ['required', 'string', 'regex:/^[6-9]\d{9}$/', 'unique:'.User::class],
            'password' => $isOwner
                ? ['required', 'string', 'min:6']
                : ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ];

        $this->validate($rules);

        $cleanMobile = preg_replace('/[^0-9]/', '', $this->mobile);
        if (strlen($cleanMobile) === 10) {
            $cleanMobile = '91'.$cleanMobile;
        }

        $generatedOtp = strval(rand(100000, 999999));

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'whatsapp_'.$cleanMobile],
            [
                'token' => Hash::make($generatedOtp),
                'created_at' => now(),
            ]
        );

        $whatsAppService = new WhatsAppService;
        $whatsAppService->sendOtp($cleanMobile, $generatedOtp, 'registration');

        $this->step = 2;
        $this->statusMessage = "We've sent a 6-digit verification code to your WhatsApp number +91 ".$this->mobile.'.';
    }

    /**
     * Resend WhatsApp OTP.
     */
    public function resendOtp(): void
    {
        $cleanMobile = preg_replace('/[^0-9]/', '', $this->mobile);
        if (strlen($cleanMobile) === 10) {
            $cleanMobile = '91'.$cleanMobile;
        }

        $generatedOtp = strval(rand(100000, 999999));

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'whatsapp_'.$cleanMobile],
            [
                'token' => Hash::make($generatedOtp),
                'created_at' => now(),
            ]
        );

        $whatsAppService = new WhatsAppService;
        $whatsAppService->sendOtp($cleanMobile, $generatedOtp, 'registration');

        $this->statusMessage = 'A new 6-digit OTP code has been sent to your WhatsApp number.';
    }

    /**
     * Verify WhatsApp OTP and register the user (either as Turf Partner or Player).
     */
    public function verifyAndRegister(): void
    {
        $this->validate([
            'otp' => ['required', 'string', 'min:6', 'max:6'],
        ]);

        $cleanMobile = preg_replace('/[^0-9]/', '', $this->mobile);
        if (strlen($cleanMobile) === 10) {
            $cleanMobile = '91'.$cleanMobile;
        }

        $reset = DB::table('password_reset_tokens')->where('email', 'whatsapp_'.$cleanMobile)->first();

        if (! $reset || ! Hash::check($this->otp, $reset->token)) {
            $this->addError('otp', 'The OTP code entered is invalid.');

            return;
        }

        if (\Carbon\Carbon::parse($reset->created_at)->addMinutes(15)->isPast()) {
            $this->addError('otp', 'The OTP code has expired. Please click resend.');

            return;
        }

        $emailToSave = trim($this->email);
        if ($emailToSave === '') {
            $emailToSave = "{$this->mobile}@owner.turf.infoleena.com";
            if (User::where('email', $emailToSave)->exists()) {
                $emailToSave = "{$this->mobile}.".Str::lower(Str::random(4)).'@owner.turf.infoleena.com';
            }
        }

        $user = User::create([
            'name' => trim($this->name),
            'email' => strtolower($emailToSave),
            'mobile' => $this->mobile,
            'password' => Hash::make($this->password),
        ]);

        $customerRole = Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']);
        $roleIds = [$customerRole->id];

        $isOwner = $this->accountType === 'owner';
        if ($isOwner) {
            $turfAdminRole = Role::firstOrCreate(['name' => 'turf-admin'], ['display_name' => 'Turf Admin']);
            $managerRole = Role::firstOrCreate(['name' => 'manager'], ['display_name' => 'Manager']);
            $roleIds[] = $turfAdminRole->id;
            $roleIds[] = $managerRole->id;
        }

        $user->roles()->syncWithoutDetaching($roleIds);

        DB::table('password_reset_tokens')->where('email', 'whatsapp_'.$cleanMobile)->delete();

        event(new Registered($user));

        Auth::login($user, remember: true);

        if ($isOwner) {
            $user->startTurfOwnerTrial();
            CrmLeadSyncService::syncTurfOwner(
                $user,
                null,
                'Registered as Turf Partner on Website — Directed to Mobile App for Turf Onboarding'
            );

            $handoverCode = Str::upper(Str::random(24));
            Cache::put('app_handover_'.$handoverCode, $user->id, now()->addHours(24));
            session(['partner_app_handover_code' => $handoverCode]);

            $this->redirect(route('partner.download-app', absolute: false), navigate: true);

            return;
        }

        $this->redirect(route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div>
    @if ($step === 1)
        <div class="mb-5 text-center">
            @if ($accountType === 'owner')
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[10px] font-extrabold uppercase tracking-wider text-emerald-700 mb-2">
                    🏟️ Turf Partner Signup · 30-Day Free Trial (0% Commission)
                </span>
                <h1 id="register-heading" class="text-xl font-extrabold text-slate-950 tracking-tight">Register as a Turf Owner</h1>
                <p class="text-xs text-slate-500 mt-1">Create your partner account, then download the app to onboard your turf in 2 minutes</p>
            @else
                <h1 id="register-heading" class="text-xl font-extrabold text-slate-950 tracking-tight">Create an Account</h1>
                <p class="text-xs text-slate-500 mt-1">Sign up to discover nearby turfs or list your sports venue</p>
            @endif
        </div>

        <form wire:submit="sendOtp" aria-labelledby="register-heading" class="space-y-4">
            <!-- Account Type Radio Group (2 options exposed as visible radios per Modern Web Guidance) -->
            <fieldset class="p-1 bg-slate-100 rounded-2xl border border-slate-200/80">
                <legend class="sr-only">Choose account type</legend>
                <div class="grid grid-cols-2 gap-1">
                    <div>
                        <input wire:model.live="accountType" type="radio" id="acct_owner" name="account_type" value="owner" class="peer sr-only" />
                        <label for="acct_owner" class="flex items-center justify-center gap-1.5 py-2.5 px-3 rounded-xl text-xs font-extrabold cursor-pointer transition select-none peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-600 {{ $accountType === 'owner' ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                            <span aria-hidden="true">🏟️</span>
                            <span>Turf Owner</span>
                        </label>
                    </div>
                    <div>
                        <input wire:model.live="accountType" type="radio" id="acct_customer" name="account_type" value="customer" class="peer sr-only" />
                        <label for="acct_customer" class="flex items-center justify-center gap-1.5 py-2.5 px-3 rounded-xl text-xs font-extrabold cursor-pointer transition select-none peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-600 {{ $accountType === 'customer' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                            <span aria-hidden="true">🏏</span>
                            <span>Player</span>
                        </label>
                    </div>
                </div>
            </fieldset>

            <!-- Name -->
            <div>
                <x-input-label for="name" :value="$accountType === 'owner' ? __('Owner / Manager Full Name *') : __('Full Name *')" class="text-slate-700 font-semibold text-xs mb-1" />
                <x-text-input wire:model="name" id="name" class="block w-full px-3.5 py-2.5 bg-slate-50/50 border-slate-200 focus:border-emerald-500 focus:ring-emerald-500 rounded-xl shadow-sm text-base sm:text-sm" type="text" name="name" required autofocus autocomplete="name" enterkeyhint="next" placeholder="Rahul Patil" />
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>

            <!-- Mobile Number -->
            <div>
                <x-input-label for="mobile" :value="__('WhatsApp Mobile Number *')" class="text-slate-700 font-semibold text-xs mb-1" />
                <div class="relative flex items-center">
                    <span class="absolute left-3.5 text-xs font-bold text-slate-400" aria-hidden="true">+91</span>
                    <x-text-input wire:model="mobile" id="mobile" class="block w-full pl-12 pr-3.5 py-2.5 bg-slate-50/50 border-slate-200 focus:border-emerald-500 focus:ring-emerald-500 rounded-xl shadow-sm text-base sm:text-sm" type="text" name="mobile" required autocomplete="tel-national" inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" enterkeyhint="next" placeholder="9876543210" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)" />
                </div>
                <x-input-error :messages="$errors->get('mobile')" class="mt-1" />
            </div>

            <!-- Email Address (Optional for fast Turf Owner mobile signup, Required for Player) -->
            <div>
                <x-input-label for="email" :value="$accountType === 'owner' ? __('Email Address (Optional)') : __('Email Address *')" class="text-slate-700 font-semibold text-xs mb-1" />
                <x-text-input wire:model="email" id="email" class="block w-full px-3.5 py-2.5 bg-slate-50/50 border-slate-200 focus:border-emerald-500 focus:ring-emerald-500 rounded-xl shadow-sm text-base sm:text-sm" type="email" name="email" :required="$accountType !== 'owner'" autocomplete="email" autocorrect="off" autocapitalize="none" spellcheck="false" enterkeyhint="next" placeholder="rahul@example.com" />
                <x-input-error :messages="$errors->get('email')" class="mt-1" />
            </div>

            <!-- Password with Show/Hide toggle -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <x-input-label for="password" :value="__('Create Password *')" class="text-slate-700 font-semibold text-xs" />
                    <button type="button"
                            wire:click="$toggle('showPassword')"
                            aria-pressed="{{ $showPassword ? 'true' : 'false' }}"
                            class="text-[11px] font-bold text-emerald-700 hover:text-emerald-600">
                        {{ $showPassword ? __('Hide') : __('Show') }}
                    </button>
                </div>
                <x-text-input wire:model="password" id="password" class="block w-full px-3.5 py-2.5 bg-slate-50/50 border-slate-200 focus:border-emerald-500 focus:ring-emerald-500 rounded-xl shadow-sm text-base sm:text-sm"
                              :type="$showPassword ? 'text' : 'password'"
                              name="password"
                              minlength="6"
                              required autocomplete="new-password" enterkeyhint="{{ $accountType === 'owner' ? 'done' : 'next' }}" placeholder="Minimum 6 characters" />
                <x-input-error :messages="$errors->get('password')" class="mt-1" />
            </div>

            @if ($accountType !== 'owner')
                <!-- Confirm Password (only for standard customer signup) -->
                <div>
                    <x-input-label for="password_confirmation" :value="__('Confirm Password *')" class="text-slate-700 font-semibold text-xs mb-1" />
                    <x-text-input wire:model="password_confirmation" id="password_confirmation" class="block w-full px-3.5 py-2.5 bg-slate-50/50 border-slate-200 focus:border-emerald-500 focus:ring-emerald-500 rounded-xl shadow-sm text-base sm:text-sm"
                                  :type="$showPassword ? 'text' : 'password'"
                                  name="password_confirmation" required autocomplete="new-password" enterkeyhint="done" placeholder="Re-enter password" />
                    <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1" />
                </div>
            @endif

            <div class="pt-2">
                <button type="submit" wire:loading.attr="disabled" class="w-full inline-flex items-center justify-center gap-2 px-4 py-3.5 bg-emerald-500 hover:bg-emerald-400 text-white font-bold uppercase tracking-wider text-xs rounded-xl shadow-md shadow-emerald-500/10 hover:shadow-emerald-500/20 active:scale-[0.98] transition-all duration-150 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-500">
                    <svg aria-hidden="true" class="w-4 h-4 fill-current" viewBox="0 0 24 24">
                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                    </svg>
                    <span>{{ $accountType === 'owner' ? __('Verify WhatsApp & Create Partner Account') : __('Verify Mobile via WhatsApp') }}</span>
                </button>
            </div>
        </form>
    @else
        <!-- Step 2: WhatsApp OTP Verification -->
        <div class="mb-6 text-center">
            <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-emerald-100 text-emerald-600 mb-3 shadow-inner" aria-hidden="true">
                <svg class="w-6 h-6 fill-current" viewBox="0 0 24 24">
                    <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                </svg>
            </div>
            <h1 id="otp-heading" class="text-xl font-extrabold text-slate-950 tracking-tight">Verify WhatsApp OTP</h1>
            <p role="status" aria-live="polite" class="text-xs text-slate-500 mt-1.5 leading-relaxed">{{ $statusMessage }}</p>
        </div>

        <form wire:submit="verifyAndRegister" aria-labelledby="otp-heading" class="space-y-5">
            <!-- Single 6-Digit OTP Code input with one-time-code autocomplete -->
            <div>
                <x-input-label for="otp" :value="__('6-Digit Verification Code')" class="text-slate-700 font-semibold text-xs mb-1.5 text-center" />
                <x-text-input wire:model="otp" id="otp" name="otp" class="block w-full px-4 py-3 bg-slate-50 border-slate-200 focus:border-emerald-500 focus:ring-emerald-500 rounded-xl shadow-sm text-center font-mono text-xl tracking-[0.4em] font-bold text-slate-800" type="text" inputmode="numeric" autocomplete="one-time-code" autocorrect="off" maxlength="6" enterkeyhint="done" autofocus required placeholder="000000" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 6)" />
                <x-input-error :messages="$errors->get('otp')" class="mt-2 text-center" />
            </div>

            <div class="space-y-2 pt-1">
                <button type="submit" wire:loading.attr="disabled" class="w-full inline-flex items-center justify-center px-4 py-3.5 bg-emerald-500 hover:bg-emerald-400 text-white font-bold uppercase tracking-wider text-xs rounded-xl shadow-md shadow-emerald-500/10 hover:shadow-emerald-500/20 active:scale-[0.98] transition-all duration-150 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-500">
                    {{ $accountType === 'owner' ? __('Verify & Continue to App Download →') : __('Verify & Create Account') }}
                </button>

                <div class="flex items-center justify-between pt-2 text-xs">
                    <button type="button" wire:click="resendOtp" class="font-bold text-emerald-600 hover:text-emerald-500 transition-colors">
                        {{ __('Resend Code') }}
                    </button>
                    <button type="button" wire:click="$set('step', 1)" class="font-medium text-slate-500 hover:text-slate-700 transition-colors">
                        {{ __('Change Mobile Number') }}
                    </button>
                </div>
            </div>
        </form>
    @endif

    <div class="mt-6 text-center text-xs text-slate-500">
        Already registered?
        <a class="font-bold text-emerald-600 hover:text-emerald-500 transition-colors focus:underline" href="{{ route('login') }}" wire:navigate>
            {{ __('Log in') }}
        </a>
    </div>
</div>
