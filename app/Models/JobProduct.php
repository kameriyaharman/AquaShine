<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobProduct extends Model
{
    protected $guarded = [];

    protected $casts = ['qty' => 'float', 'cost' => 'float'];

    public function item()
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id')->withoutGlobalScopes();
    }
}
