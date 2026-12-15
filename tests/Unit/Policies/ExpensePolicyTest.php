<?php

declare(strict_types=1);

use App\Models\Expense;
use App\Models\User;
use App\Policies\ExpensePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

uses(TestCase::class);

it('authorizes only the owner for expense abilities', function (string $ability, bool $isOwner, bool $expected): void {
    $owner = new User;
    $owner->id = 1;

    $actor = $isOwner ? $owner : tap(new User, fn (User $user): int => $user->id = 2);

    $expense = new Expense;
    $expense->user_id = $owner->id;

    $policy = new ExpensePolicy;

    expect($policy->{$ability}($actor, $expense))->toBe($expected);
})->with([
    'owner can update' => ['update', true, true],
    'non-owner cannot update' => ['update', false, false],
    'owner can delete' => ['delete', true, true],
    'non-owner cannot delete' => ['delete', false, false],
]);

it('authorizes receipt scanning only for active premium users when enabled', function (?string $offset, bool $enabled, bool $expected): void {
    Config::set('locha.receipts.enabled', $enabled);

    $user = new User;
    $user->premium_ends_at = $offset !== null ? CarbonImmutable::now()->modify($offset) : null;

    expect((new ExpensePolicy)->scanReceipt($user))->toBe($expected);
})->with([
    'standard user without premium' => [null, true, false],
    'expired premium user' => ['-1 minute', true, false],
    'active premium user' => ['+1 day', true, true],
    'active premium user when feature disabled' => ['+1 day', false, false],
]);
