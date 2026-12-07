<?php

namespace App\Core\Platform\Http;

use App\Core\Modules\Models\TenantModule;
use App\Core\Modules\ModuleRegistry;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Contracts\View\View;

final class DashboardController
{
    public function __construct(private readonly ModuleRegistry $registry) {}

    public function __invoke(): View
    {
        return view('platform.dashboard', [
            'active' => Tenant::query()->where('status', 'active')->count(),
            'suspended' => Tenant::query()->where('status', 'suspended')->count(),
            'recent' => Tenant::query()->orderBy('name')->limit(12)->get(),
            'modulesTotal' => count($this->registry->business()),
            'modulesInUse' => TenantModule::inUseCount(),
        ]);
    }
}
