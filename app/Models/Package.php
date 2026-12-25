<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    protected $guarded = [];

    protected $casts = ['price' => 'float', 'monthly' => 'boolean', 'active' => 'boolean'];

    public function items()
    {
        return $this->hasMany(PackageItem::class);
    }

    public function sold()
    {
        return $this->hasMany(CustomerPackage::class);
    }
}
