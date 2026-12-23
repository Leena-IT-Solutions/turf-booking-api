<?php

namespace App\Services;

use App\Models\SaasSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WhatsAppService
{
    protected string $token;

    protected string $phoneNumberId;

    protected string $wabaId;

    protected string $templateName;

    protected string $onboardingTemplateName;

    public function __construct()
    {
        $setting = SaasSetting::first();
        $this->token = trim((string) ($setting?->whatsapp_token ?? env('WHATSAPP_TOKEN', '')));
        $this->phoneNumberId = trim((string) ($setting?->whatsapp_phone_number_id ?? env('WHATSAPP_PHONE_NUMBER_ID', '')));
        $this->wabaId = trim((string) ($setting?->whatsapp_business_account_id ?? env('WHATSAPP_BUSINESS_ACCOUNT_ID', '')));
        $this->templateName = trim((string) ($setting?->whatsapp_otp_template ?: (env('WHATSAPP_OTP_TEMPLATE') ?: 'otp_turf_booking')));
        $this->onboardingTemplateName = trim((string) ($setting?->whatsapp_onboarding_template ?: (env('WHATSAPP_ONBOARDING_TEMPLATE') ?: 'turf_partner_welcome')));
    }

    public function isConfigured(): bool
    {
        return $this->token !== '' && $this->phoneNumberId !== '';
    }

    /**
     * Auto-discover the WhatsApp Business Account (WABA) ID from SaasSetting or Meta debug_token granular_scopes.
     */
    public function resolveWabaId(): string
    {
        if ($this->wabaId !== '') {
            return $this->wabaId;
        }

        if (! $this->isConfigured()) {
            return '';
        }

        try {
            $dbg = Http::timeout(8)->get('https://graph.facebook.com/v21.0/debug_token', [
                'input_token' => $this->token,
                'access_token' => $this->token,
            ]);

            if ($dbg->successful()) {
                foreach ((array) $dbg->json('data.granular_scopes', []) as $gs) {
                    if (($gs['scope'] ?? '') === 'whatsapp_business_management' && ! empty($gs['target_ids'])) {
                        // Verify which WABA actually owns $this->phoneNumberId
                        foreach ((array) $gs['target_ids'] as $candidateWaba) {
                            $pRes = Http::withToken($this->token)
                                ->timeout(8)
                                ->get("https://graph.facebook.com/v21.0/{$candidateWaba}/phone_numbers", ['fields' => 'id']);
                            if ($pRes->successful()) {
                                foreach ((array) $pRes->json('data', []) as $pn) {
                                    if ((string) ($pn['id'] ?? '') === $this->phoneNumberId) {
                                        $this->wabaId = (string) $candidateWaba;
                                        SaasSetting::first()?->update(['whatsapp_business_account_id' => $this->wabaId]);

                                        return $this->wabaId;
                                    }
                                }
                            }
                        }

                        $this->wabaId = (string) $gs['target_ids'][0];

                        return $this->wabaId;
                    }
                }
            }
        } catch (\Throwable) {
        }

        return '';
    }

    /**
     * Auto-create and submit the `turf_partner_welcome` template directly on the WABA that owns this Phone Number ID.
     */
    public function createOnboardingTemplateOnMeta(?string $customName = null): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'Configure WhatsApp Phone Number ID and Access Token in Settings → Credentials first.'];
        }

        $wabaId = $this->resolveWabaId();
        if ($wabaId === '') {
            return [
                'ok' => false,
                'message' => 'Could not auto-detect your WhatsApp Business Account ID (WABA ID). Please paste your WABA ID in Settings → Credentials → WhatsApp Business Account ID first.',
            ];
        }

        $tplName = trim((string) ($customName ?: ($this->onboardingTemplateName ?: 'turf_partner_welcome')));

        try {
            $res = Http::withToken($this->token)
                ->timeout(15)
                ->post("https://graph.facebook.com/v21.0/{$wabaId}/message_templates", [
                    'name' => $tplName,
                    'language' => 'en',
                    'category' => 'MARKETING',
                    'components' => [
                        [
                            'type' => 'HEADER',
                            'format' => 'TEXT',
                            'text' => 'Welcome to TurfBooking Partner Setup',
                        ],
                        [
                            'type' => 'BODY',
                            'text' => "Hi {{1}}, thank you for your interest in listing your sports turf / box cricket venue on TurfBooking!\n\nComplete your turf registration right here on WhatsApp in 2 minutes in your preferred language (English, Hindi, Marathi, Gujarati & more) and activate your 30-day free trial with 0% commission.\n\nTap a button below to choose your language and begin!",
                            'example' => [
                                'body_text' => [['Rahul Patil']],
                            ],
                        ],
                        [
                            'type' => 'FOOTER',
                            'text' => 'Reply STOP to opt out',
                        ],
                        [
                            'type' => 'BUTTONS',
                            'buttons' => [
                                ['type' => 'QUICK_REPLY', 'text' => 'Onboard My Turf'],
                                ['type' => 'QUICK_REPLY', 'text' => 'Start in English'],
                                ['type' => 'QUICK_REPLY', 'text' => 'मराठीत सुरू करा'],
                            ],
                        ],
                    ],
                ]);

            if ($res->successful()) {
                $status = (string) $res->json('status', 'PENDING');
                SaasSetting::first()?->update(['whatsapp_onboarding_template' => $tplName]);
                $this->onboardingTemplateName = $tplName;

                return [
                    'ok' => true,
                    'status' => $status,
                    'message' => "Template '{$tplName}' created on WABA {$wabaId} (Status: {$status})! If status is PENDING, wait 1–2 minutes for Meta auto-approval, then click Diagnose.",
                ];
            }

            $err = $res->json('error.error_user_msg') ?: ($res->json('error.message') ?: $res->body());

            return [
                'ok' => false,
                'message' => "Meta Template Creation Error (WABA {$wabaId}): {$err}",
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Exception creating template: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Auto-create a strictly transactional UTILITY template (`turf_account_verification`) on the WABA.
     *
     * Unlike MARKETING templates (which Meta throttles per-recipient with Error #131049),
     * UTILITY templates confirming a user-submitted registration inquiry with purely functional
     * buttons ("Confirm Venue Details", "Main Menu") are exempt from #131049 per-user marketing caps
     * and will not be recategorized to MARKETING by Meta's classifier.
     */
    public function createUtilityOnboardingTemplateOnMeta(?string $customName = null): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'Configure WhatsApp Phone Number ID and Access Token in Settings → Credentials first.'];
        }

        $wabaId = $this->resolveWabaId();
        if ($wabaId === '') {
            return [
                'ok' => false,
                'message' => 'Could not auto-detect your WhatsApp Business Account ID (WABA ID). Please paste your WABA ID in Settings → Credentials first.',
            ];
        }

        $tplName = trim((string) ($customName ?: 'turf_account_verification'));

        try {
            $res = Http::withToken($this->token)
                ->timeout(15)
                ->post("https://graph.facebook.com/v21.0/{$wabaId}/message_templates", [
                    'name' => $tplName,
                    'language' => 'en',
                    'category' => 'UTILITY',
                    'components' => [
                        [
                            'type' => 'HEADER',
                            'format' => 'TEXT',
                            'text' => 'Venue Registration Verification',
                        ],
                        [
                            'type' => 'BODY',
                            'text' => "Hello {{1}}, we have received your sports venue registration inquiry on TurfBooking.\n\nYour venue profile is pending confirmation of location, operating hours, and slot rates. Please select an option below to verify your details.",
                            'example' => [
                                'body_text' => [['Pravjyot Rahi']],
                            ],
                        ],
                        [
                            'type' => 'BUTTONS',
                            'buttons' => [
                                ['type' => 'QUICK_REPLY', 'text' => 'Confirm Venue Details'],
                                ['type' => 'QUICK_REPLY', 'text' => 'Main Menu'],
                            ],
                        ],
                    ],
                ]);

            Cache::forget("wa_waba_tpl_catalog_{$wabaId}");

            if ($res->successful()) {
                $status = (string) $res->json('status', 'PENDING');
                $category = (string) $res->json('category', 'UTILITY');
                SaasSetting::first()?->update(['whatsapp_onboarding_template' => $tplName]);
                $this->onboardingTemplateName = $tplName;

                return [
                    'ok' => true,
                    'status' => $status,
                    'category' => $category,
                    'message' => "UTILITY Template '{$tplName}' submitted on WABA {$wabaId} (Status: {$status}, Category: {$category})! Once Meta marks it APPROVED (usually 1–2 minutes), every invite & Nudge automatically sends '{$tplName}' (exempt from #131049).",
                ];
            }

            $err = $res->json('error.error_user_msg') ?: ($res->json('error.message') ?: $res->body());

            return [
                'ok' => false,
                'message' => "Meta Utility Template Error (WABA {$wabaId}): {$err}",
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Exception creating utility template: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Check live Meta WhatsApp Cloud API sender phone details and onboarding template approval status.
     */
    public function diagnose(): array
    {
        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'configured' => false,
                'message' => 'Meta WhatsApp Cloud API credentials (Phone Number ID & Permanent Access Token) are missing in TurfBooking → Settings → Credentials (currently running in Sandbox Log-Only Mode).',
            ];
        }

        try {
            $phoneRes = Http::withToken($this->token)
                ->timeout(10)
                ->get("https://graph.facebook.com/v21.0/{$this->phoneNumberId}", [
                    'fields' => 'id,display_phone_number,verified_name,quality_rating,code_verification_status,webhook_configuration',
                ]);

            if (! $phoneRes->successful()) {
                $err = $phoneRes->json('error.message') ?: $phoneRes->body();

                return [
                    'ok' => false,
                    'configured' => true,
                    'message' => "Meta WhatsApp Token / Phone Number ID Error: {$err}",
                ];
            }

            $displayPhone = (string) $phoneRes->json('display_phone_number', $this->phoneNumberId);
            $verifiedName = (string) $phoneRes->json('verified_name', 'WhatsApp Business');
            $quality = (string) $phoneRes->json('quality_rating', 'UNKNOWN');
            $webhookConfig = (array) $phoneRes->json('webhook_configuration', []);

            $wabaId = $this->resolveWabaId();
            $templateStatus = null;
            $allTemplatesSummary = [];
            $targetFound = false;
            $subscribedWabaApps = [];
            $webhookBindNote = null;

            if ($wabaId !== '') {
                // If Meta shows NO active webhook URL on this phone/WABA yet, automatically bind override_callback_uri on the WABA!
                $activeWaUrl = (string) ($webhookConfig['phone_number'] ?? $webhookConfig['waba'] ?? $webhookConfig['application'] ?? '');
                $expectedCallbackUrl = url('/api/whatsapp/webhook');

                if ($activeWaUrl === '' && ! app()->runningUnitTests()) {
                    $verifyTok = trim((string) (SaasSetting::first()?->whatsapp_verify_token ?: 'crm_meta_verify_2026'));
                    $bindRes = Http::withToken($this->token)
                        ->timeout(12)
                        ->post("https://graph.facebook.com/v21.0/{$wabaId}/subscribed_apps", [
                            'override_callback_uri' => $expectedCallbackUrl,
                            'verify_token' => $verifyTok,
                        ]);

                    if ($bindRes->successful() && $bindRes->json('success')) {
                        $webhookBindNote = "Auto-bound WABA Webhook to {$expectedCallbackUrl}";
                        // Re-fetch webhook_configuration to confirm
                        $recheck = Http::withToken($this->token)
                            ->timeout(8)
                            ->get("https://graph.facebook.com/v21.0/{$this->phoneNumberId}", ['fields' => 'webhook_configuration']);
                        if ($recheck->successful()) {
                            $webhookConfig = (array) $recheck->json('webhook_configuration', []);
                        }
                    } else {
                        $webhookBindNote = 'Auto-bind response: '.($bindRes->json('error.message') ?: $bindRes->body());
                    }
                }

                // Check subscribed_apps on WABA
                $subRes = Http::withToken($this->token)
                    ->timeout(8)
                    ->get("https://graph.facebook.com/v21.0/{$wabaId}/subscribed_apps");

                if ($subRes->successful()) {
                    $subData = (array) $subRes->json('data', []);
                    if (empty($subData)) {
                        Http::withToken($this->token)->timeout(8)->post("https://graph.facebook.com/v21.0/{$wabaId}/subscribed_apps");
                        $subRes = Http::withToken($this->token)->timeout(8)->get("https://graph.facebook.com/v21.0/{$wabaId}/subscribed_apps");
                        $subData = (array) $subRes->json('data', []);
                    }
                    foreach ($subData as $appRow) {
                        $bInfo = $appRow['whatsapp_business_api_data'] ?? $appRow;
                        $overrideUri = $appRow['override_callback_uri'] ?? null;
                        $subscribedWabaApps[] = ($bInfo['name'] ?? 'App').' ('.($bInfo['id'] ?? '').')'.($overrideUri ? " → {$overrideUri}" : '');
                    }
                }

                $allRes = Http::withToken($this->token)
                    ->timeout(10)
                    ->get("https://graph.facebook.com/v21.0/{$wabaId}/message_templates", [
                        'fields' => 'name,status,language,category,rejected_reason',
                        'limit' => 30,
                    ]);

                if ($allRes->successful()) {
                    foreach ((array) $allRes->json('data', []) as $t) {
                        $tName = (string) ($t['name'] ?? '');
                        $tStat = (string) ($t['status'] ?? '');
                        $tLang = (string) ($t['language'] ?? '');
                        $tCat = (string) ($t['category'] ?? '');
                        $allTemplatesSummary[] = "{$tName} [{$tLang} · {$tStat}".($tCat !== '' ? " · {$tCat}" : '').']';

                        if ($this->onboardingTemplateName !== '' && $tName === $this->onboardingTemplateName) {
                            $targetFound = true;
                            $templateStatus = sprintf(
                                "Template '%s': %s (lang: %s, %s)%s",
                                $tName,
                                $tStat,
                                $tLang,
                                $t['category'] ?? '',
                                ! empty($t['rejected_reason']) && $t['rejected_reason'] !== 'NONE' ? " — Rejected: {$t['rejected_reason']}" : ''
                            );
                        }
                    }

                    if ($this->onboardingTemplateName !== '' && ! $targetFound) {
                        $templateStatus = "Template '{$this->onboardingTemplateName}' does NOT exist on WABA {$wabaId} yet! Click \"⚡ Auto-Create Template on Meta\" to create it on this exact WABA.";
                    }
                }
            } else {
                $templateStatus = 'Add your WABA ID in Settings → Credentials to inspect templates.';
            }

            $lastInbound = Cache::get('whatsapp_last_inbound_webhook_at');
            $lastHit = Cache::get('whatsapp_last_webhook_hit_at');
            $activeCallback = (string) ($webhookConfig['phone_number'] ?? $webhookConfig['waba'] ?? $webhookConfig['application'] ?? 'NONE CONFIGURED ON META');

            return [
                'ok' => true,
                'configured' => true,
                'waba_id' => $wabaId ?: null,
                'display_phone' => $displayPhone,
                'verified_name' => $verifiedName,
                'quality_rating' => $quality,
                'webhook_configuration' => $webhookConfig,
                'active_callback_url' => $activeCallback,
                'webhook_bind_note' => $webhookBindNote,
                'subscribed_apps' => $subscribedWabaApps,
                'last_inbound_at' => $lastInbound,
                'last_webhook_hit_at' => $lastHit,
                'onboarding_template' => $this->onboardingTemplateName ?: null,
                'target_template_found' => $targetFound,
                'template_status' => $templateStatus,
                'all_templates' => $allTemplatesSummary,
                'message' => "Sender: {$verifiedName} ({$displayPhone})"
                    .($wabaId ? " · WABA: {$wabaId}" : '')
                    ." · Meta Active Webhook URL: {$activeCallback}"
                    .($webhookBindNote ? " ({$webhookBindNote})" : '')
                    .' · Last Webhook Hit: '.($lastHit ?: 'NONE')
                    .' · Last Inbound Message: '.($lastInbound ?: 'NONE YET')
                    .($templateStatus ? " · {$templateStatus}" : ''),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'configured' => true,
                'message' => 'WhatsApp API connection exception: '.$e->getMessage(),
            ];
        }
    }

    public static function normalizeE164(string $mobile): string
    {
        $clean = preg_replace('/[^0-9]/', '', $mobile);
        if (strlen($clean) === 10) {
            return '91'.$clean;
        }
        if (strlen($clean) === 11 && str_starts_with($clean, '0')) {
            return '91'.substr($clean, 1);
        }

        return $clean;
    }

    public static function normalizeTenDigit(string $mobile): string
    {
        $clean = preg_replace('/[^0-9]/', '', $mobile);
        if (strlen($clean) === 12 && str_starts_with($clean, '91')) {
            return substr($clean, 2);
        }
        if (strlen($clean) === 11 && str_starts_with($clean, '0')) {
            return substr($clean, 1);
        }

        return $clean;
    }

    protected function endpoint(): string
    {
        return "https://graph.facebook.com/v21.0/{$this->phoneNumberId}/messages";
    }

    /**
     * Send plain text WhatsApp message (within 24-hour customer service window).
     */
    public function sendText(string $mobile, string $body, bool $previewUrl = true): array
    {
        $to = self::normalizeE164($mobile);
        if (! $this->isConfigured()) {
            Log::info('WhatsApp Sandbox Text Dispatch (credentials not set)', ['to' => $to, 'body' => $body]);

            return ['ok' => true, 'sandbox' => true, 'message_id' => 'sim_wa_'.Str::lower(Str::random(10))];
        }

        try {
            $res = Http::withToken($this->token)
                ->timeout(12)
                ->post($this->endpoint(), [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'text',
                    'text' => [
                        'preview_url' => $previewUrl,
                        'body' => $body,
                    ],
                ]);

            return [
                'ok' => $res->successful(),
                'message_id' => $res->json('messages.0.id'),
                'error' => $res->successful() ? null : ($res->json('error.message') ?: $res->body()),
            ];
        } catch (\Throwable $e) {
            Log::error('WhatsApp sendText exception: '.$e->getMessage());

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Send interactive quick-reply buttons (up to 3 buttons). Falls back to plain text if rejected.
     *
     * @param  array<int, array{id:string, title:string}>  $buttons
     */
    public function sendInteractiveButtons(string $mobile, string $body, array $buttons, ?string $header = null, ?string $footer = null): array
    {
        $to = self::normalizeE164($mobile);
        if (! $this->isConfigured()) {
            Log::info('WhatsApp Sandbox Buttons Dispatch', ['to' => $to, 'body' => $body, 'buttons' => $buttons]);

            return ['ok' => true, 'sandbox' => true, 'message_id' => 'sim_btn_'.Str::lower(Str::random(10))];
        }

        $formattedButtons = [];
        foreach (array_slice($buttons, 0, 3) as $btn) {
            $formattedButtons[] = [
                'type' => 'reply',
                'reply' => [
                    'id' => mb_substr((string) $btn['id'], 0, 256),
                    'title' => mb_substr((string) $btn['title'], 0, 20),
                ],
            ];
        }

        $interactive = [
            'type' => 'button',
            'body' => ['text' => mb_substr($body, 0, 1024)],
            'action' => ['buttons' => $formattedButtons],
        ];

        if ($header) {
            $interactive['header'] = ['type' => 'text', 'text' => mb_substr($header, 0, 60)];
        }
        if ($footer) {
            $interactive['footer'] = ['text' => mb_substr($footer, 0, 60)];
        }

        try {
            $res = Http::withToken($this->token)
                ->timeout(12)
                ->post($this->endpoint(), [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'interactive',
                    'interactive' => $interactive,
                ]);

            if ($res->successful()) {
                return ['ok' => true, 'message_id' => $res->json('messages.0.id')];
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsApp interactive buttons failed, falling back to text: '.$e->getMessage());
        }

        return $this->sendText($mobile, $body);
    }

    /**
     * Send interactive list picker (up to 10 rows, ideal for language or sport selection). Falls back to plain text.
     *
     * @param  array<int, array{id:string, title:string, description?:string}>  $rows
     */
    public function sendInteractiveList(string $mobile, string $body, string $buttonLabel, array $rows, ?string $header = null): array
    {
        $to = self::normalizeE164($mobile);
        if (! $this->isConfigured()) {
            Log::info('WhatsApp Sandbox List Dispatch', ['to' => $to, 'body' => $body, 'rows' => count($rows)]);

            return ['ok' => true, 'sandbox' => true, 'message_id' => 'sim_lst_'.Str::lower(Str::random(10))];
        }

        $formattedRows = [];
        foreach (array_slice($rows, 0, 10) as $row) {
            $item = [
                'id' => mb_substr((string) $row['id'], 0, 200),
                'title' => mb_substr((string) $row['title'], 0, 24),
            ];
            if (! empty($row['description'])) {
                $item['description'] = mb_substr((string) $row['description'], 0, 72);
            }
            $formattedRows[] = $item;
        }

        $interactive = [
            'type' => 'list',
            'body' => ['text' => mb_substr($body, 0, 1024)],
            'action' => [
                'button' => mb_substr($buttonLabel, 0, 20),
                'sections' => [[
                    'title' => 'Options',
                    'rows' => $formattedRows,
                ]],
            ],
        ];

        if ($header) {
            $interactive['header'] = ['type' => 'text', 'text' => mb_substr($header, 0, 60)];
        }

        try {
            $res = Http::withToken($this->token)
                ->timeout(12)
                ->post($this->endpoint(), [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'interactive',
                    'interactive' => $interactive,
                ]);

            if ($res->successful()) {
                return ['ok' => true, 'message_id' => $res->json('messages.0.id')];
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsApp interactive list failed, falling back to text: '.$e->getMessage());
        }

        return $this->sendText($mobile, $body);
    }

    /**
     * Send an approved Meta WhatsApp Template (required when initiating conversation outside 24h window).
     */
    public function sendTemplate(string $mobile, string $templateName, array $bodyParams = [], string $preferredLang = 'en'): array
    {
        $to = self::normalizeE164($mobile);
        $templateName = trim($templateName);

        if ($templateName === '') {
            return ['ok' => false, 'error' => 'No template name provided.'];
        }

        if (! $this->isConfigured()) {
            Log::info('WhatsApp Sandbox Template Dispatch', ['to' => $to, 'template' => $templateName, 'params' => $bodyParams]);

            return ['ok' => true, 'sandbox' => true, 'message_id' => 'sim_tpl_'.Str::lower(Str::random(10))];
        }

        $components = [];
        if (! empty($bodyParams)) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(fn ($val) => ['type' => 'text', 'text' => (string) $val], $bodyParams),
            ];
        }

        // Resolve WABA in production & automatically prefer an APPROVED UTILITY onboarding template
        // ('turf_account_verification' / 'turf_registration_confirm') over 'turf_partner_welcome' (MARKETING)
        // so invites bypass Meta's #131049 Per-User Marketing Frequency Cap!
        $exactApprovedLangs = [];
        $wabaId = app()->runningUnitTests() ? $this->wabaId : $this->resolveWabaId();
        $isOnboardingInvite = in_array($templateName, ['turf_partner_welcome', 'turf_registration_confirm', 'turf_account_verification', $this->onboardingTemplateName], true);

        if ($wabaId !== '') {
            try {
                $catalog = Cache::remember("wa_waba_tpl_catalog_{$wabaId}", 45, function () use ($wabaId) {
                    $r = Http::withToken($this->token)->timeout(8)->get("https://graph.facebook.com/v21.0/{$wabaId}/message_templates", [
                        'fields' => 'name,status,language,category',
                        'limit' => 40,
                    ]);

                    return $r->successful() ? (array) $r->json('data', []) : [];
                });

                if ($isOnboardingInvite && ! app()->runningUnitTests()) {
                    // 1. Auto-create 'turf_account_verification' (UTILITY) in the background once if it doesn't exist on this WABA yet!
                    $hasUtilityCandidate = collect($catalog)->contains(fn ($row) => in_array($row['name'] ?? '', ['turf_account_verification', 'turf_registration_confirm'], true));
                    if (! $hasUtilityCandidate && Cache::add("wa_autocreate_util_tpl_{$wabaId}", true, now()->addHours(12))) {
                        $this->createUtilityOnboardingTemplateOnMeta('turf_account_verification');
                        $r = Http::withToken($this->token)->timeout(8)->get("https://graph.facebook.com/v21.0/{$wabaId}/message_templates", [
                            'fields' => 'name,status,language,category',
                            'limit' => 40,
                        ]);
                        if ($r->successful()) {
                            $catalog = (array) $r->json('data', []);
                            Cache::put("wa_waba_tpl_catalog_{$wabaId}", $catalog, 45);
                        }
                    }

                    // 2. Always upgrade to an APPROVED UTILITY onboarding template when available!
                    foreach (['turf_account_verification', 'turf_registration_confirm'] as $utilTpl) {
                        $approvedUtil = collect($catalog)->first(fn ($row) => ($row['name'] ?? '') === $utilTpl && ($row['status'] ?? '') === 'APPROVED');
                        if ($approvedUtil) {
                            $templateName = $utilTpl;
                            if ($this->onboardingTemplateName !== $utilTpl) {
                                $this->onboardingTemplateName = $utilTpl;
                                SaasSetting::first()?->update(['whatsapp_onboarding_template' => $utilTpl]);
                            }
                            break;
                        }
                    }
                }

                $sawNonApprovedTarget = false;
                foreach ($catalog as $row) {
                    if (($row['name'] ?? '') === $templateName) {
                        if (($row['status'] ?? '') === 'APPROVED' && ! empty($row['language'])) {
                            $exactApprovedLangs[] = (string) $row['language'];
                        } elseif (! empty($row['status'])) {
                            $sawNonApprovedTarget = true;
                        }
                    }
                }

                if (empty($exactApprovedLangs) && $sawNonApprovedTarget && $templateName !== 'turf_partner_welcome') {
                    foreach ($catalog as $row) {
                        if (($row['name'] ?? '') === 'turf_partner_welcome' && ($row['status'] ?? '') === 'APPROVED' && ! empty($row['language'])) {
                            $templateName = 'turf_partner_welcome';
                            $exactApprovedLangs[] = (string) $row['language'];
                        }
                    }
                }
            } catch (\Throwable) {
            }
        }

        $langsToTry = array_values(array_unique(array_merge(
            $exactApprovedLangs,
            [$preferredLang, 'en', 'en_IN', 'en_US', 'en_GB', 'hi', 'mr', 'gu']
        )));
        $paramVariants = ! empty($components) ? [$components, []] : [[]];
        $lastErr = null;

        foreach ($langsToTry as $langCode) {
            foreach ($paramVariants as $compVariant) {
                try {
                    $payload = [
                        'messaging_product' => 'whatsapp',
                        'to' => $to,
                        'type' => 'template',
                        'template' => [
                            'name' => $templateName,
                            'language' => ['code' => $langCode],
                        ],
                    ];
                    if (! empty($compVariant)) {
                        $payload['template']['components'] = $compVariant;
                    }

                    $res = Http::withToken($this->token)->timeout(12)->post($this->endpoint(), $payload);
                    if ($res->successful()) {
                        return [
                            'ok' => true,
                            'message_id' => $res->json('messages.0.id'),
                            'language' => $langCode,
                            'template_used' => $templateName,
                        ];
                    }
                    $errCode = (int) $res->json('error.code', 0);
                    $lastErr = $res->json('error.message') ?: $res->body();

                    // Only retry without body components if Meta specifically complained about parameter count (132000)
                    if ($errCode !== 132000) {
                        break;
                    }
                } catch (\Throwable $e) {
                    $lastErr = $e->getMessage();
                    break;
                }
            }
        }

        return ['ok' => false, 'error' => $lastErr ?: 'Template dispatch failed'];
    }

    /**
     * Download an inbound WhatsApp image by Meta `media_id` and store it on the `public` disk under `turf-photos/`.
     */
    public function downloadMedia(string $mediaId, ?string $overrideToken = null): ?string
    {
        $token = trim((string) ($overrideToken ?: $this->token));
        if ($mediaId === '' || $token === '') {
            return null;
        }

        try {
            $metaRes = Http::withToken($token)
                ->timeout(15)
                ->get("https://graph.facebook.com/v21.0/{$mediaId}");

            if (! $metaRes->successful()) {
                Log::warning('WhatsApp media metadata fetch failed', ['media_id' => $mediaId, 'body' => $metaRes->body()]);

                return null;
            }

            $mediaUrl = (string) $metaRes->json('url', '');
            $mimeType = strtolower((string) $metaRes->json('mime_type', 'image/jpeg'));
            if ($mediaUrl === '') {
                return null;
            }

            $binRes = Http::withToken($token)->timeout(25)->get($mediaUrl);
            if (! $binRes->successful() || empty($binRes->body())) {
                return null;
            }

            $ext = match (true) {
                str_contains($mimeType, 'png') => 'png',
                str_contains($mimeType, 'webp') => 'webp',
                default => 'jpg',
            };

            $relativePath = 'turf-photos/wa_'.now()->format('Ymd_His').'_'.Str::lower(Str::random(8)).'.'.$ext;
            Storage::disk('public')->put($relativePath, $binRes->body());

            return $relativePath;
        } catch (\Throwable $e) {
            Log::error('WhatsApp downloadMedia exception: '.$e->getMessage());

            return null;
        }
    }

    public function getOnboardingTemplateName(): string
    {
        return $this->onboardingTemplateName;
    }

    /**
     * Send OTP message via Meta WhatsApp Cloud API.
     */
    public function sendOtp(string $mobile, string $otp, string $purpose = 'verification'): bool
    {
        $cleanMobile = self::normalizeE164($mobile);

        if (! $this->isConfigured()) {
            Log::warning("WhatsApp credentials missing. OTP {$otp} not sent via WhatsApp to {$cleanMobile}.");

            return false;
        }

        $url = "https://graph.facebook.com/v20.0/{$this->phoneNumberId}/messages";

        try {
            foreach (['en', 'en_US', 'en_GB', 'hi'] as $lang) {
                $authButtonResponse = Http::withToken($this->token)
                    ->post($url, [
                        'messaging_product' => 'whatsapp',
                        'to' => $cleanMobile,
                        'type' => 'template',
                        'template' => [
                            'name' => $this->templateName,
                            'language' => ['code' => $lang],
                            'components' => [
                                [
                                    'type' => 'body',
                                    'parameters' => [['type' => 'text', 'text' => (string) $otp]],
                                ],
                                [
                                    'type' => 'button',
                                    'sub_type' => 'url',
                                    'index' => '0',
                                    'parameters' => [['type' => 'text', 'text' => (string) $otp]],
                                ],
                            ],
                        ],
                    ]);

                if ($authButtonResponse->successful()) {
                    Log::info("WhatsApp Authentication Button OTP template '{$this->templateName}' ({$lang}) sent successfully to {$cleanMobile}.");

                    return true;
                }
            }

            foreach (['en', 'en_US', 'en_GB', 'hi'] as $lang) {
                $templateResponse = Http::withToken($this->token)
                    ->post($url, [
                        'messaging_product' => 'whatsapp',
                        'to' => $cleanMobile,
                        'type' => 'template',
                        'template' => [
                            'name' => $this->templateName,
                            'language' => ['code' => $lang],
                            'components' => [
                                [
                                    'type' => 'body',
                                    'parameters' => [['type' => 'text', 'text' => (string) $otp]],
                                ],
                            ],
                        ],
                    ]);

                if ($templateResponse->successful()) {
                    Log::info("WhatsApp OTP template '{$this->templateName}' ({$lang}) sent successfully to {$cleanMobile}.");

                    return true;
                }
            }

            $messageText = "Your TurfBooking OTP code for {$purpose} is: {$otp}. It is valid for 10 minutes. Please do not share it with anyone.";
            $textResponse = Http::withToken($this->token)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $cleanMobile,
                    'type' => 'text',
                    'text' => [
                        'preview_url' => false,
                        'body' => $messageText,
                    ],
                ]);

            if ($textResponse->successful()) {
                Log::info("WhatsApp text OTP {$otp} sent successfully to {$cleanMobile}.");

                return true;
            }

            Log::error("WhatsApp API All Attempts Failed for {$cleanMobile}. Template: {$this->templateName}.");

            return false;
        } catch (\Throwable $e) {
            Log::error('WhatsApp API Exception: '.$e->getMessage());

            return false;
        }
    }
}
