<?php

declare(strict_types=1);

namespace App\Http\Requests\Receipts;

use App\DataTransferObjects\Receipts\ScanReceiptData;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Http\Requests\Concerns\ValidatesAndTransforms;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use LogicException;

final class ScanReceiptRequest extends FormRequest
{
    use ValidatesAndTransforms;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxKilobytes = (int) config('locha.receipts.max_kilobytes');

        return [
            'image' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:'.$maxKilobytes],
        ];
    }

    public function toDto(): ScanReceiptData
    {
        $file = $this->file('image');

        if (!$file instanceof UploadedFile) {
            throw new LogicException('Validated receipt image is missing.');
        }

        $contents = $file->get();

        if ($contents === false) {
            throw new ReceiptUnreadableException('Receipt image could not be read.');
        }

        return new ScanReceiptData(
            contents: $contents,
            mimeType: $file->getMimeType() ?? 'image/jpeg',
        );
    }
}
