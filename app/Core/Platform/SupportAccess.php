<?php

namespace App\Core\Platform;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Roles\Models\Role;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\Unit;
use App\Core\Users\Models\User;
use App\Shared\Support\Transaction;

/**
 * Acesso de suporte da MedSales (ADR 0017): cada admin ativo da plataforma vira Super Adm do cliente,
 * marcado como suporte. A clínica vê, mas não altera; só a plataforma remove.
 */
final readonly class SupportAccess
{
    public function __construct(
        private TenantContext $context,
        private AccessResolver $access,
        private AuditLogger $audit,
    ) {}

    /**
     * Concede a todos os admins ativos. Idempotente: quem já tem vínculo no cliente (da equipe,
     * de suporte ou removido pela plataforma) fica como está.
     */
    public function grant(Tenant $tenant): int
    {
        $users = User::query()
            ->whereIn('id', PlatformAdmin::query()->where('status', 'active')->select('user_id'))
            ->where('status', 'active')->whereNotNull('email')->orderBy('id')->get();

        /** @var list<int> $granted */
        $granted = $this->context->run($tenant, fn (): array => Transaction::run(function () use ($users): array {
            $granted = [];

            foreach ($users as $user) {
                if (Membership::query()->where('user_id', $user->id)->lockForUpdate()->exists()) {
                    continue;
                }

                $membership = new Membership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
                $membership->support = true;
                $membership->save();
                $membership->assignRole(Role::system('tenant_owner'));

                // Com uma única unidade não há o que escolher.
                $units = Unit::query()->where('status', 'active')->limit(2)->get();
                if ($units->count() === 1) {
                    $membership->assignUnit($units->sole());
                }

                $granted[] = $user->id;
            }

            return $granted;
        }));

        // Auditoria da plataforma, como as demais ações sobre o cliente.
        foreach ($granted as $userId) {
            $this->audit->record('platform.tenant.support_granted', $tenant, after: ['usuario' => $userId]);
        }

        $this->access->flush();

        return count($granted);
    }

    /** Tira o acesso de suporte; o nome e o histórico do que a pessoa fez permanecem. */
    public function revoke(Tenant $tenant, string $membership): void
    {
        $userId = $this->context->run($tenant, fn (): int => Transaction::run(function () use ($membership): int {
            $target = Membership::query()->where('public_id', $membership)->where('support', true)
                ->where('status', '!=', 'removed')->lockForUpdate()->firstOrFail();

            $target->status = 'removed';
            $target->save();
            $target->roles()->detach();
            $target->units()->detach();

            return $target->user_id;
        }));

        $this->audit->record('platform.tenant.support_revoked', $tenant, after: ['usuario' => $userId]);

        $this->access->flush();
    }
}
