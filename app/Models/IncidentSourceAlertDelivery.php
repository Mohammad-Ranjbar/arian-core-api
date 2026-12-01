<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncidentSourceAlertDelivery extends Model
{
    public const CHANNEL_QUEUES = ['sms' => 'sms', 'email' => 'default'];

    protected $fillable = ['rule_id', 'user_id', 'activation', 'audience', 'channel', 'message'];

    protected $casts = ['activation' => 'integer'];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(IncidentSourceAlertRule::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
