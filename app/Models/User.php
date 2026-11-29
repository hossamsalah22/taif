<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserStatusEnum;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Guarded(['id'])]
#[Hidden(['remember_token', 'otp', 'media'])]
#[Appends(['image', 'hasChildren'])]
class User extends Authenticatable implements HasMedia
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, InteractsWithMedia, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => UserStatusEnum::class,
            'is_active' => 'boolean',
            'is_verified' => 'boolean',
            'receive_notifications' => 'boolean',
            'otp_expires_at' => 'datetime',
        ];
    }

    protected $with = ['media'];

    public function routeNotificationForFcm(): array|string
    {
        if (! $this->receive_notifications) {
            return [];
        }

        return $this->getDeviceTokens();
    }

    public function getDeviceTokens(): array
    {
        return $this->firebaseTokens()->pluck('token')->toArray();
    }

    public function firebaseTokens(): MorphMany
    {
        return $this->morphMany(DeviceToken::class, 'tokenable');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('users')->singleFile();
    }

    public function getImageAttribute(): string
    {
        return $this->getFirstMediaUrl('users', 'thumb');
    }

    public function country()
    {
        return $this->belongsTo(Country::class, 'country_code', 'iso');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Child::class, 'parent_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'parent_id');
    }

    /**
     * Parents who finished signing up: confirmed their phone with the OTP, or signed in with Google or Apple.
     * Accounts stuck before the OTP step are not real parents yet, so the dashboard leaves them out.
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->where('is_verified', true)
            ->orWhereNotNull('google_id')
            ->orWhereNotNull('apple_id'));
    }

    public function getHasChildrenAttribute(): bool
    {
        return $this->children()->exists();
    }
}
