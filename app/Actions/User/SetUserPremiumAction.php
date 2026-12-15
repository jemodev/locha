<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class SetUserPremiumAction
{
    public function __invoke(User $user, ?CarbonImmutable $endsAt): User
    {
        $user->forceFill(['premium_ends_at' => $endsAt])->save();

        return $user;
    }
}
