<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Owner\CreateOwnerAction;
use App\DataTransferObjects\Owner\CreateOwnerData;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Validation\Factory as ValidatorFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

#[Signature('owner:create
    {--name= : The owner name}
    {--email= : The owner email}
    {--password= : The owner password}')]
#[Description('Create the single application owner account')]
final class CreateOwnerCommand extends Command
{
    public function handle(CreateOwnerAction $createOwner, ValidatorFactory $validatorFactory): int
    {
        if (User::query()->exists()) {
            $this->error('An owner already exists.');

            return self::FAILURE;
        }

        $name = $this->option('name') ?? $this->ask('Name');
        $email = $this->option('email') ?? $this->ask('Email');
        $password = $this->option('password') ?? $this->secret('Password');

        $validator = $validatorFactory->make(
            [
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
                'password' => ['required', 'string', Password::default()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        /** @var array{name: string, email: string, password: string} $validated */
        $validated = $validator->validated();

        $owner = $createOwner(new CreateOwnerData(
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
        ));

        $this->info("Owner {$owner->email} created.");

        return self::SUCCESS;
    }
}
