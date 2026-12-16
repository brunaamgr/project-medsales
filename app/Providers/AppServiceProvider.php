<?php

namespace App\Providers;

use App\Core\Modules\Entitlements;
use App\Core\Modules\ModuleRegistry;
use App\Core\Permissions\AccessResolver;
use App\Core\Permissions\SyncAccessCommand;
use App\Core\Platform\CreatePlatformAdminCommand;
use App\Core\Platform\GrantSupportAccessCommand;
use App\Core\Tenancy\QueueTenancy;
use App\Core\Tenancy\TenantContext;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Importacao\ImportarCommand;
use App\Modules\Operacao\Pinhabel\Importacao\ImportarSistemasCommand;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(Entitlements::class);
        $this->app->scoped(AccessResolver::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        (new QueueTenancy)->register();

        // Páginas públicas da pré-anamnese (ADR 0014): um contador por rota, por endereço e IP. O "throttle:n,1"
        // sem nome soma todas as rotas no mesmo contador e a paciente com vários anexos não conseguiria enviar.
        foreach (['preanamnese-pagina' => 60, 'preanamnese-arquivo' => 60, 'preanamnese-envio' => 10] as $nome => $porMinuto) {
            RateLimiter::for($nome, fn (Request $request) => Limit::perMinute($porMinuto)->by($nome.'|'.$request->getHost().'|'.$request->ip()));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncAccessCommand::class, CreatePlatformAdminCommand::class, GrantSupportAccessCommand::class, ImportarCommand::class, ImportarSistemasCommand::class]);
        }

        View::composer('components.layouts.app', function (ViewContract $view): void {
            $user = auth()->user();
            $access = app(AccessResolver::class);

            $view->with([
                'tenant' => app(TenantContext::class)->current(),
                'menu' => array_filter(
                    app(ModuleRegistry::class)->business(),
                    fn ($module) => $user instanceof User && $access->hasAnyIn($user, $module->slug),
                ),
            ]);
        });
    }
}
