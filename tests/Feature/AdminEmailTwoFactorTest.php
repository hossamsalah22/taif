<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Models\Admin;
use App\Notifications\AdminLoginCodeNotification;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * F-26: admins can turn on a login code sent to their email (optional).
 */
class AdminEmailTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_admin_without_two_factor_logs_in_with_password_only(): void
    {
        $admin = $this->createAdmin(hasTwoFactor: false);

        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_admin_with_two_factor_needs_the_emailed_code(): void
    {
        Notification::fake();
        $admin = $this->createAdmin(hasTwoFactor: true);

        $page = Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => 'password'])
            ->call('authenticate');

        $this->assertGuest('web');

        $code = null;
        Notification::assertSentTo($admin, AdminLoginCodeNotification::class, function (AdminLoginCodeNotification $notification) use (&$code): bool {
            $code = $notification->code;

            return $notification->connection === 'sync';
        });

        $page->set('data.multiFactor.email_code.code', $code === '000000' ? '111111' : '000000')
            ->call('authenticate');
        $this->assertGuest('web');

        $page->set('data.multiFactor.email_code.code', $code)
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_profile_page_offers_email_two_factor(): void
    {
        $this->actingAs($this->createAdmin(hasTwoFactor: false), 'web');

        Livewire::test(EditProfile::class)
            ->assertOk()
            ->assertSee(__('filament-panels::auth/multi-factor/email/actions/set-up.label'));
    }

    private function createAdmin(bool $hasTwoFactor): Admin
    {
        return Admin::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'phone' => '500000001',
            'password' => 'password',
            'is_active' => true,
            'has_email_authentication' => $hasTwoFactor,
        ]);
    }
}
