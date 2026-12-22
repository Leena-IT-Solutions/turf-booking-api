<?php

namespace Tests\Feature;

use App\Models\SaasSetting;
use App\Models\Sport;
use App\Models\Turf;
use App\Models\User;
use App\Models\WhatsappOnboardingSession;
use App\Services\NotificationService;
use App\Services\TurfOnboardingProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WhatsAppTurfOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        SaasSetting::create([
            'app_name' => 'TurfBooking',
            'whatsapp_phone_number_id' => '1235536072981098',
            'whatsapp_token' => 'test_wa_cloud_token',
            'whatsapp_verify_token' => 'crm_meta_verify_2026',
            'free_trial_days' => 30,
        ]);

        Sport::create(['name' => 'Box Cricket', 'is_active' => true]);
        Sport::create(['name' => 'Football', 'is_active' => true]);
        Sport::create(['name' => 'Pickleball', 'is_active' => true]);
    }

    public function test_end_to_end_marathi_whatsapp_turf_onboarding_provisions_complete_pending_turf_and_trial_owner(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/1235536072981098/messages' => Http::response([
                'messages' => [['id' => 'wamid.mock123']],
            ], 200),
            'https://graph.facebook.com/v21.0/media_photo_1' => Http::response([
                'url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/turf1.jpg',
                'mime_type' => 'image/jpeg',
            ], 200),
            'https://lookaside.fbsbx.com/*' => Http::response('fake-jpeg-binary-bytes', 200),
            'https://crm.infoleena.com/*' => Http::response(['status' => 'LEAD_INGESTED'], 201),
        ]);

        $phone = '919822334455';

        // 1. User says "Hi" -> gets language picker
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Hi']], 'Rahul Patil');
        $session = WhatsappOnboardingSession::where('mobile', '9822334455')->firstOrFail();
        $this->assertSame('language', $session->step);

        // 2. User picks Marathi (`lang_mr`)
        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['list_reply' => ['id' => 'lang_mr', 'title' => '3. मराठी (Marathi)']],
        ]);
        $session->refresh();
        $this->assertSame('mr', $session->language);
        $this->assertSame('owner_name', $session->step);

        // 3. User confirms suggested profile name in 1 tap
        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['button_reply' => ['id' => 'use_suggested_name', 'title' => '✅ Rahul Patil']],
        ]);
        $session->refresh();
        $this->assertSame('Rahul Patil', $session->getData('owner_name'));
        $this->assertSame('turf_name', $session->step);

        // 4. User enters Turf Name
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'शिवनेरी बॉक्स क्रिकेट पुणे']]);
        $session->refresh();
        $this->assertSame('surface_type', $session->step);

        // 5. User selects Synthetic surface
        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['button_reply' => ['id' => 'surf_synthetic', 'title' => '1. Synthetic']],
        ]);
        $session->refresh();
        $this->assertSame('location', $session->step);

        // 6. User shares WhatsApp Location Pin in Pune, Maharashtra
        $this->sendWaWebhook($phone, [
            'type' => 'location',
            'location' => [
                'latitude' => 18.5204,
                'longitude' => 73.8567,
                'name' => 'Shivneri Arena',
                'address' => 'Hinjewadi Phase 1, Pune, Maharashtra',
            ],
        ]);
        $session->refresh();
        $this->assertSame('sports', $session->step);
        $this->assertSame('27', $session->getData('state_code'));

        // 7. User selects Sports using Devanagari digits ("१, २" -> Box Cricket & Football)
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '१, २']]);
        $session->refresh();
        $this->assertSame('hours', $session->step);
        $this->assertCount(2, $session->getData('sport_ids'));

        // 8. User picks Operating Hours (6 AM - 11 PM)
        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['button_reply' => ['id' => 'hrs_6_23', 'title' => '1. 6 AM - 11 PM']],
        ]);
        $session->refresh();
        $this->assertSame('pricing', $session->step);

        // 9. User enters split Weekday / Weekend rate in Devanagari digits ("८०० / १२००")
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '८०० / १२००']]);
        $session->refresh();
        $this->assertSame('photos', $session->step);
        $this->assertEquals(800.0, $session->getData('weekday_rate'));
        $this->assertEquals(1200.0, $session->getData('weekend_rate'));

        // 10. User sends 1 Turf Photo via WhatsApp
        $this->sendWaWebhook($phone, [
            'type' => 'image',
            'image' => ['id' => 'media_photo_1', 'mime_type' => 'image/jpeg'],
        ]);
        $session->refresh();
        $this->assertCount(1, $session->getData('photos'));

        // 11. User taps "✅ Submit Turf" (`cmd_done`)
        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['button_reply' => ['id' => 'cmd_done', 'title' => '✅ Submit Turf']],
        ]);

        $session->refresh();
        $this->assertSame('completed', $session->status);
        $this->assertNotNull($session->user_id);
        $this->assertNotNull($session->turf_id);

        $owner = User::findOrFail($session->user_id);
        $this->assertSame('9822334455', $owner->mobile);
        $this->assertSame('mr', $owner->whatsapp_language);
        $this->assertTrue($owner->hasRole('turf-admin'));
        $this->assertTrue($owner->onTrial());

        $turf = Turf::with(['location', 'photos', 'sports', 'slots', 'turfSetting'])->findOrFail($session->turf_id);
        $this->assertSame('Pending', $turf->status);
        $this->assertSame('शिवनेरी बॉक्स क्रिकेट पुणे', $turf->name);
        $this->assertCount(1, $turf->photos);
        $this->assertCount(2, $turf->sports);
        $this->assertSame('27', $turf->turfSetting->state_code);

        // Verify all required 12-step wizard checks pass!
        $progress = TurfOnboardingProgress::evaluate($turf, $turf->location, $owner);
        $this->assertTrue($progress['required_completed']);

        // Verify weekday vs weekend slot pricing was applied accurately
        $firstSlot = $turf->slots->first();
        $this->assertNotNull($firstSlot);
        $this->assertEquals(800.0, (float) $firstSlot->pivot->mon);
        $this->assertEquals(1200.0, (float) $firstSlot->pivot->sat);

        // 12. When SaaS Admin Approves the turf, owner receives Marathi WhatsApp live link alert!
        NotificationService::notifyTurfVerificationStatus($turf, 'Approved');

        Http::assertSent(function ($req) use ($turf) {
            if (! str_contains($req->url(), '/messages')) {
                return false;
            }
            $body = (string) ($req['text']['body'] ?? '');

            return str_contains($body, 'APPROVED आणि LIVE') && str_contains($body, $turf->qrUrl());
        });
    }

    public function test_owner_can_switch_language_mid_conversation_and_receive_idle_nudge(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/1235536072981098/messages' => Http::response([
                'messages' => [['id' => 'wamid.mock456']],
            ], 200),
        ]);

        // Trigger via CRM authenticated invite bridge (also tests credential hydration)
        $this->withHeader('X-CRM-Webhook-Key', 'lits_crm_intake_2026')
            ->postJson('/api/webhooks/whatsapp-onboarding/invite', [
                'mobile' => '9876543210',
                'name' => 'Ketan Patel',
                'language' => 'en',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $session = WhatsappOnboardingSession::where('mobile', '9876543210')->firstOrFail();
        $this->assertSame('en', $session->language);
        $this->assertSame('owner_name', $session->step);

        // Confirm owner name
        $this->sendWaWebhook('919876543210', ['type' => 'text', 'text' => ['body' => 'Ketan Patel']]);
        $session->refresh();
        $this->assertSame('turf_name', $session->step);

        // Switch language mid-chat to Gujarati (`LANG` -> `4`)
        $this->sendWaWebhook('919876543210', ['type' => 'text', 'text' => ['body' => 'LANG']]);
        $this->sendWaWebhook('919876543210', ['type' => 'text', 'text' => ['body' => '4']]);

        $session->refresh();
        $this->assertSame('gu', $session->language);
        $this->assertSame('turf_name', $session->step);
        $this->assertSame('Ketan Patel', $session->getData('owner_name'));

        // Simulate 4 hours of inactivity and run nudge command
        $session->update(['last_interaction_at' => now()->subHours(4)]);
        $this->artisan('whatsapp:onboarding-nudges --minutes=180')->assertSuccessful();

        $session->refresh();
        $this->assertNotNull($session->nudge_sent_at);
    }

    protected function sendWaWebhook(string $from, array $messagePart, string $profileName = 'Turf Partner'): void
    {
        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [[
                            'wa_id' => $from,
                            'profile' => ['name' => $profileName],
                        ]],
                        'messages' => [array_merge(['from' => $from, 'id' => 'wamid.'.uniqid()], $messagePart)],
                    ],
                ]],
            ]],
        ];

        $this->postJson('/api/whatsapp/webhook', $payload)->assertOk();
    }
}
