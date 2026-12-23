<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappOnboardingSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'mobile',
        'profile_name',
        'user_id',
        'turf_id',
        'language',
        'language_label',
        'language_selected',
        'step',
        'status',
        'collected_data',
        'messages_log',
        'last_interaction_at',
        'nudge_sent_at',
        'completed_at',
    ];

    protected $casts = [
        'language_selected' => 'boolean',
        'collected_data' => 'array',
        'messages_log' => 'array',
        'last_interaction_at' => 'datetime',
        'nudge_sent_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public const STEPS = [
        'language',
        'owner_name',
        'turf_name',
        'surface_type',
        'location',
        'sports',
        'hours',
        'pricing',
        'photos',
        'home_menu',
        'select_turf',
        'update_menu',
        'edit_pricing',
        'edit_hours',
        'edit_photos',
        'edit_location',
        'edit_sports',
        'edit_name',
        'edit_surface',
        'edit_payout',
        'completed',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function turf(): BelongsTo
    {
        return $this->belongsTo(Turf::class);
    }

    public function appendMessage(string $direction, string $body, string $type = 'text'): void
    {
        $logs = is_array($this->messages_log) ? $this->messages_log : [];
        $logs[] = [
            'dir' => $direction, // in | out
            'type' => $type,
            'body' => mb_strimwidth($body, 0, 1200, '…'),
            'at' => now()->timezone('Asia/Kolkata')->format('d M, h:i A'),
            'ts' => now()->timestamp,
        ];

        $this->messages_log = array_slice($logs, -50);
        $this->last_interaction_at = now();
        $this->save();
    }

    public function putData(string $key, mixed $value): void
    {
        $data = is_array($this->collected_data) ? $this->collected_data : [];
        $data[$key] = $value;
        $this->collected_data = $data;
    }

    public function getData(string $key, mixed $default = null): mixed
    {
        $data = is_array($this->collected_data) ? $this->collected_data : [];

        return $data[$key] ?? $default;
    }
}
