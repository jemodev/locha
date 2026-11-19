<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

trait ValidatesAndTransforms
{
    public function validatedString(string $key, ?string $default = null): ?string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : $default;
    }

    public function validatedInt(string $key, ?int $default = null): ?int
    {
        $value = $this->validated($key);

        if (is_numeric($value)) {
            return (int) $value;
        }

        return $default;
    }

    public function validatedBool(string $key, bool $default = false): bool
    {
        return filter_var($this->validated($key, $default), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<array-key, mixed>  $default
     * @return array<array-key, mixed>
     */
    public function validatedArray(string $key, array $default = []): array
    {
        $value = $this->validated($key);

        return is_array($value) ? $value : $default;
    }
}
