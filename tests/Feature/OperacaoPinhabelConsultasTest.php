<?php

use App\Modules\Operacao\Pinhabel\Legado\Acoes\Consultas;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\Paciente;

// PB03 (ADR 0015): Nova consulta da Operação da Pinhabel.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->consulta = fn (array $extra = []): array => $extra + [
        'paciente' => 'Maria de Exemplo',
        'data_agendamento' => '2026-12-04',
        'data_consulta' => '2026-12-10',
        'consultora' => 'Consultora Exemplo',
        'medico' => '',
        'tipo_atendimento' => 'Particular',
        'tipo_consulta' => 'Primeira consulta',
        'valor_consulta' => 700,
        'local' => '',
        'reserva' => 'Reserva em aberto',
        'valor_reserva_pago' => 0,
        'pagamentos_reserva' => [],
        'nota_fiscal' => 'Não',
        'status_nf' => '',
        'valor_nf' => '',
        'data_envio_nf' => '',
    ];
});

it('agenda a consulta com código CS, médico padrão e sem entrada quando a reserva está em aberto', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'maria de exemplo', 'telefone' => '11900000001'])->assertOk();

    ($this->api)('novaConsulta', ($this->consulta)())->assertOk()->assertJson(['ok' => true, 'id_consulta' => 'CS0001', 'operador' => $this->owner->name])
        ->assertJsonMissing(['reserva_entrada_gravada' => true]);
    ($this->api)('novaConsulta', ($this->consulta)(['data_agendamento' => '']))->assertOk()->assertJson(['id_consulta' => 'CS0002']);

    $c = Consulta::query()->where('codigo', 'CS0001')->firstOrFail();
    // Grafia de produção (nomeOrNull): cada palavra com maiúscula, ligada ao cadastro pelo nome.
    expect($c->paciente)->toBe('Maria De Exemplo')
        ->and($c->paciente_id)->toBe(Paciente::query()->value('id'))
        ->and($c->medico)->toBe('Pinhabel')
        ->and($c->data_consulta?->toDateString())->toBe('2026-12-10')
        ->and((float) $c->valor_consulta)->toBe(700.0)
        ->and($c->nf_solicitada)->toBe('Não')
        ->and($c->status)->toBe('Ativa')
        ->and(Consulta::query()->where('codigo', 'CS0002')->firstOrFail()->data_agendamento?->toDateString())->toBe(now('America/Sao_Paulo')->toDateString())
        ->and(Entrada::query()->count())->toBe(0);
});

it('recusa sem os campos obrigatórios e com data inválida, com a mensagem do legado', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('novaConsulta', ['paciente' => 'Maria', 'data_consulta' => ''])->assertStatus(422)
        ->assertJson(['erro' => 'campos obrigatórios faltando: data_consulta, consultora, tipo_atendimento']);
    ($this->api)('novaConsulta', ($this->consulta)(['data_consulta' => '31/02/2026']))->assertStatus(422)->assertJson(['erro' => 'data inválida: 31/02/2026']);
    expect(Consulta::query()->count())->toBe(0);
});

it('reserva paga lança uma entrada por forma de pagamento na data do agendamento', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Maria de Exemplo', 'telefone' => '11900000001'])->assertOk();

    ($this->api)('novaConsulta', ($this->consulta)([
        'reserva' => 'Reserva paga',
        'valor_reserva_pago' => 200,
        'pagamentos_reserva' => [['forma' => 'Pix PJ', 'valor' => 120, 'parcelas' => 1], ['forma' => 'Crédito', 'valor' => '80,00', 'parcelas' => 2], ['forma' => '', 'valor' => 10]],
        'tipo_lancamento_reserva' => 'Reserva consulta',
        'origem' => 'Mãe da paciente',
    ]))->assertOk()->assertJson(['id_consulta' => 'CS0001', 'reserva_entrada_gravada' => true, 'reserva_entradas_gravadas' => 2]);

    $entradas = Entrada::query()->orderBy('id')->get();
    expect($entradas)->toHaveCount(2)
        ->and($entradas->pluck('forma_pagamento')->all())->toBe(['Pix PJ', 'Crédito'])
        ->and($entradas->map(fn (Entrada $e): float => (float) $e->valor)->all())->toBe([120.0, 80.0])
        ->and($entradas[1]->parcelas)->toBe(2)
        ->and($entradas[0]->chave)->toMatch('/^K-[A-HJ-NP-Z2-9]{8}$/')
        ->and($entradas[0]->chave)->not->toBe($entradas[1]->chave)
        ->and($entradas[0]->only(['id_paciente', 'id_referencia', 'paciente', 'origem', 'tipo', 'tipo_lancamento', 'status']))->toBe([
            'id_paciente' => 'P0001', 'id_referencia' => 'CS0001', 'paciente' => 'Maria De Exemplo', 'origem' => 'Mãe da paciente',
            'tipo' => 'Consulta', 'tipo_lancamento' => 'Reserva consulta', 'status' => 'Ativa',
        ])
        ->and($entradas[0]->data?->toDateString())->toBe('2026-12-04');
});

