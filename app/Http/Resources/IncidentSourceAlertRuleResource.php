<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IncidentSourceAlertRuleResource extends JsonResource
{
    public const RELATIONS = ['element:id,code', 'incident:id,code'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'element_code' => $this->element->code,
            'incident_code' => $this->incident->code,
            'intensity' => $this->intensity,
            'supervisor_threshold' => $this->supervisor_threshold,
            'supervisor_message' => $this->supervisor_message,
            'manager_threshold' => $this->manager_threshold,
            'manager_message' => $this->manager_message,
            'is_active' => $this->is_active,
            'match_count' => $this->match_count,
        ];
    }
}
