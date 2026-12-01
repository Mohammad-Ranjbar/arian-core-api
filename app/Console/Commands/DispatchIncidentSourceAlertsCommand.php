<?php

namespace App\Console\Commands;

use App\Jobs\IncidentSourceAlertDeliveryJob;
use App\Models\IncidentSourceAlertDelivery;
use Illuminate\Console\Command;

class DispatchIncidentSourceAlertsCommand extends Command
{
    protected $signature = 'incident-sources:dispatch-alerts';

    protected $description = 'ارسال هشدارهای آماده منشأ ایراد به صف';

    public function handle(): void
    {
        IncidentSourceAlertDelivery::query()->where('status', 'pending')->select(['id', 'channel'])
            ->chunkById(100, function ($deliveries) {
                foreach ($deliveries as $delivery) {
                    IncidentSourceAlertDeliveryJob::dispatch($delivery->id, $delivery->channel);
                }
            });
    }
}
