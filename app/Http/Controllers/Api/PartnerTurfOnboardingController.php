<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\Location;
use App\Models\Role;
use App\Models\Slot;
use App\Models\SlotCategory;
use App\Models\Sport;
use App\Models\Turf;
use App\Models\TurfPhoto;
use App\Models\TurfSetting;
use App\Models\User;
use App\Notifications\TurfSubmittedForVerification;
use App\Services\CrmLeadSyncService;
use App\Services\TurfOnboardingProgress;
use App\Services\TurfPricingService;
use App\Support\IndianStates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

class PartnerTurfOnboardingController extends Controller
{
    public const SURFACE_TYPES = [
        'Synthetic',
        'Mat',
        'Natural',
        'Indoor',
        'Hard',
        'Other',
    ];

    /**
     * Build a compact partner onboarding summary for GET /api/user and login responses
     * so the Flutter app Homepage and Left Drawer render partner CTAs immediately.
     */
    public static function buildPartnerSummary(User $user): array
    {
        $roles = $user->roles()->pluck('name')->toArray();
        $isPartner = count(array_intersect($roles, ['turf-admin', 'manager', 'saas-admin', 'admin'])) > 0;

        if (! $isPartner) {
            return [
                'is_partner' => false,
                'turfs_count' => 0,
                'draft_count' => 0,
                'pending_count' => 0,
                'approved_count' => 0,
                'needs_onboarding' => false,
                'primary_turf' => null,
            ];
        }

        $turfs = $user->manageableTurfs()
            ->with(['location', 'photos', 'sports', 'slots', 'turfSetting'])
            ->orderByDesc('id')
            ->get();

        $draftCount = 0;
        $pendingCount = 0;
        $approvedCount = 0;
        $firstIncompleteCard = null;
        $latestCard = null;

        foreach ($turfs as $idx => $turf) {
            $status = (string) ($turf->status ?: 'Draft');
            if ($status === 'Approved') {
                $approvedCount++;
            } elseif ($status === 'Pending') {
                $pendingCount++;
            } else {
                $draftCount++;
            }

            $progress = TurfOnboardingProgress::evaluate($turf, $turf->location, $user);
            $card = [
                'id' => $turf->id,
                'name' => $turf->name,
                'status' => $status,
                'percentage' => $progress['percentage'],
                'required_completed' => $progress['required_completed'],
                'first_incomplete_step' => $progress['first_incomplete_step'],
                'qr_url' => $turf->qrUrl(),
                'is_booking_open' => (bool) $turf->is_booking_open,
            ];

            if ($idx === 0) {
                $latestCard = $card;
            }
            if (! $firstIncompleteCard && (in_array($status, ['Draft', 'Rejected'], true) || ! $progress['required_completed'])) {
                $firstIncompleteCard = $card;
            }
        }

        return [
            'is_partner' => true,
            'on_trial' => $user->onTrial(),
            'trial_days_left' => $user->trialDaysLeft(),
            'turfs_count' => $turfs->count(),
            'draft_count' => $draftCount,
            'pending_count' => $pendingCount,
            'approved_count' => $approvedCount,
            'needs_onboarding' => $turfs->isEmpty() || $firstIncompleteCard !== null,
            'primary_turf' => $firstIncompleteCard ?: $latestCard,
        ];
    }

