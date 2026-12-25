<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerPackageItem extends Model
{
    protected $guarded = [];

    public function customerPackage()
    {
        return $this->belongsTo(CustomerPackage::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }
}
