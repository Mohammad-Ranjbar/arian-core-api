<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class TrackingRequest extends FormRequest
{

    private const MODEL_TYPES = ['salons', 'production_lines', 'stations', 'inventories', 'sale_locations', 'locations'];
    private const TYPES = ['enter', 'exit', 'pbs'];

    public function authorize(): bool
    {
        $type = $this->input('type');

        return in_array($type, self::TYPES, true)
            && $this->user()->can("production-tracking.{$type}");
    }

    public function rules(): array
    {
        $modelType = $this->input('model_type');
        $modelIdRules = ['required'];
        if (in_array($modelType, self::MODEL_TYPES, true)) {
            $modelIdRules[] = Rule::exists($modelType, 'id');
        }

        return [
            'model_type' => ['bail', 'required', Rule::in(self::MODEL_TYPES)],
            'model_id' => $modelIdRules,
            'type' => ['required', Rule::in(self::TYPES)],
            'vin' => 'nullable',
            'user_id' => 'nullable',
            'grade' => 'nullable|in:1,2',
        ];
    }

    /**
     * @return void
     */
    public function prepareForValidation(): void
    {
        $this->merge([
            'vin' => $this->route()->parameter('vehicle')->vin,
            'user_id' => Auth::id()
        ]);
    }
}
