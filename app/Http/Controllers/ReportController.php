<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Payment;
use App\Models\Rating;
use App\Models\Setting;
use App\Services\Finance;
use App\Services\Reports;
use App\Services\Xlsx;
use App\Support\BranchContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $r)
    {
        $m = Carbon::createFromFormat('!Y-m', $r->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m'));
        $end = $m->copy()->endOfMonth();
        $jobs = fn ($a, $b) => JobSheet::whereNotIn('stage', ['draft', 'cancelled'])->whereBetween('received_at', [$a, $b]);
        $rev = Finance::revenue($m, $end);
        // A running month is compared with the same days of the month before.
        $prevStart = $m->copy()->subMonthNoOverflow();
        $prevEnd = $end->isFuture() ? $prevStart->copy()->addDays(now()->day - 1)->endOfDay() : $prevStart->copy()->endOfMonth();
        $prev = Finance::revenue($prevStart, $prevEnd);

        $week = ($end->isFuture() ? now() : $end->copy())->startOfWeek();
        $byDay = $jobs($week, $week->copy()->endOfWeek())->selectRaw('date(received_at) d, count(*) c')->groupBy('d')->pluck('c', 'd');
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $week->copy()->addDays($i);
            $days[] = ['label' => $d->format('D'), 'count' => (int) ($byDay[$d->toDateString()] ?? 0)];
        }
        $first = $m->copy()->subMonths(5);
        $sums = Payment::whereBetween('paid_at', [$first, $end])->selectRaw("date_format(paid_at, '%Y-%m') m, sum(amount) s")->groupBy('m')->pluck('s', 'm');
        $months = [];
        for ($x = $first->copy(); $x <= $m; $x->addMonth()) {
            $months[] = ['label' => $x->format('M'), 'amount' => (float) ($sums[$x->format('Y-m')] ?? 0)];
        }
        $ids = $jobs($m, $end)->distinct()->pluck('customer_id');
        $repeat = Customer::whereIn('id', $ids)->whereHas('jobs', fn ($q) => $q->withoutGlobalScopes()->whereNotIn('stage', ['draft', 'cancelled'])->where('received_at', '<=', $end), '>', 1)->count();
        $bills = Invoice::where('kind', 'job')->where('total', '>', 0)->whereBetween('date', [$m->toDateString(), $end->toDateString()]);
        $rt = Rating::whereHas('job');

        return ['month' => $m->format('Y-m'), 'revenue' => $rev, 'growth' => $prev > 0 ? round(($rev - $prev) / $prev * 100, 1) : null, 'vehicles' => $jobs($m, $end)->count(),
            'avg_bill' => round((float) $bills->avg('total')), 'repeat' => $ids->count() ? (int) round($repeat / $ids->count() * 100) : 0,
            'reviews' => Invoice::whereBetween('review_clicked_at', [$m, $end])->count(), 'rating' => round((float) (clone $rt)->avg('stars'), 1), 'ratings' => $rt->count(),
            'week' => $days, 'months' => $months, 'reports' => Reports::ALL];
    }

    public function download(Request $r, string $key, string $format)
    {
        abort_unless(isset(Reports::ALL[$key]), 404);
        $d = $r->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        $from = Carbon::parse($d['from'])->startOfDay();
        $to = Carbon::parse($d['to'])->endOfDay();
        abort_if($from->diffInDays($to) > 800, 422, 'Ek baar me 2 saal tak ka report.');
        [$cols, $rows] = Reports::build($key, $from, $to);
        $title = Reports::ALL[$key];
        $file = $key.'-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d');
        if ($format === 'xlsx') {
            return response(Xlsx::make($title, $cols, $rows), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => "attachment; filename=\"$file.xlsx\""]);
        }
        abort_if(count($rows) > 1500, 422, 'PDF ke liye 1500 line tak. Kam din chuniye ya Excel download karein.');

        return Pdf::loadView('pdf.table', ['title' => $title, 'sub' => BranchContext::branch()->name.' · '.$from->format('d M Y').' – '.$to->format('d M Y'), 'shop' => Setting::get('business_name'), 'columns' => $cols, 'rows' => $rows])
            ->setPaper('a4', count($cols) > 7 ? 'landscape' : 'portrait')->download("$file.pdf");
    }
}
