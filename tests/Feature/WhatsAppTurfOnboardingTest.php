<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Role;
use App\Models\SaasSetting;
use App\Models\Sport;
use App\Models\Turf;
use App\Models\User;
use App\Models\WhatsappOnboardingSession;
use App\Services\NotificationService;
use App\Services\TurfOnboardingProgress;
use App\Services\WhatsAppTurfOnboardingService;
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

    public function test_turf_owner_can_update_existing_turf_pricing_photos_payout_availability_and_switch_between_multiple_turfs(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/1235536072981098/messages' => Http::response([
                'messages' => [['id' => 'wamid.upd123']],
            ], 200),
            'https://graph.facebook.com/v21.0/media_new_photo' => Http::response([
                'url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/new_turf.jpg',
                'mime_type' => 'image/jpeg',
            ], 200),
            'https://lookaside.fbsbx.com/*' => Http::response('fake-jpeg-bytes-2', 200),
            'https://crm.infoleena.com/*' => Http::response(['status' => 'LEAD_INGESTED'], 201),
        ]);

        $phone = '919833112233';

        // 1. Onboard a Draft turf (skipping photo initially)
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Hi']], 'Vikram Rao');
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '1']]); // English
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Vikram Rao']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Vikram Turf Court 1']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '1']]); // Synthetic
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Andheri West, Mumbai, Maharashtra']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '1']]); // Box Cricket
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '1']]); // 6 AM - 11 PM
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '900']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'SKIP']]); // Creates Draft turf

        $session = WhatsappOnboardingSession::where('mobile', '9833112233')->latest('id')->firstOrFail();
        $turf1 = Turf::findOrFail($session->turf_id);
        $this->assertSame('Draft', $turf1->status);

        // 2. Owner messages "Update" -> opens Interactive Turf Update Menu
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Update']]);
        $session->refresh();
        $this->assertSame('update_menu', $session->step);

        // 3. Update Hourly Pricing (`edit_pricing` -> `1100 / 1500`)
        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['list_reply' => ['id' => 'edit_pricing', 'title' => '1. Hourly Pricing']],
        ]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '1100 / 1500']]);

        $slot = $turf1->fresh()->slots()->first();
        $this->assertEquals(1100.0, (float) $slot->pivot->mon);
        $this->assertEquals(1500.0, (float) $slot->pivot->sat);

        // 4. Add Photo via Update Menu -> automatically promotes Draft turf to Pending verification!
        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['button_reply' => ['id' => 'cmd_update', 'title' => '✏️ Update More']],
        ]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '3']]); // 3 = Turf Photos
        $this->sendWaWebhook($phone, [
            'type' => 'image',
            'image' => ['id' => 'media_new_photo', 'mime_type' => 'image/jpeg'],
        ]);
        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['button_reply' => ['id' => 'cmd_done', 'title' => '✅ Done']],
        ]);

        $turf1->refresh();
        $this->assertCount(1, $turf1->photos);
        $this->assertSame('Pending', $turf1->status);

        // 5. Update UPI Payout (`7` -> `vikram@okaxis`)
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'UPDATE']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '7']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'vikram@okaxis']]);

        $owner = User::findOrFail($session->user_id);
        $this->assertSame('upi', $owner->payout_method);
        $this->assertSame('vikram@okaxis', $owner->upi_id);

        // 6. Pause Online Bookings (`8`)
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'UPDATE']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '8']]);
        $this->assertFalse((bool) $turf1->fresh()->is_booking_open);

        // 7. Add a Second Turf (`NEW`) — notice it skips re-asking Owner Name and jumps straight to Turf Name!
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'NEW']]);
        $session2 = WhatsappOnboardingSession::where('mobile', '9833112233')->latest('id')->firstOrFail();
        $this->assertSame('turf_name', $session2->step);

        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Vikram Turf Court 2']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '2']]); // Mat
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Thane West, Maharashtra']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'ALL']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '4']]); // 24 Hours
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '1300']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'SKIP']]);

        $this->assertSame(2, $owner->manageableTurfs()->count());

        // 8. Owner with 2 turfs sends "UPDATE" -> gets Multi-Turf Selector (`select_turf`), picks Court 1, and renames it!
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'UPDATE']]);
        $session2->refresh();
        $this->assertSame('select_turf', $session2->step);

        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['list_reply' => ['id' => 'pick_turf_'.$turf1->id, 'title' => 'Vikram Turf Court 1']],
        ]);
        $session2->refresh();
        $this->assertSame('update_menu', $session2->step);
        $this->assertSame($turf1->id, $session2->turf_id);

        // Rename Turf & change surface (`6` -> `Vikram Premier Arena` -> `3` Natural)
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '6']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Vikram Premier Arena']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '3']]);

        $turf1->refresh();
        $this->assertSame('Vikram Premier Arena', $turf1->name);
        $this->assertSame('Natural', $turf1->type);

        // 9. Existing owner accidentally starts NEW turf onboarding, then hits EXIT / 0 -> cancels & redirects to Partner Main Menu!
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'NEW']]);
        $accidentalSession = WhatsappOnboardingSession::where('mobile', '9833112233')->latest('id')->firstOrFail();
        $this->assertSame('turf_name', $accidentalSession->step);

        $this->sendWaWebhook($phone, [
            'type' => 'interactive',
            'interactive' => ['button_reply' => ['id' => 'cmd_exit', 'title' => '❌ Exit Setup']],
        ]);

        $accidentalSession->refresh();
        $this->assertSame('home_menu', $accidentalSession->step);
        $this->assertSame(2, $owner->manageableTurfs()->count()); // No junk 3rd turf created!

        // From Partner Main Menu:
        // option 2 shows My Turfs & QR Links; option 8 opens Turf Selector (`select_turf`); option 1 opens `update_menu` for Current Turf directly!
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '2']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '8']]);
        $accidentalSession->refresh();
        $this->assertSame('select_turf', $accidentalSession->step);

        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'MENU']]);
        $this->assertSame('home_menu', $accidentalSession->fresh()->step);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '1']]);
        $this->assertSame('update_menu', $accidentalSession->fresh()->step);
    }

    public function test_visitor_who_starts_onboarding_mistakenly_can_exit_to_guest_main_menu_and_browse_options(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/1235536072981098/messages' => Http::response([
                'messages' => [['id' => 'wamid.exit123']],
            ], 200),
            'https://crm.infoleena.com/*' => Http::response(['status' => 'LEAD_INGESTED'], 201),
        ]);

        $phone = '919844556677';

        // Visitor starts onboarding by mistake, enters name, then taps "❌ Exit Setup" at turf_name
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Start in English']], 'Aarav');
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'Aarav Mehta']]);

        $session = WhatsappOnboardingSession::where('mobile', '9844556677')->latest('id')->firstOrFail();
        $this->assertSame('turf_name', $session->step);

        // User types "EXIT" -> must NOT be saved as turf_name; must redirect to home_menu!
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'EXIT']]);
        $session->refresh();
        $this->assertSame('home_menu', $session->step);
        $this->assertNull($session->getData('turf_name'));

        // Idle nudge command must NOT nudge someone sitting on home_menu
        $session->update(['last_interaction_at' => now()->subHours(4)]);
        $this->artisan('whatsapp:onboarding-nudges --minutes=180')->assertSuccessful();
        $this->assertNull($session->fresh()->nudge_sent_at);

        // From Guest Main Menu:
        // 1 = Book a Turf, 3 = Update Current Turf (present in Main Menu even for guests!), 4 = Partner Benefits, 5 = Request Demo/Support (syncs to CRM), 6 = Download Mobile App
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '1']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '3']]);
        $noTurfMsg = collect($session->fresh()->messages_log)->last()['body'] ?? '';
        $this->assertStringContainsString('No Registered Turf Found', $noTurfMsg);

        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '4']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '5']]);
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '6']]);

        // Re-opening MENU from home_menu must show clean Main Menu WITH "Update Current Turf" and WITHOUT "Turf setup cancelled"
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => 'MENU']]);
        $lastLogBody = collect($session->fresh()->messages_log)->last()['body'] ?? '';
        $this->assertStringNotContainsString('cancelled', strtolower($lastLogBody));
        $this->assertStringContainsString('Update Current Turf', $lastLogBody);
        $this->assertStringContainsString('play.google.com/store/apps/details?id=com.infoleena.turf.booking', $lastLogBody);
        $this->assertStringContainsString('apps.apple.com/in/app/turf-booking/id6788572230', $lastLogBody);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'crm.infoleena.com'));

        // Later, choosing 2 ("List / Onboard Turf") cleanly restarts onboarding
        $this->sendWaWebhook($phone, ['type' => 'text', 'text' => ['body' => '2']]);
        $freshSession = WhatsappOnboardingSession::where('mobile', '9844556677')->latest('id')->firstOrFail();
        $this->assertSame('owner_name', $freshSession->step);
    }

    public function test_communication_language_is_asked_only_once_on_first_contact_and_remembered_forever_afterwards(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/1235536072981098/messages' => Http::response([
                'messages' => [['id' => 'wamid.langonce123']],
            ], 200),
            'https://crm.infoleena.com/*' => Http::response(['status' => 'LEAD_INGESTED'], 201),
        ]);

        // --- PART A: Brand-new lead/visitor (even greeting in Devanagari "नमस्कार") is asked language ONCE, then remembered across RESTART & future sessions ---
        $leadPhone = '919855112233';

        // 1. First-ever contact ("नमस्कार") -> must NOT guess Hindi over Marathi; asks Language Picker ONCE!
        $this->sendWaWebhook($leadPhone, ['type' => 'text', 'text' => ['body' => 'नमस्कार']], 'Sagar Jadhav');
        $leadSession = WhatsappOnboardingSession::where('mobile', '9855112233')->latest('id')->firstOrFail();
        $this->assertSame('language', $leadSession->step);
        $this->assertFalse((bool) $leadSession->language_selected);

        // 2. User picks Marathi (`3`) -> remembered!
        $this->sendWaWebhook($leadPhone, ['type' => 'text', 'text' => ['body' => '3']]);
        $leadSession->refresh();
        $this->assertSame('mr', $leadSession->language);
        $this->assertTrue((bool) $leadSession->language_selected);
        $this->assertSame('owner_name', $leadSession->step);

        // 3. User enters name, then types "RESTART" -> must NOT ask language again; restarts directly at owner_name in Marathi!
        $this->sendWaWebhook($leadPhone, ['type' => 'text', 'text' => ['body' => 'Sagar Jadhav']]);
        $this->assertSame('turf_name', $leadSession->fresh()->step);

        $this->sendWaWebhook($leadPhone, ['type' => 'text', 'text' => ['body' => 'RESTART']]);
        $restartedSession = WhatsappOnboardingSession::where('mobile', '9855112233')->latest('id')->firstOrFail();
        $this->assertSame('mr', $restartedSession->language);
        $this->assertTrue((bool) $restartedSession->language_selected);
        $this->assertSame('owner_name', $restartedSession->step);

        // 4. Days later (previous session abandoned), user messages "Hi" -> skips language picker and greets directly at owner_name in Marathi!
        $restartedSession->update(['status' => 'abandoned']);
        $this->sendWaWebhook($leadPhone, ['type' => 'text', 'text' => ['body' => 'Hi']], 'Sagar Jadhav');
        $futureSession = WhatsappOnboardingSession::where('mobile', '9855112233')->latest('id')->firstOrFail();
        $this->assertNotSame($restartedSession->id, $futureSession->id);
        $this->assertSame('mr', $futureSession->language);
        $this->assertTrue((bool) $futureSession->language_selected);
        $this->assertSame('owner_name', $futureSession->step);
        $this->assertNull($futureSession->getData('owner_name')); // "Hi" was NOT saved as owner_name!

        // --- PART B: Website-registered Turf Owner (`whatsapp_language = null`) chatting on WhatsApp for the VERY FIRST time ---
        $webOwner = User::create([
            'name' => 'Mehul Shah',
            'email' => 'mehul@turf.infoleena.com',
            'mobile' => '9866778899',
            'password' => bcrypt('password'),
            'whatsapp_language' => null,
        ]);
        $loc = Location::create([
            'user_id' => $webOwner->id,
            'name' => 'Shah Arena (Ahmedabad)',
            'address' => 'Navrangpura, Ahmedabad, Gujarat',
            'latitude' => 23.0365,
            'longitude' => 72.5611,
            'contact_number' => '9866778899',
            'email' => $webOwner->email,
        ]);
        $webTurf = Turf::create([
            'location_id' => $loc->id,
            'name' => 'Shah Box Cricket',
            'type' => 'Synthetic',
            'is_active' => true,
            'status' => 'Approved',
            'onboarded_by' => $webOwner->id,
            'is_booking_open' => true,
        ]);

        // 1. Web owner sends "UPDATE" on WhatsApp for the very first time -> asked communication language ONCE!
        $this->sendWaWebhook('919866778899', ['type' => 'text', 'text' => ['body' => 'UPDATE']], 'Mehul Shah');
        $ownerSession = WhatsappOnboardingSession::where('mobile', '9866778899')->latest('id')->firstOrFail();
        $this->assertSame('language', $ownerSession->step);
        $this->assertFalse((bool) $ownerSession->language_selected);
        $this->assertSame('update_menu', $ownerSession->getData('return_step'));

        // 2. Web owner chooses Gujarati (`4`) -> persists `users.whatsapp_language = 'gu'` immediately and opens `update_menu`!
        $this->sendWaWebhook('919866778899', ['type' => 'text', 'text' => ['body' => '4']]);
        $ownerSession->refresh();
        $webOwner->refresh();
        $this->assertSame('gu', $webOwner->whatsapp_language);
        $this->assertSame('gu', $ownerSession->language);
        $this->assertTrue((bool) $ownerSession->language_selected);
        $this->assertSame('update_menu', $ownerSession->step);
        $this->assertSame($webTurf->id, $ownerSession->turf_id);

        // 3. Even if all sessions are completed/abandoned, next time Mehul messages "Hi" or "NEW", Gujarati is remembered without asking again!
        $ownerSession->update(['status' => 'completed', 'step' => 'completed']);
        $this->sendWaWebhook('919866778899', ['type' => 'text', 'text' => ['body' => 'Hi']]);
        $this->assertSame('update_menu', $ownerSession->fresh()->step);
        $this->assertSame('gu', $ownerSession->fresh()->language);

        $this->sendWaWebhook('919866778899', ['type' => 'text', 'text' => ['body' => 'NEW']]);
        $newTurfSession = WhatsappOnboardingSession::where('mobile', '9866778899')->latest('id')->firstOrFail();
        $this->assertSame('gu', $newTurfSession->language);
        $this->assertTrue((bool) $newTurfSession->language_selected);
        $this->assertSame('turf_name', $newTurfSession->step);

        // --- PART C: First-time visitor who immediately sends "MENU" / "0" is asked language ONCE and then lands on Main Menu ---
        $guestPhone = '919877001122';
        $this->sendWaWebhook($guestPhone, ['type' => 'text', 'text' => ['body' => 'MENU']], 'Priya');
        $guestSession = WhatsappOnboardingSession::where('mobile', '9877001122')->latest('id')->firstOrFail();
        $this->assertSame('language', $guestSession->step);
        $this->assertSame('home_menu', $guestSession->getData('return_step'));

        $this->sendWaWebhook($guestPhone, ['type' => 'text', 'text' => ['body' => '2']]); // Hindi
        $guestSession->refresh();
        $this->assertSame('hi', $guestSession->language);
        $this->assertTrue((bool) $guestSession->language_selected);
        $this->assertSame('home_menu', $guestSession->step);
        $hindiMenuBody = collect($guestSession->messages_log)->last()['body'] ?? '';
        $this->assertStringContainsString('मौजूदा टर्फ अपडेट करें', $hindiMenuBody);

        // --- PART D: SaaS Admin without personal turf can open "3. Update Current Turf" from Main Menu, and formatted DB phone numbers match ---
        $saasRole = Role::firstOrCreate(['name' => 'saas-admin'], ['display_name' => 'SaaS Admin']);
        $saasAdmin = User::create([
            'name' => 'Sandeep Rathod',
            'email' => 'sandeep198558@gmail.com',
            'mobile' => '+91 96645 88677',
            'password' => bcrypt('password'),
            'whatsapp_language' => 'en',
        ]);
        $saasAdmin->roles()->syncWithoutDetaching([$saasRole->id]);

        $this->sendWaWebhook('919664588677', ['type' => 'text', 'text' => ['body' => 'MENU']], 'Sandeep Rathod');
        $adminSession = WhatsappOnboardingSession::where('mobile', '9664588677')->latest('id')->firstOrFail();
        $this->assertSame('home_menu', $adminSession->step);

        // Choosing 3 ("Update Current Turf") from Main Menu opens `update_menu` for platform turf ($webTurf)
        $this->sendWaWebhook('919664588677', ['type' => 'text', 'text' => ['body' => '3']], 'Sandeep Rathod');
        $adminSession->refresh();
        $this->assertSame('update_menu', $adminSession->step);
        $this->assertSame($webTurf->id, $adminSession->turf_id);

        // --- PART E: Cold lead outside 24h window automatically dispatches Approved Meta Template instead of hitting #131047 ---
        $svc = app(WhatsAppTurfOnboardingService::class);
        $this->assertFalse($svc->hasOpen24HourWindow('9594781364'));
        $coldInvite = $svc->startOrInvite('9594781364', 'Cold Facebook Lead', null, false);
        $this->assertTrue($coldInvite['ok']);
        $this->assertSame('template', $coldInvite['mode']);

        $coldSession = WhatsappOnboardingSession::where('mobile', '9594781364')->firstOrFail();
        $nudgeCold = $svc->nudgeOrReopenSession($coldSession);
        $this->assertTrue($nudgeCold['ok']);
        $this->assertSame('template', $nudgeCold['mode']);

        // Once the customer replies on WhatsApp (e.g. tapping "Confirm Venue Details" on the UTILITY template),
        // the 24h window opens, language is asked ONCE, and subsequent nudges send interactive prompts directly!
        $this->sendWaWebhook('919594781364', [
            'type' => 'button',
            'button' => ['text' => 'Confirm Venue Details', 'payload' => 'Confirm Venue Details'],
        ], 'Cold Facebook Lead');
        $this->assertTrue($svc->hasOpen24HourWindow('9594781364'));
        $this->assertSame('language', $coldSession->fresh()->step);
        $nudgeOpen = $svc->nudgeOrReopenSession($coldSession->fresh());
        $this->assertTrue($nudgeOpen['ok']);
        $this->assertSame('interactive', $nudgeOpen['mode']);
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
