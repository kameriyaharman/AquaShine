<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Invoice;
use App\Models\Setting;
use App\Services\Billing;
use App\Services\ShopImage;
use App\Services\WhatsApp;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class BillingController extends Controller
{
    public function index(Request $r)
    {
        $d = $r->validate(['status' => 'nullable|in:paid,unpaid', 'date' => 'nullable|date', 'q' => 'nullable|string|max:60', 'page' => 'nullable|integer']);
        $q = Invoice::with('customer', 'job.vehicle', 'payments');
        if ($d['status'] ?? null) {
            $q->where('status', $d['status'] === 'paid' ? '=' : '!=', 'paid');
        }
        if ($d['date'] ?? null) {
            $q->whereDate('date', $d['date']);
        }
        if ($d['q'] ?? null) {
            $like = '%'.addcslashes($d['q'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('number', (int) preg_replace('/\D/', '', $d['q']))->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('mobile', 'like', $like)));
        }
        $page = $q->orderByDesc('number')->paginate(20);
        $today = Invoice::whereDate('date', today())->get();
        $unpaid = Invoice::where('status', '!=', 'paid')->get();

        return ['stats' => ['billed' => $today->sum('total'), 'bills' => $today->count(), 'unpaid' => $unpaid->sum(fn ($i) => $i->due()), 'unpaid_bills' => $unpaid->count(),
            'paperless' => $today->count() ? (int) round($today->filter(fn ($i) => array_intersect($i->sent_via ?? [], ['whatsapp', 'email', 'sms']))->count() / $today->count() * 100) : null,
            'reviews' => Invoice::whereDate('review_clicked_at', today())->count()],
            'rows' => collect($page->items())->map(fn ($i) => ['id' => $i->id, 'code' => $i->code(), 'date' => $i->date->format('Y-m-d'), 'plate' => $i->job?->vehicle?->plate, 'customer' => $i->customer->name, 'total' => $i->total, 'kind' => $i->kind,
                'mode' => $i->payments->last()?->mode ?? ($i->package_discount > 0 && $i->total <= 0 ? 'package' : null), 'sent_via' => $i->sent_via ?? [], 'status' => $i->status]),
            'page' => $page->currentPage(), 'pages' => $page->lastPage()];
    }

    /** Everything a bill shows, on screen, in the PDF and on the customer's phone. */
    public static function data(Invoice $i): array
    {
        $i->load('lines', 'payments', 'customer', 'job.vehicle', 'branch');
        $pk = CustomerPackage::with('package', 'items')->where('customer_id', $i->customer_id)->live()->orderBy('expires_on')->get()->first(fn ($p) => $p->status() !== 'Expired');

        return $i->only('id', 'kind', 'subtotal', 'package_discount', 'discount', 'taxable', 'gst_rate', 'gst', 'round_off', 'total', 'paid', 'status') + [
            'code' => $i->code(), 'date' => $i->date->format('Y-m-d'), 'due' => $i->due(), 'token' => $i->public_token, 'link' => url('/b/'.$i->public_token),
            'lines' => $i->lines->map(fn ($l) => $l->only('name', 'amount')), 'payments' => $i->payments->map(fn ($p) => $p->only('amount', 'mode', 'paid_at')),
            'customer' => $i->customer->name, 'plate' => $i->job?->vehicle?->plate, 'car' => $i->job?->vehicle?->model, 'job_id' => $i->job_sheet_id, 'job_code' => $i->job?->code(),
            'package_left' => $pk ? $pk->package->name.': '.($pk->left() === null ? 'unlimited' : $pk->left().' washes').' left' : null,
            'next_due' => $i->job?->vehicle?->next_due_at?->format('Y-m-d'), 'upi' => Billing::upiLink($i), 'sent_via' => $i->sent_via ?? [],
            'gst_included' => $i->gst > 0 && abs($i->subtotal - $i->package_discount - $i->discount - $i->taxable - $i->gst) < 0.02,
            'shop' => ['name' => Setting::get('business_name'), 'images' => ShopImage::forClient(), 'gstin' => Setting::get('gstin'), 'phone' => $i->branch->phone ?: Setting::get('phone'), 'address' => $i->branch->address,
                'google_review' => Setting::get('google_review'), 'instagram' => Setting::get('instagram'), 'facebook' => Setting::get('facebook')],
        ];
    }

    public function show(Invoice $invoice)
    {
        return self::data($invoice) + ['mobile' => $invoice->customer->mobile, 'email' => $invoice->customer->email];
    }

    public function store(Request $r)
    {
        $d = $r->validate(['mobile' => 'required|digits:10', 'name' => 'required|string|max:120', 'lines' => 'required|array|min:1|max:30', 'lines.*.name' => 'required|string|max:120',
            'lines.*.amount' => 'required|numeric|min:0.01|max:9999999', 'discount' => 'nullable|numeric|min:0']);
        $c = Customer::firstOrCreate(['mobile' => $d['mobile']], ['name' => $d['name']]);

        return $this->show(Billing::manual($c, array_map(fn ($l) => [$l['name'], (float) $l['amount']], $d['lines']), (float) ($d['discount'] ?? 0)));
    }

    public function pay(Request $r, Invoice $invoice)
    {
        $d = $r->validate(['amount' => 'required|numeric|min:0.01', 'mode' => 'required|in:upi,cash,card,bank']);

        return $this->show(Billing::pay($invoice, (float) $d['amount'], $d['mode'], $r->user()));
    }

    public function discount(Request $r, Invoice $invoice)
    {
        abort_unless($r->user()->canOpen('staff'), 403, 'Discount owner ya manager hi de sakte hain.');
        $d = $r->validate(['discount' => 'required|numeric|min:0|max:'.max(0, $invoice->subtotal - $invoice->package_discount)]);
        DB::transaction(function () use ($invoice, $d) {
            $i = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            abort_if($i->paid > 0, 422, 'Payment aane ke baad discount nahi badal sakte.');
            $t = Billing::totals($i->subtotal, $i->package_discount, (float) $d['discount'], (bool) $i->job?->manual_price);
            $i->update($t + ['status' => $t['total'] <= 0 ? 'paid' : 'unpaid']);
        });

        return $this->show($invoice->fresh());
    }

    public function send(Request $r, Invoice $invoice)
    {
        $d = $r->validate(['via' => 'required|in:whatsapp,email,sms,print', 'email' => 'nullable|email']);
        if ($d['via'] === 'whatsapp') {
            return ['message' => MessageController::row(WhatsApp::queue('invoice', $invoice->customer, ['id' => $invoice->code(), 'amt' => number_format($invoice->total), 'link' => url('/b/'.$invoice->public_token)],
                ['invoice_id' => $invoice->id, 'job_sheet_id' => $invoice->job_sheet_id, 'user_id' => $r->user()->id]))];
        }
        if ($d['via'] === 'email') {
            $to = $d['email'] ?? $invoice->customer->email;
            if (! $to) {
                throw ValidationException::withMessages(['email' => 'Customer ka email daaliye.']);
            }
            if (in_array(config('mail.default'), ['log', 'array'], true) && ! app()->runningUnitTests()) {
                throw ValidationException::withMessages(['email' => 'Email (SMTP) abhi server par set nahi hai.']);
            }
            $data = self::data($invoice);
            Mail::raw("Namaste {$data['customer']},\n\nAapka bill {$data['code']} attached hai. Total: Rs. ".number_format($data['total'])."\n{$data['link']}\n\n{$data['shop']['name']}",
                fn ($m) => $m->to($to)->subject($data['code'].' · '.$data['shop']['name'])->attachData(self::render($invoice, 'a4')->output(), $data['code'].'.pdf', ['mime' => 'application/pdf']));
            if (! $invoice->customer->email) {
                $invoice->customer->update(['email' => $to]);
            }
        }
        $invoice->markSent($d['via']);

        return $this->show($invoice->fresh());
    }

    public static function render(Invoice $i, string $size)
    {
        $pdf = Pdf::loadView('pdf.invoice', ['i' => self::data($i), 'logo' => ShopImage::logoData(), 'thermal' => $size === 'thermal']);

        return $size === 'thermal' ? $pdf->setPaper([0, 0, 226.77, 430 + 18 * $i->lines->count()]) : $pdf->setPaper('a4');
    }

    public function pdf(Request $r, Invoice $invoice)
    {
        return self::render($invoice, $r->query('size') === 'thermal' ? 'thermal' : 'a4')->stream($invoice->code().'.pdf');
    }
}
