<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * No page reads a list from its URL: a list where a page expects one value
 * (`?q[]=1`, a hand-edited URL) is dropped, so the page opens with its
 * defaults instead of failing with a 500. Form bodies are not touched.
 */
class IgnoreArrayQueryParameters
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            $request->query->replace(array_filter(
                $request->query->all(),
                fn (mixed $value): bool => ! is_array($value),
            ));
        }

        return $next($request);
    }
}
