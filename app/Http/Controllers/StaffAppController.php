<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\AmcVisit;
use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\JobSheet;
use App\Models\Rating;
use App\Models\Setting;
use App\Models\StaffRequest;
use App\Services\Payroll;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Everything the staff app shows about the signed-in person. */
class StaffAppController extends Controller
{
    private function mine(Request $r)
    {
        return JobSheet::with('vehicle', 'services')->where('washer_id', $r->user()->id);
    }

    private function row(JobSheet $j): array
    {
        return ['id' => $j->id, 'plate' => $j->vehicle->plate, 'model' => $j->vehicle->model, 'service' => $j->serviceNames(), 'stage' => $j->stage, 'bay' => $j->bay, 'in' => $j->received_at];
    }

    public function home(Request $r)
    {
        $u = $r->user();
        $active = $this->mine($r)->whereIn('stage', ['received', 'washing', 'detailing', 'qc'])->orderBy('received_at')->get();
        $next = Appointment::with('service')->where('status', 'booked')->where('starts_at', '>=', now())->orderBy('starts_at')->first();
        $contracts = AmcContract::with('customer')->get()->filter(fn ($c) => in_array($u->id, $c->team ?? []))->keyBy('id');
        $visits = AmcVisit::whereIn('amc_contract_id', $contracts->keys())->where('status', 'scheduled')->whereBetween('visit_at', [today(), today()->addDay()->endOfDay()])->orderBy('visit_at')->get();

        return ['attendance' => Attendance::where('user_id', $u->id)->whereDate('date', today())->first(), 'jobs_today' => $this->mine($r)->whereDate('received_at', today())->whereNotIn('stage', ['draft', 'cancelled'])->count(),
            'pending' => $active->count(), 'incentive' => (float) JobSheet::where('washer_id', $u->id)->whereDate('ready_at', today())->sum('incentive'), 'jobs' => $active->map(fn ($j) => $this->row($j)),
            'next' => $next ? ['at' => $next->starts_at, 'name' => strtok($next->name, ' '), 'vehicle' => $next->vehicle_model ?: $next->plate, 'service' => $next->service?->name] : null,
            'amc' => $visits->map(fn ($v) => ['id' => $v->id, 'at' => $v->visit_at, 'client' => $contracts[$v->amc_contract_id]->customer->name, 'cars' => $contracts[$v->amc_contract_id]->vehicles, 'plan' => $contracts[$v->amc_contract_id]->plan])];
    }

    public function jobs(Request $r)
    {
        // Supervisors look after every car in the branch, washers only their own.
        $q = $r->user()->canOpen('jobs') ? JobSheet::with('vehicle', 'services') : $this->mine($r);

        return $q->whereNotIn('stage', ['draft', 'cancelled'])->where(fn ($w) => $w->whereDate('received_at', today())->orWhere('stage', '!=', 'delivered'))
            ->orderByDesc('received_at')->get()->map(fn ($j) => $this->row($j));
    }

    public function attendance(Request $r)
    {
        $b = BranchContext::branch();
        $mine = fn () => Attendance::where('user_id', $r->user()->id);

        return ['today' => $mine()->whereDate('date', today())->first(), 'days' => $mine()->where('date', '>=', now()->startOfMonth()->toDateString())->get(['date', 'status']),
            'branch' => ['name' => $b->name, 'address' => $b->address, 'located' => $b->lat !== null, 'radius' => $b->radius_m],
            'requests' => StaffRequest::where('user_id', $r->user()->id)->latest('id')->limit(5)->get()];
    }

