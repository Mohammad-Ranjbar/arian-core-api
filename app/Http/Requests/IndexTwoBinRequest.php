<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IndexTwoBinRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'production_line_id' => ['sometimes', 'integer', 'min:1'],
            'item_reference_no' => ['sometimes', 'required', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
