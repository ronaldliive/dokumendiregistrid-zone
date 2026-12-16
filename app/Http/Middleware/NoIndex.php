<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class NoIndex
{
    public const HEADER = 'noindex, nofollow, noarchive';

    public static function apply(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', self::HEADER);

        return $response;
    }

    public function handle(Request $request, Closure $next): Response
    {
        return self::apply($next($request));
    }
}
