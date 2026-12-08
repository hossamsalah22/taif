<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatusEnum;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\Admin;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * An ended subscription (free or paid) shows as expired in the dashboard, and a scheduled job marks it expired.
 */
class SubscriptionExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_ended_subscription_shows_as_expired_before_the_job_runs(): void
    {
        $ended = $this->createFreeSubscription(expiresAt: now()->subHour());
        $running = $this->createFreeSubscription(expiresAt: now()->addDay());

        $this->assertSame(SubscriptionStatusEnum::EXPIRED, $ended->currentStatus());
        $this->assertSame(SubscriptionStatusEnum::ACTIVE, $running->currentStatus());
        $this->assertSame(SubscriptionStatusEnum::ACTIVE, $ended->fresh()->status);
    }

    public function test_command_marks_only_ended_subscriptions_as_expired(): void
    {
        $ended = $this->createFreeSubscription(expiresAt: now()->subMinute());
        $running = $this->createFreeSubscription(expiresAt: now()->addDay());
        $cancelled = $this->createFreeSubscription(expiresAt: now()->subDay(), status: SubscriptionStatusEnum::CANCELLED);

        $this->artisan('subscriptions:expire')->assertSuccessful();

        $this->assertSame(SubscriptionStatusEnum::EXPIRED, $ended->fresh()->status);
        $this->assertSame(SubscriptionStatusEnum::ACTIVE, $running->fresh()->status);
        $this->assertSame(SubscriptionStatusEnum::CANCELLED, $cancelled->fresh()->status);
    }

    public function test_command_is_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'subscriptions:expire'));

        $this->assertCount(1, $events);
    }

    public function test_dashboard_lists_and_filters_by_the_shown_status(): void
    {
        $this->actingAs($this->createSuperAdmin(), 'web');
        $ended = $this->createFreeSubscription(expiresAt: now()->subHour());
        $running = $this->createFreeSubscription(expiresAt: now()->addDay());

        Livewire::test(ListSubscriptions::class)
            ->assertTableColumnStateSet('status', SubscriptionStatusEnum::EXPIRED, $ended)
            ->assertTableColumnStateSet('status', SubscriptionStatusEnum::ACTIVE, $running)
            ->filterTable('status', SubscriptionStatusEnum::EXPIRED->value)
            ->assertCanSeeTableRecords([$ended])
            ->assertCanNotSeeTableRecords([$running])
            ->resetTableFilters()
            ->filterTable('status', SubscriptionStatusEnum::ACTIVE->value)
            ->assertCanSeeTableRecords([$running])
            ->assertCanNotSeeTableRecords([$ended]);
    }

    public function test_parent_page_shows_an_ended_free_subscription_as_expired(): void
    {
        $this->actingAs($this->createSuperAdmin(), 'web');
        $subscription = $this->createFreeSubscription(expiresAt: now()->subHour());

        Livewire::test(ViewUser::class, ['record' => $subscription->parent_id])
            ->assertOk()
            ->assertSee(SubscriptionStatusEnum::label(SubscriptionStatusEnum::EXPIRED));
    }

    private function createFreeSubscription($expiresAt, SubscriptionStatusEnum $status = SubscriptionStatusEnum::ACTIVE): Subscription
    {
        return Subscription::create([
            'parent_id' => User::factory()->create()->id,
            'status' => $status,
            'start_date' => now()->subDays(2),
            'expiry_date' => $expiresAt,
            'is_free' => true,
            'amount_paid' => 0,
        ]);
    }

    private function createSuperAdmin(): Admin
    {
        $admin = Admin::create([
            'name' => 'Super Admin',
            'email' => 'admin@example.com',
            'phone' => '500000001',
            'password' => 'password',
            'is_active' => true,
        ]);

        $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));

        return $admin;
    }
}
