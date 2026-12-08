<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\SubscriptionStatusEnum;
use App\Models\Subscription;
use App\Models\User;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Basic Parent Information'))
                    ->schema([
                        TextEntry::make('id')->label(__('Parent ID')),
                        TextEntry::make('name')->label(__('Full Name')),
                        TextEntry::make('email')->label(__('Email Address')),
                        TextEntry::make('phone')->label(__('Mobile Number')),
                        TextEntry::make('is_active')
                            ->label(__('Account Status'))
                            ->badge()
                            ->color(fn ($state) => $state ? 'success' : 'danger')
                            ->formatStateUsing(fn ($state) => $state ? __('Active') : __('Suspended')),
                        TextEntry::make('created_at')
                            ->label(__('Registration Date'))
                            ->dateTime(),
                    ])->columns(2),

                Section::make(__('Free Subscription Information'))
                    ->schema([
                        TextEntry::make('free_subscription_status')
                            ->label(__('Free Subscription Status'))
                            ->state(fn (User $record): ?SubscriptionStatusEnum => self::freeSubscription($record)?->currentStatus())
                            ->formatStateUsing(
                                fn (?SubscriptionStatusEnum $state) => $state?->value
                                        ? SubscriptionStatusEnum::label($state)
                                        : __('Not Assigned')
                            )
                            ->badge()
                            ->color(function (?SubscriptionStatusEnum $state) {
                                return $state
                                    ? SubscriptionStatusEnum::color($state)
                                    : 'gray';
                            }),
                        TextEntry::make('free_subscription_granted_date')
                            ->label(__('Granted Date'))
                            ->state(function (User $record) {
                                $subscription = self::freeSubscription($record);

                                return $subscription ? Carbon::parse($subscription->start_date)->format('Y-m-d') : '-';
                            }),
                        TextEntry::make('free_subscription_duration')
                            ->label(__('Free Subscription Duration (Days)'))
                            ->state(function (User $record) {
                                $subscription = self::freeSubscription($record);

                                return $subscription ? (int) round(Carbon::parse($subscription->start_date)->diffInDays(Carbon::parse($subscription->expiry_date))) : '-';
                            }),
                        TextEntry::make('free_subscription_remaining')
                            ->label(__('Remaining Days'))
                            ->state(function (User $record) {
                                $subscription = self::freeSubscription($record);

                                return $subscription ? self::remainingDays($subscription) : '-';
                            }),
                        TextEntry::make('free_subscription_expiry')
                            ->label(__('Expiry Date'))
                            ->state(function (User $record) {
                                $subscription = self::freeSubscription($record);

                                return $subscription ? Carbon::parse($subscription->expiry_date)->format('Y-m-d') : '-';
                            }),
                    ])->columns(3),
            ]);
    }

    /**
     * The most recent free access granted to the parent.
     */
    private static function freeSubscription(User $user): ?Subscription
    {
        return $user->subscriptions()->where('is_free', true)->latest('id')->first();
    }

    /**
     * Days of access left, counting a started day as a whole one: access granted today for one day shows 1, not 0.
     */
    public static function remainingDays(Subscription $subscription): int
    {
        $remaining = now()->diffInDays(Carbon::parse($subscription->expiry_date), false);

        return $remaining > 0 ? (int) ceil($remaining) : 0;
    }
}
