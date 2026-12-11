<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Cookie;

it('redirects guests to login from protected app routes', function (string $routeName): void {
    $response = $this->get(route($routeName));

    $response->assertRedirect(route('login'));
    $this->assertGuest();
})->with([
    'record' => ['expenses.record'],
    'profile settings' => ['profile.edit'],
    'security settings' => ['security.edit'],
    'appearance settings' => ['appearance.edit'],
]);

it('authenticates the owner and issues a remember cookie when remember is enabled', function (): void {
    $owner = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $owner->email,
        'password' => 'password',
        'remember' => true,
    ]);

    $recallerName = Auth::getRecallerName();

    $response->assertRedirect(route('expenses.record', absolute: false));
    $response->assertCookie($recallerName);
    $this->assertAuthenticatedAs($owner);
    expect($recallerName)->toStartWith('remember_web_')
        ->and($owner->fresh()?->getRememberToken())->not->toBeNull();
});

it('authenticates automatically on the next request using the remember cookie without an active session', function (): void {
    $owner = User::factory()->create();

    $loginResponse = $this->post(route('login.store'), [
        'email' => $owner->email,
        'password' => 'password',
        'remember' => true,
    ]);

    $recallerName = Auth::getRecallerName();
    $rememberCookie = collect($loginResponse->headers->getCookies())
        ->first(fn (Cookie $cookie): bool => $cookie->getName() === $recallerName);

    expect($rememberCookie)->not->toBeNull();

    $this->app['session']->flush();
    Auth::forgetGuards();

    Http::fake();

    $response = $this
        ->withUnencryptedCookie($recallerName, (string) $rememberCookie?->getValue())
        ->get(route('expenses.record'));

    $response->assertOk();
    $this->assertAuthenticatedAs($owner);
});

it('rejects invalid credentials with a generic validation error', function (string $email, string $password): void {
    User::factory()->create([
        'email' => 'owner@example.com',
    ]);

    $response = $this->from(route('login'))->post(route('login.store'), [
        'email' => $email,
        'password' => $password,
    ]);

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors([
        'email' => __('auth.failed'),
    ]);
    $this->assertGuest();
})->with([
    'wrong password' => ['owner@example.com', 'wrong-password'],
    'unknown email' => ['nobody@example.com', 'password'],
]);
