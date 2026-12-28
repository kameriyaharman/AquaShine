<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerPackage extends Model
{
    protected $guarded = [];

    protected $casts = ['price' => 'float', 'bought_on' => 'date:Y-m-d', 'expires_on' => 'date:Y-m-d'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function items()
    {
        return $this->hasMany(CustomerPackageItem::class);
    }

    public function scopeLive($q)
    {
        return $q->whereDate('expires_on', '>=', today());
    }

    /** Washes left in total, null when unlimited. */
    public function left(): ?int
    {
        return $this->items->contains(fn ($i) => $i->qty === null) ? null : (int) $this->items->sum(fn ($i) => max(0, $i->qty - $i->used));
    }

    public function status(): string
    {
        $left = $this->left();
        if ($this->expires_on->lt(today()) || $left === 0) {
            return 'Expired';
        }

        return ($left !== null && $left <= 1) || $this->expires_on->lte(today()->addDays(7)) ? 'Renewal due' : 'Active';
    }

    public function summary(): array
    {
        return [
            'id' => $this->id, 'customer' => $this->customer?->name, 'customer_id' => $this->customer_id, 'package' => $this->package->name,
            'package_id' => $this->package_id, 'tier' => $this->package->tier, 'bought_on' => $this->bought_on->format('Y-m-d'),
            'expires_on' => $this->expires_on->format('Y-m-d'), 'used' => (int) $this->items->sum('used'),
            'total' => $this->left() === null ? null : (int) $this->items->sum('qty'), 'left' => $this->left(), 'status' => $this->status(),
        ];
    }
}
