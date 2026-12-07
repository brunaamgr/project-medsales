<?php

use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\Fechamento;
use App\Modules\Operacao\Models\Legado\Orcamento;
use App\Modules\Operacao\Models\Legado\Saida;
use App\Modules\Operacao\Models\Legado\VendaProduto;
use App\Modules\Operacao\Models\Legado\VendaServico;

// MC08b: correções do Painel Central que movem dinheiro entre serviços (ADR 0012).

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
    $this->pagar = fn (string $servico, float $valor) => ($this->api)('recebimento', ['idServico' => $servico, 'idPaciente' => 'P0001', 'nome' => 'Bia Torres', 'valor' => $valor, 'formaPagamento' => 'Pix']);
    ($this->as)($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Bia Torres']);
});

it('consulta vira pacote: código novo, pagamentos juntos, consulta sai', function () {
    ($this->api)('novaConsulta', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'dataConsulta' => '2026-11-03', 'valorConsulta' => 900, 'tipoAtendimento' => 'Procedimento']);
    ($this->pagar)('CONS0001', 500);

    ($this->api)('moverConsultaParaFechamento', ['codigo' => 'CONS0001', 'categoriaDestino' => 'Protocolo', 'tempoMeses' => 3])
        ->assertExactJson(['ok' => true, 'codigoNovo' => 'PR0001', 'categoria' => 'Protocolo']);
    ($this->in)($this->a, function () {
        expect(Consulta::query()->count())->toBe(0)
            ->and(VendaServico::query()->sole()->only(['codigo', 'servico', 'data', 'status']))->toBe(['codigo' => 'PR0001', 'servico' => 'Procedimento', 'data' => '2026-11-03', 'status' => 'Fechado'])
            ->and((float) VendaServico::query()->sole()->getAttribute('valor'))->toBe(900.0)
            ->and(Entrada::query()->sole()->codigo_servico)->toBe('PR0001');
    });
    ($this->api)('moverConsultaParaFechamento', ['codigo' => 'CONS0001', 'categoriaDestino' => 'Protocolo'])->assertStatus(422);
});

it('pacote muda de categoria levando pagamentos e sessões', function () {
    ($this->api)('orcamento', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'categoria' => 'Acompanhamento', 'tipo' => 'SOP', 'valor' => 1000, 'tempo' => 6, 'observacao' => 'plano A']);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'AC0001', 'status' => 'Fechado', 'dataFechamento' => '2026-11-01']);
    ($this->pagar)('AC0001', 300);
    ($this->api)('novaConsulta', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'tipoConsulta' => 'Acompanhamento', 'codigoServicoPai' => 'AC0001']);
    $id = ($this->api)('listarFechamentos', ['categoria' => 'Acompanhamento'])->json('fechamentos.0.id');

    ($this->api)('moverFechamento', ['categoriaOrigem' => 'Acompanhamento', 'categoriaDestino' => 'Cirurgia', 'idAntigo' => $id, 'paciente' => 'Bia Torres', 'tipo' => 'Ninfoplastia', 'valor' => 1000, 'dataFechamento' => '2026-11-01'])
        ->assertExactJson(['ok' => true, 'codigoNovo' => 'CR0001', 'rcsMovidos' => 1, 'filhasMovidas' => 1]);
    ($this->api)('listarFechamentos', ['categoria' => 'Cirurgia'])->assertJsonPath('fechamentos.0.observacao', 'plano A')->assertJsonPath('fechamentos.0.tipo', 'Ninfoplastia');
    ($this->in)($this->a, fn () => expect([Fechamento::query()->count(), Consulta::query()->value('codigo_servico_pai'), Entrada::query()->value('codigo_servico')])->toBe([0, 'CR0001', 'CR0001']));
    ($this->api)('moverFechamento', ['categoriaOrigem' => 'Cirurgia', 'categoriaDestino' => 'Cirurgia', 'idAntigo' => 'x'])->assertStatus(422)->assertJson(['erro' => 'mesma categoria, use atualizarFechamento']);
});

it('produto vira consulta ou pacote fechado pelo fluxo de orçamento', function () {
    ($this->api)('vendaProduto', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'produto' => 'Kit pós', 'valor' => 400, 'data' => '2026-11-05']);
    ($this->pagar)('VP0001', 400);
    ($this->api)('moverProdutoPara', ['codigo' => 'VP0001', 'categoriaDestino' => 'Procedimento'])->assertJson(['ok' => true, 'codigoNovo' => 'PC0001']);
    ($this->in)($this->a, function () {
        expect(VendaProduto::query()->count())->toBe(0)
            ->and(Orcamento::query()->sole()->only(['codigo_servico', 'status']))->toBe(['codigo_servico' => 'PC0001', 'status' => 'Fechado'])
            ->and(Fechamento::query()->sole()->only(['codigo', 'categoria', 'tipo']))->toBe(['codigo' => 'PC0001', 'categoria' => 'Procedimento', 'tipo' => 'Kit pós'])
            ->and(Entrada::query()->sole()->codigo_servico)->toBe('PC0001');
    });

    ($this->api)('vendaProduto', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'produto' => 'Sérum', 'valor' => 100]);
    ($this->api)('moverProdutoPara', ['codigo' => 'VP0002', 'categoriaDestino' => 'Consulta', 'tipoNovo' => 'Retorno'])->assertJson(['codigoNovo' => 'CONS0001']);
    expect(($this->in)($this->a, fn () => Consulta::query()->sole()->only(['tipo_atendimento', 'status'])))->toBe(['tipo_atendimento' => 'Retorno', 'status' => 'Realizado']);
});

