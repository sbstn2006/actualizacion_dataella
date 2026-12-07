<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\SystemPermissionCode;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'email_scope', 'email_normalized'])]
class User extends Authenticatable
{
    public const int ACTIVE_STATE_ID = 1;

    public const int INACTIVE_STATE_ID = 2;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function companyRole(): BelongsTo
    {
        return $this->belongsTo(CompanyRole::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function otpChallenge(): HasOne
    {
        return $this->hasOne(OtpChallenge::class);
    }

    public function loginSmsChallenges(): HasMany
    {
        return $this->hasMany(LoginSmsChallenge::class);
    }

    public function phoneContacts(): HasMany
    {
        return $this->hasMany(UserPhoneContact::class);
    }

    public function dataellaCompanyAccessGrants(): HasMany
    {
        return $this->hasMany(DataellaCompanyAccessGrant::class, 'actor_user_id');
    }

    public function moduleAssignments(): HasMany
    {
        return $this->hasMany(UserModuleAssignment::class);
    }

    public function isActive(): bool
    {
        return (int) $this->idEstado === self::ACTIVE_STATE_ID;
    }

    public function hasSystemPermission(SystemPermissionCode $permissionCode): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        if ($permissionCode->requiresDataellaEmployee()
            && $this->identity_type !== IdentityType::DataellaEmployee) {
            return false;
        }

        return $this->role()
            ->where('status', RecordStatus::Active->value)
            ->whereIn('code', $permissionCode->allowedRoleCodes())
            ->whereHas('systemPermissions', function (Builder $query) use ($permissionCode): void {
                $query->where('system_permissions.code', $permissionCode->value)
                    ->where('system_permissions.status', RecordStatus::Active->value);
            })
            ->exists();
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
            'idEstado' => 'integer',
            'identity_type' => IdentityType::class,
        ];
    }
}
