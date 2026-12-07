<?php

use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\EstoqueMovimento;
use App\Modules\Operacao\Pinhabel\Models\ParcelaCartao;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use App\Modules\Operacao\Pinhabel\Models\VendaProtocolo;

// PB05 (ADR 0015): Venda de Produto e Venda de Protocolo da Operação da Pinhabel.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->produto = fn (array $extra = []): array => $extra + [
        'paciente' => 'Maria de Exemplo',
        'data' => '2026-12-04',
        'consultora' => 'Consultora Exemplo',
        'produto' => 'Cinta Exemplo',
        'numeracao' => 'M',
        'valor' => 265,
        'orcamento' => 'Fechado',
        'pagamentos' => [['forma' => 'Pix', 'valor' => 265]],
        'nota_fiscal' => 'Não',
    ];
    $this->protocolo = fn (array $extra = []): array => $extra + [
        'paciente' => 'Maria de Exemplo',
        'data' => '2026-12-04',
        'consultora' => 'Consultora Exemplo',
        'servico' => 'Protocolo Exemplo',
        'valor' => 900,
        'meses' => 3,
        'comissao' => 999,
        'pagamentos' => [['forma' => 'Pix', 'valor' => 900, 'parcelas' => 1]],
        'nota_fiscal' => 'Não',
    ];
});

it('vende produto com código PR, uma entrada por forma e baixa no estoque', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Maria de Exemplo', 'telefone' => '11900000001'])->assertOk();

    ($this->api)('vendaProduto', ($this->produto)([
        'valor' => 300,
        'pagamentos' => [['forma' => 'Pix', 'valor' => 100], ['forma' => 'Crédito', 'valor' => 200, 'parcelas' => 3]],
        'nota_fiscal' => 'Sim', 'status_nf' => 'Enviada', 'valor_nf' => '300', 'data_envio_nf' => '05/12/2026',
    ]))->assertOk()->assertExactJson(['ok' => true, 'id_produto' => 'PR0001', 'orcamento' => 'Fechado', 'entradas_gravadas' => 2]);

    $venda = VendaProduto::query()->sole();
    expect($venda->paciente)->toBe('Maria De Exemplo')
        ->and($venda->forma_pagamento)->toBe('Pix + Crédito')
        ->and($venda->numeracao)->toBe('M')
        ->and($venda->status)->toBe('Ativa')
        ->and($venda->getAttribute('status_nf'))->toBe('Enviada');

    $entradas = Entrada::query()->orderBy('id')->get();
    expect($entradas)->toHaveCount(2)
        ->and($entradas->pluck('valor')->all())->toBe(['100.00', '200.00'])
        ->and($entradas->pluck('parcelas')->all())->toBe([1, 1])
        ->and($entradas->first()->only(['id_paciente', 'id_referencia', 'tipo', 'tipo_lancamento', 'paciente']))
        ->toBe(['id_paciente' => 'P0001', 'id_referencia' => 'PR0001', 'tipo' => 'Produto', 'tipo_lancamento' => 'Produto', 'paciente' => 'Maria de Exemplo']);
    expect(ParcelaCartao::query()->count())->toBe(0);

    $saida = EstoqueMovimento::query()->sole();
    expect($saida->only(['produto', 'numeracao', 'tipo', 'quantidade', 'origem', 'observacao']))
        ->toBe(['produto' => 'Cinta Exemplo', 'numeracao' => 'M', 'tipo' => 'Saida', 'quantidade' => 1, 'origem' => 'Venda PR0001', 'observacao' => 'Venda automática']);

    ($this->api)('vendaProduto', ($this->produto)())->assertOk()->assertJson(['id_produto' => 'PR0002']);
    ($this->api)('listarEstoque')->assertOk()->assertJson(['itens' => [['produto' => 'Cinta Exemplo', 'numeracao' => 'M', 'qtd_atual' => -2]]]);
});

