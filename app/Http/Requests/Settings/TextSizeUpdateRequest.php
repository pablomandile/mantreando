<?php

namespace App\Http\Requests\Settings;

use App\Enums\TextSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TextSizeUpdateRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'text_size' => ['required', Rule::enum(TextSize::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'text_size' => __('tamaño de letra'),
        ];
    }

    public function textSize(): TextSize
    {
        return TextSize::from($this->string('text_size')->toString());
    }
}
