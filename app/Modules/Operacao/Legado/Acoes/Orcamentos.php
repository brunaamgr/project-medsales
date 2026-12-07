<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Legado\Codigos;
use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\Fechamento;
use App\Modules\Operacao\Models\Legado\FechamentoCirurgia;
use App\Modules\Operacao\Models\Legado\Orcamento;
use App\Modules\Operacao\Models\Legado\Paciente;
use App\Modules\Operacao\Models\Legado\VendaServico;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ações de Orçamentos e Orçamentos em Aberto (MC03) e os pacotes que o fechamento cria.
 * Mesmas regras do operacao.js de produção; cada ação roda numa transação (Despachante).
 */
final readonly class Orcamentos
{
    use Dados;

    /**
     * Categoria => prefixo do código, tabela do pacote e colunas que mudam entre as tabelas do legado.
     *
     * @var array<string, array{prefixo: string, modelo: class-string<Model>, data: string, tipo: string, tempo: bool, consultora: bool, filtra: bool}>
     */
    public const CATEGORIAS = [
        'Acompanhamento' => ['prefixo' => 'AC', 'modelo' => Fechamento::class, 'data' => 'data_fechamento', 'tipo' => 'tipo', 'tempo' => true, 'consultora' => false, 'filtra' => true],
        'Protocolo' => ['prefixo' => 'PR', 'modelo' => VendaServico::class, 'data' => 'data', 'tipo' => 'servico', 'tempo' => true, 'consultora' => true, 'filtra' => false],
        'Procedimento' => ['prefixo' => 'PC', 'modelo' => Fechamento::class, 'data' => 'data_fechamento', 'tipo' => 'tipo', 'tempo' => false, 'consultora' => false, 'filtra' => true],
        'Cirurgia' => ['prefixo' => 'CR', 'modelo' => FechamentoCirurgia::class, 'data' => 'data_fechamento', 'tipo' => 'tipo', 'tempo' => false, 'consultora' => true, 'filtra' => false],
    ];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function orcamento(array $dados): array
    {
        $categoria = $this->texto($dados, 'categoria') ?? '';
        $def = self::CATEGORIAS[$categoria] ?? throw new AcaoRecusada('categoria desconhecida: "'.$categoria.'"');
        $nome = $this->texto($dados, 'nome') ?? '';
        $tempo = array_key_exists('tempo', $dados) && $dados['tempo'] !== null ? $dados['tempo'] : ($dados['tempoPrevisto'] ?? null);
        $sessoes = $this->inteiro($dados, 'sessoes');

        $orcamento = Orcamento::query()->create([
            'codigo_servico' => Codigos::proximo($def['prefixo'], [Orcamento::class => 'codigo_servico', $def['modelo'] => 'codigo']),
            'paciente_codigo' => $this->codigoDaPaciente($dados['idPaciente'] ?? null, $nome),
            'paciente' => $nome,
            'categoria' => $categoria,
            'tipo' => $this->texto($dados, 'tipo'),
            'tempo_meses' => $def['tempo'] && $tempo !== '' && is_numeric($tempo) ? (float) $tempo : null,
            'data' => $this->data($dados, 'data') ?? $this->hoje(),
            'valor' => $this->valor($dados, 'valor') ?? 0,
            'status' => $this->texto($dados, 'status', 40) ?? 'Negociação em aberto',
            'operador' => $this->operador(),
            'observacao' => $this->texto($dados, 'observacao', 5000),
            'sessoes' => $sessoes > 0 ? min($sessoes, 999) : null,
        ]);
        $this->audit->record('operacao.orcamento.criado', $orcamento, after: ['codigo' => $orcamento->codigo_servico, 'categoria' => $categoria]);

        return ['ok' => true, 'id' => $orcamento->codigo_servico];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarOrcamentosAbertos(array $dados): array
    {
        $filtro = $this->texto($dados, 'status', 40) ?? 'Negociação em aberto';
        $query = Orcamento::query()->orderByRaw('data is null')->orderByDesc('data')->orderByDesc('id');
        if ($filtro !== 'all') {
            $query->where('status', $filtro);
        }
        $orcamentos = $query->get();

        // Celular da paciente para o botão de WhatsApp (só das pacientes da lista).
        $celulares = Paciente::query()->whereIn('codigo', $orcamentos->pluck('paciente_codigo')->filter()->unique()->values())
            ->get()->mapWithKeys(fn (Paciente $p): array => [$p->codigo => $p->celular ?? '']);

        $lista = $orcamentos->map(fn (Orcamento $o): array => [
            'linha' => $o->public_id,
            'idPaciente' => $o->paciente_codigo ?? '',
            'idServico' => $o->codigo_servico,
            'nome' => $o->paciente ?? '',
            'categoria' => $o->categoria ?? '',
            'tipo' => $o->tipo ?? '',
            'tempo' => $o->tempo_meses === null ? '' : (float) $o->tempo_meses,
            'data' => $o->data ?? '',
            'valor' => (float) $o->valor,
            'status' => $o->status ?? '',
            'celular' => $o->paciente_codigo === null ? '' : ($celulares[$o->paciente_codigo] ?? ''),
        ])->all();

        return ['orcamentos' => $lista, 'total' => count($lista), 'statusFiltro' => $filtro];
    }

    /**
     * Fechado cria o pacote (uma vez só); outro status reabre e apaga o pacote, a menos que já tenha pagamento.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarStatusOrcamento(array $dados): array
    {
        $codigo = $this->texto($dados, 'idServico', 20);
        $novo = $this->texto($dados, 'status', 40);
        if ($codigo === null || $novo === null) {
            throw new AcaoRecusada('idServico e status obrigatórios');
        }

        $orcamento = Orcamento::query()->where('codigo_servico', $codigo)->lockForUpdate()->first() ?? $this->recuperarDoPacote($codigo);

        if ($novo !== 'Fechado') {
            $def = self::CATEGORIAS[trim((string) $orcamento->categoria)] ?? null;
            if ($def !== null) {
                $pacote = $this->pacote($def, $codigo);
                if ($pacote !== null) {
                    if (Entrada::query()->where('codigo_servico', $codigo)->exists()) {
                        throw new AcaoRecusada('Não dá pra reabrir: esse orçamento já foi fechado e tem pagamento vinculado. Apague os recebimentos primeiro em Histórico de Entradas.');
                    }
                    $pacote->delete();
                    $this->audit->record('operacao.fechamento.removido_por_reabertura', $pacote, after: ['codigo' => $codigo, 'status' => $novo]);
                }
            }
            $orcamento->update(['status' => $novo]);
            $this->audit->record('operacao.orcamento.status', $orcamento, after: ['codigo' => $codigo, 'status' => $novo]);

            return ['ok' => true, 'criadoFechamento' => false, 'fechamentoRemovido' => true];
        }

        $categoria = trim((string) $orcamento->categoria);
        $def = self::CATEGORIAS[$categoria] ?? throw new AcaoRecusada('Categoria "'.$categoria.'" não é fechável (esperado: Acompanhamento, Protocolo, Cirurgia ou Procedimento). Ajuste a categoria do orçamento antes de fechar.');

        // Clique duplo ou repetição: o pacote já existe, só garante o status.
        $existente = $this->pacote($def, $codigo);
        if ($existente !== null) {
            $existente->update(['status' => 'Fechado']);
            $orcamento->update(['status' => $novo]);

            return ['ok' => true, 'criadoFechamento' => false, 'jaExistia' => true];
        }

        $data = $this->data($dados, 'dataFechamento') ?? $this->hoje();
        $registro = [
            'codigo' => $codigo,
            'paciente' => $orcamento->paciente ?? '',
            'paciente_codigo' => $orcamento->paciente_codigo,
            'valor' => (float) $orcamento->valor,
            'status' => 'Fechado',
            'operador' => $this->operador(),
            'observacao' => $orcamento->observacao,
            $def['tipo'] => $orcamento->tipo,
            $def['data'] => $data,
        ];
        if ($def['tempo']) {
            $registro['tempo_meses'] = $orcamento->tempo_meses;
        }
        if ($def['consultora']) {
            $registro['consultora'] = $this->operador();
        }
        if ($def['filtra']) {
            $registro['categoria'] = $categoria;
        }

        $pacote = $def['modelo']::query()->create($registro);
        $orcamento->update(['status' => $novo]);
        $this->audit->record('operacao.fechamento.criado', $pacote, after: ['codigo' => $codigo, 'categoria' => $categoria]);

        return ['ok' => true, 'criadoFechamento' => true, 'fechamento' => $pacote->getTable(), 'categoria' => $categoria];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerOrcamento(array $dados): array
    {
        $codigo = $this->texto($dados, 'idServico', 20) ?? throw new AcaoRecusada('idServico obrigatório');
        $orcamento = Orcamento::query()->where('codigo_servico', $codigo)->first() ?? throw new AcaoRecusada('orçamento não encontrado: '.$codigo);

        $def = self::CATEGORIAS[trim((string) $orcamento->categoria)] ?? null;
        if ($def !== null && $this->pacote($def, $codigo) !== null) {
            throw new AcaoRecusada('não dá pra excluir: '.$codigo.' já virou fechamento. Cancele o fechamento primeiro se foi engano.');
        }
        if (Entrada::query()->where('codigo_servico', $codigo)->exists()) {
            throw new AcaoRecusada('não dá pra excluir: '.$codigo.' tem recebimento vinculado. Apague os pagamentos primeiro em Histórico de Entradas.');
        }

        $orcamento->delete();
        $this->audit->record('operacao.orcamento.removido', $orcamento, after: ['codigo' => $codigo]);

        return ['ok' => true];
    }

    /**
     * Pacotes fechados de uma categoria (todas as pacientes; a tela filtra), mais recentes primeiro.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarFechamentos(array $dados): array
    {
        $categoria = $this->texto($dados, 'categoria') ?? '';
        $def = self::CATEGORIAS[$categoria] ?? throw new AcaoRecusada('categoria obrigatória: Acompanhamento, Protocolo, Procedimento ou Cirurgia');

        $query = $def['modelo']::query()->orderByRaw($def['data'].' is null')->orderByDesc($def['data'])->orderByDesc('id');
        if ($def['filtra']) {
            $query->where('categoria', $categoria);
        }

        $fechamentos = $query->get()->map(fn (Model $f): array => [
            'id' => $f->getAttribute('public_id'),
            'codigo' => $f->getAttribute('codigo'),
            'paciente' => $f->getAttribute('paciente'),
            'dataFechamento' => $f->getAttribute($def['data']),
            'dataLancamento' => $f->getAttribute('created_at')?->format('Y-m-d') ?? $f->getAttribute($def['data']),
            'valor' => (float) $f->getAttribute('valor'),
            'status' => $f->getAttribute('status'),
            'tipo' => $f->getAttribute($def['tipo']),
            'observacao' => $f->getAttribute('observacao') ?? '',
            'consultora' => $def['consultora'] ? ($f->getAttribute('consultora') ?? '') : '',
            'tempoPrevisto' => $def['tempo'] && $f->getAttribute('tempo_meses') !== null ? (float) $f->getAttribute('tempo_meses') : null,
            'categoria' => $categoria,
        ])->all();

        return ['fechamentos' => $fechamentos, 'total' => count($fechamentos), 'categoria' => $categoria];
    }

    /**
     * Consulta na tabela de pacote de uma categoria.
     *
     * @param  class-string<Model>  $modelo
     * @return Builder<Model>
     */
    public static function pacotes(string $modelo): Builder
    {
        return $modelo::query();
    }

    /** @param array{modelo: class-string<Model>, filtra: bool} $def */
    private function pacote(array $def, string $codigo): ?Model
    {
        return self::pacotes($def['modelo'])->where('codigo', $codigo)->lockForUpdate()->first();
    }

    /** Pacote criado sem orçamento (direto no legado): recria o orçamento a partir dele. */
    private function recuperarDoPacote(string $codigo): Orcamento
    {
        foreach (self::CATEGORIAS as $categoria => $def) {
            $pacote = $this->pacote($def, $codigo);
            if ($pacote === null) {
                continue;
            }

            return Orcamento::query()->create([
                'codigo_servico' => $codigo,
                'paciente_codigo' => $pacote->getAttribute('paciente_codigo'),
                'paciente' => $pacote->getAttribute('paciente'),
                'categoria' => $categoria,
                'tipo' => $pacote->getAttribute($def['tipo']),
                'tempo_meses' => $def['tempo'] ? $pacote->getAttribute('tempo_meses') : null,
                'data' => $pacote->getAttribute($def['data']),
                'valor' => $pacote->getAttribute('valor') ?? 0,
                'status' => 'Fechado',
                'operador' => $this->operador(),
                'observacao' => $pacote->getAttribute('observacao'),
            ]);
        }

        throw new AcaoRecusada('orçamento não encontrado: '.$codigo);
    }
}
