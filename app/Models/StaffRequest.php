<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffRequest extends Model
{
    protected $guarded = [];

    protected $casts = ['from_date' => 'date:Y-m-d', 'to_date' => 'date:Y-m-d', 'amount' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
