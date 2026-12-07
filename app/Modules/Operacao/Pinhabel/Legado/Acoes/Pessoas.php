<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Legado\PaginaLegado;
use App\Modules\Operacao\Pinhabel\Models\Pessoa;
use Illuminate\Support\Facades\Auth;

/**
 * As "operadoras" da Pinhabel no SaaS (PB02). Login, senha e acessos são da Equipe e dos Perfis;
 * aqui fica só o que era da operadora no legado: ser consultora e o painel de Gestão que ela abre.
 * A lista tem quem entra na Gestão Operacional, no formato do lib/admin.mjs.
 */
final readonly class Pessoas
{
    use Dados;

    /** O card Gestão só abre https destes domínios (mesma regra do legado). */
    private const DOMINIOS_GESTAO = ['clinicapinhabel.com.br', 'medsalesbr.com'];

    public function __construct(private AuditLogger $audit, private AccessResolver $access, private PaginaLegado $pagina) {}

    /**
     * Para os filtros de consultora das telas.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarOperadores(array $dados): array
    {
        return ['ok' => true, 'operadores' => array_map(
            fn (array $o): array => array_diff_key($o, ['id' => true]),
            $this->operadores(),
        )];
    }

    /**
     * Tela Operadoras da engrenagem (quem administra a Equipe).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function adminListarOperadores(array $dados): array
    {
        $this->exige('core.usuario.view');

        return ['ok' => true, 'operadores' => $this->operadores()];
    }

    /**
     * Grava "é consultora" e o painel de Gestão de uma pessoa da Equipe. Link vazio preserva o atual.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function adminUpsertOperador(array $dados): array
    {
        $this->exige('core.usuario.update');
        $id = $this->texto($dados, 'id', 26) ?? throw new AcaoRecusada('pessoa obrigatória');
        $membership = Membership::query()->with('user')->where('public_id', $id)->where('status', 'active')->first();
        $user = $membership->user ?? throw new AcaoRecusada('pessoa não encontrada na Equipe');

        $url = $this->texto($dados, 'urlGestao', 500);
        if ($url !== null && ! self::urlGestaoValida($url)) {
            throw new AcaoRecusada('link de Gestão inválido (use um https de clinicapinhabel.com.br)');
        }

        $pessoa = Pessoa::query()->firstOrNew(['user_id' => $user->id]);
        $pessoa->consultora = $this->texto($dados, 'consultora') !== null;
        if ($url !== null) {
            $pessoa->url_gestao = $url;
        }
        $pessoa->save();
        $this->audit->record('operacao_pinhabel.pessoa.atualizada', $pessoa, after: ['consultora' => $pessoa->consultora, 'url_gestao' => $pessoa->url_gestao]);

        return ['ok' => true, 'operador' => $user->name];
    }

    /** https de clinicapinhabel.com.br / medsalesbr.com (ou subdomínio). */
    public static function urlGestaoValida(string $url): bool
    {
        $partes = parse_url($url);
        if (! is_array($partes) || ($partes['scheme'] ?? '') !== 'https' || ! isset($partes['host'])) {
            return false;
        }
        $host = mb_strtolower($partes['host']);
        foreach (self::DOMINIOS_GESTAO as $d) {
            if ($host === $d || str_ends_with($host, '.'.$d)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Quem está ativa na Equipe e entra na Gestão Operacional, por nome.
     *
     * @return list<array{id: string, nome: string, hash: string, consultora: string, admin: bool, urlGestao: string, permissoes: string}>
     */
    private function operadores(): array
    {
        $pessoas = Pessoa::query()->get()->keyBy('user_id');
        $lista = [];
        foreach (Membership::query()->with('user')->where('status', 'active')->get() as $m) {
            $user = $m->user;
            if (! $user instanceof User || ! $user->isActive() || ! $this->pagina->temAcesso($user)) {
                continue;
            }
            $pessoa = $pessoas->get($user->id);
            $chaves = $this->pagina->chaves($user);
            $lista[] = [
                'id' => $m->public_id,
                'nome' => $user->name,
                'hash' => '',
                'consultora' => $pessoa?->consultora === true ? $user->name : '',
                'admin' => $this->pagina->ehAdmin($chaves),
                'urlGestao' => $pessoa === null ? '' : (string) $pessoa->url_gestao,
                'permissoes' => implode(',', $chaves),
            ];
        }
        usort($lista, fn (array $a, array $b): int => strcasecmp($a['nome'], $b['nome']));

        return $lista;
    }

    private function exige(string $permissao): void
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $this->access->allows($user, $permissao)) {
            throw new AcaoRecusada('Você não tem permissão para isso.', 403);
        }
    }
}
