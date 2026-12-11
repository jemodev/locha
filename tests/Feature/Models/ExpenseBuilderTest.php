<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Expense;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;

it('includes the whole month and excludes neighboring days in inMonth', function (): void {
    $novemberFirst = Expense::factory()->create(['spent_on' => '2026-11-01']);
    $novemberLast = Expense::factory()->create(['spent_on' => '2026-11-30']);
    Expense::factory()->create(['spent_on' => '2026-10-31']);
    Expense::factory()->create(['spent_on' => '2026-12-01']);

    $ids = Expense::query()->inMonth(Date::parse('2026-11-15'))->chronological()->pluck('id')->all();

    expect($ids)->toBe([$novemberFirst->id, $novemberLast->id]);
});

it('orders chronologically by spent_on then id', function (): void {
    $sameDayFirst = Expense::factory()->ves()->create(['spent_on' => '2026-11-10']);
    $earlier = Expense::factory()->create(['spent_on' => '2026-11-05']);
    $sameDaySecond = Expense::factory()->create(['spent_on' => '2026-11-10']);

    $ids = Expense::query()->chronological()->pluck('id')->all();

    expect($ids)->toBe([$earlier->id, $sameDayFirst->id, $sameDaySecond->id]);
});

it('orders recent first by spent_on then id', function (): void {
    $sameDayFirst = Expense::factory()->usd()->create(['spent_on' => '2026-11-10']);
    $later = Expense::factory()->create(['spent_on' => '2026-11-20']);
    $sameDaySecond = Expense::factory()->create(['spent_on' => '2026-11-10']);

    $ids = Expense::query()->recentFirst()->pluck('id')->all();

    expect($ids)->toBe([$later->id, $sameDaySecond->id, $sameDayFirst->id]);
});

it('rejects a duplicated client_uuid', function (): void {
    $expense = Expense::factory()->create();

    expect(fn () => Expense::factory()->create(['client_uuid' => $expense->client_uuid]))->toThrow(QueryException::class);
});

it('cannot delete a category that has expenses', function (): void {
    $expense = Expense::factory()->create();

    expect(fn () => Category::query()->whereKey($expense->category_id)->delete())->toThrow(QueryException::class);
});
