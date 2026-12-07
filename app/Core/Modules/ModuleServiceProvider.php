<?php

namespace App\Core\Modules;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn () => new ModuleRegistry([
            app_path('Core/module.php'),
            ...(glob(app_path('Modules/*/module.php')) ?: []),
        ]));
    }

    public function boot(ModuleRegistry $registry): void
    {
        // @feature('modulo.funcionalidade') nas views do cliente. Fora do contexto de um cliente, use o controller.
        Blade::if('feature', fn (string $feature): bool => $this->app->make(Entitlements::class)->feature($feature));

        foreach ($registry->business() as $module) {
            // O módulo e cada parte dele (ADR 0018) carregam rotas, views e migrations com o próprio nome.
            foreach ($module->sections() as $name => $section) {
                $this->loadSection($module->slug, $name, $section['path'], $section['url']);
            }
        }
    }

    private function loadSection(string $module, string $name, string $path, string $url): void
    {
        if (is_file($routes = "{$path}/Routes/web.php") && ! $this->app->routesAreCached()) {
            Route::middleware(['web', 'auth', 'tenant.member', "module:{$module}"])
                ->prefix($url)
                ->name("{$name}.")
                ->group($routes);
        }

        // Páginas públicas do módulo no endereço do cliente, sem login (ADR 0014). O cliente vem do
        // endereço (ResolveTenant); módulo e funcionalidade desligados dão 404. Cada rota leva o próprio limite.
        if (is_file($public = "{$path}/Routes/public.php") && ! $this->app->routesAreCached()) {
            Route::middleware(['web', "module:{$module}"])
                ->name("{$name}.")
                ->group($public);
        }

        // Configurações do módulo feitas pela plataforma, por cliente.
        if (is_file($platform = "{$path}/Routes/platform.php") && ! $this->app->routesAreCached()) {
            Route::domain(config()->string('tenancy.platform_host'))
                ->middleware(['web', 'auth', 'platform'])
                ->prefix("clientes/{tenant}/{$name}")
                ->name("platform.modules.{$name}.")
                ->group($platform);
        }

        // Telas do módulo na plataforma que não são de um cliente específico.
        if (is_file($global = "{$path}/Routes/platform-global.php") && ! $this->app->routesAreCached()) {
            Route::domain(config()->string('tenancy.platform_host'))
                ->middleware(['web', 'auth', 'platform'])
                ->prefix("modulos/{$name}")
                ->name("platform.{$name}.")
                ->group($global);
        }

        if (is_dir($views = "{$path}/Views")) {
            $this->loadViewsFrom($views, $name);
        }

        if (is_dir($migrations = "{$path}/Database/Migrations")) {
            $this->loadMigrationsFrom($migrations);
        }
    }
}
