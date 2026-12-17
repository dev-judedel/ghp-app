<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use App\Support\UniqueCodeGenerator;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['name', 'email', 'password', 'role', 'user_code', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const ROLE_ADMINISTRATOR = 'administrator';
    public const ROLE_CLAIMS_STAFF = 'claims_staff';
    public const ROLE_FINANCE_STAFF = 'finance_staff';
    public const ROLE_RECORDS_STAFF = 'records_staff';
    public const ROLE_VIEWER_MANAGEMENT = 'viewer_management';

    public const ROLES = [
        self::ROLE_ADMINISTRATOR,
        self::ROLE_CLAIMS_STAFF,
        self::ROLE_FINANCE_STAFF,
        self::ROLE_RECORDS_STAFF,
        self::ROLE_VIEWER_MANAGEMENT,
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, LogsActivity;

    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            $user->user_code ??= UniqueCodeGenerator::generate('users', 'user_code');
            $user->is_active ??= true;
        });
    }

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
            'is_active' => 'boolean',
        ];
    }

    /**
     * Up to two initials from the user's name, used for the avatar when no
     * profile photo is set. Falls back to "?" so the avatar is never blank.
     */
    protected function initials(): Attribute
    {
        return Attribute::get(function (): string {
            $initials = collect(preg_split('/\s+/', trim((string) $this->name)))
                ->filter()
                ->take(2)
                ->map(fn (string $word) => mb_substr($word, 0, 1))
                ->implode('');

            return $initials !== '' ? mb_strtoupper($initials) : '?';
        });
    }

    /**
     * Public URL of the uploaded profile photo (stored on the "public" disk by
     * ProfileController), or null when the user has no photo.
     */
    protected function profilePhotoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->profile_photo_path
            ? Storage::disk('public')->url($this->profile_photo_path)
            : null);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMINISTRATOR);
    }

    public function hasRole(string $role): bool
    {
        $role = match ($role) {
            'admin' => self::ROLE_ADMINISTRATOR,
            'user' => self::ROLE_CLAIMS_STAFF,
            default => $role,
        };

        return match ($role) {
            self::ROLE_ADMINISTRATOR => in_array($this->role, [self::ROLE_ADMINISTRATOR, 'admin'], true),
            self::ROLE_CLAIMS_STAFF => in_array($this->role, [self::ROLE_CLAIMS_STAFF, 'user'], true),
            default => $this->role === $role,
        };
    }

    public function hasAnyRole(array $roles): bool
    {
        return $this->isAdmin() || collect($roles)->contains(fn ($role) => $this->hasRole($role));
    }

    /**
     * Claims Staff can create/edit reimbursements and manage dependents
     * (the day-to-day "manage hospitalization and claims" work per their
     * role's stated purpose) but NOT the undo-style actions (unvoid a
     * reimbursement, delete a dependent) — those stay admin-only as a
     * safeguard, same pattern as canManageFinances() below. Added
     * 2026-09-22 to close a gap where only Administrator could do any of
     * this despite the role names implying otherwise — see task.md.
     */
    public function canManageClaims(): bool
    {
        return $this->hasAnyRole([self::ROLE_CLAIMS_STAFF]);
    }

    /**
     * Finance Staff can record a manual GHP amount adjustment, but
     * reverting one back to automatic stays admin-only (an undo action,
     * same safeguard pattern as unvoid/dependent-delete above).
     */
    public function canManageFinances(): bool
    {
        return $this->hasAnyRole([self::ROLE_FINANCE_STAFF]);
    }

    /**
    * Records Staff can view members and create/edit their core
     * info. Deliberately does NOT cover deactivation/reactivation, bulk
     * actions, CSV import, or benefit-period generation — those stay
     * admin-only as more consequential/operational actions than plain
     * record-keeping. Added 2026-09-22, closing the same kind of
     * name-vs-permission gap as canManageClaims()/canManageFinances() —
     * see task.md.
     */
    public function canManageMemberRecords(): bool
    {
        return $this->hasAnyRole([self::ROLE_RECORDS_STAFF]);
    }

    public function roleLabel(): string
    {
        return match ($this->canonicalRole()) {
            self::ROLE_ADMINISTRATOR, 'admin' => 'Administrator',
            self::ROLE_CLAIMS_STAFF, 'user' => 'Claims Staff',
            self::ROLE_FINANCE_STAFF => 'Finance Staff',
            self::ROLE_RECORDS_STAFF => 'Records Staff',
            self::ROLE_VIEWER_MANAGEMENT => 'Viewer/Management',
            default => 'Unassigned',
        };
    }

    public function canonicalRole(): ?string
    {
        return match ($this->role) {
            'admin' => self::ROLE_ADMINISTRATOR,
            'user' => self::ROLE_CLAIMS_STAFF,
            default => $this->role,
        };
    }

    /**
     * Deliberately excludes 'password' — logging password changes (even as
     * a hash) has no audit value and is an unnecessary risk to carry in a
     * log table. A password change still shows up as an activity entry
     * (the row exists), just without the value itself.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('user')
            ->logOnly(['name', 'email', 'role'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
