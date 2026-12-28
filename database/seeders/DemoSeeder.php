<?php

namespace Database\Seeders;

use App\Http\Controllers\AmcController;
use App\Models\AmcContract;
use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Message;
use App\Models\Package;
use App\Models\Service;
use App\Models\Setting;
use App\Models\StaffRequest;
use App\Models\StockItem;
use App\Models\StockMove;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Billing;
use App\Services\JobFlow;
use App\Services\WhatsApp;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sample shop with about five months of history. Phone numbers start with 5, which no Indian mobile does,
 * so nobody real can be messaged. Runs once; `php artisan crm:clear-demo` removes everything it made.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Customer::exists() || DB::table('settings')->where('key', 'demo')->exists()) {
            return;
        }
        mt_srand(2841);
        $b = Branch::first();
        $b->update(['address' => 'Sector 12, Dwarka, New Delhi', 'phone' => '5000000000']);
        BranchContext::set($b->id);
        foreach (['demo' => '1', 'gstin' => '07XXXXX0000X1Z5', 'upi_id' => 'beuniques2.demo@upi', 'google_review' => 'https://g.page/beuniques2', 'instagram' => 'https://instagram.com/beuniques2', 'facebook' => 'https://facebook.com/beuniques2', 'incentive_qc' => '5'] as $k => $v) {
            Setting::updateOrCreate(['key' => $k], ['value' => $v]);
        }
        $real = now();
        try {
            Setting::put('price_mode', 'list'); // the sample jobs are billed from the price list
            DB::transaction(fn () => $this->fill($b, $real));
        } finally {
            Setting::where('key', 'price_mode')->delete();
            Carbon::setTestNow();
            BranchContext::set(null);
        }
    }

    private function fill(Branch $b, Carbon $real): void
    {
        $svc = Service::all()->keyBy('name');
        $staff = [];
        foreach ([['Aman', 'washer', 'Washer', 14000, 2], ['Sahil', 'washer', 'Detailer', 18000, 3], ['Vikas', 'manager', 'QC / supervisor', 24000, null], ['Rinku', 'washer', 'Washer', 13000, 1],
            ['Manoj', 'washer', 'Washer', 13000, 4], ['Pinky', 'front_desk', 'Front desk', 16000, null]] as $i => [$n, $r, $t, $sal, $bay]) {
            $staff[$n] = User::create(['branch_id' => $b->id, 'name' => $n, 'mobile' => '50000001'.str_pad($i + 1, 2, '0', STR_PAD_LEFT), 'role' => $r, 'job_title' => $t, 'base_salary' => $sal, 'bay' => $bay]);
        }

        foreach ([ // name, unit, use unit, factor, per job, cost, reorder level, services
            ['Foam shampoo', 'L', 'ml', 1000, 120, 150, 10, ['Foam wash', 'Full detailing']], ['Tyre polish', 'L', 'ml', 1000, 40, 300, 5, ['Tyre polish', 'Foam wash', 'Full detailing']],
            ['Dashboard spray', 'L', 'ml', 1000, 30, 300, 4, ['Interior vacuum', 'Full detailing']], ['Ceramic coat kit', 'kit', 'kit', 1, 1, 2400, 2, ['Ceramic coating']],
            ['Microfiber cloth', 'pc', 'pc', 1, 0.1, 60, 45, ['Foam wash', 'Wax polish', 'Full detailing', 'Interior vacuum']], ['Wax', 'kg', 'g', 1000, 60, 900, 1, ['Wax polish']],
        ] as [$n, $u, $uu, $f, $q, $c, $re, $s]) {
            StockItem::create(['branch_id' => $b->id, 'name' => $n, 'unit' => $u, 'use_unit' => $uu, 'factor' => $f, 'use_per_job' => $q, 'cost_per_unit' => $c, 'reorder_level' => $re, 'stock' => 0])->services()->attach($svc->whereIn('name', $s)->pluck('id'));
        }
        $items = StockItem::with('services')->get();

        $start = $real->copy()->subDays(150)->startOfDay();
        $first = ['Ankit Verma', 'Neha Gupta', 'Ravi Sharma', 'Karan Malhotra', 'Pooja Jain', 'Sunil Rao', 'Deepak Yadav', 'Rahul Mehta', 'Sahil Arora', 'Vivek Singh', 'Amit Kumar', 'Raj Khanna', 'Simran Kaur', 'Priya Nair', 'Arjun Das', 'Meera Iyer', 'Nikhil Bansal', 'Kavita Joshi', 'Imran Khan', 'Rohan Kapoor'];
        $last = ['Verma', 'Gupta', 'Sharma', 'Singh', 'Jain', 'Rao', 'Yadav', 'Mehta', 'Arora', 'Bansal', 'Khan', 'Das'];
        $given = ['Anil', 'Suresh', 'Tarun', 'Gaurav', 'Manish', 'Asha', 'Ritu', 'Sneha', 'Varun', 'Harsh', 'Ishita', 'Mohit', 'Pankaj', 'Divya', 'Farhan', 'Geeta', 'Lokesh', 'Nisha', 'Omkar', 'Tanvi'];
        while (count($first) < 150) {
            $n = $given[array_rand($given)].' '.$last[array_rand($last)];
            in_array($n, $first) || $first[] = $n;
        }
        $cars = [['Honda City', 'sedan'], ['Hyundai i20', 'hatch'], ['Hyundai Creta', 'suv'], ['Mahindra XUV700', 'suv'], ['Maruti Baleno', 'hatch'], ['Toyota Fortuner', 'suv'], ['Honda Activa', 'bike'], ['Maruti Swift', 'hatch'], ['Tata Nexon', 'suv'], ['Hyundai Verna', 'sedan'], ['Mahindra Thar', 'suv'], ['Royal Enfield Classic', 'bike']];
        $plates = ['DL3CAB4521', 'UP16BT3302', 'DL7CR9090', 'DL1CZ5521', 'DL5CM1212', 'HR26DK1190', 'UP14CK8812', 'DL9CAK2210', 'DL2CAX0090', 'HR51BQ7007'];
        $vehicles = [];
        foreach ($first as $i => $n) {
            $c = Customer::create(['name' => $n, 'mobile' => '51'.str_pad($i + 1, 8, '0', STR_PAD_LEFT), 'tags' => $i % 17 === 3 ? ['VIP'] : null, 'notes' => $i === 0 ? 'Seat covers leather · prefers Aman' : null]);
            $c->forceFill(['created_at' => $start->copy()->addDays((int) ($i * 0.98))])->save();
            [$m, $t] = $i < count($cars) ? $cars[$i] : $cars[mt_rand(0, 11)];
            $vehicles[] = Vehicle::create(['customer_id' => $c->id, 'number' => $plates[$i] ?? ['DL', 'HR', 'UP'][$i % 3].mt_rand(10, 99).chr(65 + $i % 26).chr(65 + ($i * 7) % 26).mt_rand(1000, 9999), 'model' => $m, 'type' => $t, 'color' => ['White', 'Silver', 'Grey', 'Red', 'Black'][$i % 5]]);
        }
        $fleet = [];
        foreach ([['Metro Cabs Pvt Ltd', 18, 'Weekly wash + monthly interior', 'weekly', 240000, 8, 12], ['Sunrise School buses', 6, 'Fortnightly wash', 'fortnightly', 96000, 7, 12], ['Dr. Mehta (personal)', 2, 'Monthly detailing + ceramic top-up', 'monthly', 28000, 11, 12], ['City Hotel', 4, 'Weekly wash', 'weekly', 110000, 13, 12]] as $i => $f) {
            $fleet[] = [Customer::create(['name' => $f[0], 'mobile' => '520000000'.$i, 'type' => 'b2b', 'tags' => ['Fleet']]), $f];
        }

        // Past days: written straight to the tables, as if the shop had been running.
        $washers = [$staff['Aman'], $staff['Sahil'], $staff['Rinku'], $staff['Manoj']];
        $stock = $items->keyBy('id')->map(fn () => 0.0);
        for ($day = $start->copy(), $k = 0; $day->lt($real->copy()->startOfDay()); $day->addDay(), $k++) {
            $weekend = $day->isWeekend();
            $known = array_slice($vehicles, 0, max(8, (int) (count($vehicles) * ($k + 8) / 150)));
            $count = min(count($known), (int) round((5 + $k / 40 + mt_rand(0, 3)) * ($weekend ? 1.6 : 1)));
            foreach ((array) array_rand($known, $count) as $x) {
                if ($x < 5 && mt_rand(0, 2)) { // the first few customers get their history from the design below
                    continue;
                }
                $this->pastJob($day->copy()->setTime(mt_rand(9, 16), mt_rand(0, 59)), $known[$x], $svc, $washers, $staff['Vikas'], $items, $stock, $b);
            }
            foreach ($staff as $n => $u) {
                $r = mt_rand(1, 100);
                if ($day->dayOfWeek === 2) { // weekly off
                    continue;
                }
                $status = $r <= 4 ? 'leave' : ($r <= 10 ? 'late' : 'present');
                $in = $day->copy()->setTime(8, 45)->addMinutes($status === 'late' ? mt_rand(35, 60) : mt_rand(0, 22));
                Attendance::create(['user_id' => $u->id, 'date' => $day->toDateString(), 'status' => $status] + ($status === 'leave' ? [] : ['in_at' => $in, 'out_at' => $day->copy()->setTime(19, mt_rand(0, 20))]));
            }
            if ($day->day === 1) {
                foreach ([['Rent', 60000], ['Electricity', 21000 + mt_rand(0, 3000)], ['Water', 17000 + mt_rand(0, 2000)]] as [$h, $a]) {
                    Expense::create(['branch_id' => $b->id, 'head' => $h, 'amount' => $a, 'date' => $day->toDateString()]);
                }
            }
        }
        foreach ($items as $i) {
            $left = ['Foam shampoo' => 4, 'Tyre polish' => 9, 'Dashboard spray' => 6, 'Ceramic coat kit' => 5, 'Microfiber cloth' => 40, 'Wax' => 1.5][$i->name];
            $bought = round($stock[$i->id] + $left, 3);
            $i->moves()->create(['type' => 'purchase', 'qty' => $bought, 'cost' => round($bought * $i->cost_per_unit), 'date' => $start->toDateString(), 'supplier' => 'Demo Auto Care']);
            $i->update(['stock' => $left]);
        }

        // Packages sold, as in the design.
        $pk = Package::all()->keyBy('name');
        foreach ([[0, 'Gold Pack', 70, 8], [2, 'Silver Pack', 55, 4], [3, 'Platinum Monthly', 10, 3], [4, 'Silver Pack', 85, 5], [6, 'Bike Pack', 30, 3], [9, 'Gold Pack', 20, 1], [12, 'Silver Pack', 12, 1]] as [$c, $p, $ago, $used]) {
            Carbon::setTestNow($real->copy()->subDays($ago)->setTime(12, 0));
            $inv = Billing::sellPackage(Customer::find($vehicles[$c]->customer_id), $pk[$p], ['upi', 'cash'][$c % 2]);
            $foam = $inv->customerPackage->items()->first();
            $foam->update(['used' => $used]);
        }
        Carbon::setTestNow();

        foreach ($fleet as [$c, $f]) {
            $s = $real->copy()->subMonthsNoOverflow($f[5])->startOfDay();
            $a = AmcContract::create(['branch_id' => $b->id, 'number' => ['Metro Cabs Pvt Ltd' => 14, 'Sunrise School buses' => 11, 'Dr. Mehta (personal)' => 9, 'City Hotel' => 6][$f[0]], 'customer_id' => $c->id, 'plan' => $f[2], 'vehicles' => $f[1], 'frequency' => $f[3],
                'value' => $f[4], 'starts_on' => $s, 'ends_on' => $s->copy()->addMonthsNoOverflow(12)->subDay(), 'billing' => 'quarterly', 'kit' => 'Waterless + foam', 'team' => [$staff['Aman']->id, $staff['Rinku']->id]]);
            AmcController::schedule($a);
            foreach ($a->visits()->where('visit_at', '<', today())->get() as $v) {
                $abs = mt_rand(0, 4) === 0 ? 1 : 0;
                $v->update(['status' => 'done', 'cars_done' => $f[1] - $abs, 'cars_absent' => $abs, 'user_id' => $staff['Aman']->id]);
            }
            for ($q = $s->copy(); $q->lt(today()) && $q->lt($a->ends_on); $q->addMonthsNoOverflow(3)) {
                if ($q->gte($start)) {
                    Carbon::setTestNow($q->copy()->setTime(11, 0));
                    $inv = Billing::amc($a);
                    Billing::pay($inv, $inv->total, 'bank');
                }
            }
            Carbon::setTestNow();
        }
        DB::table('counters')->updateOrInsert(['key' => 'amc'], ['value' => 14]);

        $this->today($b, $real, $svc, $vehicles, $staff);

        StaffRequest::create(['user_id' => $staff['Aman']->id, 'type' => 'advance', 'from_date' => $real->copy()->startOfMonth()->toDateString(), 'amount' => 2000, 'reason' => 'Ghar ka kaam', 'status' => 'approved']);
        StaffRequest::create(['user_id' => $staff['Rinku']->id, 'type' => 'leave', 'from_date' => $real->copy()->addDays(3)->toDateString(), 'to_date' => $real->copy()->addDays(4)->toDateString(), 'reason' => 'Shaadi me jaana hai']);
    }

    private function pastJob(Carbon $at, Vehicle $v, $svc, array $washers, User $qc, $items, $stock, Branch $b): void
    {
        $r = mt_rand(1, 100);
        $names = $v->type === 'bike' ? ($r > 85 ? ['Foam wash', 'Tyre polish'] : ['Foam wash'])
            : ($r <= 50 ? ['Foam wash'] : ($r <= 75 ? ['Foam wash', 'Interior vacuum'] : ($r <= 85 ? ['Foam wash', 'Interior vacuum', 'Tyre polish'] : ($r <= 93 ? ['Wax polish'] : ($r <= 97 ? ['Full detailing'] : ['Ceramic coating'])))));
        $det = array_intersect($names, ['Wax polish', 'Full detailing', 'Ceramic coating']) !== [];
        $w = $det ? $washers[1] : $washers[[0, 0, 1, 2, 2, 3][mt_rand(0, 5)]];
        $ready = $at->copy()->addMinutes($det ? mt_rand(70, 150) : mt_rand(28, 55));
        $out = $ready->copy()->addMinutes(mt_rand(5, 60));
        $n = 1 + (int) DB::table('counters')->where('key', 'job')->value('value');
        DB::table('counters')->updateOrInsert(['key' => 'job'], ['value' => max($n, 1900)]);
        $n = max($n, 1900);
        $job = JobSheet::create(['branch_id' => $b->id, 'number' => $n, 'customer_id' => $v->customer_id, 'vehicle_id' => $v->id, 'stage' => 'delivered', 'stage_at' => $out, 'received_at' => $at, 'ready_at' => $ready, 'delivered_at' => $out,
            'bay' => $w->bay, 'washer_id' => $w->id, 'qc_by' => $qc->id, 'incentive' => $det ? 150 : 25, 'stock_deducted' => true, 'public_token' => Str::random(24),
            'checklist' => array_fill_keys(JobSheet::WORK_CHECKLIST, true), 'qc_checklist' => array_fill_keys(JobSheet::QC_CHECKLIST, true)]);
        $sum = 0;
        $lines = [];
        foreach ($names as $x) {
            $price = $svc[$x]->priceFor($v->type);
            $sum += $price;
            $lines[] = ['job_sheet_id' => $job->id, 'service_id' => $svc[$x]->id, 'name' => $svc[$x]->labelFor($v->type), 'price' => $price];
        }
        DB::table('job_services')->insert($lines);
        DB::table('job_stage_logs')->insert(array_map(fn ($s) => ['job_sheet_id' => $job->id, 'stage' => $s[0], 'at' => $s[1], 'user_id' => $w->id], [['received', $at], ['washing', $at->copy()->addMinutes(4)], ['qc', $ready->copy()->subMinutes(4)], ['ready', $ready], ['delivered', $out]]));
        $products = $moves = [];
        foreach ($items as $i) {
            if ($i->services->whereIn('name', $names)->isNotEmpty()) {
                $cost = $i->costOf($i->use_per_job);
                $qty = $i->use_per_job / $i->factor;
                $stock[$i->id] += $qty;
                $products[] = ['job_sheet_id' => $job->id, 'stock_item_id' => $i->id, 'qty' => $i->use_per_job, 'cost' => $cost];
                $moves[] = ['stock_item_id' => $i->id, 'job_sheet_id' => $job->id, 'type' => 'use', 'qty' => -$qty, 'cost' => $cost, 'date' => $at->toDateString()];
            }
        }
        DB::table('job_products')->insert($products);
        StockMove::insert($moves);
        $t = Billing::totals($sum);
        $num = 1 + (int) DB::table('counters')->where('key', 'invoice')->value('value');
        DB::table('counters')->updateOrInsert(['key' => 'invoice'], ['value' => $num]);
        $inv = Invoice::create($t + ['branch_id' => $b->id, 'number' => $num, 'customer_id' => $v->customer_id, 'job_sheet_id' => $job->id, 'kind' => 'job', 'date' => $at->toDateString(), 'public_token' => $job->public_token,
            'paid' => $t['total'], 'status' => 'paid', 'sent_via' => ['whatsapp'], 'review_clicked_at' => mt_rand(1, 14) === 1 ? $out : null]);
        DB::table('invoice_lines')->insert(array_map(fn ($l) => ['invoice_id' => $inv->id, 'name' => $l['name'], 'amount' => $l['price']], $lines));
        DB::table('payments')->insert(['invoice_id' => $inv->id, 'branch_id' => $b->id, 'amount' => $t['total'], 'mode' => ['upi', 'upi', 'upi', 'cash', 'card'][mt_rand(0, 4)], 'paid_at' => $out]);
        if (mt_rand(1, 5) === 1) {
            DB::table('ratings')->insert(['job_sheet_id' => $job->id, 'stars' => [5, 5, 5, 5, 4, 4, 3][mt_rand(0, 6)], 'created_at' => $out]);
        }
        $v->update(['last_visit_at' => $at, 'next_due_at' => $at->copy()->addDays($svc->whereIn('name', $names)->min('remind_days'))->toDateString()]);
    }

    /** Today runs through the real job flow, so every screen has something in each stage. */
    private function today(Branch $b, Carbon $real, $svc, array $vehicles, array $staff): void
    {
        $sod = $real->copy()->startOfDay();
        foreach ([['Aman', 8, 52, 'present'], ['Sahil', 9, 1, 'present'], ['Vikas', 8, 45, 'present'], ['Rinku', 9, 34, 'late'], ['Pinky', 9, 0, 'present']] as [$n, $h, $m, $s]) {
            Attendance::create(['user_id' => $staff[$n]->id, 'date' => $sod->toDateString(), 'status' => $s, 'in_at' => $sod->copy()->setTime($h, $m)]);
        }
        Attendance::create(['user_id' => $staff['Manoj']->id, 'date' => $sod->toDateString(), 'status' => 'leave']);

        $desk = $staff['Pinky'];
        // vehicle, services, washer, final stage, minutes ago, photo labels, paid by
        foreach ([
            [5, ['Foam wash', 'Interior vacuum'], 'Aman', 'delivered', 250, [], 'upi'], [10, ['Foam wash'], 'Rinku', 'delivered', 220, [], 'cash'], [11, ['Foam wash'], 'Rinku', 'delivered', 200, [], 'upi'], [13, ['Wax polish'], 'Sahil', 'delivered', 190, [], 'upi'],
            [4, ['Foam wash'], 'Aman', 'delivered', 160, ['Before · front', 'After · shine'], 'upi'], [1, ['Foam wash'], 'Aman', 'ready', 95, ['Before · front', 'After · shine'], null], [3, ['Wax polish'], 'Sahil', 'ready', 110, ['After · shine'], 'cash'],
            [15, ['Ceramic coating'], 'Sahil', 'qc', 150, ['Before · front', 'Foam stage'], null], [14, ['Foam wash', 'Interior vacuum'], 'Sahil', 'detailing', 60, ['Before · front', 'Foam stage'], null], [8, ['Interior vacuum'], 'Sahil', 'detailing', 40, ['Before · front'], null],
            [0, ['Foam wash', 'Interior vacuum', 'Tyre polish'], 'Aman', 'washing', 30, ['Before · front', 'Before · rear', 'Before · left', 'Foam stage'], null], [6, ['Foam wash'], 'Rinku', 'washing', 14, ['Before · front'], null],
            [7, ['Foam wash'], 'Aman', 'received', 9, ['Before · front'], null], [9, ['Full detailing'], null, 'received', 5, [], null],
        ] as [$x, $names, $w, $final, $ago, $photos, $pay]) {
            $v = $vehicles[$x];
            $at = $real->copy()->subMinutes($ago);
            Carbon::setTestNow($at);
            $job = JobFlow::create(['vehicle_number' => $v->number, 'services' => $svc->whereIn('name', $names)->pluck('id')->all(), 'washer_id' => $w ? $staff[$w]->id : null, 'bay' => $w ? $staff[$w]->bay : null, 'use_package' => $x === 0, 'km' => mt_rand(8, 90) * 1000,
                'fuel' => '½ tank', 'damages' => $x === 0 ? ['Scratch – rear bumper', 'Dent – left door'] : [], 'belongings' => $x === 0 ? 'Umbrella, charger' : null, 'notes' => $x === 0 ? 'Seat covers dhyan se' : null, 'promise_at' => $at->copy()->addMinutes(75)], $desk);
            foreach ($photos as $l) {
                $path = 'photos/demo/'.Str::slug($l).'.jpg';
                Storage::exists($path) || Storage::put($path, $this->picture($l));
                $job->photos()->create(['label' => $l, 'path' => $path, 'user_id' => $job->washer_id]);
            }
            $path = array_slice(['washing', 'detailing', 'qc', 'ready', 'delivered'], 0, 1 + (int) array_search($final, ['washing', 'detailing', 'qc', 'ready', 'delivered'], true));
            if ($final !== 'received') {
                $step = $ago * 0.7 / count($path);
                foreach ($path as $i => $s) {
                    Carbon::setTestNow($at->copy()->addMinutes((int) (3 + $step * $i)));
                    $job = JobFlow::move($job, $s, $s === 'ready' ? $staff['Vikas'] : ($w ? $staff[$w] : $desk));
                    if ($s === 'qc' && $final !== 'qc') {
                        $job->update(['qc_checklist' => array_fill_keys(JobSheet::QC_CHECKLIST, true), 'checklist' => array_fill_keys(JobSheet::WORK_CHECKLIST, true)]);
                    }
                }
            }
            if ($final === 'washing') {
                $job->update(['checklist' => ['Pre-rinse' => true, 'Foam & contact wash' => true] + $job->checklist]);
            }
            if ($pay && ($inv = Invoice::where('job_sheet_id', $job->id)->first()) && $inv->due() > 0) {
                Billing::pay($inv, $inv->due(), $pay, $desk);
            }
        }
        Carbon::setTestNow();
        Message::where('status', 'pending')->orderBy('id')->get()->each(fn ($m) => $m->created_at->lt($real->copy()->subMinutes(12)) ? WhatsApp::markSent($m) : null);

        $slot = function (int $days, int $hour, int $x, ?string $s) use ($b, $sod, $svc, $vehicles) {
            $v = $vehicles[$x];
            Appointment::create(['branch_id' => $b->id, 'customer_id' => $v->customer_id, 'name' => $v->customer->name, 'mobile' => $v->customer->mobile, 'vehicle_number' => $v->number, 'vehicle_model' => $v->model, 'vehicle_type' => $v->type,
                'service_id' => $s ? $svc[$s]->id : null, 'starts_at' => $sod->copy()->addDays($days)->setTime($hour, 0), 'public_token' => Str::random(24), 'status' => $sod->copy()->addDays($days)->setTime($hour, 0)->isPast() ? 'arrived' : 'booked', 'source' => $x % 2 ? 'link' : 'crm']);
        };
        foreach ([[0, 9, 5], [0, 11, 4], [0, 14, 13], [0, 17, 16], [1, 10, 2], [1, 12, 17], [2, 16, 18], [2, 11, 19], [3, 9, 20], [3, 10, 21], [3, 11, 22], [3, 12, 23], [3, 14, 24], [4, 10, 25], [5, 15, 26]] as [$d, $h, $x]) {
            $slot($d, $h, $x, 'Foam wash');
        }
    }

    /** Simple drawn car, so the photo screens are not empty. */
    private function picture(string $label): string
    {
        [$w, $h] = [960, 640];
        $im = imagecreatetruecolor($w, $h);
        imageantialias($im, true);
        [$a, $z] = str_contains($label, 'After') ? [[120, 208, 245], [22, 92, 170]] : (str_contains($label, 'Foam') ? [[150, 185, 220], [60, 105, 150]] : [[140, 130, 112], [82, 74, 60]]);
        for ($y = 0; $y < $h; $y++) {
            $c = array_map(fn ($p, $q) => (int) ($p + ($q - $p) * $y / $h), $a, $z);
            imageline($im, 0, $y, $w, $y, imagecolorallocate($im, ...$c));
        }
        [$body, $dark, $glass, $black, $rim, $white] = array_map(fn ($c) => imagecolorallocate($im, ...$c), [[84, 164, 232], [27, 78, 138], [214, 236, 250], [28, 28, 30], [190, 196, 204], [255, 255, 255]]);
        imagefilledpolygon($im, [300, 330, 390, 230, 590, 230, 690, 330], $body);
        imagefilledpolygon($im, [340, 326, 402, 252, 482, 252, 482, 326], $glass);
        imagefilledpolygon($im, [500, 326, 500, 252, 580, 252, 648, 326], $glass);
        imagefilledpolygon($im, [190, 350, 300, 326, 700, 326, 790, 356, 796, 420, 186, 420], $body);
        imagefilledrectangle($im, 186, 404, 796, 424, $dark);
        foreach ([320, 660] as $x) {
            imagefilledellipse($im, $x, 422, 104, 104, $black);
            imagefilledellipse($im, $x, 422, 52, 52, $rim);
        }
        if (str_contains($label, 'Foam')) {
            foreach ([[250, 290, 130], [420, 200, 90], [560, 380, 110], [720, 300, 150], [380, 400, 80]] as [$x, $y, $d]) {
                imagefilledellipse($im, $x, $y, $d, $d, imagecolorallocatealpha($im, 255, 255, 255, 30));
            }
        }
        ob_start();
        imagejpeg($im, null, 82);

        return ob_get_clean();
    }
}
