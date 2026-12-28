<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AmcContract extends Model
{
    use BelongsToBranch;

    protected $guarded = [];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'value' => 'float', 'team' => 'array'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function visits()
    {
        return $this->hasMany(AmcVisit::class);
    }

    public function code(): string
    {
        return 'AMC-'.str_pad($this->number, 3, '0', STR_PAD_LEFT);
    }

    public function status(): string
    {
        return $this->ends_on->lt(today()) ? 'Expired' : ($this->ends_on->lte(today()->addDays(30)) ? 'Renewal due' : 'Active');
    }
}
