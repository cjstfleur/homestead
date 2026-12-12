<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hide the Fortify registration routes unless the deployment opts in.
 *
 * The routes stay registered so generated Wayfinder helpers do not depend on
 * the environment used at build time.
 */
class EnsureRegistrationIsEnabled
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('register', 'register.store') && ! config('fortify.registration_enabled')) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }
}
