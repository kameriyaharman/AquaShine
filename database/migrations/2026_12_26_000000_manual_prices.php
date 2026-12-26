<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BODIES = [
        'package_low' => ['Hi {name}, only {n} washes left in your {package}, valid till {date}. Renew on your next visit. Thank you!',
            'Hi {name}, only {n} washes left in your {package}, valid till {date}. Book your next wash: {link} Thank you!'],
        'broadcast' => ['Hi {name}, {message} Thank you!', 'Hi {name}, {message} Book here: {link} Thank you!'],
    ];

    public function up(): void
    {
        // A price stays empty until someone types what the customer pays.
        Schema::table('job_services', fn (Blueprint $t) => $t->decimal('price', 10, 2)->nullable()->change());
        Schema::table('job_sheets', fn (Blueprint $t) => $t->boolean('manual_price')->default(false));
        // Every message needs a link, because WhatsApp shows the shop's picture from the link. Edited or Meta-approved texts are left alone.
        foreach (self::BODIES as $key => [$old, $new]) {
            DB::table('message_templates')->where('key', $key)->where('body', $old)->whereNull('meta_name')->update(['body' => $new]);
        }
    }

    public function down(): void
    {
        DB::table('job_services')->whereNull('price')->update(['price' => 0]);
        Schema::table('job_services', fn (Blueprint $t) => $t->decimal('price', 10, 2)->nullable(false)->change());
        Schema::table('job_sheets', fn (Blueprint $t) => $t->dropColumn('manual_price'));
    }
};
