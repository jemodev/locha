<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the registration screen', function (): void {
    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->has('passwordRules'));
});

it('registers a new user, authenticates them, and requires email verification', function (): void {
    Notification::fake();

    $response = $this->post(route('register.store'), [
        'name' => 'Ana Perez',
        'email' => 'ana@example.com',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ]);

    $response->assertRedirect(route('expenses.record'));
    $this->assertAuthenticated();

    $user = User::query()->where('email', 'ana@example.com')->firstOrFail();

    expect($user->name)->toBe('Ana Perez')
        ->and($user->hasVerifiedEmail())->toBeFalse();

    Notification::assertSentTo($user, VerifyEmail::class);

    $this->get(route('expenses.record'))
        ->assertRedirect(route('verification.notice'));
});

it('rejects registration with a duplicate email or invalid password', function (array $payload, string $errorField): void {
    User::factory()->create(['email' => 'existing@example.com']);

    $response = $this->post(route('register.store'), array_merge([
        'name' => 'Ana Perez',
        'email' => 'ana@example.com',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ], $payload));

    $response->assertInvalid([$errorField]);
    $this->assertGuest();
    expect(User::query()->count())->toBe(1);
})->with([
    'duplicate email' => [['email' => 'existing@example.com'], 'email'],
    'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'mismatched password' => [['password_confirmation' => 'Different123!'], 'password'],
    'missing name' => [['name' => ''], 'name'],
]);
