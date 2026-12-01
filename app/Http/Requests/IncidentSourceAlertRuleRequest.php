<?php

namespace App\Http\Requests;

use App\Models\Element;
use App\Models\Incident;
use App\Models\IncidentSourceAlertRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IncidentSourceAlertRuleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'element_code' => ['required', 'string', 'max:255'],
            'incident_code' => ['required', 'string', 'max:255'],
            'intensity' => ['required', Rule::in(IncidentSourceAlertRule::INTENSITIES)],
            'supervisor_threshold' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'manager_threshold' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'supervisor_message' => ['required', 'string', 'max:500'],
            'manager_message' => ['required', 'string', 'max:500'],
        ];
    }

    public function ruleData(): array
    {
        $data = $this->safe()->except(['element_code', 'incident_code']);
        $data['element_id'] = Element::query()->where('code', $this->validated('element_code'))->value('id');
        $data['incident_id'] = Incident::query()->where('code', $this->validated('incident_code'))->value('id');
        $errors = [];
        if ($data['element_id'] === null) {
            $errors['element_code'] = 'قطعه‌ای با این کد پیدا نشد.';
        }
        if ($data['incident_id'] === null) {
            $errors['incident_code'] = 'ایرادی با این کد پیدا نشد.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    public function attributes(): array
    {
        return [
            'element_code' => 'کد قطعه',
            'incident_code' => 'کد ایراد',
            'intensity' => 'سطح ایراد',
            'supervisor_threshold' => 'آستانه سرپرست',
            'manager_threshold' => 'آستانه مدیر',
            'supervisor_message' => 'پیام سرپرست',
            'manager_message' => 'پیام مدیر',
        ];
    }
}
