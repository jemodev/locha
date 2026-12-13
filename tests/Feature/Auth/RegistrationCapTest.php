<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

it('closes registration when the user cap is reached', function (): void {
    config()->set('locha.max_users', 2);
    User::factory()->count(2)->create();

    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('closed', true));

    $this->post(route('register.store'), validRegistrationPayload())
        ->assertInvalid(['registration']);

    $this->assertGuest();
    expect(User::query()->count())->toBe(2);
});

it('allows registration while below the user cap', function (): void {
    Notification::fake();
    config()->set('locha.max_users', 2);
    User::factory()->create();

    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('closed', false));

    $this->post(route('register.store'), validRegistrationPayload())
        ->assertRedirect(route('expenses.record'));

    $this->assertAuthenticated();
    expect(User::query()->count())->toBe(2);
});
