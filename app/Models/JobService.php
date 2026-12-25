<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobService extends Model
{
    protected $guarded = [];

    protected $casts = ['price' => 'float'];

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function packageItem()
    {
        return $this->belongsTo(CustomerPackageItem::class, 'customer_package_item_id');
    }
}
