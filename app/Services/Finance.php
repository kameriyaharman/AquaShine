<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\StockMove;
use App\Support\BranchContext;
use Carbon\Carbon;

class Finance
{
    public static function productCost(Carbon $from, Carbon $to): float
    {
        return (float) StockMove::where('type', 'use')->whereHas('item')->whereBetween('date', [$from->toDateString(), $to->toDateString()])->sum('cost');
    }

    public static function revenue(Carbon $from, Carbon $to): float
    {
        return (float) Payment::whereBetween('paid_at', [$from, $to])->sum('amount');
    }

    /** Profit and loss for a month. Products = what was used on jobs; salary comes from the salary sheet. */
    public static function month(Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $heads = ['Products' => self::productCost($from, $to)];
        foreach (Expense::whereBetween('date', [$from->toDateString(), $to->toDateString()])->selectRaw('head, sum(amount) s')->groupBy('head')->pluck('s', 'head') as $h => $s) {
            $heads[$h] = (float) $s;
        }
        $heads['Salary'] = ($heads['Salary'] ?? 0) + (float) Payroll::sheet(BranchContext::branch()->id, $month)->sum('gross');
        $revenue = self::revenue($from, $to);
        $total = array_sum($heads);

        return ['revenue' => $revenue, 'heads' => $heads, 'expense' => $total, 'profit' => $revenue - $total, 'margin' => $revenue > 0 ? round(($revenue - $total) / $revenue * 100, 1) : null];
    }
}
