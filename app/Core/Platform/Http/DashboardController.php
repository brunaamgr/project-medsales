<?php

namespace App\Core\Platform\Http;

use App\Core\Modules\Models\TenantModule;
use App\Core\Platform\TenantOverview;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Contracts\View\View;

final class DashboardController
{
    public function __construct(private readonly TenantOverview $overview) {}

    public function __invoke(): View
    {
        $recent = Tenant::query()->orderBy('name')->limit(12)->get();
        // PL02 "Foco de hoje": cada contagem roda no contexto do próprio cliente e só a soma sai daqui.
        $resumo = $this->overview->many(Tenant::query()->get());

        return view('platform.dashboard', [
            'active' => Tenant::query()->where('status', 'active')->count(),
            'suspended' => Tenant::query()->where('status', 'suspended')->count(),
            'recent' => $recent,
            'resumo' => $resumo,
            'pending' => array_sum(array_column($resumo, 'pending')),
            'members' => array_sum(array_column($resumo, 'members')),
            'modulesTotal' => $this->overview->modulesTotal(),
            'modulesInUse' => TenantModule::inUseCount(),
        ]);
    }
}
