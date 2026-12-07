<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\TipoAcompanhamento;
use App\Modules\Acompanhamento\Models\TipoAtendimento;
use App\Modules\Operacao\Legado\AcaoRecusada;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Configurações > Tipos de atendimento e Tipos de acompanhamento (AC03a, ADR 0013): as gravações
 * que o lib/dados/catalogos.ts do legado fazia. As regras que o banco do legado (SQL 09) garantia
 * valem aqui, com as mesmas mensagens: nome repetido, ao menos um tipo ativo por duração e a
 * duração travada de um tipo já usado em atendimentos.
 */
final readonly class Catalogos
{
    use LeDados;

    public const MSG_SUMIU = 'Este item não existe mais. Recarregue a página.';

    public const MSG_EM_USO = 'Este tipo já é usado em atendimentos e não pode mudar de duração. Crie um tipo novo.';

    public const MSG_NOME_REPETIDO = 'Já existe um tipo com este nome.';

    private const ROTULOS_DURACAO = ['um_dia' => 'Um dia', 'periodo' => 'Com período'];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return list<array<string, mixed>>
     */
    public function tiposAtendimentoCarregar(array $dados): array
    {
        return TipoAtendimento::query()->orderBy('ordem')->orderBy('nome')->get()
            ->map(fn (TipoAtendimento $t): array => [
                'id' => $t->id, 'nome' => $t->nome, 'duracao' => $t->duracao, 'arquivado' => $t->arquivado, 'ordem' => $t->ordem,
            ])->all();
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{id: string}
     */
    public function tiposAtendimentoCriar(array $dados): array
    {
        $nome = $this->nomeValido($dados);
        $duracao = $this->duracao($dados);
        $tipos = TipoAtendimento::query()->lockForUpdate()->get();
        $this->recusarNomeRepetido($tipos->all(), $nome);

        $tipo = TipoAtendimento::query()->create([
            'nome' => $nome,
            'duracao' => $duracao,
            'arquivado' => false,
            'ordem' => (int) $tipos->max(fn (TipoAtendimento $t): int => $t->ordem ?? 0) + 1,
        ]);
        $this->audit->record('acompanhamento.tipo_atendimento.criado', $tipo);

        return ['id' => $tipo->id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function tiposAtendimentoRenomear(array $dados): array
    {
        $nome = $this->nomeValido($dados);
        $tipos = TipoAtendimento::query()->lockForUpdate()->get();
        $tipo = $tipos->firstWhere('id', $this->texto($dados, 'id')) ?? throw new AcaoRecusada(self::MSG_SUMIU, 404);
        $this->recusarNomeRepetido($tipos->where('id', '!=', $tipo->id)->all(), $nome);

        if ($tipo->nome !== $nome) {
            $antes = $tipo->nome;
            $tipo->update(['nome' => $nome]);
            $this->audit->record('acompanhamento.tipo_atendimento.renomeado', $tipo, ['nome' => $antes], ['nome' => $nome]);
        }

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function tiposAtendimentoMudarDuracao(array $dados): array
    {
        $duracao = $this->duracao($dados);
        $tipos = TipoAtendimento::query()->lockForUpdate()->get();
        $tipo = $tipos->firstWhere('id', $this->texto($dados, 'id')) ?? throw new AcaoRecusada(self::MSG_SUMIU, 404);
        if ($tipo->duracao === $duracao) {
            return ['ok' => true];
        }
        if ($this->ehUltimoAtivo($tipos->all(), $tipo)) {
            throw new AcaoRecusada($this->msgUltimo($tipo->duracao, 'mudar'));
        }
        if (Acompanhamento::query()->where('tipo_atendimento_id', $tipo->id)->exists()) {
            throw new AcaoRecusada(self::MSG_EM_USO);
        }

        $antes = $tipo->duracao;
        $tipo->update(['duracao' => $duracao]);
        $this->audit->record('acompanhamento.tipo_atendimento.duracao', $tipo, ['duracao' => $antes], ['duracao' => $duracao]);

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function tiposAtendimentoArquivar(array $dados): array
    {
        $arquivado = $this->booleano($dados, 'arquivado');
        $tipos = TipoAtendimento::query()->lockForUpdate()->get();
        $tipo = $tipos->firstWhere('id', $this->texto($dados, 'id')) ?? throw new AcaoRecusada(self::MSG_SUMIU, 404);
        if ($tipo->arquivado === $arquivado) {
            return ['ok' => true];
        }
        if ($arquivado && $this->ehUltimoAtivo($tipos->all(), $tipo)) {
            throw new AcaoRecusada($this->msgUltimo($tipo->duracao, 'arquivar'));
        }

        $tipo->update(['arquivado' => $arquivado]);
        $this->audit->record($arquivado ? 'acompanhamento.tipo_atendimento.arquivado' : 'acompanhamento.tipo_atendimento.reativado', $tipo);

        return ['ok' => true];
    }

    /**
     * Grava a ordem 1..n da lista mostrada (os ativos, na ordem nova).
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function tiposAtendimentoOrdenar(array $dados): array
    {
        $ids = $this->ids($dados, 'ids');
        if ($ids === [] || count(array_unique($ids)) !== count($ids)) {
            throw new AcaoRecusada('Pedido inválido');
        }
        $tipos = TipoAtendimento::query()->whereKey($ids)->lockForUpdate()->get()->keyBy('id');
        if ($tipos->count() !== count($ids)) {
            throw new AcaoRecusada(self::MSG_SUMIU, 404);
        }

        foreach ($ids as $i => $id) {
            $tipo = $tipos->get($id);
            if ($tipo instanceof TipoAtendimento && $tipo->ordem !== $i + 1) {
                $tipo->update(['ordem' => $i + 1]);
            }
        }
        $this->audit->record('acompanhamento.tipo_atendimento.ordenado', null, null, ['ids' => $ids]);

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{id: string}
     */
    public function tiposAcompanhamentoCriar(array $dados): array
    {
        $nome = $this->nomeValido($dados);
        $this->recusarNomeRepetido(TipoAcompanhamento::query()->lockForUpdate()->get()->all(), $nome);

        $tipo = TipoAcompanhamento::query()->create(['nome' => $nome, 'arquivado' => false]);
        $this->audit->record('acompanhamento.tipo_acompanhamento.criado', $tipo);

        return ['id' => $tipo->id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function tiposAcompanhamentoRenomear(array $dados): array
    {
        $nome = $this->nomeValido($dados);
        $tipos = TipoAcompanhamento::query()->lockForUpdate()->get();
        $tipo = $tipos->firstWhere('id', $this->texto($dados, 'id')) ?? throw new AcaoRecusada(self::MSG_SUMIU, 404);
        $this->recusarNomeRepetido($tipos->where('id', '!=', $tipo->id)->all(), $nome);

        if ($tipo->nome !== $nome) {
            $antes = $tipo->nome;
            $tipo->update(['nome' => $nome]);
            $this->audit->record('acompanhamento.tipo_acompanhamento.renomeado', $tipo, ['nome' => $antes], ['nome' => $nome]);
        }

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function tiposAcompanhamentoArquivar(array $dados): array
    {
        $arquivado = $this->booleano($dados, 'arquivado');
        $tipo = TipoAcompanhamento::query()->whereKey($this->texto($dados, 'id'))->first() ?? throw new AcaoRecusada(self::MSG_SUMIU, 404);
        if ($tipo->arquivado !== $arquivado) {
            $tipo->update(['arquivado' => $arquivado]);
            $this->audit->record($arquivado ? 'acompanhamento.tipo_acompanhamento.arquivado' : 'acompanhamento.tipo_acompanhamento.reativado', $tipo);
        }

        return ['ok' => true];
    }

    /** @param array<string, mixed> $dados */
    private function nomeValido(array $dados): string
    {
        $nome = $this->nomeLimpo($this->texto($dados, 'nome'));
        if (mb_strlen($nome) < 2) {
            throw new AcaoRecusada('Dê um nome.');
        }
        if (mb_strlen($nome) > 80) {
            throw new AcaoRecusada('Nome muito longo (até 80 letras).');
        }

        return $nome;
    }

    /** @param array<string, mixed> $dados */
    private function duracao(array $dados): string
    {
        $duracao = $this->texto($dados, 'duracao');

        return in_array($duracao, TipoAtendimento::DURACOES, true) ? $duracao : throw new AcaoRecusada('Pedido inválido');
    }

    /**
     * Mesmo nome sem olhar maiúsculas nem acentos (o localeCompare "base" do legado).
     *
     * @param  array<int|string, Model>  $existentes
     */
    private function recusarNomeRepetido(array $existentes, string $nome): void
    {
        $chave = $this->chaveDoNome($nome);
        foreach ($existentes as $e) {
            if ($this->chaveDoNome((string) $e->getAttribute('nome')) === $chave) {
                throw new AcaoRecusada(self::MSG_NOME_REPETIDO);
            }
        }
    }

    private function chaveDoNome(string $nome): string
    {
        return mb_strtolower(Str::ascii($nome));
    }

    /** @param array<int|string, TipoAtendimento> $todos */
    private function ehUltimoAtivo(array $todos, TipoAtendimento $tipo): bool
    {
        if ($tipo->arquivado) {
            return false;
        }
        foreach ($todos as $t) {
            if ($t->id !== $tipo->id && ! $t->arquivado && $t->duracao === $tipo->duracao) {
                return false;
            }
        }

        return true;
    }

    private function msgUltimo(string $duracao, string $acao): string
    {
        return sprintf('Precisa haver ao menos um tipo ativo "%s". Crie outro antes de %s este.', self::ROTULOS_DURACAO[$duracao] ?? $duracao, $acao);
    }
}
