<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'website_id',
        'is_up',
        'http_code',
        'response_time_ms',
        'error_message',
        'checked_at',
    ];

    protected $casts = [
        'is_up' => 'boolean',
        'http_code' => 'integer',
        'response_time_ms' => 'integer',
        'checked_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
