<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SaasSetting;
use App\Models\Sport;
use App\Models\Turf;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PartnerMobileOnboardingTest extends TestCase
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

        Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']);
        Role::firstOrCreate(['name' => 'turf-admin'], ['display_name' => 'Turf Admin']);
        Role::firstOrCreate(['name' => 'manager'], ['display_name' => 'Manager']);

        Sport::create(['name' => 'Box Cricket', 'is_active' => true]);
        Sport::create(['name' => 'Football', 'is_active' => true]);
    }

    public function test_web_turf_owner_registration_redirects_to_download_app_and_exchanges_handover_token(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.otp1']]], 200),
            'https://crm.infoleena.com/*' => Http::response(['status' => 'LEAD_INGESTED'], 201),
        ]);

        // Verify /register?role=owner, /register-turf, and Facebook UTM automatically pre-select Turf Owner mode
        $this->get('/register?role=owner')->assertOk()->assertSee('Register as a Turf Owner');
        $this->get('/register-turf')->assertOk()->assertSee('Register as a Turf Owner');
        $this->get('/register?utm_source=facebook')->assertOk()->assertSee('Register as a Turf Owner');

        $component = Volt::test('pages.auth.register', ['accountType' => 'owner'])
            ->assertSet('accountType', 'owner')
            ->set('name', 'Vikram Deshmukh')
            ->set('mobile', '9876501234')
            ->set('password', 'Password@123')
            ->call('sendOtp')
            ->assertSet('step', 2);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'whatsapp_919876501234'],
            ['token' => Hash::make('123456'), 'created_at' => now()]
        );

        $component->set('otp', '123456')
            ->call('verifyAndRegister')
            ->assertRedirect(route('partner.download-app', absolute: false));

        $user = User::where('mobile', '9876501234')->firstOrFail();
        $this->assertTrue($user->hasRole('turf-admin'));
        $this->assertTrue($user->hasRole('manager'));
        $this->assertTrue($user->onTrial());

        // Visit /partner/download-app as the newly registered owner
        $downloadResponse = $this->actingAs($user)->get(route('partner.download-app'));
        $downloadResponse->assertOk();
        $downloadResponse->assertSee('Partner Account Ready');

        $handoverCode = session('partner_app_handover_code');
        $this->assertNotEmpty($handoverCode);
        $this->assertSame($user->id, Cache::get('app_handover_'.$handoverCode));

        // Mobile app exchanges handover code for Sanctum token + partner_summary
        $exchange = $this->postJson('/api/auth/exchange-handover', [
            'code' => $handoverCode,
        ]);

        $exchange->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.partner_summary.is_partner', true)
            ->assertJsonPath('user.partner_summary.needs_onboarding', true)
            ->assertJsonPath('user.partner_summary.turfs_count', 0);

        $this->assertNotEmpty($exchange->json('access_token'));
    }

    public function test_api_owner_registration_and_whatsapp_otp_login_work_without_password_friction(): void
    {
        Http::fake([
            'https://crm.infoleena.com/*' => Http::response(['status' => 'LEAD_INGESTED'], 201),
        ]);

        Cache::put('whatsapp_verified_919811223344', true, now()->addMinutes(15));

        // Mobile app owner registration without email
        $reg = $this->postJson('/api/register', [
            'name' => 'Amit Kulkarni',
            'email' => '',
            'mobile' => '9811223344',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'account_type' => 'owner',
        ]);

        $reg->assertCreated()
            ->assertJsonPath('user.partner_summary.is_partner', true)
            ->assertJsonPath('user.partner_summary.needs_onboarding', true);

        // Passwordless WhatsApp OTP login
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'whatsapp_919811223344'],
            ['token' => Hash::make('654321'), 'created_at' => now()]
        );

        $otpLogin = $this->postJson('/api/login-whatsapp-otp', [
            'mobile' => '9811223344',
            'otp' => '654321',
        ]);

        $otpLogin->assertOk()
            ->assertJsonPath('user.mobile', '9811223344')
            ->assertJsonPath('user.partner_summary.is_partner', true);
    }

    public function test_customer_can_claim_partner_role_and_complete_in_app_turf_onboarding_flow(): void
    {
        Http::fake([
            'https://crm.infoleena.com/*' => Http::response(['status' => 'LEAD_INGESTED'], 201),
        ]);

        $user = User::factory()->create([
            'name' => 'Rohan Shinde',
            'email' => 'rohan@example.com',
            'mobile' => '9766554433',
        ]);
        $user->roles()->attach(Role::where('name', 'customer')->first()->id);

        // 1. Upgrade customer to Turf Partner
        $claim = $this->actingAs($user, 'sanctum')->postJson('/api/partner/claim');
        $claim->assertOk()
            ->assertJsonPath('user.partner_summary.is_partner', true)
            ->assertJsonPath('user.partner_summary.on_trial', true);

        // 2. Fetch onboarding catalog
        $catalog = $this->actingAs($user, 'sanctum')->getJson('/api/partner/onboarding/catalog');
        $catalog->assertOk()
            ->assertJsonStructure(['surface_types', 'sports', 'facilities', 'equipments', 'states', 'partner_summary', 'turfs']);

        $sportIds = collect($catalog->json('sports'))->pluck('id')->all();

        // 3. Save Step 1 & 2 (Venue, GPS, Surface, Sports)
        $saveVenue = $this->actingAs($user, 'sanctum')->postJson('/api/partner/turfs/save-step', [
            'section' => 'venue',
            'turf_name' => 'Rohan Arena Box Cricket',
            'surface_type' => 'Synthetic',
            'area' => '100 x 60 ft',
            'address' => 'Baner Road, Near Highway, Pune',
            'city' => 'Pune',
            'pincode' => '411045',
            'state_code' => '27',
            'latitude' => 18.5590,
            'longitude' => 73.7868,
            'contact_number' => '9766554433',
            'sport_ids' => $sportIds,
        ]);

        $saveVenue->assertOk()
            ->assertJsonPath('turf.status', 'Draft')
            ->assertJsonPath('turf.name', 'Rohan Arena Box Cricket');

        $turfId = $saveVenue->json('turf.id');
        $this->assertNotNull($turfId);

        // 4. Upload Turf Photo (Step 3)
        $photoUpload = $this->actingAs($user, 'sanctum')->postJson("/api/partner/turfs/{$turfId}/photos", [
            'photos' => [
                UploadedFile::fake()->image('turf_floodlights.jpg', 1200, 800),
            ],
        ]);
        $photoUpload->assertOk();
        $this->assertCount(1, $photoUpload->json('turf.photos'));

        // 5. Save Operating Hours & Weekday/Weekend Pricing (Step 4)
        $savePricing = $this->actingAs($user, 'sanctum')->postJson('/api/partner/turfs/save-step', [
            'section' => 'schedule_pricing',
            'turf_id' => $turfId,
            'open_from' => '06:00',
            'open_to' => '23:00',
            'pricing_mode' => 'weekday_weekend',
            'weekday_rate' => 1000,
            'weekend_rate' => 1400,
        ]);
        $savePricing->assertOk()
            ->assertJsonPath('turf.schedule_pricing.pricing_mode', 'weekday_weekend');

        // 6. Save Payout Rules (Step 5) & Submit for Verification
        $savePayout = $this->actingAs($user, 'sanctum')->postJson('/api/partner/turfs/save-step', [
            'section' => 'payout_rules',
            'turf_id' => $turfId,
            'is_online_payment_active' => true,
            'is_pay_at_location_active' => true,
            'payout_method' => 'upi',
            'upi_id' => 'rohanarena@okicici',
        ]);
        $savePayout->assertOk();

        $submit = $this->actingAs($user, 'sanctum')->postJson("/api/partner/turfs/{$turfId}/submit");
        $submit->assertOk()
            ->assertJsonPath('turf.status', 'Pending')
            ->assertJsonPath('turf.progress.required_completed', true)
            ->assertJsonPath('partner_summary.needs_onboarding', false)
            ->assertJsonPath('partner_summary.pending_count', 1);

        $turf = Turf::findOrFail($turfId);
        $this->assertSame('Pending', $turf->status);
    }
}
