<?php

use App\Modules\Operacao\Pinhabel\Models\AplicacaoInjetavel;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\InjetavelLote;
use App\Modules\Operacao\Pinhabel\Models\InjetavelMovimento;
use App\Modules\Operacao\Pinhabel\Models\Pessoa;
use App\Modules\Operacao\Pinhabel\Models\Temperatura;
use Illuminate\Support\Carbon;

// PB06 (ADR 0015): Injetáveis da Operação da Pinhabel (estoque por lote, FIFO, aplicação, venda, temperatura).

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00', 'America/Sao_Paulo'));
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    // Produto e lote com o mínimo que a tela manda.
    $this->produto = fn (string $nome = 'Injetável Exemplo'): string => ($this->api)('cadastrarProdutoMounjaro', ['nome' => $nome, 'unidade_medida' => 'mg', 'estoque_minimo' => 10, 'status' => 'Ativo'])->assertOk()->json('id');
    $this->lote = fn (string $produto, array $extra = []): string => ($this->api)('registrarEntradaLote', $extra + [
        'produto_id' => $produto, 'dose' => '5 mg', 'numero_lote' => 'LOTE-A', 'data_validade' => '2027-06-30',
        'quantidade' => 20, 'valor_unitario' => 100, 'valor_total' => 2000, 'data_entrada' => '2026-12-01',
    ])->assertOk()->json('id');
});

afterEach(fn () => Carbon::setTestNow());

it('cadastra produto MJ e lotes LT; lista saldo, situação e alertas de validade', function () {
    $this->login($this->a, $this->owner);
    $p = ($this->produto)();
    ($this->api)('cadastrarProdutoMounjaro', ['nome' => 'injetável exemplo'])->assertStatus(422)->assertJson(['erro' => 'produto já existe']);
    ($this->api)('cadastrarProdutoMounjaro', ['nome' => 'Outro'])->assertJson(['codigo' => 'MJ0002']);

    ($this->lote)($p, ['numero_lote' => 'A', 'data_validade' => '2026-12-20']);
    ($this->lote)($p, ['numero_lote' => 'B', 'data_validade' => '2027-02-10']);
    ($this->lote)($p, ['numero_lote' => 'C', 'data_validade' => '2026-11-30']);
    ($this->api)('registrarEntradaLote', ['produto_id' => $p, 'quantidade' => 0, 'data_validade' => '2027-01-01'])->assertStatus(422)->assertJson(['erro' => 'quantidade deve ser > 0']);
    ($this->api)('registrarEntradaLote', ['produto_id' => $p, 'quantidade' => 5])->assertStatus(422)->assertJson(['erro' => 'data de validade obrigatória']);

    $lotes = collect(($this->api)('listarLotesMounjaro')->assertOk()->json('itens'));
    expect($lotes->pluck('codigo')->all())->toBe(['LT0003', 'LT0001', 'LT0002'])
        ->and($lotes->pluck('situacao')->all())->toBe(['Vencido', 'Disponível', 'Disponível'])
        ->and($lotes->pluck('alerta')->all())->toBe(['Vencido', 'Vence em 30 dias', 'Vence em 90 dias'])
        ->and($lotes[1])->toMatchArray(['produto' => 'Injetável Exemplo', 'dose' => '5 mg', 'quantidade_disponivel' => 20, 'valor_unitario' => 100]);
    expect(($this->api)('listarLotesMounjaro', ['produto_id' => $p, 'situacao' => 'Disponível'])->json('itens'))->toHaveCount(2);

    // Disponível só dos lotes não vencidos.
    ($this->api)('listarProdutosMounjaro')->assertJson(['itens' => [['nome' => 'Injetável Exemplo', 'disponivel' => 40, 'valor_em_estoque' => 4000, 'abaixo_minimo' => false]]]);
    expect(InjetavelMovimento::query()->where('tipo', 'Entrada')->count())->toBe(3);

    ($this->api)('excluirProdutoMounjaro', ['id' => $p])->assertStatus(422)->assertJson(['erro' => 'Este produto tem 3 lote(s) cadastrado(s). Remova os lotes/estoque antes, ou use o status Inativo.']);
    ($this->api)('atualizarProdutoMounjaro', ['id' => $p, 'status' => 'Inativo', 'estoque_minimo' => 50])->assertExactJson(['ok' => true, 'alterou' => 2]);
});