    /** Check-in or check-out: a selfie plus a location inside the shop's radius. */
    public function mark(Request $r)
    {
        $d = $r->validate(['dir' => 'required|in:in,out', 'selfie' => 'required|file|mimes:jpg,jpeg,png,webp|max:10240', 'lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180']);
        $u = $r->user();
        $b = BranchContext::branch();
        $dist = $b->lat !== null && $b->lng !== null ? self::metres($b->lat, $b->lng, (float) $d['lat'], (float) $d['lng']) : null;
        abort_if($dist !== null && $dist > $b->radius_m, 422, 'Aap shop se '.number_format((float) $dist)." m door hain. {$b->radius_m} m ke andar aakar try karein.");

        return DB::transaction(function () use ($d, $u, $dist, $r) {
            $a = Attendance::where('user_id', $u->id)->whereDate('date', today())->lockForUpdate()->first();
            $in = $d['dir'] === 'in';
            abort_if($in && $a?->in_at, 422, 'Aaj ka check-in ho chuka hai.');
            abort_if(! $in && ! $a?->in_at, 422, 'Pehle check-in karein.');
            abort_if(! $in && $a->out_at, 422, 'Aaj ka check-out ho chuka hai.');
            $p = $d['dir'];
            $data = ["{$p}_at" => now(), "{$p}_lat" => $d['lat'], "{$p}_lng" => $d['lng'], "{$p}_distance" => $dist, "{$p}_selfie" => $r->file('selfie')->store('selfies/'.now()->format('Y-m'))];
            if ($in) {
                $data['status'] = now()->gt(today()->setTimeFromTimeString($u->shift_start)->addMinutes((int) Setting::get('late_grace_min'))) ? 'late' : 'present';
            }

            return Attendance::updateOrCreate(['user_id' => $u->id, 'date' => today()->toDateString()], $data);
        });
    }

    private static function metres(float $a, float $b, float $c, float $d): int
    {
        $x = sin(deg2rad($c - $a) / 2) ** 2 + cos(deg2rad($a)) * cos(deg2rad($c)) * sin(deg2rad($d - $b) / 2) ** 2;

        return (int) round(6371000 * 2 * asin(min(1, sqrt($x))));
    }

    public function selfie(Request $r, Attendance $attendance, string $dir)
    {
        $u = $r->user();
        abort_unless($attendance->user_id === $u->id || ($u->canOpen('staff') && $attendance->user->branch_id === BranchContext::id()), 403);
        abort_unless((bool) $attendance->{$dir.'_selfie'}, 404);

        return PhotoController::file($attendance->{$dir.'_selfie'});
    }

    public function earnings(Request $r)
    {
        $u = $r->user();
        $m = now()->startOfMonth();
        $weeks = array_fill(1, (int) ceil(now()->daysInMonth / 7), 0);
        foreach (JobSheet::where('washer_id', $u->id)->where('ready_at', '>=', $m)->pluck('ready_at') as $at) {
            $weeks[(int) ceil($at->day / 7)]++;
        }
        $rating = Rating::whereHas('job', fn ($q) => $q->where('washer_id', $u->id));

        return Payroll::for($u, $m) + ['wash_rate' => (float) Setting::get('incentive_wash'), 'weeks' => array_values($weeks), 'rating' => round((float) (clone $rating)->avg('stars'), 1), 'ratings' => $rating->count()];
    }

    public function request(Request $r)
    {
        $d = $r->validate(['type' => 'required|in:leave,advance', 'from_date' => 'required_if:type,leave|nullable|date|after_or_equal:today', 'to_date' => 'nullable|date|after_or_equal:from_date',
            'amount' => 'required_if:type,advance|nullable|numeric|min:1|max:999999', 'reason' => 'nullable|string|max:250']);
        $d['from_date'] ??= today()->toDateString();
        abort_if(isset($d['to_date']) && Carbon::parse($d['from_date'])->diffInDays($d['to_date']) > 60, 422, '60 din se zyada ki leave ek saath nahi.');

        return StaffRequest::create($d + ['user_id' => $r->user()->id])->fresh();
    }

    public function amcVisit(Request $r, AmcVisit $visit)
    {
        $c = PhotoController::guardVisit($r, $visit)->load('customer');

        return $visit->only('id', 'visit_at', 'status', 'cars_done', 'cars_absent', 'note') + ['client' => $c->customer->name, 'plan' => $c->plan, 'cars' => $c->vehicles, 'kit' => $c->kit, 'code' => $c->code(), 'photos' => $visit->photos];
    }

    public function amcDone(Request $r, AmcVisit $visit)
    {
        PhotoController::guardVisit($r, $visit);
        $d = $r->validate(['cars_done' => 'required|integer|min:0|max:5000', 'cars_absent' => 'required|integer|min:0|max:5000', 'lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180', 'note' => 'nullable|string|max:250']);
        abort_unless($visit->photos()->exists(), 422, 'Kam se kam ek photo zaroori hai.');
        $visit->update($d + ['status' => 'done', 'user_id' => $r->user()->id]);

        return $this->amcVisit($r, $visit->fresh());
    }
}
