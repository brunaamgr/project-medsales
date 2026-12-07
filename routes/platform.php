<?php

use App\Core\Platform\Http\AuditController;
use App\Core\Platform\Http\DashboardController;
use App\Core\Platform\Http\ModuleController;
use App\Core\Platform\Http\TenantController;
use App\Core\Tenancy\Http\BrandingAssetController;
use App\Core\Tenancy\Http\BrandingController;
use Illuminate\Support\Facades\Route;

// Carregado antes de web.php: no host da plataforma, estas rotas vencem as do tenant.
Route::domain(config()->string('tenancy.platform_host'))
    ->middleware(['auth', 'platform'])
    ->name('platform.')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/auditoria', AuditController::class)->name('audit');
        Route::prefix('modulos')->name('catalog.')->group(function (): void {
            Route::get('/', [ModuleController::class, 'index'])->name('index');
            Route::get('/{module}', [ModuleController::class, 'show'])->name('show');
            Route::post('/{module}/liberacao', [ModuleController::class, 'review'])->name('review');
            Route::put('/{module}/liberacao', [ModuleController::class, 'apply'])->name('apply');
        });

        Route::get('/clientes', [TenantController::class, 'index'])->name('tenants.index');
        Route::get('/clientes/novo', [TenantController::class, 'create'])->name('tenants.create');
        Route::get('/clientes/subdominio', [TenantController::class, 'availability'])->middleware('throttle:60,1')->name('tenants.availability');
        Route::post('/clientes', [TenantController::class, 'store'])->name('tenants.store');
        Route::get('/clientes/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
        Route::put('/clientes/{tenant}/modulos', [TenantController::class, 'entitlements'])->name('tenants.entitlements');
        Route::get('/clientes/{tenant}/identidade', [BrandingController::class, 'edit'])->name('tenants.branding.edit');
        Route::put('/clientes/{tenant}/identidade', [BrandingController::class, 'update'])->name('tenants.branding.update');
        Route::get('/clientes/{tenant}/identidade/logo', [BrandingAssetController::class, 'logo'])->name('tenants.branding.logo');
        Route::get('/clientes/{tenant}/identidade/tema.css', [BrandingAssetController::class, 'theme'])->name('tenants.branding.theme');
        Route::put('/clientes/{tenant}/status', [TenantController::class, 'status'])->name('tenants.status');
        Route::delete('/clientes/{tenant}/suporte/{membership}', [TenantController::class, 'revokeSupport'])->name('tenants.support.revoke');
        Route::post('/clientes/{tenant}/convites', [TenantController::class, 'invite'])->middleware('throttle:20,1')->name('tenants.invite');
    });
