<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use STS\FilamentImpersonate\Facades\Impersonation;
use Symfony\Component\HttpFoundation\Response;

/** Anyone signed in with a temporary password chooses their own before going any further. */
class RequireOwnPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            ! $request->user('web')?->must_change_password
            || Impersonation::isImpersonating()
            || $request->routeIs('filament.admin.auth.choose-password', 'filament.admin.auth.logout')
        ) {
            return $next($request);
        }

        return redirect()->route('filament.admin.auth.choose-password');
    }
}
