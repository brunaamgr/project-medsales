<?php

use App\Modules\Operacao\Models\Legado\EstoqueMovimento;

// MC07: Baixa de estoque e Estoque (lotes) copiados do legado (ADR 0012).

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
    $this->hoje = now(config('app.display_timezone'))->startOfDay();
    $this->dia = fn (int $dias) => $this->hoje->copy()->addDays($dias)->format('Y-m-d');
    ($this->as)($this->a, $this->owner);
});

it('as duas telas são as de produção, com o nome do cliente no topo do Estoque', function () {
    $this->get($this->url($this->a, '/operacao/form-aplicacoes'))->assertOk()->assertSee('<title>Baixa de estoque · Alfa</title>', false)->assertDontSee('%%');
    $this->get($this->url($this->a, '/operacao/form-estoque'))->assertOk()->assertSee('<span class="serif">Alfa</span>', false)->assertDontSee('Mychelle');
});

it('catálogo: cadastrar, não repetir na categoria, editar e desativar', function () {
    $linha = ($this->api)('cadastrarProdutoEstoque', ['nome' => 'Toxina 100U', 'categoria' => 'Injetavel', 'estoqueMinimo' => 3, 'unidadeMedida' => 'fr'])->assertJson(['ok' => true])->json('linha');
    ($this->api)('cadastrarProdutoEstoque', ['nome' => 'toxina 100u', 'categoria' => 'injetavel'])->assertStatus(422)->assertJson(['erro' => 'já existe um produto "toxina 100u" ativo nessa categoria']);
    ($this->api)('cadastrarProdutoEstoque', ['nome' => 'Toxina 100U', 'categoria' => 'produto'])->assertOk();
    ($this->api)('cadastrarProdutoEstoque', ['nome' => 'X', 'categoria' => 'outra'])->assertStatus(422);

    ($this->api)('atualizarProdutoEstoque', ['linha' => $linha, 'estoqueMinimo' => 5])->assertExactJson(['ok' => true]);
    ($this->api)('listarCatalogoEstoque', ['categoria' => 'injetavel'])->assertJsonPath('total', 1)->assertJsonPath('itens.0', [
        'linha' => $linha, 'nome' => 'Toxina 100U', 'categoria' => 'injetavel', 'unidadeMedida' => 'fr', 'estoqueMinimo' => 5, 'ativo' => true, 'observacao' => '',
    ]);
    ($this->api)('removerProdutoEstoque', ['linha' => $linha])->assertExactJson(['ok' => true]);
    ($this->api)('listarCatalogoEstoque', ['categoria' => 'injetavel'])->assertJsonPath('total', 0);
    // Desativado, o nome pode ser cadastrado de novo.
    ($this->api)('cadastrarProdutoEstoque', ['nome' => 'Toxina 100U', 'categoria' => 'injetavel'])->assertOk();
});

