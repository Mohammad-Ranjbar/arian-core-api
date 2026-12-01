<?php

namespace App\Http\Requests;

use App\Models\Element;
use App\Models\Incident;
use App\Models\IncidentSourceAlertRule;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IncidentSourceAlertRuleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'element_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists(Element::class, 'id')->whereNull('deleted_at')],
            'incident_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists(Incident::class, 'id')->whereNull('deleted_at')],
            'intensity' => ['required', Rule::in(IncidentSourceAlertRule::INTENSITIES)],
            'supervisor_threshold' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'manager_threshold' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'supervisor_message' => ['required', 'string', 'max:500'],
            'manager_message' => ['required', 'string', 'max:500'],
            'supervisor_ids' => ['sometimes', 'array'],
            'manager_ids' => ['sometimes', 'array'],
            'supervisor_ids.*' => ['bail', 'required', 'integer', 'min:1', 'distinct', Rule::exists(User::class, 'id')->whereNull('deleted_at')],
            'manager_ids.*' => ['bail', 'required', 'integer', 'min:1', 'distinct', Rule::exists(User::class, 'id')->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'element_id.exists' => 'قطعه‌ای با این شناسه پیدا نشد.',
            'incident_id.exists' => 'ایرادی با این شناسه پیدا نشد.',
            'supervisor_ids.*.exists' => 'حساب کاربری سرپرست پیدا نشد.',
            'manager_ids.*.exists' => 'حساب کاربری مدیر پیدا نشد.',
        ];
    }

    public function attributes(): array
    {
        return [
            'element_id' => 'شناسه قطعه',
            'incident_id' => 'شناسه ایراد',
            'intensity' => 'سطح ایراد',
            'supervisor_threshold' => 'آستانه سرپرست',
            'manager_threshold' => 'آستانه مدیر',
            'supervisor_message' => 'پیام سرپرست',
            'manager_message' => 'پیام مدیر',
            'supervisor_ids' => 'شناسه‌های سرپرستان',
            'manager_ids' => 'شناسه‌های مدیران',
        ];
    }
}
