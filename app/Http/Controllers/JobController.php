<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\JobSheet;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Service;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\Vehicle;
use App\Services\Billing;
use App\Services\JobFlow;
use App\Services\ShopImage;
use App\Services\WhatsApp;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JobController extends Controller
{
    /** Washers only reach jobs they wash or checked in. */
    public static function guard(Request $r, JobSheet $job): void
    {
        $u = $r->user();
        abort_unless($u->canOpen('jobs') || $job->washer_id === $u->id || $job->created_by === $u->id, 403, 'Yeh job aapko assign nahi hai.');
    }

    public function board()
    {
        $jobs = JobSheet::with('vehicle', 'services', 'washer', 'invoice.payments')->withCount('photos')
            ->withCount(['messages as wa_sent' => fn ($q) => $q->where('status', 'sent')->whereIn('template', ['received', 'ready'])])
            ->where(fn ($q) => $q->whereIn('stage', ['draft', 'received', 'washing', 'detailing', 'qc', 'ready'])->orWhere(fn ($w) => $w->where('stage', 'delivered')->whereDate('delivered_at', today())))
            ->orderByDesc('stage_at')->get();
        $done = JobSheet::whereDate('ready_at', today())->selectRaw('avg(timestampdiff(minute, received_at, ready_at)) a')->value('a');

        return ['avg_minutes' => $done === null ? null : (int) round($done), 'jobs' => $jobs->map(fn ($j) => [
            'id' => $j->id, 'code' => $j->code(), 'stage' => $j->stage, 'plate' => $j->vehicle->plate, 'model' => $j->vehicle->model, 'service' => $j->serviceNames(), 'staff' => $j->washer?->name, 'bay' => $j->bay,
            'at' => $j->stage_at, 'promise_at' => $j->promise_at, 'photos' => $j->photos_count, 'wa_sent' => $j->wa_sent > 0, 'qc_total' => count($j->qc_checklist ?? []),
            'qc_done' => count(array_filter($j->qc_checklist ?? [])), 'total' => $j->invoice?->total, 'paid' => $j->invoice?->status, 'priced' => ! $j->services->containsStrict('price', null), 'mode' => $j->invoice?->payments->last()?->mode,
        ])];
    }

    public function lookup(Request $r)
    {
        $d = $r->validate(['number' => 'nullable|string|max:20', 'mobile' => 'nullable|string|max:15']);
        $v = isset($d['number']) ? Vehicle::with('customer')->where('number', Vehicle::normalize($d['number']))->first() : null;
        $c = $v?->customer ?? (isset($d['mobile']) ? Customer::where('mobile', $d['mobile'])->first() : null);
        if (! $c) {
            return ['found' => false];
        }
        $full = $r->user()->canOpen('jobs');
        $pk = CustomerPackage::with('items', 'package', 'customer')->where('customer_id', $c->id)->live()->get()->filter(fn ($p) => $p->status() !== 'Expired');
        $done = fn () => JobSheet::withoutGlobalScopes()->where('customer_id', $c->id)->whereNotIn('stage', ['draft', 'cancelled']);

        return ['found' => true, 'vehicle' => $v?->only('id', 'plate', 'type', 'model', 'color'),
            'customer' => ['id' => $c->id, 'name' => $c->name, 'mobile' => $full ? $c->mobile : null, 'notes' => $c->notes],
            'visits' => $done()->count(), 'last_visit' => $done()->max('received_at'),
            'packages' => $pk->map(fn ($p) => $p->summary() + ['vehicle_class' => $p->package->vehicle_class, 'service_ids' => $p->items->filter(fn ($i) => $i->qty === null || $i->used < $i->qty)->pluck('service_id')->values()])->values()];
    }

    public function services()
    {
        return ['services' => Service::where('active', true)->orderBy('sort')->get(), 'bays' => BranchContext::branch()->bays,
            'gst_rate' => (float) Setting::get('gst_rate'), 'gst_mode' => Setting::get('gst_mode'), 'price_mode' => Setting::get('price_mode'), 'shop_image' => ShopImage::preview(), 'shop' => Setting::get('business_name'),
            'received_template' => MessageTemplate::where('key', 'received')->value('body')];
    }

    private function input(Request $r, bool $new): array
    {
        $staff = Rule::exists('users', 'id')->where('branch_id', BranchContext::id())->where('active', 1);
        $d = $r->validate(($new ? [
            'vehicle_number' => 'required|string|max:20', 'vehicle_type' => 'nullable|in:hatch,sedan,suv,bike', 'model' => 'nullable|string|max:80', 'color' => 'nullable|string|max:40',
            'customer_name' => 'nullable|string|max:120', 'mobile' => 'nullable|digits:10', 'appointment_id' => 'nullable|integer', 'draft' => 'boolean',
        ] : []) + [
            'services' => ($new ? 'required' : 'sometimes').'|array|min:1', 'services.*' => 'integer|exists:services,id',
            'bay' => 'nullable|integer|min:1|max:50', 'washer_id' => ['nullable', $staff], 'promise_at' => 'nullable|date', 'km' => 'nullable|integer|min:0|max:9999999',
            'fuel' => 'nullable|string|max:20', 'belongings' => 'nullable|string|max:250', 'damages' => 'nullable|array|max:20', 'damages.*' => 'string|max:80',
            'notes' => 'nullable|string|max:1000', 'use_package' => 'boolean',
        ]);
        if (isset($d['promise_at'])) {
            $d['promise_at'] = Carbon::parse($d['promise_at'])->setTimezone(config('app.timezone'));
        }

        return $d;
    }

    public function store(Request $r)
    {
        $d = $this->input($r, true);
        $u = $r->user();
        if (! $u->canOpen('jobs')) {
            $d['washer_id'] = $u->id;
            $d['bay'] ??= $u->bay;
        }

        return $this->show($r, JobFlow::create($d, $u, (bool) ($d['draft'] ?? false))->fresh());
    }

    public function update(Request $r, JobSheet $job)
    {
        JobFlow::update($job, $this->input($r, false));

        return $this->show($r, $job->fresh());
    }

    public function show(Request $r, JobSheet $job)
    {
        self::guard($r, $job);
        $job->load('customer', 'vehicle', 'services.service', 'stages.user', 'photos', 'products.item', 'washer', 'qcBy', 'invoice.payments', 'rating');
        $full = $r->user()->canOpen('jobs');
        $priced = $job->priced();
        $bill = $job->invoice ? $job->invoice->only('subtotal', 'package_discount', 'discount', 'gst_rate', 'gst', 'round_off', 'total', 'paid', 'status') : Billing::jobTotals($job);

        return [
            'id' => $job->id, 'code' => $job->code(), 'stage' => $job->stage, 'bay' => $job->bay, 'received_at' => $job->received_at, 'promise_at' => $job->promise_at,
            'km' => $job->km, 'fuel' => $job->fuel, 'belongings' => $job->belongings, 'damages' => $job->damages ?? [], 'notes' => $job->notes, 'use_package' => $job->use_package,
            'customer' => $full ? $job->customer->only('id', 'name', 'mobile') : ['name' => $job->customer->name], 'vehicle' => $job->vehicle->only('id', 'plate', 'type', 'model', 'color'),
            'washer' => $job->washer?->only('id', 'name'), 'qc_by' => $job->qcBy?->name,
            'services' => $job->services->map(fn ($s) => ['service_id' => $s->service_id, 'name' => $s->name, 'price' => $s->price, 'hint' => $job->manual_price && $full ? $s->service?->priceFor($job->vehicle->type) : null, 'covered' => $s->customer_package_item_id !== null]),
            'stages' => $job->stages->map(fn ($s) => ['stage' => $s->stage, 'at' => $s->at, 'by' => $s->user?->name]),
            'minutes' => $job->received_at ? (int) $job->received_at->diffInMinutes($job->ready_at ?? now()) : 0,
            'checklist' => (object) ($job->checklist ?? []), 'qc_checklist' => (object) ($job->qc_checklist ?? []),
            'photos' => $job->photos, 'products' => $job->products->map(fn ($p) => ['stock_item_id' => $p->stock_item_id, 'name' => $p->item->name, 'qty' => $p->qty, 'unit' => $p->item->use_unit, 'cost' => $p->cost]),
            'products_locked' => $job->stock_deducted, 'stock_items' => $job->stock_deducted ? [] : StockItem::orderBy('name')->get(['id', 'name', 'use_unit', 'use_per_job']),
            'manual_price' => $job->manual_price, 'priced' => $priced, 'shop_image' => ShopImage::preview(), 'bill' => $bill,
            'invoice' => $job->invoice ? ['id' => $job->invoice->id, 'code' => $job->invoice->code(), 'due' => $job->invoice->due(), 'mode' => $job->invoice->payments->last()?->mode] : null,
            'rating' => $job->rating?->only('stars', 'comment'),
            'ready_preview' => WhatsApp::render(MessageTemplate::where('key', 'ready')->value('body') ?? '', JobFlow::vars($job) + ['name' => strtok($job->customer->name, ' '),
                'amt' => $priced ? number_format($bill['total']) : null, 'shop' => Setting::get('business_name')]),
            'messages' => Message::with('customer')->where('job_sheet_id', $job->id)->orderBy('id')->get()->map(fn ($m) => MessageController::row($m, $full)),
            'link' => url('/b/'.$job->public_token),
        ];
    }

    public function prices(Request $r, JobSheet $job)
    {
        $d = $r->validate(['prices' => 'required|array|min:1', 'prices.*.service_id' => 'required|integer|distinct', 'prices.*.price' => 'required|numeric|min:0|max:9999999']);
        JobFlow::setPrices($job, array_column($d['prices'], 'price', 'service_id'));

        return $this->show($r, $job->fresh());
    }

    public function stage(Request $r, JobSheet $job)
    {
        self::guard($r, $job);
        $d = $r->validate(['stage' => 'required|in:received,washing,detailing,qc,ready,delivered,cancelled']);
        abort_if(in_array($d['stage'], ['delivered', 'cancelled'], true) && ! $r->user()->canOpen('jobs'), 403, 'Yeh front desk karega.');
        JobFlow::move($job, $d['stage'], $r->user());

        return $this->show($r, $job->fresh());
    }

    public function checklist(Request $r, JobSheet $job)
    {
        self::guard($r, $job);
        $d = $r->validate(['list' => 'required|in:checklist,qc_checklist', 'item' => 'required|string|max:80', 'done' => 'required|boolean']);
        $list = $job->{$d['list']} ?? [];
        abort_unless(array_key_exists($d['item'], $list), 422, 'Checklist item nahi mila.');
        $list[$d['item']] = (bool) $d['done'];
        $job->update([$d['list'] => $list] + ($d['list'] === 'qc_checklist' ? ['qc_by' => $r->user()->id] : []));

        return ['ok' => true];
    }

    public function products(Request $r, JobSheet $job)
    {
        self::guard($r, $job);
        $d = $r->validate(['products' => 'present|array|max:30', 'products.*.stock_item_id' => 'required|integer|distinct', 'products.*.qty' => 'required|numeric|min:0|max:100000']);
        JobFlow::setProducts($job, $d['products']);

        return $this->show($r, $job->fresh());
    }

    public function sendPhotos(Request $r, JobSheet $job)
    {
        self::guard($r, $job);
        abort_unless($job->photos()->exists(), 422, 'Is job me abhi koi photo nahi hai.');

        return MessageController::row(JobFlow::sendPhotos($job, $r->user()));
    }
}
