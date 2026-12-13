<?php

namespace App\Modules\Operacao\Pinhabel\Importacao;

use App\Core\Employees\EmployeeService;
use App\Core\Employees\FirstAccess;
use App\Core\Employees\Http\EmployeeController;
use App\Core\Employees\Profile;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\Unit;
use App\Modules\Operacao\Pinhabel\Models\Pessoa;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * PB13: as operadoras do legado viram funcionárias do cliente, com o mesmo nome (a consultora é
 * reconhecida pelo nome no histórico), perfil Adm para quem era admin, sem senha e com link de primeiro acesso.
 * A senha e as permissões por pessoa do legado não vêm: o acesso é o do perfil (Equipe e Perfis).
 */
final readonly class Equipe
{
    public function __construct(private EmployeeService $employees, private FirstAccess $firstAccess) {}

    /**
     * Sempre no contexto do cliente. Quem já está na Equipe com o mesmo nome não é duplicado.
     *
     * @param  list<array<string, mixed>>  $operadores
     * @return list<array{nome: string, login: string, perfil: string, consultora: bool, situacao: string, link: string|null}>
     */
    public function importar(array $operadores, bool $gerarLinks): array
    {
        $saida = [];
        foreach ($operadores as $operador) {
            $nome = trim(self::texto($operador['nome'] ?? null));
            if ($nome === '') {
                continue;
            }
            $consultora = trim(self::texto($operador['consultora'] ?? null)) !== '';
            $url = trim(self::texto($operador['url_gestao'] ?? null));
            $url = $url === '' ? null : mb_substr($url, 0, 500);
            $perfil = ($operador['admin'] ?? false) === true ? Profile::Adm : Profile::Comum;

            $existente = Membership::query()->with('user')->whereIn('status', ['active', 'suspended'])
                ->whereHas('user', fn ($u) => $u->where('name', $nome))->first();
            if ($existente !== null) {
                // Completa só o que falta da engrenagem; não mexe no que a administração já ajustou.
                if (! Pessoa::query()->where('user_id', $existente->user_id)->exists()) {
                    Pessoa::query()->create(['user_id' => $existente->user_id, 'consultora' => $consultora, 'url_gestao' => $url]);
                }
                $saida[] = ['nome' => $nome, 'login' => (string) $existente->login, 'perfil' => '-', 'consultora' => $consultora, 'situacao' => 'já estava na Equipe', 'link' => null];

                continue;
            }

            $login = $this->login($nome);
            $membership = $this->employees->createPending($nome, $login, $perfil, $this->unidades());
            Pessoa::query()->create(['user_id' => $membership->user_id, 'consultora' => $consultora, 'url_gestao' => $url]);

            $saida[] = [
                'nome' => $nome, 'login' => $login, 'perfil' => $perfil->label(), 'consultora' => $consultora,
                'situacao' => 'criada', 'link' => $gerarLinks ? $this->firstAccess->issue($membership) : null,
            ];
        }

        return $saida;
    }

    /** Primeiro nome sem acento; se já existir no cliente, ganha um número. */
    private function login(string $nome): string
    {
        $base = (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii(Str::before($nome.' ', ' '))));
        $base = str_pad($base === '' ? 'operadora' : mb_substr($base, 0, 30), 3, '0');

        for ($n = 1; ; $n++) {
            $login = $n === 1 ? $base : $base.$n;
            if (preg_match(EmployeeController::LOGIN, $login) === 1 && ! Membership::query()->where('login', $login)->exists()) {
                return $login;
            }
        }
    }

    /** @return Collection<int, Unit> */
    private function unidades(): Collection
    {
        $unidades = Unit::query()->where('status', 'active')->get();

        return $unidades->isEmpty() ? Unit::query()->whereKey(Unit::query()->create(['name' => 'Principal'])->id)->get() : $unidades;
    }

    private static function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
