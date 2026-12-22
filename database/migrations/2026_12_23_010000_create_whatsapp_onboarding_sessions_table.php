<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_onboarding_sessions')) {
            Schema::create('whatsapp_onboarding_sessions', function (Blueprint $table) {
                $table->id();
                $table->string('mobile', 24)->index();
                $table->string('profile_name')->nullable();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('turf_id')->nullable()->constrained()->nullOnDelete();
                $table->string('language', 24)->default('en');
                $table->string('language_label', 64)->default('English');
                $table->boolean('language_selected')->default(false);
                $table->string('step', 40)->default('language');
                $table->string('status', 24)->default('active')->index(); // active | completed | abandoned
                $table->json('collected_data')->nullable();
                $table->json('messages_log')->nullable();
                $table->timestamp('last_interaction_at')->nullable();
                $table->timestamp('nudge_sent_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'whatsapp_language')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('whatsapp_language', 24)->nullable()->after('promo_notifications_enabled');
            });
        }

        if (Schema::hasTable('saas_settings')) {
            Schema::table('saas_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('saas_settings', 'whatsapp_verify_token')) {
                    $table->string('whatsapp_verify_token')->nullable()->after('whatsapp_otp_template');
                }
                if (! Schema::hasColumn('saas_settings', 'whatsapp_onboarding_template')) {
                    $table->string('whatsapp_onboarding_template')->nullable()->after('whatsapp_otp_template');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_onboarding_sessions');

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'whatsapp_language')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('whatsapp_language');
            });
        }

        if (Schema::hasTable('saas_settings')) {
            Schema::table('saas_settings', function (Blueprint $table) {
                $cols = [];
                if (Schema::hasColumn('saas_settings', 'whatsapp_verify_token')) {
                    $cols[] = 'whatsapp_verify_token';
                }
                if (Schema::hasColumn('saas_settings', 'whatsapp_onboarding_template')) {
                    $cols[] = 'whatsapp_onboarding_template';
                }
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
