<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    use BelongsToBranch;

    protected $guarded = [];

    protected $casts = ['starts_at' => 'datetime'];

    protected $appends = ['plate'];

    public function getPlateAttribute(): string
    {
        return Vehicle::format($this->vehicle_number);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
