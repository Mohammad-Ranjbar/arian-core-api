<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleIncidentDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only([
            'id',
            'vin',
            'vin_type',
            'type',
            'intensity',
            'method',
            'description',
            'element_id',
            'incident_id',
            'incident_category_id',
            'location_type',
            'custom_location_type',
            'custom_location_id',
            'production_type',
            'user_id',
            'production_tracking_id',
            'checked_at',
            'created_at',
            'updated_at',
        ]);
    }
}
