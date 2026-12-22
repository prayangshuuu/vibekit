<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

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
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
        return $this->role === 'admin' && $this->isActive();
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
        $this->increment('auth_revision');
        $this->refresh();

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
            'suspended_until' => 'datetime',
            'reset_required_at' => 'datetime',
            'deleted_at' => 'datetime',
            'auth_revision' => 'integer',
            'password' => 'hashed',
        ];
    }
}
