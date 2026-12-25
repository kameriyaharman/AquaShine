<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $guarded = [];

    protected $casts = ['active' => 'boolean', 'price_hatch' => 'float', 'price_sedan' => 'float', 'price_suv' => 'float', 'price_bike' => 'float'];

    public function priceFor(string $type): ?float
    {
        return $this->{'price_'.$type};
    }

    /** Foam wash on a two-wheeler is sold as "Bike wash". */
    public function labelFor(string $type): string
    {
        return $type === 'bike' && strcasecmp($this->name, 'Foam wash') === 0 ? 'Bike wash' : $this->name;
    }

    public function stockItems()
    {
        return $this->belongsToMany(StockItem::class);
    }
}
