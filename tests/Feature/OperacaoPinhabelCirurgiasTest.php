<?php

use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\Catalogo;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\ParcelaCartao;

// PB04 (ADR 0015): Agendar e Fechar cirurgia da Operação da Pinhabel.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->agenda = fn (array $extra = []): array => $extra + [
        'paciente' => 'Maria de Exemplo',
        'data' => '2027-01-15',
        'horario' => '07:00',
        'hospital' => 'Hospital Exemplo',
        'convenio' => '',
        'procedimento' => 'Procedimento Exemplo',
        'telefone' => '(11) 90000-0001',
        'medico' => 'Pinhabel',
        'descricao' => '',
        'observacoes' => 'Jejum de 8h',
        'status' => '',
        'atualizar_telefone_cadastro' => true,
        'emails_calendario' => [],
    ];
    $this->fechamento = fn (array $extra = []): array => $extra + [
        'paciente' => 'Maria de Exemplo',
        'consultora' => 'Consultora Exemplo',
        'valor' => '15000',
        'valor_reserva' => 0,
        'pagamentos_reserva' => [],
        'origem' => '',
        'data_fechamento' => '2026-12-04',
        'data_cirurgia' => '',
        'status' => 'Fechada',
        'nota_fiscal' => 'Não',
        'status_nf' => '',
        'valor_nf' => '',
        'data_envio_nf' => '',
    ];
});

it('agenda a cirurgia com código CG e valores padrão, e leva a data ao fechamento ativo', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Maria de Exemplo', 'telefone' => '11900000001'])->assertOk();
    ($this->api)('fecharCirurgia', ($this->fechamento)(['data_cirurgia' => 'a combinar']))->assertOk()->assertJson(['id_cirurgia' => 'C0001', 'id_paciente' => 'P0001']);
    expect(FechamentoCirurgia::query()->sole()->data_cirurgia)->toBe('a combinar');

    ($this->api)('agendarCirurgia', ($this->agenda)())->assertOk()
        ->assertExactJson(['ok' => true, 'id_agendamento' => 'CG0001', 'fechamento_sincronizado' => true]);
    ($this->api)('agendarCirurgia', ($this->agenda)(['paciente' => 'Sem Cadastro', 'emails_calendario' => ['agenda@exemplo.test']]))->assertOk()
        ->assertJson(['id_agendamento' => 'CG0002', 'calendar' => ['ok' => false, 'motivo' => 'Google Agenda ainda não ligado no sistema']])
        ->assertJsonMissing(['fechamento_sincronizado' => true]);

    $ag = AgendaCirurgica::query()->where('codigo', 'CG0001')->firstOrFail();
    expect($ag->paciente)->toBe('Maria De Exemplo')
        ->and($ag->data?->toDateString())->toBe('2027-01-15')
        ->and($ag->getAttribute('convenio'))->toBe('PARTICULAR')
        ->and($ag->status)->toBe('Ativa')
        ->and(FechamentoCirurgia::query()->sole()->data_cirurgia)->toBe('2027-01-15');

    ($this->api)('agendarCirurgia', ['paciente' => 'Maria', 'data' => '2027-01-15'])->assertStatus(422)
        ->assertJson(['erro' => 'campos obrigatórios faltando: hospital, procedimento']);
});

