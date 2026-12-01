<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class IncidentSourceAlertRule extends Model
{
    public const INTENSITIES = ['V1+', 'V1', 'V2', 'V3', '(V1)', '(V2)', '(V3)'];

    public const AUDIENCES = ['supervisor', 'manager'];

    protected $fillable = [
        'element_id', 'incident_id', 'intensity', 'supervisor_threshold', 'supervisor_message',
        'manager_threshold', 'manager_message', 'is_active',
    ];

    protected $casts = [
        'activation' => 'integer',
        'is_active' => 'boolean',
        'supervisor_alerted' => 'boolean',
        'manager_alerted' => 'boolean',
        'supervisor_threshold' => 'integer',
        'manager_threshold' => 'integer',
        'match_count' => 'integer',
    ];

    public function element(): BelongsTo
    {
        return $this->belongsTo(Element::class)->withTrashed();
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class)->withTrashed();
    }

    public function supervisors(): BelongsToMany
    {
        return $this->recipients('supervisor');
    }

    public function managers(): BelongsToMany
    {
        return $this->recipients('manager');
    }

    public function recipients(string $audience): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'incident_source_alert_recipients', 'rule_id')
            ->withPivotValue('audience', $audience);
    }

    public function restartCounting(): void
    {
        $this->activation++;
        $this->match_count = 0;
        $this->supervisor_alerted = false;
        $this->manager_alerted = false;
    }
}
