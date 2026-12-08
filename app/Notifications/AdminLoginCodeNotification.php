<?php

namespace App\Notifications;

use Filament\Auth\MultiFactor\Email\Notifications\VerifyEmailAuthentication;

/**
 * The dashboard two-factor login code. Sent straight away instead of through the queue,
 * so an admin is never stuck at the code screen when no queue worker is running.
 */
class AdminLoginCodeNotification extends VerifyEmailAuthentication
{
    public function __construct(string $code, int $codeExpiryMinutes)
    {
        parent::__construct($code, $codeExpiryMinutes);

        $this->onConnection('sync');
    }
}
