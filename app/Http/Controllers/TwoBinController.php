<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexTwoBinRequest;
use App\Http\Requests\ScanTwoBinRequest;
use App\Models\ProductionLine;
use App\Models\TwoBin;
use App\Services\Erp\ErpTwoBin;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Throwable;

class TwoBinController extends Controller
{
    private const RELATIONS = ['productionLine:id,title', 'scanner:id,name', 'sender:id,name'];

    /**
     * @throws Throwable
     */
    public function scan(ScanTwoBinRequest $request, ErpTwoBin $erp): JsonResource
    {
        $lineId = $request->integer('production_line_id');
        $attributes = $erp->lookup($request->validated('item_reference_no'));

        $scan = DB::transaction(function () use ($request, $lineId, $attributes) {
            // Serialize simultaneous scans on this line after the ERP call.
            ProductionLine::query()->lockForUpdate()->findOrFail($lineId);
            $pending = TwoBin::query()
                ->where('production_line_id', $lineId)
                ->where('item_reference_no', $attributes['item_reference_no'])
                ->whereNull('send_at')
                ->exists();
            abort_if($pending, 409, 'این بارکد قبلاً در این خط اسکن شده و هنوز ارسال نشده است.');

            return TwoBin::query()->create($attributes + [
                    'production_line_id' => $lineId,
                    'scanner_id' => $request->user()->getKey(),
                    'scan_at' => now(),
                ]);
        });

        return new JsonResource($scan->refresh()->load(self::RELATIONS));
    }

    public function scanned(IndexTwoBinRequest $request): AnonymousResourceCollection
    {
        return $this->listing($request, false);
    }

    private function listing(IndexTwoBinRequest $request, bool $sent): AnonymousResourceCollection
    {
        $query = TwoBin::query()->with(self::RELATIONS)
            ->where($request->safe()->only(['production_line_id', 'item_reference_no']));

        if ($sent) {
            $query->whereNotNull('send_at')->latest('send_at');
        } else {
            $query->whereNotNull('scan_at')->whereNull('send_at')->latest('scan_at');
        }

        return JsonResource::collection(
            $query->latest('id')->paginate($request->integer('per_page', 20))->withQueryString()
        );
    }

    public function sent(IndexTwoBinRequest $request): AnonymousResourceCollection
    {
        return $this->listing($request, true);
    }
}
