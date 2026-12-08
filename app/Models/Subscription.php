<?php

namespace App\Models;

use App\Enums\SubscriptionStatusEnum;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

#[Guarded(['id'])]
class Subscription extends Model
{
    protected $casts = [
        'status' => SubscriptionStatusEnum::class,
    ];

    public function subscriptionPackage(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPackage::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    /**
     * The gateway payment that bought this subscription (none for free ones).
     */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    /**
     * Active subscriptions that give access right now.
     */
    public function scopeRunningNow(Builder $query): Builder
    {
        return $query->where('status', SubscriptionStatusEnum::ACTIVE)
            ->where('start_date', '<=', now())
            ->where('expiry_date', '>=', now());
    }

    /**
     * Subscriptions still marked active although their expiry date has passed.
     */
    public function scopeEndedButActive(Builder $query): Builder
    {
        return $query->where('status', SubscriptionStatusEnum::ACTIVE)
            ->where('expiry_date', '<', now());
    }

    /**
     * Subscriptions that are over: marked expired, or still marked active past their expiry date.
     */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->where('status', SubscriptionStatusEnum::EXPIRED)
            ->orWhere(fn (Builder $query): Builder => $query->endedButActive()));
    }

    /**
     * Marks every subscription whose expiry date has passed as expired.
     *
     * @return int how many were marked
     */
    public static function expireEnded(): int
    {
        return self::query()->endedButActive()->update(['status' => SubscriptionStatusEnum::EXPIRED]);
    }

    /**
     * The status to show: an active subscription past its expiry date is expired even before
     * the scheduled job marks it.
     */
    public function currentStatus(): SubscriptionStatusEnum
    {
        if ($this->status === SubscriptionStatusEnum::ACTIVE && filled($this->expiry_date) && Carbon::parse($this->expiry_date)->isPast()) {
            return SubscriptionStatusEnum::EXPIRED;
        }

        return $this->status;
    }

    /**
     * Subscriptions running now whose access ends within the given number of days.
     */
    public function scopeExpiringWithin(Builder $query, int $days): Builder
    {
        return $query->runningNow()->where('expiry_date', '<=', now()->addDays($days));
    }
}
