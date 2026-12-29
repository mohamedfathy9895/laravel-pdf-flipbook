<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Keeps other sites from showing the pages of publishers in a frame and stealing their clicks. */
final class NotFramed
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        return $response;
    }
}
