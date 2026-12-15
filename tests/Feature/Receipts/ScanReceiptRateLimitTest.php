<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\Enums\Currency;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Models\User;
use App\Receipts\ReceiptExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;

beforeEach(function (): void {
    Config::set('locha.receipts.enabled', true);
});

it('returns 429 after reaching the daily scan limit without calling the extractor again', function (): void {
    Config::set('locha.receipts.daily_limit', 2);
    $user = User::factory()->premium()->create();

    $calls = 0;
    app()->instance(ReceiptExtractor::class, new class($calls) implements ReceiptExtractor
    {
        public function __construct(private int &$calls) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            $this->calls++;

            return new ReceiptData(
                total: '100.00',
                currency: Currency::Ves,
                spentOn: null,
                merchant: null,
                category: null,
                paymentMethod: null,
                items: [],
                lowConfidence: false,
            );
        }
    });

    $this->actingAs($user)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('r1.jpg')])
        ->assertSuccessful();

    $this->actingAs($user)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('r2.jpg')])
        ->assertSuccessful();

    $this->actingAs($user)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('r3.jpg')])
        ->assertTooManyRequests()
        ->assertExactJson([
            'message' => 'Llegaste al límite de escaneos de hoy',
        ]);

    expect($calls)->toBe(2);
});

it('counts unreadable receipt scans toward the daily limit', function (): void {
    Config::set('locha.receipts.daily_limit', 2);
    $user = User::factory()->premium()->create();

    $calls = 0;
    app()->instance(ReceiptExtractor::class, new class($calls) implements ReceiptExtractor
    {
        public function __construct(private int &$calls) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            $this->calls++;

            throw new ReceiptUnreadableException('Unreadable');
        }
    });

    $this->actingAs($user)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('bad1.jpg')])
        ->assertUnprocessable();

    $this->actingAs($user)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('bad2.jpg')])
        ->assertUnprocessable();

    $this->actingAs($user)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('bad3.jpg')])
        ->assertTooManyRequests()
        ->assertExactJson([
            'message' => 'Llegaste al límite de escaneos de hoy',
        ]);

    expect($calls)->toBe(2);
});

it('applies the daily scan limit independently per user', function (): void {
    Config::set('locha.receipts.daily_limit', 1);
    $firstUser = User::factory()->premium()->create();
    $secondUser = User::factory()->premium()->create();

    app()->instance(ReceiptExtractor::class, new class implements ReceiptExtractor
    {
        public function extract(ReceiptImageData $image): ReceiptData
        {
            return new ReceiptData(
                total: '25.00',
                currency: Currency::Usd,
                spentOn: null,
                merchant: null,
                category: null,
                paymentMethod: null,
                items: [],
                lowConfidence: false,
            );
        }
    });

    $this->actingAs($firstUser)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('u1-1.jpg')])
        ->assertSuccessful();

    $this->actingAs($firstUser)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('u1-2.jpg')])
        ->assertTooManyRequests();

    $this->actingAs($secondUser)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('u2-1.jpg')])
        ->assertSuccessful();
});

it('does not consume daily quota for unauthorized non-premium attempts', function (): void {
    Config::set('locha.receipts.daily_limit', 1);
    $user = User::factory()->create();

    app()->instance(ReceiptExtractor::class, new class implements ReceiptExtractor
    {
        public function extract(ReceiptImageData $image): ReceiptData
        {
            return new ReceiptData(
                total: '25.00',
                currency: Currency::Usd,
                spentOn: null,
                merchant: null,
                category: null,
                paymentMethod: null,
                items: [],
                lowConfidence: false,
            );
        }
    });

    $this->actingAs($user)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('a1.jpg')])
        ->assertForbidden();

    $this->actingAs($user)
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('a2.jpg')])
        ->assertForbidden();

    $user->forceFill(['premium_ends_at' => now()->addMonth()])->save();

    $this->actingAs($user->refresh())
        ->postJson(route('expenses.receipts.scan'), ['image' => UploadedFile::fake()->image('a3.jpg')])
        ->assertSuccessful();
});
