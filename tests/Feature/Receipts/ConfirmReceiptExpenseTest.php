<?php

declare(strict_types=1);

use App\Actions\Receipts\ConfirmReceiptExpenseAction;
use App\Actions\Receipts\DeletePendingReceiptImageAction;
use App\DataTransferObjects\Expense\CreateExpenseData;
use App\DataTransferObjects\Receipts\ConfirmedReceiptItemData;
use App\DataTransferObjects\Receipts\ConfirmReceiptExpenseData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\RateMode;
use App\Exceptions\Rates\RateUnavailableException;
use App\Jobs\Receipts\DeleteReceiptImageJob;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\PendingReceiptImageDeletion;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Services\Receipts\ReceiptImageService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Config::set('locha.receipts.enabled', true);
    Http::fake();
});

it('confirms an online expense with its private receipt and ordered items even when totals differ', function (): void {
    Storage::fake('receipts');

    $user = User::factory()->premium()->create();
    $category = Category::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);
    $uuid = (string) Str::uuid();

    $response = $this->actingAs($user)->post(route('expenses.store'), [
        'client_uuid' => $uuid,
        'amount' => '13.00',
        'currency' => 'USD',
        'category_id' => $category->id,
        'payment_method' => 'card',
        'spent_on' => '2026-12-14',
        'notes' => 'Supermercado',
        'rate_mode' => 'auto',
        'receipt_image' => UploadedFile::fake()->image('factura.jpg', 600, 800),
        'receipt_items' => [
            [
                'description' => 'Harina PAN',
                'quantity' => '2',
                'unit_price' => '5.00',
                'discount' => '1.00',
                'line_total' => '9.00',
            ],
            [
                'description' => 'Queso',
                'quantity' => '0.500',
                'unit_price' => '6.00',
                'discount' => null,
                'line_total' => '3.00',
            ],
        ],
    ]);

    $response->assertRedirect(route('expenses.record'));

    $expense = Expense::query()->with('receipt.items')->sole();

    expect($expense->user_id)->toBe($user->id)
        ->and($expense->amount)->toBe('13.00')
        ->and($expense->category_id)->toBe($category->id)
        ->and($expense->receipt)->not->toBeNull()
        ->and($expense->receipt?->items)->toHaveCount(2)
        ->and($expense->receipt?->items[0]->description)->toBe('Harina PAN')
        ->and($expense->receipt?->items[0]->position)->toBe(0)
        ->and($expense->receipt?->items[0]->discount)->toBe('1.00')
        ->and($expense->receipt?->items[0]->line_total)->toBe('9.00')
        ->and($expense->receipt?->items[1]->description)->toBe('Queso')
        ->and($expense->receipt?->items[1]->position)->toBe(1)
        ->and($expense->receipt?->items[1]->quantity)->toBe('0.500')
        ->and($expense->receipt?->items[1]->discount)->toBeNull()
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->allFiles())->toBe([$expense->receipt?->image_key]);
});

it('allows confirming a receipt expense with an empty items list', function (): void {
    Storage::fake('receipts');

    $user = User::factory()->premium()->create();
    $category = Category::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);

    $this->actingAs($user)->post(route('expenses.store'), [
        'client_uuid' => (string) Str::uuid(),
        'amount' => '10.00',
        'currency' => 'USD',
        'category_id' => $category->id,
        'payment_method' => 'cash',
        'spent_on' => '2026-12-14',
        'rate_mode' => 'auto',
        'receipt_image' => UploadedFile::fake()->image('factura.jpg'),
        'receipt_items' => [],
    ])->assertRedirect(route('expenses.record'));

    $receipt = Receipt::query()->with('items')->sole();

    expect($receipt->items)->toHaveCount(0)
        ->and(Storage::disk('receipts')->exists($receipt->image_key))->toBeTrue();
});