    /**
     * Allow an authenticated app user to upgrade their account to a Turf Partner (`turf-admin` + `manager`)
     * with a 30-day 0% commission free trial and immediate CRM sync.
     */
    public function claimPartnerRole(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensurePartnerRolesAssigned($user);
        $user->startTurfOwnerTrial();

        CrmLeadSyncService::syncTurfOwner($user, null, 'Activated Turf Partner Role inside Mobile App');

        $user->load('roles');

        return response()->json([
            'message' => 'Turf Partner account activated! Your 30-day free trial is now live.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'roles' => $user->roles->pluck('name')->values()->all(),
                'manageable_turf_ids' => $user->manageableTurfs()->pluck('turfs.id')->toArray(),
                'trial_ends_at' => $user->trial_ends_at?->toIso8601String(),
                'on_trial' => $user->onTrial(),
                'partner_summary' => self::buildPartnerSummary($user),
            ],
        ]);
    }

    /**
     * Return catalog options (sports, facilities, equipments, Indian states, surface types)
     * plus all manageable turfs with onboarding progress for the logged-in partner.
     */
    public function catalog(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensurePartnerAccess($user);

        $this->ensureDefaultSportsExist();

        $sports = Sport::where('is_active', true)->orderBy('name')->get(['id', 'name', 'icon']);
        $facilities = Facility::where('is_active', true)->orderBy('name')->get(['id', 'name', 'icon']);
        $equipments = Equipment::where('is_active', true)->orderBy('name')->get(['id', 'name', 'icon']);

        $states = [];
        foreach (IndianStates::ALL as $code => $name) {
            $states[] = ['code' => (string) $code, 'name' => $name];
        }

        $turfs = $user->manageableTurfs()
            ->with(['location', 'photos', 'sports', 'facilities', 'turfEquipments', 'slots', 'turfSetting'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Turf $t) => $this->formatTurfPayload($t, $user))
            ->values();

        return response()->json([
            'surface_types' => self::SURFACE_TYPES,
            'sports' => $sports,
            'facilities' => $facilities,
            'equipments' => $equipments,
            'states' => $states,
            'owner_payout' => [
                'payout_method' => $user->payout_method ?: 'upi',
                'upi_id' => (string) ($user->upi_id ?? ''),
                'bank_account_name' => (string) ($user->bank_account_name ?: $user->name),
                'bank_account_number' => (string) ($user->bank_account_number ?? ''),
                'bank_ifsc' => (string) ($user->bank_ifsc ?? ''),
            ],
            'partner_summary' => self::buildPartnerSummary($user),
            'turfs' => $turfs,
        ]);
    }

    /**
     * Fetch a single manageable turf's full onboarding state.
     */
    public function show(Request $request, Turf $turf): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTurf($user, $turf);

        $turf->load(['location', 'photos', 'sports', 'facilities', 'turfEquipments', 'slots', 'turfSetting']);

        return response()->json([
            'turf' => $this->formatTurfPayload($turf, $user),
            'partner_summary' => self::buildPartnerSummary($user),
        ]);
    }

    /**
     * Save or update a step (or multiple steps) of the mobile Turf Onboarding Wizard.
     * Supports `section`: `venue` (Step 1 & 2), `schedule_pricing` (Step 4), `payout_rules` (Step 5), or `all`.
     */
    public function saveStep(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensurePartnerRolesAssigned($user);
        $user->startTurfOwnerTrial();

        $section = (string) $request->input('section', 'venue');
        $turfId = $request->input('turf_id') ? (int) $request->input('turf_id') : null;
        $turf = null;

        if ($turfId) {
            $turf = Turf::with(['location', 'turfSetting'])->findOrFail($turfId);
            $this->authorizeTurf($user, $turf);
        }

        if (in_array($section, ['venue', 'all'], true)) {
            $validated = $request->validate([
                'turf_name' => 'required|string|max:150',
                'location_name' => 'nullable|string|max:150',
                'surface_type' => 'required|string|in:'.implode(',', self::SURFACE_TYPES),
                'area' => 'nullable|string|max:100',
                'description' => 'nullable|string|max:1000',
                'address' => 'required|string|max:500',
                'city' => 'nullable|string|max:100',
                'state_code' => 'required|string|size:2',
                'pincode' => 'nullable|string|max:10',
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
                'contact_number' => 'nullable|string|max:30',
                'sport_ids' => 'required|array|min:1',
                'sport_ids.*' => 'integer|exists:sports,id',
                'facility_ids' => 'nullable|array',
                'facility_ids.*' => 'integer|exists:facilities,id',
                'equipment_ids' => 'nullable|array',
                'equipment_ids.*' => 'integer|exists:equipments,id',
            ], [
                'turf_name.required' => 'Please enter your turf or venue name.',
                'address.required' => 'Please enter the street address of your turf.',
                'state_code.required' => 'Please select your state.',
                'latitude.required' => 'Please pick your turf location on the map or tap Use Current GPS.',
                'sport_ids.required' => 'Please select at least one sport played at your turf.',
                'sport_ids.min' => 'Please select at least one sport played at your turf.',
            ]);

            $stateCode = str_pad((string) $validated['state_code'], 2, '0', STR_PAD_LEFT);
            if (! IndianStates::isValid($stateCode)) {
                return response()->json(['message' => 'Invalid Indian state selected.'], 422);
            }
            $stateName = IndianStates::name($stateCode) ?? 'Maharashtra';
            $city = trim((string) ($validated['city'] ?? ''));
            $turfName = trim((string) $validated['turf_name']);
            $locName = trim((string) ($validated['location_name'] ?? '')) ?: ($city !== '' ? "{$turfName} ({$city})" : $turfName);

            $turf = DB::transaction(function () use ($user, $turf, $validated, $locName, $turfName, $city, $stateCode, $stateName) {
                $ownerId = $user->getOwnerId();

                if ($turf && $turf->location) {
                    $turf->location->update([
                        'name' => $locName,
                        'address' => trim((string) $validated['address']),
                        'latitude' => (float) $validated['latitude'],
                        'longitude' => (float) $validated['longitude'],
                        'contact_number' => ! empty($validated['contact_number']) ? trim((string) $validated['contact_number']) : $user->mobile,
                        'email' => $turf->location->email ?: $user->email,
                    ]);
                    $location = $turf->location;
                } else {
                    $location = Location::create([
                        'user_id' => $ownerId,
                        'name' => $locName,
                        'address' => trim((string) $validated['address']),
                        'latitude' => (float) $validated['latitude'],
                        'longitude' => (float) $validated['longitude'],
                        'contact_number' => ! empty($validated['contact_number']) ? trim((string) $validated['contact_number']) : $user->mobile,
                        'email' => $user->email,
                    ]);
                }

                if ($turf) {
                    $turf->update([
                        'location_id' => $location->id,
                        'name' => $turfName,
                        'type' => $validated['surface_type'],
                        'area' => ! empty($validated['area']) ? trim((string) $validated['area']) : null,
                        'description' => ! empty($validated['description']) ? trim((string) $validated['description']) : $turf->description,
                    ]);
                } else {
                    $turf = Turf::create([
                        'location_id' => $location->id,
                        'name' => $turfName,
                        'type' => $validated['surface_type'],
                        'area' => ! empty($validated['area']) ? trim((string) $validated['area']) : null,
                        'description' => ! empty($validated['description']) ? trim((string) $validated['description']) : null,
                        'is_active' => true,
                        'status' => 'Draft',
                        'onboarded_by' => $user->id,
                        'is_online_payment_active' => true,
                        'is_pay_at_location_active' => true,
                        'is_booking_open' => true,
                        'booking_open_days' => 30,
                        'is_manager_booking_active' => true,
                    ]);
                }

                $turf->sports()->sync(array_map('intval', $validated['sport_ids']));
                if (array_key_exists('facility_ids', $validated)) {
                    $turf->facilities()->sync(array_map('intval', $validated['facility_ids'] ?? []));
                }
                if (array_key_exists('equipment_ids', $validated)) {
                    $turf->turfEquipments()->sync(array_map('intval', $validated['equipment_ids'] ?? []));
                }

                $setting = TurfSetting::firstOrCreate(
                    ['turf_id' => $turf->id],
                    [
                        'company_name' => $turfName,
                        'company_email' => $user->email,
                        'company_phone' => ! empty($validated['contact_number']) ? trim((string) $validated['contact_number']) : $user->mobile,
                        'country' => 'India',
                        'is_gst_billing_active' => false,
                        'gst_pricing_type' => 'included',
                        'gst_percentage' => 18.00,
                    ]
                );

                $settingUpdates = [
                    'company_name' => $setting->company_name ?: $turfName,
                    'address' => trim((string) $validated['address']),
                    'city' => $city !== '' ? $city : ($setting->city ?: ''),
                    'pincode' => ! empty($validated['pincode']) ? trim((string) $validated['pincode']) : $setting->pincode,
                ];
                if (empty($setting->gst_number)) {
                    $settingUpdates['state'] = $stateName;
                    $settingUpdates['state_code'] = $stateCode;
                }
                $setting->update($settingUpdates);

                return $turf;
            });
        }

        if (! $turf) {
            return response()->json(['message' => 'Create venue details in Step 1 first.'], 422);
        }

        if (in_array($section, ['schedule_pricing', 'all'], true)) {
            $validated = $request->validate([
                'open_from' => ['required', 'string', 'regex:/^\d{2}:\d{2}$/'],
                'open_to' => ['required', 'string', 'regex:/^\d{2}:\d{2}$/'],
                'pricing_mode' => 'required|string|in:flat,weekday_weekend',
                'weekday_rate' => 'required|numeric|min:50|max:100000',
                'weekend_rate' => 'nullable|numeric|min:50|max:100000',
            ], [
                'weekday_rate.required' => 'Please enter your hourly slot price (₹).',
                'weekday_rate.min' => 'Hourly rate must be at least ₹50.',
            ]);

            $openFrom = (string) $validated['open_from'];
            $openTo = (string) $validated['open_to'];
            $weekdayRate = (float) $validated['weekday_rate'];
            $weekendRate = $validated['pricing_mode'] === 'weekday_weekend' && ! empty($validated['weekend_rate'])
                ? (float) $validated['weekend_rate']
                : $weekdayRate;

            $matchingSlots = $this->resolveSlotsForWindow($openFrom, $openTo);
            $allSlots = Slot::where('is_active', true)->get();
            $matchedIds = $matchingSlots->pluck('id')->all();

            $syncPivot = [];
            foreach ($allSlots as $slot) {
                $syncPivot[$slot->id] = ['is_active' => in_array($slot->id, $matchedIds, true)];
            }
            $turf->slots()->sync($syncPivot);

            if (abs($weekdayRate - $weekendRate) < 0.01) {
                TurfPricingService::applyPricingToTurf(
                    $turf,
                    'yes',
                    'yes',
                    $weekdayRate,
                    [['from' => '00:00', 'to' => '23:59', 'rate' => $weekdayRate]],
                    []
                );
            } else {
                TurfPricingService::applyPricingToTurf(
                    $turf,
                    'no',
                    'yes',
                    '',
                    [],
                    [
                        [
                            'days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
                            'sameRateThroughoutDay' => 'yes',
                            'flatRate' => $weekdayRate,
                            'timeRanges' => [['from' => '00:00', 'to' => '23:59', 'rate' => $weekdayRate]],
                        ],
                        [
                            'days' => ['sat', 'sun'],
                            'sameRateThroughoutDay' => 'yes',
                            'flatRate' => $weekendRate,
                            'timeRanges' => [['from' => '00:00', 'to' => '23:59', 'rate' => $weekendRate]],
                        ],
                    ]
                );
            }
        }

        if (in_array($section, ['payout_rules', 'all'], true)) {
            $validated = $request->validate([
                'is_online_payment_active' => 'nullable|boolean',
                'is_pay_at_location_active' => 'nullable|boolean',
                'is_booking_open' => 'nullable|boolean',
                'booking_open_days' => 'nullable|integer|min:1|max:365',
                'is_gst_billing_active' => 'nullable|boolean',
                'gst_pricing_type' => 'nullable|string|in:included,excluded',
                'gst_number' => 'nullable|string|max:20',
                'payout_method' => 'nullable|string|in:skip,upi,bank',
                'upi_id' => 'nullable|string|max:120',
                'bank_account_name' => 'nullable|string|max:150',
                'bank_account_number' => 'nullable|string|max:30',
                'bank_ifsc' => 'nullable|string|max:20',
            ]);

            $onlineActive = array_key_exists('is_online_payment_active', $validated)
                ? (bool) $validated['is_online_payment_active']
                : (bool) $turf->is_online_payment_active;
            $payAtVenueActive = array_key_exists('is_pay_at_location_active', $validated)
                ? (bool) $validated['is_pay_at_location_active']
                : (bool) $turf->is_pay_at_location_active;

            if (! $onlineActive && ! $payAtVenueActive) {
                $onlineActive = true;
            }

            $turf->update([
                'is_online_payment_active' => $onlineActive,
                'is_pay_at_location_active' => $payAtVenueActive,
                'is_booking_open' => array_key_exists('is_booking_open', $validated)
                    ? (bool) $validated['is_booking_open']
                    : (bool) $turf->is_booking_open,
                'booking_open_days' => ! empty($validated['booking_open_days'])
                    ? (int) $validated['booking_open_days']
                    : ($turf->booking_open_days ?: 30),
            ]);

            $setting = TurfSetting::firstOrCreate(
                ['turf_id' => $turf->id],
                ['country' => 'India', 'state_code' => '27', 'state' => 'Maharashtra', 'gst_percentage' => 18.00]
            );

            $gstActive = (bool) ($validated['is_gst_billing_active'] ?? $setting->is_gst_billing_active);
            $gstUpdates = [
                'is_gst_billing_active' => $gstActive,
                'gst_pricing_type' => $validated['gst_pricing_type'] ?? ($setting->gst_pricing_type ?: 'included'),
            ];

            if ($gstActive && ! empty($validated['gst_number'])) {
                $gstin = strtoupper(trim((string) $validated['gst_number']));
                if (! preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
                    return response()->json(['message' => 'Please enter a valid 15-character GSTIN (or turn off GST Billing).'], 422);
                }
                $prefix = substr($gstin, 0, 2);
                if (IndianStates::isValid($prefix)) {
                    $gstUpdates['state_code'] = $prefix;
                    $gstUpdates['state'] = IndianStates::name($prefix);
                }
                $gstUpdates['gst_number'] = $gstin;
            } elseif (! $gstActive) {
                $gstUpdates['gst_number'] = null;
            }
            $setting->update($gstUpdates);

            $payoutMethod = (string) ($validated['payout_method'] ?? 'skip');
            $owner = $turf->owner() ?? $user;
            if ($payoutMethod === 'upi' && ! empty($validated['upi_id'])) {
                $upi = strtolower(trim((string) $validated['upi_id']));
                if (! preg_match('/^[a-zA-Z0-9.\-_]{2,120}@[a-zA-Z0-9]{2,64}$/', $upi)) {
                    return response()->json(['message' => 'Please enter a valid UPI ID (e.g. name@okicici).'], 422);
                }
                $owner->update([
                    'payout_method' => 'upi',
                    'upi_id' => $upi,
                    'razorpay_fund_account_id' => null,
                ]);
            } elseif ($payoutMethod === 'bank' && ! empty($validated['bank_account_number']) && ! empty($validated['bank_ifsc'])) {
                $accNo = preg_replace('/\s+/', '', (string) $validated['bank_account_number']);
                $ifsc = strtoupper(preg_replace('/\s+/', '', (string) $validated['bank_ifsc']));
                if (! preg_match('/^\d{8,20}$/', $accNo) || ! preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
                    return response()->json(['message' => 'Please enter a valid Bank Account Number (8–20 digits) and 11-character IFSC code.'], 422);
                }
                $owner->update([
                    'payout_method' => 'bank',
                    'bank_account_name' => trim((string) ($validated['bank_account_name'] ?? $owner->name)),
                    'bank_account_number' => $accNo,
                    'bank_ifsc' => $ifsc,
                    'razorpay_fund_account_id' => null,
                ]);
            }
        }

        $turf->refresh()->load(['location', 'photos', 'sports', 'facilities', 'turfEquipments', 'slots', 'turfSetting']);

        CrmLeadSyncService::syncTurfOwner($user, $turf, "Saved Turf Setup Progress in Mobile App ({$section})");

        return response()->json([
            'message' => 'Turf details saved successfully.',
            'turf' => $this->formatTurfPayload($turf, $user),
            'partner_summary' => self::buildPartnerSummary($user),
        ]);
    }

    /**
     * Upload one or more turf photos (accepts up to 10 MB per image).
     */
    public function uploadPhotos(Request $request, Turf $turf): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTurf($user, $turf);

        $files = [];
        if ($request->hasFile('photos')) {
            $request->validate([
                'photos' => 'required|array|min:1|max:10',
                'photos.*' => 'required|image|max:10240',
            ]);
            $files = $request->file('photos');
        } elseif ($request->hasFile('photo')) {
            $request->validate([
                'photo' => 'required|image|max:10240',
            ]);
            $files = [$request->file('photo')];
        } else {
            return response()->json(['message' => 'Please select at least one photo to upload.'], 422);
        }

        $existingCount = $turf->photos()->count();
        $maxOrder = (int) $turf->photos()->max('sort_order');
        $uploaded = 0;

        foreach ($files as $file) {
            if ($existingCount >= 10) {
                break;
            }
            $path = $file->store('turf_photos', 'public');
            $maxOrder++;
            $existingCount++;
            $uploaded++;

            TurfPhoto::create([
                'turf_id' => $turf->id,
                'photo' => $path,
                'is_active' => true,
                'sort_order' => $maxOrder,
            ]);
        }

        $turf->refresh()->load(['location', 'photos', 'sports', 'facilities', 'turfEquipments', 'slots', 'turfSetting']);

        return response()->json([
            'message' => "{$uploaded} photo(s) uploaded successfully.",
            'turf' => $this->formatTurfPayload($turf, $user),
            'partner_summary' => self::buildPartnerSummary($user),
        ]);
    }

    public function deletePhoto(Request $request, Turf $turf, TurfPhoto $photo): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTurf($user, $turf);

        if ((int) $photo->turf_id !== (int) $turf->id) {
            abort(404);
        }

        if (! empty($photo->photo) && Storage::disk('public')->exists($photo->photo)) {
            Storage::disk('public')->delete($photo->photo);
        }
        $photo->delete();

        $turf->refresh()->load(['location', 'photos', 'sports', 'facilities', 'turfEquipments', 'slots', 'turfSetting']);

        return response()->json([
            'message' => 'Photo removed.',
            'turf' => $this->formatTurfPayload($turf, $user),
            'partner_summary' => self::buildPartnerSummary($user),
        ]);
    }

    public function setCoverPhoto(Request $request, Turf $turf, TurfPhoto $photo): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTurf($user, $turf);

        if ((int) $photo->turf_id !== (int) $turf->id) {
            abort(404);
        }

        $all = $turf->photos()->get();
        $photo->update(['sort_order' => 0, 'is_active' => true]);
        $ord = 1;
        foreach ($all as $p) {
            if ($p->id !== $photo->id) {
                $p->update(['sort_order' => $ord++]);
            }
        }

        $turf->refresh()->load(['location', 'photos', 'sports', 'facilities', 'turfEquipments', 'slots', 'turfSetting']);

        return response()->json([
            'message' => 'Cover photo updated.',
            'turf' => $this->formatTurfPayload($turf, $user),
        ]);
    }

    public function toggleBooking(Request $request, Turf $turf): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTurf($user, $turf);

        $turf->update(['is_booking_open' => ! (bool) $turf->is_booking_open]);
        $turf->refresh()->load(['location', 'photos', 'sports', 'facilities', 'turfEquipments', 'slots', 'turfSetting']);

        return response()->json([
            'message' => $turf->is_booking_open ? 'Online bookings are now OPEN.' : 'Online bookings are now PAUSED.',
            'turf' => $this->formatTurfPayload($turf, $user),
            'partner_summary' => self::buildPartnerSummary($user),
        ]);
    }

    /**
     * Validate all required checks and submit the turf for verification.
     */
    public function submitForVerification(Request $request, Turf $turf): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTurf($user, $turf);

        $turf->load(['location', 'photos', 'sports', 'slots', 'turfSetting']);
        $progress = TurfOnboardingProgress::evaluate($turf, $turf->location, $user);

        if (! $progress['required_completed']) {
            $missing = collect($progress['steps'])
                ->filter(fn ($s) => $s['required'] && ! $s['completed'] && $s['key'] !== 'review')
                ->pluck('title')
                ->implode(', ');

            return response()->json([
                'message' => "Please complete required setup items before submitting: {$missing}.",
                'first_incomplete_step' => $progress['first_incomplete_step'],
                'progress' => $progress,
            ], 422);
        }

        if (in_array($turf->status, ['Draft', 'Rejected', ''], true) || $turf->status === null) {
            $turf->update([
                'status' => 'Pending',
                'submitted_at' => now(),
                'onboarded_by' => $turf->onboarded_by ?: $user->id,
            ]);

            try {
                $admins = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['saas-admin', 'marketing']))->get();
                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new TurfSubmittedForVerification($turf));
                }
            } catch (\Throwable $e) {
                Log::warning('Failed notifying admins on mobile app turf submission: '.$e->getMessage());
            }
        }

        $turf->refresh()->load(['location', 'photos', 'sports', 'facilities', 'turfEquipments', 'slots', 'turfSetting']);
        CrmLeadSyncService::syncTurfOwner($user, $turf, 'Completed Turf Onboarding via Mobile App — Submitted for Verification');

        return response()->json([
            'message' => "Congratulations! {$turf->name} has been submitted for verification.",
            'turf' => $this->formatTurfPayload($turf, $user),
            'partner_summary' => self::buildPartnerSummary($user),
        ]);
    }

    protected function formatTurfPayload(Turf $turf, User $user): array
    {
        $progress = TurfOnboardingProgress::evaluate($turf, $turf->location, $user);
        $activeSlots = $turf->slots->filter(fn ($s) => (bool) ($s->pivot->is_active ?? false))->sortBy('from_time')->values();

        $openFrom = '06:00';
        $openTo = '23:00';
        $weekdayRate = null;
        $weekendRate = null;
        $pricingMode = 'flat';

        if ($activeSlots->isNotEmpty()) {
            $openFrom = substr((string) $activeSlots->first()->from_time, 0, 5);
            $lastTo = substr((string) $activeSlots->last()->to_time, 0, 5);
            $openTo = $lastTo === '23:59' ? '23:59' : $lastTo;

            $firstPivot = $activeSlots->first()->pivot;
            if ($firstPivot && $firstPivot->mon !== null && (float) $firstPivot->mon > 0) {
                $weekdayRate = (float) $firstPivot->mon;
                $weekendRate = $firstPivot->sat !== null && (float) $firstPivot->sat > 0
                    ? (float) $firstPivot->sat
                    : $weekdayRate;
                if (abs($weekdayRate - $weekendRate) >= 0.01) {
                    $pricingMode = 'weekday_weekend';
                }
            }
        }

        $wiz = is_array($turf->pricing_wizard_data) ? $turf->pricing_wizard_data : [];
        if (($wiz['sameRateThroughoutWeek'] ?? '') === 'yes' && ! empty($wiz['flatRateAll'])) {
            $weekdayRate = (float) $wiz['flatRateAll'];
            $weekendRate = $weekdayRate;
            $pricingMode = 'flat';
        } elseif (! empty($wiz['dayGroups']) && count($wiz['dayGroups']) >= 2) {
            if (! empty($wiz['dayGroups'][0]['flatRate'])) {
                $weekdayRate = (float) $wiz['dayGroups'][0]['flatRate'];
            }
            if (! empty($wiz['dayGroups'][1]['flatRate'])) {
                $weekendRate = (float) $wiz['dayGroups'][1]['flatRate'];
                $pricingMode = abs(($weekdayRate ?? 0) - $weekendRate) >= 0.01 ? 'weekday_weekend' : 'flat';
            }
        }

        $setting = $turf->turfSetting;
        $loc = $turf->location;

        return [
            'id' => $turf->id,
            'name' => (string) $turf->name,
            'type' => (string) ($turf->type ?: 'Synthetic'),
            'area' => (string) ($turf->area ?? ''),
            'description' => (string) ($turf->description ?? ''),
            'status' => (string) ($turf->status ?: 'Draft'),
            'is_active' => (bool) $turf->is_active,
            'is_booking_open' => (bool) $turf->is_booking_open,
            'is_online_payment_active' => (bool) $turf->is_online_payment_active,
            'is_pay_at_location_active' => (bool) $turf->is_pay_at_location_active,
            'booking_open_days' => (int) ($turf->booking_open_days ?: 30),
            'qr_code' => $turf->ensureQrCode(),
            'qr_url' => $turf->qrUrl(),
            'location' => [
                'id' => $loc?->id,
                'name' => (string) ($loc?->name ?? ''),
                'address' => (string) ($loc?->address ?? ''),
                'latitude' => $loc?->latitude,
                'longitude' => $loc?->longitude,
                'contact_number' => (string) ($loc?->contact_number ?? $user->mobile ?? ''),
            ],
            'taxation' => [
                'city' => (string) ($setting?->city ?? ''),
                'state' => (string) ($setting?->state ?? 'Maharashtra'),
                'state_code' => (string) ($setting?->state_code ?: '27'),
                'pincode' => (string) ($setting?->pincode ?? ''),
                'is_gst_billing_active' => (bool) ($setting?->is_gst_billing_active ?? false),
                'gst_pricing_type' => (string) ($setting?->gst_pricing_type ?: 'included'),
                'gst_number' => (string) ($setting?->gst_number ?? ''),
            ],
            'sport_ids' => $turf->sports->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'facility_ids' => $turf->facilities->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'equipment_ids' => $turf->turfEquipments->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'photos' => $turf->photos->map(fn (TurfPhoto $p) => [
                'id' => $p->id,
                'url' => Storage::disk('public')->url($p->photo),
                'is_active' => (bool) $p->is_active,
                'sort_order' => (int) $p->sort_order,
            ])->values()->all(),
            'schedule_pricing' => [
                'active_slots_count' => $activeSlots->count(),
                'open_from' => $openFrom,
                'open_to' => $openTo,
                'pricing_mode' => $pricingMode,
                'weekday_rate' => $weekdayRate,
                'weekend_rate' => $weekendRate,
            ],
            'progress' => [
                'percentage' => $progress['percentage'],
                'completed_count' => $progress['completed_count'],
                'total_visible_steps' => $progress['total_visible_steps'],
                'required_completed' => $progress['required_completed'],
                'first_incomplete_step' => $progress['first_incomplete_step'],
                'steps' => array_values($progress['steps']),
            ],
        ];
    }

    protected function resolveSlotsForWindow(string $from, string $to)
    {
        if (Slot::where('is_active', true)->count() === 0) {
            $cat = SlotCategory::firstOrCreate(['name' => 'Standard'], ['is_active' => true]);
            for ($h = 0; $h < 24; $h++) {
                $start = sprintf('%02d:00:00', $h);
                $end = $h === 23 ? '23:59:00' : sprintf('%02d:00:00', $h + 1);
                Slot::create([
                    'slot_category_id' => $cat->id,
                    'from_time' => $start,
                    'to_time' => $end,
                    'duration' => 60,
                    'is_active' => true,
                ]);
            }
        }

        $allSlots = Slot::where('is_active', true)->orderBy('from_time')->get();
        $matched = $allSlots->filter(fn (Slot $s) => TurfPricingService::slotMatchesRange((string) $s->from_time, (string) $s->to_time, $from, $to));

        return $matched->isNotEmpty() ? $matched : $allSlots;
    }

    protected function ensureDefaultSportsExist(): void
    {
        if (Sport::where('is_active', true)->count() === 0) {
            foreach (['Box Cricket', 'Football', 'Pickleball', 'Badminton'] as $name) {
                Sport::firstOrCreate(['name' => $name], ['is_active' => true]);
            }
        }
    }

    protected function ensurePartnerRolesAssigned(User $user): void
    {
        $turfAdmin = Role::firstOrCreate(['name' => 'turf-admin'], ['display_name' => 'Turf Admin']);
        $manager = Role::firstOrCreate(['name' => 'manager'], ['display_name' => 'Manager']);
        $customer = Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']);

        $user->roles()->syncWithoutDetaching([$customer->id, $turfAdmin->id, $manager->id]);
    }

    protected function ensurePartnerAccess(User $user): void
    {
        if (! $user->hasAnyRole(['turf-admin', 'manager', 'saas-admin', 'admin'])) {
            abort(403, 'Turf Partner role is required.');
        }
    }

    protected function authorizeTurf(User $user, Turf $turf): void
    {
        if ($user->hasRole('saas-admin')) {
            return;
        }

        $canManage = $user->manageableTurfs()->where('turfs.id', $turf->id)->exists();
        if (! $canManage) {
            abort(403, 'You do not have permission to manage this turf.');
        }
    }
}
