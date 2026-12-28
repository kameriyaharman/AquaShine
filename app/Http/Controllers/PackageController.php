<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Package;
use App\Services\Billing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PackageController extends Controller
{
    public function index()
    {
        $sold = CustomerPackage::with('customer', 'package', 'items')->where('expires_on', '>=', today()->subDays(90))->orderByDesc('bought_on')->orderByDesc('id')->get()->map(fn ($c) => $c->summary());
        $active = $sold->where('status', '!=', 'Expired')->countBy('package_id');

        return ['packages' => Package::with('items.service')->orderBy('id')->get()->map(fn ($p) => $p->only('id', 'name', 'tier', 'price', 'monthly', 'validity_days', 'vehicle_class', 'active') + [
            'items' => $p->items->map(fn ($i) => ['service_id' => $i->service_id, 'name' => $i->service->labelFor($p->vehicle_class === 'bike' ? 'bike' : 'sedan'), 'qty' => $i->qty]), 'active_count' => $active[$p->id] ?? 0,
        ]), 'sold' => $sold];
    }

    public function save(Request $r, ?Package $package = null)
    {
        $d = $r->validate(['name' => 'required|string|max:80', 'tier' => 'required|in:silver,gold,platinum,bike', 'price' => 'required|numeric|min:1|max:9999999', 'monthly' => 'boolean',
            'validity_days' => 'required|integer|min:1|max:1095', 'vehicle_class' => 'required|in:car,bike', 'active' => 'boolean',
            'items' => 'required|array|min:1', 'items.*.service_id' => 'required|exists:services,id|distinct', 'items.*.qty' => 'nullable|integer|min:1|max:1000']);
        // Customers keep the washes they bought: sold packages hold their own copy of the items.
        DB::transaction(function () use ($d, $package) {
            $p = $package?->exists ? $package : new Package;
            $p->fill(collect($d)->except('items')->all())->save();
            $p->items()->delete();
            foreach ($d['items'] as $i) {
                $p->items()->create(['service_id' => $i['service_id'], 'qty' => $i['qty'] ?? null]);
            }
        });

        return $this->index();
    }

    public function sell(Request $r)
    {
        $d = $r->validate(['mobile' => 'required|digits:10', 'name' => 'required|string|max:120', 'package_id' => 'required|exists:packages,id', 'mode' => 'nullable|in:upi,cash,card,bank']);
        $inv = DB::transaction(function () use ($d, $r) {
            $c = Customer::firstOrCreate(['mobile' => $d['mobile']], ['name' => $d['name']]);

            return Billing::sellPackage($c, Package::with('items')->where('active', true)->findOrFail($d['package_id']), $d['mode'] ?? null, $r->user());
        });

        return $this->index() + ['invoice_id' => $inv->id];
    }
}
