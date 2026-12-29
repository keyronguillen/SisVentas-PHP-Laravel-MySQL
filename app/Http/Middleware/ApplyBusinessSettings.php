<?php

namespace App\Http\Middleware;

use App\Support\BusinessSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyBusinessSettings
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        BusinessSettings::apply();

        return $next($request);
    }
}
