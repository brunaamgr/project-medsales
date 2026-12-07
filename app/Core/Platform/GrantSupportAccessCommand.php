<?php

namespace App\Core\Platform;

use App\Core\Tenancy\Models\Tenant;
use Illuminate\Console\Command;

/** Aplica o acesso de suporte (ADR 0017) aos clientes já cadastrados. Pode rodar de novo sem duplicar. */
final class GrantSupportAccessCommand extends Command
{
    protected $signature = 'platform:acesso-suporte {--cliente= : subdomínio de um cliente só}';

    protected $description = 'Dá aos admins da plataforma o acesso de suporte (Super Adm) nos clientes';

    public function handle(SupportAccess $support): int
    {
        $subdomain = $this->option('cliente');
        $tenants = Tenant::query()
            ->when(is_string($subdomain) && $subdomain !== '', fn ($q) => $q->where('subdomain', $subdomain))
            ->orderBy('id')->get();

        if ($tenants->isEmpty()) {
            $this->error('Nenhum cliente encontrado.');

            return self::FAILURE;
        }

        foreach ($tenants as $tenant) {
            $this->line("{$tenant->name}: ".$support->grant($tenant).' acesso(s) novo(s).');
        }

        return self::SUCCESS;
    }
}
