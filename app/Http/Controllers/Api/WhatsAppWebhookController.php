<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SaasSetting;
use App\Models\WhatsappOnboardingSession;
use App\Services\WhatsAppService;
use App\Services\WhatsAppTurfOnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    /**
     * Handle Meta WhatsApp Webhook Verification (GET) and Inbound Events (POST /api/whatsapp/webhook).
     */
    public function handle(Request $request)
    {
        if ($request->isMethod('get')) {
            $settingToken = trim((string) (SaasSetting::first()?->whatsapp_verify_token ?? ''));
            $validTokens = array_filter([
                $settingToken,
                'turf_booking_whatsapp_verify_token',
                'crm_meta_verify_2026',
            ]);

            $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
            $token = (string) ($request->query('hub_verify_token') ?? $request->query('hub.verify_token'));
            $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

            if ($mode === 'subscribe' && in_array($token, $validTokens, true)) {
                \Illuminate\Support\Facades\Cache::forever('whatsapp_last_webhook_verified_at', now()->timezone('Asia/Kolkata')->format('d M, h:i:s A'));
                Log::info('WhatsApp Webhook verified successfully.');

                return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
            }

            Log::warning('WhatsApp Webhook verification failed.', ['request' => $request->all()]);

            return response()->json(['message' => 'Forbidden'], 403);
        }

        if ($request->isMethod('post')) {
            $data = $request->all();
            \Illuminate\Support\Facades\Cache::forever('whatsapp_last_webhook_hit_at', now()->timezone('Asia/Kolkata')->format('d M, h:i:s A'));
            Log::info('WhatsApp Webhook Event Received:', $data);

            // Also support Meta Dashboard "Test" button payload ({ field: 'messages', value: { messages: [...] } })
            if (($data['field'] ?? '') === 'messages' && isset($data['value']) && empty($data['entry'])) {
                $data = ['entry' => [['changes' => [$data]]]];
            }

            $processed = app(WhatsAppTurfOnboardingService::class)->handleWebhookPayload($data);

            return response()->json([
                'status' => 'success',
                'processed' => $processed,
            ], 200);
        }

        return response()->json(['message' => 'Method not allowed'], 405);
    }

    /**
     * Authenticated internal webhook bridge called by crm.infoleena.com when a Turf Owner replies on WhatsApp.
     */
    public function handleCrmBridge(Request $request): JsonResponse
    {
        if (! $this->verifyBridgeKey($request)) {
            return response()->json(['message' => 'Invalid bridge key'], 401);
        }

        $this->hydrateWhatsAppCredentialsIfBlank($request);

        $mediaToken = $request->input('whatsapp_access_token') ?: null;
        $onlyIfActiveOrTrigger = (bool) $request->boolean('only_if_active_or_trigger', false);
        $payload = (array) ($request->input('payload') ?: $request->all());

        $processed = app(WhatsAppTurfOnboardingService::class)->handleWebhookPayload($payload, $mediaToken, $onlyIfActiveOrTrigger);

        return response()->json([
            'status' => 'PROCESSED',
            'processed' => $processed,
        ]);
    }

    /**
     * Authenticated endpoint allowing crm.infoleena.com (or admin tools) to trigger a WhatsApp Turf Onboarding invite.
     */
    public function inviteFromCrm(Request $request): JsonResponse
    {
        if (! $this->verifyBridgeKey($request)) {
            return response()->json(['message' => 'Invalid bridge key'], 401);
        }

        $this->hydrateWhatsAppCredentialsIfBlank($request);

        $mobile = (string) ($request->input('mobile') ?? $request->input('phone') ?? '');
        $name = $request->input('name');
        $language = $request->input('language');
        $useTemplate = (bool) $request->boolean('use_template_first', false);
        $templateName = $request->input('template_name');

        $result = app(WhatsAppTurfOnboardingService::class)->startOrInvite(
            $mobile,
            $name ? (string) $name : null,
            $language ? (string) $language : null,
            $useTemplate,
            $templateName ? (string) $templateName : null
        );

        return response()->json($result, ! empty($result['ok']) ? 200 : 422);
    }

    /**
     * Check active/completed WhatsApp onboarding session status for a mobile number.
     */
    public function sessionStatus(Request $request, string $mobile): JsonResponse
    {
        if (! $this->verifyBridgeKey($request)) {
            return response()->json(['message' => 'Invalid bridge key'], 401);
        }

        $clean = WhatsAppService::normalizeTenDigit($mobile);
        $session = WhatsappOnboardingSession::where('mobile', $clean)->latest('id')->first();

        return response()->json([
            'has_session' => $session !== null,
            'status' => $session?->status,
            'step' => $session?->step,
            'language' => $session?->language,
            'turf_id' => $session?->turf_id,
        ]);
    }

    protected function verifyBridgeKey(Request $request): bool
    {
        $expected = config('services.crm.intake_key') ?: env('CRM_INTAKE_KEY', 'lits_crm_intake_2026');
        $provided = $request->header('X-CRM-Webhook-Key') ?: $request->input('webhook_key');

        return $expected && $provided && hash_equals((string) $expected, (string) $provided);
    }

    /**
     * If CRM already has Meta WhatsApp Cloud API credentials configured and TurfBooking's SaasSetting is still empty,
     * sync them securely over the authenticated CRM bridge so both platforms can dispatch WhatsApp alerts immediately.
     */
    protected function hydrateWhatsAppCredentialsIfBlank(Request $request): void
    {
        $incomingPhoneId = trim((string) $request->input('whatsapp_phone_number_id', ''));
        $incomingToken = trim((string) $request->input('whatsapp_access_token', ''));

        if ($incomingPhoneId === '' || $incomingToken === '') {
            return;
        }

        $setting = SaasSetting::first();
        if (! $setting) {
            SaasSetting::create([
                'app_name' => 'TurfBooking',
                'whatsapp_phone_number_id' => $incomingPhoneId,
                'whatsapp_token' => $incomingToken,
            ]);

            return;
        }

        if (empty($setting->whatsapp_phone_number_id) || empty($setting->whatsapp_token)) {
            $setting->update([
                'whatsapp_phone_number_id' => $setting->whatsapp_phone_number_id ?: $incomingPhoneId,
                'whatsapp_token' => $setting->whatsapp_token ?: $incomingToken,
            ]);
        }
    }
}
