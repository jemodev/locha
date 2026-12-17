<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Receipts\ReceiptExtractor;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Config::set('locha.receipts.enabled', true);
});

it('scans a valid receipt image and returns prefill data without persisting image or expense', function (): void {
    Storage::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'America/Caracas'));

    $user = User::factory()->premium()->create();
    $mercado = Category::factory()->create(['name' => 'Mercado', 'slug' => 'mercado', 'position' => 1]);

    app()->instance(ReceiptExtractor::class, new class implements ReceiptExtractor
    {
        public function extract(ReceiptImageData $image): ReceiptData
        {
            return new ReceiptData(
                total: '12.00',
                currency: Currency::Usd,
                spentOn: CarbonImmutable::parse('2026-12-12', 'America/Caracas'),
                merchant: 'Central Madeirense',
                category: 'Mercado',
                paymentMethod: PaymentMethod::Card,
                items: [
                    new ReceiptItemData('Leche', '2', '5.00', '1.00', '9.00'),
                    new ReceiptItemData('Pan', '1', '3.00', null, '3.00'),
                ],
                lowConfidence: true,
            );
        }
    });

    $response = $this->actingAs($user)->postJson(route('expenses.receipts.scan'), [
        'image' => UploadedFile::fake()->image('factura.jpg', 800, 1200),
    ]);

    $response->assertSuccessful()
        ->assertExactJson([
            'data' => [
                'amount' => '12.00',
                'currency' => 'USD',
                'spent_on' => '2026-12-12',
                'category_id' => $mercado->id,
                'payment_method' => 'card',
                'notes' => 'Central Madeirense — Leche, Pan',
                'items' => [
                    [
                        'description' => 'Leche',
                        'quantity' => '2',
                        'unit_price' => '5.00',
                        'discount' => '1.00',
                        'line_total' => '9.00',
                    ],
                    [
                        'description' => 'Pan',
                        'quantity' => '1',
                        'unit_price' => '3.00',
                        'discount' => null,
                        'line_total' => '3.00',
                    ],
                ],
                'low_confidence' => true,
            ],
        ]);

    expect(Storage::allFiles())->toBeEmpty()
        ->and(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(ReceiptItem::query()->count())->toBe(0);
});

it('rejects invalid or oversized uploads without calling the extractor', function (Closure $makeFile): void {
    Config::set('locha.receipts.max_kilobytes', 100);
    $user = User::factory()->premium()->create();

    $called = false;
    app()->instance(ReceiptExtractor::class, new class($called) implements ReceiptExtractor
    {
        public function __construct(private bool &$called) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            $this->called = true;

            throw new ReceiptUnreadableException('Should not be called.');
        }
    });

    $response = $this->actingAs($user)->postJson(route('expenses.receipts.scan'), [
        'image' => $makeFile(),
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['image']);

    expect($called)->toBeFalse();
})->with([
    'missing file' => [fn (): mixed => null],
    'non-image pdf' => [fn (): UploadedFile => UploadedFile::fake()->create('factura.pdf', 50, 'application/pdf')],
    'unsupported gif' => [fn (): UploadedFile => UploadedFile::fake()->image('factura.gif')],
    'exceeds max kilobytes' => [fn (): UploadedFile => UploadedFile::fake()->image('grande.jpg')->size(200)],
]);

it('returns 422 with a generic message when the receipt cannot be read', function (): void {
    Storage::fake();
    $user = User::factory()->premium()->create();

    app()->instance(ReceiptExtractor::class, new class implements ReceiptExtractor
    {
        public function extract(ReceiptImageData $image): ReceiptData
        {
            throw new ReceiptUnreadableException('Provider internal error should not leak');
        }
    });

    $response = $this->actingAs($user)->postJson(route('expenses.receipts.scan'), [
        'image' => UploadedFile::fake()->image('borrosa.jpg'),
    ]);

    $response->assertUnprocessable()
        ->assertExactJson([
            'message' => 'No pudimos leer la factura. Anótala a mano.',
        ]);

    expect(Storage::allFiles())->toBeEmpty()
        ->and(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(ReceiptItem::query()->count())->toBe(0);
});

it('redirects guests to login', function (): void {
    $response = $this->post(route('expenses.receipts.scan'), [
        'image' => UploadedFile::fake()->image('factura.jpg'),
    ]);

    $response->assertRedirect(route('login'));
});

it('blocks unverified users from scanning receipts', function (): void {
    $user = User::factory()->unverified()->premium()->create();

    $response = $this->actingAs($user)->post(route('expenses.receipts.scan'), [
        'image' => UploadedFile::fake()->image('factura.jpg'),
    ]);

    $response->assertRedirect(route('verification.notice'));
});

it('forbids non-premium or expired users without calling the extractor', function (Closure $makeUser, bool $enabled): void {
    Config::set('locha.receipts.enabled', $enabled);
    $user = $makeUser();

    $called = false;
    app()->instance(ReceiptExtractor::class, new class($called) implements ReceiptExtractor
    {
        public function __construct(private bool &$called) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            $this->called = true;

            throw new ReceiptUnreadableException('Should not be called.');
        }
    });

    $response = $this->actingAs($user)->postJson(route('expenses.receipts.scan'), [
        'image' => UploadedFile::fake()->image('factura.jpg'),
    ]);

    $response->assertForbidden();
    expect($called)->toBeFalse();
})->with([
    'standard user' => [fn (): User => User::factory()->create(), true],
    'expired premium user' => [fn (): User => User::factory()->premium(CarbonImmutable::now()->subMinute())->create(), true],
    'premium user when feature disabled' => [fn (): User => User::factory()->premium()->create(), false],
]);
