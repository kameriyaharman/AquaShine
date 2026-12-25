<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use BelongsToBranch;

    protected $guarded = [];

    protected $casts = ['amount' => 'float', 'paid_at' => 'datetime'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
}