it('does not duplicate or replace receipt on double submit and cleans up only the surplus key', function (): void {
    Storage::fake('receipts');

    $user = User::factory()->premium()->create();
    $category = Category::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);
    $uuid = (string) Str::uuid();

    $payload = [
        'client_uuid' => $uuid,
        'amount' => '12.00',
        'currency' => 'USD',
        'category_id' => $category->id,
        'payment_method' => 'card',
        'spent_on' => '2026-12-14',
        'rate_mode' => 'auto',
        'receipt_image' => UploadedFile::fake()->image('first.jpg'),
        'receipt_items' => [
            [
                'description' => 'Original Item',
                'quantity' => '1',
                'unit_price' => '12.00',
                'discount' => null,
                'line_total' => '12.00',
            ],
        ],
    ];

    $this->actingAs($user)->post(route('expenses.store'), $payload)->assertRedirect();

    $originalReceipt = Receipt::query()->with('items')->sole();
    $originalKey = $originalReceipt->image_key;

    $retryPayload = [
        ...$payload,
        'receipt_image' => UploadedFile::fake()->image('retry.jpg'),
        'receipt_items' => [
            [
                'description' => 'Replaced Item Should Not Persist',
                'quantity' => '1',
                'unit_price' => '99.00',
                'discount' => null,
                'line_total' => '99.00',
            ],
        ],
    ];

    $this->actingAs($user)->post(route('expenses.store'), $retryPayload)->assertRedirect();

    $reloaded = Receipt::query()->with('items')->sole();

    expect(Expense::query()->count())->toBe(1)
        ->and(Receipt::query()->count())->toBe(1)
        ->and($reloaded->image_key)->toBe($originalKey)
        ->and($reloaded->items)->toHaveCount(1)
        ->and($reloaded->items[0]->description)->toBe('Original Item')
        ->and(Storage::disk('receipts')->allFiles())->toBe([$originalKey])
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0);
});

it('does not attach a receipt to a pre-existing manual expense with the same client_uuid', function (): void {
    Storage::fake('receipts');

    $user = User::factory()->premium()->create();
    $category = Category::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);
    $uuid = (string) Str::uuid();

    Expense::factory()->for($user)->for($category)->create([
        'client_uuid' => $uuid,
        'amount' => '15.00',
    ]);

    $this->actingAs($user)->post(route('expenses.store'), [
        'client_uuid' => $uuid,
        'amount' => '15.00',
        'currency' => 'USD',
        'category_id' => $category->id,
        'payment_method' => 'cash',
        'spent_on' => '2026-12-14',
        'rate_mode' => 'auto',
        'receipt_image' => UploadedFile::fake()->image('late.jpg'),
        'receipt_items' => [],
    ])->assertRedirect();

    expect(Expense::query()->count())->toBe(1)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->allFiles())->toBeEmpty()
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0);
});

it('rejects receipt items without image, client image_key, per-item category, and unauthorized users', function (): void {
    Storage::fake('receipts');

    $premium = User::factory()->premium()->create();
    $standard = User::factory()->create();
    $category = Category::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);

    $base = [
        'client_uuid' => (string) Str::uuid(),
        'amount' => '10.00',
        'currency' => 'USD',
        'category_id' => $category->id,
        'payment_method' => 'cash',
        'spent_on' => '2026-12-14',
        'rate_mode' => 'auto',
    ];

    // Items without image
    $this->actingAs($premium)->post(route('expenses.store'), [
        ...$base,
        'receipt_items' => [
            ['description' => 'Pan', 'quantity' => '1', 'unit_price' => '10.00', 'line_total' => '10.00'],
        ],
    ])->assertSessionHasErrors('receipt_items');

    // Client-supplied image_key
    $this->actingAs($premium)->post(route('expenses.store'), [
        ...$base,
        'receipt_image' => UploadedFile::fake()->image('factura.jpg'),
        'image_key' => 'receipts/fake.jpg',
    ])->assertSessionHasErrors('image_key');

    // Per-item category
    $this->actingAs($premium)->post(route('expenses.store'), [
        ...$base,
        'receipt_image' => UploadedFile::fake()->image('factura.jpg'),
        'receipt_items' => [
            [
                'description' => 'Pan',
                'quantity' => '1',
                'unit_price' => '10.00',
                'line_total' => '10.00',
                'category_id' => $category->id,
            ],
        ],
    ])->assertSessionHasErrors('receipt_items.0.category_id');

    // Non-premium user forbidden
    $this->actingAs($standard)->post(route('expenses.store'), [
        ...$base,
        'receipt_image' => UploadedFile::fake()->image('factura.jpg'),
    ])->assertForbidden();

    expect(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->allFiles())->toBeEmpty();
});

