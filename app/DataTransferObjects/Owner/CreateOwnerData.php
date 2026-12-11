<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Owner;

final readonly class CreateOwnerData
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
    ) {}
}