it('saldo por lote e baixa FIFO: vence antes sai primeiro, sem validade por último, tudo ou nada', function () {
    ($this->api)('cadastrarProdutoEstoque', ['nome' => 'Bioestimulador', 'categoria' => 'injetavel', 'estoqueMinimo' => 2]);
    ($this->api)('entrarEstoque', ['produto' => 'Bioestimulador', 'categoria' => 'injetavel', 'quantidade' => 3, 'lote' => 'B', 'validade' => ($this->dia)(200), 'custoUnitario' => 900])->assertJson(['ok' => true]);
    ($this->api)('entrarEstoque', ['produto' => 'Bioestimulador', 'categoria' => 'injetavel', 'quantidade' => 2, 'lote' => 'A', 'validade' => ($this->dia)(100), 'custoUnitario' => 850]);
    ($this->api)('entrarEstoque', ['produto' => 'Bioestimulador', 'categoria' => 'injetavel', 'quantidade' => 1, 'lote' => 'S']);
    ($this->api)('entrarEstoque', ['produto' => 'Bioestimulador', 'quantidade' => 0])->assertStatus(422);

    ($this->api)('aplicarInjetavel', ['produto' => 'Bioestimulador', 'quantidade' => 10])->assertStatus(422)
        ->assertJson(['erro' => 'estoque insuficiente de Bioestimulador (disponível 6, pedido 10)']);
    expect(($this->in)($this->a, fn () => EstoqueMovimento::query()->where('tipo', 'Saida')->count()))->toBe(0);

    ($this->api)('cadastrarPaciente', ['nome' => 'Joana Lins']);
    $r = ($this->api)('aplicarInjetavel', ['produto' => 'bioestimulador', 'quantidade' => 3, 'nomePaciente' => 'Joana Lins', 'categoria' => 'injetavel'])->assertJson(['ok' => true, 'totalBaixado' => 3])->json('baixados');
    expect(array_map(fn ($b) => [$b['lote'], $b['quantidade']], $r))->toBe([['A', 2], ['B', 1]]);
    expect(($this->in)($this->a, fn () => EstoqueMovimento::query()->where('tipo', 'Saida')->value('observacao')))->toBe('Aplicação em Joana Lins (P0001)');

    $saldo = collect(($this->api)('listarSaldoEstoque')->json('itens'))->keyBy('lote');
    expect($saldo['A']['qtdAtual'])->toEqual(0)->and($saldo['B']['qtdAtual'])->toEqual(2)->and($saldo['S']['qtdAtual'])->toEqual(1)
        ->and($saldo['B']['custoMin'])->toEqual(900)->and($saldo['S']['custoMin'])->toBeNull()
        ->and($saldo['B']['estoqueMinimo'])->toEqual(2)->and($saldo['B']['categoria'])->toBe('injetavel');

    // Mais 2: termina o B e só então usa o lote sem validade.
    $r = ($this->api)('aplicarInjetavel', ['produto' => 'Bioestimulador', 'quantidade' => 3])->json('baixados');
    expect(array_map(fn ($b) => [$b['lote'], $b['quantidade']], $r))->toBe([['B', 2], ['S', 1]]);
    ($this->api)('aplicarInjetavel', ['produto' => 'Bioestimulador', 'quantidade' => 1])->assertStatus(422)->assertJson(['erro' => 'nenhum lote disponível de Bioestimulador']);
});

it('alertas: vermelho para zerado ou vencido, amarelo para vencendo ou abaixo do mínimo', function () {
    ($this->api)('cadastrarProdutoEstoque', ['nome' => 'Fio PDO', 'categoria' => 'insumo', 'estoqueMinimo' => 10]);
    ($this->api)('entrarEstoque', ['produto' => 'Fio PDO', 'quantidade' => 5, 'lote' => 'baixo', 'validade' => ($this->dia)(300)]);
    ($this->api)('entrarEstoque', ['produto' => 'Gaze', 'quantidade' => 50, 'lote' => 'vencendo', 'validade' => ($this->dia)(30)]);
    ($this->api)('entrarEstoque', ['produto' => 'Gaze', 'quantidade' => 50, 'lote' => 'vencido', 'validade' => ($this->dia)(-1)]);
    ($this->api)('entrarEstoque', ['produto' => 'Seringa', 'quantidade' => 4, 'lote' => 'zerado']);
    ($this->api)('saidaEstoque', ['produto' => 'Seringa', 'quantidade' => 4, 'lote' => 'zerado']);
    ($this->api)('entrarEstoque', ['produto' => 'Luva', 'quantidade' => 100, 'lote' => 'ok', 'validade' => ($this->dia)(400)]);

    $a = ($this->api)('alertasEstoque')->assertJson(['ok' => true, 'totalProdutos' => 5, 'vermelho' => 2, 'amarelo' => 2])->json();
    expect(collect($a['itensVermelho'])->pluck('motivo', 'lote')->all())->toBe(['vencido' => 'vencido', 'zerado' => 'zerado'])
        ->and(collect($a['itensAmarelo'])->pluck('motivo', 'lote')->all())->toBe(['baixo' => 'abaixo_minimo', 'vencendo' => 'vencendo']);
});

it('isolamento e permissões das duas telas', function () {
    ($this->api)('entrarEstoque', ['produto' => 'Luva', 'quantidade' => 10, 'lote' => 'L1']);

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarSaldoEstoque', [], $this->b)->assertExactJson(['itens' => [], 'total' => 0]);
    ($this->api)('aplicarInjetavel', ['produto' => 'Luva', 'quantidade' => 1], $this->b)->assertStatus(422);

    // A Recepção não tem estoque; o badge do hub ela vê.
    ($this->as)($this->a, $this->member($this->a, 'reception'));
    ($this->api)('alertasEstoque')->assertOk();
    ($this->api)('listarSaldoEstoque')->assertForbidden();
    $this->get($this->url($this->a, '/operacao/form-aplicacoes'))->assertForbidden();
});
