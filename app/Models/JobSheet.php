<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobSheet extends Model
{
    use BelongsToBranch;

    public const STAGES = ['received', 'washing', 'detailing', 'qc', 'ready', 'delivered'];

    public const WORK_CHECKLIST = ['Pre-rinse', 'Foam & contact wash', 'Rinse & dry', 'Tyres & rims', 'Glass'];

    public const QC_CHECKLIST = ['Body foam & rinse', 'Tyres & rims', 'Glass streak-free', 'Dashboard & AC vents', 'Mats washed', 'No new damage'];

    protected $guarded = [];

    protected $casts = ['stage_at' => 'datetime', 'received_at' => 'datetime', 'ready_at' => 'datetime', 'delivered_at' => 'datetime', 'promise_at' => 'datetime',
        'damages' => 'array', 'checklist' => 'array', 'qc_checklist' => 'array', 'use_package' => 'boolean', 'stock_deducted' => 'boolean', 'manual_price' => 'boolean', 'incentive' => 'float'];

    public function code(): string
    {
        return 'J-'.$this->number;
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function washer()
    {
        return $this->belongsTo(User::class, 'washer_id');
    }

    public function qcBy()
    {
        return $this->belongsTo(User::class, 'qc_by');
    }

    public function services()
    {
        return $this->hasMany(JobService::class);
    }

    public function stages()
    {
        return $this->hasMany(JobStageLog::class)->orderBy('at')->orderBy('id');
    }

    public function products()
    {
        return $this->hasMany(JobProduct::class);
    }

    public function photos()
    {
        return $this->morphMany(Photo::class, 'photoable');
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class)->withoutGlobalScopes();
    }

    public function rating()
    {
        return $this->hasOne(Rating::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    /** False while a hand-typed price is still missing. */
    public function priced(): bool
    {
        return ! $this->services()->whereNull('price')->exists();
    }

    public function serviceNames(string $glue = ' + '): string
    {
        return $this->services->pluck('name')->join($glue);
    }
}
