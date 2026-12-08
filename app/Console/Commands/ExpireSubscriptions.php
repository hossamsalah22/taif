<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('subscriptions:expire')]
#[Description('Mark subscriptions whose expiry date has passed (free and paid) as expired')]
class ExpireSubscriptions extends Command
{
    public function handle(): int
    {
        $count = Subscription::expireEnded();

        $this->info("Marked {$count} subscription(s) as expired.");

        return self::SUCCESS;
    }
}
