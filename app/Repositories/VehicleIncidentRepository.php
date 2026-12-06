<?php

namespace App\Repositories;

use App\libs\BaseRepository;
use App\Models\Location;
use App\Models\Station;
use App\Models\VehicleIncident;

class VehicleIncidentRepository extends BaseRepository
{
    /**
     * @param VehicleIncident $model
     */
    public function __construct(VehicleIncident $model)
    {
        $this->model = $model;

    }

    public function getReportData($type, $data)
    {
        $dateField = ($data['date_type'] == 'check') ? 'checked_at' : 'created_at';

        $query = VehicleIncident::query();
        if (!empty($data['from'])) {
            $query = $query->where($dateField, '>=', $data['from']);
        }
        if (!empty($data['to'])) {
            $query = $query->where($dateField, '<=', $data['to']);
        }
        if (!empty($data['intensities'])) {
            $query = $query->whereIn('intensity',  $data['intensities']);
        }
        if (!empty($data['method'])) {
            $query = $query->where('method',  $data['method']);
        }
        if (!empty($data['custom_location_id'])) {
            $query = $query->whereIn('custom_location_id',  $data['custom_location_id']);
        }
        if (!empty($data['custom_location_type'])) {
            $location = true;
            if ($data['custom_location_type'] == 'location'){
                $location = Location::class;
            }
            if ($data['custom_location_type'] == 'station'){
                $location = Station::class;
            }
            $query = $query->where('custom_location_type',  $location);
        }
        if (!empty($data['incident_id'])) {
            $query = $query->whereIn('incident_id',  $data['incident_id']);
        }
        if (!empty($data['location_type'])) {
            $query = $query->whereIn('location_type',  $data['location_type']);
        }
        if (!empty($data['incident_category_id'])) {
            $query = $query->where('incident_category_id',  $data['incident_category_id']);
        }
        if (!empty($data['vin_type'])) {
            $query = $query->whereIn('vin_type',(array)$data['vin_type']);
        }
        if (!empty($data['production_type'])) {
            $query = $query->whereIn('production_type',(array)$data['production_type']);
        }
        if (!empty($data['element_id'])) {
            $query = $query->whereIn('element_id',  $data['element_id']);
        }
        if (!empty($data['make_code']) || !empty($data['car_model'])) {
            $query = $query->whereHas('vehicle', function ($query) use ($data) {
                if (!empty($data['make_code'])) {
                    $query->whereIn('make_code_id', $data['make_code']);
                }
                if (!empty($data['car_model'])) {
                    $query->whereIn('car_model_id', $data['car_model']);
                }
            });
        }

        return $query->with(['user', 'incident', 'element', 'customLocation', 'incidentCategory'])
            ->where('type', $type)
            ->get();


    }

}
