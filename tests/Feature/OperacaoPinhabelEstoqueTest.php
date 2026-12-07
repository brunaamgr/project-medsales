<?php

use App\Modules\Operacao\Pinhabel\Models\Catalogo;
use App\Modules\Operacao\Pinhabel\Models\EstoqueMovimento;
use App\Modules\Operacao\Pinhabel\Models\EstoqueMovimentoLog;

// PB05 (ADR 0015): Estoque de Produtos da Operação da Pinhabel.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
});

it('registra compra com várias numerações e mostra o saldo como o legado', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'produtos', 'item' => 'Cinta Exemplo'])->assertOk();
    Catalogo::query()->where('nome', 'Cinta Exemplo')->update(['numeracoes' => 'P,M,G']);

    ($this->api)('registrarCompraEstoque', [
        'produto' => 'Cinta Exemplo', 'data' => '01/12/2026', 'observacao' => 'Nota de exemplo',
        'itens' => [['numeracao' => 'P', 'quantidade' => 2], ['numeracao' => 'M', 'quantidade' => 3], ['numeracao' => 'G', 'quantidade' => 0]],
    ])->assertOk()->assertJson(['ok' => true, 'total' => 2]);
    ($this->api)('registrarCompraEstoque', ['produto' => 'Cinta Exemplo', 'numeracao' => 'g', 'quantidade' => 1])->assertOk()->assertJson(['total' => 1]);
    ($this->api)('registrarCompraEstoque', ['produto' => 'Cinta Exemplo', 'numeracao' => 'XG', 'quantidade' => 0])
        ->assertStatus(422)->assertJson(['erro' => 'quantidade deve ser > 0']);
    ($this->api)('registrarCompraEstoque', ['produto' => '', 'quantidade' => 1])->assertStatus(422)->assertJson(['erro' => 'produto obrigatório']);

    // Venda baixa o P; um tamanho antigo zerado ("Velho") some, o oficial zerado fica.
    ($this->api)('vendaProduto', ['paciente' => 'Maria de Exemplo', 'produto' => 'Cinta Exemplo', 'numeracao' => 'P', 'valor' => 100, 'forma_pagamento' => 'Pix'])->assertOk();
    ($this->api)('vendaProduto', ['paciente' => 'Maria de Exemplo', 'produto' => 'Cinta Exemplo', 'numeracao' => 'P', 'valor' => 100, 'forma_pagamento' => 'Pix'])->assertOk();
    EstoqueMovimento::query()->create(['chave' => 'K-VELHO001', 'produto' => 'Cinta Exemplo', 'numeracao' => 'Velho', 'tipo' => 'Entrada', 'quantidade' => 1, 'data' => '2026-01-01']);
    EstoqueMovimento::query()->create(['chave' => 'K-VELHO002', 'produto' => 'Cinta Exemplo', 'numeracao' => 'Velho', 'tipo' => 'Saida', 'quantidade' => 1, 'data' => '2026-01-02']);

    $itens = ($this->api)('listarEstoque')->assertOk()->json('itens');
    expect(collect($itens)->mapWithKeys(fn ($i) => [$i['numeracao'] => $i['qtd_atual']])->all())->toBe(['M' => 3, 'P' => 0, 'g' => 1]);
    expect(collect($itens)->firstWhere('numeracao', 'M')['ultima_movimentacao'])->toBe('2026-12-01');

    ($this->api)('listarNumeracoesProduto', ['produto' => 'Cinta Exemplo'])->assertExactJson(['ok' => true, 'numeracoes' => ['P', 'M', 'G'], 'fonte' => 'catalogo']);
    ($this->api)('listarNumeracoesProduto', ['produto' => 'Sem Lista'])->assertExactJson(['ok' => true, 'numeracoes' => [], 'fonte' => 'historico']);
    ($this->api)('listarNumeracoesProduto', [])->assertExactJson(['ok' => true, 'numeracoes' => []]);
});

it('lista compras e movimentos com filtros; vendas sem movimento aparecem como saída só para consulta', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('registrarCompraEstoque', ['produto' => 'Cinta Exemplo', 'numeracao' => 'M', 'quantidade' => 5, 'data' => '2026-11-01'])->assertOk();
    ($this->api)('registrarCompraEstoque', ['produto' => 'Meia Exemplo', 'numeracao' => '', 'quantidade' => 2, 'data' => '2026-12-01'])->assertOk();
    ($this->api)('vendaProduto', ['paciente' => 'Maria de Exemplo', 'produto' => 'Cinta Exemplo', 'numeracao' => 'M', 'valor' => 100, 'forma_pagamento' => 'Pix', 'data' => '2026-12-02'])->assertOk();
    ($this->api)('vendaProduto', ['paciente' => 'Maria de Exemplo', 'produto' => 'Cinta Exemplo', 'valor' => 100, 'orcamento' => 'Em aberto', 'data' => '2026-12-03'])->assertOk();
    // Venda antiga, de antes do estoque: sem movimento real.
    EstoqueMovimento::query()->where('origem', 'Venda PR0001')->delete();

    $compras = ($this->api)('listarCompras', ['produto' => 'cinta'])->assertOk()->json('itens');
    expect($compras)->toHaveCount(1)->and($compras[0])->toMatchArray(['produto' => 'Cinta Exemplo', 'quantidade' => 5, 'origem' => 'Compra', 'data' => '2026-11-01']);

    $movs = ($this->api)('listarMovimentosEstoque', ['dataInicio' => '02/11/2026'])->assertOk()->json('itens');
    expect(collect($movs)->pluck('origem')->all())->toBe(['Venda PR0001', 'Compra'])
        ->and($movs[0])->toMatchArray(['tipo' => 'Saida', 'quantidade' => 1, 'observacao' => 'Maria De Exemplo']);
    ($this->api)('listarEstoque')->assertJson(['itens' => [['produto' => 'Cinta Exemplo', 'qtd_atual' => 5]]]);
});

