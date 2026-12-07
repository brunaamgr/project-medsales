<?php

use App\Modules\Operacao\Legado\Acoes\Saidas;
use App\Modules\Operacao\Models\Legado\DespesaFixa;
use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\Saida;
use Illuminate\Support\Carbon;

// MC05: Saídas, Histórico de Saídas e Despesas Fixas copiados do legado (ADR 0012).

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
    ($this->as)($this->a, $this->owner);
});

it('as três telas são as de produção, sem o nome do banco da clínica', function () {
    $this->get($this->url($this->a, '/operacao/form-saidas'))->assertOk()->assertSee('Valor bruto que o banco vai antecipar.')->assertDontSee('Sicredi')->assertDontSee('%%');
    $this->get($this->url($this->a, '/operacao/form-historico-saidas'))->assertOk()->assertSee('<title>Histórico de Saídas · Alfa</title>', false);
    $this->get($this->url($this->a, '/operacao/form-despesas-fixas'))->assertOk()->assertSee('<title>Despesas Fixas · Alfa</title>', false);
});

it('lançar, listar, editar e apagar despesa', function () {
    ($this->api)('despesa', [
        'descricao' => 'Aluguel sala', 'categoria' => 'Estrutura e ocupação', 'subcategoria' => 'Aluguel', 'valor' => 3500,
        'data' => '2027-02-05', 'mesCompetencia' => '2027-02', 'formaPagamento' => 'Cartão de crédito', 'parcelas' => 3, 'parcela1EsteMes' => true,
    ])->assertExactJson(['ok' => true]);
    ($this->api)('despesa', ['valor' => 1])->assertStatus(422)->assertJson(['erro' => 'descrição obrigatória']);

    $d = ($this->api)('listarDespesas')->assertJsonPath('total', 1)->json('despesas.0');
    expect($d)->toMatchArray(['descricao' => 'Aluguel sala', 'mesCompetencia' => '2027-02', 'valor' => 3500, 'parcelas' => 3, 'parcela1EsteMes' => true, 'despesaFixaId' => null, 'pendenteConfirmacao' => false]);

    ($this->api)('atualizarDespesa', ['linha' => $d['linha'], 'valor' => '3600', 'mesCompetencia' => 'xx', 'observacao' => ''])->assertJson(['ok' => true]);
    ($this->api)('listarDespesas')->assertJsonPath('despesas.0.valor', 3600)->assertJsonPath('despesas.0.mesCompetencia', '');
    ($this->api)('removerDespesa', ['linha' => $d['linha']])->assertExactJson(['ok' => true, 'linha' => $d['linha']]);
    ($this->api)('listarDespesas')->assertJsonPath('total', 0);
});

it('despesas fixas: vencimentos de cada recorrência, como no legado', function () {
    $fixa = fn (string $rec, ?int $dia, string $criada = '2026-06-10') => tap(new DespesaFixa(['nome' => 'X', 'recorrencia' => $rec, 'dia_vencimento' => $dia]), fn ($f) => $f->created_at = Carbon::parse($criada.' 12:00'));
    [$ini, $fim] = [Carbon::parse('2027-01-14'), Carbon::parse('2027-03-15')];

    expect(Saidas::vencimentos($fixa('mensal', 31), $ini, $fim))->toBe(['2027-01-31', '2027-02-28'])
        ->and(Saidas::vencimentos($fixa('mensal', 15), $ini, $fim))->toBe(['2027-01-15', '2027-02-15', '2027-03-15'])
        ->and(Saidas::vencimentos($fixa('semanal', 1), Carbon::parse('2027-03-01'), Carbon::parse('2027-03-15')))->toBe(['2027-03-01', '2027-03-08', '2027-03-15'])
        ->and(Saidas::vencimentos($fixa('semestral', null, '2026-08-20'), $ini, $fim))->toBe(['2027-02-20'])
        ->and(Saidas::vencimentos($fixa('anual', 5, '2025-02-01'), $ini, $fim))->toBe(['2027-02-05']);
});

it('gerar pendentes das fixas sem duplicar; descartar não deixa voltar; valor novo vale para as pendentes', function () {
    $this->travelTo(Carbon::parse('2027-03-20 12:00', config('app.display_timezone')));
    ($this->as)($this->a, $this->owner); // a sessão anterior expira com a viagem no tempo
    $id = ($this->api)('cadastrarDespesaFixa', ['nome' => 'Internet', 'valor' => 150, 'categoria' => 'Tecnologia, sistemas e conectividade', 'recorrencia' => 'mensal', 'diaVencimento' => 10])->json('id');
    ($this->api)('cadastrarDespesaFixa', ['nome' => 'Pausada', 'valor' => 99, 'diaVencimento' => 5, 'ativo' => false]);
    ($this->api)('cadastrarDespesaFixa', ['nome' => 'Y', 'recorrencia' => 'diaria'])->assertStatus(422)->assertJson(['erro' => 'recorrência inválida']);

    ($this->api)('gerarPendentesDespesasFixas')->assertExactJson(['criadas' => 2]);
    ($this->api)('gerarPendentesDespesasFixas')->assertExactJson(['criadas' => 0]);
    $lista = collect(($this->api)('listarDespesas')->json('despesas'));
    expect($lista->pluck('data')->all())->toBe(['2027-03-10', '2027-02-10'])
        ->and($lista->first())->toMatchArray(['descricao' => 'Internet', 'valor' => 150, 'pendenteConfirmacao' => true, 'despesaFixaId' => $id, 'mesCompetencia' => '2027-03']);

    // Descartar a pendente: some da lista e não volta.
    ($this->api)('removerDespesa', ['linha' => $lista->last()['linha']])->assertJson(['softDelete' => true]);
    ($this->api)('gerarPendentesDespesasFixas')->assertExactJson(['criadas' => 0]);
    ($this->api)('listarDespesas')->assertJsonPath('total', 1);

    ($this->api)('atualizarDespesaFixa', ['id' => $id, 'valor' => 180])->assertExactJson(['ok' => true, 'pendentesAtualizadas' => 1]);
    ($this->api)('listarDespesas')->assertJsonPath('despesas.0.valor', 180);
    ($this->api)('listarDespesasFixas', ['somenteAtivas' => true])->assertJsonCount(1, 'despesasFixas')->assertJsonPath('despesasFixas.0.valor', 180);

    // Apagar a fixa solta o vínculo e não apaga nenhuma saída.
    ($this->api)('removerDespesaFixa', ['id' => $id])->assertExactJson(['ok' => true, 'saidasDesvinculadas' => 2]);
    expect(($this->in)($this->a, fn () => [Saida::query()->count(), Saida::query()->whereNotNull('despesa_fixa_id')->count()]))->toBe([2, 0]);
});

