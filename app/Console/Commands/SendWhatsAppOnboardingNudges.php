<?php

namespace App\Console\Commands;

use App\Services\WhatsAppTurfOnboardingService;
use Illuminate\Console\Command;

class SendWhatsAppOnboardingNudges extends Command
{
    protected $signature = 'whatsapp:onboarding-nudges {--minutes=180 : Minutes of inactivity before sending one gentle reminder}';

    protected $description = 'Send a localized WhatsApp reminder to turf owners who paused midway through WhatsApp onboarding.';

    public function handle(WhatsAppTurfOnboardingService $service): int
    {
        $count = $service->sendIdleNudges((int) $this->option('minutes'));
        $this->info("Sent {$count} WhatsApp onboarding nudge(s).");

        return self::SUCCESS;
    }
}
