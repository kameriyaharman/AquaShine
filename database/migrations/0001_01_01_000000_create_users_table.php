<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('address')->nullable();
            $t->string('phone', 20)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->unsignedInteger('radius_m')->default(50);
            $t->unsignedTinyInteger('bays')->default(4);
            $t->unsignedSmallInteger('cars_per_hour')->default(6);
            $t->unsignedTinyInteger('open_hour')->default(9);
            $t->unsignedTinyInteger('close_hour')->default(18);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->string('name');
            $t->string('mobile', 15)->unique();
            $t->string('email')->nullable()->unique();
            $t->string('password')->nullable();
            $t->string('role', 20);            // owner, manager, front_desk, washer
            $t->string('job_title')->nullable(); // Washer, Detailer, QC / supervisor ...
            $t->decimal('base_salary', 10, 2)->default(0);
            $t->time('shift_start')->default('09:00');
            $t->time('shift_end')->default('19:00');
            $t->unsignedTinyInteger('bay')->nullable();
            $t->boolean('active')->default(true);
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('login_otps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->text('code'); // encrypted, so the owner can read it out when WhatsApp is not connected
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('expires_at');
            $t->timestamps();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        foreach (['sessions', 'login_otps', 'users', 'branches'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
