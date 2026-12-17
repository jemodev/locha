<?php

declare(strict_types=1);

use App\Actions\Receipts\DeletePendingReceiptImageAction;
use App\Exceptions\Receipts\ReceiptImageStorageException;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\PendingReceiptImageDeletion;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Receipts\ReceiptExtractor;
use App\Services\Receipts\ReceiptImageService;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Config::set('locha.receipts.enabled', true);
    Http::fake();
    Storage::fake('receipts');
});

it('leaves no expense, receipt, item, reservation, file, or logged bytes when scan fails', function (): void {
    Log::spy();

    $alice = User::factory()->premium()->create();
    $secretMarker = 'PRIVATE_JPEG_SENTINEL_BYTES';
    $jpegWithMarker = file_get_contents(base_path('tests/Fixtures/receipt.jpg')).$secretMarker;
    $encodedMarker = base64_encode($jpegWithMarker);
    $fakeImage = UploadedFile::fake()->createWithContent('ticket.jpg', $jpegWithMarker);

    app()->instance(ReceiptExtractor::class, new readonly class($secretMarker) implements ReceiptExtractor
    {
        public function __construct(private string $marker) {}

        public function extract(App\DataTransferObjects\Receipts\ReceiptImageData $image): App\DataTransferObjects\Receipts\ReceiptData
        {
            throw new ReceiptUnreadableException('Failed reading '.$this->marker);
        }
    });

    $this->actingAs($alice)
        ->postJson(route('expenses.receipts.scan'), ['image' => $fakeImage])
        ->assertUnprocessable();

    expect(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(ReceiptItem::query()->count())->toBe(0)
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->allFiles())->toBeEmpty();

    foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical'] as $level) {
        Log::shouldNotHaveReceived($level, static function (mixed ...$args) use ($secretMarker, $encodedMarker): bool {
            $serialized = (string) json_encode($args, JSON_INVALID_UTF8_SUBSTITUTE);

            return str_contains($serialized, $secretMarker) || str_contains($serialized, $encodedMarker);
        });
    }
});

it('enforces private ownership across confirm, view, image, edit, and delete while keeping other users and historical expenses intact', function (): void {
    $alice = User::factory()->premium()->create();
    $bob = User::factory()->premium()->create();
    $category = Category::factory()->create(['name' => 'Mercado', 'slug' => 'mercado']);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);

    // Historical expense without receipt for Alice
    $aliceHistorical = Expense::factory()->for($alice)->for($category)->create([
        'amount' => '25.00',
        'currency' => 'USD',
        'spent_on' => '2026-12-10',
        'notes' => 'Histórico sin factura',
    ]);

    // Bob's receipt expense
    $bobKey = resolve(ReceiptImageService::class)->store("\xFF\xD8\xFFbob-private-photo");
    $bobExpense = Expense::factory()->for($bob)->for($category)->create(['spent_on' => '2026-12-14']);
    $bobReceipt = Receipt::factory()->for($bobExpense)->create(['image_key' => $bobKey]);
    ReceiptItem::factory()->for($bobReceipt)->create(['position' => 0, 'description' => 'Producto de Bob']);

    // Alice confirms a receipt expense through real POST /expenses
    $this->actingAs($alice)->post(route('expenses.store'), [
        'client_uuid' => (string) Str::uuid(),
        'amount' => '12.00',
        'currency' => 'USD',
        'category_id' => $category->id,
        'payment_method' => 'card',
        'spent_on' => '2026-12-14',
        'notes' => 'Compra de Alice',
        'rate_mode' => 'auto',
        'receipt_image' => UploadedFile::fake()->image('alice.jpg', 400, 600),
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
                'quantity' => '1',
                'unit_price' => '3.00',
                'discount' => null,
                'line_total' => '3.00',
            ],
        ],
    ])->assertRedirect(route('expenses.record'));

    $aliceExpense = Expense::query()
        ->where('user_id', $alice->id)
        ->whereHas('receipt')
        ->with('receipt.items')
        ->sole();

    $aliceKey = (string) $aliceExpense->receipt?->image_key;
    expect(Storage::disk('receipts')->exists($aliceKey))->toBeTrue();

    // Owner accesses edit (no image_key leaked) and image stream
    $editResponse = $this->actingAs($alice)->get(route('expenses.edit', $aliceExpense));
    $editResponse->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('expense.data.receipt.id', $aliceExpense->receipt?->id)
            ->missing('expense.data.receipt.image_key')
            ->has('expense.data.receipt.items', 2),
        );
    expect((string) $editResponse->getContent())->not->toContain($aliceKey);

    $imageResponse = $this->actingAs($alice)->get(route('expenses.receipt.image', $aliceExpense));
    $imageResponse->assertOk();
    expect((string) $imageResponse->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and($imageResponse->streamedContent())->not->toBeEmpty();

    // Owner edits items
    $this->actingAs($alice)->put(route('expenses.receipt.items.update', $aliceExpense), [
        'items' => [
            [
                'description' => 'Harina PAN corregida',
                'quantity' => '2',
                'unit_price' => '5.00',
                'discount' => '1.00',
                'line_total' => '9.00',
            ],
        ],
    ])->assertRedirect(route('expenses.edit', $aliceExpense));

    // Bob knowing Alice's exact expense ID is blocked everywhere
    $this->actingAs($bob)->get(route('expenses.edit', $aliceExpense))->assertForbidden();
    $this->actingAs($bob)->get(route('expenses.receipt.image', $aliceExpense))->assertForbidden();
    $this->actingAs($bob)->put(route('expenses.receipt.items.update', $aliceExpense), ['items' => []])->assertForbidden();
    $this->actingAs($bob)->delete(route('expenses.destroy', $aliceExpense))->assertForbidden();

    // Anonymous request cannot view image
    Auth::logout();
    $this->get(route('expenses.receipt.image', $aliceExpense))->assertRedirect(route('login'));

    // Alice's item edit is still intact after intruder attempts
    expect($aliceExpense->receipt?->fresh()?->items->pluck('description')->all())->toBe(['Harina PAN corregida']);

    // Alice deletes her receipt expense -> rows and R2 object disappear; Bob's data and Alice's historical expense stay intact
    $this->actingAs($alice)->delete(route('expenses.destroy', $aliceExpense))->assertRedirect();

    expect(Expense::query()->whereKey($aliceExpense->id)->exists())->toBeFalse()
        ->and(Receipt::query()->where('expense_id', $aliceExpense->id)->exists())->toBeFalse()
        ->and(ReceiptItem::query()->where('receipt_id', $aliceExpense->receipt?->id)->exists())->toBeFalse()
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->exists($aliceKey))->toBeFalse()
        ->and(Storage::disk('receipts')->exists($bobKey))->toBeTrue()
        ->and($bobReceipt->fresh()?->items->pluck('description')->all())->toBe(['Producto de Bob']);

    // Historical expense without receipt remains viewable and editable
    $this->actingAs($alice)->get(route('expenses.edit', $aliceHistorical))->assertOk();
    $this->actingAs($alice)->put(route('expenses.update', $aliceHistorical), [
        'amount' => '26.00',
        'currency' => 'USD',
        'category_id' => $category->id,
        'payment_method' => 'cash',
        'spent_on' => '2026-12-10',
        'notes' => 'Histórico editado',
        'rate_mode' => 'manual',
        'exchange_rate' => '36.5000',
    ])->assertRedirect();

    expect($aliceHistorical->fresh()?->amount)->toBe('26.00');
});

