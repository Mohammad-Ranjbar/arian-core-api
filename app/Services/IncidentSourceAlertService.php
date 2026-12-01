<?php

namespace App\Services;

use App\Models\IncidentSourceAlertDelivery;
use App\Models\IncidentSourceAlertRule;
use App\Models\User;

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
            $channels = array_filter(
                array_keys(IncidentSourceAlertDelivery::CHANNEL_QUEUES),
                fn (string $channel) => $this->channelEnabled($audience, $channel),
            );
            if ($channels === []) {
                continue;
            }

            $users = $rule->recipients($audience)->where('users.is_active', true)
                ->get(['users.id', 'users.is_active', 'users.email', 'users.mobile']);
            foreach ($users as $user) {
                foreach ($channels as $channel) {
                    if ($this->recipientAddress($user, $channel) === null) {
                        continue;
                    }
                    IncidentSourceAlertDelivery::query()->create([
                        'rule_id' => $rule->id,
                        'user_id' => $user->id,
                        'activation' => $rule->activation,
                        'audience' => $audience,
                        'channel' => $channel,
                        'message' => $rule->{$audience.'_message'},
                    ]);
                    $rule->{$audience.'_alerted'} = true;
                }
            }
        }
        $rule->save();
    }

    public function channelEnabled(string $audience, string $channel): bool
    {
        return config("incident_source_alerts.$audience.$channel.enabled") === true;
    }

    public function recipientAddress(?User $user, ?string $channel): ?string
    {
        if (!$user?->is_active) {
            return null;
        }

        return match ($channel) {
            'sms' => preg_match('/\A09[0-9]{9}\z/', trim((string) $user->mobile)) === 1 ? trim($user->mobile) : null,
            'email' => filter_var(trim((string) $user->email), FILTER_VALIDATE_EMAIL) ?: null,
            default => null,
        };
    }
}