it('aplica por FIFO juntando lotes, bloqueia sem estoque e grava para o Painel Central', function () {
    $this->login($this->a, $this->owner);
    $p = ($this->produto)();
    $tarde = ($this->lote)($p, ['numero_lote' => 'TARDE', 'data_validade' => '2027-06-30', 'quantidade' => 10]);
    $cedo = ($this->lote)($p, ['numero_lote' => 'CEDO', 'data_validade' => '2027-01-31', 'quantidade' => 4]);
    ($this->lote)($p, ['numero_lote' => 'VENCIDO', 'data_validade' => '2026-12-01', 'quantidade' => 50]);

    ($this->api)('aplicarMounjaro', ['paciente' => 'Maria de Exemplo', 'produto_id' => $p, 'lote_id' => '', 'quantidade' => 7.5, 'data' => '2026-12-04'])
        ->assertOk()->assertJson(['ok' => true, 'tipo' => 'Aplicação', 'quantidade' => 7.5, 'lotes_usados' => [
            ['numero_lote' => 'CEDO', 'usado' => 4], ['numero_lote' => 'TARDE', 'usado' => 3.5],
        ]]);
    expect(InjetavelLote::query()->where('public_id', $cedo)->sole()->only(['quantidade_disponivel', 'situacao']))->toBe(['quantidade_disponivel' => '0.000', 'situacao' => 'Esgotado'])
        ->and(InjetavelLote::query()->where('public_id', $tarde)->sole()->quantidade_disponivel)->toBe('6.500');
    $aplicacao = AplicacaoInjetavel::query()->sole();
    expect($aplicacao->only(['paciente', 'quantidade', 'lote', 'status']))->toBe(['paciente' => 'Maria de Exemplo', 'quantidade' => '7,5 mg', 'lote' => 'CEDO, TARDE', 'status' => 'Ativa'])
        ->and($aplicacao->lote_baixas)->toBe([['lote_id' => $cedo, 'qtd' => 4], ['lote_id' => $tarde, 'qtd' => 3.5]]);
    expect(InjetavelMovimento::query()->where('tipo', 'Aplicação')->pluck('quantidade')->sort()->values()->all())->toBe(['-4.000', '-3.500']);

    // O vencido não entra no FIFO.
    ($this->api)('aplicarMounjaro', ['paciente' => 'Maria de Exemplo', 'produto_id' => $p, 'quantidade' => 10])
        ->assertStatus(422)->assertJson(['erro' => 'estoque insuficiente: disponível 6.5, solicitado 10']);
    ($this->api)('aplicarMounjaro', ['paciente' => 'Maria de Exemplo', 'produto_id' => $p, 'lote_id' => $tarde, 'quantidade' => 2.5])
        ->assertOk()->assertJson(['lotes_usados' => [['numero_lote' => 'TARDE', 'usado' => 2.5]]]);
    ($this->api)('aplicarMounjaro', ['produto_id' => $p, 'quantidade' => 1])->assertStatus(422)->assertJson(['erro' => 'paciente obrigatório']);
    ($this->api)('aplicarMounjaro', ['paciente' => 'X', 'produto_id' => $p, 'quantidade' => 0])->assertStatus(422)->assertJson(['erro' => 'quantidade deve ser > 0']);
});

