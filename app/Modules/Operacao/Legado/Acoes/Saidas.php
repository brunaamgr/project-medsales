<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Legado\Codigos;
use App\Modules\Operacao\Models\Legado\Beneficiario;
use App\Modules\Operacao\Models\Legado\DespesaFixa;
use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\Saida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Ações de Saídas, Histórico de Saídas e Despesas Fixas (MC05), e os beneficiários.
 * Mesmas regras do operacao.js de produção.
 */
final readonly class Saidas
{
    use Dados;

    /** Categorias que só aparecem para quem pode ver as saídas dos sócios. */
    public const CATEGORIAS_SOCIOS = ['Sócios e distribuição de lucros'];

    public function __construct(private AuditLogger $audit, private AccessResolver $access) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function despesa(array $dados): array
    {
        $descricao = $this->texto($dados, 'descricao') ?? throw new AcaoRecusada('descrição obrigatória');
        $this->recusarCategoriaOculta($this->texto($dados, 'categoria'));
        $fixa = null;
        if (($idFixa = $this->texto($dados, 'despesaFixaId', 26)) !== null) {
            $fixa = DespesaFixa::query()->where('public_id', $idFixa)->value('id');
        }

        $saida = Saida::query()->create([
            'data' => $this->data($dados, 'data') ?? $this->hoje(),
            'descricao' => $descricao,
            'observacao' => $this->texto($dados, 'observacao', 5000),
            'categoria' => $this->texto($dados, 'categoria'),
            'subcategoria' => $this->texto($dados, 'subcategoria'),
            'mes_competencia' => $this->mes($dados, 'mesCompetencia'),
            'data_vencimento' => $this->data($dados, 'dataVencimento'),
            'valor' => $this->valor($dados, 'valor') ?? 0,
            'forma_pagamento' => $this->texto($dados, 'formaPagamento', 80) ?? $this->texto($dados, 'forma_pagamento', 80),
            'parcelas' => max(1, min(99, $this->inteiro($dados, 'parcelas') ?: 1)),
            'parcela1_este_mes' => ($dados['parcela1EsteMes'] ?? false) === true,
            'operador' => $this->operador(),
            'despesa_fixa_id' => $fixa,
            'pendente_confirmacao' => ($dados['pendenteConfirmacao'] ?? false) === true,
        ]);
        $this->audit->record('operacao.saida.lancada', $saida, after: ['descricao' => $descricao]);

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarDespesas(array $dados): array
    {
        $despesas = $this->visiveis(Saida::query())->with('fixa:id,public_id')
            ->orderByRaw('data is null')->orderByDesc('data')->orderByDesc('created_at')->orderByDesc('id')->get()
            ->reject(fn (Saida $s): bool => str_starts_with((string) $s->observacao, Saida::DESCARTADA))
            ->map(fn (Saida $s): array => [
                'linha' => $s->public_id,
                'codigo' => $s->codigo ?? '',
                'data' => $s->data ?? '',
                'descricao' => $s->descricao,
                'observacao' => $s->observacao ?? '',
                'categoria' => $s->categoria ?? '',
                'subcategoria' => $s->subcategoria ?? '',
                'mesCompetencia' => $s->mes_competencia === null ? '' : substr($s->mes_competencia, 0, 7),
                'dataVencimento' => $s->data_vencimento ?? '',
                'valor' => (float) $s->valor,
                'formaPagamento' => $s->forma_pagamento ?? '',
                'parcelas' => $s->parcelas ?: 1,
                'parcela1EsteMes' => $s->parcela1_este_mes,
                'despesaFixaId' => $s->fixa?->public_id,
                'pendenteConfirmacao' => $s->pendente_confirmacao,
            ])->values()->all();

        return ['despesas' => $despesas, 'total' => count($despesas)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarDespesa(array $dados): array
    {
        $saida = $this->saida($dados);
        $campos = [
            'valor' => fn () => ['valor' => $this->valor($dados, 'valor') ?? 0],
            'data' => fn () => ['data' => $this->data($dados, 'data')],
            'descricao' => fn () => ['descricao' => $this->texto($dados, 'descricao') ?? throw new AcaoRecusada('descrição obrigatória')],
            'observacao' => fn () => ['observacao' => $this->texto($dados, 'observacao', 5000)],
            'categoria' => fn () => ['categoria' => $this->texto($dados, 'categoria')],
            'subcategoria' => fn () => ['subcategoria' => $this->texto($dados, 'subcategoria')],
            'mesCompetencia' => fn () => ['mes_competencia' => $this->mes($dados, 'mesCompetencia')],
            'dataVencimento' => fn () => ['data_vencimento' => $this->data($dados, 'dataVencimento')],
            'formaPagamento' => fn () => ['forma_pagamento' => $this->texto($dados, 'formaPagamento', 80)],
            'parcelas' => fn () => ['parcelas' => max(1, min(99, $this->inteiro($dados, 'parcelas') ?: 1))],
            'parcela1EsteMes' => fn () => ['parcela1_este_mes' => ($dados['parcela1EsteMes'] ?? false) === true],
            'pendenteConfirmacao' => fn () => ['pendente_confirmacao' => ($dados['pendenteConfirmacao'] ?? false) === true],
        ];
        $mudancas = [];
        foreach ($campos as $campo => $ler) {
            if (array_key_exists($campo, $dados)) {
                $mudancas = $ler() + $mudancas;
            }
        }
        if ($mudancas === []) {
            throw new AcaoRecusada('nenhum campo pra atualizar');
        }
        if (array_key_exists('categoria', $mudancas)) {
            $this->recusarCategoriaOculta($mudancas['categoria']);
        }

        $saida->update($mudancas);
        $this->audit->record('operacao.saida.atualizada', $saida, after: ['campos' => array_keys($mudancas)]);

        return ['ok' => true, 'linha' => $saida->public_id];
    }

    /**
     * Pendente de despesa fixa não é apagada: fica descartada (valor zero), senão seria gerada de novo.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerDespesa(array $dados): array
    {
        $saida = $this->saida($dados);

        if ($saida->despesa_fixa_id !== null && $saida->pendente_confirmacao) {
            $saida->update([
                'valor' => 0,
                'pendente_confirmacao' => false,
                'observacao' => Saida::DESCARTADA.($saida->observacao ? ' · '.$saida->observacao : ''),
            ]);
            $this->audit->record('operacao.saida.pendente_descartada', $saida);

            return ['ok' => true, 'linha' => $saida->public_id, 'softDelete' => true];
        }

        $saida->delete();
        $this->audit->record('operacao.saida.removida', $saida);

        return ['ok' => true, 'linha' => $saida->public_id];
    }

    /**
     * Antecipação de recebíveis: entra o valor bruto (RC) e, se houver taxa, sai a taxa. Tudo ou nada.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function antecipacao(array $dados): array
    {
        $valor = $this->valor($dados, 'valor') ?? 0;
        if ($valor <= 0) {
            throw new AcaoRecusada('valor antecipado deve ser maior que zero');
        }
        $custo = max(0, $this->valor($dados, 'custo') ?? 0);
        $data = $this->data($dados, 'data') ?? $this->hoje();
        $obs = $this->texto($dados, 'observacao', 2000);

        $entrada = Entrada::query()->create([
            'codigo' => Codigos::proximo('RC', Entrada::class),
            'paciente' => 'Antecipação de recebíveis',
            'data' => $data,
            'forma_pagamento' => 'Antecipação de recebíveis',
            'parcelas' => 1,
            'valor' => $valor,
            'tipo_entrada' => 'antecipacao',
            'status_pagamento' => 'confirmado',
            'operador' => $this->operador(),
        ]);
        if ($custo > 0) {
            $this->despesa([
                'descricao' => 'Taxa de antecipação de recebíveis',
                'observacao' => $obs !== null ? 'Taxa de antecipação de recebíveis - '.$obs : 'Taxa de antecipação de recebíveis',
                'data' => $data,
                'dataVencimento' => $data,
                'mesCompetencia' => substr($data, 0, 7),
                'categoria' => 'Despesas financeiras e bancárias',
                'subcategoria' => 'Taxas de antecipação',
                'valor' => $custo,
                'forma_pagamento' => 'Débito automático',
                'parcelas' => 1,
            ]);
        }
        $this->audit->record('operacao.entrada.antecipacao', $entrada, after: ['codigo' => $entrada->codigo, 'custo' => $custo > 0]);

        return ['ok' => true, 'codigoRC' => $entrada->codigo, 'valorLiquido' => round($valor - $custo, 2)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarDespesasFixas(array $dados): array
    {
        $query = DespesaFixa::query()->orderByDesc('ativo')->orderBy('nome');
        if (($dados['somenteAtivas'] ?? false) === true) {
            $query->where('ativo', true);
        }

        return ['despesasFixas' => $query->get()->map(fn (DespesaFixa $f): array => [
            'id' => $f->public_id,
            'nome' => $f->nome,
            'valor' => (float) ($f->valor_padrao ?? 0),
            'observacao' => $f->observacao ?? '',
            'categoria' => $f->categoria ?? '',
            'subcategoria' => $f->subcategoria ?? '',
            'formaPagamento' => $f->forma_pagamento ?? '',
            'recorrencia' => $f->recorrencia ?: 'mensal',
            'diaVencimento' => $f->dia_vencimento ?? 0,
            'ativo' => $f->ativo,
            'criadoEm' => $f->created_at?->toIso8601String(),
        ])->all()];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarDespesaFixa(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        $fixa = DespesaFixa::query()->create([
            'nome' => $nome,
            'valor_padrao' => $this->valor($dados, 'valor'),
            'observacao' => $this->texto($dados, 'observacao', 5000),
            'categoria' => $this->texto($dados, 'categoria'),
            'subcategoria' => $this->texto($dados, 'subcategoria'),
            'forma_pagamento' => $this->texto($dados, 'formaPagamento', 80),
            'recorrencia' => $this->recorrencia($dados),
            'dia_vencimento' => $this->dia($dados),
            'ativo' => ($dados['ativo'] ?? true) !== false,
        ]);
        $this->audit->record('operacao.despesa_fixa.cadastrada', $fixa, after: ['nome' => $nome]);

        return ['ok' => true, 'id' => $fixa->public_id];
    }

    /**
     * Valor novo vale também para as pendentes ainda não confirmadas (reajuste do aluguel, por exemplo).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarDespesaFixa(array $dados): array
    {
        $fixa = $this->fixa($dados);
        $mudancas = [];
        foreach (['nome' => 'nome', 'observacao' => 'observacao', 'categoria' => 'categoria', 'subcategoria' => 'subcategoria', 'formaPagamento' => 'forma_pagamento'] as $campo => $coluna) {
            if (array_key_exists($campo, $dados)) {
                $mudancas[$coluna] = $this->texto($dados, $campo, $campo === 'observacao' ? 5000 : 255);
            }
        }
        if (array_key_exists('nome', $mudancas) && $mudancas['nome'] === null) {
            throw new AcaoRecusada('nome obrigatório');
        }
        if (array_key_exists('valor', $dados)) {
            $mudancas['valor_padrao'] = $this->valor($dados, 'valor');
        }
        if (array_key_exists('recorrencia', $dados)) {
            $mudancas['recorrencia'] = $this->recorrencia($dados);
        }
        if (array_key_exists('diaVencimento', $dados)) {
            $mudancas['dia_vencimento'] = $this->dia($dados);
        }
        if (array_key_exists('ativo', $dados)) {
            $mudancas['ativo'] = $dados['ativo'] === true;
        }

        $fixa->update($mudancas);
        $pendentes = 0;
        if (array_key_exists('valor', $dados)) {
            $pendentes = Saida::query()->where('despesa_fixa_id', $fixa->id)->where('pendente_confirmacao', true)
                ->update(['valor' => $this->valor($dados, 'valor') ?? 0]);
        }
        $this->audit->record('operacao.despesa_fixa.atualizada', $fixa, after: ['campos' => array_keys($mudancas), 'pendentes' => $pendentes]);

        return ['ok' => true, 'pendentesAtualizadas' => $pendentes];
    }

    /**
     * Apagar a despesa fixa solta o vínculo das saídas dela; nenhum lançamento é apagado.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerDespesaFixa(array $dados): array
    {
        $fixa = $this->fixa($dados);
        $soltas = Saida::query()->where('despesa_fixa_id', $fixa->id)->update(['despesa_fixa_id' => null]);
        $fixa->delete();
        $this->audit->record('operacao.despesa_fixa.removida', $fixa, after: ['saidasDesvinculadas' => $soltas]);

        return ['ok' => true, 'saidasDesvinculadas' => $soltas];
    }

    /**
     * Cria as saídas pendentes das despesas fixas ativas que venceram nos últimos 60 dias e ainda não existem.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function gerarPendentesDespesasFixas(array $dados): array
    {
        $fixas = DespesaFixa::query()->where('ativo', true)->lockForUpdate()->get();
        if ($fixas->isEmpty()) {
            return ['criadas' => 0];
        }

        $geradas = Saida::query()->whereNotNull('despesa_fixa_id')->get(['despesa_fixa_id', 'data'])
            ->map(fn (Saida $s): string => $s->despesa_fixa_id.'|'.substr((string) $s->data, 0, 10))->flip();
        $fim = Carbon::parse($this->hoje());
        $inicio = $fim->copy()->subDays(60);

        $criadas = 0;
        foreach ($fixas as $fixa) {
            foreach (self::vencimentos($fixa, $inicio, $fim) as $data) {
                if ($geradas->has($fixa->id.'|'.$data)) {
                    continue;
                }
                Saida::query()->create([
                    'data' => $data,
                    'data_vencimento' => $data,
                    'mes_competencia' => substr($data, 0, 7).'-01',
                    'descricao' => $fixa->nome,
                    'observacao' => $fixa->observacao,
                    'categoria' => $fixa->categoria,
                    'subcategoria' => $fixa->subcategoria,
                    'valor' => (float) ($fixa->valor_padrao ?? 0),
                    'forma_pagamento' => $fixa->forma_pagamento,
                    'parcelas' => 1,
                    'despesa_fixa_id' => $fixa->id,
                    'pendente_confirmacao' => true,
                ]);
                $criadas++;
            }
        }
        if ($criadas > 0) {
            $this->audit->record('operacao.saida.pendentes_geradas', after: ['criadas' => $criadas]);
        }

        return ['criadas' => $criadas];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarBeneficiarios(array $dados): array
    {
        return ['beneficiarios' => Beneficiario::query()->orderBy('nome')->get()->map(fn (Beneficiario $b): array => self::beneficiario($b))->all()];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarBeneficiario(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        $existente = Beneficiario::query()->get()->first(fn (Beneficiario $b): bool => Str::lower($b->nome) === Str::lower($nome));
        if ($existente !== null) {
            return ['ok' => true, ...self::beneficiario($existente), 'existente' => true];
        }

        $semPadrao = ($dados['semPadrao'] ?? false) === true;
        $beneficiario = Beneficiario::query()->create([
            'nome' => $nome,
            'sem_padrao' => $semPadrao,
            'categoria_padrao' => $semPadrao ? null : $this->texto($dados, 'categoriaPadrao'),
            'subcategoria_padrao' => $semPadrao ? null : $this->texto($dados, 'subcategoriaPadrao'),
        ]);
        $this->audit->record('operacao.beneficiario.cadastrado', $beneficiario, after: ['nome' => $nome]);

        return ['ok' => true, ...self::beneficiario($beneficiario)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarBeneficiario(array $dados): array
    {
        $beneficiario = $this->beneficiarioPorId($dados);
        $mudancas = [];
        if (array_key_exists('nome', $dados)) {
            $mudancas['nome'] = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        }
        if (array_key_exists('categoriaPadrao', $dados)) {
            $mudancas['categoria_padrao'] = $this->texto($dados, 'categoriaPadrao');
        }
        if (array_key_exists('subcategoriaPadrao', $dados)) {
            $mudancas['subcategoria_padrao'] = $this->texto($dados, 'subcategoriaPadrao');
        }
        if (array_key_exists('semPadrao', $dados)) {
            $mudancas['sem_padrao'] = $dados['semPadrao'] === true;
        }
        if ($mudancas === []) {
            throw new AcaoRecusada('nenhum campo pra atualizar');
        }
        $beneficiario->update($mudancas);
        $this->audit->record('operacao.beneficiario.atualizado', $beneficiario, after: ['campos' => array_keys($mudancas)]);

        return ['ok' => true];
    }

    /**
     * Só sai da lista: as saídas guardam o nome como texto.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerBeneficiario(array $dados): array
    {
        $beneficiario = $this->beneficiarioPorId($dados);
        $beneficiario->delete();
        $this->audit->record('operacao.beneficiario.removido', $beneficiario);

        return ['ok' => true];
    }

    /**
     * Datas de vencimento de uma despesa fixa dentro da janela, como no legado: semanal (dia da semana 0–6),
     * mensal (dia do mês, limitado ao último dia), semestral (de 6 em 6 meses a partir do cadastro) e
     * anual (dia de vencimento no mês do cadastro).
     *
     * @return list<string>
     */
    public static function vencimentos(DespesaFixa $fixa, Carbon $inicio, Carbon $fim): array
    {
        $dia = $fixa->dia_vencimento ?: 1;
        $criado = $fixa->created_at !== null ? Carbon::parse($fixa->created_at->setTimezone(config()->string('app.display_timezone'))->format('Y-m-d')) : $inicio->copy();
        $noMes = function (int $ano, int $mes, int $d): Carbon {
            $primeiro = Carbon::create($ano, $mes, 1) ?? throw new AcaoRecusada('data inválida');

            return $primeiro->copy()->day(min($d, $primeiro->daysInMonth));
        };
        $out = [];

        switch ($fixa->recorrencia) {
            case 'semanal':
                for ($d = $inicio->copy(); $d->lte($fim); $d->addDay()) {
                    if ($d->dayOfWeek === $dia % 7) {
                        $out[] = $d->format('Y-m-d');
                    }
                }
                break;
            case 'mensal':
                [$ano, $mes] = [$inicio->year, $inicio->month];
                while (($dt = $noMes($ano, $mes, $dia))->lte($fim)) {
                    if ($dt->gte($inicio)) {
                        $out[] = $dt->format('Y-m-d');
                    }
                    [$ano, $mes] = $mes === 12 ? [$ano + 1, 1] : [$ano, $mes + 1];
                }
                break;
            case 'semestral':
                [$ano, $mes, $d] = [$criado->year, $criado->month, $criado->day];
                while ($noMes($ano, $mes, $d)->gt($inicio)) {
                    [$ano, $mes] = $mes <= 6 ? [$ano - 1, $mes + 6] : [$ano, $mes - 6];
                }
                while (($dt = $noMes($ano, $mes, $d))->lte($fim)) {
                    if ($dt->gte($inicio)) {
                        $out[] = $dt->format('Y-m-d');
                    }
                    [$ano, $mes] = $mes > 6 ? [$ano + 1, $mes - 6] : [$ano, $mes + 6];
                }
                break;
            case 'anual':
                for ($ano = $inicio->year - 1; $ano <= $fim->year + 1; $ano++) {
                    $dt = $noMes($ano, $criado->month, $dia);
                    if ($dt->gte($inicio) && $dt->lte($fim)) {
                        $out[] = $dt->format('Y-m-d');
                    }
                }
                break;
        }

        return $out;
    }

    /** @return array{id: string, nome: string, categoriaPadrao: string, subcategoriaPadrao: string, semPadrao: bool} */
    private static function beneficiario(Beneficiario $b): array
    {
        return ['id' => $b->public_id, 'nome' => $b->nome, 'categoriaPadrao' => $b->categoria_padrao ?? '', 'subcategoriaPadrao' => $b->subcategoria_padrao ?? '', 'semPadrao' => $b->sem_padrao];
    }

    /**
     * Saídas que a pessoa pode ver: sem a permissão, as categorias dos sócios ficam de fora.
     *
     * @param  Builder<Saida>  $query
     * @return Builder<Saida>
     */
    private function visiveis(Builder $query): Builder
    {
        return $this->veSocios() ? $query : $query->where(fn (Builder $q) => $q->whereNull('categoria')->orWhereNotIn('categoria', self::CATEGORIAS_SOCIOS));
    }

    private function veSocios(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $this->access->allows($user, 'operacao.saidas_socios.view');
    }

    private function recusarCategoriaOculta(?string $categoria): void
    {
        if ($categoria !== null && in_array($categoria, self::CATEGORIAS_SOCIOS, true) && ! $this->veSocios()) {
            throw new AcaoRecusada('Você não tem permissão para lançar nessa categoria.', 403);
        }
    }

    /** @param array<string, mixed> $dados */
    private function saida(array $dados): Saida
    {
        $linha = $this->texto($dados, 'linha', 26) ?? throw new AcaoRecusada('campo "linha" obrigatório');

        return $this->visiveis(Saida::query())->where('public_id', $linha)->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
    }

    /** @param array<string, mixed> $dados */
    private function fixa(array $dados): DespesaFixa
    {
        $id = $this->texto($dados, 'id', 26) ?? throw new AcaoRecusada('id obrigatório');

        return DespesaFixa::query()->where('public_id', $id)->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
    }

    /** @param array<string, mixed> $dados */
    private function beneficiarioPorId(array $dados): Beneficiario
    {
        $id = $this->texto($dados, 'id', 26) ?? throw new AcaoRecusada('id obrigatório');

        return Beneficiario::query()->where('public_id', $id)->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
    }

    /** @param array<string, mixed> $dados */
    private function recorrencia(array $dados): string
    {
        $r = $this->texto($dados, 'recorrencia', 20) ?? 'mensal';

        return in_array($r, DespesaFixa::RECORRENCIAS, true) ? $r : throw new AcaoRecusada('recorrência inválida');
    }

    /** @param array<string, mixed> $dados */
    private function dia(array $dados): ?int
    {
        $d = $dados['diaVencimento'] ?? null;

        return is_numeric($d) ? max(0, min(31, (int) $d)) : null;
    }

    /**
     * "AAAA-MM" vira o primeiro dia do mês.
     *
     * @param  array<string, mixed>  $dados
     */
    private function mes(array $dados, string $campo): ?string
    {
        $m = $dados[$campo] ?? null;
        $m = is_string($m) ? substr($m, 0, 7) : '';

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) === 1 ? $m.'-01' : null;
    }
}
