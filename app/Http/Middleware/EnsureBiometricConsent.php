<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBiometricConsent
{
    /**
     * Nothing biometric happens until the user has explicitly opted in.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasBiometricConsent()) {
            return redirect()->route('consent.show');
        }

        return $next($request);
    }
}
