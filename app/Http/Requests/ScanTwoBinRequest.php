<?php

namespace App\Http\Requests;

use App\Models\ProductionLine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScanTwoBinRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'item_reference_no' => ['required', 'string', 'max:255'],
            'production_line_id' => ['required', 'integer', Rule::exists(ProductionLine::class, 'id')->withoutTrashed()],
        ];
    }
}
