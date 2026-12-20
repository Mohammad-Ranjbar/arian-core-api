<?php

namespace App\Services\Erp;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ErpTwoBin
{
    public function __construct(private readonly ErpOdataClient $client) {}

    public function lookup(string $reference): array
    {
        $endpoint = config('erp.two_bin');
        abort_if(blank($endpoint), 503, 'آدرس سرویس TwoBin تنظیم نشده است.');

        $filter = "ReferenceNo eq '".str_replace("'", "''", $reference)."'";
        $url = $endpoint.(str_contains($endpoint, '?') ? '&' : '?')
            .'$filter='.rawurlencode($filter).'&$top=2';
        $response = $this->client->get($url);
        $rows = $response->value ?? null;
        abort_unless(is_array($rows), 502, 'پاسخ سرویس TwoBin معتبر نیست.');
        if (! $rows) {
            throw ValidationException::withMessages(['item_reference_no' => 'این بارکد در ERP پیدا نشد.']);
        }
        abort_if(count($rows) > 1 || isset($response->{'@odata.nextLink'}), 409, 'برای این بارکد چند رکورد در ERP وجود دارد.');

        $row = (array) $rows[0];
        $string = ['present', 'string', 'max:255'];
        $optional = ['nullable', 'string', 'max:255'];
        $validator = Validator::make($row, [
            'ItemNo' => ['required', 'string', 'max:255'],
            'VariantCode' => $optional,
            'UnitOfMeasure' => $string,
            'ItemDescription' => ['present', 'string'],
            'ARLocationCode' => $string,
            'ARQuantity' => ['required', 'numeric'],
            'ARNoOfBasket' => $optional,
            'ARWorkCenterCode' => $string,
            'ARWorkCenterShelf' => $optional,
            'ARConsumptionQty' => ['nullable', 'numeric'],
            'BinCode' => $string,
            'WorkCenterLocationCode' => $string,
            'ToProductionBinCode' => $string,
            'MakeDimensionValueCode' => $optional,
        ]);
        abort_if(($row['ReferenceNo'] ?? null) !== $reference || $validator->fails(), 502, 'اطلاعات بارکد در پاسخ ERP معتبر نیست.');

        $nullable = static fn (string $key) => filled($row[$key] ?? null) ? $row[$key] : null;

        return [
            'item_no' => $row['ItemNo'],
            'variant_code' => $nullable('VariantCode'),
            'unit_of_measure_code' => $row['UnitOfMeasure'],
            'item_reference_no' => $row['ReferenceNo'],
            'description' => $row['ItemDescription'],
            'location_code' => $row['ARLocationCode'],
            'quantity' => $row['ARQuantity'],
            'number_of_basket' => $nullable('ARNoOfBasket'),
            'work_center_code' => $row['ARWorkCenterCode'],
            'work_center_shelf' => $nullable('ARWorkCenterShelf'),
            'consumption_quantity' => $nullable('ARConsumptionQty'),
            'bin_code' => $row['BinCode'],
            'new_location_code' => $row['WorkCenterLocationCode'],
            'production_bin_code' => $row['ToProductionBinCode'],
            'item_make_code' => $nullable('MakeDimensionValueCode'),
            'data' => $row,
        ];
    }
}
