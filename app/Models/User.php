<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string|null $password
 * @property int|null $avatar_upload_id
 */
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'email_normalized',
        'password',
        'role',
        'status',
        'suspended_until',
        'reset_required_at',
        'auth_revision',
        'webauthn_user_handle',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $normalized = self::normalizeEmail((string) $user->email);
            $user->email = $normalized;
            $user->email_normalized = $normalized;
        });
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->deleted_at === null;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin->value && $this->isActive();
    }

    /**
     * @return HasMany<Passkey, $this>
     */
    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class);
    }

    /**
     * @return HasMany<OauthIdentity, $this>
     */
    public function oauthIdentities(): HasMany
    {
        return $this->hasMany(OauthIdentity::class);
    }

    public function ensureWebauthnHandle(): string
    {
        if (is_string($this->webauthn_user_handle) && $this->webauthn_user_handle !== '') {
            return $this->webauthn_user_handle;
        }

        $handle = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->forceFill(['webauthn_user_handle' => $handle])->save();

        return $handle;
    }

    /**
     * @return HasOne<UserTotpCredential, $this>
     */
    public function totpCredential(): HasOne
    {
        return $this->hasOne(UserTotpCredential::class);
    }

    public function hasEnrolledTotp(): bool
    {
        return $this->totpCredential()->whereNotNull('confirmed_at')->exists();
    }

    /**
     * Filament panel access requires active admin, verified email, and enrolled TOTP (Prompt 7).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin()
            && $this->hasVerifiedEmail()
            && $this->hasEnrolledTotp();
    }

    /**
     * @return HasOne<UserPlan, $this>
     */
    public function userPlan(): HasOne
    {
        return $this->hasOne(UserPlan::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        if (! $this->isActive()) {
            return;
        }

        $this->notify(new ResetPassword($token));
    }

    /**
     * Bump auth_revision and revoke all persisted sessions and Sanctum tokens.
     */
    public function revokeAllSessionsAndTokens(): void
    {
        $this->forceFill([
            'auth_revision' => ((int) $this->auth_revision) + 1,
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('sessions')->where('user_id', $this->id)->delete();
        $this->tokens()->delete();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'suspended_until' => 'datetime',
            'reset_required_at' => 'datetime',
            'deleted_at' => 'datetime',
            'auth_revision' => 'integer',
            'avatar_upload_id' => 'integer',
            'password' => 'hashed',
        ];
    }
}
