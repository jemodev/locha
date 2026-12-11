<?php

declare(strict_types=1);

namespace App\Http\Requests\Expense;

use App\Http\Requests\Concerns\ValidatesAndTransforms;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;

final class IndexExpenseRequest extends FormRequest
{
    use ValidatesAndTransforms;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'month' => ['nullable', 'date_format:Y-m'],
        ];
    }

    public function month(): CarbonImmutable
    {
        $month = $this->validatedString('month');

        if ($month === null) {
            return now()->startOfMonth()->toImmutable();
        }

        return Date::parse($month.'-01')->startOfMonth()->toImmutable();
    }
}
