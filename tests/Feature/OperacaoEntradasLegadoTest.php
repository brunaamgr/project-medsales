<?php

use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\VendaServico;

// MC04: Entradas e Histórico de Entradas copiados do legado (ADR 0012).

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $tenant) {
        $this->enableOperacao($tenant, 'mychelle');
    }
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->as = function ($tenant, $user) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($tenant, $user);
    };
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->pagar = fn (string $servico, float $valor, array $extra = []) => ($this->api)('recebimento', ['idServico' => $servico, 'idPaciente' => 'P0001', 'nome' => 'Helena Duarte', 'valor' => $valor, 'formaPagamento' => 'Pix', ...$extra]);
    $this->hoje = now(config('app.display_timezone'))->format('Y-m-d');

    ($this->as)($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Helena Duarte']);
    ($this->api)('cadastrarPaciente', ['nome' => 'Outra Pessoa']);
});

it('as duas telas são as de produção', function () {
    $this->get($this->url($this->a, '/operacao/form-entradas'))->assertOk()->assertSee('<title>Entradas · Alfa</title>', false)->assertDontSee('%%')->assertDontSee('supabase');
    $this->get($this->url($this->a, '/operacao/form-historico-entradas.html?statusPgto=aguardando'))->assertOk()->assertSee('<title>Histórico de Entradas · Alfa</title>', false)->assertDontSee("|| ','", false);
});

it('serviços da paciente com saldo: pacote fechado, consulta com valor e produto, descontando o que foi pago', function () {
    ($this->api)('orcamento', ['nome' => 'Helena Duarte', 'idPaciente' => 'P0001', 'categoria' => 'Acompanhamento', 'tipo' => 'SOP', 'valor' => 1000, 'data' => '2026-11-01']);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'AC0001', 'status' => 'Fechado', 'dataFechamento' => '2026-11-02']);
    ($this->api)('orcamento', ['nome' => 'Helena Duarte', 'idPaciente' => 'P0001', 'categoria' => 'Protocolo', 'tipo' => 'Peeling', 'valor' => 500]);
    ($this->api)('novaConsulta', ['nome' => 'Helena Duarte', 'idPaciente' => 'P0001', 'dataConsulta' => '2026-11-05', 'valorConsulta' => 750, 'tipoAtendimento' => 'Convênio']);
    ($this->api)('novaConsulta', ['nome' => 'Helena Duarte', 'idPaciente' => 'P0001', 'dataConsulta' => '2026-11-06', 'valorConsulta' => 300]);
    ($this->api)('atualizarAgendamento', ['linha' => ($this->api)('listarAgendamentos')->json('agendamentos.0.linha'), 'status' => 'Cancelado']);
    ($this->api)('vendaProduto', ['nome' => 'Helena Duarte', 'idPaciente' => 'P0001', 'produto' => 'Sérum', 'valor' => 200, 'data' => '2026-11-10'])->assertJson(['ok' => true, 'id' => 'VP0001']);
    ($this->api)('novaConsulta', ['nome' => 'Outra Pessoa', 'idPaciente' => 'P0002', 'dataConsulta' => '2026-11-07', 'valorConsulta' => 900]);

    ($this->pagar)('AC0001', 400);
    ($this->pagar)('VP0001', 200);

    $servicos = ($this->api)('listarServicosPaciente', ['idPaciente' => 'P0001', 'nome' => 'helena  da duarte'])->assertJsonPath('total', 2)->json('servicos');
    expect($servicos)->toBe([
        ['idServico' => 'AC0001', 'categoria' => 'Acompanhamento', 'tipo' => 'SOP', 'nome' => 'Helena Duarte', 'dataFechamento' => '2026-11-02', 'valor' => 1000, 'valorPago' => 400, 'totalEmAberto' => 600],
        ['idServico' => 'CONS0001', 'categoria' => 'Consulta', 'tipo' => 'Convênio', 'nome' => 'Helena Duarte', 'dataFechamento' => '2026-11-05', 'valor' => 750, 'valorPago' => 0, 'totalEmAberto' => 750],
    ]);
    ($this->api)('listarServicosPaciente', [])->assertStatus(422)->assertJson(['erro' => 'idPaciente ou nome obrigatório']);

    $indice = collect(($this->api)('listarServicosIndex')->json('indice'))->keyBy('codigo');
    expect($indice['AC0001']['categoria'])->toBe('Acompanhamento')->and($indice['VP0001']['categoria'])->toBe('Produto')
        ->and($indice['CONS0002']['valor'])->toEqual(0)->and($indice)->toHaveCount(5);
});

