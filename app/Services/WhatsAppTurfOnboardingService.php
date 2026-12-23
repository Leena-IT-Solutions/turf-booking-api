<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Role;
use App\Models\SaasSetting;
use App\Models\Slot;
use App\Models\SlotCategory;
use App\Models\Sport;
use App\Models\Turf;
use App\Models\TurfPhoto;
use App\Models\TurfSetting;
use App\Models\User;
use App\Models\WhatsappOnboardingSession;
use App\Notifications\TurfSubmittedForVerification;
use App\Support\IndianStates;
use App\Support\WhatsAppOnboardingTranslations as Tr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class WhatsAppTurfOnboardingService
{
    public function __construct(
        protected WhatsAppService $whatsapp
    ) {}

    /**
     * Trigger or resume a WhatsApp Turf Onboarding conversation (e.g. from CRM lead arrival or Admin button).
     */
    public function startOrInvite(
        string $rawMobile,
        ?string $suggestedName = null,
        ?string $preferredLanguage = null,
        bool $useTemplateFirst = false,
        ?string $overrideTemplateName = null
    ): array {
        $mobile = WhatsAppService::normalizeTenDigit($rawMobile);
        if (strlen($mobile) < 10) {
            return ['ok' => false, 'message' => 'Invalid mobile number.'];
        }

        $session = $this->findOrCreateActiveSession($mobile, $suggestedName);

        if ($preferredLanguage) {
            $resolved = Tr::resolveLanguageSelection($preferredLanguage);
            if ($resolved) {
                $session->language = $resolved['code'];
                $session->language_label = $resolved['label'];
                $session->language_selected = true;
                if ($session->step === 'language') {
                    $session->step = $this->nextIncompleteStep($session, 'owner_name');
                }
                $owner = $session->user ?: $this->findOwnerByMobile($mobile);
                if ($owner) {
                    $session->user_id = $session->user_id ?: $owner->id;
                    if ($owner->whatsapp_language !== $resolved['code']) {
                        $owner->update(['whatsapp_language' => $resolved['code']]);
                    }
                }
            }
        }

        if ($suggestedName && $this->isCleanPersonName($suggestedName) && ! $session->getData('suggested_name')) {
            $session->putData('suggested_name', trim($suggestedName));
        }
        $session->save();

        // Warn immediately if WhatsApp Cloud API credentials are not configured (Sandbox mode) in production/manual invites
        if (! $this->whatsapp->isConfigured() && ! app()->runningUnitTests()) {
            return [
                'ok' => false,
                'session_id' => $session->id,
                'mode' => 'sandbox_unconfigured',
                'message' => 'Meta WhatsApp Cloud API credentials (Phone Number ID & Access Token) are NOT set in TurfBooking → Settings → Credentials yet, so messages cannot reach real WhatsApp! Paste your Phone Number ID (1235536072981098) & Permanent Token in Settings → Credentials (or click "🏟️ Start WA Turf Bot" on any client in CRM to auto-sync them).',
            ];
        }

        // Meta blocks all non-template messages outside the 24-hour customer reply window with #131047.
        // Whenever the 24-hour window is NOT open for this phone number, automatically send an Approved Meta Template first!
        if ($overrideTemplateName === 'turf_partner_welcome') {
            $overrideTemplateName = null;
        }
        $tplName = trim((string) ($overrideTemplateName ?: ($this->whatsapp->getOnboardingTemplateName() ?: 'turf_partner_welcome')));
        $windowOpen = $this->hasOpen24HourWindow($mobile);
        if (! $windowOpen && $tplName !== '') {
            $useTemplateFirst = true;
        }

        $templateError = null;
        if ($useTemplateFirst) {
            if ($tplName === '') {
                return [
                    'ok' => false,
                    'session_id' => $session->id,
                    'mode' => 'template_missing',
                    'message' => 'You checked "Use Meta Template first", but "Turf Onboarding Invite Template Name" is empty in Settings → Credentials. Enter "turf_partner_welcome" in Settings → Credentials (or uncheck the box if you already sent "Hi" from your phone to the business WhatsApp number within the last 24 hours).',
                ];
            }

            $displayName = $session->getData('suggested_name') ?: 'Partner';
            $tplRes = $this->whatsapp->sendTemplate($mobile, $tplName, [$displayName], $session->language ?: 'en');
            if (! empty($tplRes['ok'])) {
                $usedTpl = (string) ($tplRes['template_used'] ?? $tplName);
                $session->appendMessage('out', "[Template: {$usedTpl}] Sent onboarding invite to {$displayName} (wamid: ".($tplRes['message_id'] ?? 'n/a').')', 'template');

                return [
                    'ok' => true,
                    'session_id' => $session->id,
                    'mode' => 'template',
                    'message_id' => $tplRes['message_id'] ?? null,
                    'message' => "Approved Meta Template '{$usedTpl}' dispatched to +91 {$mobile}!",
                ];
            }

            $templateError = $tplRes['error'] ?? 'Template dispatch rejected by Meta';

            return [
                'ok' => false,
                'session_id' => $session->id,
                'mode' => 'template_failed',
                'error' => $templateError,
                'message' => "Meta rejected template '{$tplName}': {$templateError}",
            ];
        }

        // Send interactive Language Picker (or current step prompt if language already set)
        if (! $session->language_selected || $session->step === 'language') {
            $res = $this->promptLanguagePicker($session);
        } else {
            $res = $this->sendPromptForCurrentStep($session);
        }

        return [
            'ok' => (bool) ($res['ok'] ?? false),
            'session_id' => $session->id,
            'mode' => 'interactive',
            'message_id' => $res['message_id'] ?? null,
            'error' => $res['error'] ?? null,
            'message' => ! empty($res['ok'])
                ? "Interactive WhatsApp prompt accepted by Meta for +91 {$mobile} (Note: If +91 {$mobile} has NOT messaged your business WhatsApp number in the last 24 hours, Meta silently drops non-template messages — either send 'Hi' from your phone to your business WhatsApp number first, or check 'Use Meta Template first'!)."
                : ('Meta WhatsApp API Error: '.($res['error'] ?? 'Unknown error')),
        ];
    }

    /**
     * Trigger the Interactive Turf Update Menu directly for an existing Turf Owner on WhatsApp.
     */
    public function startUpdateFlow(string $rawMobile, ?int $turfId = null): array
    {
        $mobile = WhatsAppService::normalizeTenDigit($rawMobile);
        if (strlen($mobile) < 10) {
            return ['ok' => false, 'message' => 'Invalid mobile number.'];
        }

        $owner = $this->findOwnerByMobile($mobile);
        $latestSession = WhatsappOnboardingSession::where('mobile', $mobile)->latest('id')->first();
        $turfs = $this->ownerTurfs($owner, $latestSession);

        if ($turfs->isEmpty()) {
            return $this->startOrInvite($mobile, $owner?->name);
        }

        $remembered = ($latestSession && $latestSession->language_selected)
            ? ['code' => $latestSession->language, 'label' => $latestSession->language_label ?: (Tr::LABELS[$latestSession->language] ?? 'English')]
            : $this->resolveRememberedLanguage($mobile, $owner);

        $session = $latestSession ?: $this->createFreshSession(
            $mobile,
            $owner?->name,
            $remembered['code'] ?? null,
            $remembered['label'] ?? null,
            true
        );

        $targetTurf = $turfId ? $turfs->firstWhere('id', $turfId) : ($turfs->count() === 1 ? $turfs->first() : null);
        $targetStep = ($turfId || $turfs->count() === 1) ? 'update_menu' : 'select_turf';

        $session->user_id = $owner?->id ?? $session->user_id;
        $session->turf_id = $targetTurf?->id ?? $session->turf_id ?? $turfs->first()->id;
        $session->status = 'active';

        if (! $remembered) {
            $session->putData('return_step', $targetStep);
            $session->step = 'language';
            $session->language_selected = false;
            $session->save();

            if (! $this->hasOpen24HourWindow($mobile)) {
                return $this->nudgeOrReopenSession($session);
            }

            $res = $this->promptLanguagePicker($session);
        } else {
            $session->language = $remembered['code'];
            $session->language_label = $remembered['label'];
            $session->language_selected = true;
            $session->step = $targetStep;
            $session->save();

            if (! $this->hasOpen24HourWindow($mobile)) {
                return $this->nudgeOrReopenSession($session);
            }

            $res = $this->sendPromptForCurrentStep($session);
        }

        return [
            'ok' => ! empty($res['ok']),
            'session_id' => $session->id,
            'message' => ! empty($res['ok'])
                ? "Sent WhatsApp Turf Update Menu to +91 {$mobile}."
                : ('Failed to send Update Menu: '.($res['error'] ?? 'Unknown error')),
        ];
    }

    /**
     * Check whether this 10-digit mobile has sent at least one inbound WhatsApp reply within the last 24 hours.
     * When false, Meta rejects all free-form / interactive messages with Error #131047, so an Approved Template must be used.
     */
    public function hasOpen24HourWindow(string $rawMobile): bool
    {
        $mobile = WhatsAppService::normalizeTenDigit($rawMobile);
        if (strlen($mobile) < 10) {
            return false;
        }

        $cutoffDt = now()->subHours(23)->subMinutes(55);
        $cutoffTs = $cutoffDt->timestamp;

        $recentSessions = WhatsappOnboardingSession::where('mobile', $mobile)
            ->where('updated_at', '>=', $cutoffDt)
            ->get(['messages_log', 'last_interaction_at']);

        foreach ($recentSessions as $sess) {
            foreach (array_reverse((array) ($sess->messages_log ?? [])) as $entry) {
                if (($entry['dir'] ?? '') !== 'in') {
                    continue;
                }

                if (isset($entry['ts'])) {
                    if ((int) $entry['ts'] >= $cutoffTs) {
                        return true;
                    }

                    continue;
                }

                if ($sess->last_interaction_at && $sess->last_interaction_at->greaterThanOrEqualTo($cutoffDt)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Nudge an active session safely: sends the interactive step prompt if inside the 24-hour customer reply window,
     * or dispatches an Approved Meta Template if outside the 24-hour window so Meta never rejects with #131047.
     */
    public function nudgeOrReopenSession(WhatsappOnboardingSession $session): array
    {
        if ($this->hasOpen24HourWindow($session->mobile)) {
            $res = (! $session->language_selected || $session->step === 'language')
                ? $this->promptLanguagePicker($session)
                : $this->sendPromptForCurrentStep($session);

            return [
                'ok' => ! empty($res['ok']),
                'mode' => 'interactive',
                'message' => ! empty($res['ok'])
                    ? "Re-sent current step ({$session->step}) prompt in {$session->language_label} to +91 {$session->mobile}."
                    : ('Failed to send prompt: '.($res['error'] ?? 'Unknown error')),
            ];
        }

        $tplName = trim((string) ($this->whatsapp->getOnboardingTemplateName() ?: 'turf_partner_welcome'));
        $displayName = $session->getData('owner_name') ?: ($session->getData('suggested_name') ?: ($session->profile_name ?: 'Partner'));
        $tplRes = $this->whatsapp->sendTemplate($session->mobile, $tplName, [$displayName], $session->language ?: 'en');

        if (! empty($tplRes['ok'])) {
            $usedTpl = (string) ($tplRes['template_used'] ?? $tplName);
            $session->appendMessage('out', "[Template: {$usedTpl}] Sent re-engagement template to {$displayName} (wamid: ".($tplRes['message_id'] ?? 'n/a').')', 'template');

            return [
                'ok' => true,
                'mode' => 'template',
                'message' => "Customer +91 {$session->mobile} has not replied within 24h — sent Approved Meta Template '{$usedTpl}' to open the 24-hour WhatsApp window!",
            ];
        }

        return [
            'ok' => false,
            'mode' => 'template_failed',
            'message' => "Meta rejected template '{$tplName}': ".($tplRes['error'] ?? 'Unknown error'),
        ];
    }

    /**
     * Process a standard Meta WhatsApp Cloud API webhook payload (`entry[].changes[].value`).
     */
    public function handleWebhookPayload(array $payload, ?string $overrideMediaToken = null, bool $onlyIfActiveOrTrigger = false): int
    {
        $processed = 0;

        // Also support pre-normalized single message payload forwarded from CRM
        if (! empty($payload['from']) && isset($payload['type'])) {
            Cache::forever('whatsapp_last_inbound_webhook_at', now()->timezone('Asia/Kolkata')->format('d M, h:i:s A'));
            if ($this->handleIncomingMessage($payload, $overrideMediaToken, $onlyIfActiveOrTrigger)) {
                return 1;
            }

            return 0;
        }

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);
                $contacts = (array) ($value['contacts'] ?? []);
                $profileNamesByWaId = [];
                foreach ($contacts as $c) {
                    $waId = (string) ($c['wa_id'] ?? '');
                    $pName = trim((string) ($c['profile']['name'] ?? ''));
                    if ($waId !== '' && $pName !== '') {
                        $profileNamesByWaId[$waId] = $pName;
                    }
                }

                foreach ((array) ($value['statuses'] ?? []) as $st) {
                    if (($st['status'] ?? '') === 'failed') {
                        $recipient = WhatsAppService::normalizeTenDigit((string) ($st['recipient_id'] ?? ''));
                        $errObj = $st['errors'][0] ?? [];
                        $code = (string) ($errObj['code'] ?? '');
                        $title = $errObj['title'] ?? 'Delivery failed';
                        $details = $errObj['error_data']['details'] ?? ($errObj['message'] ?? '');
                        if ($recipient !== '') {
                            $sess = WhatsappOnboardingSession::where('mobile', $recipient)->latest('id')->first();
                            $hint = match ($code) {
                                '131047' => ' — Tip: Customer has not messaged within 24h; click "↻ Nudge" to send an Approved Meta Template.',
                                '131049' => ' — Tip: Meta Per-User Marketing Cap blocked this MARKETING template for this user. Click "🛡️ Create Utility Template (Fixes #131049)" so invites send as a UTILITY template exempt from #131049!',
                                default => '',
                            };
                            $sess?->appendMessage('out', "❌ Meta Delivery Failed (#{$code} {$title}): {$details}{$hint}", 'error');

                            // If a MARKETING template hit #131049 and an APPROVED UTILITY template ('turf_account_verification') is available, fall back once per 24h!
                            if ($code === '131049' && $sess && Cache::add('wa_131049_util_retry_'.$recipient, true, now()->addHours(24))) {
                                $lastOutBody = collect($sess->messages_log ?? [])
                                    ->reverse()
                                    ->first(fn ($m) => ($m['type'] ?? '') === 'template')['body'] ?? '';

                                if (! str_contains((string) $lastOutBody, 'turf_account_verification') && ! str_contains((string) $lastOutBody, 'turf_registration_confirm')) {
                                    $displayName = $sess->getData('owner_name') ?: ($sess->getData('suggested_name') ?: ($sess->profile_name ?: 'Partner'));
                                    $fbRes = $this->whatsapp->sendTemplate($recipient, 'turf_account_verification', [$displayName], 'en');
                                    if (! empty($fbRes['ok']) && in_array($fbRes['template_used'] ?? '', ['turf_account_verification', 'turf_registration_confirm'], true)) {
                                        $usedUtil = (string) $fbRes['template_used'];
                                        $sess->appendMessage('out', "[Template: {$usedUtil}] Auto-retried via UTILITY template after #131049 marketing cap (wamid: ".($fbRes['message_id'] ?? 'n/a').')', 'template');
                                    }
                                }
                            }
                        }
                    }
                }

                foreach ((array) ($value['messages'] ?? []) as $msg) {
                    $from = (string) ($msg['from'] ?? '');
                    if ($from === '') {
                        continue;
                    }
                    Cache::forever('whatsapp_last_inbound_webhook_at', now()->timezone('Asia/Kolkata')->format('d M, h:i:s A'));
                    $msg['profile_name'] = $msg['profile_name'] ?? ($profileNamesByWaId[$from] ?? null);
                    if ($this->handleIncomingMessage($msg, $overrideMediaToken, $onlyIfActiveOrTrigger)) {
                        $processed++;
                    }
                }
            }
        }

        return $processed;
    }

    /**
     * Handle a single inbound WhatsApp message (`text`, `interactive`, `button`, `location`, or `image`).
     */
    public function handleIncomingMessage(array $msg, ?string $overrideMediaToken = null, bool $onlyIfActiveOrTrigger = false): ?WhatsappOnboardingSession
    {
        $rawFrom = (string) ($msg['from'] ?? '');
        $mobile = WhatsAppService::normalizeTenDigit($rawFrom);
        if (strlen($mobile) < 10) {
            return null;
        }

        // Deduplicate inbound WhatsApp message ID (`wamid`) so dual-app webhooks or Meta retries never double-process a tap!
        $msgId = trim((string) ($msg['id'] ?? ''));
        if ($msgId !== '' && ! Cache::add('wa_inbound_seen_'.$msgId, true, now()->addHours(6))) {
            return WhatsappOnboardingSession::where('mobile', $mobile)->latest('id')->first();
        }

        $profileName = trim((string) ($msg['profile_name'] ?? ''));
        $type = strtolower((string) ($msg['type'] ?? 'text'));

        // Extract normalized text / interactive ID
        $rawText = '';
        $interactiveId = '';

        if ($type === 'text') {
            $rawText = trim((string) ($msg['text']['body'] ?? $msg['body'] ?? ''));
        } elseif ($type === 'button') {
            $rawText = trim((string) ($msg['button']['text'] ?? $msg['button']['payload'] ?? ''));
            $interactiveId = trim((string) ($msg['button']['payload'] ?? $rawText));
        } elseif ($type === 'interactive') {
            $btnReply = $msg['interactive']['button_reply'] ?? null;
            $listReply = $msg['interactive']['list_reply'] ?? null;
            if (is_array($btnReply)) {
                $interactiveId = trim((string) ($btnReply['id'] ?? ''));
                $rawText = trim((string) ($btnReply['title'] ?? $interactiveId));
            } elseif (is_array($listReply)) {
                $interactiveId = trim((string) ($listReply['id'] ?? ''));
                $rawText = trim((string) ($listReply['title'] ?? $interactiveId));
            }
        }

        $normalizedDigitsText = self::normalizeIndicDigits($rawText);
        $upperCmd = strtoupper(trim($interactiveId !== '' ? $interactiveId : $normalizedDigitsText));

        // Find latest session & any existing owner/turfs for this phone
        $latestSession = WhatsappOnboardingSession::where('mobile', $mobile)->latest('id')->first();
        $existingOwner = $this->findOwnerByMobile($mobile);
        $existingTurfs = $this->ownerTurfs($existingOwner, $latestSession);

        // When forwarded from CRM for a non-Turf-Booking contact, only respond if an onboarding session/turf already exists OR they sent an explicit trigger
        if ($onlyIfActiveOrTrigger && (! $latestSession || $latestSession->status !== 'active') && $existingTurfs->isEmpty()) {
            $checkLower = mb_strtolower(trim($interactiveId.' '.$rawText));
            $isTrigger = false;
            foreach (['turf', 'onboard', 'confirm venue details', 'main menu', 'update', 'edit', 'manage', 'box cricket', 'start in english', 'हिन्दी में शुरू', 'मराठीत सुरू', 'टर्फ', 'ટર્ફ', 'lang_', 'edit_', 'cmd_'] as $kw) {
                if ($checkLower !== '' && str_contains($checkLower, $kw)) {
                    $isTrigger = true;
                    break;
                }
            }
            if (! $isTrigger) {
                return null;
            }
        }

        $rememberedLang = $this->resolveRememberedLanguage($mobile, $existingOwner);

        // If user already completed onboarding (or already owns turf(s) and session is completed) -> route into Update Menu, New Turf, or Language Picker!
        if ($latestSession && $latestSession->status === 'completed' && $rememberedLang !== null) {
            $latestSession->language = $rememberedLang['code'];
            $latestSession->language_label = $rememberedLang['label'];
            $latestSession->language_selected = true;

            if (in_array($upperCmd, ['NEW', 'CMD_NEW', 'ADD NEW TURF'], true)) {
                $session = $this->createFreshSession($mobile, $profileName ?: $latestSession->profile_name, $rememberedLang['code'], $rememberedLang['label'], true);
                $session->appendMessage('in', $rawText ?: '[NEW]', $type);
                $this->sendPromptForCurrentStep($session);

                return $session;
            }

            if (in_array($upperCmd, ['LANG', 'LANGUAGE', 'CMD_LANG'], true) || in_array(trim($rawText), ['भाषा', 'ભાષા'], true)) {
                $latestSession->appendMessage('in', $rawText ?: 'LANG', $type);
                $latestSession->putData('return_step', $existingTurfs->isNotEmpty() ? 'update_menu' : 'completed');
                $latestSession->step = 'language';
                $latestSession->status = 'active';
                $latestSession->save();
                $this->promptLanguagePicker($latestSession);

                return $latestSession;
            }

            if (in_array($upperCmd, ['0', 'EXIT', 'QUIT', 'HOME', 'MAIN MENU', 'MENU', 'CMD_EXIT', 'CMD_HOME'], true)) {
                $latestSession->appendMessage('in', $rawText ?: 'MENU', $type);

                return $this->exitToHomeMenu($latestSession, $existingOwner, $existingTurfs, false);
            }

            // Open Interactive Turf Update Flow (or Multi-Turf Selector if 2+ turfs & user asked to switch)
            if ($existingTurfs->isNotEmpty()) {
                $latestSession->appendMessage('in', $rawText ?: "[{$type}]", $type);
                $latestSession->user_id = $existingOwner?->id ?? $latestSession->user_id;
                $latestSession->status = 'active';

                if (in_array($upperCmd, ['SWITCH', 'TURFS', 'CMD_SWITCH_TURF'], true) && $existingTurfs->count() > 1) {
                    $latestSession->step = 'select_turf';
                    $latestSession->save();
                    $this->sendPromptForCurrentStep($latestSession);

                    return $latestSession;
                }

                // Ensure valid turf_id is selected
                if (! $latestSession->turf_id || ! $existingTurfs->contains('id', $latestSession->turf_id)) {
                    $latestSession->turf_id = $existingTurfs->first()->id;
                }

                // If user has multiple turfs and sent a generic greeting ("Hi" / "Update"), let them pick which turf if >1, else show update_menu directly
                if ($existingTurfs->count() > 1 && in_array($upperCmd, ['HI', 'HELLO', 'UPDATE', 'EDIT', 'MANAGE', 'MENU', 'CMD_UPDATE'], true) && ! str_starts_with(strtolower($interactiveId), 'edit_')) {
                    $latestSession->step = 'select_turf';
                    $latestSession->save();
                    $this->sendPromptForCurrentStep($latestSession);

                    return $latestSession;
                }

                $latestSession->step = 'update_menu';
                $latestSession->save();

                // If user directly clicked an `edit_*` item from a previous menu bubble, dispatch it right away!
                if (str_starts_with(strtolower($interactiveId), 'edit_')) {
                    $this->handleUpdateMenuStep($latestSession, $interactiveId, $rawText);

                    return $latestSession->fresh();
                }

                $this->sendPromptForCurrentStep($latestSession);

                return $latestSession;
            }
        }

        $isNewSession = ! $latestSession || $latestSession->status !== 'active';
        $session = $this->findOrCreateActiveSession($mobile, $profileName);

        // Log inbound message
        $inboundSummary = match ($type) {
            'location' => sprintf('[Location Pin: %s, %s %s]', $msg['location']['latitude'] ?? '', $msg['location']['longitude'] ?? '', $msg['location']['address'] ?? ''),
            'image' => '[Photo Received'.(! empty($msg['image']['caption']) ? ': '.$msg['image']['caption'] : '').']',
            default => $rawText !== '' ? $rawText : "[{$type}]",
        };
        $session->appendMessage('in', $inboundSummary, $type);

        // Global command: LANG / LANGUAGE / भाषा (explicit user request to change remembered language)
        if (in_array($upperCmd, ['LANG', 'LANGUAGE', 'CHANGE LANGUAGE', 'CMD_LANG'], true) || in_array(trim($rawText), ['भाषा', 'ભાષા'], true)) {
            if ($session->step !== 'language') {
                $session->putData('return_step', $session->step);
            }
            $session->step = 'language';
            $session->save();
            $this->promptLanguagePicker($session);

            return $session;
        }

        // Global command: EXIT / 0 / CANCEL / HOME / STOP -> cancels accidental onboarding and redirects to Main Menu!
        if ($this->isExitToHomeCommand($upperCmd, $rawText, $session->step, $existingTurfs->isNotEmpty())) {
            $isCancelAction = ! in_array($upperCmd, ['MENU', 'HOME', 'MAIN MENU', 'CMD_HOME'], true)
                && ! in_array(trim($rawText), ['मेनू', 'मेनु', 'मुख्य मेनू'], true);

            return $this->exitToHomeMenu($session, $existingOwner, $existingTurfs, $isCancelAction);
        }

        // Global command: NEW (force fresh new turf onboarding, preserving remembered language if already selected once)
        if ((in_array($upperCmd, ['NEW', 'CMD_NEW'], true) && (str_starts_with($session->step, 'edit_') || in_array($session->step, ['home_menu', 'update_menu', 'select_turf'], true) || $existingTurfs->isNotEmpty())) || ($upperCmd === 'CMD_NEW')) {
            $remembered = $session->language_selected
                ? ['code' => $session->language, 'label' => $session->language_label ?: (Tr::LABELS[$session->language] ?? 'English')]
                : $rememberedLang;

            $session->update(['status' => 'abandoned']);
            $fresh = $this->createFreshSession(
                $mobile,
                $profileName ?: $session->profile_name,
                $remembered['code'] ?? null,
                $remembered['label'] ?? null,
                true
            );

            if (! $fresh->language_selected || $fresh->step === 'language') {
                $this->promptLanguagePicker($fresh);
            } else {
                $this->sendPromptForCurrentStep($fresh);
            }

            return $fresh;
        }

        // Global command: UPDATE / EDIT / MANAGE / BACK (inside edit_* or when owner/admin wants to update turf)
        $editableGlobalTurfs = $existingTurfs->isNotEmpty() ? $existingTurfs : $this->editableTurfsForOwner($existingOwner, $session);
        if (in_array($upperCmd, ['UPDATE', 'EDIT', 'MANAGE', 'MENU', 'BACK', 'CANCEL', 'CMD_UPDATE', 'MENU_UPDATE_TURF', 'अपडेट'], true)) {
            if ($editableGlobalTurfs->isNotEmpty()) {
                $session->user_id = $existingOwner?->id ?? $session->user_id;
                $session->turf_id = ($session->turf_id && $editableGlobalTurfs->contains('id', $session->turf_id))
                    ? $session->turf_id
                    : $editableGlobalTurfs->first()->id;
                $targetUpdateStep = ($editableGlobalTurfs->count() > 1 && in_array($upperCmd, ['UPDATE', 'MANAGE'], true) && ! str_starts_with($session->step, 'edit_'))
                    ? 'select_turf'
                    : 'update_menu';

                $remembered = $session->language_selected
                    ? ['code' => $session->language, 'label' => $session->language_label ?: (Tr::LABELS[$session->language] ?? 'English')]
                    : $rememberedLang;

                if (! $remembered) {
                    $session->putData('return_step', $targetUpdateStep);
                    $session->step = 'language';
                    $session->language_selected = false;
                    $session->save();
                    $this->promptLanguagePicker($session);

                    return $session;
                }

                $session->language = $remembered['code'];
                $session->language_label = $remembered['label'];
                $session->language_selected = true;
                $session->step = $targetUpdateStep;
                $session->save();
                $this->sendPromptForCurrentStep($session);

                return $session;
            }

            if (in_array($upperCmd, ['UPDATE', 'CMD_UPDATE', 'MENU_UPDATE_TURF', 'अपडेट'], true)) {
                $remembered = $session->language_selected
                    ? ['code' => $session->language, 'label' => $session->language_label ?: (Tr::LABELS[$session->language] ?? 'English')]
                    : $rememberedLang;

                if (! $remembered) {
                    $session->putData('return_step', 'home_menu');
                    $session->step = 'language';
                    $session->language_selected = false;
                    $session->save();
                    $this->promptLanguagePicker($session);

                    return $session;
                }

                $session->language = $remembered['code'];
                $session->language_label = $remembered['label'];
                $session->language_selected = true;
                $session->step = 'home_menu';
                $session->save();
                $this->sendNoTurfFoundReply($session);

                return $session;
            }
        }

        // Global command: SWITCH TURF when owner has 2+ turfs
        if ($existingTurfs->count() > 1 && in_array($upperCmd, ['SWITCH', 'TURFS', 'CMD_SWITCH_TURF'], true)) {
            $remembered = $session->language_selected
                ? ['code' => $session->language, 'label' => $session->language_label ?: (Tr::LABELS[$session->language] ?? 'English')]
                : $rememberedLang;

            if (! $remembered) {
                $session->putData('return_step', 'select_turf');
                $session->step = 'language';
                $session->language_selected = false;
                $session->save();
                $this->promptLanguagePicker($session);

                return $session;
            }

            $session->language = $remembered['code'];
            $session->language_label = $remembered['label'];
            $session->language_selected = true;
            $session->step = 'select_turf';
            $session->save();
            $this->sendPromptForCurrentStep($session);

            return $session;
        }

        // Global command: RESTART / RESET (resets form data, keeps remembered language without re-asking!)
        if (in_array($upperCmd, ['RESTART', 'RESET', 'START OVER'], true)) {
            $remembered = $session->language_selected
                ? ['code' => $session->language, 'label' => $session->language_label ?: (Tr::LABELS[$session->language] ?? 'English')]
                : $rememberedLang;

            $session->update(['status' => 'abandoned']);
            $fresh = $this->createFreshSession(
                $mobile,
                $profileName ?: $session->profile_name,
                $remembered['code'] ?? null,
                $remembered['label'] ?? null,
                true
            );

            if (! $fresh->language_selected || $fresh->step === 'language') {
                $this->promptLanguagePicker($fresh);
            } else {
                $this->sendPromptForCurrentStep($fresh);
            }

            return $fresh;
        }

        // Brand-new inbound conversation:
        // If this phone ALREADY owns turf(s) on TurfBooking (e.g. registered on web/app) and didn't ask for NEW, open Update Flow!
        if ($isNewSession && $existingTurfs->isNotEmpty() && ! in_array($upperCmd, ['NEW', 'CMD_NEW'], true)) {
            $session->user_id = $existingOwner?->id;
            $session->turf_id = $existingTurfs->first()->id;
            $targetUpdateStep = $existingTurfs->count() > 1 ? 'select_turf' : 'update_menu';

            if ($session->language_selected) {
                $session->step = $targetUpdateStep;
                $session->save();
                $this->sendPromptForCurrentStep($session);

                return $session;
            }

            // Very first WhatsApp conversation for a web-registered owner -> ask language ONCE, then return into $targetUpdateStep!
            $session->putData('return_step', $targetUpdateStep);
            $session->step = 'language';
            $session->save();
        }

        // Brand-new inbound conversation for a first-time phone number (step === 'language'):
        if ($isNewSession && $session->step === 'language') {
            $langChoice = Tr::resolveLanguageSelection($interactiveId !== '' ? $interactiveId : $normalizedDigitsText, false)
                ?? Tr::resolveLanguageSelection($rawText, false);
            if ($langChoice) {
                $this->applyLanguageChoice($session, $langChoice['code'], $langChoice['label']);

                return $session;
            }

            $this->promptLanguagePicker($session);

            return $session;
        }

        // Brand-new inbound session for a returning phone number whose language is ALREADY remembered:
        if ($isNewSession && $session->language_selected) {
            if ($type === 'button') {
                $btnLang = Tr::resolveLanguageSelection($rawText, false);
                if ($btnLang) {
                    $this->applyLanguageChoice($session, $btnLang['code'], $btnLang['label']);

                    return $session;
                }
            }

            $this->sendPromptForCurrentStep($session);

            return $session;
        }

        // Optional AI multi-field extraction if user wrote a long natural message during new onboarding
        if ($type === 'text' && mb_strlen($rawText) >= 25 && ! in_array($session->step, ['language', 'photos', 'home_menu', 'select_turf', 'update_menu'], true) && ! str_starts_with($session->step, 'edit_')) {
            $this->tryPreFillWithAi($session, $rawText);
        }

        // Auto-adapt language from script ONLY if the user has not explicitly selected a language yet
        if ($type === 'text' && $session->step !== 'language' && ! $session->language_selected) {
            $detected = Tr::detectScriptLanguage($rawText);
            if ($detected && $detected['code'] !== $session->language) {
                $session->language = $detected['code'];
                $session->language_label = $detected['label'];
                $session->language_selected = true;
                $session->save();
            }
        }

        // Dispatch by current step
        match ($session->step) {
            'language' => $this->handleLanguageStep($session, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText, $rawText),
            'owner_name' => $this->handleOwnerNameStep($session, $interactiveId, $rawText),
            'turf_name' => $this->handleTurfNameStep($session, $rawText),
            'surface_type' => $this->handleSurfaceStep($session, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText, $rawText),
            'location' => $this->handleLocationStep($session, $type, $msg, $rawText),
            'sports' => $this->handleSportsStep($session, $normalizedDigitsText, $rawText),
            'hours' => $this->handleHoursStep($session, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText, $normalizedDigitsText),
            'pricing' => $this->handlePricingStep($session, $normalizedDigitsText),
            'photos' => $this->handlePhotosStep($session, $type, $msg, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText, $overrideMediaToken),
            'home_menu' => $this->handleHomeMenuStep($session, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText, $rawText),
            'select_turf' => $this->handleSelectTurfStep($session, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText),
            'update_menu' => $this->handleUpdateMenuStep($session, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText, $rawText),
            'edit_pricing' => $this->handleEditPricingStep($session, $normalizedDigitsText),
            'edit_hours' => $this->handleEditHoursStep($session, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText, $normalizedDigitsText),
            'edit_photos' => $this->handleEditPhotosStep($session, $type, $msg, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText, $overrideMediaToken),
            'edit_location' => $this->handleEditLocationStep($session, $type, $msg, $rawText),
            'edit_sports' => $this->handleEditSportsStep($session, $normalizedDigitsText, $rawText),
            'edit_name' => $this->handleEditNameStep($session, $interactiveId, $rawText),
            'edit_surface' => $this->handleEditSurfaceStep($session, $interactiveId !== '' ? $interactiveId : $normalizedDigitsText, $rawText),
            'edit_payout' => $this->handleEditPayoutStep($session, $rawText),
            default => $this->promptLanguagePicker($session),
        };

        return $session->fresh();
    }

    protected function handleLanguageStep(WhatsappOnboardingSession $session, string $tokenOrText, string $rawText): void
    {
        // Avoid treating "hi" greeting as Hindi ISO code unless they explicitly picked `lang_hi` or `2` or `hindi`
        $lower = strtolower(trim($rawText));
        if (in_array($lower, ['hi', 'hello', 'hey', 'hii', 'start', 'onboard', 'turf'], true) && $tokenOrText !== 'lang_hi') {
            $this->promptLanguagePicker($session);

            return;
        }

        $choice = Tr::resolveLanguageSelection($tokenOrText) ?? Tr::resolveLanguageSelection($rawText);
        if (! $choice) {
            $this->promptLanguagePicker($session);

            return;
        }

        $this->applyLanguageChoice($session, $choice['code'], $choice['label']);
    }

    protected function applyLanguageChoice(WhatsappOnboardingSession $session, string $code, string $label): void
    {
        $session->language = $code;
        $session->language_label = $label;
        $session->language_selected = true;

        $owner = $session->user ?: $this->findOwnerByMobile($session->mobile);
        if ($owner) {
            $session->user_id = $session->user_id ?: $owner->id;
            if ($owner->whatsapp_language !== $code) {
                $owner->update(['whatsapp_language' => $code]);
            }
        }

        $returnStep = (string) $session->getData('return_step', '');
        if ($returnStep !== '' && $returnStep !== 'language') {
            $session->putData('return_step', null);
            $session->step = $returnStep === 'completed' ? 'completed' : $returnStep;
            if ($session->step === 'completed') {
                $session->status = 'completed';
            }
        } else {
            $session->step = $this->nextIncompleteStep($session, 'owner_name');
        }
        $session->save();

        $confirm = Tr::text('lang_switched', $code, ['lang' => $label], $label);
        $this->whatsapp->sendText($session->mobile, $confirm);
        $session->appendMessage('out', $confirm);

        if ($session->step !== 'completed') {
            $this->sendPromptForCurrentStep($session);
        }
    }

    protected function handleOwnerNameStep(WhatsappOnboardingSession $session, string $interactiveId, string $rawText): void
    {
        $suggested = trim((string) $session->getData('suggested_name', ''));
        $upper = strtoupper(trim($rawText));

        if (($interactiveId === 'use_suggested_name' || in_array($upper, ['OK', 'YES', '1', 'हो', 'हा', 'हाँ'], true)) && $suggested !== '') {
            $name = $suggested;
        } else {
            $name = trim(preg_replace('/\s+/', ' ', $rawText));
        }

        if (mb_strlen($name) < 2 || preg_match('/^\d+$/', $name) || $this->isReservedCommandWord($name)) {
            $this->sendPromptForCurrentStep($session);

            return;
        }

        $session->putData('owner_name', $name);
        $session->step = $this->nextIncompleteStep($session, 'turf_name');
        $session->save();

        $this->sendPromptForCurrentStep($session);
    }

    protected function handleTurfNameStep(WhatsappOnboardingSession $session, string $rawText): void
    {
        $turfName = trim(preg_replace('/\s+/', ' ', $rawText));
        if (mb_strlen($turfName) < 2 || $this->isReservedCommandWord($turfName)) {
            $this->sendPromptForCurrentStep($session);

            return;
        }

        $session->putData('turf_name', $turfName);
        $session->step = $this->nextIncompleteStep($session, 'surface_type');
        $session->save();

        $this->sendPromptForCurrentStep($session);
    }

    protected function handleSurfaceStep(WhatsappOnboardingSession $session, string $token, string $rawText): void
    {
        $check = strtolower(trim($token.' '.$rawText));

        $surface = match (true) {
            str_contains($check, 'surf_synthetic') || trim($token) === '1' || str_contains($check, 'synthetic') || str_contains($check, 'सिंथेटिक') || str_contains($check, 'સિન્થેટિક') || str_contains($check, 'astro') => 'Synthetic',
            str_contains($check, 'surf_mat') || trim($token) === '2' || str_contains($check, 'mat') || str_contains($check, 'मॅट') || str_contains($check, 'मैट') || str_contains($check, 'મેટ') => 'Mat',
            str_contains($check, 'surf_natural') || trim($token) === '3' || str_contains($check, 'natural') || str_contains($check, 'grass') || str_contains($check, 'घास') || str_contains($check, 'गवत') || str_contains($check, 'ઘાસ') => 'Natural',
            str_contains($check, 'surf_indoor') || trim($token) === '4' || str_contains($check, 'indoor') || str_contains($check, 'इनडोर') || str_contains($check, 'इनडोअर') || str_contains($check, 'ઇન્ડોર') || str_contains($check, 'wood') => 'Indoor',
            default => 'Synthetic',
        };

        $session->putData('surface_type', $surface);
        $session->step = $this->nextIncompleteStep($session, 'location');
        $session->save();

        $this->sendPromptForCurrentStep($session);
    }

    protected function handleLocationStep(WhatsappOnboardingSession $session, string $type, array $msg, string $rawText): void
    {
        if ($type === 'location' && isset($msg['location']['latitude'], $msg['location']['longitude'])) {
            $lat = (float) $msg['location']['latitude'];
            $lng = (float) $msg['location']['longitude'];
            $locName = trim((string) ($msg['location']['name'] ?? ''));
            $locAddr = trim((string) ($msg['location']['address'] ?? ''));

            $resolved = $this->resolveLocationFromCoordinates($lat, $lng, trim($locName.' '.$locAddr));

            $session->putData('latitude', $lat);
            $session->putData('longitude', $lng);
            $session->putData('address', $resolved['address']);
            $session->putData('city', $resolved['city']);
            $session->putData('state', $resolved['state']);
            $session->putData('state_code', $resolved['state_code']);
            $session->step = $this->nextIncompleteStep($session, 'sports');
            $session->save();

            $this->sendPromptForCurrentStep($session);

            return;
        }

        $text = trim($rawText);
        if (mb_strlen($text) < 5) {
            $err = Tr::text('invalid_location', $session->language, [], $session->language_label);
            $this->whatsapp->sendText($session->mobile, $err);
            $session->appendMessage('out', $err);

            return;
        }

        $resolved = $this->resolveLocationFromText($text);
        $session->putData('latitude', $resolved['latitude']);
        $session->putData('longitude', $resolved['longitude']);
        $session->putData('address', $resolved['address']);
        $session->putData('city', $resolved['city']);
        $session->putData('state', $resolved['state']);
        $session->putData('state_code', $resolved['state_code']);
        $session->step = $this->nextIncompleteStep($session, 'sports');
        $session->save();

        $this->sendPromptForCurrentStep($session);
    }

    protected function handleSportsStep(WhatsappOnboardingSession $session, string $normalizedText, string $rawText): void
    {
        $sports = $this->availableSports();
        $selectedIds = $this->parseSelectedSportIds($sports, $normalizedText, $rawText);
        if (empty($selectedIds)) {
            $err = Tr::text('invalid_sports', $session->language, [
                'sports_list' => $this->formatSportsList($sports),
            ], $session->language_label);
            $this->whatsapp->sendText($session->mobile, $err);
            $session->appendMessage('out', $err);

            return;
        }

        $session->putData('sport_ids', $selectedIds);
        $session->step = $this->nextIncompleteStep($session, 'hours');
        $session->save();

        $this->sendPromptForCurrentStep($session);
    }

    protected function parseSelectedSportIds($sports, string $normalizedText, string $rawText): array
    {
        $selectedIds = [];
        $upper = strtoupper(trim($normalizedText));

        if ($upper === 'ALL' || str_contains($rawText, 'सर्व') || str_contains($rawText, 'सभी') || str_contains($rawText, 'બધા')) {
            $selectedIds = $sports->pluck('id')->all();
        } else {
            preg_match_all('/\d+/', $normalizedText, $numMatches);
            foreach (($numMatches[0] ?? []) as $numStr) {
                $idx = ((int) $numStr) - 1;
                if (isset($sports[$idx])) {
                    $selectedIds[] = $sports[$idx]->id;
                }
            }

            $keywordAliases = [
                'cricket' => ['cricket', 'box cricket', 'क्रिकेट', 'ક્રિકેટ', 'கிரிக்கெட்', 'క్రికెట్', 'ಕ್ರಿಕೆಟ್'],
                'football' => ['football', 'soccer', 'futsal', 'फुटबॉल', 'फुटबाल', 'ફૂટબોલ', 'கால்பந்து'],
                'pickleball' => ['pickle', 'pickleball', 'पिकलबॉल', 'પિકલબોલ'],
                'badminton' => ['badminton', 'shuttle', 'बॅडमिंटन', 'बैडमिंटन', 'બેડમિન્ટન'],
                'tennis' => ['tennis', 'टेनिस', 'ટેનિસ'],
                'volleyball' => ['volleyball', 'व्हॉलीबॉल', 'वॉलीबॉल'],
            ];

            $lowerInput = mb_strtolower($rawText);
            foreach ($sports as $sport) {
                $sLower = mb_strtolower($sport->name);
                if (str_contains($lowerInput, $sLower)) {
                    $selectedIds[] = $sport->id;

                    continue;
                }
                foreach ($keywordAliases as $canonical => $aliases) {
                    if (str_contains($sLower, $canonical)) {
                        foreach ($aliases as $alias) {
                            if (str_contains($lowerInput, $alias)) {
                                $selectedIds[] = $sport->id;
                                break 2;
                            }
                        }
                    }
                }
            }
        }

        return array_values(array_unique(array_map('intval', $selectedIds)));
    }

    protected function handleHoursStep(WhatsappOnboardingSession $session, string $token, string $normalizedText): void
    {
        $clean = strtolower(trim($token));

        [$from, $to] = match (true) {
            $clean === '1' || $clean === 'hrs_6_23' => ['06:00', '23:00'],
            $clean === '2' || $clean === 'hrs_6_24' => ['06:00', '23:59'],
            $clean === '3' || $clean === 'hrs_5_24' => ['05:00', '23:59'],
            $clean === '4' || $clean === 'hrs_24' || str_contains($clean, '24') => ['00:00', '23:59'],
            default => $this->parseCustomHours($normalizedText) ?? ['06:00', '23:00'],
        };

        $session->putData('open_from', $from);
        $session->putData('open_to', $to);
        $session->step = $this->nextIncompleteStep($session, 'pricing');
        $session->save();

        $this->sendPromptForCurrentStep($session);
    }

    protected function handlePricingStep(WhatsappOnboardingSession $session, string $normalizedText): void
    {
        $cleaned = str_replace(',', '', $normalizedText);
        // If user separated two prices by comma like "800, 1200", keep space before stripping thousands commas
        if (preg_match('/^\s*₹?\s*(\d{2,5})\s*[,\/\-|\s]+\s*₹?\s*(\d{2,5})\s*$/u', trim($normalizedText), $m)) {
            $nums = [(float) $m[1], (float) $m[2]];
        } else {
            preg_match_all('/\d{2,5}(?:\.\d{1,2})?/', $cleaned, $matches);
            $nums = array_map('floatval', $matches[0] ?? []);
        }

        $nums = array_values(array_filter($nums, fn ($n) => $n >= 50 && $n <= 50000));

        if (empty($nums)) {
            $err = Tr::text('invalid_pricing', $session->language, [], $session->language_label);
            $this->whatsapp->sendText($session->mobile, $err);
            $session->appendMessage('out', $err);

            return;
        }

        $weekdayRate = $nums[0];
        $weekendRate = $nums[1] ?? $nums[0];

        $session->putData('weekday_rate', $weekdayRate);
        $session->putData('weekend_rate', $weekendRate);
        $session->step = 'photos';
        $session->save();

        $this->sendPromptForCurrentStep($session);
    }

    protected function handlePhotosStep(
        WhatsappOnboardingSession $session,
        string $type,
        array $msg,
        string $tokenOrText,
        ?string $overrideMediaToken = null
    ): void {
        $photos = (array) $session->getData('photos', []);

        if ($type === 'image') {
            $savedPath = null;
            if (! empty($msg['photo_path'])) {
                $savedPath = (string) $msg['photo_path'];
            } elseif (! empty($msg['image']['id'])) {
                $savedPath = $this->whatsapp->downloadMedia((string) $msg['image']['id'], $overrideMediaToken);
            }

            if ($savedPath) {
                $photos[] = $savedPath;
                $session->putData('photos', $photos);
                $session->save();

                if (count($photos) >= 5) {
                    $this->provisionTurfFromSession($session);

                    return;
                }

                $ack = Tr::text('photo_received', $session->language, [
                    'count' => count($photos),
                    'turf' => $session->getData('turf_name', 'your turf'),
                ], $session->language_label);

                $this->whatsapp->sendInteractiveButtons($session->mobile, $ack, [
                    ['id' => 'cmd_done', 'title' => '✅ Submit Turf'],
                ]);
                $session->appendMessage('out', $ack);

                return;
            }
        }

        $upper = strtoupper(trim($tokenOrText));
        if (in_array($upper, ['CMD_DONE', 'DONE', 'SUBMIT', 'FINISH', 'OK', 'हो', 'पूर्ण', 'सबमिट', 'ડન'], true) && ! empty($photos)) {
            $this->provisionTurfFromSession($session);

            return;
        }

        if (in_array($upper, ['CMD_SKIP', 'SKIP', 'LATER', 'नंतर', 'बाद में', 'પછી'], true)) {
            $this->provisionTurfFromSession($session);

            return;
        }

        $this->sendPromptForCurrentStep($session);
    }

    /**
     * Provision the Turf Owner account, 30-day Free Trial, Location, Turf, Photos, Sports, Slots, Pricing, and GST State!
     */
    public function provisionTurfFromSession(WhatsappOnboardingSession $session): Turf
    {
        $mobile = $session->mobile;
        $ownerName = trim((string) $session->getData('owner_name', $session->profile_name ?: 'Turf Partner'));
        $turfName = trim((string) $session->getData('turf_name', "{$ownerName}'s Turf"));
        $surfaceType = trim((string) $session->getData('surface_type', 'Synthetic'));
        $lat = (float) $session->getData('latitude', 19.0760);
        $lng = (float) $session->getData('longitude', 72.8777);
        $address = trim((string) $session->getData('address', 'India'));
        $city = trim((string) $session->getData('city', 'Mumbai'));
        $stateCode = str_pad((string) $session->getData('state_code', '27'), 2, '0', STR_PAD_LEFT);
        if (! IndianStates::isValid($stateCode)) {
            $stateCode = '27';
        }
        $stateName = IndianStates::name($stateCode) ?? 'Maharashtra';

        $sportIds = array_values(array_filter(array_map('intval', (array) $session->getData('sport_ids', []))));
        if (empty($sportIds)) {
            $sportIds = [$this->availableSports()->first()->id];
        }

        $openFrom = (string) $session->getData('open_from', '06:00');
        $openTo = (string) $session->getData('open_to', '23:00');
        $weekdayRate = (float) $session->getData('weekday_rate', 1000);
        $weekendRate = (float) $session->getData('weekend_rate', $weekdayRate);
        $photos = array_values(array_filter((array) $session->getData('photos', [])));

        $plainPassword = null;
        $isNewUser = false;

        [$user, $turf] = DB::transaction(function () use (
            $mobile,
            $ownerName,
            $turfName,
            $surfaceType,
            $lat,
            $lng,
            $address,
            $city,
            $stateCode,
            $stateName,
            $sportIds,
            $openFrom,
            $openTo,
            $weekdayRate,
            $weekendRate,
            $photos,
            $session,
            &$plainPassword,
            &$isNewUser
        ) {
            $turfAdminRole = Role::firstOrCreate(
                ['name' => 'turf-admin'],
                ['display_name' => 'Turf Admin']
            );

            $user = User::where('mobile', $mobile)
                ->orWhere('mobile', '91'.$mobile)
                ->orWhere('mobile', '+91'.$mobile)
                ->first();

            if (! $user) {
                $isNewUser = true;
                $plainPassword = 'Turf@'.random_int(1000, 9999);
                $emailCandidate = "{$mobile}@owner.turf.infoleena.com";
                if (User::where('email', $emailCandidate)->exists()) {
                    $emailCandidate = "{$mobile}.".Str::lower(Str::random(4)).'@owner.turf.infoleena.com';
                }

                $user = User::create([
                    'name' => $ownerName,
                    'email' => $emailCandidate,
                    'mobile' => $mobile,
                    'password' => Hash::make($plainPassword),
                    'whatsapp_language' => $session->language,
                    'promo_notifications_enabled' => true,
                ]);
            } else {
                $user->update([
                    'name' => $user->name ?: $ownerName,
                    'whatsapp_language' => $session->language,
                ]);
            }

            $user->roles()->syncWithoutDetaching([$turfAdminRole->id]);

            $location = Location::create([
                'user_id' => $user->id,
                'name' => $city !== '' ? "{$turfName} ({$city})" : $turfName,
                'address' => $address,
                'latitude' => $lat,
                'longitude' => $lng,
                'contact_number' => $mobile,
                'email' => $user->email,
            ]);

            $hasPhotos = ! empty($photos);

            $turf = Turf::create([
                'location_id' => $location->id,
                'name' => $turfName,
                'type' => $surfaceType,
                'description' => "Onboarded via WhatsApp ({$session->language_label})",
                'is_active' => true,
                'status' => $hasPhotos ? 'Pending' : 'Draft',
                'onboarded_by' => $user->id,
                'submitted_at' => $hasPhotos ? now() : null,
                'is_online_payment_active' => true,
                'is_pay_at_location_active' => true,
                'is_booking_open' => true,
                'booking_open_days' => 15,
                'is_manager_booking_active' => true,
            ]);

            foreach ($photos as $idx => $photoPath) {
                TurfPhoto::create([
                    'turf_id' => $turf->id,
                    'photo' => $photoPath,
                    'is_active' => true,
                    'sort_order' => $idx + 1,
                ]);
            }

            $turf->sports()->sync($sportIds);

            // Attach slots within operating window
            $matchingSlots = $this->resolveSlotsForWindow($openFrom, $openTo);
            $slotPivot = [];
            foreach ($matchingSlots as $slot) {
                $slotPivot[$slot->id] = ['is_active' => true];
            }
            $turf->slots()->sync($slotPivot);

            // Apply weekday / weekend pricing via TurfPricingService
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

            TurfSetting::updateOrCreate(
                ['turf_id' => $turf->id],
                [
                    'company_name' => $turfName,
                    'company_email' => $user->email,
                    'company_phone' => $mobile,
                    'address' => $address,
                    'city' => $city,
                    'state' => $stateName,
                    'state_code' => $stateCode,
                    'country' => 'India',
                    'is_gst_billing_active' => false,
                    'gst_pricing_type' => 'included',
                    'gst_percentage' => 18.00,
                ]
            );

            $session->update([
                'user_id' => $user->id,
                'turf_id' => $turf->id,
                'step' => 'completed',
                'status' => 'completed',
                'completed_at' => now(),
                'last_interaction_at' => now(),
            ]);

            return [$user, $turf];
        });

        // Start 30-day Free Trial outside transaction (triggers non-blocking CRM sync)
        $user->startTurfOwnerTrial();

        $stageNote = $turf->status === 'Pending'
            ? "Completed WhatsApp Turf Onboarding ({$session->language_label}) — Submitted for Verification"
            : "Completed WhatsApp Turf Onboarding ({$session->language_label}) — Draft Created (Photo Pending)";
        CrmLeadSyncService::syncTurfOwner($user, $turf, $stageNote);

        // Notify SaaS Admins if submitted for verification
        if ($turf->status === 'Pending') {
            try {
                $admins = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['saas-admin', 'marketing']))->get();
                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new TurfSubmittedForVerification($turf));
                }
            } catch (\Throwable $e) {
                Log::warning('Failed notifying admins of WhatsApp-submitted turf: '.$e->getMessage());
            }
        }

        // Send celebratory completion WhatsApp message in the owner's preferred language!
        $passwordLine = ($isNewUser && $plainPassword)
            ? "\n• Password: *{$plainPassword}*"
            : "\n• _(Log in with your existing password or WhatsApp OTP)_";

        $tplKey = $turf->status === 'Pending' ? 'completed_pending' : 'completed_draft';
        $finalMsg = Tr::text($tplKey, $session->language, [
            'name' => $user->name,
            'turf' => $turf->name,
            'login_url' => $turf->status === 'Pending' ? url('/login') : url("/turf/onboarding?turf={$turf->id}&step=3"),
            'mobile' => $mobile,
            'password_line' => $passwordLine,
            'qr_url' => $turf->qrUrl(),
        ], $session->language_label);

        $this->whatsapp->sendText($mobile, $finalMsg);
        $session->appendMessage('out', $finalMsg);

        return $turf;
    }

    /**
     * Send localized WhatsApp notification when a Turf's verification status changes (Approved / Rejected / Hold).
     */
    public function sendVerificationStatusWhatsApp(Turf $turf, string $status): void
    {
        $turf->loadMissing(['location.user']);
        $owner = $turf->location?->user;
        if (! $owner || empty($owner->mobile)) {
            return;
        }

        $lang = $owner->whatsapp_language
            ?: WhatsappOnboardingSession::where('mobile', WhatsAppService::normalizeTenDigit($owner->mobile))->latest('id')->value('language')
            ?: 'en';
        $langLabel = Tr::LABELS[$lang] ?? $lang;

        if ($status === 'Approved') {
            $body = Tr::text('turf_approved', $lang, [
                'name' => $owner->name ?: 'Partner',
                'turf' => $turf->name,
                'qr_url' => $turf->qrUrl(),
                'login_url' => url('/login'),
            ], $langLabel);
        } else {
            $body = Tr::text('turf_status_update', $lang, [
                'name' => $owner->name ?: 'Partner',
                'turf' => $turf->name,
                'status' => $status,
                'login_url' => url('/login'),
            ], $langLabel);
        }

        $this->whatsapp->sendText($owner->mobile, $body);
    }

    /**
     * Send 1 gentle localized WhatsApp nudge to sessions idle for > $idleMinutes.
     */
    public function sendIdleNudges(int $idleMinutes = 180): int
    {
        $cutoff = now()->subMinutes($idleMinutes);
        $sessions = WhatsappOnboardingSession::where('status', 'active')
            ->whereNull('nudge_sent_at')
            ->whereNotIn('step', ['language', 'home_menu', 'select_turf', 'update_menu'])
            ->where('step', 'not like', 'edit_%')
            ->where('last_interaction_at', '<=', $cutoff)
            ->where('last_interaction_at', '>=', now()->subHours(23)) // Stay inside Meta's 24h free reply window
            ->get();

        $sent = 0;
        foreach ($sessions as $session) {
            if (! $this->hasOpen24HourWindow($session->mobile)) {
                continue;
            }

            $msg = Tr::text('idle_nudge', $session->language, [
                'name' => $session->getData('owner_name', $session->profile_name ?: 'Partner'),
                'turf' => $session->getData('turf_name', 'your turf'),
                'step' => ucfirst(str_replace('_', ' ', $session->step)),
                'onboarding_url' => url('/register'),
            ], $session->language_label);

            $res = $this->whatsapp->sendText($session->mobile, $msg);
            if (! empty($res['ok'])) {
                $session->nudge_sent_at = now();
                $session->save();
                $session->appendMessage('out', $msg, 'nudge');
                $sent++;
            }
        }

        return $sent;
    }

    protected function promptLanguagePicker(WhatsappOnboardingSession $session): array
    {
        $body = Tr::text('welcome_pick_lang', 'en');
        $rows = array_map(fn ($item) => [
            'id' => $item['id'],
            'title' => $item['title'],
            'description' => $item['description'],
        ], Tr::SUPPORTED_LIST);

        $res = $this->whatsapp->sendInteractiveList($session->mobile, $body, '🌐 Choose Language', $rows);
        $session->appendMessage('out', $body, 'list');

        return $res;
    }

    public function sendPromptForCurrentStep(WhatsappOnboardingSession $session): array
    {
        $lang = $session->language ?: 'en';
        $label = $session->language_label ?: (Tr::LABELS[$lang] ?? 'English');
        $mobile = $session->mobile;

        $exitHint = Tr::text('exit_footer_hint', $lang, [], $label);

        switch ($session->step) {
            case 'home_menu':
                return $this->promptHomeMenu($session);

            case 'owner_name':
                $suggested = trim((string) $session->getData('suggested_name', ''));
                $hint = $suggested !== '' ? "\n_(Tap below to use *{$suggested}*, or type your name)_" : '';
                $body = Tr::text('ask_owner_name', $lang, ['suggested_hint' => $hint], $label).$exitHint;
                $buttons = [];
                if ($suggested !== '') {
                    $buttons[] = ['id' => 'use_suggested_name', 'title' => '✅ '.mb_substr($suggested, 0, 17)];
                }
                $buttons[] = ['id' => 'cmd_exit', 'title' => '❌ Exit Setup'];
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, $buttons);
                $session->appendMessage('out', $body);

                return $res;

            case 'turf_name':
                $body = Tr::text('ask_turf_name', $lang, [
                    'name' => $session->getData('owner_name', 'Partner'),
                ], $label).$exitHint;
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'cmd_exit', 'title' => '❌ Exit Setup'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'surface_type':
                $body = Tr::text('ask_surface_type', $lang, [
                    'turf' => $session->getData('turf_name', 'your turf'),
                ], $label).$exitHint;
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'surf_synthetic', 'title' => '1. Synthetic'],
                    ['id' => 'surf_mat', 'title' => '2. Cricket Mat'],
                    ['id' => 'surf_natural', 'title' => '3. Natural Grass'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'location':
                $body = Tr::text('ask_location', $lang, [
                    'turf' => $session->getData('turf_name', 'your turf'),
                ], $label).$exitHint;
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'cmd_exit', 'title' => '❌ Exit Setup'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'sports':
                $sports = $this->availableSports();
                $body = Tr::text('ask_sports', $lang, [
                    'turf' => $session->getData('turf_name', 'your turf'),
                    'sports_list' => $this->formatSportsList($sports),
                ], $label).$exitHint;
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'cmd_exit', 'title' => '❌ Exit Setup'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'hours':
                $body = Tr::text('ask_hours', $lang, [
                    'turf' => $session->getData('turf_name', 'your turf'),
                ], $label).$exitHint;
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'hrs_6_23', 'title' => '1. 6 AM - 11 PM'],
                    ['id' => 'hrs_6_24', 'title' => '2. 6 AM - 12 AM'],
                    ['id' => 'hrs_24', 'title' => '4. Open 24 Hours'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'pricing':
                $body = Tr::text('ask_pricing', $lang, [], $label).$exitHint;
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'cmd_exit', 'title' => '❌ Exit Setup'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'photos':
                $body = Tr::text('ask_photos', $lang, [
                    'turf' => $session->getData('turf_name', 'your turf'),
                ], $label).$exitHint;
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'cmd_skip', 'title' => '⏭ Skip Photos'],
                    ['id' => 'cmd_exit', 'title' => '❌ Exit Setup'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'select_turf':
                return $this->promptSelectTurf($session);

            case 'update_menu':
                return $this->promptUpdateMenu($session);

            case 'edit_pricing':
                $body = Tr::text('ask_pricing', $lang, [], $label);
                $res = $this->whatsapp->sendText($mobile, $body);
                $session->appendMessage('out', $body);

                return $res;

            case 'edit_hours':
                $turf = $this->resolveEditableTurf($session);
                $body = Tr::text('ask_hours', $lang, [
                    'turf' => $turf?->name ?? 'your turf',
                ], $label);
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'hrs_6_23', 'title' => '1. 6 AM - 11 PM'],
                    ['id' => 'hrs_6_24', 'title' => '2. 6 AM - 12 AM'],
                    ['id' => 'hrs_24', 'title' => '4. Open 24 Hours'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'edit_photos':
                $turf = $this->resolveEditableTurf($session);
                $body = Tr::text('edit_photos_prompt', $lang, [
                    'turf' => $turf?->name ?? 'your turf',
                    'count' => $turf ? $turf->photos()->where('is_active', true)->count() : 0,
                ], $label);
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'cmd_clear_photos', 'title' => '🗑 Clear Old Photos'],
                    ['id' => 'cmd_update', 'title' => '↩ Back to Menu'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'edit_location':
                $turf = $this->resolveEditableTurf($session);
                $body = Tr::text('ask_location', $lang, [
                    'turf' => $turf?->name ?? 'your turf',
                ], $label);
                $res = $this->whatsapp->sendText($mobile, $body);
                $session->appendMessage('out', $body);

                return $res;

            case 'edit_sports':
                $turf = $this->resolveEditableTurf($session);
                $sports = $this->availableSports();
                $body = Tr::text('ask_sports', $lang, [
                    'turf' => $turf?->name ?? 'your turf',
                    'sports_list' => $this->formatSportsList($sports),
                ], $label);
                $res = $this->whatsapp->sendText($mobile, $body);
                $session->appendMessage('out', $body);

                return $res;

            case 'edit_name':
                $turf = $this->resolveEditableTurf($session);
                $currentName = $turf?->name ?? 'Your Turf';
                $body = Tr::text('ask_turf_name', $lang, [
                    'name' => $session->user?->name ?? ($session->getData('owner_name', 'Partner')),
                ], $label)."\n_(Or tap below to keep *{$currentName}*)_";
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'keep_current_name', 'title' => 'Keep Current Name'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'edit_surface':
                $turf = $this->resolveEditableTurf($session);
                $body = Tr::text('ask_surface_type', $lang, [
                    'turf' => $session->getData('pending_edit_name') ?: ($turf?->name ?? 'your turf'),
                ], $label);
                $res = $this->whatsapp->sendInteractiveButtons($mobile, $body, [
                    ['id' => 'surf_synthetic', 'title' => '1. Synthetic'],
                    ['id' => 'surf_mat', 'title' => '2. Cricket Mat'],
                    ['id' => 'surf_natural', 'title' => '3. Natural Grass'],
                ]);
                $session->appendMessage('out', $body);

                return $res;

            case 'edit_payout':
                $turf = $this->resolveEditableTurf($session);
                $body = Tr::text('edit_payout_prompt', $lang, [
                    'turf' => $turf?->name ?? 'your turf',
                ], $label);
                $res = $this->whatsapp->sendText($mobile, $body);
                $session->appendMessage('out', $body);

                return $res;

            default:
                return $this->promptLanguagePicker($session);
        }
    }

    protected function findOwnerByMobile(string $mobile): ?User
    {
        $mobile = WhatsAppService::normalizeTenDigit($mobile);
        if (strlen($mobile) < 10) {
            return null;
        }

        $tail = substr($mobile, -5);
        $candidates = User::with('roles')
            ->where(function ($q) use ($mobile, $tail) {
                $q->whereIn('mobile', [$mobile, '0'.$mobile, '91'.$mobile, '+91'.$mobile])
                    ->orWhere('mobile', 'like', '%'.$tail);
            })
            ->get()
            ->filter(fn (User $u) => WhatsAppService::normalizeTenDigit((string) $u->mobile) === $mobile)
            ->values();

        if ($candidates->count() <= 1) {
            return $candidates->first();
        }

        return $candidates->first(fn (User $u) => $u->manageableTurfs()->exists())
            ?? $candidates->first(fn (User $u) => $u->hasAnyRole(['turf-admin', 'saas-admin', 'manager']))
            ?? $candidates->first();
    }

    protected function ownerTurfs(?User $owner, ?WhatsappOnboardingSession $session = null)
    {
        $ids = [];
        $mobile = WhatsAppService::normalizeTenDigit((string) ($session?->mobile ?: ($owner?->mobile ?? '')));

        if ($owner) {
            $ids = array_merge(
                $ids,
                $owner->manageableTurfs()->pluck('turfs.id')->all(),
                Turf::where('onboarded_by', $owner->id)->pluck('id')->all()
            );
        }

        if (strlen($mobile) === 10) {
            $tail = substr($mobile, -5);

            $matchingLocIds = Location::where('contact_number', 'like', '%'.$tail)
                ->get(['id', 'contact_number'])
                ->filter(fn (Location $l) => WhatsAppService::normalizeTenDigit((string) $l->contact_number) === $mobile)
                ->pluck('id')
                ->all();

            if (! empty($matchingLocIds)) {
                $ids = array_merge($ids, Turf::whereIn('location_id', $matchingLocIds)->pluck('id')->all());
            }

            $matchingSettingTurfIds = TurfSetting::where('company_phone', 'like', '%'.$tail)
                ->get(['turf_id', 'company_phone'])
                ->filter(fn (TurfSetting $ts) => WhatsAppService::normalizeTenDigit((string) $ts->company_phone) === $mobile)
                ->pluck('turf_id')
                ->all();

            if (! empty($matchingSettingTurfIds)) {
                $ids = array_merge($ids, $matchingSettingTurfIds);
            }

            $sessionTurfIds = WhatsappOnboardingSession::where('mobile', $mobile)
                ->whereNotNull('turf_id')
                ->pluck('turf_id')
                ->all();

            if (! empty($sessionTurfIds)) {
                $ids = array_merge($ids, $sessionTurfIds);
            }
        }

        if ($session && $session->turf_id) {
            $ids[] = $session->turf_id;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) {
            return collect();
        }

        return Turf::with(['location', 'photos', 'sports', 'slots'])
            ->whereIn('id', $ids)
            ->orderByDesc('id')
            ->get();
    }

    protected function editableTurfsForOwner(?User $owner, ?WhatsappOnboardingSession $session = null)
    {
        $owned = $this->ownerTurfs($owner, $session);
        if ($owned->isNotEmpty()) {
            return $owned;
        }

        // Allow SaaS Admins with no personal turf to inspect & update platform turfs via WhatsApp Update Menu
        if ($owner && $owner->hasRole('saas-admin')) {
            return Turf::with(['location', 'photos', 'sports', 'slots'])
                ->orderByDesc('id')
                ->limit(9)
                ->get();
        }

        return collect();
    }

    protected function resolveEditableTurf(WhatsappOnboardingSession $session): ?Turf
    {
        if ($session->turf_id) {
            $t = Turf::with(['location.user', 'photos', 'sports', 'slots', 'turfSetting'])->find($session->turf_id);
            if ($t) {
                return $t;
            }
        }

        $owner = $session->user ?: $this->findOwnerByMobile($session->mobile);
        $first = $this->editableTurfsForOwner($owner, $session)->first();
        if ($first) {
            $session->turf_id = $first->id;
            $session->user_id = $owner?->id ?? $session->user_id;
            $session->save();
        }

        return $first;
    }

    protected function summarizeTurfRates(Turf $turf): string
    {
        $wiz = is_array($turf->pricing_wizard_data) ? $turf->pricing_wizard_data : [];
        if (($wiz['sameRateThroughoutWeek'] ?? '') === 'yes' && ! empty($wiz['flatRateAll'])) {
            return '₹'.number_format((float) $wiz['flatRateAll'], 0).'/hr';
        }
        if (! empty($wiz['dayGroups']) && count($wiz['dayGroups']) >= 2) {
            $wd = $wiz['dayGroups'][0]['flatRate'] ?? null;
            $we = $wiz['dayGroups'][1]['flatRate'] ?? null;
            if ($wd && $we) {
                return '₹'.number_format((float) $wd, 0).' Mon–Fri / ₹'.number_format((float) $we, 0).' Sat–Sun';
            }
        }

        $firstSlot = $turf->slots()->wherePivot('is_active', true)->first();
        if ($firstSlot && $firstSlot->pivot->mon) {
            $mon = (float) $firstSlot->pivot->mon;
            $sat = (float) ($firstSlot->pivot->sat ?? $mon);

            return abs($mon - $sat) < 0.01
                ? '₹'.number_format($mon, 0).'/slot'
                : '₹'.number_format($mon, 0).' Mon–Fri / ₹'.number_format($sat, 0).' Sat–Sun';
        }

        return 'Not set';
    }

    protected function promptSelectTurf(WhatsappOnboardingSession $session): array
    {
        $owner = $session->user ?: $this->findOwnerByMobile($session->mobile);
        $turfs = $this->editableTurfsForOwner($owner, $session)->values();

        if ($turfs->isEmpty()) {
            $session->step = 'owner_name';
            $session->save();

            return $this->sendPromptForCurrentStep($session);
        }

        $lines = [];
        $rows = [];
        foreach ($turfs->take(9) as $idx => $t) {
            $num = $idx + 1;
            $lines[] = "{$num}. *{$t->name}* ({$t->status})";
            $rows[] = [
                'id' => 'pick_turf_'.$t->id,
                'title' => mb_substr("{$num}. {$t->name}", 0, 24),
                'description' => "Status: {$t->status} · ".$this->summarizeTurfRates($t),
            ];
        }
        $rows[] = [
            'id' => 'cmd_new',
            'title' => '➕ Add New Turf',
            'description' => 'Onboard another turf or court',
        ];

        $body = Tr::text('select_turf_prompt', $session->language, [
            'name' => $owner?->name ?? ($session->getData('owner_name', 'Partner')),
            'turfs_list' => implode("\n", $lines),
        ], $session->language_label);

        $res = $this->whatsapp->sendInteractiveList($session->mobile, $body, '🏟️ Select Turf', $rows);
        $session->appendMessage('out', $body, 'list');

        return $res;
    }

    protected function promptUpdateMenu(WhatsappOnboardingSession $session): array
    {
        $turf = $this->resolveEditableTurf($session);
        if (! $turf) {
            $session->step = 'owner_name';
            $session->save();

            return $this->sendPromptForCurrentStep($session);
        }

        $isOpen = (bool) $turf->is_booking_open;
        $rows = Tr::updateMenuRows($isOpen);

        $owner = $session->user ?: $this->findOwnerByMobile($session->mobile);
        if ($this->editableTurfsForOwner($owner, $session)->count() > 1) {
            // Replace last language item with Switch Turf so all 10 slots fit WhatsApp's 10-row list limit
            $rows[9] = [
                'id' => 'cmd_switch_turf',
                'title' => '🔄 Switch Turf',
                'description' => 'Choose another turf to edit',
            ];
        }

        $body = Tr::text('update_menu_body', $session->language, [
            'turf' => $turf->name,
            'status' => $turf->status,
            'rate_summary' => $this->summarizeTurfRates($turf),
            'photos_count' => $turf->photos()->where('is_active', true)->count(),
            'booking_state' => $isOpen ? 'OPEN 🟢' : 'PAUSED ⏸️',
            'qr_url' => $turf->qrUrl(),
            'toggle_booking_label' => $isOpen ? 'Pause Online Bookings' : 'Resume Online Bookings',
        ], $session->language_label);

        $res = $this->whatsapp->sendInteractiveList($session->mobile, $body, '✏️ Update Turf', $rows);
        $session->appendMessage('out', $body, 'list');

        return $res;
    }

    protected function handleSelectTurfStep(WhatsappOnboardingSession $session, string $tokenOrText): void
    {
        $owner = $session->user ?: $this->findOwnerByMobile($session->mobile);
        $turfs = $this->editableTurfsForOwner($owner, $session)->values();

        $clean = strtolower(trim($tokenOrText));
        if (str_starts_with($clean, 'pick_turf_')) {
            $pickedId = (int) substr($clean, strlen('pick_turf_'));
            $picked = $turfs->firstWhere('id', $pickedId);
            if ($picked) {
                $session->turf_id = $picked->id;
                $session->step = 'update_menu';
                $session->save();
                $this->sendPromptForCurrentStep($session);

                return;
            }
        }

        if (preg_match('/^\d+$/', $clean)) {
            $idx = ((int) $clean) - 1;
            if (isset($turfs[$idx])) {
                $session->turf_id = $turfs[$idx]->id;
                $session->step = 'update_menu';
                $session->save();
                $this->sendPromptForCurrentStep($session);

                return;
            }
        }

        $this->promptSelectTurf($session);
    }

    protected function handleUpdateMenuStep(WhatsappOnboardingSession $session, string $tokenOrText, string $rawText): void
    {
        $turf = $this->resolveEditableTurf($session);
        if (! $turf) {
            $this->promptSelectTurf($session);

            return;
        }

        $clean = mb_strtolower(trim($tokenOrText));
        $combined = mb_strtolower(trim($tokenOrText.' '.$rawText));

        $targetStep = match (true) {
            $clean === '1' || $clean === 'edit_pricing' || str_contains($combined, 'pric') || str_contains($combined, 'rate') || str_contains($combined, 'रेट') || str_contains($combined, 'दर') || str_contains($combined, 'ભાવ') => 'edit_pricing',
            $clean === '2' || $clean === 'edit_hours' || str_contains($combined, 'hour') || str_contains($combined, 'time') || str_contains($combined, 'timing') || str_contains($combined, 'वेळ') || str_contains($combined, 'समय') || str_contains($combined, 'સમય') => 'edit_hours',
            $clean === '3' || $clean === 'edit_photos' || str_contains($combined, 'photo') || str_contains($combined, 'image') || str_contains($combined, 'फोटो') || str_contains($combined, 'ફોટા') => 'edit_photos',
            $clean === '4' || $clean === 'edit_location' || str_contains($combined, 'locat') || str_contains($combined, 'address') || str_contains($combined, 'pin') || str_contains($combined, 'लोकेशन') || str_contains($combined, 'पत्ता') => 'edit_location',
            $clean === '5' || $clean === 'edit_sports' || str_contains($combined, 'sport') || str_contains($combined, 'खेळ') || str_contains($combined, 'स्पोर्ट') => 'edit_sports',
            $clean === '6' || $clean === 'edit_details' || str_contains($combined, 'name') || str_contains($combined, 'rename') || str_contains($combined, 'surface') || str_contains($combined, 'नाव') || str_contains($combined, 'नाम') => 'edit_name',
            $clean === '7' || $clean === 'edit_payout' || str_contains($combined, 'upi') || str_contains($combined, 'bank') || str_contains($combined, 'payout') || str_contains($combined, 'बँक') || str_contains($combined, 'बैंक') => 'edit_payout',
            $clean === '8' || $clean === 'edit_toggle_booking' || str_contains($combined, 'pause') || str_contains($combined, 'resume') => 'toggle_booking_now',
            $clean === '9' || $clean === 'cmd_new' => 'start_new_turf',
            $clean === 'cmd_switch_turf' => 'select_turf',
            default => null,
        };

        if ($targetStep === 'start_new_turf') {
            $session->update(['status' => 'completed', 'step' => 'completed']);
            $fresh = $this->createFreshSession($session->mobile, $session->profile_name, $session->language, $session->language_label, true);
            $this->sendPromptForCurrentStep($fresh);

            return;
        }

        if ($targetStep === 'toggle_booking_now') {
            $newOpenState = ! (bool) $turf->is_booking_open;
            $turf->update(['is_booking_open' => $newOpenState]);
            $this->finishTurfFieldUpdate(
                $session,
                $turf,
                $newOpenState ? 'Online Bookings (OPEN 🟢)' : 'Online Bookings (PAUSED ⏸️)'
            );

            return;
        }

        if ($targetStep) {
            if ($targetStep === 'edit_photos') {
                $session->putData('edit_photos_added', 0);
            }
            $session->step = $targetStep;
            $session->save();
            $this->sendPromptForCurrentStep($session);

            return;
        }

        $this->promptUpdateMenu($session);
    }

    protected function handleEditPricingStep(WhatsappOnboardingSession $session, string $normalizedText): void
    {
        $turf = $this->resolveEditableTurf($session);
        if (! $turf) {
            return;
        }

        $cleaned = str_replace(',', '', $normalizedText);
        if (preg_match('/^\s*₹?\s*(\d{2,5})\s*[,\/\-|\s]+\s*₹?\s*(\d{2,5})\s*$/u', trim($normalizedText), $m)) {
            $nums = [(float) $m[1], (float) $m[2]];
        } else {
            preg_match_all('/\d{2,5}(?:\.\d{1,2})?/', $cleaned, $matches);
            $nums = array_map('floatval', $matches[0] ?? []);
        }

        $nums = array_values(array_filter($nums, fn ($n) => $n >= 50 && $n <= 50000));
        if (empty($nums)) {
            $err = Tr::text('invalid_pricing', $session->language, [], $session->language_label);
            $this->whatsapp->sendText($session->mobile, $err);
            $session->appendMessage('out', $err);

            return;
        }

        $weekdayRate = $nums[0];
        $weekendRate = $nums[1] ?? $nums[0];

        if ($turf->slots()->wherePivot('is_active', true)->count() === 0) {
            $slots = $this->resolveSlotsForWindow('06:00', '23:00');
            $pivot = [];
            foreach ($slots as $s) {
                $pivot[$s->id] = ['is_active' => true];
            }
            $turf->slots()->sync($pivot);
        }

        $this->applyWeekdayWeekendPricing($turf, $weekdayRate, $weekendRate);

        $summary = abs($weekdayRate - $weekendRate) < 0.01
            ? "Hourly Pricing (₹{$weekdayRate}/hr)"
            : "Hourly Pricing (₹{$weekdayRate} Mon–Fri / ₹{$weekendRate} Sat–Sun)";

        $this->finishTurfFieldUpdate($session, $turf->fresh(), $summary);
    }

    protected function handleEditHoursStep(WhatsappOnboardingSession $session, string $token, string $normalizedText): void
    {
        $turf = $this->resolveEditableTurf($session);
        if (! $turf) {
            return;
        }

        $clean = strtolower(trim($token));
        [$from, $to] = match (true) {
            $clean === '1' || $clean === 'hrs_6_23' => ['06:00', '23:00'],
            $clean === '2' || $clean === 'hrs_6_24' => ['06:00', '23:59'],
            $clean === '3' || $clean === 'hrs_5_24' => ['05:00', '23:59'],
            $clean === '4' || $clean === 'hrs_24' || str_contains($clean, '24') => ['00:00', '23:59'],
            default => $this->parseCustomHours($normalizedText) ?? ['06:00', '23:00'],
        };

        // Read existing rates before syncing new slot window so prices carry over seamlessly
        $existingSlot = $turf->slots()->wherePivot('is_active', true)->first();
        $weekdayRate = (float) ($existingSlot?->pivot?->mon ?: 1000);
        $weekendRate = (float) ($existingSlot?->pivot?->sat ?: $weekdayRate);

        $matchingSlots = $this->resolveSlotsForWindow($from, $to);
        $slotPivot = [];
        foreach ($matchingSlots as $slot) {
            $slotPivot[$slot->id] = ['is_active' => true];
        }
        $turf->slots()->sync($slotPivot);

        $this->applyWeekdayWeekendPricing($turf, $weekdayRate, $weekendRate);

        $this->finishTurfFieldUpdate($session, $turf->fresh(), "Operating Hours ({$from} – {$to})");
    }

    protected function handleEditPhotosStep(
        WhatsappOnboardingSession $session,
        string $type,
        array $msg,
        string $tokenOrText,
        ?string $overrideMediaToken = null
    ): void {
        $turf = $this->resolveEditableTurf($session);
        if (! $turf) {
            return;
        }

        $upper = strtoupper(trim($tokenOrText));

        if (in_array($upper, ['CLEAR', 'CMD_CLEAR_PHOTOS'], true)) {
            foreach ($turf->photos()->get() as $oldPhoto) {
                $oldPhoto->delete();
            }
            $ack = Tr::text('edit_photos_cleared', $session->language, ['turf' => $turf->name], $session->language_label);
            $this->whatsapp->sendText($session->mobile, $ack);
            $session->appendMessage('out', $ack);

            return;
        }

        if ($type === 'image') {
            $savedPath = null;
            if (! empty($msg['photo_path'])) {
                $savedPath = (string) $msg['photo_path'];
            } elseif (! empty($msg['image']['id'])) {
                $savedPath = $this->whatsapp->downloadMedia((string) $msg['image']['id'], $overrideMediaToken);
            }

            if ($savedPath) {
                $maxSort = (int) $turf->photos()->max('sort_order');
                TurfPhoto::create([
                    'turf_id' => $turf->id,
                    'photo' => $savedPath,
                    'is_active' => true,
                    'sort_order' => $maxSort + 1,
                ]);

                $addedCount = ((int) $session->getData('edit_photos_added', 0)) + 1;
                $session->putData('edit_photos_added', $addedCount);
                $session->save();

                $totalPhotos = $turf->photos()->where('is_active', true)->count();
                $ack = Tr::text('photo_received', $session->language, [
                    'count' => $totalPhotos,
                    'turf' => $turf->name,
                ], $session->language_label);

                $this->whatsapp->sendInteractiveButtons($session->mobile, $ack, [
                    ['id' => 'cmd_done', 'title' => '✅ Done'],
                ]);
                $session->appendMessage('out', $ack);

                return;
            }
        }

        if (in_array($upper, ['CMD_DONE', 'DONE', 'SUBMIT', 'FINISH', 'OK', 'हो', 'पूर्ण', 'सबमिट', 'ડન'], true)) {
            $this->finishTurfFieldUpdate($session, $turf->fresh(), 'Turf Photos');

            return;
        }

        $this->sendPromptForCurrentStep($session);
    }

    protected function handleEditLocationStep(WhatsappOnboardingSession $session, string $type, array $msg, string $rawText): void
    {
        $turf = $this->resolveEditableTurf($session);
        if (! $turf) {
            return;
        }

        if ($type === 'location' && isset($msg['location']['latitude'], $msg['location']['longitude'])) {
            $lat = (float) $msg['location']['latitude'];
            $lng = (float) $msg['location']['longitude'];
            $locText = trim(((string) ($msg['location']['name'] ?? '')).' '.((string) ($msg['location']['address'] ?? '')));
            $resolved = array_merge($this->resolveLocationFromCoordinates($lat, $lng, $locText), [
                'latitude' => $lat,
                'longitude' => $lng,
            ]);
        } else {
            $text = trim($rawText);
            if (mb_strlen($text) < 5) {
                $err = Tr::text('invalid_location', $session->language, [], $session->language_label);
                $this->whatsapp->sendText($session->mobile, $err);
                $session->appendMessage('out', $err);

                return;
            }
            $resolved = $this->resolveLocationFromText($text);
        }

        if ($turf->location) {
            $turf->location->update([
                'name' => $resolved['city'] !== '' ? "{$turf->name} ({$resolved['city']})" : $turf->name,
                'address' => $resolved['address'],
                'latitude' => $resolved['latitude'],
                'longitude' => $resolved['longitude'],
            ]);
        }

        $setting = TurfSetting::firstOrCreate(
            ['turf_id' => $turf->id],
            ['country' => 'India', 'is_gst_billing_active' => false, 'gst_pricing_type' => 'included', 'gst_percentage' => 18.00]
        );
        $settingUpdates = [
            'address' => $resolved['address'],
            'city' => $resolved['city'],
        ];
        if (empty($setting->gst_number) && IndianStates::isValid($resolved['state_code'])) {
            $settingUpdates['state'] = $resolved['state'];
            $settingUpdates['state_code'] = $resolved['state_code'];
        }
        $setting->update($settingUpdates);

        $this->finishTurfFieldUpdate($session, $turf->fresh(), "Location ({$resolved['city']})");
    }

    protected function handleEditSportsStep(WhatsappOnboardingSession $session, string $normalizedText, string $rawText): void
    {
        $turf = $this->resolveEditableTurf($session);
        if (! $turf) {
            return;
        }

        $sports = $this->availableSports();
        $selectedIds = $this->parseSelectedSportIds($sports, $normalizedText, $rawText);

        if (empty($selectedIds)) {
            $err = Tr::text('invalid_sports', $session->language, [
                'sports_list' => $this->formatSportsList($sports),
            ], $session->language_label);
            $this->whatsapp->sendText($session->mobile, $err);
            $session->appendMessage('out', $err);

            return;
        }

        $turf->sports()->sync($selectedIds);
        $names = Sport::whereIn('id', $selectedIds)->pluck('name')->implode(', ');

        $this->finishTurfFieldUpdate($session, $turf->fresh(), "Sports ({$names})");
    }

    protected function handleEditNameStep(WhatsappOnboardingSession $session, string $interactiveId, string $rawText): void
    {
        $turf = $this->resolveEditableTurf($session);
        if (! $turf) {
            return;
        }

        if ($interactiveId === 'keep_current_name' || strtoupper(trim($rawText)) === 'KEEP') {
            $newName = $turf->name;
        } else {
            $newName = trim(preg_replace('/\s+/', ' ', $rawText));
            if (mb_strlen($newName) < 2) {
                $this->sendPromptForCurrentStep($session);

                return;
            }
        }

        $session->putData('pending_edit_name', $newName);
        $session->step = 'edit_surface';
        $session->save();

        $this->sendPromptForCurrentStep($session);
    }

    protected function handleEditSurfaceStep(WhatsappOnboardingSession $session, string $token, string $rawText): void
    {
        $turf = $this->resolveEditableTurf($session);
        if (! $turf) {
            return;
        }

        $check = strtolower(trim($token.' '.$rawText));
        $surface = match (true) {
            str_contains($check, 'surf_synthetic') || trim($token) === '1' || str_contains($check, 'synthetic') || str_contains($check, 'सिंथेटिक') || str_contains($check, 'સિન્થેટિક') => 'Synthetic',
            str_contains($check, 'surf_mat') || trim($token) === '2' || str_contains($check, 'mat') || str_contains($check, 'मॅट') || str_contains($check, 'मैट') || str_contains($check, 'મેટ') => 'Mat',
            str_contains($check, 'surf_natural') || trim($token) === '3' || str_contains($check, 'natural') || str_contains($check, 'grass') || str_contains($check, 'घास') || str_contains($check, 'गवत') || str_contains($check, 'ઘાસ') => 'Natural',
            str_contains($check, 'surf_indoor') || trim($token) === '4' || str_contains($check, 'indoor') || str_contains($check, 'इनडोर') || str_contains($check, 'इनडोअर') || str_contains($check, 'ઇન્ડોર') => 'Indoor',
            default => $turf->type ?: 'Synthetic',
        };

        $newName = trim((string) ($session->getData('pending_edit_name') ?: $turf->name));
        $session->putData('pending_edit_name', null);

        $turf->update([
            'name' => $newName,
            'type' => $surface,
        ]);
        $turf->turfSetting?->update(['company_name' => $newName]);

        $this->finishTurfFieldUpdate($session, $turf->fresh(), "Turf Details ({$newName} · {$surface})");
    }

    protected function handleEditPayoutStep(WhatsappOnboardingSession $session, string $rawText): void
    {
        $turf = $this->resolveEditableTurf($session);
        $owner = $turf?->owner() ?? $session->user ?? $this->findOwnerByMobile($session->mobile);
        if (! $turf || ! $owner) {
            return;
        }

        $trimmed = trim($rawText);

        // Case 1: UPI ID (e.g. rahul@okaxis)
        if (preg_match('/^([a-zA-Z0-9.\-_]{2,120}@[a-zA-Z0-9]{2,64})$/', $trimmed, $m)) {
            $upi = strtolower($m[1]);
            $owner->update([
                'payout_method' => 'upi',
                'upi_id' => $upi,
                'razorpay_fund_account_id' => null,
            ]);

            $this->finishTurfFieldUpdate($session, $turf, "UPI Payout ({$upi})");

            return;
        }

        // Case 2: Bank Account / IFSC / Optional Account Holder Name
        $parts = array_values(array_filter(array_map('trim', preg_split('/[\/,|]+/', $trimmed))));
        if (count($parts) >= 2) {
            $accNo = preg_replace('/\s+/', '', $parts[0]);
            $ifsc = strtoupper(preg_replace('/\s+/', '', $parts[1]));
            $holder = $parts[2] ?? $owner->name;

            if (preg_match('/^\d{8,20}$/', $accNo) && preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
                $owner->update([
                    'payout_method' => 'bank',
                    'bank_account_number' => $accNo,
                    'bank_ifsc' => $ifsc,
                    'bank_account_name' => $holder,
                    'razorpay_fund_account_id' => null,
                ]);

                $maskedAcc = '••••'.substr($accNo, -4);
                $this->finishTurfFieldUpdate($session, $turf, "Bank Payout ({$maskedAcc} · {$ifsc})");

                return;
            }
        }

        $err = Tr::text('invalid_payout', $session->language, [], $session->language_label);
        $this->whatsapp->sendText($session->mobile, $err);
        $session->appendMessage('out', $err);
    }

    protected function applyWeekdayWeekendPricing(Turf $turf, float $weekdayRate, float $weekendRate): void
    {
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

    protected function finishTurfFieldUpdate(WhatsappOnboardingSession $session, Turf $turf, string $fieldLabel): void
    {
        $extraNote = '';

        // Auto-promote Draft turf to Pending verification if all required 12-step checks (e.g. Photos) are now satisfied!
        if ($turf->status === 'Draft') {
            $owner = $turf->owner() ?? $session->user ?? $this->findOwnerByMobile($session->mobile);
            $progress = TurfOnboardingProgress::evaluate($turf, $turf->location, $owner);
            if (! empty($progress['required_completed'])) {
                $turf->update([
                    'status' => 'Pending',
                    'submitted_at' => $turf->submitted_at ?? now(),
                ]);
                $extraNote = Tr::text('draft_promoted_to_pending', $session->language, ['turf' => $turf->name], $session->language_label);

                try {
                    $admins = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['saas-admin', 'marketing']))->get();
                    if ($admins->isNotEmpty()) {
                        Notification::send($admins, new TurfSubmittedForVerification($turf));
                    }
                } catch (\Throwable) {
                }
            }
        }

        $session->update([
            'turf_id' => $turf->id,
            'step' => 'completed',
            'status' => 'completed',
            'completed_at' => $session->completed_at ?? now(),
            'last_interaction_at' => now(),
        ]);

        $msg = Tr::text('turf_updated_success', $session->language, [
            'field' => $fieldLabel,
            'turf' => $turf->name,
            'extra_note' => $extraNote,
        ], $session->language_label);

        $buttons = [
            ['id' => 'cmd_update', 'title' => '✏️ Update More'],
            ['id' => 'cmd_home', 'title' => '🏠 Main Menu'],
        ];

        $this->whatsapp->sendInteractiveButtons($session->mobile, $msg, $buttons);
        $session->appendMessage('out', $msg);
    }

    protected function isExitToHomeCommand(string $upperCmd, string $rawText, string $currentStep, bool $hasExistingTurfs): bool
    {
        $trimmed = trim($rawText);

        if (in_array($upperCmd, ['0', 'EXIT', 'QUIT', 'HOME', 'MAIN MENU', 'STOP', 'STOP SETUP', 'CMD_EXIT', 'CMD_HOME'], true)) {
            return true;
        }

        if (in_array($trimmed, ['बंद', 'रद्द', 'बाहेर', 'मुख्य मेनू', 'બહાર', 'રદ'], true)) {
            return true;
        }

        $nonFieldEditSteps = ['language', 'owner_name', 'turf_name', 'surface_type', 'location', 'sports', 'hours', 'pricing', 'photos', 'home_menu', 'select_turf', 'update_menu'];
        if (in_array($currentStep, $nonFieldEditSteps, true) && (in_array($upperCmd, ['CANCEL', 'MENU', 'BACK'], true) || in_array($trimmed, ['मेनू', 'मेनु'], true))) {
            return true;
        }

        if (! $hasExistingTurfs && (in_array($upperCmd, ['CANCEL', 'MENU', 'BACK'], true) || in_array($trimmed, ['मेनू', 'मेनु'], true))) {
            return true;
        }

        return false;
    }

    protected function isReservedCommandWord(string $text): bool
    {
        $u = mb_strtoupper(trim($text));

        return in_array($u, [
            '0', 'EXIT', 'QUIT', 'CANCEL', 'MENU', 'MAIN MENU', 'HOME', 'STOP', 'BACK', 'HELP',
            'LANG', 'LANGUAGE', 'CHANGE LANGUAGE', 'NEW', 'UPDATE', 'EDIT', 'MANAGE', 'RESTART', 'RESET',
            'HI', 'HII', 'HELLO', 'HEY', 'START', 'ONBOARD', 'ONBOARD MY TURF', 'CONFIRM VENUE DETAILS', 'LIST MY TURF',
            'START IN ENGLISH', 'हिन्दी में शुरू करें', 'मराठीत सुरू करा', 'नमस्कार', 'नमस्ते',
        ], true);
    }

    protected function exitToHomeMenu(
        WhatsappOnboardingSession $session,
        ?User $existingOwner = null,
        $existingTurfs = null,
        bool $announceCancellationIfInSetup = true
    ): WhatsappOnboardingSession {
        $existingOwner = $existingOwner ?: ($session->user ?: $this->findOwnerByMobile($session->mobile));
        $existingTurfs = $existingTurfs ?: $this->ownerTurfs($existingOwner, $session);

        $remembered = $session->language_selected
            ? ['code' => $session->language, 'label' => $session->language_label ?: (Tr::LABELS[$session->language] ?? 'English')]
            : $this->resolveRememberedLanguage($session->mobile, $existingOwner);

        // Only show "Turf setup cancelled" ONCE when actually aborting an in-progress onboarding step!
        $onboardingSteps = ['owner_name', 'turf_name', 'surface_type', 'location', 'sports', 'hours', 'pricing', 'photos'];
        $wasInActiveSetup = in_array($session->step, $onboardingSteps, true);

        if ($wasInActiveSetup) {
            $cleanData = [];
            if ($session->getData('suggested_name')) {
                $cleanData['suggested_name'] = $session->getData('suggested_name');
            }
            if ($existingOwner?->name) {
                $cleanData['owner_name'] = $existingOwner->name;
            }
            $session->collected_data = $cleanData;
        }

        $session->user_id = $existingOwner?->id ?? $session->user_id;
        if ($existingTurfs->isNotEmpty() && (! $session->turf_id || ! $existingTurfs->contains('id', $session->turf_id))) {
            $session->turf_id = $existingTurfs->first()->id;
        }
        $session->status = 'active';

        // If this user has NEVER chosen a communication language yet, ask once and then return directly to home_menu!
        if (! $remembered) {
            $session->putData('return_step', 'home_menu');
            $session->step = 'language';
            $session->language_selected = false;
            $session->save();

            $this->promptLanguagePicker($session);

            return $session;
        }

        $session->language = $remembered['code'];
        $session->language_label = $remembered['label'];
        $session->step = 'home_menu';
        $session->language_selected = true;
        $session->save();

        $this->promptHomeMenu($session, $announceCancellationIfInSetup && $wasInActiveSetup);

        return $session;
    }

    protected function promptHomeMenu(WhatsappOnboardingSession $session, bool $showCancelledNotice = false): array
    {
        $owner = $session->user ?: $this->findOwnerByMobile($session->mobile);
        $turfs = $this->ownerTurfs($owner, $session);
        $hasTurfs = $turfs->isNotEmpty();
        $currentTurf = $hasTurfs
            ? (($session->turf_id ? $turfs->firstWhere('id', $session->turf_id) : null) ?: $turfs->first())
            : null;

        if ($currentTurf && $session->turf_id !== $currentTurf->id) {
            $session->turf_id = $currentTurf->id;
            $session->save();
        }

        $lang = $session->language ?: 'en';
        $label = $session->language_label ?: (Tr::LABELS[$lang] ?? 'English');

        $playStoreUrl = (string) config('deeplink.play_store_url', 'https://play.google.com/store/apps/details?id=com.infoleena.turf.booking');
        $appStoreUrl = (string) config('deeplink.app_store_url', 'https://apps.apple.com/in/app/turf-booking/id6788572230');

        $prefix = $showCancelledNotice ? Tr::text('exit_cancelled_prefix', $lang, [], $label) : '';
        $bodyKey = $hasTurfs ? 'home_menu_owner' : 'home_menu_guest';
        $body = $prefix.Tr::text($bodyKey, $lang, [
            'name' => $owner?->name ?? ($session->getData('owner_name') ?: ($session->getData('suggested_name') ?: ($session->profile_name ?: 'Partner'))),
            'current_turf_line' => $currentTurf ? "\n🏟️ *{$currentTurf->name}* ({$currentTurf->status})" : '',
            'max_opt' => $turfs->count() > 1 ? '8' : '7',
            'switch_turf_line' => $turfs->count() > 1 ? "\n8️⃣ Switch Active Turf" : '',
            'play_store_url' => $playStoreUrl,
            'app_store_url' => $appStoreUrl,
        ], $label);

        $rows = Tr::homeMenuRows($hasTurfs, $currentTurf?->name, $turfs->count());
        $res = $this->whatsapp->sendInteractiveList($session->mobile, $body, '🏠 Main Menu', $rows);
        $session->appendMessage('out', $body, 'list');

        return $res;
    }

    protected function sendNoTurfFoundReply(WhatsappOnboardingSession $session): array
    {
        $lang = $session->language ?: 'en';
        $label = $session->language_label ?: (Tr::LABELS[$lang] ?? 'English');

        $msg = Tr::text('menu_no_turf_found_reply', $lang, [
            'mobile' => $session->mobile,
            'login_url' => url('/login'),
        ], $label);

        $res = $this->whatsapp->sendInteractiveButtons($session->mobile, $msg, [
            ['id' => 'cmd_new', 'title' => '🚀 Onboard Turf'],
            ['id' => 'menu_support', 'title' => '📞 Talk to Support'],
            ['id' => 'cmd_home', 'title' => '🏠 Main Menu'],
        ]);
        $session->appendMessage('out', $msg);

        return $res;
    }

    protected function handleHomeMenuStep(WhatsappOnboardingSession $session, string $tokenOrText, string $rawText): void
    {
        $owner = $session->user ?: $this->findOwnerByMobile($session->mobile);
        $turfs = $this->ownerTurfs($owner, $session);
        $hasTurfs = $turfs->isNotEmpty();

        $clean = mb_strtolower(trim($tokenOrText));
        $combined = mb_strtolower(trim($tokenOrText.' '.$rawText));
        $lang = $session->language ?: 'en';
        $label = $session->language_label ?: (Tr::LABELS[$lang] ?? 'English');

        $playStoreUrl = (string) config('deeplink.play_store_url', 'https://play.google.com/store/apps/details?id=com.infoleena.turf.booking');
        $appStoreUrl = (string) config('deeplink.app_store_url', 'https://apps.apple.com/in/app/turf-booking/id6788572230');

        // Determine selected menu action (supports both interactive IDs and numbered replies!)
        if ($hasTurfs) {
            $action = match (true) {
                $clean === '1' || $clean === 'menu_update_turf' || str_contains($combined, 'update') || str_contains($combined, 'edit') || str_contains($combined, 'अपडेट') || str_contains($combined, 'અપડેટ') => 'update_turf',
                $clean === '2' || $clean === 'menu_my_turfs' || str_contains($combined, 'qr') || str_contains($combined, 'link') || str_contains($combined, 'my turf') => 'my_turfs',
                $clean === '3' || $clean === 'cmd_new' || str_contains($combined, 'add') || str_contains($combined, 'new') || str_contains($combined, 'onboard') => 'start_onboarding',
                $clean === '4' || $clean === 'menu_book_turf' || str_contains($combined, 'book') || str_contains($combined, 'play') => 'book_turf',
                $clean === '5' || $clean === 'menu_download_app' || str_contains($combined, 'download') || str_contains($combined, 'app') || str_contains($combined, 'apk') => 'download_app',
                $clean === '6' || $clean === 'menu_support' || str_contains($combined, 'support') || str_contains($combined, 'help') || str_contains($combined, 'demo') => 'support',
                $clean === '7' || $clean === 'cmd_lang' || str_contains($combined, 'lang') => 'change_lang',
                $clean === '8' || $clean === 'cmd_switch_turf' || str_contains($combined, 'switch') => 'switch_turf',
                default => null,
            };
        } else {
            $action = match (true) {
                $clean === '1' || $clean === 'menu_book_turf' || str_contains($combined, 'book') || str_contains($combined, 'play') => 'book_turf',
                $clean === '2' || $clean === 'cmd_new' || str_contains($combined, 'onboard') || str_contains($combined, 'list') || str_contains($combined, 'register') => 'start_onboarding',
                $clean === '3' || $clean === 'menu_update_turf' || str_contains($combined, 'update') || str_contains($combined, 'edit') || str_contains($combined, 'अपडेट') || str_contains($combined, 'અપડેટ') => 'update_turf',
                $clean === '4' || $clean === 'menu_partner_info' || str_contains($combined, 'benefit') || str_contains($combined, 'trial') || str_contains($combined, 'pric') || str_contains($combined, 'commission') => 'partner_info',
                $clean === '5' || $clean === 'menu_support' || str_contains($combined, 'support') || str_contains($combined, 'help') || str_contains($combined, 'demo') || str_contains($combined, 'call') => 'support',
                $clean === '6' || $clean === 'menu_download_app' || str_contains($combined, 'download') || str_contains($combined, 'app') || str_contains($combined, 'apk') => 'download_app',
                $clean === '7' || $clean === 'cmd_lang' || str_contains($combined, 'lang') => 'change_lang',
                default => null,
            };
        }

        switch ($action) {
            case 'update_turf':
                $editableTurfs = $this->editableTurfsForOwner($owner, $session);
                if ($editableTurfs->isEmpty()) {
                    $this->sendNoTurfFoundReply($session);

                    return;
                }

                $currentTurf = ($session->turf_id ? $editableTurfs->firstWhere('id', $session->turf_id) : null)
                    ?: ($hasTurfs ? $editableTurfs->first() : ($editableTurfs->count() === 1 ? $editableTurfs->first() : null));

                $session->turf_id = $currentTurf?->id ?? $editableTurfs->first()->id;
                $session->step = $currentTurf ? 'update_menu' : 'select_turf';
                $session->save();
                $this->sendPromptForCurrentStep($session);

                return;

            case 'switch_turf':
                $editableTurfs = $this->editableTurfsForOwner($owner, $session);
                if ($editableTurfs->count() > 1) {
                    $session->step = 'select_turf';
                    $session->save();
                    $this->sendPromptForCurrentStep($session);

                    return;
                }
                $this->promptHomeMenu($session);

                return;

            case 'my_turfs':
                $lines = [];
                foreach ($turfs as $idx => $t) {
                    $num = $idx + 1;
                    $lines[] = "{$num}. *{$t->name}* ({$t->status})\n   🔗 ".$t->qrUrl();
                }
                $msg = Tr::text('menu_my_turfs_reply', $lang, [
                    'turfs_summary' => implode("\n\n", $lines),
                    'login_url' => url('/login'),
                ], $label);
                $this->whatsapp->sendInteractiveButtons($session->mobile, $msg, [
                    ['id' => 'menu_update_turf', 'title' => '✏️ Update Turf'],
                    ['id' => 'cmd_home', 'title' => '🏠 Main Menu'],
                ]);
                $session->appendMessage('out', $msg);

                return;

            case 'start_onboarding':
                $session->update(['status' => 'abandoned']);
                $fresh = $this->createFreshSession($session->mobile, $session->profile_name, $lang, $label, true);
                $this->sendPromptForCurrentStep($fresh);

                return;

            case 'book_turf':
                $msg = Tr::text('menu_book_turf_reply', $lang, [
                    'web_url' => url('/'),
                    'app_url' => url('/download'),
                    'play_store_url' => $playStoreUrl,
                    'app_store_url' => $appStoreUrl,
                ], $label);
                $this->whatsapp->sendInteractiveButtons($session->mobile, $msg, [
                    ['id' => 'cmd_new', 'title' => '🏟️ List My Turf'],
                    ['id' => 'cmd_home', 'title' => '🏠 Main Menu'],
                ]);
                $session->appendMessage('out', $msg);

                return;

            case 'download_app':
                $msg = Tr::text('menu_download_app_reply', $lang, [
                    'play_store_url' => $playStoreUrl,
                    'app_store_url' => $appStoreUrl,
                    'app_url' => url('/download'),
                ], $label);
                $this->whatsapp->sendInteractiveButtons($session->mobile, $msg, [
                    ['id' => 'cmd_new', 'title' => '🏟️ List My Turf'],
                    ['id' => 'cmd_home', 'title' => '🏠 Main Menu'],
                ]);
                $session->appendMessage('out', $msg);

                return;

            case 'partner_info':
                $msg = Tr::text('menu_partner_info_reply', $lang, [
                    'partner_url' => url('/for-turf-owners'),
                ], $label);
                $this->whatsapp->sendInteractiveButtons($session->mobile, $msg, [
                    ['id' => 'cmd_new', 'title' => '🚀 Onboard Turf'],
                    ['id' => 'menu_support', 'title' => '📞 Request Demo'],
                ]);
                $session->appendMessage('out', $msg);

                return;

            case 'support':
                CrmLeadSyncService::push([
                    'name' => $owner?->name ?? ($session->profile_name ?: 'WhatsApp Inquiry'),
                    'mobile' => $session->mobile,
                    'source' => 'WhatsApp Main Menu — Demo / Support Request',
                    'category' => 'Turf Booking',
                    'notes' => "Requested Demo / Support callback from WhatsApp Main Menu ({$label}).",
                ]);
                $msg = Tr::text('menu_support_reply', $lang, [
                    'contact_url' => url('/contact'),
                ], $label);
                $this->whatsapp->sendInteractiveButtons($session->mobile, $msg, [
                    ['id' => 'cmd_home', 'title' => '🏠 Main Menu'],
                ]);
                $session->appendMessage('out', $msg);

                return;

            case 'change_lang':
                $session->putData('return_step', 'home_menu');
                $session->step = 'language';
                $session->save();
                $this->promptLanguagePicker($session);

                return;

            default:
                $this->promptHomeMenu($session);
        }
    }

    protected function findOrCreateActiveSession(string $mobile, ?string $profileName = null): WhatsappOnboardingSession
    {
        $session = WhatsappOnboardingSession::where('mobile', $mobile)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        if ($session) {
            if ($profileName && ! $session->profile_name) {
                $session->profile_name = $profileName;
                if ($this->isCleanPersonName($profileName) && ! $session->getData('suggested_name')) {
                    $session->putData('suggested_name', $profileName);
                }
                $session->save();
            }

            return $session;
        }

        return $this->createFreshSession($mobile, $profileName);
    }

    /**
     * Look up any communication language already chosen once by this 10-digit mobile number:
     * 1. `users.whatsapp_language` on an existing User account
     * 2. Any prior `WhatsappOnboardingSession` row for this phone where `language_selected = true`
     *
     * Returns `['code' => string, 'label' => string]` if already chosen before, or `null` on very first contact.
     */
    protected function resolveRememberedLanguage(string $mobile, ?User $existingUser = null): ?array
    {
        $existingUser = $existingUser ?: $this->findOwnerByMobile($mobile);
        if ($existingUser && ! empty($existingUser->whatsapp_language)) {
            $code = (string) $existingUser->whatsapp_language;

            return [
                'code' => $code,
                'label' => Tr::LABELS[$code] ?? ucfirst($code),
            ];
        }

        $priorSession = WhatsappOnboardingSession::where('mobile', $mobile)
            ->where('language_selected', true)
            ->latest('id')
            ->first();

        if ($priorSession && ! empty($priorSession->language)) {
            $code = (string) $priorSession->language;

            return [
                'code' => $code,
                'label' => $priorSession->language_label ?: (Tr::LABELS[$code] ?? ucfirst($code)),
            ];
        }

        return null;
    }

    protected function createFreshSession(
        string $mobile,
        ?string $profileName = null,
        ?string $explicitLang = null,
        ?string $explicitLangLabel = null,
        bool $forceNewOnboarding = false
    ): WhatsappOnboardingSession {
        $data = [];
        if ($profileName && $this->isCleanPersonName($profileName)) {
            $data['suggested_name'] = trim($profileName);
        }

        $existingUser = $this->findOwnerByMobile($mobile);
        $remembered = $this->resolveRememberedLanguage($mobile, $existingUser);

        if ($explicitLang !== null && $explicitLang !== '') {
            $lang = $explicitLang;
            $langLabel = $explicitLangLabel ?: (Tr::LABELS[$lang] ?? ucfirst($lang));
            $langSelected = true;
        } elseif ($remembered !== null) {
            $lang = $remembered['code'];
            $langLabel = $remembered['label'];
            $langSelected = true;
        } else {
            $lang = 'en';
            $langLabel = 'English';
            $langSelected = false;
        }

        if ($forceNewOnboarding && $existingUser && ! empty($existingUser->name)) {
            $data['owner_name'] = $existingUser->name;
        }

        $initialStep = ! $langSelected
            ? 'language'
            : (! empty($data['owner_name']) ? 'turf_name' : 'owner_name');

        return WhatsappOnboardingSession::create([
            'mobile' => $mobile,
            'profile_name' => $profileName ?: ($existingUser?->name),
            'user_id' => $existingUser?->id,
            'language' => $lang,
            'language_label' => $langLabel,
            'language_selected' => $langSelected,
            'step' => $initialStep,
            'status' => 'active',
            'collected_data' => $data,
            'messages_log' => [],
            'last_interaction_at' => now(),
        ]);
    }

    protected function nextIncompleteStep(WhatsappOnboardingSession $session, string $preferredNext): string
    {
        $order = [
            'owner_name' => fn () => ! empty($session->getData('owner_name')),
            'turf_name' => fn () => ! empty($session->getData('turf_name')),
            'surface_type' => fn () => ! empty($session->getData('surface_type')),
            'location' => fn () => $session->getData('latitude') !== null && $session->getData('longitude') !== null,
            'sports' => fn () => ! empty($session->getData('sport_ids')),
            'hours' => fn () => ! empty($session->getData('open_from')),
            'pricing' => fn () => ! empty($session->getData('weekday_rate')),
            'photos' => fn () => false,
        ];

        $started = false;
        foreach ($order as $step => $isDone) {
            if ($step === $preferredNext) {
                $started = true;
            }
            if ($started && ! $isDone()) {
                return $step;
            }
        }

        return 'photos';
    }

    protected function tryPreFillWithAi(WhatsappOnboardingSession $session, string $rawText): void
    {
        $sports = $this->availableSports();
        $extracted = Tr::extractFreeformEntities($rawText, $sports->pluck('name')->all());
        if (empty($extracted)) {
            return;
        }

        if (! empty($extracted['owner_name']) && ! $session->getData('owner_name')) {
            $session->putData('owner_name', trim((string) $extracted['owner_name']));
        }
        if (! empty($extracted['turf_name']) && ! $session->getData('turf_name')) {
            $session->putData('turf_name', trim((string) $extracted['turf_name']));
        }
        if (! empty($extracted['surface_type']) && ! $session->getData('surface_type')) {
            $session->putData('surface_type', trim((string) $extracted['surface_type']));
        }
        if ((! empty($extracted['address']) || ! empty($extracted['city'])) && $session->getData('latitude') === null) {
            $locStr = trim(($extracted['address'] ?? '').' '.($extracted['city'] ?? '').' '.($extracted['state'] ?? ''));
            $loc = $this->resolveLocationFromText($locStr);
            $session->putData('latitude', $loc['latitude']);
            $session->putData('longitude', $loc['longitude']);
            $session->putData('address', $loc['address']);
            $session->putData('city', $loc['city']);
            $session->putData('state', $loc['state']);
            $session->putData('state_code', $loc['state_code']);
        }
        if (! empty($extracted['sports']) && is_array($extracted['sports']) && empty($session->getData('sport_ids'))) {
            $ids = [];
            foreach ($extracted['sports'] as $sName) {
                foreach ($sports as $sp) {
                    if (stripos($sp->name, (string) $sName) !== false || stripos((string) $sName, $sp->name) !== false) {
                        $ids[] = $sp->id;
                    }
                }
            }
            if (! empty($ids)) {
                $session->putData('sport_ids', array_values(array_unique($ids)));
            }
        }
        if (! empty($extracted['open_from']) && ! empty($extracted['open_to']) && ! $session->getData('open_from')) {
            $session->putData('open_from', (string) $extracted['open_from']);
            $session->putData('open_to', (string) $extracted['open_to']);
        }
        if (! empty($extracted['weekday_rate']) && ! $session->getData('weekday_rate')) {
            $wDay = (float) $extracted['weekday_rate'];
            $wEnd = ! empty($extracted['weekend_rate']) ? (float) $extracted['weekend_rate'] : $wDay;
            if ($wDay >= 50) {
                $session->putData('weekday_rate', $wDay);
                $session->putData('weekend_rate', $wEnd);
            }
        }

        $session->save();
    }

    protected function availableSports()
    {
        $sports = Sport::where('is_active', true)->orderBy('id')->get();
        if ($sports->isNotEmpty()) {
            return $sports;
        }

        foreach (['Box Cricket', 'Football', 'Pickleball', 'Badminton'] as $name) {
            Sport::firstOrCreate(['name' => $name], ['is_active' => true]);
        }

        return Sport::where('is_active', true)->orderBy('id')->get();
    }

    protected function formatSportsList($sports): string
    {
        $lines = [];
        foreach ($sports->values() as $idx => $sport) {
            $num = $idx + 1;
            $lines[] = "{$num}. {$sport->name}";
        }

        return implode("\n", $lines);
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

    protected function parseCustomHours(string $text): ?array
    {
        if (preg_match('/(\d{1,2})(?::(\d{2}))?\s*(am|pm)?\s*(?:to|\-|–|ते|से|થી)\s*(\d{1,2})(?::(\d{2}))?\s*(am|pm)?/iu', $text, $m)) {
            $h1 = (int) $m[1];
            $min1 = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
            $ap1 = strtolower($m[3] ?? '');
            if ($ap1 === 'pm' && $h1 < 12) {
                $h1 += 12;
            } elseif ($ap1 === 'am' && $h1 === 12) {
                $h1 = 0;
            }

            $h2 = (int) $m[4];
            $min2 = isset($m[5]) && $m[5] !== '' ? (int) $m[5] : 0;
            $ap2 = strtolower($m[6] ?? '');
            if ($ap2 === 'pm' && $h2 < 12) {
                $h2 += 12;
            } elseif ($ap2 === 'am' && $h2 === 12) {
                $h2 = 23;
                $min2 = 59;
            } elseif ($ap2 === '' && $h2 <= 12 && $h2 < $h1) {
                $h2 += 12;
            }

            $from = sprintf('%02d:%02d', max(0, min(23, $h1)), max(0, min(59, $min1)));
            $to = $h2 >= 24 ? '23:59' : sprintf('%02d:%02d', max(0, min(23, $h2)), max(0, min(59, $min2)));

            return [$from, $to];
        }

        return null;
    }

    protected function resolveLocationFromCoordinates(float $lat, float $lng, string $fallbackAddress = ''): array
    {
        $mapsKey = trim((string) (SaasSetting::first()?->google_maps_api_key ?? ''));
        if ($mapsKey !== '') {
            try {
                $res = Http::timeout(6)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                    'latlng' => "{$lat},{$lng}",
                    'key' => $mapsKey,
                ]);
                if ($res->successful() && ! empty($res->json('results.0'))) {
                    $parsed = $this->extractGoogleGeocodeResult($res->json('results.0'));

                    return [
                        'address' => $parsed['address'] ?: ($fallbackAddress ?: "{$lat}, {$lng}"),
                        'city' => $parsed['city'] ?: 'Mumbai',
                        'state' => $parsed['state'],
                        'state_code' => $parsed['state_code'],
                    ];
                }
            } catch (\Throwable) {
            }
        }

        $stateMatch = $this->inferIndianState($fallbackAddress, $lat, $lng);

        return [
            'address' => $fallbackAddress !== '' ? $fallbackAddress : "GPS Pin ({$lat}, {$lng})",
            'city' => $stateMatch['city'],
            'state' => $stateMatch['state'],
            'state_code' => $stateMatch['state_code'],
        ];
    }

    protected function resolveLocationFromText(string $text): array
    {
        // Check if text contains `@lat,lng` or `q=lat,lng` from a Google Maps URL
        if (preg_match('/(?:@|[?&]q=)(-?\d{1,2}\.\d{3,}),\s*(-?\d{1,3}\.\d{3,})/', $text, $m)) {
            $lat = (float) $m[1];
            $lng = (float) $m[2];
            $meta = $this->resolveLocationFromCoordinates($lat, $lng, $text);

            return array_merge($meta, ['latitude' => $lat, 'longitude' => $lng]);
        }

        $mapsKey = trim((string) (SaasSetting::first()?->google_maps_api_key ?? ''));
        if ($mapsKey !== '') {
            try {
                $res = Http::timeout(6)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                    'address' => $text.', India',
                    'key' => $mapsKey,
                ]);
                if ($res->successful() && ! empty($res->json('results.0'))) {
                    $r = $res->json('results.0');
                    $parsed = $this->extractGoogleGeocodeResult($r);

                    return [
                        'latitude' => (float) ($r['geometry']['location']['lat'] ?? 19.0760),
                        'longitude' => (float) ($r['geometry']['location']['lng'] ?? 72.8777),
                        'address' => $text,
                        'city' => $parsed['city'] ?: 'Mumbai',
                        'state' => $parsed['state'],
                        'state_code' => $parsed['state_code'],
                    ];
                }
            } catch (\Throwable) {
            }
        }

        $inferred = $this->inferIndianState($text);

        return [
            'latitude' => $inferred['lat'],
            'longitude' => $inferred['lng'],
            'address' => $text,
            'city' => $inferred['city'],
            'state' => $inferred['state'],
            'state_code' => $inferred['state_code'],
        ];
    }

    protected function extractGoogleGeocodeResult(array $result): array
    {
        $city = '';
        $stateName = '';
        foreach ((array) ($result['address_components'] ?? []) as $comp) {
            $types = (array) ($comp['types'] ?? []);
            if (in_array('locality', $types, true) || in_array('administrative_area_level_2', $types, true)) {
                $city = $city ?: (string) ($comp['long_name'] ?? '');
            }
            if (in_array('administrative_area_level_1', $types, true)) {
                $stateName = (string) ($comp['long_name'] ?? '');
            }
        }

        $stateCode = $this->matchStateCodeByName($stateName) ?? '27';

        return [
            'address' => (string) ($result['formatted_address'] ?? ''),
            'city' => $city,
            'state' => IndianStates::name($stateCode) ?? 'Maharashtra',
            'state_code' => $stateCode,
        ];
    }

    protected function matchStateCodeByName(string $text): ?string
    {
        $lower = mb_strtolower($text);
        foreach (IndianStates::ALL as $code => $name) {
            if (str_contains($lower, mb_strtolower($name))) {
                return $code;
            }
        }

        return null;
    }

    protected function inferIndianState(string $text = '', ?float $lat = null, ?float $lng = null): array
    {
        $lower = mb_strtolower($text);

        $cityCatalog = [
            ['keywords' => ['mumbai', 'मुंबई', 'andheri', 'अंधेरी', 'thane', 'ठाणे', 'ambernath', 'अंबरनाथ', 'kalyan', 'dombivli', 'navi mumbai'], 'city' => 'Mumbai', 'code' => '27', 'lat' => 19.0760, 'lng' => 72.8777],
            ['keywords' => ['pune', 'पुणे', 'pimpri', 'hinjewadi'], 'city' => 'Pune', 'code' => '27', 'lat' => 18.5204, 'lng' => 73.8567],
            ['keywords' => ['nagpur', 'नागपूर', 'नागपुर'], 'city' => 'Nagpur', 'code' => '27', 'lat' => 21.1458, 'lng' => 79.0882],
            ['keywords' => ['nashik', 'नाशिक', 'aurangabad', 'kolhapur', 'maharashtra', 'महाराष्ट्र'], 'city' => 'Nashik', 'code' => '27', 'lat' => 19.9975, 'lng' => 73.7898],
            ['keywords' => ['ahmedabad', 'અમદાવાદ', 'अहमदाबाद', 'navrangpura', 'નવરંગપુરા', 'gandhinagar'], 'city' => 'Ahmedabad', 'code' => '24', 'lat' => 23.0225, 'lng' => 72.5714],
            ['keywords' => ['surat', 'સુરત', 'सूरत', 'vadodara', 'વડોદરા', 'rajkot', 'રાજકોટ', 'gujarat', 'ગુજરાત', 'गुजरात'], 'city' => 'Surat', 'code' => '24', 'lat' => 21.1702, 'lng' => 72.8311],
            ['keywords' => ['bengaluru', 'bangalore', 'बेंगलुरु', 'ಬೆಂಗಳೂರು', 'mysuru', 'karnataka', 'कर्नाटक'], 'city' => 'Bengaluru', 'code' => '29', 'lat' => 12.9716, 'lng' => 77.5946],
            ['keywords' => ['hyderabad', 'हैदराबाद', 'హైదరాబాద్', 'telangana'], 'city' => 'Hyderabad', 'code' => '36', 'lat' => 17.3850, 'lng' => 78.4867],
            ['keywords' => ['chennai', 'चेन्नई', 'சென்னை', 'coimbatore', 'tamil nadu'], 'city' => 'Chennai', 'code' => '33', 'lat' => 13.0827, 'lng' => 80.2707],
            ['keywords' => ['delhi', 'दिल्ली', 'new delhi'], 'city' => 'New Delhi', 'code' => '07', 'lat' => 28.6139, 'lng' => 77.2090],
            ['keywords' => ['gurugram', 'gurgaon', 'faridabad', 'haryana'], 'city' => 'Gurugram', 'code' => '06', 'lat' => 28.4595, 'lng' => 77.0266],
            ['keywords' => ['noida', 'lucknow', 'लखनऊ', 'kanpur', 'varanasi', 'uttar pradesh'], 'city' => 'Lucknow', 'code' => '09', 'lat' => 26.8467, 'lng' => 80.9462],
            ['keywords' => ['jaipur', 'जयपुर', 'udaipur', 'jodhpur', 'rajasthan', 'राजस्थान'], 'city' => 'Jaipur', 'code' => '08', 'lat' => 26.9124, 'lng' => 75.7873],
            ['keywords' => ['indore', 'इंदौर', 'bhopal', 'भोपाल', 'madhya pradesh'], 'city' => 'Indore', 'code' => '23', 'lat' => 22.7196, 'lng' => 75.8577],
            ['keywords' => ['kolkata', 'कोलकाता', 'কলকাতা', 'west bengal'], 'city' => 'Kolkata', 'code' => '19', 'lat' => 22.5726, 'lng' => 88.3639],
            ['keywords' => ['kochi', 'thiruvananthapuram', 'kerala'], 'city' => 'Kochi', 'code' => '32', 'lat' => 9.9312, 'lng' => 76.2673],
            ['keywords' => ['chandigarh', 'mohali', 'ludhiana', 'amritsar', 'punjab'], 'city' => 'Chandigarh', 'code' => '03', 'lat' => 30.7333, 'lng' => 76.7794],
            ['keywords' => ['goa', 'panaji', 'margao'], 'city' => 'Panaji', 'code' => '30', 'lat' => 15.4909, 'lng' => 73.8278],
        ];

        foreach ($cityCatalog as $entry) {
            foreach ($entry['keywords'] as $kw) {
                if (str_contains($lower, $kw)) {
                    return [
                        'city' => $entry['city'],
                        'state' => IndianStates::name($entry['code']) ?? 'Maharashtra',
                        'state_code' => $entry['code'],
                        'lat' => $lat ?? $entry['lat'],
                        'lng' => $lng ?? $entry['lng'],
                    ];
                }
            }
        }

        $matchedCode = $this->matchStateCodeByName($text);
        if ($matchedCode) {
            return [
                'city' => IndianStates::name($matchedCode) ?? 'Mumbai',
                'state' => IndianStates::name($matchedCode) ?? 'Maharashtra',
                'state_code' => $matchedCode,
                'lat' => $lat ?? 19.0760,
                'lng' => $lng ?? 72.8777,
            ];
        }

        // Approximate GPS bounding-box fallback for common Indian regions when only coordinates were sent
        if ($lat !== null && $lng !== null) {
            if ($lat >= 20.1 && $lat <= 24.7 && $lng >= 68.1 && $lng <= 74.5) {
                return ['city' => 'Ahmedabad', 'state' => 'Gujarat', 'state_code' => '24', 'lat' => $lat, 'lng' => $lng];
            }
            if ($lat >= 11.5 && $lat <= 18.5 && $lng >= 74.0 && $lng <= 78.6) {
                return ['city' => 'Bengaluru', 'state' => 'Karnataka', 'state_code' => '29', 'lat' => $lat, 'lng' => $lng];
            }
            if ($lat >= 28.3 && $lat <= 28.9 && $lng >= 76.8 && $lng <= 77.4) {
                return ['city' => 'New Delhi', 'state' => 'Delhi', 'state_code' => '07', 'lat' => $lat, 'lng' => $lng];
            }
        }

        return [
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'state_code' => '27',
            'lat' => $lat ?? 19.0760,
            'lng' => $lng ?? 72.8777,
        ];
    }

    protected function isCleanPersonName(string $name): bool
    {
        $n = strtolower(trim($name));
        if ($n === '' || strlen($n) < 2) {
            return false;
        }
        if (preg_match('/^\+?\d[\d\s\-]+$/', $n)) {
            return false;
        }
        foreach (['facebook turf lead', 'turf owner lead', 'meta test', 'test lead', 'valued client'] as $generic) {
            if (str_contains($n, $generic)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Convert Devanagari (०-९) and Gujarati (૦-૯) digits into standard ASCII digits (0-9).
     */
    public static function normalizeIndicDigits(string $input): string
    {
        $indic = [
            '०' => '0', '१' => '1', '२' => '2', '३' => '3', '४' => '4',
            '५' => '5', '६' => '6', '७' => '7', '८' => '8', '९' => '9',
            '૦' => '0', '૧' => '1', '૨' => '2', '૩' => '3', '૪' => '4',
            '૫' => '5', '૬' => '6', '૭' => '7', '૮' => '8', '૯' => '9',
        ];

        return strtr($input, $indic);
    }
}
