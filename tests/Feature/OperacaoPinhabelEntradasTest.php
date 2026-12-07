<?php

use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\ParcelaCartao;

// PB07 (ADR 0015): Entradas e Histórico de entradas da Operação da Pinhabel.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->entrada = fn (array $extra = []): array => $extra + [
        'paciente' => 'maria de exemplo', 'data' => '2026-12-04', 'valor' => 500,
        'forma_pagamento' => 'Pix', 'parcelas' => 1, 'tipo_lancamento' => '', 'origem' => '', 'id_cirurgia' => '',
        'nota_fiscal' => 'Não',
    ];
});

it('lança uma entrada por forma, com a NF só na primeira, tipo inferido e parcelas do cartão', function () {
    $this->login($this->a, $this->owner);

    $r = ($this->api)('recebimento', ($this->entrada)([
        'valor' => 1500, 'tipo_lancamento' => 'Valor cirurgia', 'origem' => 'Conta da clínica',
        'nota_fiscal' => 'Sim', 'status_nf' => 'Emitida', 'valor_nf' => 1500,
        'pagamentos' => [['forma' => 'Pix', 'valor' => 600], ['forma' => 'Crédito', 'valor' => 900, 'parcelas' => 3]],
    ]))->assertOk()->assertJson(['ok' => true, 'split' => true, 'entradas' => 2]);
    expect($r->json('resultados.1.parcelas_cartao'))->toBe(['geradas' => 3]);

    $entradas = Entrada::query()->orderBy('id')->get();
    expect($entradas->map->only(['paciente', 'forma_pagamento', 'parcelas', 'valor', 'tipo', 'tipo_lancamento', 'origem', 'nf_solicitada', 'status_nf'])->all())->toBe([
        ['paciente' => 'Maria De Exemplo', 'forma_pagamento' => 'Pix', 'parcelas' => 1, 'valor' => '600.00', 'tipo' => 'Cirurgia', 'tipo_lancamento' => 'Valor cirurgia', 'origem' => 'Conta da clínica', 'nf_solicitada' => 'Sim', 'status_nf' => 'Emitida'],
        ['paciente' => 'Maria De Exemplo', 'forma_pagamento' => 'Crédito', 'parcelas' => 3, 'valor' => '900.00', 'tipo' => 'Cirurgia', 'tipo_lancamento' => 'Valor cirurgia', 'origem' => 'Conta da clínica', 'nf_solicitada' => null, 'status_nf' => null],
    ]);
    expect(ParcelaCartao::query()->where('chave', $entradas[1]->chave)->pluck('valor_parcela')->all())->toBe(['300.00', '300.00', '300.00']);

    // Sem tipo de lançamento, o tipo vem do código vinculado.
    ($this->api)('recebimento', ($this->entrada)(['id_cirurgia' => 'CS0007']))->assertOk()->assertJsonStructure(['chave', 'linha']);
    expect(Entrada::query()->latest('id')->first()->only(['tipo', 'id_referencia']))->toBe(['tipo' => 'Consulta', 'id_referencia' => 'CS0007']);

    ($this->api)('recebimento', ($this->entrada)(['valor' => '']))->assertStatus(422)->assertJson(['erro' => 'campos obrigatórios faltando: valor']);
});

it('mostra o que a paciente ainda deve de cirurgia e consulta', function () {
    ($this->in)($this->a, function () {
        FechamentoCirurgia::query()->create(['codigo' => 'C0001', 'paciente' => 'Maria De Exemplo', 'valor' => 10000, 'data_cirurgia' => '2027-01-20', 'status' => 'Ativa']);
        FechamentoCirurgia::query()->create(['codigo' => 'C0002', 'paciente' => 'Maria De Exemplo', 'valor' => 5000, 'data_cirurgia' => 'a combinar', 'status' => 'Cancelada']);
        FechamentoCirurgia::query()->create(['codigo' => 'C0003', 'paciente' => 'Outra Pessoa', 'valor' => 5000, 'status' => 'Ativa']);
        Consulta::query()->create(['codigo' => 'CS0001', 'paciente' => 'Maria De Exemplo', 'medico' => 'Dr. Exemplo', 'data_consulta' => '2026-12-10', 'tipo_consulta' => 'Primeira', 'valor_consulta' => 400, 'status' => 'Agendado']);
        Consulta::query()->create(['codigo' => 'CS0002', 'paciente' => 'Maria De Exemplo', 'medico' => 'Dr. Exemplo', 'valor_consulta' => 0, 'status' => 'Agendado']);
    });
    $this->login($this->a, $this->owner);

    ($this->api)('recebimento', ($this->entrada)(['valor' => 3000, 'id_cirurgia' => 'C0001']))->assertOk();
    $cancelada = ($this->api)('recebimento', ($this->entrada)(['valor' => 2000, 'id_cirurgia' => 'C0001']))->json('chave');
    ($this->api)('cancelarEntrada', ['chave' => $cancelada])->assertExactJson(['ok' => true, 'linha' => $cancelada]);
    ($this->api)('recebimento', ($this->entrada)(['valor' => 150, 'id_cirurgia' => 'CS0001']))->assertOk();

    ($this->api)('cirurgiasEmAbertoPaciente', ['paciente' => 'MARIA DE EXEMPLO'])->assertExactJson(['ok' => true, 'cirurgias' => [
        ['id_cirurgia' => 'C0001', 'valor' => 10000, 'data' => '20/01/2027', 'status' => 'Ativa', 'total_pago' => 3000, 'saldo' => 7000],
    ]]);
    ($this->api)('consultasEmAbertoPaciente', ['paciente' => 'Maria De Exemplo'])->assertExactJson(['ok' => true, 'consultas' => [
        ['id_consulta' => 'CS0001', 'valor' => 400, 'data' => '2026-12-10', 'tipo' => 'Primeira', 'total_pago' => 150, 'saldo' => 250],
    ]]);

    // Quitada sai da lista.
    ($this->api)('recebimento', ($this->entrada)(['valor' => 250, 'id_cirurgia' => 'CS0001']))->assertOk();
    ($this->api)('consultasEmAbertoPaciente', ['paciente' => 'Maria De Exemplo'])->assertExactJson(['ok' => true, 'consultas' => []]);
    ($this->api)('cirurgiasEmAbertoPaciente', ['paciente' => 'Maria'])->assertExactJson(['ok' => true, 'cirurgias' => []]);
});

