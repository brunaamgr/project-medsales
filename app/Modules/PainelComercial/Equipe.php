<?php

namespace App\Modules\PainelComercial;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\PainelComercial\Comissao\Vendas;
use App\Modules\PainelComercial\Models\MetasDoMes;
use App\Modules\PainelComercial\Models\Vendedora;

/** As vendedoras ativas e o usuário da Equipe de cada uma, que abre o painel individual (GE4, ADR 0021). */
final readonly class Equipe
{
    public const PERMISSAO = 'painelcomercial.individual.view';

    public function __construct(private AuditLogger $audit, private AccessResolver $access) {}

    /** @return list<array{id: int, nome: string, usuario: string|null}> */
    public function vendedoras(): array
    {
        $vinculos = Membership::query()->get()->keyBy('user_id');

        return array_values(Vendedora::query()->orderBy('ordem')->orderBy('id')->get()
            ->map(fn (Vendedora $v): array => ['id' => $v->id, 'nome' => $v->nome, 'usuario' => $v->user_id === null ? null : $vinculos->get($v->user_id)?->public_id])->all());
    }

    /** @return list<array{id: string, nome: string, acesso: bool}> quem está ativo na Equipe, mais quem já é vendedora */
    public function usuarios(): array
    {
        $ligados = Vendedora::query()->whereNotNull('user_id')->pluck('user_id')->all();
        $lista = [];
        foreach (Membership::query()->with('user')->where('support', false)->get() as $m) {
            if ($m->user instanceof User && ($m->status === 'active' || in_array($m->user_id, $ligados, true))) {
                $lista[] = ['id' => $m->public_id, 'nome' => $m->user->name, 'acesso' => $this->access->allows($m->user, self::PERMISSAO)];
            }
        }
        usort($lista, fn (array $a, array $b): int => strcasecmp($a['nome'], $b['nome']));

        return $lista;
    }

    /**
     * Troca a lista. Quem continua é o mesmo registro, pelo nome ou, se o nome mudou, pelo id: o plano de
     * desenvolvimento dela vai junto. Quem sai da lista perde o plano.
     *
     * @param  list<array{id?: int|null, nome: string, usuario?: string|null}>  $novas
     */
    public function guardar(array $novas, MetasDoMes $linha): void
    {
        $antes = $this->vendedoras();
        $atuais = Vendedora::query()->lockForUpdate()->get();
        $escolhidas = $nomes = $pessoas = [];
        foreach ($novas as $i => $nova) {
            $nome = trim($nova['nome']);
            $chave = Vendas::normalizar($nome);
            if (isset($nomes[$chave])) {
                throw new AcaoRecusada("A vendedora {$nome} está repetida.");
            }
            $nomes[$chave] = $i;
            $pessoas[$i] = $this->usuario($nova['usuario'] ?? null, $atuais->pluck('user_id')->all());
            if ($pessoas[$i] !== null && count(array_keys($pessoas, $pessoas[$i], true)) > 1) {
                throw new AcaoRecusada('O mesmo usuário está em duas vendedoras.');
            }
        }
        foreach ($atuais as $v) {
            $i = $nomes[Vendas::normalizar($v->nome)] ?? null;
            if ($i !== null) {
                $escolhidas[$i] = $v;
            }
        }
        foreach ($novas as $i => $nova) {
            $v = isset($escolhidas[$i]) || ! isset($nova['id']) ? null : $atuais->firstWhere('id', (int) $nova['id']);
            if ($v !== null && ! in_array($v, $escolhidas, true)) {
                $escolhidas[$i] = $v;
            }
        }
        foreach ($atuais as $v) {
            $i = array_search($v, $escolhidas, true);
            if ($i === false) {
                $v->delete();
            } elseif ($v->user_id !== $pessoas[$i]) {
                // Solta antes de ligar: duas vendedoras podem trocar de usuário entre si.
                $v->fill(['user_id' => null])->save();
            }
        }
        foreach ($novas as $i => $nova) {
            ($escolhidas[$i] ?? new Vendedora)->fill(['nome' => trim($nova['nome']), 'user_id' => $pessoas[$i], 'ordem' => $i])->save();
        }
        $depois = $this->vendedoras();
        if ($antes !== $depois) {
            $this->audit->record('painelcomercial.vendedoras.salvas', $linha, ['vendedoras' => $antes], ['vendedoras' => $depois]);
        }
    }

    /** @param array<array-key, mixed> $ligados */
    private function usuario(?string $id, array $ligados): ?int
    {
        if ($id === null || $id === '') {
            return null;
        }
        $m = Membership::query()->where('public_id', $id)->where('support', false)->first();
        if ($m === null || ($m->status !== 'active' && ! in_array($m->user_id, $ligados, true))) {
            throw new AcaoRecusada('O usuário escolhido não está ativo na Equipe.');
        }

        return $m->user_id;
    }
}
