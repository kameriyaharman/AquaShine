<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobStageLog extends Model
{
    protected $guarded = [];

    protected $casts = ['at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
