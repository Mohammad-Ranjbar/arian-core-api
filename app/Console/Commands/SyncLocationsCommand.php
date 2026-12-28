<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Services\Erp\ErpOdataClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncLocationsCommand extends Command
{
    protected $signature = 'app:sync-locations';

    protected $description = 'Synchronize locations from ERP';

    /** @throws Throwable */
    public function handle(ErpOdataClient $client): int
    {
        $url = config('erp.locations');
        $rows = [];
        $visited = [];

        while (is_string($url) && $url !== '') {
            if (isset($visited[$url])) {
                $this->error('آدرس صفحه تکراری در پاسخ ERP دریافت شد.');
                return self::FAILURE;
            }
            $visited[$url] = true;
            $content = $client->get($url);

            if (! is_object($content) || ! isset($content->value) || ! is_array($content->value)) {
                $this->error('دریافت فهرست مکان‌ها از ERP ناموفق بود.');
                return self::FAILURE;
            }

            foreach ($content->value as $row) {
                if (! is_object($row) || ! isset($row->Code, $row->Name)
                    || ! is_string($row->Code) || trim($row->Code) === '' || ! is_string($row->Name)
                    || mb_strlen($row->Code) > 255 || mb_strlen($row->Name) > 255) {
                    $this->error('اطلاعات یک مکان در پاسخ ERP نامعتبر است.');
                    return self::FAILURE;
                }
                $rows[] = $row;
            }

            $next = $content->{'@odata.nextLink'} ?? null;
            if ($next !== null && (! is_string($next) || $next === '')) {
                $this->error('آدرس صفحه بعد در پاسخ ERP نامعتبر است.');
                return self::FAILURE;
            }
            $url = $next;
        }

        if ($visited === []) {
            $this->error('آدرس مکان‌های ERP تنظیم نشده است.');
            return self::FAILURE;
        }

        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                $location = Location::query()->firstOrNew(['code' => $row->Code]);
                if (! $location->exists) {
                    $location->fill(['title' => $row->Name]);
                }
                $location->fill(['reference' => $row->Name]);
                $location->save();
            }
        });

        $this->info('همگام‌سازی مکان‌ها انجام شد. تعداد رکوردهای دریافتی: '.count($rows));
        return self::SUCCESS;
    }
}
