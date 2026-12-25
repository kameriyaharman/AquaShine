<?php

namespace App\Http\Controllers;

use App\Models\AmcVisit;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\JobSheet;
use App\Models\Message;
use App\Models\Service;
use App\Models\Vehicle;
use App\Services\WhatsApp;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public const RULES = ['name' => 'required|string|max:120', 'mobile' => 'required|digits:10', 'vehicle_number' => 'nullable|string|max:20', 'vehicle_model' => 'nullable|string|max:80',
        'vehicle_type' => 'required|in:hatch,sedan,suv,bike', 'service_id' => 'nullable|exists:services,id', 'starts_at' => 'required|date'];

    public function index(Request $r)
    {
        $d = $r->validate(['from' => 'required|date', 'days' => 'nullable|integer|min:1|max:31']);
        $from = Carbon::parse($d['from'])->startOfDay();
        $to = $from->copy()->addDays(($d['days'] ?? 7) - 1)->endOfDay();
        $b = BranchContext::branch();

        return ['appointments' => Appointment::with('service')->whereBetween('starts_at', [$from, $to])->where('status', '!=', 'cancelled')->orderBy('starts_at')->get(),
            'amc' => AmcVisit::with('contract.customer')->whereHas('contract')->whereBetween('visit_at', [$from, $to])->get()
                ->map(fn ($v) => ['id' => $v->id, 'contract_id' => $v->amc_contract_id, 'at' => $v->visit_at, 'name' => $v->contract->customer->name, 'cars' => $v->contract->vehicles, 'status' => $v->status]),
            'branch' => $b->only('bays', 'cars_per_hour', 'open_hour', 'close_hour'),
            'next_visits' => $this->nextVisits(),
            'rules' => Service::where('active', true)->orderBy('sort')->get(['name', 'remind_days']),
            'booking_link' => url('/book?branch='.$b->id)];
    }

    private function nextVisits()
    {
        $vehicles = Vehicle::with('customer')->whereNotNull('last_visit_at')->whereBetween('next_due_at', [today()->subDays(30), today()->addDays(7)])
            ->whereIn('id', JobSheet::select('vehicle_id'))->orderBy('next_due_at')->limit(50)->get();
        $booked = Appointment::where('status', 'booked')->where('starts_at', '>=', today())->whereNotNull('vehicle_number')->pluck('vehicle_number')->flip();
        $sent = Message::where('template', 'next_visit')->whereIn('vehicle_id', $vehicles->pluck('id'))->where('status', '!=', 'skipped')->orderBy('id')->get()->keyBy('vehicle_id');

        return $vehicles->map(function ($v) use ($booked, $sent) {
            $m = $sent[$v->id] ?? null;
            $m = $m && $m->created_at->gt($v->last_visit_at) ? $m : null;

            return ['id' => $v->id, 'customer' => $v->customer->name, 'mobile' => $v->customer->mobile, 'vehicle' => $v->model ?: $v->plate, 'plate' => $v->plate, 'last' => $v->last_visit_at, 'due' => $v->next_due_at->format('Y-m-d'),
                'status' => $booked->has($v->number) ? 'Booked' : ($m?->status === 'sent' ? 'Reminder sent' : ($v->next_due_at->lte(today()) ? 'Visit due' : 'Upcoming')), 'message' => $m && $m->status !== 'sent' ? MessageController::row($m) : null];
        });
    }

    /** Throws when the hour is closed, past or full. Call inside a transaction. */
    public static function checkSlot(Branch $b, Carbon $at, int $cars, ?int $ignore = null): void
    {
        Branch::whereKey($b->id)->lockForUpdate()->first();
        $msg = null;
        if ($at->hour < $b->open_hour || $at->hour >= $b->close_hour) {
            $msg = 'Is time par shop band hai.';
        } elseif ($at->lt(now()->startOfHour())) {
            $msg = 'Yeh time nikal chuka hai.';
        } elseif (self::taken($b, $at, $ignore) + $cars > $b->cars_per_hour) {
            $msg = 'Yeh slot full hai, doosra time chuniye.';
        }
        if ($msg) {
            throw ValidationException::withMessages(['starts_at' => $msg]);
        }
    }

    public static function taken(Branch $b, Carbon $at, ?int $ignore = null): int
    {
        $h = $at->copy()->startOfHour();

        return (int) Appointment::withoutGlobalScopes()->where('branch_id', $b->id)->whereIn('status', ['booked', 'arrived'])->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
            ->whereBetween('starts_at', [$h, $h->copy()->endOfHour()])->sum('cars');
    }

    public static function book(Branch $b, array $d, string $source): Appointment
    {
        $at = Carbon::parse($d['starts_at'])->setTimezone(config('app.timezone'));

        return DB::transaction(function () use ($b, $d, $at, $source) {
            self::checkSlot($b, $at, (int) ($d['cars'] ?? 1));

            return Appointment::create(collect($d)->only('name', 'mobile', 'vehicle_model', 'vehicle_type', 'service_id', 'cars')->filter()->all() + ['branch_id' => $b->id, 'starts_at' => $at, 'source' => $source,
                'vehicle_number' => substr(Vehicle::normalize($d['vehicle_number'] ?? ''), 0, 15) ?: null, 'customer_id' => Customer::where('mobile', $d['mobile'])->value('id'), 'public_token' => Str::random(24)]);
        });
    }

    public function store(Request $r)
    {
        return self::book(BranchContext::branch(), $r->validate(self::RULES + ['cars' => 'nullable|integer|min:1|max:50']), 'crm')->load('service');
    }

    public function update(Request $r, Appointment $appointment)
    {
        $d = $r->validate(['status' => 'sometimes|in:booked,arrived,missed,cancelled', 'starts_at' => 'sometimes|date']);
        DB::transaction(function () use ($d, $appointment) {
            if (isset($d['starts_at'])) {
                $d['starts_at'] = Carbon::parse($d['starts_at'])->setTimezone(config('app.timezone'));
                self::checkSlot($appointment->branch, $d['starts_at'], $appointment->cars, $appointment->id);
                $d['status'] = 'booked';
            }
            $appointment->update($d);
        });

        return $appointment->load('service');
    }

    public function remind(Request $r, Vehicle $vehicle)
    {
        return ['message' => MessageController::row(self::nextVisitMessage($vehicle, $r->user()->id))];
    }

    public static function nextVisitMessage(Vehicle $v, ?int $by = null, ?int $branch = null): ?Message
    {
        $branch ??= BranchContext::branch()->id;

        return WhatsApp::queue('next_visit', $v->customer, ['car' => $v->model ?: $v->plate, 'date' => $v->next_due_at?->format('d M') ?? '', 'link' => url('/book?branch='.$branch)],
            ['vehicle_id' => $v->id, 'user_id' => $by, 'branch_id' => $branch]);
    }
}
