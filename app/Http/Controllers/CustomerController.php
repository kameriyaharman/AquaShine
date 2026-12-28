<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\JobSheet;
use App\Models\Vehicle;
use App\Services\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    private function base()
    {
        return Customer::query()
            ->withCount(['jobs as visits' => fn ($q) => $q->withoutGlobalScopes()->whereNotIn('stage', ['draft', 'cancelled'])])
            ->withMax(['jobs as last_visit' => fn ($q) => $q->withoutGlobalScopes()], 'received_at')
            ->withSum(['invoices as spent' => fn ($q) => $q->withoutGlobalScopes()], 'paid');
    }

    private function segment($q, ?string $s)
    {
        return match ($s) {
            'vip' => $q->whereJsonContains('tags', 'VIP'),
            'b2b' => $q->where('type', 'b2b'),
            'lost' => $q->whereHas('vehicles', fn ($v) => $v->whereNotNull('last_visit_at'))->whereDoesntHave('vehicles', fn ($v) => $v->where('last_visit_at', '>', now()->subDays(60))),
            'package' => $q->whereHas('packages', fn ($p) => $p->live()),
            default => $q,
        };
    }

    public function index(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:60', 'segment' => 'nullable|in:vip,b2b,lost,package', 'page' => 'nullable|integer']);
        $q = $this->segment($this->base()->with('vehicles', 'packages.package', 'packages.items'), $d['segment'] ?? null);
        if (! empty($d['q'])) {
            $like = '%'.addcslashes($d['q'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('mobile', 'like', $like)
                ->orWhereHas('vehicles', fn ($v) => $v->where('number', 'like', '%'.(Vehicle::normalize($d['q']) ?: '-').'%')));
        }
        $page = $q->orderByDesc('last_visit')->orderByDesc('id')->paginate(25);
        $counts = JobSheet::withoutGlobalScopes()->whereNotIn('stage', ['draft', 'cancelled'])->selectRaw('customer_id, count(*) c')->groupBy('customer_id')->pluck('c');

        return ['stats' => [
            'total' => Customer::count(), 'new' => Customer::where('created_at', '>=', now()->startOfMonth())->count(),
            'repeat' => $counts->count() ? (int) round($counts->filter(fn ($c) => $c > 1)->count() / $counts->count() * 100) : 0,
            'b2b' => Customer::where('type', 'b2b')->count(), 'b2b_vehicles' => Vehicle::whereHas('customer', fn ($c) => $c->where('type', 'b2b'))->count(),
            'lost' => $this->segment(Customer::query(), 'lost')->count(),
        ], 'rows' => collect($page->items())->map(fn ($c) => $this->row($c)), 'page' => $page->currentPage(), 'pages' => $page->lastPage()];
    }

    private function row(Customer $c): array
    {
        $pk = $c->packages->filter(fn ($p) => $p->status() !== 'Expired')->sortByDesc('expires_on')->first();

        return $c->only('id', 'name', 'mobile', 'email', 'type', 'notes', 'wa_opt_out', 'visits', 'last_visit') + ['tags' => $c->tags ?? [], 'spent' => (float) $c->spent,
            'vehicles' => $c->vehicles->map(fn ($v) => $v->only('id', 'plate', 'type', 'model', 'color')), 'package' => $pk ? ['name' => $pk->package->name, 'tier' => $pk->package->tier, 'left' => $pk->left()] : null,
            'next_due' => $c->vehicles->whereNotNull('next_due_at')->min('next_due_at')?->format('Y-m-d')];
    }

    public function show(int $customer)
    {
        $c = $this->base()->with('vehicles', 'packages.package', 'packages.items')->findOrFail($customer);
        $jobs = JobSheet::withoutGlobalScopes()->with('services', 'vehicle', 'invoice')->withCount('photos')->where('customer_id', $c->id)->whereNotIn('stage', ['draft', 'cancelled'])->latest('received_at')->limit(30)->get();

        return $this->row($c) + ['history' => $jobs->map(fn ($j) => ['id' => $j->id, 'date' => $j->received_at, 'plate' => $j->vehicle->plate, 'service' => $j->serviceNames(),
            'amount' => $j->invoice?->total, 'package' => $j->services->whereNotNull('customer_package_item_id')->isNotEmpty(), 'photos' => $j->photos_count]),
            'bought' => $c->packages->sortByDesc('bought_on')->map(fn (CustomerPackage $p) => $p->setRelation('customer', $c)->summary())->values()];
    }

    private function rules(?Customer $c = null): array
    {
        return ['name' => 'required|string|max:120', 'mobile' => ['required', 'digits:10', Rule::unique('customers')->ignore($c)], 'email' => 'nullable|email|max:150',
            'type' => 'required|in:individual,b2b', 'tags' => 'nullable|array|max:10', 'tags.*' => 'string|max:20', 'notes' => 'nullable|string|max:1000', 'wa_opt_out' => 'boolean'];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules() + ['vehicle_number' => 'nullable|string|max:20', 'vehicle_type' => 'nullable|in:hatch,sedan,suv,bike', 'model' => 'nullable|string|max:80']);
        $c = DB::transaction(function () use ($d) {
            $c = Customer::create(collect($d)->except('vehicle_number', 'vehicle_type', 'model')->all());
            if (! empty($d['vehicle_number'])) {
                $this->addVehicle($c, $d['vehicle_number'], $d['vehicle_type'] ?? 'sedan', $d['model'] ?? null);
            }

            return $c;
        });

        return $this->show($c->id);
    }

    public function update(Request $r, Customer $customer)
    {
        $customer->update($r->validate($this->rules($customer)));

        return $this->show($customer->id);
    }

    public function vehicle(Request $r, Customer $customer)
    {
        $d = $r->validate(['number' => 'required|string|max:20', 'type' => 'required|in:hatch,sedan,suv,bike', 'model' => 'nullable|string|max:80', 'color' => 'nullable|string|max:40']);
        $this->addVehicle($customer, $d['number'], $d['type'], $d['model'] ?? null, $d['color'] ?? null);

        return $this->show($customer->id);
    }

    private function addVehicle(Customer $c, string $number, string $type, ?string $model, ?string $color = null): void
    {
        $n = Vehicle::normalize($number);
        if (strlen($n) < 4 || strlen($n) > 15 || Vehicle::where('number', $n)->exists()) {
            throw ValidationException::withMessages(['vehicle_number' => strlen($n) < 4 || strlen($n) > 15 ? 'Sahi vehicle number daaliye.' : 'Yeh vehicle pehle se kisi customer ke paas hai.']);
        }
        $c->vehicles()->create(['number' => $n, 'type' => $type, 'model' => $model, 'color' => $color]);
    }

    /** CSV with a header row: name, mobile, vehicle_number, vehicle_type, model, email */
    public function import(Request $r)
    {
        $r->validate(['file' => 'required|file|mimes:csv,txt|max:5120']);
        $h = fopen($r->file('file')->getRealPath(), 'r');
        $head = array_map(fn ($x) => str_replace([' ', "\u{FEFF}"], ['_', ''], strtolower(trim((string) $x))), fgetcsv($h, null, ',', '"', '') ?: []);
        if (! in_array('name', $head) || ! in_array('mobile', $head)) {
            throw ValidationException::withMessages(['file' => 'Pehli line me "name" aur "mobile" column hona chahiye.']);
        }
        $added = $vehicles = 0;
        $skipped = [];
        for ($line = 2; ($row = fgetcsv($h, null, ',', '"', '')) !== false; $line++) {
            if ($row === [null]) {
                continue;
            }
            $x = array_combine($head, array_pad(array_slice($row, 0, count($head)), count($head), ''));
            $mobile = substr(preg_replace('/\D/', '', $x['mobile']), -10);
            $name = trim(mb_convert_encoding($x['name'], 'UTF-8', 'UTF-8'));
            if (strlen($mobile) !== 10 || $name === '') {
                $skipped[] = $line;

                continue;
            }
            $c = Customer::firstOrCreate(['mobile' => $mobile], ['name' => mb_substr($name, 0, 120), 'email' => filter_var($x['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null]);
            $added += $c->wasRecentlyCreated ? 1 : 0;
            $n = Vehicle::normalize($x['vehicle_number'] ?? '');
            if (strlen($n) >= 4 && strlen($n) <= 15 && ! Vehicle::where('number', $n)->exists()) {
                $type = strtolower(trim($x['vehicle_type'] ?? ''));
                $c->vehicles()->create(['number' => $n, 'type' => in_array($type, ['hatch', 'sedan', 'suv', 'bike']) ? $type : 'sedan', 'model' => mb_substr(trim($x['model'] ?? ''), 0, 80) ?: null]);
                $vehicles++;
            }
        }
        fclose($h);

        return ['customers' => $added, 'vehicles' => $vehicles, 'skipped_lines' => array_slice($skipped, 0, 50)];
    }

    /** Queues one message per customer. With count_only it just says how many would get it. */
    public function broadcast(Request $r)
    {
        $d = $r->validate(['segment' => 'nullable|in:vip,b2b,lost,package', 'body' => 'required_unless:count_only,true|nullable|string|max:900', 'count_only' => 'boolean']);
        $q = $this->segment(Customer::where('wa_opt_out', false), $d['segment'] ?? null);
        if ($d['count_only'] ?? false) {
            return ['count' => $q->count()];
        }
        // {message} is the only free part, so in API mode the approved "broadcast" template stays valid.
        $n = 0;
        foreach ($q->get() as $c) {
            if (WhatsApp::queue('broadcast', $c, ['message' => $d['body']], ['user_id' => $r->user()->id])) {
                $n++;
            }
        }

        return ['count' => $n];
    }
}
