<?php

declare(strict_types=1);

namespace App\Http\Resources\Rates;

use App\DataTransferObjects\Rates\RateQuoteData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RateQuoteData
 */
final class RateQuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'rate' => $this->rate,
            'source' => $this->source->value,
            'date' => $this->date->toDateString(),
        ];
    }
}
