<?php

namespace App\libs;

use App\Filters\ActionFilter;
use App\Filters\AllShortageDoneFilter;
use App\Filters\BatchFilter;
use App\Filters\BillOfLadingContainerCodeFilter;
use App\Filters\BillOfLadingDriverMobileFilter;
use App\Filters\BillOfLadingDriverNationalCodeFilter;
use App\Filters\BlockByFilter;
use App\Filters\BlockItemMakeCodeIdFilter;
use App\Filters\BlockReasonIdFilter;
use App\Filters\BolTypeFilter;
use App\Filters\CabinNoFilter;
use App\Filters\CarFilter;
use App\Filters\CarModelIdFilter;
use App\Filters\CarModelIdsFilter;
use App\Filters\CodeFilter;
use App\Filters\CreatedAtFilter;
use App\Filters\CreatedAtFromFilter;
use App\Filters\CreatedAtToFilter;
use App\Filters\DriverIdFilter;
use App\Filters\ElementIdFilter;
use App\Filters\EmailFilter;
use App\Filters\EngineBarcodeFilter;
use App\Filters\EngineNoFilter;
use App\Filters\ExitTypesFilter;
use App\Filters\IdFilter;
use App\Filters\IncidentIdFilter;
use App\Filters\IntensityFilter;
use App\Filters\IsActiveFilter;
use App\Filters\MakeCodeFilter;
use App\Filters\MakeCodesFilter;
use App\Filters\MethodFilter;
use App\Filters\MobileFilter;
use App\Filters\ModelIdFilter;
use App\Filters\NameFilter;
use App\Filters\NationalCodeFilter;
use App\Filters\OwnerFilter;
use App\Filters\PalletTypeIdFilter;
use App\Filters\PhoneFilter;
use App\Filters\ProductionLineIdFilter;
use App\Filters\ProductionOrderNumberFilter;
use App\Filters\ProductionTestIdFilter;
use App\Filters\QcCarModelFilter;
use App\Filters\QcMakeCodeFilter;
use App\Filters\QtyFilter;
use App\Filters\ReferenceFilter;
use App\Filters\RolesFilter;
use App\Filters\SalonIdFilter;
use App\Filters\SearchQByFilter;
use App\Filters\SectionFilter;
use App\Filters\ShipmentNumberFilter;
use App\Filters\StationProductionLineIdFilter;
use App\Filters\SynchronousNumberFilter;
use App\Filters\SynchronousProductionLineIdFilter;
use App\Filters\SynchronousTitleFilter;
use App\Filters\TestCarModelIdsFilter;
use App\Filters\TitleFilter;
use App\Filters\TrackingFilter;
use App\Filters\TransitCompanyIdFilter;
use App\Filters\TypeFilter;
use App\Filters\UnblockByFilter;
use App\Filters\UnblockedAtFilter;
use App\Filters\UnblockedAtFromFilter;
use App\Filters\UnblockedAtToFilter;
use App\Filters\UserAccessToResourceFilter;
use App\Filters\UserIdFilter;
use App\Filters\VehicleCarModelFilter;
use App\Filters\VinBillOfLadingFilter;
use App\Filters\VinFilter;
use App\Filters\WorkGroupCenterIdFilter;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Pipeline;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;


abstract class BaseRepository
{

