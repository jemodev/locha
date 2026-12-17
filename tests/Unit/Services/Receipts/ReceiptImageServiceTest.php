<?php

declare(strict_types=1);

use App\Exceptions\Receipts\ReceiptImageStorageException;
use App\Services\Receipts\ReceiptImageService;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class);

it('stores and streams receipt bytes with distinct opaque server-generated keys', function (): void {
    Storage::fake('receipts');

    $service = resolve(ReceiptImageService::class);
    $firstBytes = "\xFF\xD8\xFFfirst-receipt-jpeg-bytes";
    $secondBytes = "\xFF\xD8\xFFsecond-receipt-jpeg-bytes";

    $firstKey = $service->store($firstBytes);
    $secondKey = $service->store($secondBytes);

    expect($firstKey)->not->toBe($secondKey)
        ->and($firstKey)->toMatch('/^receipts\/[0-9a-f-]{36}\.jpg$/')
        ->and($secondKey)->toMatch('/^receipts\/[0-9a-f-]{36}\.jpg$/')
        ->and($service->exists($firstKey))->toBeTrue()
        ->and($service->exists($secondKey))->toBeTrue();

    $stream = $service->readStream($firstKey);
    expect(is_resource($stream))->toBeTrue();

    $readBytes = stream_get_contents($stream);
    fclose($stream);

    expect($readBytes)->toBe($firstBytes);
});

it('deletes receipt images idempotently and returns null stream when missing', function (): void {
    Storage::fake('receipts');

    $service = resolve(ReceiptImageService::class);
    $key = $service->store('receipt-bytes');

    $service->delete($key);
    $service->delete($key);

    expect($service->exists($key))->toBeFalse()
        ->and($service->readStream($key))->toBeNull();
});

it('rejects non-opaque or user-supplied keys', function (string $invalidKey): void {
    Storage::fake('receipts');

    $service = resolve(ReceiptImageService::class);

    expect(fn () => $service->put($invalidKey, 'bytes'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->readStream($invalidKey))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->delete($invalidKey))->toThrow(InvalidArgumentException::class);
})->with([
    'empty' => [''],
    'traversal' => ['../receipts/secret.jpg'],
    'arbitrary path' => ['users/1/receipt.jpg'],
    'wrong extension' => ['receipts/123e4567-e89b-12d3-a456-426614174000.png'],
    'non uuid' => ['receipts/not-a-uuid.jpg'],
]);

it('propagates write failures as ReceiptImageStorageException without leaking bytes or secrets', function (): void {
    $secretBytes = 'TOP_SECRET_IMAGE_BYTES_12345';
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')
        ->once()
        ->andThrow(new RuntimeException('S3 failure with R2_SECRET_ACCESS_KEY_XYZ and '.$secretBytes));

    $factory = Mockery::mock(FilesystemFactory::class);
    $factory->shouldReceive('disk')
        ->with('receipts')
        ->andReturn($disk);

    $service = new ReceiptImageService($factory);

    try {
        $service->store($secretBytes);
        $this->fail('Expected ReceiptImageStorageException to be thrown.');
    } catch (ReceiptImageStorageException $exception) {
        expect($exception->getMessage())
            ->not->toContain($secretBytes)
            ->not->toContain('R2_SECRET_ACCESS_KEY_XYZ');
    }
});

it('propagates false write return as ReceiptImageStorageException', function (): void {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')
        ->once()
        ->andReturn(false);

    $factory = Mockery::mock(FilesystemFactory::class);
    $factory->shouldReceive('disk')
        ->with('receipts')
        ->andReturn($disk);

    $service = new ReceiptImageService($factory);

    expect(fn (): string => $service->store('receipt-bytes'))
        ->toThrow(ReceiptImageStorageException::class);
});

it('configures the receipts disk as private s3 without public urls', function (): void {
    $diskConfig = Config::get('filesystems.disks.receipts');

    expect($diskConfig)->toBeArray()
        ->and($diskConfig['driver'])->toBe('s3')
        ->and($diskConfig['visibility'])->toBe('private')
        ->and($diskConfig['throw'])->toBeTrue()
        ->and($diskConfig)->not->toHaveKey('url');
});
