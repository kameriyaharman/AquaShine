<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Photo extends Model
{
    protected $guarded = [];

    protected $casts = ['shared_at' => 'datetime'];

    protected $appends = ['url'];

    protected $hidden = ['path'];

    public function getUrlAttribute(): string
    {
        return '/api/photos/'.$this->id;
    }

    public function photoable()
    {
        return $this->morphTo();
    }
}
