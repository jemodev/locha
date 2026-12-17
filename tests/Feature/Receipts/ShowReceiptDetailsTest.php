<?php

declare(strict_types=1);

use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Services\Receipts\ReceiptImageService;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Http::fake();
});

it('exposes ordered receipt items and private image url only in edit props without leaking image_key', function (): void {
    Storage::fake('receipts');

    // Non-premium owner must still be able to view their own historical receipt
    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create();
    $key = resolve(ReceiptImageService::class)->store("\xFF\xD8\xFFfake-jpeg-bytes");
    $receipt = Receipt::factory()->for($expense)->create(['image_key' => $key]);

    ReceiptItem::factory()->for($receipt)->create([
        'position' => 1,
        'description' => 'Queso',
        'quantity' => '0.500',
        'unit_price' => '6.00',
        'discount' => null,
        'line_total' => '3.00',
    ]);

    ReceiptItem::factory()->for($receipt)->create([
        'position' => 0,
        'description' => 'Harina PAN',
        'quantity' => '2.000',
        'unit_price' => '5.00',
        'discount' => '1.00',
        'line_total' => '9.00',
    ]);

    $response = $this->actingAs($owner)->get(route('expenses.edit', $expense));

    $response->assertSuccessful()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('expenses/edit')
            ->where('expense.data.receipt.id', $receipt->id)
            ->where('expense.data.receipt.image_url', route('expenses.receipt.image', $expense, false))
            ->missing('expense.data.receipt.image_key')
            ->has('expense.data.receipt.items', 2)
            ->where('expense.data.receipt.items.0.description', 'Harina PAN')
            ->where('expense.data.receipt.items.0.quantity', '2.000')
            ->where('expense.data.receipt.items.0.unit_price', '5.00')
            ->where('expense.data.receipt.items.0.discount', '1.00')
            ->where('expense.data.receipt.items.0.line_total', '9.00')
            ->where('expense.data.receipt.items.1.description', 'Queso')
            ->where('expense.data.receipt.items.1.discount', null),
        );

    expect($response->getContent())->not->toContain($key);
});

it('streams the private receipt image to the owner with private no-store cache headers', function (): void {
    Storage::fake('receipts');

    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create();
    $bytes = "\xFF\xD8\xFF\xE0private-receipt-image-payload";
    $key = resolve(ReceiptImageService::class)->store($bytes);
    Receipt::factory()->for($expense)->create(['image_key' => $key]);

    $response = $this->actingAs($owner)->get(route('expenses.receipt.image', $expense));

    $response->assertSuccessful()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $cacheControl = (string) $response->headers->get('Cache-Control');
    expect($cacheControl)->toContain('private')
        ->and($cacheControl)->toContain('no-store')
        ->and($response->streamedContent())->toBe($bytes);
});

it('blocks other users, guests, and unverified users from accessing the receipt image', function (): void {
    Storage::fake('receipts');

    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $unverifiedOwner = User::factory()->unverified()->create();

    $expense = Expense::factory()->for($owner)->create();
    $key = resolve(ReceiptImageService::class)->store("\xFF\xD8\xFFsecret");
    Receipt::factory()->for($expense)->create(['image_key' => $key]);

    $unverifiedExpense = Expense::factory()->for($unverifiedOwner)->create();
    $unverifiedKey = resolve(ReceiptImageService::class)->store("\xFF\xD8\xFFsecret-2");
    Receipt::factory()->for($unverifiedExpense)->create(['image_key' => $unverifiedKey]);

    $this->get(route('expenses.receipt.image', $expense))
        ->assertRedirect(route('login'));

    $this->actingAs($intruder)
        ->get(route('expenses.receipt.image', $expense))
        ->assertForbidden();

    $this->actingAs($unverifiedOwner)
        ->get(route('expenses.receipt.image', $unverifiedExpense))
        ->assertRedirect(route('verification.notice'));
});

it('keeps edit available for expenses without a receipt and returns 404 for the image endpoint', function (): void {
    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create();

    $this->actingAs($owner)
        ->get(route('expenses.edit', $expense))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('expenses/edit')
            ->where('expense.data.receipt', null),
        );

    $this->actingAs($owner)
        ->get(route('expenses.receipt.image', $expense))
        ->assertNotFound();
});

it('returns 404 without leaking internal paths when the private object is missing from storage', function (): void {
    Storage::fake('receipts');

    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create();
    $missingKey = resolve(ReceiptImageService::class)->generateKey();
    Receipt::factory()->for($expense)->create(['image_key' => $missingKey]);

    $response = $this->actingAs($owner)
        ->get(route('expenses.receipt.image', $expense));

    $response->assertNotFound();
    expect((string) $response->getContent())->not->toContain($missingKey);
});

it('returns 503 and logs a sanitized warning when storage fails to read the image', function (): void {
    Log::spy();

    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create();
    $key = resolve(ReceiptImageService::class)->generateKey();
    Receipt::factory()->for($expense)->create(['image_key' => $key]);

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->once()->with($key)->andThrow(new RuntimeException('R2 outage'));

    $factory = Mockery::mock(FilesystemFactory::class);
    $factory->shouldReceive('disk')->with('receipts')->andReturn($disk);

    app()->instance(ReceiptImageService::class, new ReceiptImageService($factory));

    $this->actingAs($owner)
        ->get(route('expenses.receipt.image', $expense))
        ->assertServiceUnavailable();

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $context === ['expense_id' => $expense->id],
    );
});

it('does not load receipt or items on expense index or month summary', function (): void {
    Storage::fake('receipts');

    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create([
        'spent_on' => '2026-12-14',
    ]);
    $key = resolve(ReceiptImageService::class)->store("\xFF\xD8\xFFsecret");
    $receipt = Receipt::factory()->for($expense)->create(['image_key' => $key]);
    ReceiptItem::factory()->for($receipt)->create(['position' => 0]);

    $this->actingAs($owner)
        ->get(route('expenses.index', ['month' => '2026-12']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('expenses/index')
            ->has('expenses.data', 1)
            ->missing('expenses.data.0.receipt'),
        );

    $this->actingAs($owner)
        ->get(route('expenses.month', ['month' => '2026-12']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('expenses/month')
            ->missing('expenses')
            ->missing('receipt'),
        );
});
