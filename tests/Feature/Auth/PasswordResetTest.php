<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
});

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response->assertOk();
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get(route('password.reset', $notification->token));

        $response->assertOk();

        return true;
    });
});

test('reset password link request returns the same response for unknown emails without sending a notification', function () {
    Notification::fake();

    $existing = User::factory()->create();

    $existingResponse = $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => $existing->email]);
    $existingStatus = session('status');

    $throttledResponse = $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => $existing->email]);
    $throttledStatus = session('status');

    Notification::fake();

    $unknownResponse = $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'missing@example.com']);
    $unknownStatus = session('status');

    $existingResponse->assertRedirect(route('password.request'))->assertSessionHasNoErrors();
    $throttledResponse->assertRedirect(route('password.request'))->assertSessionHasNoErrors();
    $unknownResponse->assertRedirect(route('password.request'))->assertSessionHasNoErrors();
    expect($throttledStatus)->toBe($existingStatus)
        ->and($unknownStatus)->toBe($existingStatus)
        ->and($unknownStatus)->not->toBeNull();
    Notification::assertNothingSent();
});

test('password can be reset with valid token and allows login only with the new password', function () {
    Notification::fake();

    $user = User::factory()->create(['password' => 'OldPassword123!']);

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'OldPassword123!',
    ]);
    $this->assertGuest();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'NewPassword123!',
    ])->assertRedirect(route('expenses.record'));
    $this->assertAuthenticatedAs($user);
});

test('password cannot be reset with invalid token', function () {
    $user = User::factory()->create();

    $response = $this->post(route('password.update'), [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertSessionHasErrors('email');
});
