<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $guarded = [];

    protected $casts = ['tags' => 'array', 'wa_opt_out' => 'boolean'];

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class);
    }

    public function jobs()
    {
        return $this->hasMany(JobSheet::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function packages()
    {
        return $this->hasMany(CustomerPackage::class);
    }
}
