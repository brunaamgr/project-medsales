<?php

use App\Modules\Operacao\Pinhabel\Models\Saida;
use Illuminate\Support\Carbon;

// PB08 (ADR 0015): Despesas fixas da Pinhabel e a geração de saídas pendentes (60 dias).

beforeEach(function () {
    // Sexta-feira, 04/12/2026: janela de 04/12/2026 a 02/02/2027.
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00', 'America/Sao_Paulo'));
    $this->syncAccess();
    $this->a = $this->tenant('alfa');
    $this->enableOperacao($this->a, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = []) => $this->postJson($this->url($this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->fixa = fn (array $extra = []): string => ($this->api)('cadastrarDespesaFixa', $extra + [
        'nome' => 'Aluguel Exemplo', 'valorPadrao' => 5000, 'forma_pagamento' => 'Boleto', 'categoria' => 'Estrutura',
        'subcategoria' => 'Aluguel', 'recorrencia' => 'mensal', 'diaVencimento' => 10, 'observacao' => 'Sala',
    ])->assertOk()->json('id');
    $this->datas = fn (string $nome): array => Saida::query()->where('beneficiario', $nome)->orderBy('data')->get()->map(fn (Saida $s): string => $s->data->toDateString())->all();
});

afterEach(fn () => Carbon::setTestNow());

it('cadastra, lista, pausa, edita e remove o modelo sem apagar as saídas', function () {
    $this->login($this->a, $this->owner);
    $id = ($this->fixa)();
    ($this->fixa)(['nome' => 'Contador Exemplo', 'valorPadrao' => '', 'diaVencimento' => '']);
    ($this->api)('cadastrarDespesaFixa', ['nome' => ''])->assertStatus(422)->assertJson(['erro' => 'nome obrigatório']);

    ($this->api)('atualizarDespesaFixa', ['id' => $id, 'nome' => 'Aluguel Exemplo', 'ativo' => false])->assertExactJson(['ok' => true]);
    $itens = ($this->api)('listarDespesasFixas')->assertOk()->json('itens');
    expect(array_column($itens, 'nome'))->toBe(['Contador Exemplo', 'Aluguel Exemplo'])
        ->and($itens[0])->toMatchArray(['valorPadrao' => 0, 'diaVencimento' => null, 'recorrencia' => 'mensal', 'ativo' => true])
        ->and($itens[1])->toMatchArray(['id' => $id, 'valorPadrao' => 5000, 'forma_pagamento' => 'Boleto', 'categoria' => 'Estrutura', 'diaVencimento' => 10, 'ativo' => false]);

    ($this->api)('atualizarDespesaFixa', ['id' => $id, 'ativo' => true, 'valorPadrao' => '5.200,00'])->assertOk();
    ($this->api)('gerarPendentesDespesasFixas')->assertOk();
    ($this->api)('removerDespesaFixa', ['id' => $id, 'nome' => 'Aluguel Exemplo'])->assertExactJson(['ok' => true]);
    expect(($this->datas)('Aluguel Exemplo'))->toBe(['2026-12-10', '2027-01-10'])
        ->and(collect(($this->api)('listarSaidas')->json('itens'))->firstWhere('beneficiario', 'Aluguel Exemplo')['despesa_fixa_id'])->toBe('');
});

it('gera as pendentes de 60 dias por recorrência, sem duplicar e sem as pausadas', function () {
    $this->login($this->a, $this->owner);
    ($this->fixa)(['diaVencimento' => 31]);
    ($this->fixa)(['nome' => 'Limpeza Exemplo', 'recorrencia' => 'semanal', 'diaVencimento' => 1, 'valorPadrao' => 200]);
    ($this->fixa)(['nome' => 'Seguro Exemplo', 'recorrencia' => 'anual', 'diaVencimento' => 15]);
    ($this->fixa)(['nome' => 'Vencido Exemplo', 'diaVencimento' => 2]);
    ($this->fixa)(['nome' => 'Pausada Exemplo', 'ativo' => false]);

    $r = ($this->api)('gerarPendentesDespesasFixas')->assertOk()->json();
    expect(($this->datas)('Aluguel Exemplo'))->toBe(['2026-12-31', '2027-01-31'])
        // Segundas-feiras de 07/12/2026 a 01/02/2027.
        ->and(($this->datas)('Limpeza Exemplo'))->toBe(['2026-12-07', '2026-12-14', '2026-12-21', '2026-12-28', '2027-01-04', '2027-01-11', '2027-01-18', '2027-01-25', '2027-02-01'])
        ->and(($this->datas)('Seguro Exemplo'))->toBe(['2026-12-15'])
        ->and(($this->datas)('Vencido Exemplo'))->toBe(['2027-01-02', '2027-02-02'])
        ->and(($this->datas)('Pausada Exemplo'))->toBe([])
        ->and($r['criadas'])->toBe(14);

    $s = Saida::query()->where('beneficiario', 'Aluguel Exemplo')->orderBy('data')->first();
    expect($s->only(['valor', 'forma_pagamento', 'categoria', 'subcategoria', 'observacao', 'parcelas', 'pendente_confirmacao', 'status']))
        ->toBe(['valor' => '5000.00', 'forma_pagamento' => 'Boleto', 'categoria' => 'Estrutura', 'subcategoria' => 'Aluguel', 'observacao' => 'Sala', 'parcelas' => 1, 'pendente_confirmacao' => true, 'status' => 'Ativa'])
        ->and($s->data_vencimento?->toDateString())->toBe('2026-12-31')
        ->and($s->mes_competencia?->toDateString())->toBe('2026-12-01');

    // Rodar de novo não duplica.
    ($this->api)('gerarPendentesDespesasFixas')->assertExactJson(['ok' => true, 'criadas' => 0, 'detalhe' => []]);

    // Anual: a próxima conta 12 meses da última gerada.
    Carbon::setTestNow(Carbon::parse('2027-11-20 10:00', 'America/Sao_Paulo'));
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->owner);
    ($this->api)('gerarPendentesDespesasFixas')->assertOk();
    expect(($this->datas)('Seguro Exemplo'))->toBe(['2026-12-15', '2027-12-15']);
});
