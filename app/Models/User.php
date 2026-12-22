<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'username', 'email', 'contact', 'password', 'role_id', 'provinsi', 'kabupaten', 'is_active', 'must_change_password', 'pic_verified_at', 'pic_verified_by'])]
#[Hidden(['password', 'remember_token', 'active_session_id'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    /**
     * Invalidate every existing browser session of this account without saving.
     *
     * A random unmatched token is stored instead of null so that a null value can never
     * re-admit a superseded session, regardless of the configured session driver.
     */
    public function revokeSessions(): static
    {
        return $this->forceFill([
            'active_session_id' => 'revoked-'.Str::random(32),
            'remember_token' => null,
        ]);
    }

    /**
     * Remove stored session rows for this account when sessions live in the database.
     */
    public function purgeStoredSessions(): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $this->id)->delete();
        }
    }

    public function picVerifier(): BelongsTo
    {
        return $this->belongsTo(self::class, 'pic_verified_by')->withTrashed();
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
            'must_change_password' => 'boolean',
            'pic_verified_at' => 'datetime',
        ];
    }
}
