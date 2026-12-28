<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Cierra la sesión de los usuarios desactivados, sin importar cómo entraron.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->is_active) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Livewire ofrece recargar la página al recibir un 419.
        abort_if($request->expectsJson() || $request->hasHeader('X-Livewire'), 419);

        return to_route('login')->withErrors(['email' => __('auth.inactive')]);
    }
}
