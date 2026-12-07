<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\Beneficiario;
use App\Modules\Operacao\Pinhabel\Models\DespesaFixa;
use App\Modules\Operacao\Pinhabel\Models\Saida;
use Illuminate\Support\Carbon;

/**
 * Beneficiários e despesas fixas das saídas da Pinhabel (PB08), como o lib/despesas.mjs da
 * ponte dela. Beneficiário: um por nome (sem diferenciar maiúsculas), com a categoria padrão
 * gravada no primeiro uso. Despesa fixa: modelo que gera saídas pendentes para os próximos
 * 60 dias quando alguém aperta o botão (sem rotina automática).
 */
final readonly class Despesas
{
    use Dados, Registros;

    public function __construct(private AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function listarBeneficiarios(): array
    {
        $itens = Beneficiario::query()->get()->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (Beneficiario $b): array => $this->beneficiario($b))->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * Se o nome já existe, devolve o existente.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarBeneficiario(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        $existe = $this->beneficiarioDoNome($nome);
        if ($existe !== null) {
            return ['ok' => true, 'jaExistia' => true, 'beneficiario' => $this->beneficiario($existe)];
        }

        $b = Beneficiario::query()->create([
            'nome' => $nome, 'nome_busca' => self::norm($nome),
            'categoria_padrao' => $this->texto($dados, 'categoriaPadrao'),
            'subcategoria_padrao' => $this->texto($dados, 'subcategoriaPadrao'),
            'sem_padrao' => self::sim($dados['semPadrao'] ?? false),
        ]);

        return ['ok' => true, 'beneficiario' => $this->beneficiario($b)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarBeneficiario(array $dados): array
    {
        $b = $this->beneficiarioPorId($dados);
        $patch = [];
        if (array_key_exists('nome', $dados)) {
            $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
            $outro = $this->beneficiarioDoNome($nome);
            if ($outro !== null && $outro->id !== $b->id) {
                throw new AcaoRecusada('já existe um beneficiário com esse nome');
            }
            $patch += ['nome' => $nome, 'nome_busca' => self::norm($nome)];
        }
        foreach (['categoriaPadrao' => 'categoria_padrao', 'subcategoriaPadrao' => 'subcategoria_padrao'] as $campo => $coluna) {
            if (array_key_exists($campo, $dados)) {
                $patch[$coluna] = $this->texto($dados, $campo);
            }
        }
        if (array_key_exists('semPadrao', $dados)) {
            $patch['sem_padrao'] = self::sim($dados['semPadrao']);
        }
        $b->update($patch);

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerBeneficiario(array $dados): array
    {
        $b = $this->beneficiarioPorId($dados);
        $this->audit->record('operacao_pinhabel.beneficiario.removido', $b, before: ['nome' => $b->nome]);
        $b->delete();

        return ['ok' => true];
    }

    /**
     * Ao salvar uma saída: cria o beneficiário que ainda não existe; o que existe sem categoria
     * padrão (e não é de várias categorias) passa a ter a categoria usada.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function finalizarBeneficiario(array $dados): array
    {
        $nome = $this->texto($dados, 'nome');
        if ($nome === null) {
            return ['ok' => true, 'gravou' => false];
        }
        $categoria = $this->texto($dados, 'categoria');
        $sub = $this->texto($dados, 'subcategoria');

        $b = $this->beneficiarioDoNome($nome);
        if ($b === null) {
            Beneficiario::query()->create(['nome' => $nome, 'nome_busca' => self::norm($nome), 'categoria_padrao' => $categoria, 'subcategoria_padrao' => $sub, 'sem_padrao' => false]);

            return ['ok' => true, 'criado' => true, 'gravou' => true];
        }
        if ($b->sem_padrao || trim((string) $b->categoria_padrao) !== '' || $categoria === null) {
            return ['ok' => true, 'gravou' => false];
        }
        $b->update(['categoria_padrao' => $categoria, 'subcategoria_padrao' => $sub]);

        return ['ok' => true, 'gravou' => true];
    }

    /** @return array<string, mixed> */
    public function listarDespesasFixas(): array
    {
        $itens = DespesaFixa::query()->get()
            ->sort(fn (DespesaFixa $a, DespesaFixa $b): int => ((int) $b->ativo <=> (int) $a->ativo) ?: strnatcasecmp($a->nome, $b->nome))
            ->map(fn (DespesaFixa $f): array => [
                'id' => $f->public_id,
                'nome' => $f->nome,
                'valorPadrao' => $f->valor_padrao === null ? null : (float) $f->valor_padrao,
                'observacao' => (string) $f->observacao,
                'categoria' => (string) $f->categoria,
                'subcategoria' => (string) $f->subcategoria,
                'forma_pagamento' => (string) $f->forma_pagamento,
                'recorrencia' => $f->recorrencia,
                'diaVencimento' => $f->dia_vencimento,
                'ativo' => $f->ativo,
                'criadoEm' => (string) $f->created_at?->toIso8601String(),
            ])->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarDespesaFixa(array $dados): array
    {
        if ($this->texto($dados, 'nome') === null) {
            throw new AcaoRecusada('nome obrigatório');
        }
        $fixa = DespesaFixa::query()->create($this->fixa($dados));
        $this->audit->record('operacao_pinhabel.despesa_fixa.criada', $fixa, after: $fixa->only(['nome', 'valor_padrao', 'recorrencia', 'dia_vencimento']));

        return ['ok' => true, 'id' => $fixa->public_id];
    }

    /**
     * Vale para as próximas pendentes; o que já foi lançado não muda.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarDespesaFixa(array $dados): array
    {
        $fixa = $this->fixaPorId($dados);
        $patch = $this->fixa($dados);
        if (array_key_exists('nome', $patch) && $patch['nome'] === '') {
            throw new AcaoRecusada('nome obrigatório');
        }
        $antes = $fixa->only(array_keys($patch));
        $fixa->update($patch);
        $this->audit->record('operacao_pinhabel.despesa_fixa.atualizada', $fixa, before: $antes, after: $fixa->only(array_keys($patch)));

        return ['ok' => true];
    }

    /**
     * Remove o modelo; as saídas já lançadas por ele ficam.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerDespesaFixa(array $dados): array
    {
        $fixa = $this->fixaPorId($dados);
        $this->audit->record('operacao_pinhabel.despesa_fixa.removida', $fixa, before: $fixa->only(['nome', 'valor_padrao', 'recorrencia', 'dia_vencimento', 'ativo']));
        $fixa->delete();

        return ['ok' => true];
    }

    /**
     * Saídas pendentes das fixas ativas de hoje até 60 dias depois; no máximo uma por fixa e data.
     *
     * @return array<string, mixed>
     */
    public function gerarPendentesDespesasFixas(): array
    {
        $hoje = Carbon::parse(self::hoje());
        $limite = $hoje->copy()->addDays(60);

        $jaTem = [];
        $ultima = [];
        foreach (Saida::query()->whereNotNull('despesa_fixa_id')->get(['despesa_fixa_id', 'data']) as $s) {
            $dia = (string) $s->data?->toDateString();
            $jaTem[$s->despesa_fixa_id.'|'.$dia] = true;
            if (! isset($ultima[$s->despesa_fixa_id]) || $dia > $ultima[$s->despesa_fixa_id]) {
                $ultima[$s->despesa_fixa_id] = $dia;
            }
        }

        $criadas = [];
        foreach (DespesaFixa::query()->where('ativo', true)->orderBy('id')->get() as $f) {
            foreach ($this->proximasDatas($f, $hoje, $limite, $ultima[$f->id] ?? null) as $data) {
                if (isset($jaTem[$f->id.'|'.$data])) {
                    continue;
                }
                Saida::query()->create([
                    'chave' => $this->novaChave(Saida::class),
                    'data' => $data,
                    'beneficiario' => $f->nome,
                    'categoria' => $f->categoria,
                    'subcategoria' => $f->subcategoria,
                    'valor' => (float) $f->valor_padrao,
                    'forma_pagamento' => $f->forma_pagamento,
                    'parcelas' => 1,
                    'observacao' => $f->observacao,
                    'data_vencimento' => $data,
                    'mes_competencia' => substr($data, 0, 8).'01',
                    'despesa_fixa_id' => $f->id,
                    'pendente_confirmacao' => true,
                ]);
                $jaTem[$f->id.'|'.$data] = true;
                $criadas[] = ['fixa' => $f->nome, 'data' => $data];
            }
        }
        if ($criadas !== []) {
            $this->audit->record('operacao_pinhabel.despesa_fixa.pendentes_geradas', after: ['criadas' => count($criadas), 'detalhe' => $criadas]);
        }

        return ['ok' => true, 'criadas' => count($criadas), 'detalhe' => $criadas];
    }

    /**
     * _proximasDatas do legado. Semanal: cada dia da semana marcado na janela. Mensal: o dia do
     * mês (no último dia, se o mês for mais curto) neste mês e nos 2 seguintes. Semestral e anual:
     * 6 ou 12 meses depois da última gerada; sem nenhuma, a primeira data que cair na janela.
     *
     * @return list<string>
     */
    private function proximasDatas(DespesaFixa $f, Carbon $hoje, Carbon $limite, ?string $ultima): array
    {
        $rec = self::norm($f->recorrencia) ?: 'mensal';
        $dia = $f->dia_vencimento ?: 1;
        $dentro = fn (Carbon $c): bool => $c->gte($hoje) && $c->lte($limite);
        $saida = [];

        if ($rec === 'semanal') {
            $semana = (($f->dia_vencimento ?? 0) % 7 + 7) % 7;
            for ($d = $hoje->copy(); $d->lte($limite); $d->addDay()) {
                if ($d->dayOfWeek === $semana) {
                    $saida[] = $d->toDateString();
                }
            }

            return $saida;
        }

        if ($rec === 'mensal') {
            for ($k = 0; $k < 3; $k++) {
                $c = self::diaNoMes($hoje->year, $hoje->month + $k, $dia);
                if ($dentro($c)) {
                    $saida[] = $c->toDateString();
                }
            }

            return $saida;
        }

        $passo = $rec === 'anual' ? 12 : 6;
        if ($ultima !== null) {
            $base = Carbon::parse($ultima);
            $c = self::diaNoMes($base->year, $base->month + $passo, $dia);

            return $dentro($c) ? [$c->toDateString()] : [];
        }
        for ($k = 0; $k < 3; $k++) {
            $c = self::diaNoMes($hoje->year, $hoje->month + $k, $dia);
            if ($dentro($c)) {
                return [$c->toDateString()];
            }
        }

        return [];
    }

    /** Dia do mês limitado ao último dia; o mês pode passar de 12 (vira o ano seguinte). */
    private static function diaNoMes(int $ano, int $mes, int $dia): Carbon
    {
        $primeiro = Carbon::create($ano, 1, 1)?->addMonthsNoOverflow($mes - 1) ?? throw new AcaoRecusada('data inválida');

        return $primeiro->day(min(max(1, $dia), $primeiro->daysInMonth));
    }

    /**
     * Campos enviados do modelo (fixaParaRow do legado).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function fixa(array $dados): array
    {
        $row = [];
        if (array_key_exists('nome', $dados)) {
            $row['nome'] = (string) $this->texto($dados, 'nome');
        }
        if (array_key_exists('valorPadrao', $dados)) {
            $row['valor_padrao'] = $this->numeroBR($dados['valorPadrao']);
        }
        foreach (['observacao' => 2000, 'categoria' => 255, 'subcategoria' => 255, 'forma_pagamento' => 60] as $campo => $max) {
            if (array_key_exists($campo, $dados)) {
                $row[$campo] = $this->texto($dados, $campo, $max);
            }
        }
        if (array_key_exists('recorrencia', $dados)) {
            $rec = self::norm($dados['recorrencia']);
            $row['recorrencia'] = in_array($rec, ['mensal', 'semanal', 'semestral', 'anual'], true) ? $rec : 'mensal';
        }
        if (array_key_exists('diaVencimento', $dados)) {
            $row['dia_vencimento'] = $dados['diaVencimento'] === null || $dados['diaVencimento'] === '' ? null : max(0, min(31, $this->inteiro($dados, 'diaVencimento')));
        }
        if (array_key_exists('ativo', $dados)) {
            $row['ativo'] = self::sim($dados['ativo']);
        }

        return $row;
    }

    /** @return array<string, mixed> */
    private function beneficiario(Beneficiario $b): array
    {
        return [
            'id' => $b->public_id, 'nome' => $b->nome,
            'categoriaPadrao' => (string) $b->categoria_padrao, 'subcategoriaPadrao' => (string) $b->subcategoria_padrao,
            'semPadrao' => $b->sem_padrao,
        ];
    }

    private function beneficiarioDoNome(string $nome): ?Beneficiario
    {
        return Beneficiario::query()->where('nome_busca', self::norm($nome))->first();
    }

    /** @param array<string, mixed> $dados */
    private function beneficiarioPorId(array $dados): Beneficiario
    {
        $id = $this->texto($dados, 'id', 40) ?? throw new AcaoRecusada('id obrigatório');

        return Beneficiario::query()->where('public_id', $id)->first() ?? throw new AcaoRecusada('beneficiário não encontrado');
    }

    /** @param array<string, mixed> $dados */
    private function fixaPorId(array $dados): DespesaFixa
    {
        $id = $this->texto($dados, 'id', 40) ?? throw new AcaoRecusada('id obrigatório');

        return DespesaFixa::query()->where('public_id', $id)->first() ?? throw new AcaoRecusada('despesa fixa não encontrada');
    }

    private static function sim(mixed $valor): bool
    {
        return $valor === true || (is_scalar($valor) && (string) $valor === 'true');
    }
}
