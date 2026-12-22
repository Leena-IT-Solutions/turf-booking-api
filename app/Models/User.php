<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\CrmLeadSyncService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name', 'email', 'mobile', 'password', 'is_quick_created',
    'commission_wallet_balance', 'commission_due_since', 'payout_method',
    'bank_account_name', 'bank_account_number', 'bank_ifsc', 'upi_id',
    'razorpay_contact_id', 'razorpay_fund_account_id', 'payout_schedule', 'payout_schedule_day',
    'trial_started_at', 'trial_ends_at', 'trial_reminder_3d_sent_at', 'trial_reminder_0d_sent_at',
    'promo_notifications_enabled', 'whatsapp_language',
])]
#[Hidden(['password', 'remember_token'])]

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_quick_created' => 'boolean',
            'trial_started_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'trial_reminder_3d_sent_at' => 'datetime',
            'trial_reminder_0d_sent_at' => 'datetime',
            'promo_notifications_enabled' => 'boolean',
        ];
    }

    /**
     * Start the free trial for a new turf owner.
     */
    public function startTurfOwnerTrial(): void
    {
        if ($this->trial_started_at !== null) {
            return;
        }

        $saas = SaasSetting::first();
        $days = (int) ($saas ? $saas->free_trial_days : 30);

        if ($days <= 0) {
            return;
        }

        $this->trial_started_at = now();
        $this->trial_ends_at = now()->addDays($days);
        $this->save();

        CrmLeadSyncService::syncTurfOwner($this, null, 'Started 30-Day Turf Owner Free Trial on turf.infoleena.com');

        \App\Services\CrmLeadSyncService::syncTurfOwner($this, null, 'Started 30-Day Turf Owner Free Trial on turf.infoleena.com');
    }

    /**
     * Determine if the user is currently in a free trial.
     */
    public function onTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    /**
     * Get remaining days in the trial, rounded up.
     */
    public function trialDaysLeft(): int
    {
        if (! $this->onTrial()) {
            return 0;
        }

        $diff = now()->diffInSeconds($this->trial_ends_at, false);
        if ($diff <= 0) {
            return 0;
        }

        return (int) ceil($diff / 86400);
    }

    public const PROTECTED_MOBILES = [
        '9664588677',
    ];

    public const PROTECTED_EMAILS = [
        'sandeep198558@yahoo.com',
        'sandeep198558@gmail.com',
    ];

    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            if ($user->isProtectedAccount()) {
                return false;
            }
        });
    }

    /**
     * Determine whether this account is a protected master account that cannot be deleted.
     */
    public function isProtectedAccount(): bool
    {
        $email = strtolower(trim((string) $this->email));
        if ($email !== '' && in_array($email, self::PROTECTED_EMAILS, true)) {
            return true;
        }

        $digits = preg_replace('/[^0-9]/', '', (string) $this->mobile);
        $last10 = strlen($digits) > 10 ? substr($digits, -10) : $digits;
        if ($last10 !== '' && in_array($last10, self::PROTECTED_MOBILES, true)) {
            return true;
        }

        return false;
    }

    /**
     * The roles that belong to the user.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /**
     * Check if the user has a specific role.
     */
    public function hasRole(string $role): bool
    {
        return $this->roles()->where('name', $role)->exists();
    }

    /**
     * Check if the user has any of the given roles.
     */
    public function hasAnyRole(array $roles): bool
    {
        return $this->roles()->whereIn('name', $roles)->exists();
    }

    /**
     * Assign a role to the user.
     */
    public function assignRole(string|Role $role): void
    {
        if (is_string($role)) {
            $role = Role::where('name', $role)->firstOrFail();
        }

        $this->roles()->syncWithoutDetaching([$role->id]);
    }

    /**
     * Retract/remove a role from the user.
     */
    public function retractRole(string|Role $role): void
    {
        if (is_string($role)) {
            $role = Role::where('name', $role)->firstOrFail();
        }

        $this->roles()->detach($role->id);
    }

    /**
     * Get the staff members assigned by this user (if Turf Admin).
     */
    public function staffMembers()
    {
        return $this->hasMany(StaffMember::class, 'turf_admin_id');
    }

    /**
     * Get the staff roles assigned to this user.
     */
    public function staffAssignments()
    {
        return $this->hasMany(StaffMember::class, 'user_id');
    }

    /**
     * Get the turfs explicitly assigned to this staff member.
     */
    public function assignedTurfs()
    {
        return $this->belongsToMany(Turf::class, 'staff_turf', 'user_id', 'turf_id')
            ->withPivot('turf_admin_id')
            ->withTimestamps();
    }

    /**
     * Get the Turf Admin's ID if the user is staff, or their own ID if they are Turf Admin.
     */
    public function getOwnerId()
    {
        if ($this->hasRole('turf-admin')) {
            return $this->id;
        }

        $assignment = $this->staffAssignments()->first();
        if ($assignment) {
            return $assignment->turf_admin_id;
        }

        $turfAssignment = $this->assignedTurfs()->first();

        return $turfAssignment?->pivot?->turf_admin_id ?: $this->id;
    }

    /**
     * Get the locations owned by this user.
     */
    public function locations()
    {
        return $this->hasMany(Location::class);
    }

    /**
     * Get a query builder of manageable locations for this user.
     */
    public function manageableLocations()
    {
        return Location::where(function ($query) {
            $query->where('user_id', $this->id)
                ->orWhereHas('turfs', function ($q) {
                    $q->whereIn('turfs.id', $this->assignedTurfs()->pluck('turfs.id'));
                });
        });
    }

    /**
     * Get a query builder of manageable turfs for this user.
     */
    public function manageableTurfs()
    {
        return Turf::where(function ($query) {
            $query->whereHas('location', function ($q) {
                $q->where('user_id', $this->id);
            })->orWhereIn('turfs.id', $this->assignedTurfs()->pluck('turfs.id'));
        });
    }

    /**
     * Get the device tokens registered for this user.
     */
    public function deviceTokens()
    {
        return $this->hasMany(DeviceToken::class);
    }
}
