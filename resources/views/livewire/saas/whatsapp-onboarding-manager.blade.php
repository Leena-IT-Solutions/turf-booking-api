<?php

use App\Models\SaasSetting;
use App\Models\WhatsappOnboardingSession;
use App\Services\WhatsAppService;
use App\Services\WhatsAppTurfOnboardingService;
use App\Support\WhatsAppOnboardingTranslations;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $statusFilter = 'all';

    // Quick Invite Form
    public string $inviteMobile = '';
    public string $inviteName = '';
    public string $inviteLanguage = '';
    public bool $useTemplateFirst = true;
    public ?array $inviteFeedback = null;
    public ?array $waDiagnostics = null;

    // Transcript Modal
    public bool $showTranscriptModal = false;
    public ?int $selectedSessionId = null;

    public function mount(): void
    {
        $this->useTemplateFirst = true;
    }

    public function runDiagnostics(WhatsAppService $wa): void
    {
        $this->waDiagnostics = $wa->diagnose();
    }

    public function autoCreateMetaTemplate(WhatsAppService $wa): void
    {
        $res = $wa->createOnboardingTemplateOnMeta('turf_partner_welcome');
        $this->inviteFeedback = $res;
        $this->waDiagnostics = $wa->diagnose();
    }

    public function autoCreateUtilityTemplate(WhatsAppService $wa): void
    {
        $res = $wa->createUtilityOnboardingTemplateOnMeta('turf_account_verification');
        $this->inviteFeedback = $res;
        $this->waDiagnostics = $wa->diagnose();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function sendInvite(WhatsAppTurfOnboardingService $service): void
    {
        $this->validate([
            'inviteMobile' => ['required', 'string', 'min:10', 'max:20'],
            'inviteName' => ['nullable', 'string', 'max:120'],
            'inviteLanguage' => ['nullable', 'string', 'max:24'],
        ]);

        $res = $service->startOrInvite(
            $this->inviteMobile,
            $this->inviteName !== '' ? $this->inviteName : null,
            $this->inviteLanguage !== '' ? $this->inviteLanguage : null,
            $this->useTemplateFirst
        );

        $this->inviteFeedback = $res;
        if (! empty($res['ok'])) {
            $this->inviteMobile = '';
            $this->inviteName = '';
        }
    }

    public function openTranscript(int $sessionId): void
    {
        $this->selectedSessionId = $sessionId;
        $this->showTranscriptModal = true;
    }

    public function closeTranscript(): void
    {
        $this->showTranscriptModal = false;
    }

    public function resendPrompt(int $sessionId, WhatsAppTurfOnboardingService $service): void
    {
        $session = WhatsappOnboardingSession::findOrFail($sessionId);
        $this->inviteFeedback = $service->nudgeOrReopenSession($session);
    }

    public function sendUpdateMenu(int $sessionId, WhatsAppTurfOnboardingService $service): void
    {
        $session = WhatsappOnboardingSession::findOrFail($sessionId);
        $this->inviteFeedback = $service->startUpdateFlow($session->mobile, $session->turf_id);
    }

    public function with(): array
    {
        $query = WhatsappOnboardingSession::with(['user', 'turf'])
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('status', $this->statusFilter))
            ->when(trim($this->search) !== '', function ($q) {
                $s = '%'.trim($this->search).'%';
                $q->where(function ($sq) use ($s) {
                    $sq->where('mobile', 'like', $s)
                        ->orWhere('profile_name', 'like', $s)
                        ->orWhere('language_label', 'like', $s);
                });
            })
            ->latest('updated_at');

        $selectedSession = $this->selectedSessionId
            ? WhatsappOnboardingSession::with(['user', 'turf'])->find($this->selectedSessionId)
            : null;

        return [
            'sessions' => $query->paginate(15),
            'selectedSession' => $selectedSession,
            'languages' => WhatsAppOnboardingTranslations::LABELS,
            'waConfigured' => app(WhatsAppService::class)->isConfigured(),
            'configuredTemplate' => SaasSetting::first()?->whatsapp_onboarding_template,
            'stats' => [
                'total' => WhatsappOnboardingSession::count(),
                'active' => WhatsappOnboardingSession::where('status', 'active')->count(),
                'completed' => WhatsappOnboardingSession::where('status', 'completed')->count(),
            ],
        ];
    }
}; ?>