it('excesso separado em serviço novo divide o maior recebimento que cobre o valor', function () {
    ($this->api)('novaConsulta', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'valorConsulta' => 500]);
    ($this->pagar)('CONS0001', 200);
    ($this->pagar)('CONS0001', 450);

    ($this->api)('separarExcessoEmNovoServico', ['codigoOriginal' => 'CONS0001', 'categoriaNova' => 'Produto', 'tipoNovo' => 'Protetor solar', 'valorNovo' => 150])
        ->assertExactJson(['ok' => true, 'novoServico' => 'VP0001', 'novoRc' => 'RC0003', 'rcDividido' => 'RC0002']);
    ($this->in)($this->a, function () {
        expect(Entrada::query()->orderBy('codigo')->get()->map(fn ($e) => [$e->codigo, $e->codigo_servico, (float) $e->valor])->all())
            ->toBe([['RC0001', 'CONS0001', 200.0], ['RC0002', 'CONS0001', 300.0], ['RC0003', 'VP0001', 150.0]]);
    });
    ($this->api)('listarServicosComExcesso')->assertJsonPath('total', 0);
    ($this->api)('separarExcessoEmNovoServico', ['codigoOriginal' => 'CONS0001', 'categoriaNova' => 'Produto', 'tipoNovo' => 'X', 'valorNovo' => 999])
        ->assertStatus(422)->assertJson(['erro' => 'nenhum RC de valor >= 999.00 pra dividir. Divida manualmente pela ficha da paciente.']);
});

it('se um passo falha, nada fica gravado', function () {
    ($this->api)('novaConsulta', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'valorConsulta' => 500]);
    ($this->pagar)('CONS0001', 700);
    $antes = ($this->in)($this->a, fn () => [Orcamento::query()->count(), Entrada::query()->count(), (float) Entrada::query()->sum('valor')]);

    // O tipo longo demais é recusado depois de o código do orçamento já ter sido reservado: a transação desfaz tudo.
    ($this->api)('separarExcessoEmNovoServico', ['codigoOriginal' => 'CONS0001', 'categoriaNova' => 'Acompanhamento', 'tipoNovo' => str_repeat('x', 300), 'valorNovo' => 200])->assertStatus(422);
    expect(($this->in)($this->a, fn () => [Orcamento::query()->count(), Entrada::query()->count(), (float) Entrada::query()->sum('valor')]))->toBe($antes);
    // O código reservado também volta: o próximo orçamento ainda é o AC0001.
    ($this->api)('orcamento', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'categoria' => 'Acompanhamento', 'tipo' => 'SOP', 'valor' => 1])->assertJson(['id' => 'AC0001']);
});

it('cancelar pacote com reembolso: pacote reembolsado e saída lançada', function () {
    ($this->api)('orcamento', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'categoria' => 'Cirurgia', 'tipo' => 'Lipo', 'valor' => 8000]);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'CR0001', 'status' => 'Fechado']);
    $id = ($this->api)('listarFechamentos', ['categoria' => 'Cirurgia'])->json('fechamentos.0.id');

    ($this->api)('cancelarFechamentoComReembolso', ['categoria' => 'Cirurgia', 'id' => $id, 'valorReembolso' => 2000, 'paciente' => 'Bia Torres', 'codigo' => 'CR0001'])->assertExactJson(['ok' => true]);
    ($this->api)('listarFechamentos', ['categoria' => 'Cirurgia'])->assertJsonPath('fechamentos.0.status', 'Reembolsado');
    $saida = ($this->in)($this->a, fn () => Saida::query()->sole());
    expect($saida->only(['descricao', 'categoria']))->toBe(['descricao' => 'Reembolso, Bia Torres (CR0001)', 'categoria' => 'Reembolso a paciente'])->and((float) $saida->valor)->toBe(2000.0);
    ($this->api)('cancelarFechamentoComReembolso', ['categoria' => 'Cirurgia', 'id' => $id, 'valorReembolso' => 0, 'paciente' => 'Bia Torres'])->assertStatus(422);
});

it('isolamento e permissão', function () {
    ($this->api)('novaConsulta', ['nome' => 'Bia Torres', 'idPaciente' => 'P0001', 'valorConsulta' => 500]);

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('moverConsultaParaFechamento', ['codigo' => 'CONS0001', 'categoriaDestino' => 'Protocolo'], $this->b)->assertStatus(422);
    expect(($this->in)($this->a, fn () => Consulta::query()->count()))->toBe(1);

    ($this->as)($this->a, $this->member($this->a, 'reception'));
    ($this->api)('moverConsultaParaFechamento', ['codigo' => 'CONS0001', 'categoriaDestino' => 'Protocolo'])->assertForbidden();
});