it('edita compra com log por campo e exclui só compra', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('registrarCompraEstoque', ['produto' => 'Cinta Exemplo', 'numeracao' => 'M', 'quantidade' => 5, 'data' => '2026-11-01'])->assertOk();
    ($this->api)('vendaProduto', ['paciente' => 'Maria de Exemplo', 'produto' => 'Cinta Exemplo', 'numeracao' => 'M', 'valor' => 100, 'forma_pagamento' => 'Pix'])->assertOk();
    $compra = EstoqueMovimento::query()->where('tipo', 'Entrada')->sole();
    $saida = EstoqueMovimento::query()->where('tipo', 'Saida')->sole();

    ($this->api)('atualizarCompraEstoque', ['id' => $compra->public_id, 'quantidade' => '5', 'observacao' => ''])
        ->assertExactJson(['ok' => true, 'alterou' => 0, 'mensagem' => 'nada mudou']);
    ($this->api)('atualizarCompraEstoque', ['id' => $compra->public_id, 'quantidade' => 7, 'data' => '03/11/2026', 'observacao' => 'Corrigido'])
        ->assertExactJson(['ok' => true, 'alterou' => 3, 'campos' => ['quantidade', 'data', 'observacao']]);
    expect($compra->fresh()->only(['quantidade', 'observacao']))->toBe(['quantidade' => 7, 'observacao' => 'Corrigido']);
    $log = ($this->api)('listarLogCompra', ['id' => $compra->public_id])->assertOk()->json('itens');
    expect(collect($log)->pluck('campo')->sort()->values()->all())->toBe(['data', 'observacao', 'quantidade'])
        ->and(collect($log)->firstWhere('campo', 'quantidade'))->toMatchArray(['valor_antigo' => '5', 'valor_novo' => '7']);

    ($this->api)('atualizarCompraEstoque', ['id' => $saida->public_id, 'quantidade' => 3])
        ->assertStatus(422)->assertJson(['erro' => 'compra não encontrada (ou é uma saída)']);
    ($this->api)('excluirCompraEstoque', ['id' => $saida->public_id])
        ->assertStatus(422)->assertJson(['erro' => 'compra não encontrada (ou é uma saída de venda)']);

    ($this->api)('excluirCompraEstoque', ['id' => $compra->public_id])->assertExactJson(['ok' => true, 'removida' => $compra->public_id]);
    expect(EstoqueMovimento::query()->count())->toBe(1)
        ->and(EstoqueMovimentoLog::query()->where('campo', 'EXCLUÍDA')->sole()->valor_antigo)->toBe('Cinta Exemplo M · 7 un · 2026-11-03');
    ($this->api)('listarEstoque')->assertJson(['itens' => [['qtd_atual' => -1]]]);
});

it('estoque só com a Venda de Produto; produto novo pelo estoque; cada clínica vê o seu', function () {
    $this->login($this->a, $this->member($this->a, 'reception'));
    foreach (['listarEstoque', 'listarMovimentosEstoque', 'listarNumeracoesProduto', 'registrarCompraEstoque', 'listarCompras', 'atualizarCompraEstoque', 'excluirCompraEstoque', 'listarLogCompra'] as $acao) {
        ($this->api)($acao, ['produto' => 'X', 'quantidade' => 1])->assertForbidden();
    }
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'produtos', 'item' => 'Novo'])->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->owner);
    ($this->api)('registrarCompraEstoque', ['produto' => 'Cinta Exemplo', 'quantidade' => 1])->assertOk();
    // A tela do Estoque cadastra produto mandando "nome" (e não "item").
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'produtos', 'nome' => 'Produto Novo'])->assertOk();
    expect(Catalogo::query()->where('tipo', 'produtos')->pluck('nome')->all())->toBe(['Produto Novo']);
    $this->get($this->url($this->a, '/operacao/pinhabel/form-estoque.html'))->assertOk()->assertSee('Estoque')->assertDontSee('card PB05');

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarEstoque', [], $this->b)->assertExactJson(['ok' => true, 'itens' => []]);
    ($this->api)('listarCompras', [], $this->b)->assertExactJson(['ok' => true, 'itens' => []]);
});
