<?php

namespace App\Services;

use App\Models\JobSheet;
use App\Models\Setting;
use App\Models\StaffRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class Payroll
{
    public static function for(User $u, Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $days = max(1, (int) Setting::get('work_days'));
        $present = $u->attendances()->whereBetween('date', [$from->toDateString(), $to->toDateString()])->whereIn('status', ['present', 'late'])->count();
        $jobs = JobSheet::withoutGlobalScopes()->whereIn('stage', ['ready', 'delivered'])->whereBetween('ready_at', [$from, $to]);
        $mine = (clone $jobs)->where('washer_id', $u->id);
        $count = (clone $mine)->count();
        $qc = (clone $jobs)->where('qc_by', $u->id)->where(fn ($q) => $q->whereNull('washer_id')->orWhere('washer_id', '!=', $u->id))->count();
        $incentive = (float) $mine->sum('incentive') + $qc * (float) Setting::get('incentive_qc');
        $advance = (float) StaffRequest::where('user_id', $u->id)->where('type', 'advance')->where('status', 'approved')
            ->whereBetween('from_date', [$from->toDateString(), $to->toDateString()])->sum('amount');
        $earned = round($u->base_salary * min($present, $days) / $days, 2);

        return ['user_id' => $u->id, 'name' => $u->name, 'job_title' => $u->job_title, 'base' => $u->base_salary, 'present' => $present, 'work_days' => $days,
            'earned' => $earned, 'jobs' => $count, 'qc' => $qc, 'incentive' => $incentive, 'advance' => $advance,
            'gross' => $earned + $incentive, 'net' => round($earned + $incentive - $advance)];
    }

    public static function sheet(int $branchId, Carbon $month): Collection
    {
        return User::where('branch_id', $branchId)->where('role', '!=', 'owner')
            ->where(fn ($q) => $q->where('active', true)->orWhereHas('attendances', fn ($a) => $a->whereBetween('date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])))
            ->orderBy('name')->get()->map(fn ($u) => self::for($u, $month));
    }
}