it('fecha a cirurgia com reserva: uma entrada por forma e as parcelas do crédito', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Maria de Exemplo', 'telefone' => '11900000001'])->assertOk();

    ($this->api)('fecharCirurgia', ($this->fechamento)([
        'valor_reserva' => 1000,
        'pagamentos_reserva' => [['forma' => 'Pix PJ', 'valor' => 400, 'parcelas' => 1], ['forma' => 'Crédito', 'valor' => 600, 'parcelas' => 3]],
        'origem' => 'Própria paciente',
        'data_fechamento' => '2027-01-31',
        'data_cirurgia' => '2027-03-10',
        'nota_fiscal' => 'Sim', 'status_nf' => 'Emitida', 'valor_nf' => 15000,
    ]))->assertOk()->assertExactJson(['ok' => true, 'id_cirurgia' => 'C0001', 'id_paciente' => 'P0001', 'reserva_entradas_gravadas' => 2, 'reserva_parcelas_geradas' => 3]);

    $f = FechamentoCirurgia::query()->sole();
    expect([$f->paciente, $f->status, (float) $f->valor, (float) $f->valor_reserva, $f->data_cirurgia, $f->getAttribute('status_nf')])
        ->toBe(['Maria De Exemplo', 'Fechada', 15000.0, 1000.0, '2027-03-10', 'Emitida']);

    $entradas = Entrada::query()->orderBy('id')->get();
    expect($entradas->pluck('tipo_lancamento')->unique()->all())->toBe(['Reserva cirurgia'])
        ->and($entradas->pluck('tipo')->unique()->all())->toBe(['Cirurgia'])
        ->and($entradas->pluck('id_referencia')->unique()->all())->toBe(['C0001'])
        ->and($entradas[0]->data?->toDateString())->toBe('2027-01-31');

    // 600 em 3x: 200 cada, a partir do mês seguinte; 31/01 + 1 mês cai em 03/03 (Date do JavaScript).
    $parcelas = ParcelaCartao::query()->orderBy('id')->get();
    expect($parcelas->map(fn (ParcelaCartao $p): string => $p->data->toDateString())->all())->toBe(['2027-03-03', '2027-03-31', '2027-05-01'])
        ->and($parcelas->map(fn (ParcelaCartao $p): float => (float) $p->valor_parcela)->all())->toBe([200.0, 200.0, 200.0])
        ->and($parcelas->pluck('chave')->unique()->all())->toBe([$entradas[1]->chave])
        ->and($parcelas[0]->getAttribute('id_cirurgia'))->toBe('C0001')
        ->and($parcelas[0]->parcelas)->toBe(3);
});

it('a última parcela leva os centavos que sobram e a reserva sem forma é recusada', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('fecharCirurgia', ($this->fechamento)(['valor_reserva' => 100, 'forma_pagamento_reserva' => '', 'pagamentos_reserva' => []]))
        ->assertStatus(422)->assertJson(['erro' => 'forma de pagamento da reserva é obrigatória quando valor_reserva > 0']);
    ($this->api)('fecharCirurgia', ['paciente' => 'Maria'])->assertStatus(422)
        ->assertJson(['erro' => 'campos obrigatórios faltando: consultora, data_fechamento, valor']);
    expect(FechamentoCirurgia::query()->count())->toBe(0);

    ($this->api)('fecharCirurgia', ($this->fechamento)(['valor_reserva' => 100, 'pagamentos_reserva' => [['forma' => 'Cartão de crédito', 'valor' => 100, 'parcelas' => 3]]]))
        ->assertOk()->assertJson(['id_paciente' => '', 'reserva_parcelas_geradas' => 3]);
    expect(ParcelaCartao::query()->orderBy('id')->get()->map(fn (ParcelaCartao $p): float => (float) $p->valor_parcela)->all())->toBe([33.33, 33.33, 33.34])
        ->and(Entrada::query()->sole()->id_paciente)->toBeNull();

    // Pix e crédito à vista não geram parcelas.
    ($this->api)('fecharCirurgia', ($this->fechamento)(['valor_reserva' => 50, 'pagamentos_reserva' => [['forma' => 'Crédito', 'valor' => 50, 'parcelas' => 1]]]))
        ->assertOk()->assertJson(['reserva_parcelas_geradas' => 0]);
});

