<?php

namespace App\Models;

use App\Services\WhatsApp;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $guarded = [];

    protected $casts = ['params' => 'array', 'sent_at' => 'datetime'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function link(): string
    {
        return 'https://wa.me/'.WhatsApp::intl($this->mobile).'?text='.rawurlencode($this->body);
    }
}
