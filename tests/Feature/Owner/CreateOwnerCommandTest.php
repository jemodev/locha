<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates a single verified owner via interactive prompts', function (): void {
    $this->artisan('owner:create')
        ->expectsQuestion('Name', 'Jerson')
        ->expectsQuestion('Email', 'owner@example.com')
        ->expectsQuestion('Password', 'secret-password')
        ->assertSuccessful();

    $owner = User::query()->first();

    expect(User::query()->count())->toBe(1)
        ->and($owner)->not->toBeNull()
        ->and($owner?->name)->toBe('Jerson')
        ->and($owner?->email)->toBe('owner@example.com')
        ->and($owner?->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('secret-password', (string) $owner?->password))->toBeTrue();
});

it('fails with non-zero exit code when input is invalid without creating any user', function (string $name, string $email, string $password): void {
    $this->artisan('owner:create', [
        '--name' => $name,
        '--email' => $email,
        '--password' => $password,
    ])->assertFailed();

    expect(User::query()->count())->toBe(0);
})->with([
    'empty name' => ['', 'owner@example.com', 'secret-password'],
    'invalid email' => ['Jerson', 'not-an-email', 'secret-password'],
    'short password' => ['Jerson', 'owner@example.com', 'short'],
]);

it('fails when an owner already exists without creating another user', function (): void {
    User::factory()->create();

    $this->artisan('owner:create')
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
});
