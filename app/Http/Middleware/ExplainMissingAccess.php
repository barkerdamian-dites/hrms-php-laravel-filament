<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Someone whose role opens no pages is told so; the home page would otherwise redirect to itself forever. */
class ExplainMissingAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('filament.admin.home') && Filament::getCurrentOrDefaultPanel()->getRedirectUrl() === Filament::getUrl()) {
            return redirect()->route('filament.admin.auth.no-access');
        }

        return $next($request);
    }
}