it('vende caneta pelo lote escolhido e lança a receita por forma de pagamento', function () {
    $this->login($this->a, $this->owner);
    $p = ($this->produto)();
    $lote = ($this->lote)($p, ['quantidade' => 12, 'dose' => '2,5 mg']);
    $semDose = ($this->lote)($p, ['dose' => '', 'numero_lote' => 'SEM']);

    ($this->api)('vendaInjetavel', [
        'paciente' => 'Maria de Exemplo', 'produto_id' => $p, 'lote_id' => $lote, 'canetas' => 2, 'valor' => 900, 'data' => '2026-12-04',
        'pagamentos' => [['forma' => 'Pix', 'valor' => 400], ['forma' => 'Crédito', 'valor' => 500, 'parcelas' => 2]],
    ])->assertOk()->assertExactJson(['ok' => true, 'canetas' => 2, 'mg' => 5, 'numero_lote' => 'LOTE-A', 'receita_entradas' => 2]);
    expect(InjetavelLote::query()->where('public_id', $lote)->sole()->quantidade_disponivel)->toBe('7.000');
    $entradas = Entrada::query()->orderBy('id')->get();
    expect($entradas->pluck('tipo_lancamento')->unique()->all())->toBe(['Venda injetável'])
        ->and($entradas->pluck('parcelas')->all())->toBe([1, 2])
        ->and($entradas->first()->only(['tipo', 'paciente', 'id_referencia']))->toBe(['tipo' => 'Produto', 'paciente' => 'Maria de Exemplo', 'id_referencia' => null]);

    ($this->api)('vendaInjetavel', ['paciente' => 'X', 'produto_id' => $p, 'lote_id' => $lote, 'canetas' => 3, 'valor' => 1])
        ->assertStatus(422)->assertJson(['erro' => 'estoque insuficiente nesse lote: dá pra 2 unidade(s) (7 mg)']);
    ($this->api)('vendaInjetavel', ['paciente' => 'X', 'produto_id' => $p, 'lote_id' => $semDose, 'canetas' => 1])
        ->assertStatus(422)->assertJson(['erro' => 'esse lote não tem o conteúdo por frasco (mg) definido — não dá pra vender por unidade']);
    ($this->api)('vendaInjetavel', ['paciente' => 'X', 'produto_id' => $p, 'canetas' => 1])
        ->assertStatus(422)->assertJson(['erro' => 'escolha de qual lote a venda sai']);
});

it('registra perda e ajuste; editar e excluir movimento; excluir lote leva os movimentos', function () {
    $this->login($this->a, $this->owner);
    $p = ($this->produto)();
    $lote = ($this->lote)($p, ['quantidade' => 10]);

    ($this->api)('registrarMovimentoMounjaro', ['tipo' => 'Perda', 'produto_id' => $p, 'lote_id' => '', 'quantidade' => 3, 'observacoes' => 'Caneta quebrada'])
        ->assertOk()->assertJson(['tipo' => 'Perda', 'quantidade' => 3]);
    ($this->api)('registrarMovimentoMounjaro', ['tipo' => 'Ajuste', 'produto_id' => $p, 'lote_id' => $lote, 'quantidade' => -2])->assertExactJson(['ok' => true, 'tipo' => 'Ajuste']);
    ($this->api)('registrarMovimentoMounjaro', ['tipo' => 'Roubo', 'produto_id' => $p, 'quantidade' => 1])
        ->assertStatus(422)->assertJson(['erro' => 'tipo inválido (use: Venda, Perda, Descarte, Ajuste, Transferência)']);
    expect(InjetavelLote::query()->where('public_id', $lote)->sole()->quantidade_disponivel)->toBe('5.000');

    $movs = collect(($this->api)('listarMovimentosMounjaroLote', ['lote_id' => $lote])->assertOk()->json('itens'));
    expect($movs->pluck('tipo')->sort()->values()->all())->toBe(['Ajuste', 'Entrada', 'Perda']);
    $perda = $movs->firstWhere('tipo', 'Perda');
    expect($perda)->toMatchArray(['quantidade' => -3, 'lote' => 'LT0001', 'observacoes' => 'Caneta quebrada']);
    expect(($this->api)('listarMovimentosMounjaroLote', ['tipo' => 'Perda', 'mes' => '2026-12'])->json('itens'))->toHaveCount(1);

    ($this->api)('atualizarMovimentoMounjaro', ['id' => $perda['id'], 'data' => '2026-12-03', 'paciente' => '', 'observacoes' => 'Corrigido'])->assertExactJson(['ok' => true]);
    ($this->api)('excluirMovimentoMounjaro', ['id' => $perda['id']])->assertExactJson(['ok' => true, 'excluido' => true]);
    expect(InjetavelLote::query()->where('public_id', $lote)->sole()->quantidade_disponivel)->toBe('8.000');

    ($this->api)('atualizarLoteMounjaro', ['id' => $lote, 'quantidade_inicial' => 12, 'valor_unitario' => 50, 'data_validade' => '2026-12-01'])->assertExactJson(['ok' => true]);
    expect(InjetavelLote::query()->where('public_id', $lote)->sole()->only(['valor_total', 'situacao']))->toBe(['valor_total' => '600.00', 'situacao' => 'Vencido']);

    ($this->api)('excluirLoteMounjaro', ['id' => $lote])->assertExactJson(['ok' => true, 'excluido' => true, 'movimentos_arquivados' => 2]);
    expect(InjetavelMovimento::query()->count())->toBe(0)->and(InjetavelLote::query()->count())->toBe(0);
    ($this->api)('excluirProdutoMounjaro', ['id' => $p])->assertExactJson(['ok' => true, 'excluido' => true]);
});

