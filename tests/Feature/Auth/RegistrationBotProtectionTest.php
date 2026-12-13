<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;

it('rejects registration when the honeypot field is filled', function (): void {
    $response = $this->post(route('register.store'), validRegistrationPayload([
        'email' => 'bot@example.com',
        'website' => 'https://spam.example.com',
    ]));

    $response->assertInvalid(['registration']);
    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('rejects registration submitted in under three seconds', function (): void {
    $timestamp = Crypt::encryptString((string) now()->getTimestamp());
    $this->travel(2)->seconds();

    $response = $this->post(route('register.store'), validRegistrationPayload([
        'email' => 'fast@example.com',
        'form_timestamp' => $timestamp,
    ]));

    $response->assertInvalid(['registration']);
    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('rejects registration with an expired, missing, or tampered timestamp', function (?string $timestamp): void {
    $response = $this->post(route('register.store'), validRegistrationPayload([
        'email' => 'tamper@example.com',
        'form_timestamp' => $timestamp,
    ]));

    $response->assertInvalid(['registration']);
    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
})->with([
    'missing timestamp' => [null],
    'empty timestamp' => [''],
    'tampered ciphertext' => ['not-a-valid-encrypted-timestamp'],
    'non-numeric decrypted payload' => [fn (): string => Crypt::encryptString('not-a-timestamp')],
    'expired timestamp' => [fn (): string => Crypt::encryptString((string) now()->subHours(3)->getTimestamp())],
]);

it('returns the same generic error message for honeypot and timing failures', function (): void {
    $expectedMessage = 'No se pudo completar el registro. Intenta de nuevo.';

    $this->post(route('register.store'), validRegistrationPayload([
        'email' => 'bot1@example.com',
        'website' => 'filled',
    ]))->assertInvalid(['registration' => $expectedMessage]);

    $this->post(route('register.store'), validRegistrationPayload([
        'email' => 'bot2@example.com',
        'form_timestamp' => Crypt::encryptString((string) now()->getTimestamp()),
    ]))->assertInvalid(['registration' => $expectedMessage]);
});

it('allows a human registration after at least three seconds with an empty honeypot', function (): void {
    Notification::fake();
    $timestamp = Crypt::encryptString((string) now()->getTimestamp());
    $this->travel(3)->seconds();

    $response = $this->post(route('register.store'), validRegistrationPayload([
        'email' => 'human@example.com',
        'form_timestamp' => $timestamp,
    ]));

    $response->assertRedirect(route('expenses.record'));
    $this->assertAuthenticated();
    expect(User::query()->where('email', 'human@example.com')->exists())->toBeTrue();
});

it('throttles registration to three attempts per hour per ip', function (): void {
    Notification::fake();

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->post(route('register.store'), validRegistrationPayload([
            'name' => "User {$attempt}",
            'email' => "user{$attempt}@example.com",
        ]))->assertRedirect(route('expenses.record'));

        $this->post(route('logout'));
    }

    $fourth = $this->post(route('register.store'), validRegistrationPayload([
        'name' => 'User 4',
        'email' => 'user4@example.com',
    ]));

    $fourth->assertTooManyRequests();
    expect(User::query()->count())->toBe(3);
});
