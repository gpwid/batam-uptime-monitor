<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Website extends Model
{
    protected $fillable = [
        "name",
        "url",
        "keyword",
        "weight",
        "verify_ssl",
        "is_active",
    ];

    protected $casts = [
        'weight' => 'integer',
        'verify_ssl' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function logs(): HasMany
    {
        return $this->hasMany(CheckLog::class);
    }

    public function latestLog(): HasOne
    {
        return $this->hasOne(CheckLog::class)->latestOfMany('checked_at');
    }
}