<div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
    <style>
        dialog:modal { overscroll-behavior: contain; }
        dialog::backdrop { overflow: hidden; overscroll-behavior: contain; background: rgba(15, 23, 42, 0.55); }
    </style>

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-xl font-extrabold text-gray-900 tracking-tight">
                WhatsApp Multi-Language Turf Onboarding
            </h2>
            <p class="mt-1 text-xs text-gray-500">
                Conversational WhatsApp bot that onboards Turf Owners in English, हिन्दी, मराठी, ગુજરાતી, Hinglish, Tamil, Telugu, Kannada &amp; more.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
            <button type="button" wire:click="runDiagnostics" wire:loading.attr="disabled"
                    class="rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 px-3 py-1.5 text-indigo-700">
                <span wire:loading.remove wire:target="runDiagnostics">🔍 Diagnose WhatsApp API &amp; Template</span>
                <span wire:loading wire:target="runDiagnostics">Checking Meta API…</span>
            </button>
            <button type="button" wire:click="autoCreateUtilityTemplate" wire:loading.attr="disabled"
                    class="rounded-xl border border-teal-200 bg-teal-50 hover:bg-teal-100 px-3 py-1.5 text-teal-800">
                <span wire:loading.remove wire:target="autoCreateUtilityTemplate">🛡️ Create Utility Template (Fixes #131049)</span>
                <span wire:loading wire:target="autoCreateUtilityTemplate">Creating Utility Template…</span>
            </button>
            <button type="button" wire:click="autoCreateMetaTemplate" wire:loading.attr="disabled"
                    class="rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 px-3 py-1.5 text-emerald-700">
                <span wire:loading.remove wire:target="autoCreateMetaTemplate">⚡ Auto-Create Marketing Template</span>
                <span wire:loading wire:target="autoCreateMetaTemplate">Creating on Meta…</span>
            </button>
            <span class="rounded-xl bg-gray-100 px-3 py-1.5 text-gray-700">Total: {{ $stats['total'] }}</span>
            <span class="rounded-xl bg-amber-50 border border-amber-200 px-3 py-1.5 text-amber-700">In Progress: {{ $stats['active'] }}</span>
            <span class="rounded-xl bg-emerald-50 border border-emerald-200 px-3 py-1.5 text-emerald-700">Completed: {{ $stats['completed'] }}</span>
        </div>
    </div>

    @if(!$waConfigured)
        <div role="alert" class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900 space-y-1">
            <p class="font-extrabold">⚠ WhatsApp Cloud API Credentials Are Empty on TurfBooking (Sandbox Mode Active)</p>
            <p>
                Paste your <strong>WhatsApp Phone Number ID</strong> (<code>1235536072981098</code>) and <strong>Permanent Access Token</strong> in
                <a href="{{ route('saas.settings.credentials') }}" class="underline font-bold text-indigo-700">Settings → Credentials</a>
                — or click <strong>🏟️ Start WA Turf Bot</strong> on any client in <code>crm.infoleena.com</code> to auto-copy them!
            </p>
        </div>
    @endif

    @if($waDiagnostics)
        <div role="status" aria-live="polite"
             class="rounded-2xl border px-4 py-3 text-xs space-y-1.5 {{ !empty($waDiagnostics['ok']) ? 'bg-indigo-50 border-indigo-200 text-indigo-900' : 'bg-rose-50 border-rose-200 text-rose-800' }}">
            <p class="font-bold">{{ !empty($waDiagnostics['ok']) ? '✓' : '✕' }} {{ $waDiagnostics['message'] ?? '' }}</p>
            @if(!empty($waDiagnostics['all_templates']))
                <p class="font-mono text-[11px] text-indigo-700">
                    <strong>Templates on this WABA:</strong> {{ implode(' · ', $waDiagnostics['all_templates']) }}
                </p>
            @endif
        </div>
    @endif

    @if($inviteFeedback)
        <div role="status" aria-live="polite"
             class="rounded-2xl border px-4 py-3 text-xs font-semibold {{ !empty($inviteFeedback['ok']) ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800' }}">
            {{ !empty($inviteFeedback['ok']) ? '✓' : '✕' }} {{ $inviteFeedback['message'] ?? '' }}
        </div>
    @endif

    <!-- Quick Start / Send WhatsApp Onboarding Invite -->
    <div class="rounded-3xl bg-white border border-gray-200 p-6 shadow-sm">
        <h3 id="invite-form-heading" class="text-sm font-bold text-gray-900 mb-3">
            🚀 Start WhatsApp Turf Onboarding for a Turf Owner
        </h3>
        <form wire:submit="sendInvite" aria-labelledby="invite-form-heading" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
            <div>
                <x-input-label for="inviteMobile" value="Turf Owner WhatsApp Mobile *" />
                <x-text-input wire:model="inviteMobile" id="inviteMobile" name="mobile" type="text" inputmode="numeric" autocorrect="off" class="mt-1 block w-full font-mono text-sm" placeholder="9820112233" required />
                <x-input-error :messages="$errors->get('inviteMobile')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="inviteName" value="Owner Name (Optional)" />
                <x-text-input wire:model="inviteName" id="inviteName" name="name" type="text" class="mt-1 block w-full text-sm" placeholder="Rahul Patil" />
            </div>

            <div>
                <x-input-label for="inviteLanguage" value="Initial Language" />
                <select wire:model="inviteLanguage" id="inviteLanguage" name="language" class="mt-1 block w-full rounded-xl border-gray-300 text-sm">
                    <option value="">🌐 Auto (Ask First Time Only · Remembered)</option>
                    @foreach($languages as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex flex-col gap-2">
                <label class="inline-flex items-center gap-2 text-xs text-gray-600 cursor-pointer">
                    <input type="checkbox" wire:model="useTemplateFirst" name="use_template_first" class="rounded text-emerald-600" />
                    <span>Use Meta Template first (cold lead)</span>
                </label>
                <button type="submit"
                        wire:loading.attr="disabled"
                        class="w-full rounded-xl bg-emerald-600 hover:bg-emerald-500 px-4 py-2.5 text-xs font-bold text-white shadow-sm">
                    <span wire:loading.remove wire:target="sendInvite">Send WhatsApp Onboarding</span>
                    <span wire:loading wire:target="sendInvite">Sending…</span>
                </button>
            </div>
        </form>
    </div>

    <!-- Filters + Sessions Table -->
    <div class="rounded-3xl bg-white border border-gray-200 p-6 shadow-sm space-y-4">
        <search>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="w-full sm:w-72">
                    <label for="sessionSearch" class="sr-only">Search mobile, owner name, or language</label>
                    <x-text-input wire:model.live.debounce.300ms="search" id="sessionSearch" name="search" type="search" autocorrect="off" class="block w-full text-xs" placeholder="Search phone, name, or language…" />
                </div>

                <div class="flex items-center gap-2">
                    <label for="sessionStatus" class="text-xs font-semibold text-gray-600">Status:</label>
                    <select wire:model.live="statusFilter" id="sessionStatus" name="status" class="rounded-xl border-gray-300 text-xs">
                        <option value="all">All Sessions</option>
                        <option value="active">Active / In Progress</option>
                        <option value="completed">Completed</option>
                        <option value="abandoned">Reset / Abandoned</option>
                    </select>
                </div>
            </div>
        </search>

        <div tabindex="0" role="region" aria-label="WhatsApp onboarding sessions" class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-gray-50 text-[11px] font-bold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th scope="col" class="py-3 px-4 rounded-s-xl">Owner / Mobile</th>
                        <th scope="col" class="py-3 px-4">Language</th>
                        <th scope="col" class="py-3 px-4">Current Step</th>
                        <th scope="col" class="py-3 px-4">Turf Created</th>
                        <th scope="col" class="py-3 px-4">Last Activity</th>
                        <th scope="col" class="py-3 px-4 text-end rounded-e-xl">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($sessions as $s)
                        <tr>
                            <th scope="row" class="py-3.5 px-4 font-bold text-gray-900">
                                <div>{{ $s->getData('owner_name') ?: ($s->profile_name ?: 'Turf Partner') }}</div>
                                <div class="font-mono text-[11px] text-indigo-600">+91 {{ $s->mobile }}</div>
                            </th>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center rounded-lg bg-indigo-50 px-2.5 py-1 text-[11px] font-bold text-indigo-700">
                                    {{ $s->language_label ?: strtoupper($s->language) }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-[11px] font-bold {{ $s->status === 'completed' ? 'bg-emerald-50 text-emerald-700' : ($s->status === 'active' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600') }}">
                                    {{ strtoupper(str_replace('_', ' ', $s->step)) }}
                                </span>
                                @if($s->getData('turf_name'))
                                    <div class="mt-0.5 text-[11px] text-gray-500">{{ $s->getData('turf_name') }}</div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                @if($s->turf)
                                    <div class="font-bold text-gray-900">{{ $s->turf->name }}</div>
                                    <span class="text-[11px] font-semibold {{ $s->turf->status === 'Approved' ? 'text-emerald-600' : 'text-amber-600' }}">
                                        Status: {{ $s->turf->status }}
                                    </span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-gray-500">
                                {{ $s->last_interaction_at ? $s->last_interaction_at->diffForHumans() : $s->updated_at->diffForHumans() }}
                            </td>
                            <td class="py-3.5 px-4 text-end space-x-1">
                                <button type="button" wire:click="openTranscript({{ $s->id }})"
                                        aria-label="View Chat ({{ count($s->messages_log ?? []) }}) for +91 {{ $s->mobile }}"
                                        class="rounded-lg bg-gray-100 hover:bg-gray-200 px-2.5 py-1.5 text-[11px] font-bold text-gray-700">
                                    💬 View Chat ({{ count($s->messages_log ?? []) }})
                                </button>
                                @if($s->turf_id)
                                    <button type="button" wire:click="sendUpdateMenu({{ $s->id }})"
                                            aria-label="Update Menu for +91 {{ $s->mobile }}"
                                            class="rounded-lg bg-indigo-50 hover:bg-indigo-100 px-2.5 py-1.5 text-[11px] font-bold text-indigo-700">
                                        ✏️ Update Menu
                                    </button>
                                @endif
                                @if($s->status === 'active')
                                    <button type="button" wire:click="resendPrompt({{ $s->id }})"
                                            aria-label="Nudge +91 {{ $s->mobile }}"
                                            class="rounded-lg bg-emerald-50 hover:bg-emerald-100 px-2.5 py-1.5 text-[11px] font-bold text-emerald-700">
                                        ↻ Nudge
                                    </button>
                                @endif
                                <a href="https://wa.me/91{{ $s->mobile }}?text={{ urlencode('Hello ' . ($s->getData('owner_name') ?: ($s->profile_name ?: 'Partner')) . ', we received your turf listing inquiry on TurfBooking (https://turf.infoleena.com). Please reply Hi to our official WhatsApp setup number +91 80803 24209 (https://wa.me/918080324209?text=Hi) to complete your turf onboarding in 2 minutes!') }}"
                                   target="_blank" rel="noopener noreferrer"
                                   aria-label="Direct WA chat with +91 {{ $s->mobile }}"
                                   class="inline-block rounded-lg border border-gray-200 bg-white hover:bg-gray-50 px-2.5 py-1.5 text-[11px] font-bold text-gray-700">
                                    ↗ Direct WA
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 text-center text-gray-400">
                                No WhatsApp onboarding conversations yet. Enter a mobile number above or message your WhatsApp Cloud API number to begin!
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>
            {{ $sessions->links() }}
        </div>
    </div>

    <!-- Native Modal Dialog: WhatsApp Chat Transcript -->
    <dialog wire:ignore.self
            x-data
            x-effect="$wire.showTranscriptModal ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
            @close="$wire.closeTranscript()"
            aria-labelledby="wa-transcript-title"
            class="w-full max-w-2xl rounded-3xl bg-white text-gray-900 border border-gray-200 p-0 shadow-2xl">
        <div class="p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <div>
                    <h1 id="wa-transcript-title" class="text-base font-extrabold text-gray-900">
                        WhatsApp Onboarding Chat
                        @if($selectedSession)
                            — +91 {{ $selectedSession->mobile }} ({{ $selectedSession->language_label }})
                        @endif
                    </h1>
                    @if($selectedSession)
                        <p class="text-[11px] text-gray-500">
                            Step: <strong>{{ $selectedSession->step }}</strong> · Status: <strong>{{ $selectedSession->status }}</strong>
                        </p>
                    @endif
                </div>
                <button type="button" @click="$el.closest('dialog').close()" aria-label="Close transcript" class="rounded-xl p-2 text-gray-400 hover:bg-gray-100">✕</button>
            </div>

            <div class="max-h-96 overflow-y-auto space-y-2.5 bg-emerald-950/5 rounded-2xl p-4">
                @if($selectedSession && !empty($selectedSession->messages_log))
                    @foreach($selectedSession->messages_log as $m)
                        <div class="flex {{ ($m['dir'] ?? 'in') === 'out' ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[82%] rounded-2xl px-3.5 py-2.5 text-xs whitespace-pre-line shadow-sm {{ ($m['type'] ?? '') === 'error' ? 'bg-rose-600 text-white' : (($m['dir'] ?? 'in') === 'out' ? 'bg-emerald-600 text-white' : 'bg-white border border-gray-200 text-gray-800') }}">
                                <div>{{ $m['body'] ?? '' }}</div>
                                <div class="mt-1 text-[10px] opacity-70 text-end">{{ $m['at'] ?? '' }}</div>
                            </div>
                        </div>
                    @endforeach
                @else
                    <p class="text-xs text-center text-gray-400 py-6">No messages logged in this session.</p>
                @endif
            </div>

            <div class="flex justify-end pt-2">
                <button type="button" @click="$el.closest('dialog').close()" class="rounded-xl border border-gray-300 px-4 py-2 text-xs font-bold text-gray-700">
                    Close
                </button>
            </div>
        </div>
    </dialog>
</div>
