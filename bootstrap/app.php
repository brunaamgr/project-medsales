<?php

use App\Core\Modules\Http\EnsureFeature;
use App\Core\Modules\Http\EnsureModule;
use App\Core\Permissions\Http\EnsurePermission;
use App\Core\Platform\Http\EnsurePlatformAdmin;
use App\Core\Tenancy\Http\EnsureActiveMembership;
use App\Core\Tenancy\Http\ResolveTenant;
use App\Shared\Http\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [__DIR__.'/../routes/platform.php', __DIR__.'/../routes/web.php'],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->web(prepend: [ResolveTenant::class]);
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'tenant.member' => EnsureActiveMembership::class,
            'platform' => EnsurePlatformAdmin::class,
            'module' => EnsureModule::class,
            'feature' => EnsureFeature::class,
            'permission' => EnsurePermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Quando a validação falha, o formulário volta preenchido pela sessão: chaves de integração ficam fora disso.
        $exceptions->dontFlash(['token', 'conta_google']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
