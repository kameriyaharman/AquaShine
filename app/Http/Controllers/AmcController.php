<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\AmcVisit;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing;
use App\Support\BranchContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AmcController extends Controller
{
    public function index()
    {
        $all = AmcContract::with('customer', 'visits')->orderByDesc('number')->get();
        $live = $all->filter(fn ($a) => $a->status() !== 'Expired');
        $due = $all->filter(fn ($a) => $a->status() === 'Renewal due');

        return ['stats' => ['active' => $live->count(), 'vehicles' => (int) $live->sum('vehicles'), 'value' => (float) $live->sum('value'),
            'visits_week' => AmcVisit::whereHas('contract')->whereBetween('visit_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'renewals' => $due->count(), 'renewal_value' => (float) $due->sum('value')],
            'contracts' => $all->map(fn ($a) => $this->row($a))];
    }

    private function row(AmcContract $a): array
    {
        return $a->only('id', 'plan', 'vehicles', 'frequency', 'value', 'billing', 'sla', 'kit') + ['code' => $a->code(), 'client' => $a->customer->name, 'mobile' => $a->customer->mobile, 'team' => $a->team ?? [],
            'starts_on' => $a->starts_on->format('Y-m-d'), 'ends_on' => $a->ends_on->format('Y-m-d'), 'done' => $a->visits->where('status', 'done')->count(), 'total' => $a->visits->count(),
            'next_visit' => $a->visits->where('status', 'scheduled')->filter(fn ($v) => $v->visit_at->gte(today()))->min('visit_at'), 'status' => $a->status()];
    }

    public function show(AmcContract $contract)
    {
        $contract->load('customer', 'visits');

        return $this->row($contract) + ['team_names' => User::whereIn('id', $contract->team ?? [])->pluck('name'),
            'visits' => $contract->visits()->withCount('photos')->orderByDesc('visit_at')->get()->map(fn ($v) => $v->only('id', 'visit_at', 'status', 'cars_done', 'cars_absent', 'photos_count', 'note') + ['gps' => $v->lat !== null])];
    }

    private function rules(): array
    {
        return ['plan' => 'required|string|max:150', 'vehicles' => 'required|integer|min:1|max:5000', 'value' => 'required|numeric|min:1|max:99999999', 'billing' => 'required|in:monthly,quarterly,yearly',
            'sla' => 'nullable|string|max:60', 'kit' => 'nullable|string|max:80', 'team' => 'nullable|array', 'team.*' => [Rule::exists('users', 'id')->where('branch_id', BranchContext::id())]];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules() + ['client' => 'required|string|max:120', 'mobile' => 'required|digits:10', 'frequency' => 'required|in:weekly,fortnightly,monthly',
            'starts_on' => 'required|date', 'months' => 'required|integer|min:1|max:60', 'visit_hour' => 'nullable|integer|min:0|max:23']);
        $a = DB::transaction(function () use ($d) {
            $c = Customer::firstOrCreate(['mobile' => $d['mobile']], ['name' => $d['client'], 'type' => 'b2b']);
            $start = Carbon::parse($d['starts_on']);
            $a = AmcContract::create(collect($d)->only('plan', 'vehicles', 'value', 'billing', 'kit', 'team', 'frequency')->all() + ['number' => Counter::next('amc'), 'customer_id' => $c->id,
                'sla' => $d['sla'] ?? 'Same day', 'starts_on' => $start, 'ends_on' => $start->copy()->addMonthsNoOverflow((int) $d['months'])->subDay()]);
            self::schedule($a, (int) ($d['visit_hour'] ?? 9));

            return $a;
        });

        return $this->show($a);
    }

    /** Puts every visit of the contract on the calendar. */
    public static function schedule(AmcContract $a, int $hour = 9): void
    {
        $rows = [];
        for ($i = 0; ; $i++) {
            $d = $a->frequency === 'monthly' ? $a->starts_on->copy()->addMonthsNoOverflow($i) : $a->starts_on->copy()->addDays($i * ($a->frequency === 'weekly' ? 7 : 14));
            if ($d->gt($a->ends_on)) {
                break;
            }
            $rows[] = ['amc_contract_id' => $a->id, 'visit_at' => $d->setTime($hour, 0), 'created_at' => now(), 'updated_at' => now()];
        }
        AmcVisit::insert($rows);
    }

    public function update(Request $r, AmcContract $contract)
    {
        $contract->update($r->validate($this->rules()));

        return $this->show($contract->fresh());
    }

    public function visit(Request $r, AmcVisit $visit)
    {
        $c = PhotoController::guardVisit($r, $visit);
        $d = $r->validate(['visit_at' => 'sometimes|date', 'status' => 'sometimes|in:scheduled,done,missed', 'cars_done' => 'nullable|integer|min:0', 'cars_absent' => 'nullable|integer|min:0', 'note' => 'nullable|string|max:250']);
        if (isset($d['visit_at'])) {
            $d['visit_at'] = Carbon::parse($d['visit_at'])->setTimezone(config('app.timezone'));
        }
        $visit->update($d + (($d['status'] ?? '') === 'done' ? ['user_id' => $r->user()->id] : []));

        return $this->show($c);
    }

    public function invoice(AmcContract $contract)
    {
        return ['id' => Billing::amc($contract)->id];
    }

    public function report(Request $r, AmcContract $contract)
    {
        $m = Carbon::createFromFormat('!Y-m', $r->validate(['month' => 'required|date_format:Y-m'])['month']);
        $visits = $contract->visits()->withCount('photos')->whereBetween('visit_at', [$m, $m->copy()->endOfMonth()])->orderBy('visit_at')->get();

        return Pdf::loadView('pdf.table', ['title' => $contract->code().' · '.$contract->customer->name, 'sub' => $contract->plan.' · '.$m->format('F Y'), 'shop' => Setting::get('business_name'),
            'columns' => ['Visit', 'Status', 'Cars done', 'Cars absent', 'Photos', 'Note'],
            'rows' => $visits->map(fn ($v) => [$v->visit_at->format('d M Y'), ucfirst($v->status), $v->cars_done, $v->cars_absent, $v->photos_count, $v->note])->all()])
            ->stream($contract->code().'-'.$m->format('Y-m').'.pdf');
    }
}
