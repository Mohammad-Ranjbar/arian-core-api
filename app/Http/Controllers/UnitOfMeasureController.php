<?php

namespace App\Http\Controllers;

use App\Services\Erp\ErpOdataClient;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\JsonResponse;

class UnitOfMeasureController extends Controller
{
    public function __invoke(ErpOdataClient $client, string $itemNo): JsonResponse
    {
        $endpoint = config('erp.unit_of_measure');
        abort_if(blank($endpoint), 503, 'آدرس سرویس واحدهای اندازه‌گیری تنظیم نشده است.');

        $filter = "Item_No eq '".str_replace("'", "''", $itemNo)."'";
        $url = $endpoint.(str_contains($endpoint, '?') ? '&' : '?')
            .'$filter='.rawurlencode($filter).'&$select=Code,Qty_per_Unit_of_Measure';
        $base = new Uri($url);
        $visited = [];
        $units = [];

        while (true) {
            abort_if(isset($visited[$url]), 502, 'صفحه تکراری از سرویس واحدهای اندازه‌گیری دریافت شد.');
            $visited[$url] = true;

            $response = $client->get($url);
            abort_unless(is_array($response->value ?? null), 502, 'پاسخ سرویس واحدهای اندازه‌گیری معتبر نیست.');

            foreach ($response->value as $row) {
                $code = $row->Code ?? null;
                $quantity = $row->Qty_per_Unit_of_Measure ?? null;
                abort_unless(is_string($code) && is_numeric($quantity), 502, 'کد یا ضریب واحد اندازه‌گیری معتبر نیست.');

                $key = json_encode([$code, $quantity], JSON_THROW_ON_ERROR);
                $units[$key] = ['Code' => $code, 'Qty_per_Unit_of_Measure' => $quantity];
            }

            $next = $response->{'@odata.nextLink'} ?? null;
            if ($next === null || $next === '') {
                break;
            }

            abort_unless(is_string($next), 502, 'پیوند صفحه بعدی واحدهای اندازه‌گیری معتبر نیست.');
            $uri = UriResolver::resolve(new Uri($url), new Uri($next));
            abort_if($uri->getScheme() !== $base->getScheme() || $uri->getAuthority() !== $base->getAuthority(),
                502, 'پیوند صفحه بعدی متعلق به سرور ERP نیست.');
            $url = (string) $uri;
        }

        return response()->json(array_values($units));
    }
}
