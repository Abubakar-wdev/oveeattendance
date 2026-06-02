<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DevicePunchLog extends Model
{
    protected $fillable = [
        'zk_user_id',
        'record_time',
        'state',
        'source',
    ];

    protected $casts = [
        'record_time' => 'datetime',
    ];
}
