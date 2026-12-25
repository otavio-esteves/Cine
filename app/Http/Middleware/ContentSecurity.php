<?php

namespace App\Http\Middleware;

use App\Editorial\TmdbEpisodeStills;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class ContentSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $origin = $request->attributes->get('cine.embed_origin');
        $frameSource = is_string($origin) ? " frame-src $origin;" : '';
        $stillSource = $request->routeIs('catalog.title') ? ' '.TmdbEpisodeStills::IMAGE_BASE.'/' : '';
        if (! app()->environment('local') || ! Vite::isRunningHot()) {
            $response->headers->set('Content-Security-Policy', "default-src 'self'; base-uri 'none'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; script-src 'self'; style-src 'self'; img-src 'self'{$stillSource}; connect-src 'self'; media-src 'self' blob:; worker-src 'self' blob:;".$frameSource);
        } elseif ($frameSource !== '') {
            $response->headers->set('Content-Security-Policy', trim($frameSource));
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
