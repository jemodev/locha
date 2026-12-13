<?php

declare(strict_types=1);

use App\Models\Expense;
use App\Models\User;
use App\Policies\ExpensePolicy;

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