it('lista, filtra, edita só o que veio, troca a NF e cancela', function () {
    $this->login($this->a, $this->owner);
    $chave = ($this->api)('recebimento', ($this->entrada)(['tipo_lancamento' => 'Reserva consulta']))->json('chave');
    ($this->api)('recebimento', ($this->entrada)(['paciente' => 'Joana Exemplo', 'data' => '2026-11-02', 'tipo_lancamento' => 'Produto']))->assertOk();

    $itens = ($this->api)('listarEntradas', ['tipo' => '', 'paciente' => ''])->assertOk()->json('itens');
    expect(array_column($itens, 'paciente'))->toBe(['Maria De Exemplo', 'Joana Exemplo'])
        ->and($itens[0])->toMatchArray(['chave' => $chave, 'data' => '2026-12-04', 'valor' => 500, 'tipo' => 'Consulta', 'status' => 'Ativa', 'nota_fiscal' => 'Não', 'status_nf' => '']);
    expect(($this->api)('listarEntradas', ['tipo' => 'Produto'])->json('itens'))->toHaveCount(1);
    expect(($this->api)('listarEntradas', ['paciente' => 'joana'])->json('itens.0.paciente'))->toBe('Joana Exemplo');

    ($this->api)('atualizarEntrada', ['chave' => $chave, 'nota_fiscal' => 'Sim', 'status_nf' => 'Enviada'])
        ->assertExactJson(['ok' => true, 'linha' => $chave, 'atualizou' => ['nota_fiscal', 'status_nf', 'data_envio_nf', 'valor_nf']]);
    ($this->api)('atualizarEntrada', ['chave' => $chave, 'valor' => '450,50', 'forma_pagamento' => 'Dinheiro', 'origem' => ''])
        ->assertJson(['atualizou' => ['forma_pagamento', 'valor', 'origem']]);
    expect(Entrada::query()->where('chave', $chave)->sole()->only(['valor', 'forma_pagamento', 'status_nf', 'tipo_lancamento', 'paciente']))
        ->toBe(['valor' => '450.50', 'forma_pagamento' => 'Dinheiro', 'status_nf' => 'Enviada', 'tipo_lancamento' => 'Reserva consulta', 'paciente' => 'Maria De Exemplo']);

    ($this->api)('cancelarEntrada', ['chave' => $chave])->assertOk();
    expect(($this->api)('listarEntradas')->json('itens.0.status'))->toBe('Cancelada');
    ($this->api)('atualizarEntrada', ['chave' => 'K-NAOEXISTE'])->assertStatus(422)->assertJson(['erro' => 'Entrada não encontrada: K-NAOEXISTE']);
});

it('audita tipo e vínculo das entradas ativas sem mudar nada', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('recebimento', ($this->entrada)(['paciente' => 'Bia Exemplo', 'tipo' => 'Consulta', 'id_cirurgia' => 'C0009']))->assertOk();
    ($this->api)('recebimento', ($this->entrada)(['paciente' => 'Ana Exemplo', 'tipo_lancamento' => 'Valor cirurgia']))->assertOk();
    ($this->api)('recebimento', ($this->entrada)(['tipo_lancamento' => 'Reserva consulta', 'id_cirurgia' => 'CS0001']))->assertOk();
    $cancelada = ($this->api)('recebimento', ($this->entrada)(['tipo_lancamento' => 'Valor cirurgia']))->json('chave');
    ($this->api)('cancelarEntrada', ['chave' => $cancelada]);

    $r = ($this->api)('auditarInconsistencias')->assertOk()->json();
    expect($r['inconsistentes'])->toHaveCount(1)
        ->and($r['inconsistentes'][0])->toMatchArray(['paciente' => 'Bia Exemplo', 'tipo' => 'Consulta', 'id_referencia' => 'C0009', 'esperado' => 'CS####'])
        ->and(array_column($r['sem_vinculo'], 'paciente'))->toBe(['Ana Exemplo']);
    expect(Entrada::query()->count())->toBe(4);
});

it('recepção não usa; o histórico pede o relógio; as telas abrem; cada clínica vê o seu', function () {
    $this->login($this->a, $this->member($this->a, 'reception'));
    foreach (['recebimento', 'cirurgiasEmAbertoPaciente', 'listarEntradas', 'atualizarEntrada', 'cancelarEntrada', 'auditarInconsistencias'] as $acao) {
        ($this->api)($acao, [])->assertForbidden();
    }

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->owner);
    ($this->api)('recebimento', ($this->entrada)())->assertOk();
    $this->get($this->url($this->a, '/operacao/pinhabel/form-entradas.html'))->assertOk()->assertDontSee('card PB07');
    $this->get($this->url($this->a, '/operacao/pinhabel/form-listar-entradas.html'))->assertOk()->assertDontSee('card PB07');

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarEntradas', [], $this->b)->assertExactJson(['ok' => true, 'itens' => []]);
});
