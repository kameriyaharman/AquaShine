<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CanOpen
{
    public function handle(Request $request, Closure $next, string ...$areas)
    {
        foreach ($areas as $a) {
            if ($request->user()->canOpen($a)) {
                return $next($request);
            }
        }
        abort(403, 'Aapke role ko iski permission nahi hai.');
    }
}
