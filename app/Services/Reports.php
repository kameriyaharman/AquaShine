<?php

namespace App\Services;

use App\Models\AmcVisit;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Payment;
use App\Models\StockItem;
use App\Models\User;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class Reports
{
    public const ALL = [
        'daily-sales' => 'Daily sales', 'weekly-monthly' => 'Weekly / monthly', 'service-wise' => 'Service-wise', 'vehicle-type' => 'Vehicle-type-wise',
        'staff' => 'Staff performance', 'packages' => 'Package usage', 'amc' => 'AMC visits', 'products' => 'Product consumption',
        'expense' => 'Expense & P/L', 'retention' => 'Customer retention', 'unpaid' => 'Unpaid bills', 'gst' => 'GST summary',
    ];

    /** @return array{0: string[], 1: array<int, array>} columns and rows */
    public static function build(string $key, Carbon $from, Carbon $to): array
    {
        $jobs = fn () => JobSheet::whereNotIn('job_sheets.stage', ['draft', 'cancelled'])->whereBetween('received_at', [$from, $to]);
        $lines = fn () => $jobs()->join('job_services as js', 'js.job_sheet_id', 'job_sheets.id');
        $branch = BranchContext::branch()->id;

        return match ($key) {
            'daily-sales' => [['Invoice', 'Date', 'Customer', 'Vehicle', 'Type', 'Taxable', 'GST', 'Total', 'Paid', 'Status', 'Payment mode'],
                self::invoices($from, $to)->map(fn ($i) => [$i->code(), $i->date->format('d-m-Y'), $i->customer->name, $i->job?->vehicle?->plate, $i->kind,
                    $i->taxable, $i->gst, $i->total, $i->paid, $i->status, $i->payments->pluck('mode')->unique()->join(', ')])->all()],
            'weekly-monthly' => (function () use ($from, $to, $jobs) {
                $rev = Payment::whereBetween('paid_at', [$from, $to])->selectRaw('date(paid_at) d, sum(amount) s')->groupBy('d')->pluck('s', 'd');
                $cars = $jobs()->selectRaw('date(received_at) d, count(*) c')->groupBy('d')->pluck('c', 'd');
                $weeks = [];
                for ($d = $from->copy(); $d <= $to; $d->addDay()) {
                    $k = $d->copy()->startOfWeek()->format('Y-m-d');
                    $weeks[$k][0] = ($weeks[$k][0] ?? 0) + (int) ($cars[$d->toDateString()] ?? 0);
                    $weeks[$k][1] = ($weeks[$k][1] ?? 0) + (float) ($rev[$d->toDateString()] ?? 0);
                }

                return [['Week starting', 'Vehicles', 'Revenue received'], array_map(fn ($k, $v) => [Carbon::parse($k)->format('d-m-Y'), $v[0], $v[1]], array_keys($weeks), $weeks)];
            })(),
            'service-wise' => [['Service', 'Jobs', 'Value', 'Covered by package'],
                $lines()->selectRaw('js.name n, count(*) c, sum(js.price) s, sum(case when js.customer_package_item_id is null then 0 else js.price end) p')->groupBy('n')->orderByDesc('c')
                    ->toBase()->get()->map(fn ($r) => [$r->n, (int) $r->c, (float) $r->s, (float) $r->p])->all()],
            'vehicle-type' => [['Vehicle type', 'Vehicles', 'Service value'],
                $lines()->join('vehicles as v', 'v.id', 'job_sheets.vehicle_id')->selectRaw('v.type n, count(distinct job_sheets.id) c, sum(js.price) s')->groupBy('n')->orderByDesc('c')
                    ->toBase()->get()->map(fn ($r) => [ucfirst($r->n), (int) $r->c, (float) $r->s])->all()],
            'staff' => [['Staff', 'Role', 'Jobs done', 'QC done', 'Incentive', 'Avg minutes in bay', 'Avg rating'],
                User::where('branch_id', $branch)->where('role', '!=', 'owner')->orderBy('name')->get()->map(function ($u) use ($from, $to) {
                    $done = JobSheet::where('washer_id', $u->id)->whereBetween('ready_at', [$from, $to]);

                    return [$u->name, $u->job_title, (clone $done)->count(), JobSheet::where('qc_by', $u->id)->whereBetween('ready_at', [$from, $to])->count(), (float) (clone $done)->sum('incentive'),
                        round((float) (clone $done)->selectRaw('avg(timestampdiff(minute, received_at, ready_at)) a')->value('a')),
                        round((float) (clone $done)->join('ratings', 'ratings.job_sheet_id', 'job_sheets.id')->avg('stars'), 1) ?: null];
                })->all()],
            'packages' => [['Customer', 'Mobile', 'Package', 'Bought', 'Expiry', 'Used', 'Left', 'Status', 'Price'],
                CustomerPackage::with('customer', 'package', 'items')->where(fn ($q) => $q->whereBetween('bought_on', [$from->toDateString(), $to->toDateString()])->orWhere('expires_on', '>=', $from->toDateString()))
                    ->orderByDesc('bought_on')->get()->map(fn ($c) => [$c->customer->name, $c->customer->mobile, $c->package->name, $c->bought_on->format('d-m-Y'), $c->expires_on->format('d-m-Y'),
                        (int) $c->items->sum('used'), $c->left() ?? 'Unlimited', $c->status(), $c->price])->all()],
            'amc' => [['Contract', 'Client', 'Visit date', 'Status', 'Cars done', 'Cars absent', 'Photos', 'Note'],
                AmcVisit::with('contract.customer')->withCount('photos')->whereHas('contract')->whereBetween('visit_at', [$from, $to])->orderBy('visit_at')->get()
                    ->map(fn ($v) => [$v->contract->code(), $v->contract->customer->name, $v->visit_at->format('d-m-Y'), $v->status, $v->cars_done, $v->cars_absent, $v->photos_count, $v->note])->all()],
            'products' => [['Item', 'Unit', 'Used', 'Cost of use', 'Purchased', 'In stock', 'Status'],
                StockItem::orderBy('name')->get()->map(function ($i) use ($from, $to) {
                    $m = $i->moves()->whereBetween('date', [$from->toDateString(), $to->toDateString()]);

                    return [$i->name, $i->unit, round(-(clone $m)->where('type', 'use')->sum('qty'), 3), (float) (clone $m)->where('type', 'use')->sum('cost'),
                        (float) (clone $m)->where('type', 'purchase')->sum('qty'), round($i->stock, 3), $i->status()];
                })->all()],
            'expense' => (function () use ($from, $to) {
                $rows = [];
                for ($m = $from->copy()->startOfMonth(); $m <= $to; $m->addMonth()) {
                    $f = Finance::month($m);
                    $label = $m->format('M Y');
                    $rows[] = [$label, 'Revenue', $f['revenue']];
                    foreach ($f['heads'] as $h => $a) {
                        $rows[] = [$label, 'Expense: '.$h, -$a];
                    }
                    $rows[] = [$label, 'Net profit', $f['profit']];
                }

                return [['Month', 'Head', 'Amount'], $rows];
            })(),
            'retention' => [['Customer', 'Mobile', 'Visits', 'First visit', 'Last visit', 'Days since', 'Spent', 'Segment'],
                Customer::withCount(['jobs as visits' => fn ($q) => $q->whereNotIn('stage', ['draft', 'cancelled'])])->withSum('invoices as spent', 'paid')
                    ->withMin('jobs as first_at', 'received_at')->withMax('jobs as last_at', 'received_at')->having('visits', '>', 0)->orderByDesc('last_at')->get()
                    ->map(function ($c) {
                        $days = (int) Carbon::parse($c->last_at)->diffInDays(now());

                        return [$c->name, $c->mobile, $c->visits, Carbon::parse($c->first_at)->format('d-m-Y'), Carbon::parse($c->last_at)->format('d-m-Y'), $days, (float) $c->spent,
                            $days > 60 ? 'Lost (60+ days)' : ($c->visits > 1 ? 'Repeat' : 'New')];
                    })->all()],
            'unpaid' => [['Invoice', 'Date', 'Customer', 'Mobile', 'Vehicle', 'Total', 'Paid', 'Due', 'Days old'],
                Invoice::with('customer', 'job.vehicle')->where('status', '!=', 'paid')->orderBy('date')->get()
                    ->map(fn ($i) => [$i->code(), $i->date->format('d-m-Y'), $i->customer->name, $i->customer->mobile, $i->job?->vehicle?->plate, $i->total, $i->paid, $i->due(), (int) $i->date->diffInDays(today())])->all()],
            'gst' => [['Month', 'GST rate %', 'Bills', 'Taxable value', 'CGST', 'SGST', 'Total GST', 'Total billed'],
                DB::table('invoices')->where('branch_id', $branch)->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                    ->selectRaw("date_format(date, '%Y-%m') m, gst_rate r, count(*) c, sum(taxable) t, sum(gst) g, sum(total) s")->groupBy('m', 'r')->orderBy('m')->get()
                    ->map(fn ($r) => [$r->m, (float) $r->r, (int) $r->c, (float) $r->t, round($r->g / 2, 2), round($r->g / 2, 2), (float) $r->g, (float) $r->s])->all()],
        };
    }

    private static function invoices(Carbon $from, Carbon $to)
    {
        return Invoice::with('customer', 'job.vehicle', 'payments')->whereBetween('date', [$from->toDateString(), $to->toDateString()])->orderBy('number')->get();
    }
}
