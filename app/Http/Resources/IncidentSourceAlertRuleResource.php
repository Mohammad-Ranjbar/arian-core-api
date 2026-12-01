<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IncidentSourceAlertRuleResource extends JsonResource
{
    public const RELATIONS = ['element:id,title,code', 'incident:id,title,code', 'supervisors:id,name', 'managers:id,name'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'element_id' => (int) $this->element_id,
            'element_code' => $this->element->code,
            'element' => $this->element->only(['id', 'title', 'code']),
            'incident_id' => (int) $this->incident_id,
            'incident_code' => $this->incident->code,
            'incident' => $this->incident->only(['id', 'title', 'code']),
            'intensity' => $this->intensity,
            'supervisor_threshold' => $this->supervisor_threshold,
            'supervisor_message' => $this->supervisor_message,
            'supervisors' => $this->supervisors->map->only(['id', 'name']),
            'manager_threshold' => $this->manager_threshold,
            'manager_message' => $this->manager_message,
            'managers' => $this->managers->map->only(['id', 'name']),
            'is_active' => $this->is_active,
            'match_count' => $this->match_count,
        ];
    }
}
