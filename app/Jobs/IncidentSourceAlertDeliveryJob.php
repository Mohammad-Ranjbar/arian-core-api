<?php

namespace App\Jobs;

use App\Models\IncidentSourceAlertDelivery;
use App\Services\IncidentSourceAlertService;
use App\Services\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

class IncidentSourceAlertDeliveryJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 300;

    public int $timeout = 30;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(private readonly int $deliveryId, ?string $channel)
    {
        $this->onConnection('redis')->onQueue(IncidentSourceAlertDelivery::CHANNEL_QUEUES[$channel] ?? 'sms');
    }

    public function uniqueId(): string
    {
        return (string) $this->deliveryId;
    }

    public function handle(IncidentSourceAlertService $alerts): void
    {
        if (!$this->changeStatus('pending', 'processing')) {
            return;
        }

        $delivery = IncidentSourceAlertDelivery::query()->with(['rule', 'user:id,is_active,email,mobile'])->findOrFail($this->deliveryId);
        $rule = $delivery->rule;
        $recipient = $alerts->recipientAddress($delivery->user, $delivery->channel);
        if (!$rule?->is_active || $rule->activation !== $delivery->activation || $recipient === null
            || !$alerts->channelEnabled($delivery->audience, $delivery->channel)
            || !$rule->recipients($delivery->audience)->whereKey($delivery->user_id)->exists()) {
            $this->changeStatus('processing', 'cancelled');

            return;
        }

        match ($delivery->channel) {
            'sms' => SmsService::jsonSend($recipient, $delivery->message),
            'email' => Mail::raw($delivery->message, fn (Message $mail) => $mail
                ->to($recipient)->subject('هشدار منشأ ایراد')),
        };
        $this->changeStatus('processing', 'sent');
    }

    public function failed(): void
    {
        $this->changeStatus('processing', 'failed');
    }

    private function changeStatus(string $from, string $to): int
    {
        return IncidentSourceAlertDelivery::query()->whereKey($this->deliveryId)
            ->where('status', $from)->update(['status' => $to]);
    }
}
