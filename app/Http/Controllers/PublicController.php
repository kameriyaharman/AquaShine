<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Photo;
use App\Models\Rating;
use App\Models\Service;
use App\Models\Setting;
use App\Services\ShopImage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Pages a customer opens without logging in. The unguessable token in the link is the key. */
class PublicController extends Controller
{
    /** @return array{0: ?Invoice, 1: ?JobSheet} */
    private function find(string $token): array
    {
        $inv = Invoice::where('public_token', $token)->first();

        return [$inv, $inv ? $inv->job : JobSheet::where('public_token', $token)->whereNotIn('stage', ['draft', 'cancelled'])->firstOrFail()];
    }

    public function bill(string $token)
    {
        [$inv, $job] = $this->find($token);
        $shop = ['name' => Setting::get('business_name'), 'images' => ShopImage::forClient(), 'google_review' => Setting::get('google_review'), 'instagram' => Setting::get('instagram'), 'facebook' => Setting::get('facebook')];

        return ['shop' => $shop, 'bill' => $inv ? collect(BillingController::data($inv))->except('id', 'job_id')->all() : null,
            'job' => $job ? ['code' => $job->code(), 'stage' => $job->stage, 'plate' => $job->vehicle->plate, 'car' => $job->vehicle->model, 'services' => $job->serviceNames(), 'promise_at' => $job->promise_at,
                'stages' => $job->stages->map(fn ($s) => $s->only('stage', 'at')), 'photos' => $job->photos->map(fn ($p) => ['label' => $p->label, 'url' => "/api/public/bill/$token/photos/{$p->id}"]),
                'rating' => $job->rating?->only('stars', 'comment'), 'can_rate' => $job->ready_at !== null, 'branch_id' => $job->branch_id] : null];
    }

    public function photo(string $token, int $photo)
    {
        [, $job] = $this->find($token);
        abort_unless($job !== null, 404);

        return PhotoController::file(Photo::where('photoable_type', JobSheet::class)->where('photoable_id', $job->id)->findOrFail($photo)->path);
    }

    public function pdf(string $token)
    {
        [$inv] = $this->find($token);
        abort_unless($inv !== null, 404);

        return BillingController::render($inv, 'a4')->stream($inv->code().'.pdf');
    }

    public function rate(Request $r, string $token)
    {
        [, $job] = $this->find($token);
        abort_unless($job?->ready_at !== null, 422, 'Gaadi ready hone ke baad rating de sakte hain.');
        $d = $r->validate(['stars' => 'required|integer|min:1|max:5', 'comment' => 'nullable|string|max:500']);
        Rating::updateOrCreate(['job_sheet_id' => $job->id], $d);

        return ['ok' => true];
    }

    public function reviewClick(string $token)
    {
        [$inv] = $this->find($token);
        $inv?->update(['review_clicked_at' => $inv->review_clicked_at ?? now()]);

        return ['ok' => true];
    }

    public function booking(Request $r)
    {
        $d = $r->validate(['branch' => 'nullable|integer', 'date' => 'nullable|date', 'r' => 'nullable|string|max:40']);
        $old = isset($d['r']) ? Appointment::where('public_token', $d['r'])->first() : null;
        $b = $old?->branch ?? (isset($d['branch']) ? Branch::find($d['branch']) : null) ?? Branch::orderBy('id')->firstOrFail();
        $day = Carbon::parse($d['date'] ?? 'today')->startOfDay();
        $slots = [];
        for ($h = $b->open_hour; $h < $b->close_hour; $h++) {
            $at = $day->copy()->setTime($h, 0);
            if ($at->isFuture()) {
                $slots[] = ['at' => $at->toIso8601String(), 'label' => $at->format('g:i A'), 'free' => max(0, $b->cars_per_hour - AppointmentController::taken($b, $at))];
            }
        }

        $list = Setting::get('price_mode') === 'list';

        return ['shop' => Setting::get('business_name'), 'images' => ShopImage::forClient(), 'branch' => $b->only('id', 'name', 'address', 'phone'), 'branches' => Branch::orderBy('id')->get(['id', 'name']), 'slots' => $slots, 'today' => today()->toDateString(),
            'services' => Service::where('active', true)->orderBy('sort')->get($list ? ['id', 'name', 'price_hatch', 'price_sedan', 'price_suv', 'price_bike'] : ['id', 'name']), 'show_prices' => $list,
            'old' => $old ? ['name' => strtok($old->name, ' '), 'vehicle' => $old->vehicle_model ?: $old->plate, 'status' => $old->status] : null];
    }

    public function book(Request $r)
    {
        if ($r->filled('r')) {
            $d = $r->validate(['r' => 'required|string|max:40', 'starts_at' => 'required|date|before:+61 days']);
            $a = Appointment::where('public_token', $d['r'])->whereIn('status', ['booked', 'missed'])->firstOrFail();
            $at = Carbon::parse($d['starts_at'])->setTimezone(config('app.timezone'));
            DB::transaction(function () use ($a, $at) {
                AppointmentController::checkSlot($a->branch, $at, $a->cars, $a->id);
                $a->update(['starts_at' => $at, 'status' => 'booked']);
            });
        } else {
            $d = $r->validate(array_merge(AppointmentController::RULES, ['branch' => 'required|exists:branches,id', 'starts_at' => 'required|date|before:+61 days']));
            abort_if(Appointment::where('mobile', $d['mobile'])->where('status', 'booked')->where('starts_at', '>', now())->count() >= 3, 422, 'Is number par pehle se 3 booking hain.');
            $a = AppointmentController::book(Branch::findOrFail($d['branch']), $d, 'link');
        }

        return ['at' => $a->starts_at, 'branch' => $a->branch->only('name', 'address', 'phone')];
    }

    /** The shop's own pictures. WhatsApp fetches them without a login. */
    public function image(string $file)
    {
        $path = 'shop/'.($file === 'photo.jpg' ? 'photo-wide.jpg' : $file);
        abort_unless(Storage::exists($path), 404);

        return Storage::response($path, null, ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function manifest()
    {
        return response()->json(['name' => Setting::get('business_name').' Staff', 'short_name' => 'BeuniqueS2 Staff', 'id' => '/staff', 'start_url' => '/staff', 'scope' => '/staff', 'display' => 'standalone', 'orientation' => 'portrait',
            'background_color' => '#0f2336', 'theme_color' => '#0f2336',
            'icons' => [['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'], ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'], ['src' => '/icons/icon-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable']]],
            200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES);
    }
}
