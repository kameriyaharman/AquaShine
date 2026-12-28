<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    /** What each role may open. The owner may open everything. */
    public const ACCESS = [
        'manager' => ['dashboard', 'jobs', 'appointments', 'customers', 'packages', 'amc', 'billing', 'staff'],
        'front_desk' => ['jobs', 'appointments', 'customers', 'packages', 'billing'],
        'washer' => [],
    ];

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'active' => 'boolean', 'base_salary' => 'float'];

    public function canOpen(string $area): bool
    {
        return $this->role === 'owner' || in_array($area, self::ACCESS[$this->role] ?? [], true);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function jobs()
    {
        return $this->hasMany(JobSheet::class, 'washer_id')->withoutGlobalScopes();
    }

    public function otp()
    {
        return $this->hasOne(LoginOtp::class);
    }
}
