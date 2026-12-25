<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

class Counter
{
    /** Next number in a gap-free series. Call inside a transaction. */
    public static function next(string $key, int $start = 1): int
    {
        DB::table('counters')->insertOrIgnore(['key' => $key, 'value' => $start - 1]);
        $n = DB::table('counters')->where('key', $key)->lockForUpdate()->value('value') + 1;
        DB::table('counters')->where('key', $key)->update(['value' => $n]);

        return $n;
    }
}
