<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\LoginOtp;
use App\Models\Setting;
use App\Models\User;
use App\Services\WhatsApp;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const AREAS = ['dashboard', 'jobs', 'appointments', 'customers', 'packages', 'amc', 'billing', 'stock', 'staff', 'reports', 'settings'];

    public function login(Request $r)
    {
        $d = $r->validate(['login' => 'required|string|max:100', 'password' => 'required|string|max:200']);
        $key = 'login:'.strtolower($d['login']);
        if (RateLimiter::tooManyAttempts($key, 8)) {
            throw ValidationException::withMessages(['login' => 'Bahut zyada koshish ho gayi. 15 minute baad try karein.']);
        }
        $u = User::where('active', true)->whereNotNull('password')->where(fn ($q) => $q->where('mobile', $d['login'])->orWhere('email', $d['login']))->first();
        if (! $u || ! Hash::check($d['password'], $u->password)) {
            RateLimiter::hit($key, 900);
            throw ValidationException::withMessages(['login' => 'Mobile / email ya password galat hai.']);
        }
        RateLimiter::clear($key);

        return $this->enter($r, $u);
    }

    /** Staff login code. Goes on WhatsApp when connected; otherwise the manager reads it out from the Staff page. */
    public function otp(Request $r)
    {
        $d = $r->validate(['mobile' => 'required|digits:10']);
        $u = User::where('active', true)->where('mobile', $d['mobile'])->first();
        $cloud = WhatsApp::cloudReady();
        if ($u && RateLimiter::attempt('otp:'.$u->id, 5, fn () => true, 900)) {
            $code = (string) random_int(1000, 9999);
            LoginOtp::updateOrCreate(['user_id' => $u->id], ['code' => $code, 'attempts' => 0, 'expires_at' => now()->addMinutes(10)]);
            if ($cloud) {
                WhatsApp::otp($u, $code);
            }
        }

        // Same answer for unknown numbers, so the form can't be used to find staff numbers.
        return ['via' => $cloud ? 'whatsapp' : 'manager'];
    }

    public function verify(Request $r)
    {
        $d = $r->validate(['mobile' => 'required|digits:10', 'code' => 'required|digits:4']);
        $u = User::where('active', true)->where('mobile', $d['mobile'])->first();
        $otp = $u?->otp;
        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= 5) {
            throw ValidationException::withMessages(['code' => 'OTP galat hai ya expire ho gaya. Naya OTP lein.']);
        }
        $otp->increment('attempts');
        if (! hash_equals($otp->code, $d['code'])) {
            throw ValidationException::withMessages(['code' => 'OTP galat hai.']);
        }
        $otp->delete();

        return $this->enter($r, $u);
    }

    private function enter(Request $r, User $u)
    {
        Auth::login($u, true);
        $r->session()->regenerate();
        BranchContext::set($u->branch_id);

        return $this->me();
    }

    public function me()
    {
        $u = Auth::user();

        return ['id' => $u->id, 'name' => $u->name, 'mobile' => $u->mobile, 'role' => $u->role, 'job_title' => $u->job_title, 'bay' => $u->bay,
            'shift' => substr($u->shift_start, 0, 5).'–'.substr($u->shift_end, 0, 5), 'has_password' => (bool) $u->password,
            'areas' => array_values(array_filter(self::AREAS, fn ($a) => $u->canOpen($a))),
            'branch' => BranchContext::branch(), 'branches' => $u->role === 'owner' ? Branch::orderBy('id')->get(['id', 'name']) : [],
            'business' => Setting::get('business_name'), 'wa_mode' => WhatsApp::cloudReady() ? 'cloud' : 'link'];
    }

    public function branch(Request $r)
    {
        abort_unless($r->user()->role === 'owner', 403);
        $d = $r->validate(['id' => 'required|exists:branches,id']);
        $r->session()->put('branch_id', (int) $d['id']);
        BranchContext::set((int) $d['id']);

        return $this->me();
    }

    public function password(Request $r)
    {
        $u = $r->user();
        $d = $r->validate(['current' => $u->password ? 'required|current_password' : 'nullable', 'password' => 'required|string|min:8|max:200']);
        $u->update(['password' => $d['password']]);

        return ['ok' => true];
    }

    public function logout(Request $r)
    {
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return ['ok' => true];
    }
}
