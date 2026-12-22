<?php

namespace RachidLaasri\LaravelInstaller\Middleware;

use Closure;
use RachidLaasri\LaravelInstaller\Repositories\ApplicationStatusRepositoryInterface;

class ApplicationStatus
{
    public function handle($request, Closure $next)
    {
        // LOCAL DEV: license check disabled for local setup/testing
        return $next($request);

        // return app(ApplicationStatusRepositoryInterface::class)->next($request, $next);
    }
}
