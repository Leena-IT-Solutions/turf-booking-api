<?php

namespace App\Services;

use App\Models\ContactMessage;
use App\Models\Turf;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CrmLeadSyncService
{
    /**
     * Push a lead payload to crm.infoleena.com (/api/webhooks/lead-intake).
     * Never throws or blocks user flows if CRM is unreachable.
     */
    public static function push(array $payload): bool
    {
        $url = config('services.crm.intake_url') ?: env('CRM_INTAKE_URL', 'https://crm.infoleena.com/api/webhooks/lead-intake');
        $key = config('services.crm.intake_key') ?: env('CRM_INTAKE_KEY', 'lits_crm_intake_2026');

        if (empty($url) || empty($payload['mobile'])) {
            return false;
        }

        try {
            $response = Http::withHeaders([
                'X-CRM-Webhook-Key' => (string) $key,
                'Accept' => 'application/json',
            ])
                ->timeout(5)
                ->post($url, $payload);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('CRM Lead Sync failed: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Sync a Contact Us inquiry from turf.infoleena.com into CRM.
     */
    public static function syncContactInquiry(ContactMessage $msg): bool
    {
        $isOwner = $msg->user_type === 'owner';

        return self::push([
            'name' => $msg->name,
            'mobile' => $msg->contact_no,
            'email' => $msg->email,
            'source' => 'TurfBooking Contact Form',
            'category' => $isOwner ? 'Turf Booking' : 'Turf Booking — Player',
            'notes' => sprintf(
                "Type: %s | Reason: %s | Subject: %s\nMessage: %s",
                ucfirst((string) $msg->user_type),
                (string) $msg->reason,
                (string) $msg->subject,
                (string) $msg->message
            ),
        ]);
    }

    /**
     * Sync a new Turf Owner or Turf Onboarding submission into CRM.
     */
    public static function syncTurfOwner(User $owner, ?Turf $turf = null, string $stage = 'Registered as Turf Owner'): bool
    {
        if (empty($owner->mobile)) {
            return false;
        }

        $turf?->loadMissing(['location', 'turfSetting']);

        return self::push([
            'name' => $owner->name,
            'mobile' => $owner->mobile,
            'email' => $owner->email,
            'company' => $turf?->name,
            'city' => $turf?->turfSetting?->city ?? $turf?->location?->name,
            'state' => $turf?->turfSetting?->state,
            'source' => 'TurfBooking Platform',
            'category' => 'Turf Booking',
            'notes' => $turf
                ? "{$stage}: {$turf->name} ({$turf->location?->address})"
                : $stage,
        ]);
    }
}