it('pagamento total vira "Total consulta" e aceita a forma única', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('novaConsulta', ($this->consulta)([
        'paciente' => 'Sem Cadastro',
        'reserva' => 'Pagamento total',
        'valor_reserva_pago' => 650,
        'forma_pagamento_reserva' => 'Dinheiro',
    ]))->assertOk()->assertJson(['reserva_entradas_gravadas' => 1]);

    $e = Entrada::query()->sole();
    expect($e->tipo_lancamento)->toBe('Total consulta')
        ->and((float) $e->valor)->toBe(650.0)
        ->and($e->id_paciente)->toBeNull()
        ->and(Consulta::query()->sole()->paciente_id)->toBeNull();

    // Reserva paga sem valor não lança nada.
    ($this->api)('novaConsulta', ($this->consulta)(['reserva' => 'Reserva paga', 'valor_reserva_pago' => 0, 'forma_pagamento_reserva' => 'Pix PJ']))->assertOk();
    expect(Entrada::query()->count())->toBe(1);
});

it('grava a nota fiscal em cascata como o legado', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('novaConsulta', ($this->consulta)(['nota_fiscal' => 'Sim', 'status_nf' => 'Enviada', 'valor_nf' => 700, 'data_envio_nf' => '2026-12-05']))->assertOk();
    ($this->api)('novaConsulta', ($this->consulta)(['nota_fiscal' => 'Sim', 'status_nf' => 'Xpto', 'valor_nf' => '', 'data_envio_nf' => '2026-12-05']))->assertOk();
    ($this->api)('novaConsulta', ($this->consulta)(['nota_fiscal' => '']))->assertOk();

    [$enviada, $pendente, $vazia] = Consulta::query()->orderBy('id')->get()->all();
    expect([$enviada->nf_solicitada, $enviada->status_nf, (float) $enviada->valor_nf, $enviada->data_envio_nf?->toDateString()])->toBe(['Sim', 'Enviada', 700.0, '2026-12-05'])
        ->and([$pendente->status_nf, $pendente->valor_nf, $pendente->data_envio_nf])->toBe(['Pendente', null, null])
        ->and([$vazia->nf_solicitada, $vazia->status_nf])->toBe([null, null]);
});

it('lista as consultas da paciente sem as canceladas, para o aviso de repetida', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('novaConsulta', ($this->consulta)())->assertOk();
    ($this->api)('novaConsulta', ($this->consulta)(['data_consulta' => '2026-12-20']))->assertOk();
    ($this->api)('novaConsulta', ($this->consulta)(['paciente' => 'Outra Pessoa']))->assertOk();
    Consulta::query()->where('codigo', 'CS0002')->update(['status' => 'Cancelada']);

    ($this->api)('buscarConsultasPaciente', ['paciente' => 'maria de exemplo'])->assertOk()->assertExactJson(['ok' => true, 'itens' => [[
        'id_consulta' => 'CS0001', 'data' => '2026-12-10', 'data_agendamento' => '2026-12-04',
        'tipo_consulta' => 'Primeira consulta', 'consultora' => 'Consultora Exemplo', 'valor_consulta' => 700,
    ]]]);
    ($this->api)('buscarConsultasPaciente', ['paciente' => ''])->assertExactJson(['ok' => true, 'itens' => []]);
});

it('a recepção agenda; quem não tem a tela recebe 403; cada clínica vê só as suas', function () {
    $this->login($this->a, $this->member($this->a, 'reception'));
    ($this->api)('novaConsulta', ($this->consulta)())->assertOk()->assertJson(['id_consulta' => 'CS0001']);
    $this->get($this->url($this->a, '/operacao/pinhabel/form-nova-consulta.html'))->assertOk()
        ->assertSee('Agendar consulta')->assertDontSee('card PB03')->assertDontSee('data/catalogo.js');

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'doctor'));
    ($this->api)('novaConsulta', ($this->consulta)())->assertForbidden();
    ($this->api)('buscarConsultasPaciente', ['paciente' => 'Maria de Exemplo'])->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('buscarConsultasPaciente', ['paciente' => 'Maria de Exemplo'], $this->b)->assertExactJson(['ok' => true, 'itens' => []]);
    ($this->api)('novaConsulta', ($this->consulta)(), $this->b)->assertOk()->assertJson(['id_consulta' => 'CS0001']);
});

it('padroniza o nome como o nomeOrNull do legado', function () {
    expect(Consultas::nomeLegado('  ANA-MARIA  de souza '))->toBe('Ana-Maria De Souza')
        ->and(Consultas::nomeLegado('élida'))->toBe('Élida');
});