it('orçamento em aberto não lança pagamento nem baixa estoque; venda fechada exige forma', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('vendaProduto', ($this->produto)(['orcamento' => 'Em aberto', 'pagamentos' => []]))->assertOk()
        ->assertExactJson(['ok' => true, 'id_produto' => 'PR0001', 'orcamento' => 'Em aberto', 'entradas_gravadas' => 0]);
    expect(Entrada::query()->count())->toBe(0)->and(EstoqueMovimento::query()->count())->toBe(0)
        ->and(VendaProduto::query()->sole()->forma_pagamento)->toBe('');

    ($this->api)('vendaProduto', ($this->produto)(['pagamentos' => [['forma' => '', 'valor' => 265]]]))
        ->assertStatus(422)->assertJson(['erro' => 'forma_pagamento é obrigatória']);
    ($this->api)('vendaProduto', ($this->produto)(['produto' => '']))
        ->assertStatus(422)->assertJson(['erro' => 'campos obrigatórios faltando: produto']);
    // Forma única (sem a lista) também vale, com o valor da venda.
    ($this->api)('vendaProduto', ($this->produto)(['pagamentos' => [], 'forma_pagamento' => 'Dinheiro']))->assertOk()->assertJson(['id_produto' => 'PR0002']);
    expect(Entrada::query()->sole()->valor)->toBe('265.00');
});

it('vende protocolo com código PT, comissão de R$ 50 por mês e parcelas do cartão', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('vendaServico', ($this->protocolo)([
        'pagamentos' => [['forma' => 'Pix', 'valor' => 300, 'parcelas' => 1], ['forma' => 'Crédito', 'valor' => 600, 'parcelas' => 3]],
    ]))->assertOk()->assertExactJson(['ok' => true, 'id_protocolo' => 'PT0001', 'entradas_gravadas' => 2, 'parcelas_geradas' => 3]);

    $venda = VendaProtocolo::query()->sole();
    expect($venda->comissao)->toBe('150.00')
        ->and($venda->forma_pagamento)->toBe('Pix + Crédito')
        ->and($venda->servico)->toBe('Protocolo Exemplo');
    $credito = Entrada::query()->where('forma_pagamento', 'Crédito')->sole();
    expect($credito->only(['parcelas', 'tipo', 'tipo_lancamento', 'id_referencia']))
        ->toBe(['parcelas' => 3, 'tipo' => 'Protocolo', 'tipo_lancamento' => 'Protocolo', 'id_referencia' => 'PT0001']);
    expect(ParcelaCartao::query()->where('chave', $credito->chave)->orderBy('data')->pluck('data')->map->toDateString()->all())
        ->toBe(['2027-01-04', '2027-02-04', '2027-03-04']);

    ($this->api)('vendaServico', ($this->protocolo)(['meses' => 9]))->assertOk()->assertJson(['id_protocolo' => 'PT0002']);
    ($this->api)('vendaServico', ($this->protocolo)(['meses' => 0]))->assertOk();
    expect(VendaProtocolo::query()->orderBy('id')->pluck('comissao')->all())->toBe(['150.00', '300.00', '50.00']);

    ($this->api)('vendaServico', ($this->protocolo)(['pagamentos' => []]))
        ->assertStatus(422)->assertJson(['erro' => 'forma de pagamento é obrigatória']);
});

it('cada tela de venda só com a sua permissão; cada clínica tem os seus códigos', function () {
    $this->login($this->a, $this->member($this->a, 'reception'));
    ($this->api)('vendaProduto', ($this->produto)())->assertForbidden();
    ($this->api)('vendaServico', ($this->protocolo)())->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->owner);
    ($this->api)('vendaProduto', ($this->produto)())->assertOk();
    $this->get($this->url($this->a, '/operacao/pinhabel/form-venda-produto.html'))->assertOk()
        ->assertSee('Registrar venda')->assertDontSee('card PB05');
    // Os protocolos vêm do catálogo "Serviços" da engrenagem; a lista de pacientes não vai na página.
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'servicos', 'item' => 'Protocolo Exemplo'])->assertOk();
    $this->get($this->url($this->a, '/operacao/pinhabel/form-venda-servico.html'))->assertOk()
        ->assertSee('Registrar venda')->assertDontSee('card PB05')->assertDontSee('data/catalogo.js', false)
        ->assertSee('window.__CATALOGO__ = {"pacientes":[],"servicos":["Protocolo Exemplo"]};', false);

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('vendaProduto', ($this->produto)(), $this->b)->assertOk()->assertJson(['id_produto' => 'PR0001']);
    ($this->api)('listarEstoque', [], $this->b)->assertJsonCount(1, 'itens');
});