it('recovers from temporary R2 outage and cleans up all receipts on account deletion without touching another account', function (): void {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $imageService = resolve(ReceiptImageService::class);
    $tempFailKey = $imageService->store("\xFF\xD8\xFFtemp-fail-photo");
    $accountKey = $imageService->store("\xFF\xD8\xFFalice-account-photo");
    $bobKey = $imageService->store("\xFF\xD8\xFFbob-safe-photo");

    $expenseToFailOnce = Expense::factory()->for($alice)->create();
    Receipt::factory()->for($expenseToFailOnce)->create(['image_key' => $tempFailKey]);

    $secondAliceExpense = Expense::factory()->for($alice)->create();
    Receipt::factory()->for($secondAliceExpense)->create(['image_key' => $accountKey]);

    $bobExpense = Expense::factory()->for($bob)->create();
    Receipt::factory()->for($bobExpense)->create(['image_key' => $bobKey]);

    // Simulate temporary R2 outage on deletion
    $failingDisk = Mockery::mock(Filesystem::class);
    $failingDisk->shouldReceive('delete')->once()->with($tempFailKey)->andThrow(new RuntimeException('Temporary R2 outage'));
    $failingFactory = Mockery::mock(FilesystemFactory::class);
    $failingFactory->shouldReceive('disk')->with('receipts')->andReturn($failingDisk);

    $pending = PendingReceiptImageDeletion::factory()->create(['image_key' => $tempFailKey]);
    $expenseToFailOnce->delete();

    $failingAction = new DeletePendingReceiptImageAction(
        resolve(Illuminate\Database\DatabaseManager::class),
        new ReceiptImageService($failingFactory),
        resolve(Psr\Log\LoggerInterface::class),
    );

    expect(fn () => $failingAction($pending->id))->toThrow(ReceiptImageStorageException::class);
    expect(PendingReceiptImageDeletion::query()->whereKey($pending->id)->exists())->toBeTrue()
        ->and(Storage::disk('receipts')->exists($tempFailKey))->toBeTrue();

    // R2 recovers -> recovery command dispatches and executes job synchronously (sync queue driver in tests)
    $this->artisan('receipts:recover-pending-deletions')->assertSuccessful();

    expect(PendingReceiptImageDeletion::query()->whereKey($pending->id)->exists())->toBeFalse()
        ->and(Storage::disk('receipts')->exists($tempFailKey))->toBeFalse();

    // Alice deletes her account -> remaining receipt image disappears, Bob's stays intact
    $this->actingAs($alice)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect('/');

    expect(User::query()->whereKey($alice->id)->exists())->toBeFalse()
        ->and(Expense::query()->where('user_id', $alice->id)->exists())->toBeFalse()
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->exists($accountKey))->toBeFalse()
        ->and(User::query()->whereKey($bob->id)->exists())->toBeTrue()
        ->and(Expense::query()->whereKey($bobExpense->id)->exists())->toBeTrue()
        ->and(Storage::disk('receipts')->exists($bobKey))->toBeTrue();
});
