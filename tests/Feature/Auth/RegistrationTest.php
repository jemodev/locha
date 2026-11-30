<?php

declare(strict_types=1);

use App\Models\User;

it('returns 404 for the registration route', function (): void {
    $initialUserCount = User::query()->count();

    $getResponse = $this->get('/register');
    $postResponse = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $getResponse->assertNotFound();
    $postResponse->assertNotFound();
    expect(User::query()->count())->toBe($initialUserCount);
});
