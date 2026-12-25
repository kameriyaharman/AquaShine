<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Setting;
use App\Models\StaffRequest;
use App\Models\User;
use App\Services\Payroll;
use App\Services\Xlsx;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function options()
    {
        return User::where('branch_id', BranchContext::id())->where('active', true)->where('role', '!=', 'owner')->orderBy('name')->get(['id', 'name', 'job_title', 'bay', 'role']);
    }

    private function month(Request $r): Carbon
    {
        return Carbon::createFromFormat('!Y-m', $r->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m'));
    }

    public function index(Request $r)
    {
        $b = BranchContext::branch()->id;
        $users = User::with('otp')->where('branch_id', $b)->where('role', '!=', 'owner')->orderByDesc('active')->orderBy('id')->get();
        $att = Attendance::whereIn('user_id', $users->pluck('id'))->whereDate('date', today())->get()->keyBy('user_id');
        $jobs = JobSheet::whereDate('received_at', today())->whereNotIn('stage', ['draft', 'cancelled'])->selectRaw('washer_id, count(*) c')->groupBy('washer_id')->pluck('c', 'washer_id');
        $qc = JobSheet::whereDate('ready_at', today())->selectRaw('qc_by, count(*) c')->groupBy('qc_by')->pluck('c', 'qc_by');
        $sheet = Payroll::sheet($b, now()->startOfMonth())->keyBy('user_id');
        $here = fn ($u) => in_array($att->get($u->id)?->status, ['present', 'late'], true);
        $washers = $users->where('active', true)->where('role', 'washer')->filter($here);

        return ['stats' => ['present' => $users->filter($here)->count(), 'total' => $users->where('active', true)->count(), 'late' => $att->where('status', 'late')->count(), 'leave' => $att->where('status', 'leave')->count(),
            'jobs_per_washer' => $washers->count() ? round($washers->sum(fn ($w) => $jobs[$w->id] ?? 0) / $washers->count(), 1) : 0,
            'incentive' => $sheet->sum('incentive'), 'salary' => $sheet->sum('gross'), 'rates' => [Setting::get('incentive_wash'), Setting::get('incentive_detailing')], 'payout_day' => (int) Setting::get('payout_day')],
            'bills_today' => Invoice::whereDate('date', today())->count(),
            'rows' => $users->map(fn ($u) => $u->only('id', 'name', 'mobile', 'email', 'role', 'job_title', 'base_salary', 'bay', 'active') + ['shift_start' => substr($u->shift_start, 0, 5), 'shift_end' => substr($u->shift_end, 0, 5),
                'attendance' => $att->get($u->id), 'selfie' => (bool) $att->get($u->id)?->in_selfie, 'jobs_today' => $jobs[$u->id] ?? 0, 'qc_today' => $qc[$u->id] ?? 0, 'incentive' => $sheet->get($u->id)['incentive'] ?? 0,
                'login_code' => $u->otp?->expires_at->isFuture() && ($u->role !== 'manager' || $r->user()->role === 'owner') ? $u->otp->code : null]),
            'requests' => StaffRequest::with('user:id,name')->whereIn('user_id', $users->pluck('id'))->where('status', 'pending')->orderBy('id')->get()];
    }

    public function save(Request $r, ?User $user = null)
    {
        // Managers can't touch the owner or other managers, or make someone a manager.
        $allowed = $r->user()->role === 'owner' ? ['manager', 'front_desk', 'washer'] : ['front_desk', 'washer'];
        $user = $user?->exists ? $user : null;
        abort_if($user && ($user->branch_id !== BranchContext::id() || ! in_array($user->role, $allowed, true)), 403, 'Aap is staff ko edit nahi kar sakte.');
        $d = $r->validate(['name' => 'required|string|max:80', 'mobile' => ['required', 'digits:10', Rule::unique('users')->ignore($user)], 'email' => ['nullable', 'email', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in($allowed)], 'job_title' => 'nullable|string|max:60', 'base_salary' => 'required|numeric|min:0|max:9999999', 'bay' => 'nullable|integer|min:1|max:50',
            'shift_start' => 'required|date_format:H:i', 'shift_end' => 'required|date_format:H:i', 'active' => 'boolean', 'password' => 'nullable|string|min:8|max:200']);
        if (empty($d['password'])) {
            unset($d['password']);
        }
        $user ? $user->update($d) : User::create($d + ['branch_id' => BranchContext::id()]);
        if ($user && ! ($d['active'] ?? true)) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return $this->index($r);
    }

    public function salary(Request $r, User $user)
    {
        abort_unless($user->branch_id === BranchContext::id() && $user->role !== 'owner', 404);

        return Payroll::for($user, $this->month($r));
    }

    public function decide(Request $r, StaffRequest $staffRequest)
    {
        abort_unless($staffRequest->user->branch_id === BranchContext::id(), 404);
        abort_if($staffRequest->user_id === $r->user()->id, 403, 'Apni request khud approve nahi kar sakte.');
        $d = $r->validate(['status' => 'required|in:approved,rejected']);
        DB::transaction(function () use ($staffRequest, $d, $r) {
            $q = StaffRequest::whereKey($staffRequest->id)->lockForUpdate()->first();
            abort_if($q->status !== 'pending', 422, 'Is request par faisla ho chuka hai.');
            $q->update(['status' => $d['status'], 'decided_by' => $r->user()->id]);
            if ($d['status'] === 'approved' && $q->type === 'leave') {
                for ($day = $q->from_date->copy(); $day->lte($q->to_date ?? $q->from_date); $day->addDay()) {
                    Attendance::firstOrCreate(['user_id' => $q->user_id, 'date' => $day->toDateString()], ['status' => 'leave']);
                }
            }
        });

        return $this->index($r);
    }

    public function sheet(Request $r)
    {
        $m = $this->month($r);
        $rows = Payroll::sheet(BranchContext::branch()->id, $m)->map(fn ($p) => [$p['name'], $p['job_title'], $p['base'], $p['present'], $p['work_days'], $p['earned'], $p['jobs'], $p['incentive'], $p['advance'], $p['net']]);

        return response(Xlsx::make('Salary '.$m->format('M Y'), ['Staff', 'Role', 'Base salary', 'Days present', 'Work days', 'Earned base', 'Jobs', 'Incentive', 'Advance', 'Net payable'], $rows), 200,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="salary-'.$m->format('Y-m').'.xlsx"']);
    }
}
