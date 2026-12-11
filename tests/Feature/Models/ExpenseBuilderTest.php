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

it('sums the stored amount_usd per category', function (): void {
    $market = Category::factory()->create();
    $health = Category::factory()->create();
    Expense::factory()->create(['category_id' => $market->id, 'amount_usd' => '6.73', 'spent_on' => '2026-11-03']);
    Expense::factory()->create(['category_id' => $market->id, 'amount_usd' => '3.27', 'spent_on' => '2026-11-10']);
    Expense::factory()->create(['category_id' => $health->id, 'amount_usd' => '10.00', 'spent_on' => '2026-11-15']);

    $totals = Expense::query()->totalsByCategory()->keyBy('category_id');

    expect($totals[$market->id]->total)->toBe('10.00')
        ->and($totals[$health->id]->total)->toBe('10.00')
        ->and($totals)->toHaveCount(2);
});

it('only totals the requested month', function (): void {
    $category = Category::factory()->create();
    Expense::factory()->create(['category_id' => $category->id, 'amount_usd' => '6.73', 'spent_on' => '2026-11-03']);
    Expense::factory()->create(['category_id' => $category->id, 'amount_usd' => '99.00', 'spent_on' => '2026-12-01']);

    $totals = Expense::query()->inMonth(Date::parse('2026-11-01'))->totalsByCategory();

    expect($totals)->toHaveCount(1)
        ->and($totals->first()->total)->toBe('6.73');
});
