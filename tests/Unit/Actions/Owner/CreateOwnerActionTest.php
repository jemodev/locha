<?php

declare(strict_types=1);

use App\Actions\Owner\CreateOwnerAction;
use App\DataTransferObjects\Owner\CreateOwnerData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('creates a verified owner with normalized email and hashed password', function (): void {
    $action = new CreateOwnerAction;
    $data = new CreateOwnerData(
        name: '  Jerson  ',
        email: '  Owner@Example.COM  ',
        password: 'secret-password',
    );

    $owner = $action($data);

    expect(User::query()->count())->toBe(1)
        ->and($owner->name)->toBe('Jerson')
        ->and($owner->email)->toBe('owner@example.com')
        ->and($owner->hasVerifiedEmail())->toBeTrue()
        ->and($owner->password)->not->toBe('secret-password')
        ->and(Hash::check('secret-password', $owner->password))->toBeTrue();
});

it('rejects creating a second owner when one already exists', function (): void {
    User::factory()->create();
    $action = new CreateOwnerAction;

    expect(fn (): User => $action(new CreateOwnerData(
        name: 'Second Owner',
        email: 'second@example.com',
        password: 'secret-password',
    )))->toThrow(DomainException::class);

    expect(User::query()->count())->toBe(1);
});
