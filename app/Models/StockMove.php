<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMove extends Model
{
    protected $guarded = [];

    protected $casts = ['qty' => 'float', 'cost' => 'float', 'date' => 'date:Y-m-d'];

    public function item()
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }
}
