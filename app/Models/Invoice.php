<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use BelongsToBranch;

    protected $guarded = [];

    protected $casts = ['date' => 'date:Y-m-d', 'subtotal' => 'float', 'package_discount' => 'float', 'discount' => 'float', 'taxable' => 'float',
        'gst_rate' => 'float', 'gst' => 'float', 'round_off' => 'float', 'total' => 'float', 'paid' => 'float', 'sent_via' => 'array', 'review_clicked_at' => 'datetime'];

    public function code(): string
    {
        return 'INV-'.$this->number;
    }

    public function lines()
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function job()
    {
        return $this->belongsTo(JobSheet::class, 'job_sheet_id')->withoutGlobalScopes();
    }

    public function customerPackage()
    {
        return $this->belongsTo(CustomerPackage::class);
    }

    public function due(): float
    {
        return max(0, round($this->total - $this->paid, 2));
    }

    public function markSent(string $via): void
    {
        $this->update(['sent_via' => array_values(array_unique([...($this->sent_via ?? []), $via]))]);
    }
}