it('antecipação: entra o bruto e sai a taxa', function () {
    ($this->api)('antecipacao', ['valor' => 5000, 'custo' => 120, 'data' => '2027-01-10', 'observacao' => 'lote jan'])
        ->assertExactJson(['ok' => true, 'codigoRC' => 'RC0001', 'valorLiquido' => 4880]);
    ($this->api)('antecipacao', ['valor' => 0])->assertStatus(422);

    ($this->in)($this->a, function () {
        expect(Entrada::query()->sole()->only(['paciente', 'tipo_entrada', 'status_pagamento']))->toBe(['paciente' => 'Antecipação de recebíveis', 'tipo_entrada' => 'antecipacao', 'status_pagamento' => 'confirmado'])
            ->and(Saida::query()->sole()->only(['descricao', 'subcategoria', 'observacao']))->toBe(['descricao' => 'Taxa de antecipação de recebíveis', 'subcategoria' => 'Taxas de antecipação', 'observacao' => 'Taxa de antecipação de recebíveis - lote jan']);
    });
});

it('beneficiários: cadastro sem repetir, padrão de categoria, editar e remover', function () {
    $id = ($this->api)('cadastrarBeneficiario', ['nome' => 'Imobiliária Centro', 'categoriaPadrao' => 'Estrutura e ocupação', 'subcategoriaPadrao' => 'Aluguel'])->json('id');
    ($this->api)('cadastrarBeneficiario', ['nome' => 'imobiliária centro'])->assertJson(['id' => $id, 'existente' => true]);
    ($this->api)('cadastrarBeneficiario', ['nome' => 'Vários', 'semPadrao' => true, 'categoriaPadrao' => 'Ignorada'])->assertJson(['categoriaPadrao' => '', 'semPadrao' => true]);
    ($this->api)('atualizarBeneficiario', ['id' => $id, 'subcategoriaPadrao' => 'Condomínio'])->assertExactJson(['ok' => true]);
    ($this->api)('listarBeneficiarios')->assertJsonPath('beneficiarios.0.subcategoriaPadrao', 'Condomínio')->assertJsonCount(2, 'beneficiarios');
    ($this->api)('removerBeneficiario', ['id' => $id])->assertExactJson(['ok' => true]);
    ($this->api)('removerBeneficiario', ['id' => $id])->assertStatus(422);
});

it('saídas dos sócios só para quem tem a permissão própria', function () {
    ($this->api)('despesa', ['descricao' => 'Distribuição', 'categoria' => 'Sócios e distribuição de lucros', 'valor' => 10000]);
    ($this->api)('despesa', ['descricao' => 'Luz', 'categoria' => 'Estrutura e ocupação', 'valor' => 300]);
    $socios = ($this->api)('listarDespesas')->assertJsonPath('total', 2)->json('despesas.1.linha');

    $fin = $this->member($this->a, 'finance');
    ($this->as)($this->a, $fin);
    ($this->api)('listarDespesas')->assertJsonPath('total', 1)->assertJsonPath('despesas.0.descricao', 'Luz');
    ($this->api)('removerDespesa', ['linha' => $socios])->assertStatus(422);
    ($this->api)('despesa', ['descricao' => 'X', 'categoria' => 'Sócios e distribuição de lucros', 'valor' => 1])->assertForbidden();
    $html = (string) $this->get($this->url($this->a, '/operacao/form-historico-saidas'))->assertOk()->getContent();
    expect($html)->toContain('"categoriasOcultas":["Sócios e distribuição de lucros"]');
});

it('isolamento e permissões: Saídas é do Financeiro; a Recepção não vê', function () {
    ($this->api)('despesa', ['descricao' => 'Luz', 'valor' => 300]);

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarDespesas', [], $this->b)->assertExactJson(['despesas' => [], 'total' => 0]);

    ($this->as)($this->a, $this->member($this->a, 'reception'));
    $this->get($this->url($this->a, '/operacao/form-saidas'))->assertForbidden();
    ($this->api)('listarDespesas')->assertForbidden();
    ($this->api)('listarBeneficiarios')->assertForbidden();
});
