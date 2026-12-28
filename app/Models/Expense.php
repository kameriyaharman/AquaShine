<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use BelongsToBranch;

    protected $guarded = [];

    protected $casts = ['amount' => 'float', 'date' => 'date:Y-m-d'];
}
