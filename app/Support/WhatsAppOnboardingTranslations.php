<?php

namespace App\Support;

use App\Models\SaasSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class WhatsAppOnboardingTranslations
{
    public const SUPPORTED_LIST = [
        ['id' => 'lang_en', 'code' => 'en', 'title' => '1. English', 'description' => 'Continue turf setup in English'],
        ['id' => 'lang_hi', 'code' => 'hi', 'title' => '2. हिन्दी (Hindi)', 'description' => 'हिन्दी में टर्फ रजिस्टर करें'],
        ['id' => 'lang_mr', 'code' => 'mr', 'title' => '3. मराठी (Marathi)', 'description' => 'मराठीत टर्फ नोंदणी करा'],
        ['id' => 'lang_gu', 'code' => 'gu', 'title' => '4. ગુજરાતી (Gujarati)', 'description' => 'ગુજરાતીમાં ટર્ફ રજીસ્ટર કરો'],
        ['id' => 'lang_hinglish', 'code' => 'hinglish', 'title' => '5. Hinglish', 'description' => 'Hindi + English mix mein baat karein'],
        ['id' => 'lang_ta', 'code' => 'ta', 'title' => '6. தமிழ் (Tamil)', 'description' => 'தமிழில் தொடரவும்'],
        ['id' => 'lang_te', 'code' => 'te', 'title' => '7. తెలుగు (Telugu)', 'description' => 'తెలుగులో కొనసాగించండి'],
        ['id' => 'lang_kn', 'code' => 'kn', 'title' => '8. ಕನ್ನಡ (Kannada)', 'description' => 'ಕನ್ನಡದಲ್ಲಿ ಮುಂದುವರಿಸಿ'],
    ];

    public static function updateMenuRows(bool $isBookingOpen = true): array
    {
        return [
            ['id' => 'edit_pricing', 'title' => '1. Hourly Pricing', 'description' => 'Update flat or weekday/weekend ₹ rate'],
            ['id' => 'edit_hours', 'title' => '2. Operating Hours', 'description' => 'Change daily opening & closing hours'],
            ['id' => 'edit_photos', 'title' => '3. Turf Photos', 'description' => 'Add new photos or replace existing ones'],
            ['id' => 'edit_location', 'title' => '4. Location / GPS Pin', 'description' => 'Update map pin, address & city'],
            ['id' => 'edit_sports', 'title' => '5. Sports Offered', 'description' => 'Add or remove sports played at venue'],
            ['id' => 'edit_details', 'title' => '6. Name & Surface', 'description' => 'Rename turf or change playing surface'],
            ['id' => 'edit_payout', 'title' => '7. UPI / Bank Payout', 'description' => 'Set UPI ID or Bank Account + IFSC'],
            [
                'id' => 'edit_toggle_booking',
                'title' => $isBookingOpen ? '8. Pause Bookings' : '8. Resume Bookings',
                'description' => $isBookingOpen ? 'Temporarily close online bookings' : 'Re-open online slot bookings',
            ],
            ['id' => 'cmd_new', 'title' => '9. Add New Turf', 'description' => 'Onboard another turf or court'],
            ['id' => 'cmd_home', 'title' => '🏠 Main Menu / Exit', 'description' => 'Return to TurfBooking main menu'],
        ];
    }

    public static function homeMenuRows(bool $hasExistingTurfs = false, ?string $currentTurfName = null, int $turfCount = 0): array
    {
        if ($hasExistingTurfs) {
            $rows = [
                [
                    'id' => 'menu_update_turf',
                    'title' => '1. Update Current Turf',
                    'description' => $currentTurfName
                        ? mb_substr("Edit {$currentTurfName} pricing, hours, photos", 0, 72)
                        : 'Edit pricing, hours, photos, location, payout',
                ],
                ['id' => 'menu_my_turfs', 'title' => '2. My Turf & QR Link', 'description' => 'View booking link, status & partner login'],
                ['id' => 'cmd_new', 'title' => '3. Add Another Turf', 'description' => 'Onboard a new turf or court'],
                ['id' => 'menu_book_turf', 'title' => '4. Book a Turf (Player)', 'description' => 'Browse & book nearby turfs to play'],
                ['id' => 'menu_download_app', 'title' => '5. Download Mobile App', 'description' => 'Get Android (Google Play) & iOS App links'],
                ['id' => 'menu_support', 'title' => '6. Talk to Support', 'description' => 'Get help or request a callback'],
                ['id' => 'cmd_lang', 'title' => '7. Change Language', 'description' => 'Switch WhatsApp conversation language'],
            ];

            if ($turfCount > 1) {
                $rows[] = [
                    'id' => 'cmd_switch_turf',
                    'title' => '8. Switch Active Turf',
                    'description' => "Select another turf ({$turfCount} turfs)",
                ];
            }

            return $rows;
        }

        return [
            ['id' => 'menu_book_turf', 'title' => '1. Book a Turf to Play', 'description' => 'Find & book sports turfs near you'],
            ['id' => 'cmd_new', 'title' => '2. List / Onboard Turf', 'description' => 'Register your venue (30-Day Free Trial)'],
            ['id' => 'menu_update_turf', 'title' => '3. Update Current Turf', 'description' => 'Edit pricing, hours, photos, location, payout'],
            ['id' => 'menu_partner_info', 'title' => '4. Partner Benefits', 'description' => '0% commission trial, QR standee & payouts'],
            ['id' => 'menu_support', 'title' => '5. Request Demo / Help', 'description' => 'Ask our team to call you back'],
            ['id' => 'menu_download_app', 'title' => '6. Download Mobile App', 'description' => 'Get Android (Google Play) & iOS App links'],
            ['id' => 'cmd_lang', 'title' => '7. Change Language', 'description' => 'Switch WhatsApp conversation language'],
        ];
    }

    public const LABELS = [
        'en' => 'English',
        'hi' => 'Hindi (हिन्दी)',
        'mr' => 'Marathi (मराठी)',
        'gu' => 'Gujarati (ગુજરાતી)',
        'hinglish' => 'Hinglish',
        'ta' => 'Tamil (தமிழ்)',
        'te' => 'Telugu (తెలుగు)',
        'kn' => 'Kannada (ಕನ್ನಡ)',
        'ml' => 'Malayalam (മലയാളം)',
        'bn' => 'Bengali (বাংলা)',
        'pa' => 'Punjabi (ਪੰਜਾਬੀ)',
    ];

    /**
     * Resolve user reply into ['code' => ..., 'label' => ...], or null if unrecognized.
     *
     * When $allowNumericChoice is false (e.g. unprompted opening message before the 1–8 picker was sent),
     * single digits 1–8 and ambiguous greetings like "hi" are ignored so only explicit language mentions
     * ("Start in English", "हिन्दी में शुरू करें", "Marathi", "lang_mr", etc.) match.
     */
    public static function resolveLanguageSelection(string $raw, bool $allowNumericChoice = true): ?array
    {
        $clean = mb_strtolower(trim($raw));
        if ($clean === '') {
            return null;
        }

        if (! $allowNumericChoice && (preg_match('/^[1-8]$/', $clean) || $clean === 'hi')) {
            return null;
        }

        $directMap = [
            '1' => 'en', 'lang_en' => 'en', 'en' => 'en', 'english' => 'en', 'eng' => 'en',
            '2' => 'hi', 'lang_hi' => 'hi', 'hi' => 'hi', 'hindi' => 'hi', 'हिन्दी' => 'hi', 'हिंदी' => 'hi',
            '3' => 'mr', 'lang_mr' => 'mr', 'mr' => 'mr', 'marathi' => 'mr', 'मराठी' => 'mr',
            '4' => 'gu', 'lang_gu' => 'gu', 'gu' => 'gu', 'gujarati' => 'gu', 'ગુજરાતી' => 'gu', 'गुजराती' => 'gu',
            '5' => 'hinglish', 'lang_hinglish' => 'hinglish', 'hinglish' => 'hinglish',
            '6' => 'ta', 'lang_ta' => 'ta', 'ta' => 'ta', 'tamil' => 'ta', 'தமிழ்' => 'ta',
            '7' => 'te', 'lang_te' => 'te', 'te' => 'te', 'telugu' => 'te', 'తెలుగు' => 'te',
            '8' => 'kn', 'lang_kn' => 'kn', 'kn' => 'kn', 'kannada' => 'kn', 'ಕನ್ನಡ' => 'kn',
            'malayalam' => 'ml', 'മലയാളം' => 'ml',
            'bengali' => 'bn', 'bangla' => 'bn', 'বাংলা' => 'bn',
            'punjabi' => 'pa', 'ਪੰਜਾਬੀ' => 'pa',
        ];

        if (isset($directMap[$clean])) {
            $code = $directMap[$clean];

            return ['code' => $code, 'label' => self::LABELS[$code] ?? ucfirst($code)];
        }

        foreach ($directMap as $needle => $code) {
            if (mb_strlen($needle) >= 5 && str_contains($clean, $needle)) {
                return ['code' => $code, 'label' => self::LABELS[$code] ?? ucfirst($code)];
            }
        }

        return null;
    }

    /**
     * Detect Indian script automatically when a turf owner writes directly in their native script.
     */
    public static function detectScriptLanguage(string $text): ?array
    {
        if (preg_match('/\p{Gujarati}/u', $text)) {
            return ['code' => 'gu', 'label' => self::LABELS['gu']];
        }
        if (preg_match('/\p{Tamil}/u', $text)) {
            return ['code' => 'ta', 'label' => self::LABELS['ta']];
        }
        if (preg_match('/\p{Telugu}/u', $text)) {
            return ['code' => 'te', 'label' => self::LABELS['te']];
        }
        if (preg_match('/\p{Kannada}/u', $text)) {
            return ['code' => 'kn', 'label' => self::LABELS['kn']];
        }
        if (preg_match('/\p{Malayalam}/u', $text)) {
            return ['code' => 'ml', 'label' => self::LABELS['ml']];
        }
        if (preg_match('/\p{Bengali}/u', $text)) {
            return ['code' => 'bn', 'label' => self::LABELS['bn']];
        }
        if (preg_match('/\p{Gurmukhi}/u', $text)) {
            return ['code' => 'pa', 'label' => self::LABELS['pa']];
        }
        if (preg_match('/\p{Devanagari}/u', $text)) {
            // Distinguish Marathi vs Hindi by common Marathi markers (ळ, आहे, माझं, मला, मध्ये, टर्फची, करा)
            if (preg_match('/(ळ|आहे|माझ|मला|मध्ये|नोंदणी|करा|आम्ही|तुमच)/u', $text)) {
                return ['code' => 'mr', 'label' => self::LABELS['mr']];
            }

            return ['code' => 'hi', 'label' => self::LABELS['hi']];
        }

        return null;
    }

    /**
     * Render a localized prompt string, automatically translating via Gemini when a non-built-in language is requested.
     */
    public static function text(string $key, string $lang = 'en', array $vars = [], ?string $langLabel = null): string
    {
        $catalog = self::catalog();
        $template = $catalog[$lang][$key] ?? $catalog['en'][$key] ?? $key;

        $replacements = [];
        foreach ($vars as $k => $v) {
            $replacements['{'.$k.'}'] = (string) $v;
        }

        $rendered = strtr($template, $replacements);

        // If requested language is not in our 5 built-in dictionaries, translate dynamically via Gemini if configured
        if (! isset($catalog[$lang]) && $lang !== 'en') {
            $rendered = self::translateViaGemini($rendered, $langLabel ?: (self::LABELS[$lang] ?? $lang));
        }

        return $rendered;
    }

    protected static function translateViaGemini(string $englishText, string $targetLanguage): string
    {
        $apiKey = trim((string) (SaasSetting::first()?->gemini_api_key ?? ''));
        if ($apiKey === '') {
            return $englishText;
        }

        $cacheKey = 'wa_tr_'.md5($targetLanguage.'|'.$englishText);

        return Cache::remember($cacheKey, now()->addHours(24), function () use ($apiKey, $englishText, $targetLanguage) {
            try {
                $res = Http::timeout(8)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$apiKey}",
                    [
                        'contents' => [[
                            'parts' => [[
                                'text' => "Translate the following WhatsApp onboarding message for a sports turf owner into natural, friendly {$targetLanguage}. Keep all URLs, phone numbers, emojis, numbered options (1, 2, 3...), and uppercase commands (LANG, SKIP, DONE, OK) unchanged. Return ONLY the translated message:\n\n{$englishText}",
                            ]],
                        ]],
                    ]
                );

                if ($res->successful()) {
                    $out = trim((string) $res->json('candidates.0.content.parts.0.text', ''));
                    if ($out !== '') {
                        return $out;
                    }
                }
            } catch (\Throwable) {
            }

            return $englishText;
        });
    }

    /**
     * Optional AI extraction when Gemini API Key is present: parses multi-field natural replies in any Indian language.
     */
    public static function extractFreeformEntities(string $message, array $sportNames = []): array
    {
        $apiKey = trim((string) (SaasSetting::first()?->gemini_api_key ?? ''));
        if ($apiKey === '' || mb_strlen(trim($message)) < 18) {
            return [];
        }

        try {
            $sportsHint = implode(', ', $sportNames);
            $prompt = "Extract any sports turf onboarding details present in this user WhatsApp message (which may be in English, Hindi, Marathi, Gujarati, Hinglish, or another Indian language). Available sports: [{$sportsHint}]. Return ONLY valid JSON with keys (use null if not mentioned): {\"owner_name\": string|null, \"turf_name\": string|null, \"surface_type\": \"Synthetic\"|\"Natural\"|\"Mat\"|\"Indoor\"|null, \"address\": string|null, \"city\": string|null, \"state\": string|null, \"sports\": array|null, \"open_from\": \"HH:MM\"|null, \"open_to\": \"HH:MM\"|null, \"weekday_rate\": number|null, \"weekend_rate\": number|null}.\n\nUser message: {$message}";

            $res = Http::timeout(8)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$apiKey}",
                [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => ['responseMimeType' => 'application/json'],
                ]
            );

            if ($res->successful()) {
                $rawJson = trim((string) $res->json('candidates.0.content.parts.0.text', ''));
                $decoded = json_decode($rawJson, true);
                if (is_array($decoded)) {
                    return array_filter($decoded, fn ($v) => $v !== null && $v !== '' && $v !== []);
                }
            }
        } catch (\Throwable) {
        }

        return [];
    }

    protected static function catalog(): array
    {
        return [
            'en' => [
                'welcome_pick_lang' => "🏟️ *Welcome to TurfBooking Partner Onboarding!*\n*(0% Commission · 30-Day Free Trial)*\n\nLet's list your Sports Turf / Box Cricket venue in 2 minutes right here on WhatsApp.\n\n🌐 *Please choose your preferred language* (reply with a number 1–8, or type in your language):\n1️⃣ English\n2️⃣ हिन्दी (Hindi)\n3️⃣ मराठी (Marathi)\n4️⃣ ગુજરાતી (Gujarati)\n5️⃣ Hinglish\n6️⃣ தமிழ் (Tamil)\n7️⃣ తెలుగు (Telugu)\n8️⃣ ಕನ್ನಡ (Kannada)",
                'lang_switched' => '✅ Language set to *{lang}*! (Reply *LANG* anytime to switch languages.)',
                'ask_owner_name' => '👋 Great! What is your *Full Name* (Turf Owner / Manager)?{suggested_hint}',
                'ask_turf_name' => "🏟️ Nice to meet you, *{name}*!\n\nWhat is the *Name of your Turf / Box Cricket Venue*?\n_(Example: Star Box Cricket & Football Arena)_",
                'ask_surface_type' => "🌱 What type of *playing surface* does *{turf}* have?\n\n1️⃣ Synthetic Grass\n2️⃣ Box Cricket Mat\n3️⃣ Natural Grass\n4️⃣ Indoor Court",
                'ask_location' => "📍 Please share *{turf}*'s *Location*:\n\n• *Easiest:* Tap the *📎 Attach* icon → *Location* → send your turf's GPS pin, *OR*\n• Type your *Full Address, City & State* (e.g. _Near Shivaji Chowk, Andheri West, Mumbai, Maharashtra_)",
                'ask_sports' => "🏏 Which *Sports* are played at *{turf}*?\n_(Reply with numbers separated by commas, e.g. *1, 2*, or *ALL*)_\n\n{sports_list}",
                'ask_hours' => "⏰ What are *{turf}*'s daily *Operating Hours*?\n\n1️⃣ 6:00 AM – 11:00 PM\n2️⃣ 6:00 AM – 12:00 AM (Midnight)\n3️⃣ 5:00 AM – 12:00 AM\n4️⃣ Open 24 Hours\n\n_(Or reply like `6am to 10pm`)_",
                'ask_pricing' => "💰 What is your *Hourly Booking Price (₹)*?\n\n• For *same price all week*, reply one amount (e.g. *1000*)\n• For *Weekday / Weekend* prices, reply two amounts (e.g. *800 / 1200* for ₹800 Mon–Fri & ₹1200 Sat–Sun)",
                'ask_photos' => "📸 Almost done! Please send *1 to 5 clear Photos* of *{turf}* right here in WhatsApp.\n\n_(Once you've sent your photo(s), reply *DONE* or tap Finish — or reply *SKIP* to upload photos later on the dashboard.)_",
                'photo_received' => '✅ *Photo #{count} saved!* Send another photo, or reply *DONE* to submit *{turf}* now.',
                'invalid_sports' => "⚠️ Please choose at least one sport number from the list:\n\n{sports_list}",
                'invalid_pricing' => '⚠️ Please enter a valid hourly price in Rupees — e.g. *1000* (same all week) or *800 / 1200* (Mon–Fri / Sat–Sun).',
                'invalid_location' => '⚠️ Please share a WhatsApp *Location Pin* (📎 → Location) or type your *Address, City & State* (at least 6 characters).',
                'completed_pending' => "🎉 *Congratulations {name}! Your turf \"{turf}\" is created & submitted for verification!*\n\n✅ *30-Day Free Trial (0% Commission)* activated!\n\n🔐 *Partner Dashboard Login:*\n• URL: {login_url}\n• Mobile: *{mobile}*{password_line}\n\n🔗 *Your QR Booking Link (goes live on approval):*\n{qr_url}\n\nOur team will verify *{turf}* shortly and notify you right here on WhatsApp! 🚀",
                'completed_draft' => "✅ *{name}, your draft turf \"{turf}\" & Partner Account are ready!*\n\n📸 Only *1 Turf Photo* is remaining before verification. Log in to upload photos & add your UPI/Bank payout account:\n• URL: {login_url}\n• Mobile: *{mobile}*{password_line}\n\nOr reply *RESTART* anytime to onboard another turf!",
                'already_completed_menu' => "👋 Hi *{name}*! Your turf *{turf}* is already set up (Status: *{status}*).\n\n• Dashboard: {login_url}\n• Booking Link: {qr_url}\n\nReply *NEW* to onboard another turf, or *LANG* to change language.",
                'turf_approved' => "🎉 *Great News, {name}!*\n\nYour venue *{turf}* is now *APPROVED & LIVE* on TurfBooking! 🏟️✨\n\n🔗 *Share your Direct Booking & QR Link with players:*\n{qr_url}\n\n📊 *Manage Bookings, Walk-ins & Payouts:*\n{login_url}\n\nEnjoy *0% Commission* during your 30-day Free Trial!",
                'turf_status_update' => "📢 *Verification Update for {turf}*\n\nHi *{name}*, your turf status has been updated to: *{status}*.\n\nReview details or update your listing here:\n{login_url}",
                'idle_nudge' => "👋 Hi *{name}*! You're just 1 minute away from completing *{turf}* onboarding on TurfBooking *(0% Commission · 30-Day Free Trial)*.\n\nReply right here on WhatsApp to continue from *{step}*, or complete on web: {onboarding_url}",
                'select_turf_prompt' => "🏟️ Hi *{name}*! Which turf would you like to *update or manage*?\n\n{turfs_list}\n\n_(Reply with a turf number, or reply *NEW* to onboard another turf.)_",
                'update_menu_body' => "🏟️ *Manage Turf: {turf}* ({status})\n• 💰 Rate: *{rate_summary}*\n• 📸 Photos: *{photos_count}* · Bookings: *{booking_state}*\n• 🔗 Link: {qr_url}\n\n✏️ *What would you like to update?* (Tap menu below or reply *1–9*):\n1️⃣ Hourly Pricing\n2️⃣ Operating Hours\n3️⃣ Turf Photos\n4️⃣ Location / GPS Pin\n5️⃣ Sports Offered\n6️⃣ Name & Surface\n7️⃣ UPI / Bank Payout\n8️⃣ {toggle_booking_label}\n9️⃣ Add New Turf (*NEW*)",
                'edit_photos_prompt' => "📸 Send *1 to 5 new Photos* of *{turf}* right here on WhatsApp!\n\n• Reply *CLEAR* first if you want to replace existing photos (*{count}* current).\n• Reply *DONE* once uploaded, or *MENU* to go back.",
                'edit_photos_cleared' => '🗑️ Old photos cleared! Now send at least *1 fresh Photo* of *{turf}*.',
                'edit_payout_prompt' => "💳 Update *Payout Account* for *{turf}*:\n\n• *For UPI:* Send your UPI ID (e.g. *rahul@okaxis*)\n• *For Bank:* Send `AccountNo / IFSC / HolderName` (e.g. *123456789012 / HDFC0001234 / Rahul Patil*)\n\n_(Reply *MENU* to cancel)_",
                'invalid_payout' => '⚠️ Please enter a valid *UPI ID* (e.g. `name@okicici`) OR `AccountNumber / IFSC / HolderName` (11-char IFSC like `HDFC0001234`).',
                'turf_updated_success' => "✅ *{field}* updated for *{turf}*!{extra_note}\n\nTap below or reply *UPDATE* to edit more details, or *0* for Main Menu.",
                'draft_promoted_to_pending' => "\n🎉 All required details & photo are complete — *{turf}* is now *submitted for verification*!",
                'exit_footer_hint' => "\n\n_(Reply *0* or *EXIT* anytime to cancel & open Main Menu)_",
                'exit_cancelled_prefix' => "🛑 *Turf setup cancelled.*\n\n",
                'home_menu_owner' => "🏠 *TurfBooking Partner Main Menu* (*{name}*){current_turf_line}\nChoose an option below (*1–{max_opt}*):\n1️⃣ Update Current Turf\n2️⃣ My Turf & QR Booking Link\n3️⃣ Add Another Turf\n4️⃣ Book a Turf (Player)\n5️⃣ Download Mobile App\n6️⃣ Talk to Support\n7️⃣ Change Language{switch_turf_line}\n\n📲 *Download TurfBooking App:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'home_menu_guest' => "🏠 *TurfBooking Main Menu*\nHow can we help you today? (*1–7*):\n1️⃣ Book a Turf to Play\n2️⃣ List / Onboard My Turf *(0% Commission · 30-Day Free Trial)*\n3️⃣ Update Current Turf\n4️⃣ Partner Pricing & Benefits\n5️⃣ Request Demo Call / Support\n6️⃣ Download Mobile App\n7️⃣ Change Language\n\n📲 *Download TurfBooking App:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'menu_no_turf_found_reply' => "🏟️ *No Registered Turf Found for +91 {mobile}*\n\nWe couldn't find an existing turf linked to this WhatsApp number yet.\n\n• Tap *🚀 Onboard Turf* below to list your turf in 2 minutes *(0% Commission · 30-Day Free Trial)*.\n• If your turf is registered under another mobile number, message us from that WhatsApp number or log in at: {login_url}",
                'menu_book_turf_reply' => "🏏 *Book a Sports Turf or Box Cricket Near You!*\n\n• 🌐 Browse & Book Online: {web_url}\n• 🤖 Android App (Google Play): {play_store_url}\n• 🍎 iOS App (App Store): {app_store_url}\n\n_(Reply *MENU* anytime to return to Main Menu.)_",
                'menu_download_app_reply' => "📲 *Download the Official TurfBooking Mobile App*\n_(Manage turf bookings, walk-ins, payouts & book nearby venues!)_\n\n🤖 *Google Play (Android):*\n{play_store_url}\n\n🍎 *App Store (iPhone / iOS):*\n{app_store_url}\n\n🌐 Web Portal: {app_url}\n\n_(Reply *MENU* anytime for Main Menu.)_",
                'menu_partner_info_reply' => "🏟️ *Why List Your Turf on TurfBooking?*\n\n✅ *0% Commission* for your first 30-Day Free Trial\n✅ Instant *QR Code Standee* for zero-hassle player bookings\n✅ Manage *Online + Walk-in Slots* in one live calendar\n✅ Direct *UPI & Bank Payouts* + automated GST invoices\n\n🔗 Learn more: {partner_url}\nReply *ONBOARD* (or *2*) whenever you're ready to list your turf!",
                'menu_support_reply' => "📞 *TurfBooking Partner & Player Support*\n\nWe've noted your request and our team will reach out shortly!\n\n📱 *Support Contact Numbers:*\n• *+91 90961 89183*\n• *+91 91561 89183*\n• *+91 93071 89183*\n\n🌐 Contact Form: {contact_url}\n\n_(Reply *MENU* anytime for Main Menu.)_",
                'menu_my_turfs_reply' => "🏟️ *Your Turf(s) on TurfBooking:*\n\n{turfs_summary}\n\n🔐 Partner Dashboard: {login_url}\n\nReply *UPDATE* to edit any turf, or *MENU* for Main Menu.",
            ],

            'hi' => [
                'welcome_pick_lang' => "🏟️ *TurfBooking पार्टनर ऑनबोर्डिंग में आपका स्वागत है!*\n*(0% कमीशन · 30 दिन फ्री ट्रायल)*\n\nसिर्फ 2 मिनट में WhatsApp पर अपना स्पोर्ट्स टर्फ / बॉक्स क्रिकेट रजिस्टर करें।\n\n🌐 *अपनी पसंदीदा भाषा चुनें* (1–8 नंबर भेजें):",
                'lang_switched' => '✅ भाषा *हिन्दी* चुनी गई है! (भाषा बदलने के लिए कभी भी *LANG* लिखें।)',
                'ask_owner_name' => '👋 नमस्ते! कृपया अपना *पूरा नाम* (टर्फ ओनर / मैनेजर) बताएं।{suggested_hint}',
                'ask_turf_name' => "🏟️ धन्यवाद *{name}* जी!\n\nआपके *टर्फ / बॉक्स क्रिकेट वेन्यू का नाम* क्या है?\n_(उदाहरण: Star Box Cricket Arena)_",
                'ask_surface_type' => "🌱 *{turf}* का ग्राउंड किस प्रकार का है?\n\n1️⃣ सिंथेटिक ग्रास (Synthetic)\n2️⃣ बॉक्स क्रिकेट मैट (Mat)\n3️⃣ नेचुरल घास (Natural Grass)\n4️⃣ इनडोर कोर्ट (Indoor)",
                'ask_location' => "📍 कृपया *{turf}* की *लोकेशन* भेजें:\n\n• *सबसे आसान:* नीचे *📎 Attach* दबाएं → *Location* चुनें और GPS पिन भेजें, *या*\n• अपना *पूरा पता, शहर और राज्य* लिखें (जैसे: _शिवाजी चौक के पास, अंधेरी वेस्ट, मुंबई, महाराष्ट्र_)",
                'ask_sports' => "🏏 *{turf}* पर कौन-कौन से *स्पोर्ट्स* खेले जाते हैं?\n_(नंबर कॉमा लगाकर भेजें, जैसे *1, 2*, या *ALL* लिखें)_\n\n{sports_list}",
                'ask_hours' => "⏰ *{turf}* के रोज़ाना *खुलने का समय (Operating Hours)* क्या है?\n\n1️⃣ सुबह 6:00 – रात 11:00\n2️⃣ सुबह 6:00 – रात 12:00\n3️⃣ सुबह 5:00 – रात 12:00\n4️⃣ 24 घंटे खुला (24 Hours)\n\n_(या अपना समय लिखें जैसे `6am to 10pm`)_",
                'ask_pricing' => "💰 आपके टर्फ का *प्रति घंटा रेट (₹)* क्या है?\n\n• पूरे हफ्ते *एक ही रेट* के लिए एक नंबर भेजें (जैसे *1000*)\n• *सोम–शुक्र / शनि–रवि* अलग रेट के लिए दो नंबर भेजें (जैसे *800 / 1200*)",
                'ask_photos' => "📸 बस आखिरी स्टेप! कृपया *{turf}* की *1 से 5 साफ फोटो* यहाँ WhatsApp पर भेजें।\n\n_(फोटो भेजने के बाद *DONE* लिखें — या बाद में अपलोड करने के लिए *SKIP* लिखें।)_",
                'photo_received' => '✅ *फोटो #{count} सेव हो गई!* और फोटो भेजें, या सबमिट करने के लिए *DONE* लिखें।',
                'invalid_sports' => "⚠️ कृपया लिस्ट में से कम से कम एक स्पोर्ट नंबर चुनें:\n\n{sports_list}",
                'invalid_pricing' => '⚠️ कृपया सही प्रति घंटा रेट (₹) भेजें — जैसे *1000* या *800 / 1200*।',
                'invalid_location' => '⚠️ कृपया WhatsApp *Location Pin* भेजें या अपना *पूरा पता, शहर और राज्य* लिखें।',
                'completed_pending' => "🎉 *बधाई हो {name} जी! आपका टर्फ \"{turf}\" बन गया है और वेरिफिकेशन के लिए सबमिट हो चुका है!*\n\n✅ *30-दिन फ्री ट्रायल (0% कमीशन)* एक्टिवेट हो गया है!\n\n🔐 *पार्टनर डैशबोर्ड लॉगिन:*\n• लिंक: {login_url}\n• मोबाइल: *{mobile}*{password_line}\n\n🔗 *आपका QR बुकिंग लिंक (अप्रूव होते ही लाइव होगा):*\n{qr_url}\n\nहमारी टीम जल्द ही वेरिफाई करके आपको WhatsApp पर सूचित करेगी! 🚀",
                'completed_draft' => "✅ *{name} जी, आपका टर्फ \"{turf}\" ड्राफ्ट और अकाउंट तैयार है!*\n\n📸 वेरिफिकेशन के लिए सिर्फ *1 फोटो* बाकी है। डैशबोर्ड पर लॉगिन करके फोटो और UPI/बैंक डिटेल्स जोड़ें:\n• लिंक: {login_url}\n• मोबाइल: *{mobile}*{password_line}",
                'already_completed_menu' => "👋 नमस्ते *{name}* जी! आपका टर्फ *{turf}* पहले से रजिस्टर है (स्टेटस: *{status}*)।\n\n• डैशबोर्ड: {login_url}\n• बुकिंग लिंक: {qr_url}\n\nनया टर्फ जोड़ने के लिए *NEW* लिखें, या भाषा बदलने के लिए *LANG* लिखें।",
                'turf_approved' => "🎉 *खुशखबरी {name} जी!*\n\nआपका टर्फ *{turf}* अब *APPROVED और LIVE* हो गया है! 🏟️✨\n\n🔗 *खिलाड़ियों के साथ अपना डायरेक्ट बुकिंग और QR लिंक शेयर करें:*\n{qr_url}\n\n📊 *बुकिंग और पेआउट मैनेज करें:*\n{login_url}",
                'turf_status_update' => "📢 *{turf} वेरिफिकेशन अपडेट*\n\nनमस्ते *{name}* जी, आपके टर्फ का स्टेटस अब *{status}* है।\nडैशबोर्ड देखें: {login_url}",
                'idle_nudge' => "👋 नमस्ते *{name}* जी! *{turf}* का रजिस्ट्रेशन पूरा होने में सिर्फ 1 मिनट बाकी है *(0% कमीशन · 30 दिन फ्री ट्रायल)*।\n\nआगे बढ़ने के लिए यहीं WhatsApp पर रिप्लाई करें, या वेब पर पूरा करें: {onboarding_url}",
                'select_turf_prompt' => "🏟️ नमस्ते *{name}* जी! आप किस टर्फ को *अपडेट (Update)* करना चाहते हैं?\n\n{turfs_list}\n\n_(टर्फ का नंबर भेजें, या नया टर्फ जोड़ने के लिए *NEW* लिखें।)_",
                'update_menu_body' => "🏟️ *टर्फ अपडेट मेनू: {turf}* ({status})\n• 💰 रेट: *{rate_summary}*\n• 📸 फोटो: *{photos_count}* · बुकिंग: *{booking_state}*\n• 🔗 लिंक: {qr_url}\n\n✏️ *आप क्या अपडेट करना चाहते हैं?* (नीचे मेनू चुनें या *1–9* नंबर भेजें):\n1️⃣ प्रति घंटा रेट (Pricing)\n2️⃣ खुलने का समय (Hours)\n3️⃣ टर्फ फोटो (Photos)\n4️⃣ लोकेशन / GPS पिन\n5️⃣ स्पोर्ट्स (Sports)\n6️⃣ टर्फ का नाम व ग्राउंड टाइप\n7️⃣ UPI / बैंक पेआउट अकाउंट\n8️⃣ {toggle_booking_label}\n9️⃣ नया टर्फ जोड़ें (*NEW*)",
                'edit_photos_prompt' => "📸 *{turf}* की *1 से 5 नई फोटो* यहाँ WhatsApp पर भेजें!\n\n• पुरानी फोटो (*{count}*) हटाकर नई लगाने के लिए पहले *CLEAR* लिखें।\n• फोटो भेजने के बाद *DONE* लिखें, या वापस जाने के लिए *MENU* लिखें।",
                'edit_photos_cleared' => '🗑️ पुरानी फोटो हटा दी गईं! अब *{turf}* की कम से कम *1 नई फोटो* भेजें।',
                'edit_payout_prompt' => "💳 *{turf}* के लिए अपना *पेआउट अकाउंट* भेजें:\n\n• *UPI के लिए:* अपनी UPI ID भेजें (जैसे *rahul@okaxis*)\n• *बैंक के लिए:* `AccountNo / IFSC / Name` भेजें (जैसे *123456789012 / HDFC0001234 / Rahul Patil*)\n\n_(वापस जाने के लिए *MENU* लिखें)_",
                'invalid_payout' => '⚠️ कृपया सही *UPI ID* (जैसे `name@upi`) या `AccountNumber / IFSC / HolderName` भेजें।',
                'turf_updated_success' => "✅ *{turf}* का *{field}* सफलतापूर्वक अपडेट हो गया!{extra_note}\n\nऔर बदलाव करने के लिए *UPDATE* लिखें, या मेन मेनू के लिए *0* लिखें।",
                'draft_promoted_to_pending' => "\n🎉 सभी ज़रूरी जानकारी और फोटो पूरी हो गई हैं — *{turf}* अब *वेरिफिकेशन के लिए सबमिट* हो गया है!",
                'exit_footer_hint' => "\n\n_(कैंसल करने और मेन मेनू के लिए कभी भी *0* या *EXIT* लिखें)_",
                'exit_cancelled_prefix' => "🛑 *टर्फ सेटअप रद्द कर दिया गया है।*\n\n",
                'home_menu_owner' => "🏠 *TurfBooking पार्टनर मेन मेनू* ({name} जी){current_turf_line}\nविकल्प चुनें (*1–{max_opt}*):\n1️⃣ मौजूदा टर्फ अपडेट करें\n2️⃣ मेरा टर्फ और QR बुकिंग लिंक\n3️⃣ नया टर्फ जोड़ें\n4️⃣ खेलने के लिए टर्फ बुक करें\n5️⃣ मोबाइल ऐप डाउनलोड करें\n6️⃣ सपोर्ट / मदद\n7️⃣ भाषा बदलें{switch_turf_line}\n\n📲 *TurfBooking ऐप डाउनलोड करें:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'home_menu_guest' => "🏠 *TurfBooking मेन मेनू*\nआज हम आपकी क्या मदद कर सकते हैं? (*1–7* चुनें):\n1️⃣ खेलने के लिए टर्फ बुक करें\n2️⃣ अपना टर्फ रजिस्टर करें *(0% कमीशन · 30 दिन फ्री ट्रायल)*\n3️⃣ मौजूदा टर्फ अपडेट करें\n4️⃣ पार्टनर फायदे और जानकारी\n5️⃣ डेमो कॉल / सपोर्ट\n6️⃣ मोबाइल ऐप डाउनलोड करें\n7️⃣ भाषा बदलें\n\n📲 *TurfBooking ऐप डाउनलोड करें:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'menu_no_turf_found_reply' => "🏟️ *+91 {mobile} से जुड़ा कोई टर्फ नहीं मिला*\n\nइस WhatsApp नंबर पर अभी कोई रजिस्टर्ड टर्फ नहीं मिला।\n\n• नया टर्फ 2 मिनट में रजिस्टर करने के लिए नीचे *🚀 Onboard Turf* दबाएं *(0% कमीशन · 30 दिन फ्री ट्रायल)*।\n• यदि आपका टर्फ किसी दूसरे नंबर से रजिस्टर है, तो उसी नंबर से मैसेज करें या लॉगिन करें: {login_url}",
                'menu_book_turf_reply' => "🏏 *अपने पास स्पोर्ट्स टर्फ या बॉक्स क्रिकेट बुक करें!*\n\n• 🌐 ऑनलाइन बुक करें: {web_url}\n• 🤖 Android ऐप (Google Play): {play_store_url}\n• 🍎 iOS ऐप (App Store): {app_store_url}\n\n_(मेन मेनू के लिए कभी भी *MENU* लिखें।)_",
                'menu_download_app_reply' => "📲 *TurfBooking मोबाइल ऐप डाउनलोड करें*\n\n🤖 *Google Play (Android):*\n{play_store_url}\n\n🍎 *App Store (iPhone / iOS):*\n{app_store_url}\n\n🌐 वेब पोर्टल: {app_url}\n\n_(मेन मेनू के लिए *MENU* लिखें।)_",
                'menu_partner_info_reply' => "🏟️ *TurfBooking पर अपना टर्फ क्यों जोड़ें?*\n\n✅ पहले 30 दिन *0% कमीशन फ्री ट्रायल*\n✅ खिलाड़ियों के लिए तुरंत *QR कोड बुकिंग लिंक*\n✅ *ऑनलाइन + वॉक-इन बुकिंग* एक ही कैलेंडर में\n✅ सीधे *UPI और बैंक पेआउट*\n\n🔗 अधिक जानकारी: {partner_url}\nशुरू करने के लिए कभी भी *2* या *ONBOARD* लिखें!",
                'menu_support_reply' => "📞 *TurfBooking सपोर्ट टीम*\n\nआपका अनुरोध नोट कर लिया गया है!\n\n📱 *सपोर्ट संपर्क नंबर:*\n• *+91 90961 89183*\n• *+91 91561 89183*\n• *+91 93071 89183*\n\n🌐 वेबसाइट: {contact_url}\n\n_(मेन मेनू के लिए *MENU* लिखें।)_",
                'menu_my_turfs_reply' => "🏟️ *आपके रजिस्टर्ड टर्फ:*\n\n{turfs_summary}\n\n🔐 पार्टनर डैशबोर्ड: {login_url}\n\nबदलाव के लिए *UPDATE* लिखें, या मेन मेनू के लिए *MENU* लिखें।",
            ],

            'mr' => [
                'welcome_pick_lang' => "🏟️ *TurfBooking पार्टनर ऑनबोर्डिंगमध्ये आपले स्वागत आहे!*\n*(0% कमिशन · 30 दिवस फ्री ट्रायल)*\n\nफक्त २ मिनिटांत WhatsApp वर तुमचा स्पोर्ट्स टर्फ / बॉक्स क्रिकेट नोंदणी करा.",
                'lang_switched' => '✅ भाषा *मराठी* निवडली आहे! (भाषा बदलण्यासाठी कधीही *LANG* टाइप करा.)',
                'ask_owner_name' => '👋 नमस्कार! कृपया तुमचे *पूर्ण नाव* (टर्फ मालक / मॅनेजर) सांगा.{suggested_hint}',
                'ask_turf_name' => "🏟️ धन्यवाद *{name}*!\n\nतुमच्या *टर्फ / बॉक्स क्रिकेट मैदानाचे नाव* काय आहे?\n_(उदा. Star Box Cricket & Football Turf)_",
                'ask_surface_type' => "🌱 *{turf}* चे मैदान कोणत्या प्रकारचे आहे?\n\n1️⃣ सिंथेटिक ग्रास (Synthetic)\n2️⃣ बॉक्स क्रिकेट मॅट (Mat)\n3️⃣ नैसर्गिक गवत (Natural Grass)\n4️⃣ इनडोअर कोर्ट (Indoor)",
                'ask_location' => "📍 कृपया *{turf}* चे *लोकेशन* पाठवा:\n\n• *सर्वात सोपे:* खाली *📎 Attach* वर क्लिक करा → *Location* निवडून GPS पिन पाठवा, *किंवा*\n• तुमचा *पूर्ण पत्ता, शहर आणि राज्य* टाइप करा (उदा. _शिवाजी चौक जवळ, अंबरनाथ पूर्व, महाराष्ट्र_)",
                'ask_sports' => "🏏 *{turf}* वर कोणते *खेळ (Sports)* खेळले जातात?\n_(क्रमांक स्वल्पविराम देऊन पाठवा, उदा. *1, 2*, किंवा *ALL* लिहा)_\n\n{sports_list}",
                'ask_hours' => "⏰ *{turf}* ची रोजची *वेळ (Operating Hours)* काय आहे?\n\n1️⃣ सकाळी 6:00 – रात्री 11:00\n2️⃣ सकाळी 6:00 – रात्री 12:00\n3️⃣ सकाळी 5:00 – रात्री 12:00\n4️⃣ २४ तास सुरू (24 Hours)\n\n_(किंवा वेळ टाइप करा उदा. `6am to 10pm`)_",
                'ask_pricing' => "💰 तुमच्या टर्फचा *प्रति तास दर (₹)* किती आहे?\n\n• संपूर्ण आठवडा *एकच दर* असल्यास एक रक्कम पाठवा (उदा. *1000*)\n• *सोम–शुक्र / शनि–रवि* वेगळा दर असल्यास दोन रकमा पाठवा (उदा. *800 / 1200*)",
                'ask_photos' => "📸 शेवटची स्टेप! कृपया *{turf}* चे *१ ते ५ स्पष्ट फोटो* इथेच WhatsApp वर पाठवा.\n\n_(फोटो पाठवल्यानंतर *DONE* लिहा — किंवा नंतर अपलोड करण्यासाठी *SKIP* लिहा.)_",
                'photo_received' => '✅ *फोटो #{count} सेव्ह झाला!* आणखी फोटो पाठवा, किंवा सबमिट करण्यासाठी *DONE* लिहा.',
                'invalid_sports' => "⚠️ कृपया यादीतील किमान एक खेळाचा क्रमांक निवडा:\n\n{sports_list}",
                'invalid_pricing' => '⚠️ कृपया योग्य प्रति तास दर (₹) पाठवा — उदा. *1000* किंवा *800 / 1200*.',
                'invalid_location' => '⚠️ कृपया WhatsApp *Location Pin* पाठवा किंवा तुमचा *पूर्ण पत्ता, शहर आणि राज्य* लिहा.',
                'completed_pending' => "🎉 *अभिनंदन {name}! तुमचा \"{turf}\" टर्फ तयार झाला असून व्हेरिफिकेशनसाठी सबमिट झाला आहे!*\n\n✅ *३० दिवस फ्री ट्रायल (0% कमिशन)* सुरू झाली आहे!\n\n🔐 *पार्टनर डॅशबोर्ड लॉगिन:*\n• लिंक: {login_url}\n• मोबाईल: *{mobile}*{password_line}\n\n🔗 *तुमची QR बुकिंग लिंक (अप्रूव्ह होताच सुरू होईल):*\n{qr_url}\n\nआमची टीम लवकरच व्हेरिफाय करून तुम्हाला WhatsApp वर कळवेल! 🚀",
                'completed_draft' => "✅ *{name}, तुमचा \"{turf}\" ड्राफ्ट टर्फ आणि पार्टनर अकाउंट तयार आहे!*\n\n📸 व्हेरिफिकेशनसाठी फक्त *१ फोटो* बाकी आहे. लॉगिन करून फोटो आणि UPI/बँक माहिती जोडा:\n• लिंक: {login_url}\n• मोबाईल: *{mobile}*{password_line}",
                'already_completed_menu' => "👋 नमस्कार *{name}*! तुमचा *{turf}* टर्फ आधीच नोंदणीकृत आहे (स्टेटस: *{status}*).\n\n• डॅशबोर्ड: {login_url}\n• बुकिंग लिंक: {qr_url}\n\nनवीन टर्फ जोडण्यासाठी *NEW* लिहा, किंवा भाषा बदलण्यासाठी *LANG* लिहा.",
                'turf_approved' => "🎉 *आनंदाची बातमी {name}!*\n\nतुमचा *{turf}* टर्फ आता TurfBooking वर *APPROVED आणि LIVE* झाला आहे! 🏟️✨\n\n🔗 *खेळाडूंसोबत तुमची डायरेक्ट बुकिंग आणि QR लिंक शेअर करा:*\n{qr_url}\n\n📊 *बुकिंग व पेआउट्स व्यवस्थापित करा:*\n{login_url}",
                'turf_status_update' => "📢 *{turf} व्हेरिफिकेशन अपडेट*\n\nनमस्कार *{name}*, तुमच्या टर्फचे स्टेटस आता *{status}* झाले आहे.\nडॅशबोर्ड पहा: {login_url}",
                'idle_nudge' => "👋 नमस्कार *{name}*! *{turf}* ची नोंदणी पूर्ण होण्यासाठी फक्त १ मिनिट बाकी आहे *(0% कमिशन · ३० दिवस फ्री ट्रायल)*.\n\nपुढे सुरू ठेवण्यासाठी इथेच WhatsApp वर रिप्लाय द्या, किंवा वेबवर पूर्ण करा: {onboarding_url}",
                'select_turf_prompt' => "🏟️ नमस्कार *{name}*! तुम्हाला कोणता टर्फ *अपडेट (Update)* करायचा आहे?\n\n{turfs_list}\n\n_(टर्फचा क्रमांक पाठवा, किंवा नवीन टर्फ जोडण्यासाठी *NEW* लिहा.)_",
                'update_menu_body' => "🏟️ *टर्फ अपडेट मेनू: {turf}* ({status})\n• 💰 दर: *{rate_summary}*\n• 📸 फोटो: *{photos_count}* · बुकिंग: *{booking_state}*\n• 🔗 लिंक: {qr_url}\n\n✏️ *तुम्हाला काय अपडेट करायचे आहे?* (खालील मेनू निवडा किंवा *1–9* क्रमांक पाठवा):\n1️⃣ प्रति तास दर (Pricing)\n2️⃣ टर्फची वेळ (Hours)\n3️⃣ टर्फ फोटो (Photos)\n4️⃣ लोकेशन / GPS पिन\n5️⃣ खेळ (Sports)\n6️⃣ टर्फचे नाव व ग्राउंड प्रकार\n7️⃣ UPI / बँक पेआउट खाते\n8️⃣ {toggle_booking_label}\n9️⃣ नवीन टर्फ जोडा (*NEW*)",
                'edit_photos_prompt' => "📸 *{turf}* चे *१ ते ५ नवीन फोटो* इथे WhatsApp वर पाठवा!\n\n• जुने फोटो (*{count}*) काढून नवीन टाकण्यासाठी आधी *CLEAR* लिहा.\n• फोटो पाठवल्यावर *DONE* लिहा, किंवा मागे जाण्यासाठी *MENU* लिहा.",
                'edit_photos_cleared' => '🗑️ जुने फोटो काढले आहेत! आता *{turf}* चा किमान *१ नवीन फोटो* पाठवा.',
                'edit_payout_prompt' => "💳 *{turf}* साठी तुमचे *पेआउट खाते* पाठवा:\n\n• *UPI साठी:* तुमचा UPI ID पाठवा (उदा. *rahul@okaxis*)\n• *बँकेसाठी:* `AccountNo / IFSC / Name` पाठवा (उदा. *123456789012 / HDFC0001234 / Rahul Patil*)\n\n_(मागे जाण्यासाठी *MENU* लिहा)_",
                'invalid_payout' => '⚠️ कृपया वैध *UPI ID* (उदा. `name@upi`) किंवा `AccountNumber / IFSC / HolderName` पाठवा.',
                'turf_updated_success' => "✅ *{turf}* चा *{field}* यशस्वीरित्या अपडेट झाला!{extra_note}\n\nआणखी बदल करण्यासाठी *UPDATE* लिहा, किंवा मुख्य मेनूसाठी *0* लिहा.",
                'draft_promoted_to_pending' => "\n🎉 सर्व आवश्यक माहिती व फोटो पूर्ण झाले आहेत — *{turf}* आता *व्हेरिफिकेशनसाठी सबमिट* झाला आहे!",
                'exit_footer_hint' => "\n\n_(रद्द करण्यासाठी आणि मुख्य मेनूसाठी कधीही *0* किंवा *EXIT* लिहा)_",
                'exit_cancelled_prefix' => "🛑 *टर्फ नोंदणी रद्द केली आहे.*\n\n",
                'home_menu_owner' => "🏠 *TurfBooking पार्टनर मुख्य मेनू* ({name}){current_turf_line}\nपर्याय निवडा (*1–{max_opt}*):\n1️⃣ सध्याचा टर्फ अपडेट करा\n2️⃣ माझा टर्फ व QR बुकिंग लिंक\n3️⃣ नवीन टर्फ जोडा\n4️⃣ खेळण्यासाठी टर्फ बुक करा\n5️⃣ मोबाईल अ‍ॅप डाउनलोड करा\n6️⃣ सपोर्ट / मदत\n7️⃣ भाषा बदला{switch_turf_line}\n\n📲 *TurfBooking अ‍ॅप डाउनलोड करा:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'home_menu_guest' => "🏠 *TurfBooking मुख्य मेनू*\nआम्ही तुम्हाला कशी मदत करू शकतो? (*1–7* निवडा):\n1️⃣ खेळण्यासाठी टर्फ बुक करा\n2️⃣ तुमचा टर्फ नोंदणी करा *(0% कमिशन · ३० दिवस फ्री ट्रायल)*\n3️⃣ सध्याचा टर्फ अपडेट करा\n4️⃣ पार्टनर फायदे व माहिती\n5️⃣ डेमो कॉल / सपोर्ट\n6️⃣ मोबाईल अ‍ॅप डाउनलोड करा\n7️⃣ भाषा बदला\n\n📲 *TurfBooking अ‍ॅप डाउनलोड करा:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'menu_no_turf_found_reply' => "🏟️ *+91 {mobile} या नंबरवर नोंदणीकृत टर्फ आढळला नाही*\n\nया WhatsApp नंबरशी जोडलेला कोणताही टर्फ सध्या आढळला नाही.\n\n• २ मिनिटांत तुमचा टर्फ नोंदणी करण्यासाठी खाली *🚀 Onboard Turf* दाबा *(0% कमिशन · ३० दिवस फ्री ट्रायल)*.\n• जर तुमचा टर्फ दुसऱ्या मोबाईल नंबरवर नोंदणीकृत असेल, तर त्या नंबरवरून मेसेज करा किंवा लॉगिन करा: {login_url}",
                'menu_book_turf_reply' => "🏏 *तुमच्या जवळील स्पोर्ट्स टर्फ किंवा बॉक्स क्रिकेट बुक करा!*\n\n• 🌐 ऑनलाइन बुकिंग: {web_url}\n• 🤖 Android (Google Play): {play_store_url}\n• 🍎 iOS (App Store): {app_store_url}\n\n_(मुख्य मेनूसाठी कधीही *MENU* लिहा.)_",
                'menu_download_app_reply' => "📲 *TurfBooking मोबाईल अ‍ॅप डाउनलोड करा*\n\n🤖 *Google Play (Android):*\n{play_store_url}\n\n🍎 *App Store (iPhone / iOS):*\n{app_store_url}\n\n🌐 वेब पोर्टल: {app_url}\n\n_(मुख्य मेनूसाठी *MENU* लिहा.)_",
                'menu_partner_info_reply' => "🏟️ *TurfBooking वर तुमचा टर्फ का जोडावा?*\n\n✅ पहिले ३० दिवस *0% कमिशन फ्री ट्रायल*\n✅ खेळाडूंसाठी झटपट *QR कोड बुकिंग लिंक*\n✅ *ऑनलाइन + वॉक-इन स्लॉट्स* एकाच कॅलेंडरमध्ये\n✅ थेट *UPI आणि बँक पेआउट्स*\n\n🔗 अधिक माहिती: {partner_url}\nसुरू करण्यासाठी कधीही *2* किंवा *ONBOARD* लिहा!",
                'menu_support_reply' => "📞 *TurfBooking सपोर्ट टीम*\n\nतुमची विनंती नोंदवली आहे!\n\n📱 *सपोर्ट संपर्क क्रमांक:*\n• *+91 90961 89183*\n• *+91 91561 89183*\n• *+91 93071 89183*\n\n🌐 संपर्क: {contact_url}\n\n_(मुख्य मेनूसाठी *MENU* लिहा.)_",
                'menu_my_turfs_reply' => "🏟️ *तुमचे नोंदणीकृत टर्फ:*\n\n{turfs_summary}\n\n🔐 पार्टनर डॅशबोर्ड: {login_url}\n\nबदल करण्यासाठी *UPDATE* लिहा, किंवा मुख्य मेनूसाठी *MENU* लिहा.",
            ],

            'gu' => [
                'welcome_pick_lang' => "🏟️ *TurfBooking પાર્ટનર ઓનબોર્ડિંગમાં આપનું સ્વાગત છે!*\n*(0% કમિશન · 30 દિવસ ફ્રી ટ્રાયલ)*\n\nમાત્ર 2 મિનિટમાં WhatsApp પર તમારું સ્પોર્ટ્સ ટર્ફ / બોક્સ ક્રિકેટ રજીસ્ટર કરો.",
                'lang_switched' => '✅ ભાષા *ગુજરાતી* પસંદ કરવામાં આવી છે! (ભાષા બદલવા ગમે ત્યારે *LANG* લખો.)',
                'ask_owner_name' => '👋 નમસ્તે! કૃપા કરીને તમારું *પૂરું નામ* (ટર્ફ માલિક / મેનેજર) જણાવો.{suggested_hint}',
                'ask_turf_name' => "🏟️ આભાર *{name}*!\n\nતમારા *ટર્ફ / બોક્સ ક્રિકેટ વેન્યુનું નામ* શું છે?\n_(ઉદાહરણ: Star Box Cricket Arena)_",
                'ask_surface_type' => "🌱 *{turf}* નું ગ્રાઉન્ડ કયા પ્રકારનું છે?\n\n1️⃣ સિન્થેટિક ગ્રાસ (Synthetic)\n2️⃣ બોક્સ ક્રિકેટ મેટ (Mat)\n3️⃣ નેચરલ ઘાસ (Natural Grass)\n4️⃣ ઇન્ડોર કોર્ટ (Indoor)",
                'ask_location' => "📍 કૃપા કરીને *{turf}* નું *લોકેશન* મોકલો:\n\n• *સૌથી સરળ:* *📎 Attach* દબાવો → *Location* પસંદ કરી GPS પિન મોકલો, *અથવા*\n• તમારું *પૂરું સરનામું, શહેર અને રાજ્ય* લખો (દા.ત. _નવરંગપુરા, અમદાવાદ, ગુજરાત_)",
                'ask_sports' => "🏏 *{turf}* પર કઈ-કઈ *રમતો (Sports)* રમાય છે?\n_(નંબર અલ્પવિરામ સાથે મોકલો, દા.ત. *1, 2*, અથવા *ALL* લખો)_\n\n{sports_list}",
                'ask_hours' => "⏰ *{turf}* નો રોજનો *સમય (Operating Hours)* શું છે?\n\n1️⃣ સવારે 6:00 – રાત્રે 11:00\n2️⃣ સવારે 6:00 – રાત્રે 12:00\n3️⃣ સવારે 5:00 – રાત્રે 12:00\n4️⃣ 24 કલાક ખુલ્લું (24 Hours)",
                'ask_pricing' => "💰 તમારા ટર્ફનો *પ્રતિ કલાક ભાવ (₹)* કેટલો છે?\n\n• આખા અઠવાડિયાનો *એક જ ભાવ* હોય તો એક રકમ મોકલો (દા.ત. *1000*)\n• *સોમ–શુક્ર / શનિ–રવિ* અલગ ભાવ હોય તો બે રકમ મોકલો (દા.ત. *800 / 1200*)",
                'ask_photos' => "📸 છેલ્લું સ્ટેપ! કૃપા કરીને *{turf}* ના *1 થી 5 સ્પષ્ટ ફોટા* અહીં WhatsApp પર મોકલો.\n\n_(ફોટા મોકલ્યા પછી *DONE* લખો — અથવા પછીથી અપલોડ કરવા *SKIP* લખો.)_",
                'photo_received' => '✅ *ફોટો #{count} સેવ થઈ ગયો!* વધુ ફોટા મોકલો, અથવા સબમિટ કરવા *DONE* લખો.',
                'invalid_sports' => "⚠️ કૃપા કરીને લિસ્ટમાંથી ઓછામાં ઓછો એક સ્પોર્ટ નંબર પસંદ કરો:\n\n{sports_list}",
                'invalid_pricing' => '⚠️ કૃપા કરીને સાચો પ્રતિ કલાક ભાવ (₹) મોકલો — દા.ત. *1000* અથવા *800 / 1200*.',
                'invalid_location' => '⚠️ કૃપા કરીને WhatsApp *Location Pin* મોકલો અથવા તમારું *સરનામું, શહેર અને રાજ્ય* લખો.',
                'completed_pending' => "🎉 *અભિનંદન {name}! તમારું ટર્ફ \"{turf}\" બની ગયું છે અને વેરિફિકેશન માટે સબમિટ થઈ ગયું છે!*\n\n✅ *30-દિવસ ફ્રી ટ્રાયલ (0% કમિશન)* એક્ટિવેટ થઈ ગયું છે!\n\n🔐 *પાર્ટનર ડેશબોર્ડ લોગિન:*\n• લિંક: {login_url}\n• મોબાઇલ: *{mobile}*{password_line}\n\n🔗 *તમારી QR બુકિંગ લિંક:*\n{qr_url}\n\nઅમારી ટીમ ટૂંક સમયમાં વેરિફાય કરીને તમને WhatsApp પર જાણ કરશે! 🚀",
                'completed_draft' => "✅ *{name}, તમારું ડ્રાફ્ટ ટર્ફ \"{turf}\" અને એકાઉન્ટ તૈયાર છે!*\n\n📸 વેરિફિકેશન માટે માત્ર *1 ફોટો* બાકી છે. લોગિન કરીને ફોટા અને UPI/બેંક વિગતો ઉમેરો:\n• લિંક: {login_url}\n• મોબાઇલ: *{mobile}*{password_line}",
                'already_completed_menu' => "👋 નમસ્તે *{name}*! તમારું ટર્ફ *{turf}* પહેલેથી રજીસ્ટર છે (સ્ટેટસ: *{status}*).\n\n• ડેશબોર્ડ: {login_url}\n• બુકિંગ લિંક: {qr_url}\n\nનવું ટર્ફ ઉમેરવા *NEW* લખો, અથવા ભાષા બદલવા *LANG* લખો.",
                'turf_approved' => "🎉 *શુભ સમાચાર {name}!*\n\nતમારું ટર્ફ *{turf}* હવે TurfBooking પર *APPROVED અને LIVE* થઈ ગયું છે! 🏟️✨\n\n🔗 *ખેલાડીઓ સાથે તમારી ડાયરેક્ટ બુકિંગ અને QR લિંક શેર કરો:*\n{qr_url}\n\n📊 *બુકિંગ અને પેઆઉટ મેનેજ કરો:*\n{login_url}",
                'turf_status_update' => "📢 *{turf} વેરિફિકેશન અપડેટ*\n\nનમસ્તે *{name}*, તમારા ટર્ફનું સ્ટેટસ હવે *{status}* થયું છે.\nડેશબોર્ડ જુઓ: {login_url}",
                'idle_nudge' => "👋 નમસ્તે *{name}*! *{turf}* નું રજીસ્ટ્રેશન પૂરું કરવામાં માત્ર 1 મિનિટ બાકી છે *(0% કમિશન · 30 દિવસ ફ્રી ટ્રાયલ)*.\n\nઆગળ વધવા અહીં WhatsApp પર રિપ્લાય આપો, અથવા વેબ પર પૂરું કરો: {onboarding_url}",
                'select_turf_prompt' => "🏟️ નમસ્તે *{name}*! તમારે કયું ટર્ફ *અપડેટ (Update)* કરવું છે?\n\n{turfs_list}\n\n_(ટર્ફનો નંબર મોકલો, અથવા નવું ટર્ફ ઉમેરવા *NEW* લખો.)_",
                'update_menu_body' => "🏟️ *ટર્ફ અપડેટ મેનુ: {turf}* ({status})\n• 💰 ભાવ: *{rate_summary}*\n• 📸 ફોટા: *{photos_count}* · બુકિંગ: *{booking_state}*\n• 🔗 લિંક: {qr_url}\n\n✏️ *તમારે શું અપડેટ કરવું છે?* (નીચે મેનુ પસંદ કરો અથવા *1–9* નંબર મોકલો):\n1️⃣ પ્રતિ કલાક ભાવ (Pricing)\n2️⃣ ટર્ફનો સમય (Hours)\n3️⃣ ટર્ફ ફોટા (Photos)\n4️⃣ લોકેશન / GPS પિન\n5️⃣ રમતો (Sports)\n6️⃣ નામ અને ગ્રાઉન્ડ પ્રકાર\n7️⃣ UPI / બેંક પેઆઉટ\n8️⃣ {toggle_booking_label}\n9️⃣ નવું ટર્ફ ઉમેરો (*NEW*)",
                'edit_photos_prompt' => "📸 *{turf}* ના *1 થી 5 નવા ફોટા* અહીં WhatsApp પર મોકલો!\n\n• જૂના ફોટા (*{count}*) હટાવવા પહેલા *CLEAR* લખો.\n• ફોટા મોકલ્યા પછી *DONE* લખો, અથવા પાછા જવા *MENU* લખો.",
                'edit_photos_cleared' => '🗑️ જૂના ફોટા દૂર કર્યા! હવે *{turf}* નો ઓછામાં ઓછો *1 નવો ફોટો* મોકલો.',
                'edit_payout_prompt' => "💳 *{turf}* માટે તમારું *પેઆઉટ એકાઉન્ટ* મોકલો:\n\n• *UPI માટે:* UPI ID મોકલો (દા.ત. *rahul@okaxis*)\n• *બેંક માટે:* `AccountNo / IFSC / Name` મોકલો\n\n_(પાછા જવા *MENU* લખો)_",
                'invalid_payout' => '⚠️ કૃપા કરીને માન્ય *UPI ID* અથવા `AccountNumber / IFSC / HolderName` મોકલો.',
                'turf_updated_success' => "✅ *{turf}* માટે *{field}* અપડેટ થઈ ગયું!{extra_note}\n\nવધુ ફેરફાર કરવા *UPDATE* લખો, અથવા મુખ્ય મેનુ માટે *0* લખો.",
                'draft_promoted_to_pending' => "\n🎉 બધી વિગતો અને ફોટો પૂર્ણ થઈ ગયા — *{turf}* હવે *વેરિફિકેશન માટે સબમિટ* થઈ ગયું છે!",
                'exit_footer_hint' => "\n\n_(રદ કરવા અને મુખ્ય મેનુ માટે ગમે ત્યારે *0* અથવા *EXIT* લખો)_",
                'exit_cancelled_prefix' => "🛑 *ટર્ફ સેટઅપ રદ કરવામાં આવ્યું છે.*\n\n",
                'home_menu_owner' => "🏠 *TurfBooking પાર્ટનર મુખ્ય મેનુ* ({name}){current_turf_line}\nવિકલ્પ પસંદ કરો (*1–{max_opt}*):\n1️⃣ હાલનું ટર્ફ અપડેટ કરો\n2️⃣ મારું ટર્ફ અને QR બુકિંગ લિંક\n3️⃣ નવું ટર્ફ ઉમેરો\n4️⃣ રમવા માટે ટર્ફ બુક કરો\n5️⃣ મોબાઇલ એપ ડાઉનલોડ કરો\n6️⃣ સપોર્ટ / મદદ\n7️⃣ ભાષા બદલો{switch_turf_line}\n\n📲 *TurfBooking એપ ડાઉનલોડ કરો:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'home_menu_guest' => "🏠 *TurfBooking મુખ્ય મેનુ*\nઆજે અમે આપની શું મદદ કરી શકીએ? (*1–7* પસંદ કરો):\n1️⃣ રમવા માટે ટર્ફ બુક કરો\n2️⃣ તમારું ટર્ફ રજીસ્ટર કરો *(0% કમિશન · 30 દિવસ ફ્રી ટ્રાયલ)*\n3️⃣ હાલનું ટર્ફ અપડેટ કરો\n4️⃣ પાર્ટનર ફાયદા અને માહિતી\n5️⃣ ડેમો કોલ / સપોર્ટ\n6️⃣ મોબાઇલ એપ ડાઉનલોડ કરો\n7️⃣ ભાષા બદલો\n\n📲 *TurfBooking એપ ડાઉનલોડ કરો:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'menu_no_turf_found_reply' => "🏟️ *+91 {mobile} સાથે જોડાયેલ કોઈ ટર્ફ મળ્યું નથી*\n\nઆ WhatsApp નંબર પર હજુ કોઈ રજીસ્ટર્ડ ટર્ફ મળ્યું નથી.\n\n• 2 મિનિટમાં તમારું ટર્ફ રજીસ્ટર કરવા નીચે *🚀 Onboard Turf* દબાવો *(0% કમિશન · 30 દિવસ ફ્રી ટ્રાયલ)*.\n• જો તમારું ટર્ફ બીજા મોબાઇલ નંબરથી રજીસ્ટર હોય, તો તે નંબર પરથી મેસેજ કરો અથવા લોગિન કરો: {login_url}",
                'menu_book_turf_reply' => "🏏 *તમારી નજીકનું સ્પોર્ટ્સ ટર્ફ કે બોક્સ ક્રિકેટ બુક કરો!*\n\n• 🌐 ઓનલાઇન બુક કરો: {web_url}\n• 🤖 Android એપ (Google Play): {play_store_url}\n• 🍎 iOS એપ (App Store): {app_store_url}\n\n_(મુખ્ય મેનુ માટે *MENU* લખો.)_",
                'menu_download_app_reply' => "📲 *TurfBooking મોબાઇલ એપ ડાઉનલોડ કરો*\n\n🤖 *Google Play (Android):*\n{play_store_url}\n\n🍎 *App Store (iPhone / iOS):*\n{app_store_url}\n\n🌐 વેબ પોર્ટલ: {app_url}\n\n_(મુખ્ય મેનુ માટે *MENU* લખો.)_",
                'menu_partner_info_reply' => "🏟️ *TurfBooking પર તમારું ટર્ફ કેમ જોડવું?*\n\n✅ પ્રથમ 30 દિવસ *0% કમિશન ફ્રી ટ્રાયલ*\n✅ ખેલાડીઓ માટે *QR કોડ બુકિંગ લિંક*\n✅ *ઓનલાઇન + વોક-ઇન સ્લોટ્સ* મેનેજમેન્ટ\n✅ સીધા *UPI અને બેંક પેઆઉટ*\n\n🔗 વધુ માહિતી: {partner_url}\nશરૂ કરવા *2* અથવા *ONBOARD* લખો!",
                'menu_support_reply' => "📞 *TurfBooking સપોર્ટ ટીમ*\n\nઅમારી ટીમ ટૂંક સમયમાં સંપર્ક કરશે!\n\n📱 *સપોર્ટ સંપર્ક નંબર:*\n• *+91 90961 89183*\n• *+91 91561 89183*\n• *+91 93071 89183*\n\n🌐 વેબસાઇટ: {contact_url}\n\n_(મુખ્ય મેનુ માટે *MENU* લખો.)_",
                'menu_my_turfs_reply' => "🏟️ *તમારા રજીસ્ટર્ડ ટર્ફ:*\n\n{turfs_summary}\n\n🔐 પાર્ટનર ડેશબોર્ડ: {login_url}\n\nફેરફાર માટે *UPDATE* લખો, અથવા *MENU* લખો.",
            ],

            'hinglish' => [
                'welcome_pick_lang' => "🏟️ *TurfBooking Partner Onboarding mein aapka swagat hai!*\n*(0% Commission · 30-Day Free Trial)*\n\nSirf 2 minute mein WhatsApp par apna Turf / Box Cricket list karein.",
                'lang_switched' => '✅ Language *Hinglish* set ho gayi hai! (Language change karne ke liye kabhi bhi *LANG* likhein.)',
                'ask_owner_name' => '👋 Namaste! Apna *Full Name* (Turf Owner / Manager) batayein.{suggested_hint}',
                'ask_turf_name' => "🏟️ Shukriya *{name}*!\n\nAapke *Turf / Box Cricket Venue ka naam* kya hai?\n_(Example: Star Box Cricket Arena)_",
                'ask_surface_type' => "🌱 *{turf}* ka ground kis type ka hai?\n\n1️⃣ Synthetic Grass\n2️⃣ Box Cricket Mat\n3️⃣ Natural Grass\n4️⃣ Indoor Court",
                'ask_location' => "📍 Ab *{turf}* ki *Location* share karein:\n\n• *Sabse aasan:* *📎 Attach* dabayein → *Location* choose karke GPS pin bhejein, *YA*\n• Apna *Full Address, City aur State* type karein (e.g. _Near Shivaji Chowk, Andheri West, Mumbai, Maharashtra_)",
                'ask_sports' => "🏏 *{turf}* par kaun-kaun se *Sports* khele jaate hain?\n_(Numbers comma ke saath bhejein, jaise *1, 2*, ya *ALL* likhein)_\n\n{sports_list}",
                'ask_hours' => "⏰ *{turf}* ke daily *Operating Hours* kya hain?\n\n1️⃣ 6:00 AM – 11:00 PM\n2️⃣ 6:00 AM – 12:00 AM\n3️⃣ 5:00 AM – 12:00 AM\n4️⃣ Open 24 Hours\n\n_(Ya apna timing likhein jaise `6am to 10pm`)_",
                'ask_pricing' => "💰 Aapka *Hourly Booking Rate (₹)* kya hai?\n\n• Poore week *same rate* ke liye ek amount bhejein (e.g. *1000*)\n• *Mon–Fri / Sat–Sun* alag rate ke liye do amounts bhejein (e.g. *800 / 1200*)",
                'ask_photos' => "📸 Last step! *{turf}* ki *1 se 5 clear Photos* yahin WhatsApp par send karein.\n\n_(Photo bhejne ke baad *DONE* likhein — ya baad mein upload karne ke liye *SKIP* likhein.)_",
                'photo_received' => '✅ *Photo #{count} save ho gayi!* Aur photos bhejein, ya submit karne ke liye *DONE* likhein.',
                'invalid_sports' => "⚠️ Please list mein se kam se kam ek sport number select karein:\n\n{sports_list}",
                'invalid_pricing' => '⚠️ Please valid hourly price (₹) bhejein — jaise *1000* ya *800 / 1200*.',
                'invalid_location' => '⚠️ Please WhatsApp *Location Pin* bhejein ya apna *Address, City aur State* type karein.',
                'completed_pending' => "🎉 *Badhai ho {name}! Aapka turf \"{turf}\" create hokar verification ke liye submit ho gaya hai!*\n\n✅ *30-Day Free Trial (0% Commission)* active ho gaya hai!\n\n🔐 *Partner Dashboard Login:*\n• Link: {login_url}\n• Mobile: *{mobile}*{password_line}\n\n🔗 *Aapka QR Booking Link (approve hote hi live ho jayega):*\n{qr_url}\n\nHamari team jaldi verify karke aapko WhatsApp par update karegi! 🚀",
                'completed_draft' => "✅ *{name}, aapka draft turf \"{turf}\" aur Partner Account ready hai!*\n\n📸 Verification ke liye sirf *1 Turf Photo* baaki hai. Login karke photo aur UPI/Bank payout add karein:\n• Link: {login_url}\n• Mobile: *{mobile}*{password_line}",
                'already_completed_menu' => "👋 Hi *{name}*! Aapka turf *{turf}* already setup hai (Status: *{status}*).\n\n• Dashboard: {login_url}\n• Booking Link: {qr_url}\n\nNaya turf add karne ke liye *NEW* likhein, ya language badalne ke liye *LANG* likhein.",
                'turf_approved' => "🎉 *Good News {name}!*\n\nAapka turf *{turf}* ab TurfBooking par *APPROVED & LIVE* ho gaya hai! 🏟️✨\n\n🔗 *Players ke saath apna Direct Booking & QR Link share karein:*\n{qr_url}\n\n📊 *Bookings aur Payouts manage karein:*\n{login_url}",
                'turf_status_update' => "📢 *{turf} Verification Update*\n\nHi *{name}*, aapke turf ka status ab *{status}* ho gaya hai.\nDashboard dekhein: {login_url}",
                'idle_nudge' => "👋 Hi *{name}*! *{turf}* ki onboarding complete hone mein sirf 1 minute baaki hai *(0% Commission · 30-Day Free Trial)*.\n\nContinue karne ke liye yahin WhatsApp par reply karein, ya web par complete karein: {onboarding_url}",
                'select_turf_prompt' => "🏟️ Hi *{name}*! Aap kis turf ko *update ya manage* karna chahte hain?\n\n{turfs_list}\n\n_(Turf number reply karein, ya naya turf add karne ke liye *NEW* likhein.)_",
                'update_menu_body' => "🏟️ *Manage Turf: {turf}* ({status})\n• 💰 Rate: *{rate_summary}*\n• 📸 Photos: *{photos_count}* · Bookings: *{booking_state}*\n• 🔗 Link: {qr_url}\n\n✏️ *Kya update karna hai?* (Neeche menu tap karein ya *1–9* bhejein):\n1️⃣ Hourly Pricing\n2️⃣ Operating Hours\n3️⃣ Turf Photos\n4️⃣ Location / GPS Pin\n5️⃣ Sports Offered\n6️⃣ Name & Surface\n7️⃣ UPI / Bank Payout\n8️⃣ {toggle_booking_label}\n9️⃣ Add New Turf (*NEW*)",
                'edit_photos_prompt' => "📸 *{turf}* ki *1 se 5 nayi Photos* yahin WhatsApp par bhejein!\n\n• Purani photos (*{count}*) replace karne ke liye pehle *CLEAR* likhein.\n• Upload ke baad *DONE* likhein, ya wapas jaane ke liye *MENU* likhein.",
                'edit_photos_cleared' => '🗑️ Purani photos clear ho gayin! Ab *{turf}* ki kam se kam *1 nayi Photo* bhejein.',
                'edit_payout_prompt' => "💳 *{turf}* ka *Payout Account* update karein:\n\n• *UPI ke liye:* Apni UPI ID bhejein (e.g. *rahul@okaxis*)\n• *Bank ke liye:* `AccountNo / IFSC / HolderName` bhejein\n\n_(Cancel karne ke liye *MENU* likhein)_",
                'invalid_payout' => '⚠️ Please valid *UPI ID* (e.g. `name@okicici`) ya `AccountNumber / IFSC / HolderName` bhejein.',
                'turf_updated_success' => "✅ *{turf}* ka *{field}* update ho gaya!{extra_note}\n\nAur edit karne ke liye *UPDATE* likhein, ya Main Menu ke liye *0* likhein.",
                'draft_promoted_to_pending' => "\n🎉 Sabhi required details aur photo complete ho gayi hain — *{turf}* ab *verification ke liye submit* ho gaya hai!",
                'exit_footer_hint' => "\n\n_(Cancel karne aur Main Menu ke liye kabhi bhi *0* ya *EXIT* likhein)_",
                'exit_cancelled_prefix' => "🛑 *Turf setup cancel kar diya gaya hai.*\n\n",
                'home_menu_owner' => "🏠 *TurfBooking Partner Main Menu* ({name}){current_turf_line}\nOption choose karein (*1–{max_opt}*):\n1️⃣ Update Current Turf\n2️⃣ My Turf & QR Booking Link\n3️⃣ Add Another Turf\n4️⃣ Book a Turf (Player)\n5️⃣ Download Mobile App\n6️⃣ Talk to Support\n7️⃣ Change Language{switch_turf_line}\n\n📲 *Download TurfBooking App:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'home_menu_guest' => "🏠 *TurfBooking Main Menu*\nAaj hum aapki kya help kar sakte hain? (*1–7* choose karein):\n1️⃣ Book a Turf to Play\n2️⃣ List / Onboard My Turf *(0% Commission · 30-Day Free Trial)*\n3️⃣ Update Current Turf\n4️⃣ Partner Pricing & Benefits\n5️⃣ Request Demo Call / Support\n6️⃣ Download Mobile App\n7️⃣ Change Language\n\n📲 *Download TurfBooking App:*\n• Android: {play_store_url}\n• iOS: {app_store_url}",
                'menu_no_turf_found_reply' => "🏟️ *+91 {mobile} par koi Registered Turf nahi mila*\n\nIs WhatsApp number se linked koi turf abhi nahi mila.\n\n• 2 minute mein naya turf list karne ke liye neeche *🚀 Onboard Turf* tap karein *(0% Commission · 30-Day Free Trial)*.\n• Agar aapka turf kisi doosre number se registered hai, toh us WhatsApp number se message karein ya login karein: {login_url}",
                'menu_book_turf_reply' => "🏏 *Apne paas Sports Turf ya Box Cricket Book karein!*\n\n• 🌐 Online Book karein: {web_url}\n• 🤖 Android App (Google Play): {play_store_url}\n• 🍎 iOS App (App Store): {app_store_url}\n\n_(Main Menu ke liye kabhi bhi *MENU* likhein.)_",
                'menu_download_app_reply' => "📲 *Download Official TurfBooking Mobile App*\n\n🤖 *Google Play (Android):*\n{play_store_url}\n\n🍎 *App Store (iPhone / iOS):*\n{app_store_url}\n\n🌐 Web Portal: {app_url}\n\n_(Main Menu ke liye *MENU* likhein.)_",
                'menu_partner_info_reply' => "🏟️ *TurfBooking par apna Turf kyun list karein?*\n\n✅ First 30 days *0% Commission Free Trial*\n✅ Instant *QR Code Standee* for player bookings\n✅ *Online + Walk-in Slots* ek hi calendar mein\n✅ Direct *UPI & Bank Payouts*\n\n🔗 More info: {partner_url}\nReady hone par *2* ya *ONBOARD* likhein!",
                'menu_support_reply' => "📞 *TurfBooking Support Team*\n\nHumne aapki request note kar li hai!\n\n📱 *Support Contact Numbers:*\n• *+91 90961 89183*\n• *+91 91561 89183*\n• *+91 93071 89183*\n\n🌐 Contact: {contact_url}\n\n_(Main Menu ke liye *MENU* likhein.)_",
                'menu_my_turfs_reply' => "🏟️ *Aapke Turfs:*\n\n{turfs_summary}\n\n🔐 Partner Dashboard: {login_url}\n\nEdit karne ke liye *UPDATE* likhein, ya Main Menu ke liye *MENU* likhein.",
            ],
        ];
    }
}