    /**
     * @var Model
     */
    public Model $model;
    /**
     * @var array|string[]
     */
    public array $filters = [
        ShipmentNumberFilter::class,
        ReferenceFilter::class,
        CabinNoFilter::class,
        EngineNoFilter::class,
        VehicleCarModelFilter::class,
        BillOfLadingContainerCodeFilter::class,
        VinBillOfLadingFilter::class,
        ProductionOrderNumberFilter::class,
        BatchFilter::class,
        QcMakeCodeFilter::class,
        ModelIdFilter::class,
        QcCarModelFilter::class,
        IntensityFilter::class,
        MethodFilter::class,
        EngineBarcodeFilter::class,
        UserAccessToResourceFilter::class,
        SearchQByFilter::class,
        BlockItemMakeCodeIdFilter::class,
        BlockByFilter::class,
        BlockReasonIdFilter::class,
        CreatedAtFilter::class,
        UnblockByFilter::class,
        UnblockedAtFilter::class,
        EmailFilter::class,
        NameFilter::class,
        TitleFilter::class,
        CreatedAtFromFilter::class,
        CreatedAtToFilter::class,
        IdFilter::class,
        IsActiveFilter::class,
        SalonIdFilter::class,
        ProductionLineIdFilter::class,
        WorkGroupCenterIdFilter::class,
        VinFilter::class,
        TypeFilter::class,
        CarModelIdFilter::class,
        ElementIdFilter::class,
        IncidentIdFilter::class,
        RolesFilter::class,
        MakeCodesFilter::class,
        MakeCodeFilter::class,
        NationalCodeFilter::class,
        MobileFilter::class,
        UnblockedAtFromFilter::class,
        UnblockedAtToFilter::class,
        BillOfLadingDriverMobileFilter::class,
        BillOfLadingDriverNationalCodeFilter::class,
        CodeFilter::class,
        StationProductionLineIdFilter::class,
        DriverIdFilter::class,
        TransitCompanyIdFilter::class,
        CarFilter::class,
        PhoneFilter::class,
        SynchronousNumberFilter::class,
        SynchronousTitleFilter::class,
        SynchronousProductionLineIdFilter::class,
        CarModelIdsFilter::class,
        SectionFilter::class,
        TrackingFilter::class,
        AllShortageDoneFilter::class,
        OwnerFilter::class,
        PalletTypeIdFilter::class,
        ProductionTestIdFilter::class,
        UserIdFilter::class,
        TestCarModelIdsFilter::class,
        BolTypeFilter::class,
        QtyFilter::class,
        ExitTypesFilter::class,
        ActionFilter::class
    ];
    public array $searchTerms = [
        'title'
    ];
    /**
     * @var array|array[]
     */
    protected array $rules = ['create' => [], 'update' => [],];

    /**
     * @return array
     */
    public function getCreateRules(): array
    {
        return $this->rules['create'];
    }

    /**
     * @return array
     */
    public function getUpdateRules(): array
    {
        return $this->rules['update'];
    }

    /**
     * @param $id
     * @return bool
     */
    public function destroy($id): bool
    {
        return $this->model->newQuery()->findOrFail($id)->delete();
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function getOptions(): array
    {
        return $this->get('id', 'asc', request()->get('limit'))->map(function ($item) {
            return ['id' => $item->id, 'title' => $item->title,];
        })->all();
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function get(string $orderBy = 'id', string $sort = 'asc', $limit = 0): mixed
    {
        $q = $this->makeQuery()->orderBy($orderBy, $sort);
        if ($limit) {
            $q = $q->limit($limit);
        }
        return $q->get();
    }


    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function makeQuery(): mixed
    {
        $data = $this->model;

        if (request()->has('q') && request()->get('q') !== null) {
            request()->merge(['searchTerms' => $this->searchTerms]);

        }

        if (request()->has('access_user') === true and $data->isRelation('users') and $data->getTable() != 'permissions') {
            request()->merge(['filterAccessUser' => Auth::id()]);
        }

        return Pipeline::send($data)->through($this->getFilters())->thenReturn();
    }

    public function getFilters(): array
    {
        return $this->filters;
    }

    public function make($data, string $parameter = 'reference')
    {
        try {
            return $this->model->query()->firstOrCreate([$parameter => $data[$parameter]], $data);
        } catch (Exception $exception) {
             logger()->error($exception->getMessage());
        }
    }


    /**
     * @param $value
     * @param string $parameter
     * @return Model|Builder
     */
    public function findBy($value, string $parameter = 'reference'): Model|Builder
    {
        return $this->model->newQuery()->where($parameter, $value)->firstOrFail();
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function where($key, $value)
    {
        return $this->makeQuery()->where($key, $value);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function paginate($perPage, string $orderBy = 'id', string $orderType = 'desc'): mixed
    {
        return $this->makeQuery()->orderBy($orderBy, $orderType)->paginate($perPage);
    }


    public function upsert(array $input)
    {
        $record = $this->findWhere($input);
        if (!$record) {
            return $this->store($input);
        }
        return $record->update($input);
    }

    /**
     * @param array $where
     * @return Model|Builder|null
     */
    public function findWhere(array $where): null|Model|Builder
    {
        return $this->model->newQuery()->where($where)->first();
    }


    public function store($data)
    {

        return $this->model->query()->create($data);

    }

    /**
     * @param $id
     * @param $data
     * @return mixed
     */
    public function update($id, $data): mixed
    {
        $model = $this->show($id);
        $model->update($data);
        return $model;
    }

    /**
     * @param $id
     * @return mixed
     */
    public function show($id): mixed
    {
        return $this->model->newQuery()->findOrFail($id);
    }

    /**
     * @return array
     */
    public function getHeadings(): array
    {
        return $this->model->getHeadings() ?? [];
    }
}
