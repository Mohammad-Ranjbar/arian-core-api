<?php

namespace App\Repositories;

use App\Filters\MakeCodeFilter;
use App\Filters\ModelIdFilter;
use App\libs\BaseRepository;
use App\Models\IncidentSource;
use App\Models\IncidentSourceSelection;
use App\Models\User;
use App\Models\VehicleIncident;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class IncidentSourceRepository extends BaseRepository
{
    public function __construct(IncidentSource $model)
    {
        $this->model = $model;

    }

    public function getFilters(): array
    {
        // Model IDs and make codes are filtered through their respective relations.
        return array_values(array_diff(parent::getFilters(), [ModelIdFilter::class, MakeCodeFilter::class]));
    }

    public function paginateForResource(int $perPage, array $filters = []): mixed
    {
        $query = $this->makeQuery()->with(IncidentSource::resourceRelations());

        if (isset($filters['elemet_id']) && ! isset($filters['element_id'])) {
            $query->where('element_id', $filters['elemet_id']);
        }

        if (isset($filters['make_code_id'])) {
            $query->whereHas('carModel', fn ($query) => $query->where('make_code_id', $filters['make_code_id']));
        }

        if (isset($filters['model_type']) || isset($filters['model_id'])) {
            $query->whereHas('selections', function ($query) use ($filters) {
                if (isset($filters['model_type'])) {
                    $model = new (IncidentSourceSelection::MODEL_TYPES[$filters['model_type']]);
                    $query->where('model_type', $model->getMorphClass());
                }
                if (isset($filters['model_id'])) {
                    $query->where('model_id', (int) $filters['model_id']);
                }
            });
        }

        return $query->orderByDesc('id')->paginate($perPage)->withQueryString();
    }

    public function loadLatestVehicleIncident(Collection $sources, User $viewer): void
    {
        if ($sources->isEmpty()) {
            return;
        }

        $readableTypes = $viewer->getAllPermissions()->pluck('name')
            ->filter(fn (string $name) => Str::is('vehicles.faults.*.index', $name) && $viewer->can($name))
            ->map(fn (string $name) => Str::between($name, 'vehicles.faults.', '.index'));

        $latestIncident = VehicleIncident::query()
            ->select('vehicle_incidents.id')
            ->join('vehicles', 'vehicles.vin', '=', 'vehicle_incidents.vin')
            ->whereColumn('vehicle_incidents.element_id', 'incident_sources.element_id')
            ->whereColumn('vehicle_incidents.incident_id', 'incident_sources.incident_id')
            ->whereColumn('vehicles.car_model_id', 'incident_sources.car_model_id')
            ->whereIn('vehicle_incidents.type', $readableTypes)
            ->whereNull('vehicles.deleted_at')
            ->unless($viewer->hasRole('super-admin'), fn ($query) => $query
                ->whereIn('vehicles.make_code_id', $viewer->makeCodes()->select('make_codes.id')))
            ->latest('vehicle_incidents.created_at')
            ->orderByDesc('vehicle_incidents.id')
            ->limit(1);

        $incidentIds = IncidentSource::query()
            ->select('incident_sources.id')
            ->addSelect(['vehicle_incident_id' => $latestIncident])
            ->whereKey($sources->modelKeys())
            ->pluck('vehicle_incident_id', 'id');

        $incidents = VehicleIncident::query()
            ->whereKey($incidentIds->filter()->unique()->values()->all())
            ->get()->keyBy('id');

        foreach ($sources as $source) {
            $incident = $incidents->get($incidentIds->get($source->getKey()));
            $source->setRelation('vehicleIncidents', collect($incident ? [$incident] : []));
        }
    }
}
