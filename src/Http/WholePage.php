<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Page;
use Symfony\Component\HttpFoundation\Response;

/**
 * Livewire and Inertia change pages without loading them, for example after signing in.
 * Our pages would keep the styles and scripts of the site, so both are told to load them.
 */
final class WholePage
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->headers->has('X-Inertia')) {
            return new Page('', 409, ['X-Inertia-Location' => $request->fullUrl()]);
        }
        if ($request->isMethod('GET') && $request->headers->has('X-Livewire-Navigate')) {
            return new Page('<!DOCTYPE html><html><head><meta http-equiv="refresh" content="0; url='.e($request->fullUrl()).'"></head><body></body></html>', 200, ['Cache-Control' => 'no-store', 'Vary' => 'X-Livewire-Navigate']);
        }

        return $next($request);
    }
}
