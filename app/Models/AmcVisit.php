<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AmcVisit extends Model
{
    protected $guarded = [];

    protected $casts = ['visit_at' => 'datetime'];

    public function contract()
    {
        return $this->belongsTo(AmcContract::class, 'amc_contract_id');
    }

    public function photos()
    {
        return $this->morphMany(Photo::class, 'photoable');
    }
}
