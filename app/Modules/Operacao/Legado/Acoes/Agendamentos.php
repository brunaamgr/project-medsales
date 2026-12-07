<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Legado\Codigos;
use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\Fechamento;
use App\Modules\Operacao\Models\Legado\FechamentoCirurgia;
use App\Modules\Operacao\Models\Legado\Orcamento;
use App\Modules\Operacao\Models\Legado\Paciente;
use App\Modules\Operacao\Models\Legado\VendaServico;
use Illuminate\Database\Eloquent\Model;

/**
 * Ações da tela Agendamentos (MC02): pacientes, consultas e o recebimento lançado junto.
 * Mesmas entradas, saídas e mensagens do operacao.js de produção.
 */
final readonly class Agendamentos
{
    use Dados;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarPacientes(array $dados): array
    {
        $pacientes = Paciente::query()->orderBy('nome')->get()->map(fn (Paciente $p): array => [
            'id' => $p->codigo,
            'uuid' => $p->public_id,
            'nome' => trim($p->nome),
            'email' => $p->email ?? '',
            'celular' => $p->celular ?? '',
            'cpf' => $p->cpf ?? '',
            'cadastro_finalizado' => $p->cadastro_finalizado,
        ])->all();

        return ['pacientes' => $pacientes];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarPaciente(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        // Mesma paciente escrita com ou sem acento, maiúscula: devolve a que já existe.
        $existente = Paciente::query()->where('nome_busca', Paciente::normalizarNome($nome))->orderBy('id')->first();
        if ($existente !== null) {
            return ['ok' => true, 'id' => $existente->codigo, 'nome' => $existente->nome, 'ja_existia' => true];
        }

        $paciente = Paciente::query()->create([
            'codigo' => Codigos::proximo('P', Paciente::class),
            'nome' => $nome,
            'email' => $this->texto($dados, 'email'),
            'nascimento' => $this->data($dados, 'dataNascimento'),
            'genero' => $this->texto($dados, 'genero', 40),
            'celular' => $this->texto($dados, 'celular', 40),
            'cpf' => $this->texto($dados, 'cpf', 20),
            'rg' => $this->texto($dados, 'rg', 30),
            'cep' => $this->texto($dados, 'cep', 12),
            'endereco' => $this->texto($dados, 'endereco'),
            'numero' => $this->texto($dados, 'numero', 20),
            'complemento' => $this->texto($dados, 'complemento'),
            'bairro' => $this->texto($dados, 'bairro'),
            'cidade_uf' => $this->texto($dados, 'cidade', 120),
            'convenio' => $this->texto($dados, 'convenio', 120),
            'cadastro_finalizado' => ($dados['cadastroFinalizado'] ?? false) === true,
        ]);
        // Na auditoria só o código: nenhum dado da paciente.
        $this->audit->record('operacao.paciente.cadastrada', $paciente, after: ['codigo' => $paciente->codigo]);

        return ['ok' => true, 'id' => $paciente->codigo, 'nome' => $nome];
    }

    /**
     * "×" do autocompletar: apaga a paciente só se ela não tiver nada ligado a ela.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerPaciente(array $dados): array
    {
        $codigo = $this->texto($dados, 'codigo', 20);
        $nome = $this->texto($dados, 'nome');
        if ($codigo === null && $nome === null) {
            throw new AcaoRecusada('codigo ou nome obrigatório');
        }

        /** @var array<string, class-string<Model>> $vinculos */
        $vinculos = [
            'consulta(s)' => Consulta::class,
            'fechamento(s) AC/PC' => Fechamento::class,
            'protocolo(s)' => VendaServico::class,
            'cirurgia(s)' => FechamentoCirurgia::class,
            'pagamento(s)' => Entrada::class,
            'orçamento(s)' => Orcamento::class,
        ];
        $tem = [];
        foreach ($vinculos as $rotulo => $modelo) {
            $n = $modelo::query()->where($codigo !== null ? 'paciente_codigo' : 'paciente', $codigo ?? $nome)->count();
            if ($n > 0) {
                $tem[] = $n.' '.$rotulo;
            }
        }
        if ($tem !== []) {
            throw new AcaoRecusada('Não dá pra apagar, paciente tem: '.implode(', ', $tem).'. Se for pra remover mesmo, apague os vínculos primeiro.');
        }

        $paciente = $codigo !== null
            ? Paciente::query()->where('codigo', $codigo)->first()
            : Paciente::query()->where('nome_busca', Paciente::normalizarNome((string) $nome))->first();
        if ($paciente !== null) {
            $paciente->delete();
            $this->audit->record('operacao.paciente.removida', $paciente, after: ['codigo' => $paciente->codigo]);
        }

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function novaConsulta(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        // CONS = consulta clínica, check-up, retorno; SA/SP/SC = sessão de acompanhamento, protocolo, cirurgia.
        $prefixo = match ($this->texto($dados, 'tipoConsulta')) {
            'Acompanhamento' => 'SA',
            'Protocolo' => 'SP',
            'Cirurgia' => 'SC',
            default => 'CONS',
        };

        $consulta = Consulta::query()->create([
            'codigo' => Codigos::proximo($prefixo, Consulta::class),
            'paciente' => $nome,
            'paciente_codigo' => $this->codigoDaPaciente($dados['idPaciente'] ?? null, $nome),
            'data_agendamento' => $this->data($dados, 'dataAgendamento') ?? $this->hoje(),
            'data_consulta' => $this->data($dados, 'dataConsulta'),
            'horario' => $this->hora($dados, 'horario'),
            'horario_fim' => $this->hora($dados, 'horarioFim'),
            'status' => $this->texto($dados, 'status', 40) ?? 'Agendada',
            'tipo_atendimento' => self::atendimentoParaBanco($this->texto($dados, 'tipoAtendimento', 120)),
            'tipo_consulta' => $this->texto($dados, 'tipoConsulta', 60),
            'valor_consulta' => $this->valor($dados, 'valorConsulta'),
            'reserva' => $this->texto($dados, 'reserva', 60),
            'nota_fiscal' => $this->texto($dados, 'notaFiscal', 60),
            'codigo_servico_pai' => $this->texto($dados, 'codigoServicoPai', 20),
            'observacao' => $this->texto($dados, 'observacao', 5000),
            'profissional' => $this->texto($dados, 'profissional', 120),
            'consultora' => $this->operador(),
            'operador' => $this->operador(),
        ]);
        $this->audit->record('operacao.consulta.agendada', $consulta, after: ['codigo' => $consulta->codigo]);

        return ['ok' => true, 'id' => $consulta->codigo];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarAgendamentos(array $dados): array
    {
        $agendamentos = Consulta::query()->orderByDesc('data_consulta')->orderByDesc('id')->get()->map(fn (Consulta $c): array => [
            'linha' => $c->public_id,
            'idConsulta' => $c->codigo,
            'idPaciente' => $c->paciente_codigo ?? '',
            'nome' => $c->paciente ?? '',
            'dataAgendamento' => $c->data_agendamento ?? '',
            'data' => $c->data_consulta ?? '',
            'dataConsulta' => $c->data_consulta ?? '',
            'horario' => substr((string) $c->horario, 0, 5),
            'horarioFim' => substr((string) $c->horario_fim, 0, 5),
            'status' => $c->status ?? '',
            'tipoAtendimento' => self::atendimentoParaTela($c->tipo_atendimento),
            'tipoConsulta' => $c->tipo_consulta ?? '',
            'valorConsulta' => (float) ($c->valor_consulta ?? 0),
            'reserva' => $c->reserva ?? '',
            'notaFiscal' => $c->nota_fiscal ?? '',
            'codigoServicoPai' => $c->codigo_servico_pai ?? '',
            'consultora' => $c->consultora ?? '',
            'observacao' => $c->observacao ?? '',
            'profissional' => $c->profissional ?? '',
        ])->all();

        return ['agendamentos' => $agendamentos, 'total' => count($agendamentos)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarAgendamento(array $dados): array
    {
        $linha = $this->texto($dados, 'linha', 26) ?? throw new AcaoRecusada('campo "linha" obrigatório');
        $mapa = [
            'nome' => fn () => ['paciente' => $this->texto($dados, 'nome')],
            'dataAgendamento' => fn () => ['data_agendamento' => $this->data($dados, 'dataAgendamento')],
            'data' => fn () => ['data_consulta' => $this->data($dados, 'data')],
            'dataConsulta' => fn () => ['data_consulta' => $this->data($dados, 'dataConsulta')],
            'horario' => fn () => ['horario' => $this->hora($dados, 'horario')],
            'horarioFim' => fn () => ['horario_fim' => $this->hora($dados, 'horarioFim')],
            'status' => fn () => ['status' => $this->texto($dados, 'status', 40)],
            'tipoAtendimento' => fn () => ['tipo_atendimento' => self::atendimentoParaBanco($this->texto($dados, 'tipoAtendimento', 120))],
            'tipoConsulta' => fn () => ['tipo_consulta' => $this->texto($dados, 'tipoConsulta', 60)],
            'valorConsulta' => fn () => ['valor_consulta' => $this->valor($dados, 'valorConsulta')],
            'reserva' => fn () => ['reserva' => $this->texto($dados, 'reserva', 60)],
            'notaFiscal' => fn () => ['nota_fiscal' => $this->texto($dados, 'notaFiscal', 60)],
            'codigoServicoPai' => fn () => ['codigo_servico_pai' => $this->texto($dados, 'codigoServicoPai', 20)],
            'observacao' => fn () => ['observacao' => $this->texto($dados, 'observacao', 5000)],
            'profissional' => fn () => ['profissional' => $this->texto($dados, 'profissional', 120)],
        ];
        $mudancas = [];
        foreach ($mapa as $campo => $ler) {
            if (array_key_exists($campo, $dados)) {
                $mudancas = $ler() + $mudancas;
            }
        }
        // Cancelado, faltou ou remarcado: fica no histórico, mas sem valor em aberto.
        if (isset($mudancas['status']) && preg_match('/^(cancel|faltou|remarc)/i', $mudancas['status']) === 1) {
            $mudancas['valor_consulta'] = 0;
        }
        if ($mudancas === []) {
            throw new AcaoRecusada('nenhum campo pra atualizar');
        }

        $consulta = Consulta::query()->where('public_id', $linha)->first()
            ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
        $consulta->update($mudancas);
        $this->audit->record('operacao.consulta.atualizada', $consulta, after: ['campos' => array_keys($mudancas)]);

        return ['ok' => true, 'linha' => $linha];
    }

    /**
     * Pagamento lançado no agendamento (legado: recebimento). Cartão de crédito entra confirmado;
     * outras formas com data futura entram aguardando confirmação.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function recebimento(array $dados): array
    {
        $servico = $this->texto($dados, 'idServico', 20) ?? throw new AcaoRecusada('idServico obrigatório, selecione qual serviço está sendo pago');
        $data = $this->data($dados, 'data') ?? $this->hoje();
        $forma = $this->texto($dados, 'formaPagamento', 80) ?? $this->texto($dados, 'forma_pagamento', 80) ?? '';
        $credito = preg_match('/crédito|credito/iu', $forma) === 1 && preg_match('/débito|debito/iu', $forma) !== 1;
        $status = $data > $this->hoje() && ! $credito ? 'aguardando' : 'confirmado';
        $parcelas = $this->inteiro($dados, isset($dados['numParcelas']) ? 'numParcelas' : 'parcelas');

        $entrada = Entrada::query()->create([
            'codigo' => Codigos::proximo('RC', Entrada::class),
            'paciente_codigo' => $this->codigoDaPaciente($dados['idPaciente'] ?? null, $this->texto($dados, 'nome') ?? ''),
            'paciente' => $this->texto($dados, 'nome'),
            'codigo_servico' => $servico,
            'tipo_entrada_id' => $this->texto($dados, 'idTipoEntrada', 60),
            'data' => $data,
            'forma_pagamento' => $forma === '' ? null : $forma,
            'parcelas' => max(1, min(99, $parcelas ?: 1)),
            'valor' => $this->valor($dados, 'valor') ?? 0,
            'chave' => $this->texto($dados, 'chave', 120),
            'tipo_entrada' => $this->texto($dados, 'tipoEntrada', 60),
            'status_pagamento' => $status,
            'operador' => $this->operador(),
        ]);
        $this->audit->record('operacao.entrada.lancada', $entrada, after: ['codigo' => $entrada->codigo, 'servico' => $servico, 'status' => $status]);

        return ['ok' => true, 'id' => $entrada->codigo, 'linha' => $entrada->public_id, 'statusPagamento' => $status];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerRecebimento(array $dados): array
    {
        $linha = $this->texto($dados, 'linha', 26) ?? throw new AcaoRecusada('campo "linha" obrigatório');
        $entrada = Entrada::query()->where('public_id', $linha)->first()
            ?? throw new AcaoRecusada('nenhuma linha removida (id não encontrado)');
        $entrada->delete();
        $this->audit->record('operacao.entrada.removida', $entrada, after: ['codigo' => $entrada->codigo]);

        return ['ok' => true, 'linha' => $linha];
    }

    /** "Convênio" na tela é "Plano" no banco (as metas do legado descartam "Plano"). */
    private static function atendimentoParaBanco(?string $valor): ?string
    {
        return $valor === 'Convênio' ? 'Plano' : $valor;
    }

    private static function atendimentoParaTela(?string $valor): string
    {
        return $valor === 'Plano' ? 'Convênio' : (string) $valor;
    }
}
