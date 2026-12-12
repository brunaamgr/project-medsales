<?php

namespace App\Core\Platform;

use App\Core\Invitations\Models\Invitation;
use App\Core\Modules\ModuleRegistry;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Core\Users\Models\Membership;

/**
 * Resumo de um cliente para as telas da plataforma (PL02): módulos ligados, pessoas e convites em aberto.
 * Cada leitura roda dentro do contexto do próprio cliente; nada cruza dados entre clientes.
 */
final readonly class TenantOverview
{
    public function __construct(
        private TenantContext $context,
        private ModuleRegistry $registry,
        private SyncEntitlements $entitlements,
    ) {}

    /** Quantos módulos de negócio existem para liberar. */
    public function modulesTotal(): int
    {
        return count($this->registry->business());
    }

    /** @return array{modules: int, members: int, pending: int} */
    public function of(Tenant $tenant): array
    {
        $negocio = array_keys($this->registry->business());

        return $this->context->run($tenant, fn (): array => [
            'modules' => count(array_intersect($this->entitlements->snapshot()['modules'], $negocio)),
            'members' => Membership::query()->where('support', false)->where('status', 'active')->count(),
            'pending' => Invitation::open()->where('expires_at', '>', now())->count(),
        ]);
    }

    /**
     * @param  iterable<Tenant>  $tenants
     * @return array<string, array{modules: int, members: int, pending: int}> chave: public_id
     */
    public function many(iterable $tenants): array
    {
        $resumo = [];
        foreach ($tenants as $tenant) {
            $resumo[$tenant->public_id] = $this->of($tenant);
        }

        return $resumo;
    }
}
