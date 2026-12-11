<?php
use App\Http\Middleware\{EnsureRole,EnsureActive};
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\{Exceptions,Middleware};
use Illuminate\Http\Request;
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php',commands: __DIR__.'/../routes/console.php',health:'/up')
    ->withMiddleware(function(Middleware $middleware):void {
        $middleware->alias(['role'=>EnsureRole::class,'active'=>EnsureActive::class]);

        // Vercel terminates HTTPS before the FrankenPHP container. Trust only
        // the forwarded protocol, not forwarded hosts, to avoid HTTP asset URLs
        // and secure-session inconsistencies behind its reverse proxy.
        if (filter_var(env('VERCEL', false), FILTER_VALIDATE_BOOLEAN)) {
            $middleware->trustProxies(
                at: '*',
                headers: Request::HEADER_X_FORWARDED_PROTO,
            );
        }
    })
    ->withExceptions(function(Exceptions $exceptions):void {})
    ->create();
