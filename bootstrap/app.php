<?php

use App\Console\Commands\ImportOldCrmDataCommand;
use App\Http\Middleware\EnsureModuleAccess;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        ImportOldCrmDataCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\EnsureActiveUser::class,
            \App\Http\Middleware\IdentifyAuditBrowser::class,
            \App\Http\Middleware\ReadOnlyRole::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'module' => EnsureModuleAccess::class,
            'deny.department' => \App\Http\Middleware\DenyDepartments::class,
            'deny.role' => \App\Http\Middleware\DenyRoles::class,
            'readonly.role' => \App\Http\Middleware\ReadOnlyRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