it('cleans up uploaded image and creates no expense when DB transaction rolls back', function (): void {
    Storage::fake('receipts');

    $user = User::factory()->premium()->create();
    $category = Category::factory()->create();

    $action = resolve(ConfirmReceiptExpenseAction::class);

    $dto = new ConfirmReceiptExpenseData(
        expense: new CreateExpenseData(
            userId: $user->id,
            clientUuid: (string) Str::uuid(),
            amount: '50.00',
            currency: Currency::Ves,
            categoryId: $category->id,
            paymentMethod: PaymentMethod::Cash,
            spentOn: CarbonImmutable::parse('2026-12-14', 'America/Caracas'),
            notes: null,
            rateMode: RateMode::Auto,
            manualRate: null,
        ),
        imageContents: 'jpeg-bytes-to-clean-up',
        items: [new ConfirmedReceiptItemData('Pan', '1', '50.00', null, '50.00')],
    );

    expect(fn (): Expense => $action($dto))
        ->toThrow(RateUnavailableException::class);

    expect(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(ReceiptItem::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->allFiles())->toBeEmpty()
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0);
});

it('returns validation error and leaks no image bytes when R2 upload fails', function (): void {
    Log::spy();
    Queue::fake();

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')->once()->andThrow(new RuntimeException('R2 down'));

    $factory = Mockery::mock(FilesystemFactory::class);
    $factory->shouldReceive('disk')->with('receipts')->andReturn($disk);

    app()->instance(ReceiptImageService::class, new ReceiptImageService($factory));

    $user = User::factory()->premium()->create();
    $category = Category::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);

    $this->actingAs($user)->post(route('expenses.store'), [
        'client_uuid' => (string) Str::uuid(),
        'amount' => '10.00',
        'currency' => 'USD',
        'category_id' => $category->id,
        'payment_method' => 'cash',
        'spent_on' => '2026-12-14',
        'rate_mode' => 'auto',
        'receipt_image' => UploadedFile::fake()->image('secret.jpg'),
    ])->assertSessionHasErrors('receipt_image');

    expect(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(1);

    Queue::assertPushed(DeleteReceiptImageJob::class, 1);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => array_keys($context) === ['pending_deletion_id'] && is_int($context['pending_deletion_id']));
});

it('protects active reservations and already-linked images from deletion jobs while cleaning expired ones', function (): void {
    Storage::fake('receipts');

    $imageService = resolve(ReceiptImageService::class);
    $activeKey = $imageService->store('active-upload-bytes');
    $expiredKey = $imageService->store('abandoned-upload-bytes');
    $linkedKey = $imageService->store('linked-receipt-bytes');

    $activeReservation = PendingReceiptImageDeletion::factory()->create([
        'image_key' => $activeKey,
        'delete_after' => now()->addMinutes(10),
    ]);

    $expiredReservation = PendingReceiptImageDeletion::factory()->create([
        'image_key' => $expiredKey,
        'delete_after' => now()->subMinute(),
    ]);

    $expense = Expense::factory()->create();
    Receipt::factory()->for($expense)->create(['image_key' => $linkedKey]);
    $stalePendingForLinked = PendingReceiptImageDeletion::factory()->create([
        'image_key' => $linkedKey,
        'delete_after' => null,
    ]);

    $deletePending = resolve(DeletePendingReceiptImageAction::class);

    // Active reservation is untouched
    $deletePending($activeReservation->id);
    expect($imageService->exists($activeKey))->toBeTrue()
        ->and(PendingReceiptImageDeletion::query()->whereKey($activeReservation->id)->exists())->toBeTrue();

    // Expired reservation IS cleaned up
    $deletePending($expiredReservation->id);
    expect($imageService->exists($expiredKey))->toBeFalse()
        ->and(PendingReceiptImageDeletion::query()->whereKey($expiredReservation->id)->exists())->toBeFalse();

    // Already-linked receipt image is NEVER deleted, stale pending row is removed
    $deletePending($stalePendingForLinked->id);
    expect($imageService->exists($linkedKey))->toBeTrue()
        ->and(PendingReceiptImageDeletion::query()->whereKey($stalePendingForLinked->id)->exists())->toBeFalse();
});

it('rejects sync requests containing receipt fields without creating an expense while keeping normal sync working', function (): void {
    Storage::fake('receipts');

    $user = User::factory()->premium()->create();
    $category = Category::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);

    $base = [
        'client_uuid' => (string) Str::uuid(),
        'amount' => '10.00',
        'currency' => 'USD',
        'category_id' => $category->id,
        'payment_method' => 'cash',
        'spent_on' => '2026-12-14',
        'rate_mode' => 'auto',
    ];

    $this->actingAs($user)->postJson(route('expenses.sync'), [
        ...$base,
        'receipt_items' => [],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['receipt_items']);

    expect(Expense::query()->count())->toBe(0);

    $this->actingAs($user)->postJson(route('expenses.sync'), $base)
        ->assertCreated();

    expect(Expense::query()->count())->toBe(1)
        ->and(Receipt::query()->count())->toBe(0);
});
