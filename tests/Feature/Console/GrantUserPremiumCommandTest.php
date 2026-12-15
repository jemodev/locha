<?php

declare(strict_types=1);

use App\Models\User;
use Carbon\CarbonImmutable;

it('grants premium access for a given number of days', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'America/Caracas'));
    $user = User::factory()->create();

    $this->artisan('user:premium', ['email' => $user->email, '--days' => 15])
        ->assertSuccessful();

    $user->refresh();

    expect($user->isPremium())->toBeTrue()
        ->and($user->premium_ends_at?->toDateTimeString())->toBe('2026-12-30 10:00:00');
});

it('extends existing active premium access instead of overwriting remaining days', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'America/Caracas'));
    $user = User::factory()->premium(CarbonImmutable::parse('2026-12-25 10:00:00', 'America/Caracas'))->create();

    $this->artisan('user:premium', ['email' => $user->email, '--days' => 30])
        ->assertSuccessful();

    $user->refresh();

    expect($user->premium_ends_at?->toDateTimeString())->toBe('2027-01-24 10:00:00');
});

it('grants permanent premium access with --forever', function (): void {
    $user = User::factory()->create();

    $this->artisan('user:premium', ['email' => $user->email, '--forever' => true])
        ->assertSuccessful();

    $user->refresh();

    expect($user->isPremium())->toBeTrue()
        ->and($user->premium_ends_at?->toDateString())->toBe('2099-12-31');
});

it('revokes premium access with --revoke', function (): void {
    $user = User::factory()->premium()->create();

    $this->artisan('user:premium', ['email' => $user->email, '--revoke' => true])
        ->assertSuccessful();

    $user->refresh();

    expect($user->isPremium())->toBeFalse()
        ->and($user->premium_ends_at)->toBeNull();
});

it('fails when the user does not exist or --days is invalid', function (array $arguments): void {
    User::factory()->create(['email' => 'jerson@example.com']);

    $this->artisan('user:premium', $arguments)
        ->assertFailed();
})->with([
    'unknown email' => [['email' => 'missing@example.com']],
    'zero days' => [['email' => 'jerson@example.com', '--days' => 0]],
    'negative days' => [['email' => 'jerson@example.com', '--days' => -5]],
    'non-integer days' => [['email' => 'jerson@example.com', '--days' => 'abc']],
]);
