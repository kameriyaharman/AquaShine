<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\AmcVisit;
use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Rating;
use App\Models\StaffRequest;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Finance;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $r)
    {
        $d = $r->validate(['date' => 'nullable|date']);
        $day = Carbon::parse($d['date'] ?? 'today')->startOfDay();
        $end = $day->copy()->endOfDay();
        $branch = BranchContext::branch();
        $jobs = fn (Carbon $a, Carbon $b) => JobSheet::whereNotIn('stage', ['draft', 'cancelled'])->whereBetween('received_at', [$a, $b]);
        $today = $jobs($day, $end)->with('services', 'vehicle')->get();
        $active = JobSheet::with('services', 'vehicle', 'washer')->whereIn('stage', ['received', 'washing', 'detailing', 'qc', 'ready'])->orderByDesc('stage_at')->get();

        $hours = [];
        for ($h = $branch->open_hour; $h < $branch->close_hour; $h++) {
            $hours[$h] = 0;
        }
        foreach ($today as $j) {
            $h = $j->received_at->hour;
            $hours[$h] = ($hours[$h] ?? 0) + 1;
        }
        ksort($hours);

        $pay = Payment::with('invoice')->whereBetween('paid_at', [$day, $end])->get();
        $byMode = [];
        foreach ($pay as $p) {
            $k = $p->invoice?->kind === 'package' ? 'Pkg' : ['upi' => 'UPI', 'cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank'][$p->mode];
            $byMode[$k] = ($byMode[$k] ?? 0) + $p->amount;
        }

        $booked = (int) Appointment::whereDate('starts_at', $day)->whereIn('status', ['booked', 'arrived'])->sum('cars');
        $capacity = ($branch->close_hour - $branch->open_hour) * $branch->cars_per_hour;
        $staff = User::where('branch_id', $branch->id)->where('active', true)->where('role', '!=', 'owner')->pluck('id');
        $att = Attendance::whereIn('user_id', $staff)->whereDate('date', $day)->pluck('status')->countBy();
        $week = [today()->toDateString(), today()->addDays(7)->toDateString()];
        $endingPackages = CustomerPackage::with('customer', 'package', 'items')->where('expires_on', '>=', today())->get()->filter(fn ($c) => $c->status() === 'Renewal due')->values();
        $amcDue = AmcContract::whereBetween('ends_on', [today()->toDateString(), today()->addDays(30)->toDateString()])->count();
        $nextAmc = AmcVisit::with('contract.customer')->whereHas('contract')->where('status', 'scheduled')->where('visit_at', '>=', today())->orderBy('visit_at')->first();
        $low = StockItem::whereColumn('stock', '<=', 'reorder_level')->orderByRaw('stock / nullif(reorder_level, 0)')->first();
        $msgs = Message::where('branch_id', $branch->id)->where('status', 'sent')->whereBetween('sent_at', [$day, $end]);
        $tpl = (clone $msgs)->selectRaw('template, count(*) c')->groupBy('template')->pluck('c', 'template');
        $month = $day->copy()->startOfMonth();
        $revenue = Finance::revenue($month, $end);
        $cost = Finance::productCost($month, $end);
        $ratings = Rating::whereHas('job');
        $p = $endingPackages->first();

        return [
            'vehicles' => $today->count(), 'vehicles_yesterday' => $jobs($day->copy()->subDay(), $end->copy()->subDay())->count(),
            'in_bay' => $active->whereIn('stage', ['washing', 'detailing', 'qc'])->count(), 'ready' => $active->where('stage', 'ready')->count(),
            'revenue' => $pay->sum('amount'), 'modes' => (object) $byMode,
            'appointments' => $booked, 'slots_free' => max(0, $capacity - $booked),
            'renewals' => $endingPackages->count() + $amcDue,
            'staff' => ['present' => ($att['present'] ?? 0) + ($att['late'] ?? 0), 'total' => $staff->count(), 'late' => $att['late'] ?? 0, 'leave' => $att['leave'] ?? 0],
            'hours' => collect($hours)->map(fn ($c, $h) => ['hour' => $h, 'count' => $c])->values(),
            'services' => $today->flatMap->services->countBy('name')->sortDesc()->take(6)->map(fn ($c, $n) => ['name' => $n, 'count' => $c])->values(),
            'live' => $active->take(5)->map(fn ($j) => ['id' => $j->id, 'plate' => $j->vehicle->plate, 'service' => $j->serviceNames(), 'staff' => $j->washer?->name, 'stage' => $j->stage])->values(),
            'alerts' => [
                'next_visit' => Vehicle::whereBetween('next_due_at', $week)->distinct()->count('customer_id'),
                'package' => $p ? $p->customer->name.' · '.($p->left() === null || $p->left() > 1 ? 'expires '.$p->expires_on->format('d M') : $p->left().' wash left') : null,
                'amc' => $nextAmc ? $nextAmc->contract->customer->name.' · '.$nextAmc->contract->vehicles.' cars · '.$nextAmc->visit_at->format('D d M') : null,
                'stock' => $low ? $low->name.' · '.round($low->stock, 2).' '.$low->unit.' left' : null,
            ],
            'whatsapp' => ['received' => $tpl['received'] ?? 0, 'ready' => $tpl['ready'] ?? 0, 'photos' => (int) (clone $msgs)->sum('photos'),
                'bills' => ($tpl['ready'] ?? 0) + ($tpl['invoice'] ?? 0), 'reviews' => Invoice::whereBetween('review_clicked_at', [$day, $end])->count(),
                'pending' => Message::where('branch_id', $branch->id)->where('status', 'pending')->count()],
            'month' => ['revenue' => $revenue, 'product_cost' => $cost, 'product_pct' => $revenue > 0 ? round($cost / $revenue * 100, 1) : 0,
                'new_customers' => Customer::where('created_at', '>=', $month)->count(), 'rating' => round((float) (clone $ratings)->avg('stars'), 1), 'ratings' => $ratings->count()],
        ];
    }

    /** Bell menu: things someone has to act on. */
    public function alerts(Request $r)
    {
        $u = $r->user();
        $b = BranchContext::branch()->id;
        $out = [];
        $add = function (int $n, string $text, string $to) use (&$out) {
            if ($n > 0) {
                $out[] = ['count' => $n, 'text' => $text, 'to' => $to];
            }
        };
        $add(Message::where('branch_id', $b)->where('status', 'pending')->count(), 'WhatsApp message bhejne baaki', '/whatsapp');
        $add(Message::where('branch_id', $b)->where('status', 'failed')->where('created_at', '>', now()->subDays(3))->count(), 'WhatsApp message fail hue', '/whatsapp?status=failed');
        $add(JobSheet::where('stage', 'ready')->count(), 'gaadi pickup ke liye ready', '/board');
        $add(Invoice::where('status', '!=', 'paid')->count(), 'unpaid bill', '/billing?status=unpaid');
        if ($u->canOpen('staff')) {
            $add(StaffRequest::where('status', 'pending')->whereHas('user', fn ($q) => $q->where('branch_id', $b))->count(), 'staff request approve karni hai', '/staff-attendance');
        }
        if ($u->canOpen('stock')) {
            $add(StockItem::whereColumn('stock', '<=', 'reorder_level')->count(), 'item ka stock kam hai', '/stock');
        }

        return $out;
    }

    public function search(Request $r)
    {
        $q = trim($r->validate(['q' => 'required|string|max:60'])['q']);
        $like = '%'.addcslashes($q, '%_\\').'%';
        $plate = '%'.(Vehicle::normalize($q) ?: '-').'%';
        $num = (int) substr(preg_replace('/\D/', '', $q), 0, 12);
        $out = [];
        $jobs = JobSheet::with('vehicle', 'customer')->where('stage', '!=', 'cancelled')
            ->where(fn ($w) => $w->whereHas('vehicle', fn ($v) => $v->where('number', 'like', $plate))->when(preg_match('/^#?j?-?\d+$/i', $q), fn ($x) => $x->orWhere('number', $num)))
            ->latest('id')->limit(5)->get();
        foreach ($jobs as $j) {
            $out[] = ['type' => 'Job', 'title' => $j->code().' · '.$j->vehicle->plate, 'sub' => $j->customer->name.' · '.$j->stage, 'to' => '/jobs/'.$j->id];
        }
        if (preg_match('/^(inv)?-?\d+$/i', $q)) {
            foreach (Invoice::with('customer')->where('number', $num)->limit(3)->get() as $i) {
                $out[] = ['type' => 'Bill', 'title' => $i->code(), 'sub' => $i->customer->name.' · ₹'.number_format($i->total), 'to' => '/billing?id='.$i->id];
            }
        }
        foreach (Customer::where('name', 'like', $like)->orWhere('mobile', 'like', $like)->orWhereHas('vehicles', fn ($v) => $v->where('number', 'like', $plate))->limit(6)->get() as $c) {
            $out[] = ['type' => 'Customer', 'title' => $c->name, 'sub' => $c->mobile, 'to' => '/customers?id='.$c->id];
        }

        return $out;
    }
}
