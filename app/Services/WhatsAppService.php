<?php

namespace App\Services;

use App\Models\SaasSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WhatsAppService
{
    protected string $token;
    protected string $phoneNumberId;
    protected string $templateName;
    protected string $onboardingTemplateName;

    public function __construct()
    {
        $setting = SaasSetting::first();
        $this->token = trim((string) ($setting?->whatsapp_token ?? env('WHATSAPP_TOKEN', '')));
        $this->phoneNumberId = trim((string) ($setting?->whatsapp_phone_number_id ?? env('WHATSAPP_PHONE_NUMBER_ID', '')));
        $this->templateName = trim((string) ($setting?->whatsapp_otp_template ?: (env('WHATSAPP_OTP_TEMPLATE') ?: 'otp_turf_booking')));
        $this->onboardingTemplateName = trim((string) ($setting?->whatsapp_onboarding_template ?: env('WHATSAPP_ONBOARDING_TEMPLATE', '')));
    }

    public function isConfigured(): bool
    {
        return $this->token !== '' && $this->phoneNumberId !== '';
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

        $langsToTry = array_values(array_unique([$preferredLang, 'en', 'en_US', 'en_GB', 'hi']));
        $lastErr = null;

        foreach ($langsToTry as $langCode) {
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
                if (! empty($components)) {
                    $payload['template']['components'] = $components;
                }

                $res = Http::withToken($this->token)->timeout(12)->post($this->endpoint(), $payload);
                if ($res->successful()) {
                    return ['ok' => true, 'message_id' => $res->json('messages.0.id'), 'language' => $langCode];
                }
                $lastErr = $res->json('error.message') ?: $res->body();
            } catch (\Throwable $e) {
                $lastErr = $e->getMessage();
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
