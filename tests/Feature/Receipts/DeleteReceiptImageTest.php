<?php

declare(strict_types=1);

use App\Actions\Expense\DeleteExpenseAction;
use App\Actions\Receipts\DeletePendingReceiptImageAction;
use App\Actions\User\DeleteAccountAction;
use App\Exceptions\Receipts\ReceiptImageStorageException;
use App\Jobs\Receipts\DeleteReceiptImageJob;
use App\Models\Expense;
use App\Models\PendingReceiptImageDeletion;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Services\Receipts\ReceiptImageService;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Psr\Log\LoggerInterface;

it('deletes the receipt rows and private image when deleting an owned expense', function (): void {
    Storage::fake('receipts');

    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $imageService = resolve(ReceiptImageService::class);
    $ownedKey = $imageService->store('owned-receipt-bytes');
    $otherKey = $imageService->store('other-receipt-bytes');

    $ownedExpense = Expense::factory()->for($user)->create();
    $ownedReceipt = Receipt::factory()->for($ownedExpense)->create(['image_key' => $ownedKey]);
    ReceiptItem::factory()->for($ownedReceipt)->create(['position' => 0]);

    $otherExpense = Expense::factory()->for($otherUser)->create();
    Receipt::factory()->for($otherExpense)->create(['image_key' => $otherKey]);

    $this->actingAs($user)
        ->delete(route('expenses.destroy', $ownedExpense))
        ->assertRedirect();

    expect(Expense::query()->whereKey($ownedExpense->id)->exists())->toBeFalse()
        ->and(Receipt::query()->whereKey($ownedReceipt->id)->exists())->toBeFalse()
        ->and(ReceiptItem::query()->where('receipt_id', $ownedReceipt->id)->exists())->toBeFalse()
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0)
        ->and($imageService->exists($ownedKey))->toBeFalse()
        ->and($imageService->exists($otherKey))->toBeTrue();
});

it('does not dispatch a deletion job when deleting an expense without a receipt', function (): void {
    Queue::fake();

    $user = User::factory()->create();
    $expense = Expense::factory()->for($user)->create();

    $this->actingAs($user)
        ->delete(route('expenses.destroy', $expense))
        ->assertRedirect();

    Queue::assertNothingPushed();
    expect(PendingReceiptImageDeletion::query()->count())->toBe(0);
});

it('deletes all receipt images when a user deletes their account without affecting other users', function (): void {
    Storage::fake('receipts');

    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $imageService = resolve(ReceiptImageService::class);
    $firstKey = $imageService->store('first-receipt');
    $secondKey = $imageService->store('second-receipt');
    $otherKey = $imageService->store('other-user-receipt');

    $firstExpense = Expense::factory()->for($user)->create();
    $firstReceipt = Receipt::factory()->for($firstExpense)->create(['image_key' => $firstKey]);
    ReceiptItem::factory()->for($firstReceipt)->create(['position' => 0]);

    $secondExpense = Expense::factory()->for($user)->create();
    Receipt::factory()->for($secondExpense)->create(['image_key' => $secondKey]);

    // Also an expense without receipt to ensure mixed accounts work cleanly
    Expense::factory()->for($user)->create();

    $otherExpense = Expense::factory()->for($otherUser)->create();
    Receipt::factory()->for($otherExpense)->create(['image_key' => $otherKey]);

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect('/');

    expect(User::query()->whereKey($user->id)->exists())->toBeFalse()
        ->and(Expense::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(Receipt::query()->whereKey($firstReceipt->id)->exists())->toBeFalse()
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0)
        ->and($imageService->exists($firstKey))->toBeFalse()
        ->and($imageService->exists($secondKey))->toBeFalse()
        ->and($imageService->exists($otherKey))->toBeTrue();
});

it('preserves rows and image when another user is denied expense deletion', function (): void {
    Storage::fake('receipts');

    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $imageService = resolve(ReceiptImageService::class);
    $key = $imageService->store('private-bytes');

    $expense = Expense::factory()->for($owner)->create();
    $receipt = Receipt::factory()->for($expense)->create(['image_key' => $key]);

    $this->actingAs($intruder)
        ->delete(route('expenses.destroy', $expense))
        ->assertForbidden();

    expect(Expense::query()->whereKey($expense->id)->exists())->toBeTrue()
        ->and(Receipt::query()->whereKey($receipt->id)->exists())->toBeTrue()
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0)
        ->and($imageService->exists($key))->toBeTrue();
});

