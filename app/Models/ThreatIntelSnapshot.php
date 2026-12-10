<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ThreatIntelSnapshot extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'range', 'country_code', 'payload', 'requested_at', 'refreshed_at', 'attempted_at'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'requested_at' => 'datetime',
            'refreshed_at' => 'datetime',
            'attempted_at' => 'datetime',
        ];
    }
}
