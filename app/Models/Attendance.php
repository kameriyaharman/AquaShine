<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $guarded = [];

    protected $casts = ['date' => 'date:Y-m-d', 'in_at' => 'datetime', 'out_at' => 'datetime'];

    protected $hidden = ['in_selfie', 'out_selfie'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
