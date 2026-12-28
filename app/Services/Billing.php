<?php

namespace App\Services;

use App\Models\AmcContract;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Package;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Billing
{
    /** Tax maths for one bill. Customers pay whole rupees; the difference is kept as round_off. */
    public static function totals(float $subtotal, float $package = 0, float $discount = 0, bool $inclusive = false): array
    {
        $rate = (float) Setting::get('gst_rate');
        $net = max(0, round($subtotal - $package - $discount, 2));
        if ($inclusive || Setting::get('gst_mode') === 'inclusive') {
            $taxable = round($net / (1 + $rate / 100), 2);
            $gst = round($net - $taxable, 2);
        } else {
            $taxable = $net;
            $gst = round($net * $rate / 100, 2);
        }
        $total = round($taxable + $gst);

        return ['subtotal' => $subtotal, 'package_discount' => $package, 'discount' => $discount, 'taxable' => $taxable, 'gst_rate' => $rate,
            'gst' => $gst, 'round_off' => round($total - $taxable - $gst, 2), 'total' => $total];
    }

    /** Hand-typed prices are what the customer pays, so GST is already inside them. */
    public static function jobTotals(JobSheet $job): array
    {
        $services = $job->services()->get();

        return self::totals((float) $services->sum('price'), (float) $services->whereNotNull('customer_package_item_id')->sum('price'), (float) ($job->invoice?->discount ?? 0), $job->manual_price);
    }

    /** Creates the job's bill, or refreshes it while nothing has been paid on it. */
    public static function forJob(JobSheet $job): Invoice
    {
        return DB::transaction(function () use ($job) {
            JobSheet::withoutGlobalScopes()->whereKey($job->id)->lockForUpdate()->first();
            $inv = Invoice::withoutGlobalScopes()->where('job_sheet_id', $job->id)->first();
            if ($inv && $inv->paid > 0) {
                return $inv;
            }
            $job->setRelation('invoice', $inv);
            $data = self::jobTotals($job);
            $data['status'] = $data['total'] <= 0 ? 'paid' : 'unpaid';
            $inv = $inv ? tap($inv)->update($data) : self::create($data + ['branch_id' => $job->branch_id, 'customer_id' => $job->customer_id,
                'job_sheet_id' => $job->id, 'kind' => 'job', 'public_token' => $job->public_token], []);
            $inv->lines()->delete();
            foreach ($job->services()->get() as $s) {
                $inv->lines()->create(['name' => $s->name, 'amount' => $s->price]);
            }

            return $inv;
        });
    }

    public static function create(array $data, array $lines): Invoice
    {
        return DB::transaction(function () use ($data, $lines) {
            $inv = Invoice::create($data + ['number' => Counter::next('invoice', 1), 'date' => today(), 'public_token' => Str::random(24),
                'status' => $data['total'] <= 0 ? 'paid' : 'unpaid', 'paid' => 0]);
            foreach ($lines as [$name, $amount]) {
                $inv->lines()->create(['name' => $name, 'amount' => $amount]);
            }

            return $inv;
        });
    }

    public static function manual(Customer $c, array $lines, float $discount = 0): Invoice
    {
        return self::create(self::totals(array_sum(array_column($lines, 1)), 0, $discount) + ['customer_id' => $c->id, 'kind' => 'other'], $lines);
    }

    public static function pay(Invoice $inv, float $amount, string $mode, ?User $by = null, ?Carbon $at = null): Invoice
    {
        return DB::transaction(function () use ($inv, $amount, $mode, $by, $at) {
            $inv = Invoice::withoutGlobalScopes()->whereKey($inv->id)->lockForUpdate()->first();
            if ($inv->job && ! $inv->job->priced()) {
                throw ValidationException::withMessages(['amount' => 'Job me kuch services ka amount bharna baaki hai. Pehle woh bharein.']);
            }
            if ($amount <= 0 || $amount > $inv->due() + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Amount bill ke baaki ₹'.number_format($inv->due(), 2).' se zyada nahi ho sakta.']);
            }
            $inv->payments()->create(['branch_id' => $inv->branch_id, 'amount' => $amount, 'mode' => $mode, 'paid_at' => $at ?? now(), 'user_id' => $by?->id]);
            $paid = round($inv->paid + $amount, 2);
            $inv->update(['paid' => $paid, 'status' => $paid >= $inv->total ? 'paid' : 'partial']);

            return $inv;
        });
    }

    public static function sellPackage(Customer $c, Package $p, ?string $mode = null, ?User $by = null): Invoice
    {
        return DB::transaction(function () use ($c, $p, $mode, $by) {
            $cp = CustomerPackage::create(['customer_id' => $c->id, 'package_id' => $p->id, 'bought_on' => today(),
                'expires_on' => today()->addDays($p->validity_days), 'price' => $p->price]);
            foreach ($p->items as $i) {
                $cp->items()->create(['service_id' => $i->service_id, 'qty' => $i->qty]);
            }
            $inv = self::create(self::totals($p->price) + ['customer_id' => $c->id, 'customer_package_id' => $cp->id, 'kind' => 'package'], [[$p->name, $p->price]]);

            return $mode ? self::pay($inv, $inv->total, $mode, $by) : $inv;
        });
    }

    public static function amc(AmcContract $a): Invoice
    {
        $parts = ['monthly' => 12, 'quarterly' => 4, 'yearly' => 1][$a->billing];
        $amount = round($a->value / $parts, 2);

        return self::create(self::totals($amount) + ['branch_id' => $a->branch_id, 'customer_id' => $a->customer_id, 'amc_contract_id' => $a->id, 'kind' => 'amc'],
            [[$a->code().' · '.$a->plan.' ('.$a->billing.')', $amount]]);
    }

    public static function upiLink(Invoice $inv): ?string
    {
        $upi = Setting::get('upi_id');

        return $upi && $inv->due() > 0 ? 'upi://pay?'.http_build_query(['pa' => $upi, 'pn' => Setting::get('business_name'),
            'am' => number_format($inv->due(), 2, '.', ''), 'cu' => 'INR', 'tn' => $inv->code()], '', '&', PHP_QUERY_RFC3986) : null;
    }
}
