<?php

namespace Database\Seeders;

use App\Core\Permissions\AccessSynchronizer;
use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Platform\SyncEntitlements;
use App\Core\Roles\Models\Role;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\Models\TenantDomain;
use App\Core\Tenancy\TenantContext;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\Unit;
use App\Core\Users\Models\User;
use App\Modules\Acompanhamento\Telas as TelasAcompanhamento;
use App\Modules\Operacao\Legado\Telas;
use App\Modules\Operacao\Pinhabel\Legado\Telas as TelasPinhabel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Cenário local: clientes com a Operação copiada da Mychelle (ADR 0012) e pessoas sintéticas.
 * Os dados da Operação nascem pelas próprias telas. Nunca roda em produção.
 *
 * Só configura o cliente na primeira vez: rodar de novo não desfaz ajustes feitos nas telas.
 */
class DemoSeeder extends Seeder
{
    /** Credencial sintética, só para o ambiente local. */
    public const PASSWORD = 'demo-local-medsales';

    /** Clientes da demonstração anterior, renomeados para preservar o que já foi testado. */
    private const RENAMED = ['alfa' => 'pinhabel', 'beta' => 'mychelleamaral'];

    public function run(AccessSynchronizer $access, TenantContext $context, SyncEntitlements $entitlements): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('DemoSeeder só roda em local/testing.');
        }

        $access->sync();

        $admin = $this->user('admin@medsales.example', 'Admin Demo');
        PlatformAdmin::query()->firstOrCreate(['user_id' => $admin->id], ['status' => 'active']);

        foreach (self::clients() as $slug => $client) {
            DB::transaction(function () use ($slug, $client, $context, $entitlements): void {
                $this->client($slug, $client, $context, $entitlements);
            });
        }
    }

    /** Sistemas externos da Pinhabel que viraram módulos (ADR 0021). */
    private const EXTERNOS = ['processos', 'scripts', 'bonificacoes', 'painelcomercial', 'painelcontrole', 'precificacao'];

    /** @return array<string, array{name: string, modules: list<string>, features: list<string>}> */
    private static function clients(): array
    {
        return [
            // Cada cliente com a linha da Operação copiada da produção dele, com todos os cards (ADR 0018).
            'pinhabel' => ['name' => 'Clínica Pinhabel', 'modules' => ['operacao', ...self::EXTERNOS], 'features' => ['operacao.pinhabel_painel', ...self::linha(TelasPinhabel::funcionalidades()), ...array_map(fn (string $m): string => "{$m}.painel", self::EXTERNOS), 'core.inicio_atalhos']],
            'mychelleamaral' => ['name' => 'Dra. Mychelle Amaral', 'modules' => ['operacao', 'acompanhamento', 'preanamnese'], 'features' => ['operacao.painel', ...self::linha(Telas::funcionalidades()), ...self::linha(TelasAcompanhamento::funcionalidades(), 'acompanhamento'), 'preanamnese.formulario', 'preanamnese.respostas', 'preanamnese.editor', 'core.inicio_atalhos']],
        ];
    }

    /**
     * @param  array<string, mixed>  $funcionalidades
     * @return list<string>
     */
    private static function linha(array $funcionalidades, string $modulo = 'operacao'): array
    {
        return array_map(fn (string $f): string => "{$modulo}.{$f}", array_keys($funcionalidades));
    }

    /** @param array{name: string, modules: list<string>, features: list<string>} $client */
    private function client(string $slug, array $client, TenantContext $context, SyncEntitlements $entitlements): void
    {
        if (Tenant::query()->where('slug', $slug)->exists()) {
            return;
        }

        $tenant = $this->rename($slug, $client['name'])
            ?? Tenant::query()->create(['name' => $client['name'], 'slug' => $slug, 'subdomain' => $slug]);

        TenantDomain::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'type' => 'subdomain'],
            ['host' => $slug.'.'.config()->string('tenancy.base_domain'), 'is_primary' => true, 'verified_at' => now()],
        );
        $entitlements->handle($tenant, $client['modules'], $client['features']);

        $context->run($tenant, function () use ($slug): void {
            $unit = Unit::query()->firstOrCreate(['name' => 'Principal']);
            $this->member("owner@{$slug}.example", 'Responsável Demo', 'tenant_owner', $unit);
            $this->member("recepcao@{$slug}.example", 'Recepção Demo', 'reception', $unit);
            $this->member("medico@{$slug}.example", 'Profissional Demo', 'doctor', $unit);
        });
    }

    private function rename(string $slug, string $name): ?Tenant
    {
        $old = array_search($slug, self::RENAMED, true);
        $tenant = $old === false ? null : Tenant::query()->where('slug', $old)->first();

        if ($tenant === null) {
            return null;
        }

        $tenant->update(['name' => $name, 'slug' => $slug, 'subdomain' => $slug]);

        foreach (['owner', 'recepcao'] as $login) {
            User::query()->where('email', "{$login}@{$old}.example")->first()?->update(['email' => "{$login}@{$slug}.example"]);
        }

        return $tenant;
    }

    private function member(string $email, string $name, string $role, Unit $unit): User
    {
        $user = $this->user($email, $name);
        $membership = Membership::query()->firstOrCreate(['user_id' => $user->id], ['status' => 'active', 'joined_at' => now()]);
        $membership->assignRole(Role::system($role));
        $membership->assignUnit($unit);

        return $user;
    }

    private function user(string $email, string $name): User
    {
        return User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => self::PASSWORD]);
    }
}
