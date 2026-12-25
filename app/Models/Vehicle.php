<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Vehicle extends Model
{
    protected $guarded = [];

    protected $casts = ['last_visit_at' => 'datetime', 'next_due_at' => 'date:Y-m-d'];

    protected $appends = ['plate'];

    public static function normalize(string $n): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $n));
    }

    /** DL3CAB4521 -> DL 3C AB 4521, HR26DK1190 -> HR 26 DK 1190 */
    public static function format(?string $n): string
    {
        if (! preg_match('/^([A-Z]{2})(\d{1,2})([A-Z]{1,3})(\d{1,4})$/', (string) $n, $m)) {
            return (string) $n;
        }
        // Delhi plates carry a one-letter vehicle class right after the district number.
        $series = $m[1] === 'DL' && strlen($m[3]) > 1 ? $m[3][0].' '.substr($m[3], 1) : ' '.$m[3];

        return "$m[1] $m[2]$series $m[4]";
    }

    public function getPlateAttribute(): string
    {
        return self::format($this->number);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function jobs()
    {
        return $this->hasMany(JobSheet::class);
    }
}
