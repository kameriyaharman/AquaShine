<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\AmcVisit;
use App\Models\JobSheet;
use App\Models\Photo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PhotoController extends Controller
{
    private const RULES = ['photo' => 'required|file|mimes:jpg,jpeg,png,webp|max:10240', 'label' => 'required|string|max:40'];

    public function job(Request $r, JobSheet $job)
    {
        JobController::guard($r, $job);
        $d = $r->validate(self::RULES);
        abort_if($job->photos()->count() >= 40, 422, 'Ek job me 40 photo tak hi.');

        return $job->photos()->create(['label' => $d['label'], 'path' => $r->file('photo')->store('photos/'.now()->format('Y-m')), 'user_id' => $r->user()->id]);
    }

    public function amc(Request $r, AmcVisit $visit)
    {
        self::guardVisit($r, $visit);
        $d = $r->validate(self::RULES);
        abort_if($visit->photos()->count() >= 200, 422, 'Ek visit me 200 photo tak hi.');

        return $visit->photos()->create(['label' => $d['label'], 'path' => $r->file('photo')->store('photos/'.now()->format('Y-m')), 'user_id' => $r->user()->id]);
    }

    public static function guardVisit(Request $r, AmcVisit $visit): AmcContract
    {
        $c = AmcContract::findOrFail($visit->amc_contract_id); // branch scope applies
        abort_unless($r->user()->canOpen('amc') || in_array($r->user()->id, $c->team ?? []), 403, 'Yeh visit aapko assign nahi hai.');

        return $c;
    }

    private function guardPhoto(Request $r, Photo $photo): void
    {
        $o = $photo->photoable; // null when it belongs to another branch
        abort_unless($o !== null, 404);
        $o instanceof JobSheet ? JobController::guard($r, $o) : self::guardVisit($r, $o);
    }

    public function show(Request $r, Photo $photo)
    {
        $this->guardPhoto($r, $photo);

        return self::file($photo->path);
    }

    public function destroy(Request $r, Photo $photo)
    {
        $this->guardPhoto($r, $photo);
        abort_unless($r->user()->canOpen('jobs') || $photo->user_id === $r->user()->id, 403);
        Storage::delete($photo->path);
        $photo->delete();

        return ['ok' => true];
    }

    public static function file(string $path)
    {
        abort_unless(Storage::exists($path), 404);

        return Storage::response($path, null, ['Cache-Control' => 'private, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }
}
