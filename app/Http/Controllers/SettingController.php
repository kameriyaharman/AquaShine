<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\MessageTemplate;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\ShopImage;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SettingController extends Controller
{
    public function index()
    {
        return ['settings' => Setting::forClient(), 'services' => Service::orderBy('sort')->orderBy('id')->get(), 'images' => ShopImage::forClient(), 'templates' => MessageTemplate::orderBy('id')->get(), 'branches' => Branch::orderBy('id')->get(),
            'demo' => Setting::whereKey('demo')->value('value') === '1', 'mail_ready' => ! in_array(config('mail.default'), ['log', 'array'], true)];
    }

    public function image(Request $r, string $kind)
    {
        if ($r->isMethod('delete')) {
            ShopImage::remove($kind);
        } else {
            $r->validate(['image' => 'required|file|mimes:jpg,jpeg,png,webp|max:8192|dimensions:min_width=100,min_height=100,max_width=4000,max_height=4000'],
                ['image.dimensions' => 'Photo kam se kam 100 px aur zyada se zyada 4000 px ki ho.', 'image.max' => 'Photo 8 MB se chhoti honi chahiye.', 'image.mimes' => 'JPG, PNG ya WebP photo daaliye.']);
            ShopImage::save($kind, $r->file('image'));
        }

        return ShopImage::forClient();
    }

    /** Removes the sample data. Asks for the password because it can't be undone. */
    public function clearDemo(Request $r)
    {
        $r->validate(['password' => 'required|current_password'], ['password.current_password' => 'Password galat hai.']);
        abort_unless(Artisan::call('crm:clear-demo', ['--force' => true]) === 0, 422, 'Demo data pehle hi hat chuka hai.');

        return $this->index();
    }

    public function update(Request $r)
    {
        $d = $r->validate([
            'settings' => 'sometimes|array', 'settings.*' => 'nullable|max:1000', 'settings.business_name' => 'sometimes|required|string|max:80', 'settings.gst_rate' => 'sometimes|required|numeric|min:0|max:50',
            'settings.gst_mode' => 'sometimes|in:exclusive,inclusive', 'settings.upi_id' => ['sometimes', 'nullable', 'regex:/^[\w.\-]{2,}@[A-Za-z][\w.\-]*$/'], 'settings.google_review' => 'sometimes|nullable|url:https|max:300',
            'settings.instagram' => 'sometimes|nullable|url:https|max:300', 'settings.facebook' => 'sometimes|nullable|url:https|max:300', 'settings.price_mode' => 'sometimes|in:manual,list', 'settings.wa_image' => 'sometimes|in:photo,logo', 'settings.wa_header' => 'sometimes|in:0,1', 'settings.wa_mode' => 'sometimes|in:link,cloud', 'settings.wa_version' => ['sometimes', 'regex:/^v\d+\.\d+$/'],
            'settings.wa_phone_id' => ['sometimes', 'nullable', 'regex:/^\d+$/'], 'settings.support_email' => 'sometimes|nullable|email',
            'settings.incentive_wash' => 'sometimes|required|numeric|min:0', 'settings.incentive_detailing' => 'sometimes|required|numeric|min:0', 'settings.incentive_qc' => 'sometimes|required|numeric|min:0',
            'settings.work_days' => 'sometimes|required|integer|min:1|max:31', 'settings.late_grace_min' => 'sometimes|required|integer|min:0|max:600', 'settings.payout_day' => 'sometimes|required|integer|min:1|max:28',
            'services' => 'sometimes|array', 'services.*.id' => 'nullable|integer|exists:services,id', 'services.*.name' => 'required|string|max:80', 'services.*.category' => 'required|in:wash,detailing',
            'services.*.price_hatch' => 'nullable|numeric|min:0', 'services.*.price_sedan' => 'nullable|numeric|min:0', 'services.*.price_suv' => 'nullable|numeric|min:0', 'services.*.price_bike' => 'nullable|numeric|min:0',
            'services.*.minutes' => 'nullable|integer|min:1|max:100000', 'services.*.remind_days' => 'required|integer|min:1|max:730', 'services.*.active' => 'boolean',
            'templates' => 'sometimes|array', 'templates.*.key' => 'required|exists:message_templates,key', 'templates.*.body' => 'required|string|max:900', 'templates.*.meta_name' => 'nullable|string|max:120', 'templates.*.language' => 'required|string|max:10',
        ], ['settings.upi_id.regex' => 'UPI ID aise likhein: name@bank', 'settings.*.url' => 'Poora link https:// ke saath daaliye.']);
        DB::transaction(function () use ($d) {
            foreach ($d['settings'] ?? [] as $k => $v) {
                // An empty secret means "leave the saved one alone".
                if (array_key_exists($k, Setting::DEFAULTS) && ! (in_array($k, Setting::SECRET, true) && ! $v)) {
                    Setting::put($k, (string) $v);
                }
            }
            foreach (array_values($d['services'] ?? []) as $i => $s) {
                $data = collect($s)->only('name', 'category', 'price_hatch', 'price_sedan', 'price_suv', 'price_bike', 'minutes', 'remind_days', 'active')->all() + ['sort' => $i];
                isset($s['id']) ? Service::findOrFail($s['id'])->update($data) : Service::create($data);
            }
            foreach ($d['templates'] ?? [] as $t) {
                MessageTemplate::where('key', $t['key'])->update(collect($t)->only('body', 'meta_name', 'language')->all());
            }
        });

        return $this->index();
    }

    public function branch(Request $r, ?Branch $branch = null)
    {
        $d = $r->validate(['name' => 'required|string|max:80', 'address' => 'nullable|string|max:250', 'phone' => 'nullable|string|max:20', 'lat' => 'nullable|required_with:lng|numeric|between:-90,90', 'lng' => 'nullable|required_with:lat|numeric|between:-180,180',
            'radius_m' => 'required|integer|min:20|max:5000', 'bays' => 'required|integer|min:1|max:50', 'cars_per_hour' => 'required|integer|min:1|max:500', 'open_hour' => 'required|integer|min:0|max:23', 'close_hour' => 'required|integer|gt:open_hour|max:24']);
        $branch?->exists ? $branch->update($d) : Branch::create($d);

        return $this->index();
    }

    // Support tickets: the owner sees all, everyone else their own.
    public function tickets(Request $r)
    {
        return ['tickets' => Ticket::with('user:id,name', 'messages.user:id,name')->when($r->user()->role !== 'owner', fn ($q) => $q->where('user_id', $r->user()->id))->latest('updated_at')->limit(50)->get(),
            'phone' => Setting::get('support_phone'), 'email' => Setting::get('support_email')];
    }

    public function openTicket(Request $r)
    {
        $d = $r->validate(['subject' => 'required|string|max:150', 'body' => 'required|string|max:3000']);
        $t = Ticket::create(['user_id' => $r->user()->id, 'subject' => $d['subject']]);
        $t->messages()->create(['user_id' => $r->user()->id, 'body' => $d['body']]);
        $to = Setting::get('support_email');
        if ($to && ! in_array(config('mail.default'), ['log', 'array'], true)) {
            $id = $t->id;
            $text = "#$id {$d['subject']}\n{$r->user()->name} ({$r->user()->mobile}), ".BranchContext::branch()->name."\n\n{$d['body']}";
            dispatch(function () use ($to, $text, $id) {
                try {
                    Mail::raw($text, fn ($m) => $m->to($to)->subject("Support ticket #$id"));
                } catch (Throwable $e) {
                    report($e);
                }
            })->afterResponse();
        }

        return $this->tickets($r);
    }

    public function replyTicket(Request $r, Ticket $ticket)
    {
        abort_unless($r->user()->role === 'owner' || $ticket->user_id === $r->user()->id, 404);
        $d = $r->validate(['body' => 'nullable|string|max:3000', 'status' => 'nullable|in:open,closed']);
        if (! empty($d['body'])) {
            $ticket->messages()->create(['user_id' => $r->user()->id, 'body' => $d['body']]);
        }
        $ticket->update(['status' => $d['status'] ?? 'open', 'updated_at' => now()]);

        return $this->tickets($r);
    }
}