it('registra temperatura com a faixa; só a gestão corrige', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('registrarTemperatura', ['local' => 'Registro de temperatura', 'temperatura' => 5.2, 'faixa_min' => 2, 'faixa_max' => 8, 'data' => '2026-12-04', 'hora' => '08:00'])
        ->assertOk()->assertJson(['dentro_faixa' => true]);
    $fora = ($this->api)('registrarTemperatura', ['local' => 'Registro de temperatura', 'temperatura' => '9,5', 'data' => '2026-12-04', 'hora' => '14:00'])
        ->assertOk()->assertJson(['dentro_faixa' => false])->json('id');
    ($this->api)('registrarTemperatura', ['temperatura' => ''])->assertStatus(422)->assertJson(['erro' => 'temperatura obrigatória']);

    $itens = ($this->api)('listarTemperaturas')->assertOk()->json('itens');
    expect($itens[0])->toMatchArray(['temperatura' => 9.5, 'faixa_min' => 2, 'faixa_max' => 8, 'dentro_faixa' => false, 'hora' => '14:00', 'operador' => $this->owner->name]);

    // A faixa gravada fica; a correção recalcula.
    ($this->api)('atualizarTemperatura', ['id' => $fora, 'temperatura' => 7, 'faixa_min' => 8, 'faixa_max' => 9, 'hora' => '14:05'])->assertOk()->assertJson(['dentro_faixa' => true]);
    expect(Temperatura::query()->where('public_id', $fora)->sole()->only(['faixa_min', 'faixa_max', 'hora']))->toBe(['faixa_min' => '2.00', 'faixa_max' => '8.00', 'hora' => '14:05']);

    Pessoa::query()->create(['user_id' => $this->owner->id, 'consultora' => true]);
    ($this->api)('atualizarTemperatura', ['id' => $fora, 'temperatura' => 4])->assertForbidden()->assertJson(['erro' => 'sem permissão']);
});

it('recepção não usa injetáveis; o estoque pede o relógio; cada clínica vê o seu', function () {
    $this->login($this->a, $this->member($this->a, 'reception'));
    foreach (['listarProdutosMounjaro', 'aplicarMounjaro', 'vendaInjetavel', 'registrarTemperatura', 'registrarEntradaLote', 'excluirLoteMounjaro'] as $acao) {
        ($this->api)($acao, [])->assertForbidden();
    }

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->owner);
    ($this->lote)(($this->produto)());
    $this->get($this->url($this->a, '/operacao/pinhabel/form-aplicacao-mounjaro.html'))->assertOk()->assertDontSee('card PB06');
    $this->get($this->url($this->a, '/operacao/pinhabel/form-estoque-mounjaro.html'))->assertOk()->assertDontSee('card PB06');

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarLotesMounjaro', [], $this->b)->assertExactJson(['ok' => true, 'itens' => []]);
    ($this->api)('cadastrarProdutoMounjaro', ['nome' => 'Injetável Exemplo'], $this->b)->assertOk()->assertJson(['codigo' => 'MJ0001']);
});
