<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockItem extends Model
{
    use BelongsToBranch;

    protected $guarded = [];

    protected $casts = ['stock' => 'float', 'use_per_job' => 'float', 'cost_per_unit' => 'float', 'reorder_level' => 'float'];

    public function services()
    {
        return $this->belongsToMany(Service::class);
    }

    public function moves()
    {
        return $this->hasMany(StockMove::class);
    }

    public function status(): string
    {
        return $this->stock <= $this->reorder_level / 2 ? 'Low' : ($this->stock <= $this->reorder_level ? 'Reorder' : 'OK');
    }

    public function costOf(float $useQty): float
    {
        return round($useQty / max(1, $this->factor) * $this->cost_per_unit, 2);
    }
}
