<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginOtp extends Model
{
    protected $guarded = [];

    protected $casts = ['code' => 'encrypted', 'expires_at' => 'datetime'];

    protected $hidden = ['code'];
}
