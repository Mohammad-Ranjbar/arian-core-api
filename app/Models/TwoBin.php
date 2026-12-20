<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TwoBin extends Model
{
    protected $fillable = [
        'item_no', 'variant_code', 'unit_of_measure_code', 'item_reference_no',
        'description', 'location_code', 'quantity', 'number_of_basket',
        'work_center_code', 'work_center_shelf', 'consumption_quantity',
        'bin_code', 'new_location_code', 'production_bin_code', 'item_make_code',
        'production_line_id', 'scan_at', 'scanner_id', 'data',
    ];

    protected $hidden = ['data'];

    protected $casts = [
        'data' => 'array',
        'scan_at' => 'datetime',
        'send_at' => 'datetime',
        'quantity' => 'decimal:6',
        'consumption_quantity' => 'decimal:6',
    ];

    protected static function booted(): void
    {
        static::saving(function (TwoBin $scan) {
            if ($scan->isDirty('send_at')) {
                $scan->document_no = $scan->send_at
                    ? 'ArianCore '.jdate($scan->send_at)->format('Y-m-d H:i:s')
                    : null;
            }
        });
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class)->withTrashed();
    }

    public function scanner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanner_id')->withTrashed();
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id')->withTrashed();
    }
}
