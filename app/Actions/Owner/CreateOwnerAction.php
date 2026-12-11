<?php

declare(strict_types=1);

namespace App\Actions\Owner;

use App\DataTransferObjects\Owner\CreateOwnerData;
use App\Models\User;
use DomainException;

final readonly class CreateOwnerAction
{
    public function __invoke(CreateOwnerData $data): User
    {
        if (User::query()->exists()) {
            throw new DomainException('An owner already exists.');
        }

        $user = new User([
            'name' => trim($data->name),
            'email' => mb_strtolower(trim($data->email)),
            'password' => $data->password,
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
