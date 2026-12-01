<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncidentSourceAlertDelivery extends Model
{
    public const CHANNEL_QUEUES = ['sms' => 'sms', 'email' => 'default'];

    protected $fillable = ['rule_id', 'activation', 'audience', 'channel', 'recipient_hash', 'message'];

    protected $casts = ['activation' => 'integer'];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(IncidentSourceAlertRule::class);
    }
}