it('preserves rows, pending records, and image when an outer database transaction rolls back', function (): void {
    Storage::fake('receipts');
    Queue::fake();

    $user = User::factory()->create();
    $imageService = resolve(ReceiptImageService::class);
    $key = $imageService->store('rollback-bytes');

    $expense = Expense::factory()->for($user)->create();
    $receipt = Receipt::factory()->for($expense)->create(['image_key' => $key]);

    try {
        DB::transaction(function () use ($expense): void {
            resolve(DeleteExpenseAction::class)($expense);

            throw new RuntimeException('Simulated rollback');
        });
    } catch (RuntimeException) {
        // Expected rollback
    }

    Queue::assertNothingPushed();
    expect(Expense::query()->whereKey($expense->id)->exists())->toBeTrue()
        ->and(Receipt::query()->whereKey($receipt->id)->exists())->toBeTrue()
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0)
        ->and($imageService->exists($key))->toBeTrue();
});

it('keeps pending deletion recoverable on R2 failure and refuses completion until object absence is verified', function (): void {
    Log::spy();

    $imageService = resolve(ReceiptImageService::class);
    $key = $imageService->generateKey();
    $pending = PendingReceiptImageDeletion::factory()->create(['image_key' => $key]);

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('delete')->once()->with($key)->andReturn(true);
    $disk->shouldReceive('exists')->once()->with($key)->andReturn(true);

    $factory = Mockery::mock(FilesystemFactory::class);
    $factory->shouldReceive('disk')->with('receipts')->andReturn($disk);

    $action = new DeletePendingReceiptImageAction(
        resolve(Illuminate\Database\DatabaseManager::class),
        new ReceiptImageService($factory),
        resolve(LoggerInterface::class),
    );

    expect(fn () => $action($pending->id))
        ->toThrow(ReceiptImageStorageException::class);

    expect(PendingReceiptImageDeletion::query()->whereKey($pending->id)->exists())->toBeTrue();

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($key): bool {
        $serialized = json_encode($context);

        return is_string($serialized) && !str_contains($serialized, $key);
    });
});

it('handles repeating the deletion job safely without affecting other images', function (): void {
    Storage::fake('receipts');

    $imageService = resolve(ReceiptImageService::class);
    $targetKey = $imageService->store('target-bytes');
    $otherKey = $imageService->store('other-bytes');
    $pending = PendingReceiptImageDeletion::factory()->create(['image_key' => $targetKey]);

    $job = new DeleteReceiptImageJob($pending->id);
    $job->handle(resolve(DeletePendingReceiptImageAction::class));
    $job->handle(resolve(DeletePendingReceiptImageAction::class));

    expect($imageService->exists($targetKey))->toBeFalse()
        ->and($imageService->exists($otherKey))->toBeTrue()
        ->and(PendingReceiptImageDeletion::query()->whereKey($pending->id)->exists())->toBeFalse();
});

it('recovers pending deletions via console command and registers it in the scheduler', function (): void {
    Queue::fake();

    $first = PendingReceiptImageDeletion::factory()->create();
    $second = PendingReceiptImageDeletion::factory()->create();

    $this->artisan('receipts:recover-pending-deletions')
        ->assertSuccessful();

    Queue::assertPushed(DeleteReceiptImageJob::class, 2);
    Queue::assertPushed(DeleteReceiptImageJob::class, fn (DeleteReceiptImageJob $job): bool => $job->pendingDeletionId === $first->id);
    Queue::assertPushed(DeleteReceiptImageJob::class, fn (DeleteReceiptImageJob $job): bool => $job->pendingDeletionId === $second->id);

    $events = collect(resolve(Schedule::class)->events());
    $scheduled = $events->first(
        static fn (Event $event): bool => str_contains((string) $event->command, 'receipts:recover-pending-deletions'),
    );

    expect($scheduled)->not->toBeNull();
});

it('passes only the pending deletion id to the job and cleans up account via DeleteAccountAction', function (): void {
    Queue::fake();

    $user = User::factory()->create();
    $expense = Expense::factory()->for($user)->create();
    $key = resolve(ReceiptImageService::class)->generateKey();
    Receipt::factory()->for($expense)->create(['image_key' => $key]);

    resolve(DeleteAccountAction::class)($user);

    $pending = PendingReceiptImageDeletion::query()->sole();

    Queue::assertPushed(
        DeleteReceiptImageJob::class,
        fn (DeleteReceiptImageJob $job): bool => $job->pendingDeletionId === $pending->id,
    );
});