it('as buscas de apoio: cirurgia fechada, fechamentos ativos, telefone e consultora', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Maria de Exemplo', 'telefone' => '(11) 90000-0001'])->assertOk();
    ($this->api)('buscarCirurgiaDoPaciente', ['paciente' => 'Maria de Exemplo'])->assertExactJson(['ok' => true, 'encontrada' => false]);

    ($this->api)('fecharCirurgia', ($this->fechamento)(['data_fechamento' => '2026-11-01', 'consultora' => 'Antiga']))->assertOk();
    ($this->api)('fecharCirurgia', ($this->fechamento)(['data_fechamento' => '2026-12-01', 'consultora' => 'Recente', 'data_cirurgia' => '2027-02-01']))->assertOk();
    ($this->api)('fecharCirurgia', ($this->fechamento)(['data_fechamento' => '2026-12-20', 'consultora' => 'Cancelada']))->assertOk();
    FechamentoCirurgia::query()->where('codigo', 'C0003')->update(['status' => 'Cancelada']);

    ($this->api)('buscarCirurgiaDoPaciente', ['paciente' => 'MARIA DE EXEMPLO'])->assertExactJson([
        'ok' => true, 'encontrada' => true, 'consultora' => 'Recente', 'id_cirurgia' => 'C0002', 'data_cirurgia' => '2027-02-01', 'valor' => 15000, 'total' => 2,
    ]);
    ($this->api)('buscarCirurgiasPaciente', ['paciente' => 'maria de exemplo'])->assertOk()->assertJsonCount(2, 'itens')
        ->assertJsonPath('itens.0', ['id_cirurgia' => 'C0001', 'data_fechamento' => '2026-11-01', 'data_cirurgia' => '', 'consultora' => 'Antiga', 'valor' => 15000]);
    ($this->api)('buscarTelefonePaciente', ['paciente' => 'maria de exemplo'])->assertExactJson(['ok' => true, 'telefone' => '(11) 90000-0001']);
    ($this->api)('buscarTelefonePaciente', ['paciente' => 'Ninguém'])->assertExactJson(['ok' => true, 'telefone' => '']);

    ($this->api)('novaConsulta', ['paciente' => 'Maria de Exemplo', 'data_consulta' => '2026-10-01', 'consultora' => 'Da Consulta Antiga', 'tipo_atendimento' => 'Particular'])->assertOk();
    ($this->api)('novaConsulta', ['paciente' => 'Maria de Exemplo', 'data_consulta' => '2026-11-15', 'consultora' => 'Da Consulta Recente', 'tipo_atendimento' => 'Particular'])->assertOk();
    ($this->api)('buscarConsultoraDoPaciente', ['paciente' => 'maria de exemplo'])->assertExactJson(['ok' => true, 'consultora' => 'Da Consulta Recente']);
    ($this->api)('buscarConsultoraDoPaciente', ['paciente' => ''])->assertExactJson(['ok' => true, 'consultora' => '']);
});

it('a recepção não agenda nem fecha; procedimento novo só com a Agenda Cirúrgica; cada clínica vê as suas', function () {
    $this->login($this->a, $this->member($this->a, 'reception'));
    foreach (['agendarCirurgia', 'fecharCirurgia', 'buscarCirurgiaDoPaciente', 'buscarCirurgiasPaciente', 'buscarTelefonePaciente', 'buscarConsultoraDoPaciente'] as $acao) {
        ($this->api)($acao, ($this->agenda)())->assertForbidden();
    }
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'procedimentos', 'item' => 'Novo'])->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->owner);
    ($this->api)('agendarCirurgia', ($this->agenda)())->assertOk();
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'procedimentos', 'item' => 'Procedimento Novo'])->assertOk();
    expect(Catalogo::query()->where('tipo', 'procedimentos')->count())->toBe(1);
    $this->get($this->url($this->a, '/operacao/pinhabel/form-agendar-cirurgia.html'))->assertOk()
        ->assertSee('Agenda Cirúrgica')->assertDontSee('card PB04')->assertDontSee('?c=', false);
    $this->get($this->url($this->a, '/operacao/pinhabel/form-fechar-cirurgia.html'))->assertOk()
        ->assertSee('Registrar fechamento')->assertDontSee('card PB04')->assertDontSee('?k=', false)->assertDontSee('removido');

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('buscarCirurgiaDoPaciente', ['paciente' => 'Maria de Exemplo'], $this->b)->assertExactJson(['ok' => true, 'encontrada' => false]);
    ($this->api)('agendarCirurgia', ($this->agenda)(), $this->b)->assertOk()->assertJson(['id_agendamento' => 'CG0001']);
});
