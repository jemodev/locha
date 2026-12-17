<?php

declare(strict_types=1);

namespace App\Services\Receipts;

use App\Exceptions\Receipts\ReceiptImageStorageException;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

final readonly class ReceiptImageService
{
    public const string DISK = 'receipts';

    private const string KEY_PATTERN = '/^receipts\/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.jpg$/';

    public function __construct(
        private FilesystemFactory $filesystem,
    ) {}

    public function generateKey(): string
    {
        return sprintf('receipts/%s.jpg', Str::uuid()->toString());
    }

    public function store(string $contents): string
    {
        $key = $this->generateKey();
        $this->put($key, $contents);

        return $key;
    }

    public function put(string $key, string $contents): void
    {
        $this->assertOpaqueKey($key);

        try {
            $stored = $this->disk()->put($key, $contents, ['visibility' => 'private']);
        } catch (Throwable) {
            throw new ReceiptImageStorageException('Unable to store private receipt image.');
        }

        if (!$stored) {
            throw new ReceiptImageStorageException('Unable to store private receipt image.');
        }
    }

    /**
     * @return resource|null
     */
    public function readStream(string $key): mixed
    {
        $this->assertOpaqueKey($key);

        try {
            $disk = $this->disk();

            if (!$disk->exists($key)) {
                return null;
            }

            $stream = $disk->readStream($key);
        } catch (Throwable) {
            throw new ReceiptImageStorageException('Unable to read private receipt image.');
        }

        return is_resource($stream) ? $stream : null;
    }

    public function exists(string $key): bool
    {
        $this->assertOpaqueKey($key);

        try {
            return $this->disk()->exists($key);
        } catch (Throwable) {
            throw new ReceiptImageStorageException('Unable to check private receipt image existence.');
        }
    }

    public function delete(string $key): void
    {
        $this->assertOpaqueKey($key);

        try {
            $deleted = $this->disk()->delete($key);
        } catch (Throwable) {
            throw new ReceiptImageStorageException('Unable to delete private receipt image.');
        }

        if (!$deleted) {
            throw new ReceiptImageStorageException('Unable to delete private receipt image.');
        }
    }

    private function disk(): Filesystem
    {
        return $this->filesystem->disk(self::DISK);
    }

    private function assertOpaqueKey(string $key): void
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new InvalidArgumentException('Receipt image key must be an opaque server-generated key.');
        }
    }
}
