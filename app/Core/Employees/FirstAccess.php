<?php

namespace App\Core\Employees;

use App\Core\Audit\AuditLogger;
use App\Core\Employees\Models\FirstAccessToken;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantUrl;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Shared\Support\Transaction;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PB13: link de primeiro acesso de conta sem senha conhecida (importada ou criada sem senha).
 * O link vale uma vez, por 7 dias, só no endereço do cliente; um link novo cancela os anteriores.
 */
final readonly class FirstAccess
{
    public const DAYS = 7;

    public function __construct(private TenantContext $context, private AuditLogger $audit) {}

    /** Devolve o endereço completo; o token só existe aqui, no banco fica o hash. */
    public function issue(Membership $membership, ?User $actor = null): string
    {
        if ($membership->status !== 'active' || $membership->user === null || $membership->user->email !== null) {
            throw ValidationException::withMessages(['first_access' => 'Só dá para gerar o link para conta ativa criada pelo cliente.']);
        }

        $token = Str::random(64);

        Transaction::run(function () use ($membership, $actor, $token): void {
            $this->revoke($membership);
            FirstAccessToken::query()->create([
                'membership_id' => $membership->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(self::DAYS),
                'created_by' => $actor?->id,
            ]);
            $this->audit->record('funcionario.primeiro_acesso.gerado', $membership);
        });

        $tenant = $this->context->current();
        assert($tenant !== null);

        return TenantUrl::to($tenant, "primeiro-acesso/{$token}");
    }

    /** Link em aberto, de conta ativa. O escopo do tenant já recusa link de outro cliente. */
    public function find(string $token): ?FirstAccessToken
    {
        $link = FirstAccessToken::query()->with('membership.user')->where('token_hash', hash('sha256', $token))->first();

        return $link !== null && $link->isOpen() && $link->membership->status === 'active' ? $link : null;
    }

    public function complete(string $token, string $password): Membership
    {
        return Transaction::run(function () use ($token, $password): Membership {
            $link = FirstAccessToken::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            $membership = $link?->membership;
            $user = $membership?->user;

            if ($link === null || ! $link->isOpen() || $membership?->status !== 'active' || $user === null) {
                throw ValidationException::withMessages(['password' => 'Link inválido ou expirado. Peça um novo para a administração.']);
            }

            $user->update(['password' => $password]);
            $link->update(['used_at' => now()]);
            $this->audit->record('funcionario.primeiro_acesso.concluido', $membership, actorId: $user->id);

            return $membership;
        });
    }

    /** Cancela os links em aberto (link novo, senha trocada pela administração). */
    public function revoke(Membership $membership): void
    {
        FirstAccessToken::query()->where('membership_id', $membership->id)
            ->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }
}
