<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Models\Role;
use App\Models\User;
use App\Services\CrmLeadSyncService;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Handle user login by email or mobile.
     */
    public function login(Request $request)
    {
        $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
        ]);

        $login = trim((string) $request->input('login'));
        $isEmail = (bool) filter_var($login, FILTER_VALIDATE_EMAIL);

        if ($isEmail) {
            $user = User::where('email', $login)->first();
        } else {
            $user = $this->findUserByMobile($login);
        }

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'The provided credentials do not match our records.',
            ], 401);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatAuthenticatedUser($user),
        ]);
    }

    /**
     * Passwordless login via 6-digit WhatsApp OTP (ideal for Turf Owners opening the app after web signup).
     */
    public function loginWithWhatsAppOtp(Request $request)
    {
        $request->validate([
            'mobile' => 'required|string|min:10|max:15',
            'otp' => 'required|string|min:6|max:6',
        ]);

        $cleanMobile = preg_replace('/[^0-9]/', '', (string) $request->mobile);
        if (strlen($cleanMobile) === 10) {
            $cleanMobile = '91'.$cleanMobile;
        }

        $reset = \DB::table('password_reset_tokens')->where('email', 'whatsapp_'.$cleanMobile)->first();
        if (! $reset || ! Hash::check($request->otp, $reset->token)) {
            return response()->json(['message' => 'Invalid OTP code.'], 422);
        }

        if (Carbon::parse($reset->created_at)->addMinutes(15)->isPast()) {
            return response()->json(['message' => 'OTP has expired. Please request a new OTP.'], 422);
        }

        $user = $this->findUserByMobile((string) $request->mobile);
        if (! $user) {
            return response()->json(['message' => 'No account found with this mobile number. Please register first.'], 404);
        }

        \DB::table('password_reset_tokens')->where('email', 'whatsapp_'.$cleanMobile)->delete();

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatAuthenticatedUser($user),
        ]);
    }

    /**
     * Exchange a short-lived one-time handover code (generated after Web Partner Registration)
     * for a Sanctum mobile app token so the newly downloaded app auto-logs the Turf Owner in!
     */
    public function exchangeHandover(Request $request)
    {
        $request->validate([
            'code' => 'required|string|min:12|max:64',
        ]);

        $code = trim((string) $request->input('code'));
        $userId = Cache::pull('app_handover_'.$code);

        if (! $userId) {
            return response()->json([
                'message' => 'Handover link has expired or was already used. Please log in with WhatsApp OTP.',
            ], 422);
        }

        $user = User::find($userId);
        if (! $user) {
            return response()->json(['message' => 'Account not found.'], 404);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'open_onboarding' => true,
            'user' => $this->formatAuthenticatedUser($user),
        ]);
    }

    /**
     * Handle user logout (revoke token).
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * Get authenticated user profile.
     */
    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json(array_merge(
            $this->formatAuthenticatedUser($user),
            ['promo_notifications_enabled' => (bool) ($user->promo_notifications_enabled ?? true)]
        ));
    }

    /**
     * Handle user registration.
     */
    public function register(Request $request)
    {
        $email = $request->input('email');
        $mobile = $request->input('mobile');
        $cleanMobile = preg_replace('/[^0-9]/', '', $mobile);
        if (strlen($cleanMobile) === 10) {
            $cleanMobile = '91'.$cleanMobile;
        }

        // Mandatory WhatsApp OTP Verification check
        $isOtpVerified = Cache::get('whatsapp_verified_'.$cleanMobile)
            || Cache::get('whatsapp_verified_'.$mobile);

        if (! $isOtpVerified && $request->filled('otp')) {
            $reset = \DB::table('password_reset_tokens')->where('email', 'whatsapp_'.$cleanMobile)->first();
            if ($reset && Hash::check($request->otp, $reset->token) && ! Carbon::parse($reset->created_at)->addMinutes(15)->isPast()) {
                $isOtpVerified = true;
            }
        }

        if (! $isOtpVerified) {
            return response()->json([
                'message' => 'WhatsApp OTP verification is required before registration.',
            ], 422);
        }

        // Check if a quick created user matches this email or mobile
        $existingUser = null;
        if ($email) {
            $existingUser = User::where('email', $email)->first();
        }
        if (! $existingUser && $mobile) {
            $existingUser = User::where('mobile', $mobile)->first();
        }

        if ($existingUser && $existingUser->is_quick_created) {
            // Check if the other field is already taken by a DIFFERENT fully-registered user
            if ($email && $existingUser->email !== $email) {
                if (User::where('email', $email)->where('id', '!=', $existingUser->id)->exists()) {
                    return response()->json(['message' => 'The email has already been taken.'], 422);
                }
            }
            if ($mobile && $existingUser->mobile !== $mobile) {
                if (User::where('mobile', $mobile)->where('id', '!=', $existingUser->id)->exists()) {
                    return response()->json(['message' => 'The mobile has already been taken.'], 422);
                }
            }

            // Validate without unique rules since we will update this existing record
            $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'required|string|email|max:255',
                'mobile' => 'required|string|max:15',
                'password' => 'required|string|min:6|confirmed',
            ]);

            // Update user to fully registered state
            $existingUser->update([
                'name' => $request->name,
                'email' => $request->email,
                'mobile' => $request->mobile,
                'password' => Hash::make($request->password),
                'is_quick_created' => false,
            ]);

            $this->assignRegistrationRoles($existingUser, (string) $request->input('account_type', 'customer'));

            Cache::forget('whatsapp_verified_'.$cleanMobile);
            Cache::forget('whatsapp_verified_'.$mobile);
            \DB::table('password_reset_tokens')->where('email', 'whatsapp_'.$cleanMobile)->delete();

            $token = $existingUser->createToken('auth_token')->plainTextToken;

            return response()->json([
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => $this->formatAuthenticatedUser($existingUser),
            ], 201);
        }

        $tenDigitMobile = WhatsAppService::normalizeTenDigit((string) $mobile);
        if (! $request->filled('email') && in_array($request->input('account_type'), ['owner', 'turf_owner', 'partner'], true) && strlen($tenDigitMobile) === 10) {
            $autoEmail = "{$tenDigitMobile}@owner.turf.infoleena.com";
            if (User::where('email', $autoEmail)->exists()) {
                $autoEmail = "{$tenDigitMobile}.".Str::lower(Str::random(4)).'@owner.turf.infoleena.com';
            }
            $request->merge(['email' => $autoEmail]);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'mobile' => 'required|string|max:15|unique:users',
            'password' => 'required|string|min:6|confirmed',
            'account_type' => 'nullable|string|in:customer,player,owner,turf_owner,partner',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'mobile' => $request->mobile,
            'password' => Hash::make($request->password),
        ]);

        $this->assignRegistrationRoles($user, (string) $request->input('account_type', 'customer'));

        Cache::forget('whatsapp_verified_'.$cleanMobile);
        Cache::forget('whatsapp_verified_'.$mobile);
        \DB::table('password_reset_tokens')->where('email', 'whatsapp_'.$cleanMobile)->delete();

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatAuthenticatedUser($user),
        ], 201);
    }

    /**
     * Send WhatsApp OTP for registration or password reset.
     */
    public function sendWhatsAppOtp(Request $request)
    {
        $request->validate([
            'mobile' => 'required|string|min:10|max:15',
            'purpose' => 'required|string|in:registration,forgot_password,login',
        ]);

        $mobile = preg_replace('/[^0-9]/', '', (string) $request->mobile);
        if (strlen($mobile) === 10) {
            $mobile = '91'.$mobile;
        }

        if ($request->purpose === 'registration') {
            $existing = $this->findUserByMobile((string) $request->mobile);
            if ($existing && ! $existing->is_quick_created) {
                return response()->json([
                    'message' => 'This mobile number is already registered. Please log in instead.',
                ], 422);
            }
        } elseif (in_array($request->purpose, ['forgot_password', 'login'], true)) {
            $user = $this->findUserByMobile((string) $request->mobile);
            if (! $user) {
                return response()->json([
                    'message' => 'No account found with this mobile number. Please register first.',
                ], 404);
            }
        }

        $otp = strval(rand(100000, 999999));

        \DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'whatsapp_'.$mobile],
            [
                'token' => Hash::make($otp),
                'created_at' => now(),
            ]
        );

        $whatsAppService = new WhatsAppService;
        $sent = $whatsAppService->sendOtp($mobile, $otp, $request->purpose);

        return response()->json([
            'message' => 'WhatsApp OTP sent successfully.',
            'otp' => config('app.debug') ? $otp : null,
            'whatsapp_sent' => $sent,
        ]);
    }

    /**
     * Verify WhatsApp OTP for registration or password reset.
     */
    public function verifyWhatsAppOtp(Request $request)
    {
        $request->validate([
            'mobile' => 'required|string|min:10|max:15',
            'otp' => 'required|string|min:6|max:6',
        ]);

        $mobile = preg_replace('/[^0-9]/', '', $request->mobile);
        if (strlen($mobile) === 10) {
            $mobile = '91'.$mobile;
        }

        $reset = \DB::table('password_reset_tokens')->where('email', 'whatsapp_'.$mobile)->first();

        if (! $reset || ! Hash::check($request->otp, $reset->token)) {
            return response()->json([
                'message' => 'Invalid OTP code.',
            ], 422);
        }

        if (Carbon::parse($reset->created_at)->addMinutes(15)->isPast()) {
            return response()->json([
                'message' => 'OTP has expired.',
            ], 422);
        }

        // Cache successful OTP verification for 15 minutes
        Cache::put('whatsapp_verified_'.$mobile, true, now()->addMinutes(15));
        Cache::put('whatsapp_verified_'.$request->mobile, true, now()->addMinutes(15));

        return response()->json([
            'message' => 'WhatsApp OTP verified successfully.',
        ]);
    }

    /**
     * Request a password reset OTP.
     */
    public function forgotPassword(Request $request)
    {
        $request->validate([
            'login' => 'nullable|string',
            'email' => 'nullable|string|email',
            'mobile' => 'nullable|string',
        ]);

        $login = $request->input('login', $request->input('email', $request->input('mobile')));
        if (! $login) {
            return response()->json(['message' => 'Email or mobile number is required.'], 422);
        }

        $isEmail = filter_var($login, FILTER_VALIDATE_EMAIL);
        $user = User::where($isEmail ? 'email' : 'mobile', $login)->first();

        if (! $user) {
            return response()->json([
                'message' => 'No user found with the provided credentials.',
            ], 404);
        }

        $otp = strval(rand(100000, 999999));
        $identifier = $isEmail ? $user->email : ('whatsapp_'.preg_replace('/[^0-9]/', '', $user->mobile));

        \DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $identifier],
            [
                'token' => Hash::make($otp),
                'created_at' => now(),
            ]
        );

        $whatsappSent = false;
        if (! $isEmail) {
            $whatsAppService = new WhatsAppService;
            $whatsappSent = $whatsAppService->sendOtp($user->mobile, $otp, 'password reset');
        }

        return response()->json([
            'message' => $isEmail ? 'OTP sent successfully to your email.' : 'OTP sent successfully to your WhatsApp.',
            'otp' => config('app.debug') ? $otp : null,
            'whatsapp_sent' => $whatsappSent,
        ]);
    }

    /**
     * Verify the password reset OTP.
     */
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'login' => 'nullable|string',
            'email' => 'nullable|string',
            'mobile' => 'nullable|string',
            'otp' => 'required|string|min:6|max:6',
        ]);

        $login = $request->input('login', $request->input('email', $request->input('mobile')));
        $isEmail = filter_var($login, FILTER_VALIDATE_EMAIL);
        $identifier = $isEmail ? $login : ('whatsapp_'.preg_replace('/[^0-9]/', '', $login));

        $reset = \DB::table('password_reset_tokens')->where('email', $identifier)->first();

        if (! $reset || ! Hash::check($request->otp, $reset->token)) {
            return response()->json([
                'message' => 'Invalid OTP code.',
            ], 422);
        }

        if (Carbon::parse($reset->created_at)->addMinutes(15)->isPast()) {
            return response()->json([
                'message' => 'OTP has expired.',
            ], 422);
        }

        return response()->json([
            'message' => 'OTP verified successfully.',
        ]);
    }

    /**
     * Reset the user password using OTP.
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'login' => 'nullable|string',
            'email' => 'nullable|string',
            'mobile' => 'nullable|string',
            'otp' => 'required|string|min:6|max:6',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $login = $request->input('login', $request->input('email', $request->input('mobile')));
        $isEmail = filter_var($login, FILTER_VALIDATE_EMAIL);

        $cleanMobile = preg_replace('/[^0-9]/', '', $login);
        if (strlen($cleanMobile) === 10) {
            $cleanMobile = '91'.$cleanMobile;
        }

        $identifier = $isEmail ? $login : ('whatsapp_'.$cleanMobile);

        $reset = \DB::table('password_reset_tokens')->where('email', $identifier)->first();

        if (! $reset || ! Hash::check($request->otp, $reset->token)) {
            return response()->json([
                'message' => 'Invalid OTP code.',
            ], 422);
        }

        if (Carbon::parse($reset->created_at)->addMinutes(15)->isPast()) {
            return response()->json([
                'message' => 'OTP has expired.',
            ], 422);
        }

        $user = User::where($isEmail ? 'email' : 'mobile', $login)
            ->orWhere('mobile', $cleanMobile)
            ->orWhere('mobile', substr($cleanMobile, 2))
            ->firstOrFail();

        $user->password = Hash::make($request->password);
        $user->save();

        \DB::table('password_reset_tokens')->where('email', $identifier)->delete();

        return response()->json([
            'message' => 'Password reset successfully.',
        ]);
    }

    /**
     * Update user profile details.
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'mobile' => 'required|string|max:15|unique:users,mobile,'.$user->id,
        ]);

        $user->update([
            'name' => $request->name,
            'email' => $request->email,
            'mobile' => $request->mobile,
        ]);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'roles' => $user->roles()->pluck('name'),
                'manageable_turf_ids' => $user->manageableTurfs()->pluck('turfs.id')->toArray(),
                'trial_ends_at' => $user->trial_ends_at?->toIso8601String(),
                'on_trial' => $user->onTrial(),
            ],
        ]);
    }

    /**
     * Change user password.
     */
    public function changePassword(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        if (! Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'message' => 'The current password does not match.',
            ], 422);
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        return response()->json([
            'message' => 'Password updated successfully.',
        ]);
    }

    /**
     * Delete user account.
     */
    public function deleteAccount(Request $request)
    {
        $user = $request->user();

        if ($user->isProtectedAccount()) {
            return response()->json([
                'message' => 'This master administrator account is protected and cannot be deleted.',
            ], 403);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'message' => 'Account deleted successfully.',
        ]);
    }

    /**
     * Search users by Name, Email, or Mobile (restricted to admins/managers).
     */
    public function searchUsers(Request $request)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['saas-admin', 'turf-admin', 'manager'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $query = $request->query('query', '');
        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $users = User::where(function ($q) use ($query) {
            $q->where('name', 'LIKE', "%{$query}%")
                ->orWhere('email', 'LIKE', "%{$query}%")
                ->orWhere('mobile', 'LIKE', "%{$query}%");
        })
            ->limit(15)
            ->get(['id', 'name', 'email', 'mobile']);

        return response()->json($users);
    }

    /**
     * Quick create user by Owner or Manager.
     */
    public function quickCreateUser(Request $request)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['saas-admin', 'turf-admin', 'manager'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|string|email|max:255',
            'mobile' => 'nullable|string|max:15',
        ]);

        $email = $request->input('email');
        $mobile = $request->input('mobile');

        if (! $email && ! $mobile) {
            return response()->json([
                'message' => 'Either email or mobile number is required.',
            ], 422);
        }

        if ($email && User::where('email', $email)->exists()) {
            return response()->json(['message' => 'A user with this email already exists.'], 422);
        }

        if ($mobile && User::where('mobile', $mobile)->exists()) {
            return response()->json(['message' => 'A user with this mobile number already exists.'], 422);
        }

        $newUser = User::create([
            'name' => $request->name,
            'email' => $email,
            'mobile' => $mobile,
            'password' => Hash::make(Str::random(16)),
            'is_quick_created' => true,
        ]);

        $newUser->assignRole('customer');

        return response()->json([
            'id' => $newUser->id,
            'name' => $newUser->name,
            'email' => $newUser->email,
            'mobile' => $newUser->mobile,
            'is_quick_created' => true,
        ], 201);
    }

    /**
     * Store device FCM token for logged in user.
     */
    public function storeDeviceToken(Request $request)
    {
        $request->validate([
            'device_token' => 'required|string',
            'device_type' => 'nullable|string|in:android,ios,web',
        ]);

        $user = auth()->user();
        $token = $request->input('device_token');

        // A physical device belongs to whoever is logged in on it now. Detach the
        // token from any previous user so they stop receiving this user's alerts
        // (and vice versa) on a shared phone.
        DeviceToken::where('device_token', $token)
            ->where('user_id', '!=', $user->id)
            ->delete();

        DeviceToken::updateOrCreate([
            'user_id' => $user->id,
            'device_token' => $token,
        ], [
            'device_type' => $request->input('device_type', 'android'),
        ]);

        return response()->json([
            'message' => 'Device token saved successfully.',
        ]);
    }

    /**
     * Delete device FCM token on logout.
     */
    public function destroyDeviceToken(Request $request)
    {
        $request->validate([
            'device_token' => 'required|string',
        ]);

        $user = auth()->user();

        DeviceToken::where('user_id', $user->id)
            ->where('device_token', $request->input('device_token'))
            ->delete();

        return response()->json([
            'message' => 'Device token deleted successfully.',
        ]);
    }

    /**
     * Update user promotional notification preferences (offers & match reminders).
     */
    public function updateNotificationPreferences(Request $request)
    {
        $validated = $request->validate([
            'promo_notifications_enabled' => 'required|boolean',
        ]);

        $user = $request->user();
        $user->update([
            'promo_notifications_enabled' => (bool) $validated['promo_notifications_enabled'],
        ]);

        return response()->json([
            'message' => 'Notification preferences updated.',
            'promo_notifications_enabled' => (bool) $user->promo_notifications_enabled,
        ]);
    }

    protected function findUserByMobile(string $rawMobile): ?User
    {
        $clean10 = WhatsAppService::normalizeTenDigit($rawMobile);
        if (strlen($clean10) < 10) {
            return User::where('mobile', $rawMobile)->first();
        }

        $tail = substr($clean10, -5);

        return User::where(function ($q) use ($rawMobile, $clean10, $tail) {
            $q->whereIn('mobile', [$rawMobile, $clean10, '0'.$clean10, '91'.$clean10, '+91'.$clean10])
                ->orWhere('mobile', 'like', '%'.$tail);
        })
            ->get()
            ->first(fn (User $u) => WhatsAppService::normalizeTenDigit((string) $u->mobile) === $clean10);
    }

    protected function assignRegistrationRoles(User $user, string $accountType = 'customer'): void
    {
        $customerRole = Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']);
        $roleIds = [$customerRole->id];

        if (in_array(strtolower(trim($accountType)), ['owner', 'turf_owner', 'partner', 'turf-admin'], true)) {
            $turfAdminRole = Role::firstOrCreate(['name' => 'turf-admin'], ['display_name' => 'Turf Admin']);
            $managerRole = Role::firstOrCreate(['name' => 'manager'], ['display_name' => 'Manager']);
            $roleIds[] = $turfAdminRole->id;
            $roleIds[] = $managerRole->id;
            $user->roles()->syncWithoutDetaching($roleIds);
            $user->startTurfOwnerTrial();
            CrmLeadSyncService::syncTurfOwner($user, null, 'Registered as Turf Partner via Mobile App');
        } else {
            $user->roles()->syncWithoutDetaching($roleIds);
        }
    }

    protected function formatAuthenticatedUser(User $user): array
    {
        $user->loadMissing('roles');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'roles' => $user->roles->pluck('name')->values()->all(),
            'manageable_turf_ids' => $user->manageableTurfs()->pluck('turfs.id')->toArray(),
            'trial_ends_at' => $user->trial_ends_at?->toIso8601String(),
            'on_trial' => $user->onTrial(),
            'partner_summary' => PartnerTurfOnboardingController::buildPartnerSummary($user),
        ];
    }
}
