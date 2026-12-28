<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rating extends Model
{
    protected $guarded = [];

    public function job()
    {
        return $this->belongsTo(JobSheet::class, 'job_sheet_id');
    }
}
