<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\JobProduct;
use App\Models\Service;
use App\Models\StockItem;
use App\Services\Finance;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    public function index(Request $r)
    {
        return $this->data(Carbon::createFromFormat('!Y-m', $r->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m')));
    }

    private function data(?Carbon $m = null): array
    {
        $m ??= now()->startOfMonth();
        $range = [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()];
        $services = Service::orderBy('sort')->get();
        $perJob = $this->costPerService($m);
        $foam = $services->first(fn ($s) => strcasecmp($s->name, 'Foam wash') === 0) ?? $services->first();

        return ['month' => $m->format('Y-m'), 'finance' => Finance::month($m), 'foam' => $foam ? ['name' => $foam->name, 'cost' => $perJob[$foam->id] ?? null, 'price' => $foam->price_sedan] : null,
            'items' => StockItem::with('services:id')->withSum(['moves as used' => fn ($q) => $q->where('type', 'use')->whereBetween('date', $range)], 'qty')->orderBy('id')->get()
                ->map(fn ($i) => $i->only('id', 'name', 'unit', 'use_unit', 'factor', 'stock', 'use_per_job', 'cost_per_unit', 'reorder_level') + ['month_use' => abs(round((float) $i->used, 2)), 'status' => $i->status(), 'services' => $i->services->pluck('id')]),
            'expenses' => Expense::whereBetween('date', $range)->orderByDesc('date')->orderByDesc('id')->get(),
            'insight' => $this->insight($services, $perJob), 'services' => $services->map(fn ($s) => $s->only('id', 'name'))];
    }

    /** Average product cost of finished jobs that had only this one service. */
    private function costPerService(Carbon $m): array
    {
        $jobs = DB::table('job_services as js')->join('job_sheets as j', 'j.id', 'js.job_sheet_id')->where('j.branch_id', BranchContext::branch()->id)
            ->whereBetween('j.ready_at', [$m->copy()->subMonths(2), $m->copy()->endOfMonth()])->groupBy('js.job_sheet_id')->havingRaw('count(*) = 1')->selectRaw('js.job_sheet_id id, max(js.service_id) s');

        return JobProduct::joinSub($jobs, 'x', 'x.id', 'job_products.job_sheet_id')->selectRaw('x.s, sum(cost) / count(distinct x.id) c')->groupBy('x.s')->pluck('c', 's')->map(fn ($c) => round($c, 2))->all();
    }

    private function insight($services, array $perJob): ?string
    {
        $worst = $services->filter(fn ($s) => isset($perJob[$s->id]) && $s->price_sedan > 0)->sortByDesc(fn ($s) => $perJob[$s->id] / $s->price_sedan)->first();
        if (! $worst) {
            return null;
        }
        $pct = round($perJob[$worst->id] / $worst->price_sedan * 100);
        if ($pct < 28) {
            return "Sabse zyada product cost {$worst->name} me hai: price ka $pct%. Pricing theek hai.";
        }
        $price = ceil($perJob[$worst->id] / 0.28 / 100) * 100 - 1;

        return "{$worst->name} jobs ka product cost $pct% hai. Ise 28% tak laane ke liye price ₹".number_format($worst->price_sedan).' se ₹'.number_format($price).' karna sahi rahega.';
    }

    public function save(Request $r, ?StockItem $item = null)
    {
        $d = $r->validate(['name' => 'required|string|max:80', 'unit' => 'required|string|max:10', 'use_unit' => 'required|string|max:10', 'factor' => 'required|integer|min:1|max:100000', 'stock' => 'required|numeric|min:-9999|max:999999',
            'use_per_job' => 'required|numeric|min:0|max:99999', 'cost_per_unit' => 'required|numeric|min:0|max:999999', 'reorder_level' => 'required|numeric|min:0|max:999999', 'services' => 'nullable|array', 'services.*' => 'exists:services,id']);
        DB::transaction(function () use ($d, $item, $r) {
            $i = $item?->exists ? $item : new StockItem;
            $diff = round($d['stock'] - ($i->stock ?? 0), 4);
            $i->fill(collect($d)->except('services')->all())->save();
            if ($diff != 0) {
                $i->moves()->create(['type' => 'adjust', 'qty' => $diff, 'date' => today(), 'user_id' => $r->user()->id]);
            }
            $i->services()->sync($d['services'] ?? []);
        });

        return $this->data();
    }

    public function purchase(Request $r)
    {
        $d = $r->validate(['stock_item_id' => 'required|integer', 'qty' => 'required|numeric|min:0.001|max:99999', 'cost' => 'required|numeric|min:0|max:9999999', 'supplier' => 'nullable|string|max:120', 'date' => 'required|date|before_or_equal:today']);
        DB::transaction(function () use ($d, $r) {
            $i = StockItem::whereKey($d['stock_item_id'])->lockForUpdate()->firstOrFail();
            // Weighted average, so cost per wash follows what was really paid.
            $old = max(0, $i->stock);
            $i->cost_per_unit = round(($old * $i->cost_per_unit + $d['cost']) / ($old + $d['qty']), 2);
            $i->stock += $d['qty'];
            $i->save();
            $i->moves()->create(['type' => 'purchase', 'qty' => $d['qty'], 'cost' => $d['cost'], 'supplier' => $d['supplier'] ?? null, 'date' => $d['date'], 'user_id' => $r->user()->id]);
        });

        return $this->data();
    }

    public function expense(Request $r)
    {
        // Products and salary are worked out from jobs and the salary sheet, so they can't be typed in twice.
        $d = $r->validate(['head' => 'required|string|max:40|not_in:Products,Salary', 'amount' => 'required|numeric|min:0.01|max:99999999', 'date' => 'required|date', 'note' => 'nullable|string|max:250']);
        Expense::create($d + ['user_id' => $r->user()->id]);

        return $this->data();
    }

    public function deleteExpense(Expense $expense)
    {
        $expense->delete();

        return $this->data();
    }
}
