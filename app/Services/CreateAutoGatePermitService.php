<?php

namespace App\Services;

use App\Exceptions\GroupPermitErpException;
use App\Models\BillOfLading;
use App\Models\GatePermit;
use App\Models\Location;
use App\Models\RestErpJob;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Erp\RestApi\ExitPrintsService;
use App\Services\Erp\RestApi\ExitRequestsService;
use App\Services\Erp\RestApi\GroupExitsService;
use App\Services\Erp\RestApi\GroupReturnsService;
use App\Services\Erp\RestApi\ReturnRequestsService;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class CreateAutoGatePermitService
{
    public function __construct(
        private ExitRequestsService $exitRequests,
        private ReturnRequestsService $returnRequests,
        private GroupExitsService $groupExits,
        private GroupReturnsService $groupReturns,
        private ExitPrintsService $exitPrints,
    ) {}

    /**
     * @param  string|string[]  $items  VIN or VINs to create permits for.
     *
     * @throws Throwable
     */
    public function create(BillOfLading $billOfLading, string|array $items, $itemType, bool $batch = false): void
    {
        $batch = is_array($items) && $batch;
        $items = is_array($items) ? array_values(array_unique($items)) : [$items];
        $type = $this->permitType($billOfLading);
        if ($type === null || $items === []) {
            return;
        }
        $actorId = Auth::id() ?? $billOfLading->getAttribute('user_id');
        if ($batch) {
            // The caller owns the bill transaction. ERP already saves successful permits atomically.
            $this->sendGroupRequest($billOfLading, $items, $type, (string) $itemType, $actorId);

            return;
        }

        $returnResults = [];
        if ($type === 'enter') {
            $destination = (string) Location::query()->findOrFail($billOfLading->location_destination_id)->code;
            foreach ($items as $vin) {
                if (GatePermit::query()->where('model_type', Vehicle::class)->where('model_id', $vin)->exists()) {
                    continue;
                }
                $result = $this->returnRequests->sendOrRetry($vin, $destination, (string) $itemType, $actorId);
                $this->jobId($result);
                $returnResults[$vin] = $result;
            }
        }

        DB::transaction(function () use ($billOfLading, $items, $itemType, $type, $actorId, $returnResults) {
            foreach ($items as $vin) {
                if (GatePermit::query()->where('model_type', Vehicle::class)->where('model_id', $vin)->exists()) {
                    continue;
                }

                $permit = $this->createPermit($billOfLading, $vin, $type, $itemType, $actorId);
                $this->queueSingle($billOfLading, $permit, $itemType, $actorId, $returnResults[$vin] ?? null);
            }
        });
    }

    private function permitType(BillOfLading $billOfLading): ?string
    {
        if ($this->hasAutoPermit($billOfLading->getAttribute('location_source_id'), 'autoExitPermit')) {
            return 'exit';
        }

        if ($this->hasAutoPermit($billOfLading->getAttribute('location_destination_id'), 'autoEnterPermit')) {
            return 'enter';
        }

        return null;
    }

    private function hasAutoPermit($locationId, string $attribute): bool
    {
        return Location::query()->whereKey($locationId)->whereHas('attributes', fn ($query) => $query
            ->where('attribute', $attribute)
            ->whereJsonContains('location_attributes.value', true))->exists();
    }

    private function queueSingle(BillOfLading $billOfLading, GatePermit $permit, $itemType, int $actorId, ?array $returnResult): void
    {
        $destination = (string) $permit->getAttribute('location')->code;
        $result = $permit->type === 'exit'
            ? $this->exitRequests->send($permit->model_id, 2, $destination, (string) $itemType, model: $permit, userId: $actorId)->parallel()
            : $returnResult;

        $jobId = $this->jobId($result);
        $this->recordRequest($billOfLading, $permit->type, $jobId, $actorId);
    }

    private function sendGroupRequest(BillOfLading $bill, array $items, string $type, string $itemType, int $actorId): void
    {
        $vins = $this->withoutPermits($items);
        if ($vins === []) {
            return;
        }
        foreach ($vins as $vin) {
            if (str_contains($vin, ',')) {
                throw new Exception('شماره شاسی برای درخواست گروهی نباید شامل ویرگول باشد.');
            }
        }

        $destination = (string) $bill->locationDestination->code;
        $vinArray = implode(',', $vins);
        $result = $type === 'exit'
            ? $this->groupExits->send($vinArray, 2, $destination, count($vins), $itemType, model: $bill, userId: $actorId)->sync()
            : $this->groupReturns->send($vinArray, $destination, count($vins), $itemType, model: $bill, userId: $actorId)->sync();

        if (($result['success'] ?? false) !== true || ! isset($result['rest_erp_job_id'])) {
            throw new GroupPermitErpException(
                $type === 'exit' ? 'GroupExits' : 'GroupReturns',
                (string) $bill->code,
                $result['error'] ?? ['code' => 'ERP_INVALID_RESPONSE', 'message' => 'پاسخ درخواست گروهی بیزینس سنترال معتبر نیست.'],
                ($result['http_status'] ?? 0) >= 400 ? $result['http_status'] : 502,
                isset($result['request_id']) ? RestErpJob::query()->where('uuid', $result['request_id'])->first() : null,
            );
        }
        $this->recordRequest($bill, $type, $result['rest_erp_job_id'], $actorId);
    }

    /** Called inside the transaction that records the successful ERP response. */
    public function completeGroupRequest(RestErpJob $job): void
    {
        if ($job->status !== 'success' || $job->model_type !== (new BillOfLading)->getMorphClass()) {
            return;
        }

        $type = match ($job->endpoint) {
            'GroupExits' => 'exit',
            'GroupReturns' => 'enter',
        };
        $bill = BillOfLading::query()->findOrFail($job->model_id);
        $vins = explode(',', $job->parameters['VINArray']);
        $itemType = $job->parameters[$type === 'enter' ? 'ItemTypeP' : 'ItemType'];

        // Another batch may have issued a permit while awaiting the ERP response.
        Vehicle::query()->whereIn('vin', $vins)->orderBy('vin')->lockForUpdate()->pluck('vin');
        $returnPermitIds = [];
        foreach ($this->withoutPermits($vins, lock: true) as $vin) {
            $permit = $this->createPermit($bill, $vin, $type, $itemType, $job->user_id);
            if ($type === 'enter') {
                $returnPermitIds[] = $permit->getKey();

                continue;
            }

            $this->jobId($this->exitPrints->send(
                $vin, $itemType, model: $permit, userId: $job->user_id, dependsOnId: $job->id
            )->parallel());
        }

        // Returns have no print jobs linking their permits to the bill for later approvals.
        if ($returnPermitIds !== []) {
            $job->update(['request_context' => [...$job->request_context, 'return_permit_ids' => $returnPermitIds]]);
        }
    }

    private function withoutPermits(array $vins, bool $lock = false): array
    {
        $existing = GatePermit::query()->where('model_type', Vehicle::class)
            ->whereIn('model_id', $vins)->when($lock, fn ($query) => $query->lockForUpdate())
            ->pluck('model_id')->all();

        return array_diff($vins, $existing);
    }

    private function createPermit(BillOfLading $billOfLading, string $vin, string $type, $itemType, int $actorId): GatePermit
    {
        return GatePermit::query()->create([
            'model_type' => Vehicle::class,
            'model_id' => $vin,
            'location_id' => $billOfLading->getAttribute('location_destination_id'),
            'owner_id' => $actorId,
            'owner_type' => User::class,
            'type' => $type,
            'exit_type' => 2,
            'item_type' => $itemType,
            'source_id' => $billOfLading->getAttribute('location_source_id'),
        ]);
    }

    private function jobId(array $result): int
    {
        if (! $result['success']) {
            throw new Exception($result['error']['message']);
        }

        return $result['data']['rest_erp_job_id'];
    }

    private function recordRequest(BillOfLading $billOfLading, string $type, int $jobId, int $actorId): void
    {
        if ($billOfLading->exists) {
            $billOfLading->actionLogs()->create([
                'user_id' => $actorId,
                'action' => $type === 'exit' ? 'rest_erp_exit_requested' : 'rest_erp_return_requested',
                'data' => ['rest_erp_job_id' => $jobId],
            ]);
            $billOfLading->unsetRelation('actionLogs');
        }
    }
}
