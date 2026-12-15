<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\User\SetUserPremiumAction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('user:premium
    {email : Email address of the user}
    {--days=30 : Days of premium access from now}
    {--forever : Grant permanent premium access (until 2099-12-31)}
    {--revoke : Revoke premium access}')]
#[Description('Grant or revoke premium access for a user')]
final class GrantUserPremiumCommand extends Command
{
    public function handle(SetUserPremiumAction $setUserPremium): int
    {
        $email = (string) $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if (!$user instanceof User) {
            $this->error("User [{$email}] not found.");

            return self::FAILURE;
        }

        if ((bool) $this->option('revoke')) {
            $setUserPremium($user, null);
            $this->info("Premium access revoked for {$user->email}.");

            return self::SUCCESS;
        }

        if ((bool) $this->option('forever')) {
            $endsAt = CarbonImmutable::parse('2099-12-31 23:59:59', 'America/Caracas');
            $setUserPremium($user, $endsAt);
            $this->info("Permanent premium access granted to {$user->email} (until {$endsAt->toDateString()}).");

            return self::SUCCESS;
        }

        $rawDays = $this->option('days');

        if (!is_numeric($rawDays) || (int) $rawDays < 1 || (string) (int) $rawDays !== (string) $rawDays) {
            $this->error('Option --days must be a positive integer.');

            return self::FAILURE;
        }

        $base = $user->isPremium() && $user->premium_ends_at instanceof CarbonImmutable
            ? $user->premium_ends_at
            : CarbonImmutable::now();

        $endsAt = $base->addDays((int) $rawDays);
        $setUserPremium($user, $endsAt);
        $this->info("Premium access granted to {$user->email} until {$endsAt->toDateTimeString()}.");

        return self::SUCCESS;
    }
}
