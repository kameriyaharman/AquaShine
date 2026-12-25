<?php

namespace App\Http\Middleware;

use App\Support\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SetBranch
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if (! $u->active) {
            Auth::logout();
            abort(401, 'Aapka account band hai.');
        }
        BranchContext::set($u->role === 'owner' ? (int) $request->session()->get('branch_id', $u->branch_id) : $u->branch_id);

        return $next($request);
    }
}
