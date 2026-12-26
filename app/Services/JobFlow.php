<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\CustomerPackageItem;
use App\Models\JobSheet;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Service;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JobFlow
{
    private const JOB_FIELDS = ['bay', 'washer_id', 'promise_at', 'km', 'fuel', 'belongings', 'damages', 'notes', 'use_package'];

    /** Check-in: finds or creates customer and vehicle, books package washes, sends "Vehicle received". */
    public static function create(array $d, User $by, bool $draft = false): JobSheet
    {
        return DB::transaction(function () use ($d, $by, $draft) {
            [$customer, $vehicle] = self::customerAndVehicle($d);
            $open = JobSheet::withoutGlobalScopes()->where('vehicle_id', $vehicle->id)->whereNotIn('stage', ['delivered', 'cancelled'])->lockForUpdate()->first();
            if ($open) {
                self::fail('vehicle_number', $vehicle->plate.' ka job '.$open->code().' pehle se khula hai.');
            }
            $job = JobSheet::create(collect($d)->only(self::JOB_FIELDS)->all() + [
                'number' => Counter::next('job', 1), 'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'stage' => $draft ? 'draft' : 'received',
                'stage_at' => now(), 'public_token' => Str::random(24), 'created_by' => $by->id, 'manual_price' => Setting::get('price_mode') === 'manual',
                'checklist' => array_fill_keys(JobSheet::WORK_CHECKLIST, false), 'qc_checklist' => array_fill_keys(JobSheet::QC_CHECKLIST, false),
            ]);
            self::setServices($job, $d['services'], ! $draft);
            if (! $draft) {
                self::receive($job, $by, $d['appointment_id'] ?? null);
            }

            return $job;
        });
    }

    /** Turns a draft (or a fresh job) into a live one. */
    private static function receive(JobSheet $job, User $by, ?int $appointmentId = null): void
    {
        $job->update(['stage' => 'received', 'stage_at' => now(), 'received_at' => now()]);
        $job->stages()->create(['stage' => 'received', 'at' => now(), 'user_id' => $by->id]);
        $v = $job->vehicle;
        $v->update(['last_visit_at' => now()]);
        Appointment::where('status', 'booked')->whereDate('starts_at', today())
            ->when($appointmentId, fn ($q) => $q->whereKey($appointmentId), fn ($q) => $q->where('vehicle_number', $v->number))
            ->orderBy('starts_at')->limit(1)->update(['status' => 'arrived', 'job_sheet_id' => $job->id]);
        WhatsApp::queue('received', $job->customer, self::vars($job), ['job_sheet_id' => $job->id, 'vehicle_id' => $v->id, 'user_id' => $by->id]);
    }

    public static function customerAndVehicle(array $d): array
    {
        $number = Vehicle::normalize($d['vehicle_number']);
        if (strlen($number) < 4) {
            self::fail('vehicle_number', 'Sahi vehicle number daaliye.');
        }
        $vehicle = Vehicle::with('customer')->where('number', $number)->first();
        if (empty($d['mobile'])) {
            $customer = $vehicle?->customer ?? self::fail('mobile', 'Naye customer ka naam aur mobile zaroori hai.');
        } else {
            $customer = Customer::firstOrCreate(['mobile' => $d['mobile']], ['name' => $d['customer_name'] ?? '' ?: 'Customer']);
            if (! empty($d['customer_name']) && $customer->name !== $d['customer_name']) {
                $customer->update(['name' => $d['customer_name']]);
            }
        }
        $info = array_filter(['type' => $d['vehicle_type'] ?? null, 'model' => $d['model'] ?? null, 'color' => $d['color'] ?? null]);
        $vehicle = $vehicle ? tap($vehicle)->update($info + ['customer_id' => $customer->id]) : $customer->vehicles()->create($info + ['number' => $number]);
        $vehicle->setRelation('customer', $customer);

        return [$customer, $vehicle->refresh()];
    }

    /** Replaces the job's services and re-books package washes. Prices come from the list, or stay empty until typed by hand. */
    public static function setServices(JobSheet $job, array $ids, bool $book = true): void
    {
        DB::transaction(function () use ($job, $ids, $book) {
            $typed = $job->manual_price ? $job->services()->whereNull('customer_package_item_id')->pluck('price', 'service_id') : collect();
            self::releasePackage($job);
            $job->services()->delete();
            $type = $job->vehicle->type;
            foreach (Service::whereIn('id', $ids)->orderBy('sort')->get() as $s) {
                $item = $book && $job->use_package ? self::takePackageWash($job, $s->id) : null;
                if ($job->manual_price) {
                    $price = $item ? ($s->priceFor($type) ?? 0) : $typed->get($s->id);
                } else {
                    $price = $s->priceFor($type) ?? self::fail('services', $s->name.' '.$type.' ke liye available nahi hai.');
                }
                $job->services()->create(['service_id' => $s->id, 'name' => $s->labelFor($type), 'price' => $price, 'customer_package_item_id' => $item?->id]);
            }
            $job->unsetRelation('services');
            if (! $job->stock_deducted) {
                self::fillProducts($job, $ids);
            }
        });
    }

    private static function takePackageWash(JobSheet $job, int $serviceId): ?CustomerPackageItem
    {
        $class = $job->vehicle->type === 'bike' ? 'bike' : 'car';
        $item = CustomerPackageItem::select('customer_package_items.*')
            ->join('customer_packages as cp', 'cp.id', 'customer_package_items.customer_package_id')
            ->join('packages as p', 'p.id', 'cp.package_id')
            ->where('cp.customer_id', $job->customer_id)->where('p.vehicle_class', $class)->whereDate('cp.expires_on', '>=', today())
            ->where('customer_package_items.service_id', $serviceId)
            ->where(fn ($q) => $q->whereNull('customer_package_items.qty')->orWhereColumn('customer_package_items.used', '<', 'customer_package_items.qty'))
            ->orderBy('cp.expires_on')->lockForUpdate()->first();
        $item?->increment('used');

        return $item;
    }

    private static function releasePackage(JobSheet $job): void
    {
        foreach ($job->services()->whereNotNull('customer_package_item_id')->get() as $s) {
            CustomerPackageItem::whereKey($s->customer_package_item_id)->where('used', '>', 0)->decrement('used');
        }
    }

    private static function fillProducts(JobSheet $job, array $serviceIds): void
    {
        $job->products()->delete();
        $items = StockItem::withoutGlobalScopes()->where('branch_id', $job->branch_id)->whereHas('services', fn ($q) => $q->whereIn('services.id', $serviceIds))->get();
        foreach ($items as $i) {
            $job->products()->create(['stock_item_id' => $i->id, 'qty' => $i->use_per_job, 'cost' => $i->costOf($i->use_per_job)]);
        }
    }

    public static function setProducts(JobSheet $job, array $rows): void
    {
        if ($job->stock_deducted) {
            self::fail('products', 'Job ready ho chuka hai, stock cut ho gaya hai.');
        }
        DB::transaction(function () use ($job, $rows) {
            $job->products()->delete();
            foreach ($rows as $r) {
                $i = StockItem::findOrFail($r['stock_item_id']);
                $job->products()->create(['stock_item_id' => $i->id, 'qty' => $r['qty'], 'cost' => $i->costOf($r['qty'])]);
            }
        });
    }

    public static function update(JobSheet $job, array $d): void
    {
        DB::transaction(function () use ($job, $d) {
            $current = $job->services()->pluck('service_id')->sort()->values()->all();
            $wanted = collect($d['services'] ?? $current)->map(fn ($x) => (int) $x)->sort()->values()->all();
            $usePackage = (bool) ($d['use_package'] ?? $job->use_package);
            $repriced = $wanted !== $current || $usePackage !== $job->use_package;
            if ($repriced && $job->invoice && $job->invoice->paid > 0) {
                self::fail('services', 'Is job ka payment aa chuka hai, services nahi badal sakte.');
            }
            $job->update(collect($d)->only(self::JOB_FIELDS)->all());
            if ($repriced) {
                self::setServices($job, $wanted, $job->stage !== 'draft');
                if ($job->ready_at && $job->priced()) {
                    Billing::forJob($job);
                }
            }
        });
    }

    /** Prices typed by hand: what the customer pays for each service, GST included. @param array<int, float> $prices by service id */
    public static function setPrices(JobSheet $job, array $prices): void
    {
        DB::transaction(function () use ($job, $prices) {
            $job = JobSheet::withoutGlobalScopes()->whereKey($job->id)->lockForUpdate()->first();
            if (! $job->manual_price) {
                self::fail('prices', 'Is job ka price list se laga hai.');
            }
            if ($job->stage === 'cancelled' || $job->invoice?->paid > 0) {
                self::fail('prices', 'Is job ka payment aa chuka hai ya job band hai, amount nahi badal sakte.');
            }
            foreach ($job->services()->whereNull('customer_package_item_id')->get() as $s) {
                if (array_key_exists($s->service_id, $prices)) {
                    $s->update(['price' => $prices[$s->service_id]]);
                }
            }
            if ($job->ready_at && $job->priced()) {
                $inv = Billing::forJob($job);
                // A "ready" message that has not gone out yet gets the right amount.
                $body = MessageTemplate::where('key', 'ready')->value('body') ?? '';
                $vars = self::vars($job) + ['name' => strtok($job->customer->name, ' '), 'shop' => Setting::get('business_name'), 'amt' => number_format($inv->total)];
                Message::where('job_sheet_id', $job->id)->where('template', 'ready')->where('status', 'pending')->update(['body' => WhatsApp::render($body, $vars), 'invoice_id' => $inv->id]);
            }
        });
    }

    public static function move(JobSheet $job, string $stage, User $by): JobSheet
    {
        return DB::transaction(function () use ($job, $stage, $by) {
            $job = JobSheet::withoutGlobalScopes()->whereKey($job->id)->lockForUpdate()->first();
            if ($job->stage === $stage) {
                return $job;
            }
            if (in_array($job->stage, ['cancelled', 'delivered'], true)) {
                self::fail('stage', 'Yeh job band ho chuka hai.');
            }
            if ($stage === 'cancelled') {
                return self::cancel($job, $by);
            }
            if ($job->stage === 'draft') {
                if ($stage !== 'received') {
                    self::fail('stage', 'Draft ko pehle Received me laaiye.');
                }
                self::setServices($job, $job->services()->pluck('service_id')->all());
                self::receive($job, $by);

                return $job;
            }

            if ($stage === 'delivered' && ! $job->priced()) {
                self::fail('prices', 'Pehle bill ka amount bharein, phir delivered karein.');
            }
            $job->update(['stage' => $stage, 'stage_at' => now()]);
            $job->stages()->create(['stage' => $stage, 'at' => now(), 'user_id' => $by->id]);
            if (in_array($stage, ['ready', 'delivered'], true)) {
                self::finish($job, $by);
            } elseif ($stage !== 'received' && WhatsApp::cloudReady() && $job->photos()->whereNull('shared_at')->exists()) {
                self::sendPhotos($job, $by);
            }
            if ($stage === 'delivered') {
                $job->update(['delivered_at' => now()]);
            }

            return $job;
        });
    }

    /** First time a job becomes ready: bill (once the amount is known), stock, incentive, next visit and the "Vehicle ready" message. */
    private static function finish(JobSheet $job, User $by): void
    {
        $inv = $job->priced() ? Billing::forJob($job) : null;
        if ($job->ready_at) {
            return;
        }
        $services = $job->services()->with('service')->get()->pluck('service');
        $kind = $services->contains('category', 'detailing') ? 'detailing' : 'wash';
        $job->update(['ready_at' => now(), 'qc_by' => $job->qc_by ?? $by->id, 'stock_deducted' => true,
            'incentive' => $job->washer_id ? (float) Setting::get('incentive_'.$kind) : 0]);
        foreach ($job->products()->get() as $p) {
            $item = StockItem::withoutGlobalScopes()->whereKey($p->stock_item_id)->lockForUpdate()->first();
            $qty = $p->qty / max(1, $item->factor);
            $item->decrement('stock', $qty);
            $item->moves()->create(['job_sheet_id' => $job->id, 'type' => 'use', 'qty' => -$qty, 'cost' => $p->cost, 'date' => today(), 'user_id' => $by->id]);
        }
        $job->vehicle->update(['next_due_at' => today()->addDays((int) $services->min('remind_days') ?: 15)]);
        WhatsApp::queue('ready', $job->customer, self::vars($job) + ['amt' => $inv ? number_format($inv->due() ?: $inv->total) : null],
            ['job_sheet_id' => $job->id, 'invoice_id' => $inv?->id, 'vehicle_id' => $job->vehicle_id, 'user_id' => $by->id]);
    }

    private static function cancel(JobSheet $job, User $by): JobSheet
    {
        if ($job->ready_at) {
            self::fail('stage', 'Ready ho chuka job cancel nahi ho sakta.');
        }
        self::releasePackage($job);
        $job->services()->update(['customer_package_item_id' => null]);
        $job->update(['stage' => 'cancelled', 'stage_at' => now()]);
        $job->stages()->create(['stage' => 'cancelled', 'at' => now(), 'user_id' => $by->id]);
        Message::where('job_sheet_id', $job->id)->where('status', 'pending')->update(['status' => 'skipped']);

        return $job;
    }

    public static function sendPhotos(JobSheet $job, User $by): ?Message
    {
        return WhatsApp::queue('photos', $job->customer, self::vars($job), ['job_sheet_id' => $job->id, 'vehicle_id' => $job->vehicle_id, 'user_id' => $by->id]);
    }

    public static function vars(JobSheet $job): array
    {
        return ['car' => trim($job->vehicle->model ?: 'vehicle'), 'plate' => $job->vehicle->plate, 'id' => '#'.$job->code(), 'services' => $job->serviceNames(),
            'time' => $job->promise_at?->format('h:i A') ?? 'jaldi', 'link' => url('/b/'.$job->public_token)];
    }

    private static function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }
}
