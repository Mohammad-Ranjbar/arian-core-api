<?php

namespace App\Services;

use App\Models\IncidentSourceAlertDelivery;
use App\Models\IncidentSourceAlertRule;

class IncidentSourceAlertService
{
    public function matchingRule(array $fault): ?IncidentSourceAlertRule
    {
        $intensity = $fault['intensity'] ?? null;
        if (!in_array($intensity, IncidentSourceAlertRule::INTENSITIES, true)) {
            return null;
        }

        return IncidentSourceAlertRule::query()
            ->where('element_id', $fault['element_id'])
            ->where('incident_id', $fault['incident_id'])
            ->where('intensity', $intensity)
            ->lockForUpdate()->first();
    }

    public function recordOccurrence(?IncidentSourceAlertRule $rule): void
    {
        if (!$rule?->is_active) {
            return;
        }

        $rule->match_count++;
        foreach (IncidentSourceAlertRule::AUDIENCES as $audience) {
            if ($rule->{$audience.'_alerted'} || $rule->match_count <= $rule->{$audience.'_threshold'}) {
                continue;
            }
            foreach (array_keys(IncidentSourceAlertDelivery::CHANNEL_QUEUES) as $channel) {
                foreach (array_keys($this->configuredRecipients($audience, $channel)) as $hash) {
                    IncidentSourceAlertDelivery::query()->create([
                        'rule_id' => $rule->id,
                        'activation' => $rule->activation,
                        'audience' => $audience,
                        'channel' => $channel,
                        'recipient_hash' => $hash,
                        'message' => $rule->{$audience.'_message'},
                    ]);
                    $rule->{$audience.'_alerted'} = true;
                }
            }
        }
        $rule->save();
    }

    /** @return array<string, string> */
    public function configuredRecipients(string $audience, string $channel): array
    {
        $settings = config("incident_source_alerts.$audience.$channel");
        if (($settings['enabled'] ?? false) !== true) {
            return [];
        }

        $recipients = [];
        foreach ($settings['recipients'] ?? [] as $recipient) {
            if (!is_string($recipient)) {
                continue;
            }
            $recipient = trim($recipient);
            $valid = match ($channel) {
                'sms' => preg_match('/\A09[0-9]{9}\z/', $recipient) === 1,
                'email' => filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false,
                default => false,
            };
            if ($valid) {
                $recipients[hash_hmac('sha256', $recipient, config('app.key'))] = $recipient;
            }
        }

        return $recipients;
    }
}