it('recebimentos: listar, editar, confirmar e não entrou', function () {
    $amanha = now(config('app.display_timezone'))->addDay()->format('Y-m-d');
    $linha = ($this->pagar)('CONS0001', 150, ['data' => $amanha, 'numParcelas' => 2, 'tipoEntrada' => 'NF 12'])->json('linha');

    ($this->api)('listarRecebimentos')->assertJsonPath('total', 1)->assertJsonPath('recebimentos.0', [
        'linha' => $linha, 'idPagamento' => 'RC0001', 'idPaciente' => 'P0001', 'idTipoEntrada' => '', 'idServico' => 'CONS0001', 'data' => $amanha,
        'nome' => 'Helena Duarte', 'formaPagamento' => 'Pix', 'parcelas' => 2, 'valor' => 150, 'chave' => '', 'notaFiscal' => 'NF 12', 'statusPagamento' => 'aguardando',
    ]);

    ($this->api)('atualizarRecebimento', ['linha' => $linha, 'valor' => '180', 'nome' => 'Outra Pessoa', 'notaFiscal' => 'NF 13'])->assertExactJson(['ok' => true, 'linha' => $linha]);
    $r = ($this->in)($this->a, fn () => Entrada::query()->sole());
    expect([(float) $r->valor, $r->paciente_codigo, $r->tipo_entrada])->toBe([180.0, 'P0002', 'NF 13']);

    ($this->api)('confirmarRecebimento', ['linha' => $linha, 'confirmado' => false])->assertExactJson(['ok' => true, 'linha' => $linha, 'status' => 'nao_entrou']);
    ($this->api)('confirmarRecebimento', ['linha' => $linha])->assertJson(['status' => 'confirmado']);
    ($this->api)('atualizarRecebimento', ['linha' => $linha])->assertStatus(422);
    ($this->api)('confirmarRecebimento', ['linha' => 'nao-existe'])->assertStatus(422);
});

it('editar pacote pelo Histórico, com as colunas de cada tabela', function () {
    ($this->api)('orcamento', ['nome' => 'Helena Duarte', 'idPaciente' => 'P0001', 'categoria' => 'Protocolo', 'tipo' => 'Peeling', 'valor' => 500, 'tempo' => 3]);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'PR0001', 'status' => 'Fechado']);
    $id = ($this->api)('listarFechamentos', ['categoria' => 'Protocolo'])->json('fechamentos.0.id');

    ($this->api)('atualizarFechamento', ['categoria' => 'Protocolo', 'id' => $id, 'valor' => 650, 'tipo' => 'Peeling químico', 'dataFechamento' => '2026-11-20', 'tempoMeses' => 4, 'observacao' => 'ok'])
        ->assertJson(['ok' => true, 'linha' => ['codigo' => 'PR0001']]);
    $pr = ($this->in)($this->a, fn () => VendaServico::query()->sole());
    expect([(float) $pr->getAttribute('valor'), $pr->getAttribute('servico'), $pr->getAttribute('data'), (float) $pr->getAttribute('tempo_meses')])->toBe([650.0, 'Peeling químico', '2026-11-20', 4.0]);

    ($this->api)('atualizarFechamento', ['categoria' => 'Protocolo', 'id' => $id])->assertStatus(422)->assertJson(['erro' => 'nada pra atualizar']);
    ($this->api)('atualizarFechamento', ['categoria' => 'Cirurgia', 'id' => $id, 'valor' => 1])->assertStatus(422);
    ($this->api)('atualizarFechamento', ['categoria' => 'Outra', 'id' => $id])->assertStatus(422)->assertJson(['erro' => 'categoria inválida']);
});

it('venda de produto: listar e editar', function () {
    $linha = ($this->api)('vendaProduto', ['nome' => 'Helena Duarte', 'produto' => 'Protetor', 'valor' => 89.9, 'parcelas' => 2])->json('linha');
    ($this->api)('vendaProduto', ['nome' => 'Helena Duarte'])->assertStatus(422)->assertJson(['erro' => 'produto obrigatório']);
    ($this->api)('atualizarVendaProduto', ['linha' => $linha, 'valor' => 99, 'status' => 'Cancelado'])->assertExactJson(['ok' => true]);

    ($this->api)('listarVendaProdutos')->assertJsonPath('produtos.0', [
        'linha' => $linha, 'idProduto' => 'VP0001', 'idPaciente' => 'P0001', 'nome' => 'Helena Duarte', 'produto' => 'Protetor',
        'data' => $this->hoje, 'valor' => 99, 'status' => 'Cancelado', 'formaPagamento' => '', 'parcelas' => 2,
    ]);
    // Cancelado não tem saldo a cobrar.
    ($this->api)('listarServicosPaciente', ['idPaciente' => 'P0001'])->assertJsonPath('total', 0);
});

it('isolamento e permissões: Entradas é do Financeiro; a Recepção não vê', function () {
    ($this->pagar)('CONS0001', 100);

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarRecebimentos', [], $this->b)->assertExactJson(['recebimentos' => [], 'total' => 0]);
    ($this->api)('confirmarRecebimento', ['linha' => ($this->in)($this->a, fn () => Entrada::query()->sole()->public_id)], $this->b)->assertStatus(422);

    ($this->as)($this->a, $this->member($this->a, 'finance'));
    $this->get($this->url($this->a, '/operacao/form-historico-entradas'))->assertOk();
    ($this->api)('listarRecebimentos')->assertJsonPath('total', 1);
    ($this->api)('novaConsulta', ['nome' => 'Helena Duarte', 'idPaciente' => 'P0001'])->assertOk();

    ($this->as)($this->a, $this->member($this->a, 'reception'));
    $this->get($this->url($this->a, '/operacao/form-entradas'))->assertForbidden();
    ($this->api)('listarServicosPaciente', ['idPaciente' => 'P0001'])->assertForbidden();
    ($this->api)('vendaProduto', ['nome' => 'Helena Duarte', 'produto' => 'X'])->assertForbidden();
});
