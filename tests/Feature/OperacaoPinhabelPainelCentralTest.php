<?php

use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\EstoqueMovimento;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\InjetavelLote;
use App\Modules\Operacao\Pinhabel\Models\InjetavelMovimento;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use Illuminate\Support\Carbon;

// PB09 (ADR 0015): Painel Central da Operação da Pinhabel (pago e em aberto, editar e cancelar).

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00', 'America/Sao_Paulo'));
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->fechar = fn (array $extra = []) => ($this->api)('fecharCirurgia', $extra + [
        'paciente' => 'Ana Exemplo', 'consultora' => 'Consultora Exemplo', 'valor' => 10000, 'valor_reserva' => 0,
        'pagamentos_reserva' => [], 'data_fechamento' => '2026-12-01', 'nota_fiscal' => 'Não',
    ])->assertOk()->json('id_cirurgia');
    $this->agendar = fn (array $extra = []) => ($this->api)('agendarCirurgia', $extra + [
        'paciente' => 'Ana Exemplo', 'data' => '2026-12-20', 'horario' => '07:00', 'hospital' => 'Hospital Exemplo', 'procedimento' => 'Procedimento Exemplo',
    ])->assertOk()->json('id_agendamento');
});

afterEach(fn () => Carbon::setTestNow());

it('mostra pago e em aberto de cirurgias e consultas, sem canceladas, e o financeiro de cada uma', function () {
    $this->login($this->a, $this->owner);
    $c = ($this->fechar)(['valor_reserva' => 2000, 'pagamentos_reserva' => [['forma' => 'Pix', 'valor' => 1500], ['forma' => 'Dinheiro', 'valor' => 500]]]);
    $cancelada = ($this->fechar)(['paciente' => 'Outra Exemplo']);
    ($this->api)('cancelarCirurgia', ['id_cirurgia' => $cancelada])->assertOk();
    $dinheiro = Entrada::query()->where('forma_pagamento', 'Dinheiro')->sole();
    ($this->api)('cancelarEntrada', ['chave' => $dinheiro->chave])->assertOk();

    ($this->api)('listarControlePagamentos')->assertOk()->assertExactJson(['ok' => true, 'itens' => [[
        'id_cirurgia' => $c, 'paciente' => 'Ana Exemplo', 'consultora' => 'Consultora Exemplo', 'valor_cirurgia' => 10000, 'valor_reserva' => 2000,
        'total_pago' => 1500, 'total_aberto' => 8500, 'data_fechamento' => '2026-12-01', 'data_cirurgia' => '', 'status' => 'Fechada',
        'nota_fiscal' => 'Não', 'status_nf' => '', 'data_envio_nf' => '', 'valor_nf' => 0,
    ]]]);

    $cs = ($this->api)('novaConsulta', [
        'paciente' => 'Ana Exemplo', 'data_consulta' => '2026-12-10', 'consultora' => 'Consultora Exemplo', 'tipo_atendimento' => 'Presencial',
        'valor_consulta' => 400, 'reserva' => 'Reserva paga', 'valor_reserva_pago' => 150, 'forma_pagamento_reserva' => 'Pix',
    ])->assertOk()->json('id_consulta');
    ($this->api)('novaConsulta', ['paciente' => 'Bia Exemplo', 'data_consulta' => '2026-12-11', 'consultora' => 'C', 'tipo_atendimento' => 'Online', 'valor_consulta' => 100])->assertOk();
    $consultas = ($this->api)('listarControlePagamentosConsultas')->assertOk()->json('itens');
    expect(array_column($consultas, 'paciente'))->toBe(['Bia Exemplo', 'Ana Exemplo'])
        ->and($consultas[1])->toMatchArray(['id_consulta' => $cs, 'data' => '2026-12-10', 'data_agendamento' => '2026-12-04', 'valor_consulta' => 400, 'valor_pago' => 150, 'valor_aberto' => 250, 'reserva' => 'Reserva paga', 'status_pagamento' => 'Reserva paga']);

    $fin = ($this->api)('financeiroDaReferencia', ['id_referencia' => $c])->assertOk()->json('itens');
    expect($fin)->toHaveCount(1)->and($fin[0])->toMatchArray(['forma_pagamento' => 'Pix', 'valor' => 1500, 'tipo' => 'Cirurgia']);
    ($this->api)('financeiroDaReferencia', [])->assertExactJson(['ok' => true, 'itens' => []]);

    // Cancelar consulta tira do painel.
    ($this->api)('cancelarConsulta', ['id_consulta' => $cs])->assertExactJson(['ok' => true, 'id_consulta' => $cs]);
    expect(($this->api)('listarControlePagamentosConsultas')->json('itens'))->toHaveCount(1);
    ($this->api)('cancelarConsulta', ['id_consulta' => 'CS9999'])->assertStatus(422)->assertJson(['erro' => 'Consulta não encontrada: CS9999']);
});

it('edita a cirurgia levando para a agenda e só cancela com pagamento depois de confirmar', function () {
    $this->login($this->a, $this->owner);
    $c = ($this->fechar)(['valor_reserva' => 2000, 'pagamentos_reserva' => [['forma' => 'Pix', 'valor' => 2000]]]);
    $cg = ($this->agendar)();
    ($this->api)('buscarAgendamentoLigado', ['id_cirurgia' => $c])->assertJson(['encontrado' => true, 'id_agendamento' => $cg, 'data' => '2026-12-20', 'horario' => '07:00']);

    ($this->api)('atualizarCirurgia', ['id_cirurgia' => $c, 'data_cirurgia' => '22/12/2026', 'horario' => '08:30', 'valor' => '12.000,00', 'consultora' => 'Outra Consultora'])
        ->assertOk()->assertJson([
            'atualizou' => ['data_cirurgia', 'consultora', 'valor', 'agenda+calendar'],
            'agenda' => ['atualizada' => true, 'data' => true, 'horario' => true, 'id_agendamento' => $cg],
            'calendar' => ['ok' => false, 'motivo' => 'Google Agenda ainda não ligado no sistema'],
        ]);
    expect(FechamentoCirurgia::query()->where('codigo', $c)->sole())->data_cirurgia->toBe('2026-12-22')->valor->toBe('12000.00')
        ->and(AgendaCirurgica::query()->where('codigo', $cg)->sole())->horario->toBe('08:30')
        ->and(AgendaCirurgica::query()->where('codigo', $cg)->sole()->data?->toDateString())->toBe('2026-12-22');

    // Só NF: não mexe na agenda.
    ($this->api)('atualizarCirurgia', ['id_cirurgia' => $c, 'nota_fiscal' => 'Sim', 'status_nf' => 'Emitida', 'valor_nf' => 500])
        ->assertJson(['atualizou' => ['nota_fiscal', 'status_nf', 'data_envio_nf', 'valor_nf'], 'calendar' => ['motivo' => 'sem sincronização']]);
    ($this->api)('atualizarCirurgia', ['id_cirurgia' => $c, 'hospital' => 'Outro', 'id_agendamento' => 'CG9999'])
        ->assertJson(['agenda' => ['atualizada' => false, 'aviso' => 'Sem agendamento futuro pra esse paciente — só o Fechamento foi atualizado.']]);

    ($this->api)('cancelarCirurgia', ['id_cirurgia' => $c])->assertOk()->assertJson([
        'ok' => false, 'precisa_confirmar' => true, 'total_pago' => 2000, 'paciente' => 'Ana Exemplo',
    ]);
    expect(FechamentoCirurgia::query()->where('codigo', $c)->sole()->status)->toBe('Fechada');

    ($this->api)('cancelarCirurgia', ['id_cirurgia' => $c, 'confirmar_pagamento' => true])
        ->assertJson(['ok' => true, 'fechamento_atualizado' => true, 'agendamento_id' => $cg]);
    expect(FechamentoCirurgia::query()->where('codigo', $c)->sole()->status)->toBe('Cancelada')
        ->and(AgendaCirurgica::query()->where('codigo', $cg)->sole()->status)->toBe('Cancelada')
        ->and(Entrada::query()->where('id_referencia', $c)->sole()->status)->toBe('Ativa');
    ($this->api)('listarControlePagamentos')->assertExactJson(['ok' => true, 'itens' => []]);
    ($this->api)('cancelarCirurgia', ['id_cirurgia' => 'C9999'])->assertStatus(422)->assertJson(['erro' => 'Cirurgia não encontrada: C9999']);
});

it('edita e cancela vendas e aplicações, devolvendo ao estoque uma vez só', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('vendaProduto', ['paciente' => 'Ana Exemplo', 'produto' => 'Cinta Exemplo', 'numeracao' => 'M', 'valor' => 265, 'pagamentos' => [['forma' => 'Pix', 'valor' => 265]]])->assertOk();
    ($this->api)('vendaProduto', ['paciente' => 'Bia Exemplo', 'produto' => 'Cinta Exemplo', 'valor' => 100, 'orcamento' => 'Em aberto'])->assertOk();
    $vendas = collect(($this->api)('listarVendasProduto')->assertOk()->json('itens'));
    $venda = $vendas->firstWhere('id_produto', 'PR0001');
    expect($venda)->toMatchArray(['paciente' => 'Ana Exemplo', 'produto' => 'Cinta Exemplo', 'numeracao' => 'M', 'valor' => 265, 'orcamento' => 'Fechado', 'status' => 'Ativa']);

    ($this->api)('atualizarVendaProduto', ['linha' => $venda['linha'], 'valor' => '300,00', 'nota_fiscal' => 'Sim', 'status_nf' => 'Pendente'])
        ->assertExactJson(['ok' => true, 'linha' => $venda['linha'], 'atualizou' => ['valor', 'nota_fiscal', 'status_nf', 'data_envio_nf', 'valor_nf']]);

    ($this->api)('cancelarVendaProduto', ['linha' => $venda['linha']])->assertExactJson(['ok' => true, 'linha' => $venda['linha'], 'estornado' => true]);
    ($this->api)('cancelarVendaProduto', ['linha' => $venda['linha']])->assertJson(['estornado' => false]);
    ($this->api)('cancelarVendaProduto', ['linha' => $vendas->firstWhere('id_produto', 'PR0002')['linha']])->assertJson(['estornado' => false]);
    $estorno = EstoqueMovimento::query()->where('tipo', 'Entrada')->sole();
    expect($estorno->only(['produto', 'numeracao', 'quantidade', 'origem']))->toBe(['produto' => 'Cinta Exemplo', 'numeracao' => 'M', 'quantidade' => 1, 'origem' => 'Estorno venda PR0001'])
        ->and(VendaProduto::query()->where('codigo', 'PR0001')->sole()->status)->toBe('Cancelada');
    ($this->api)('cancelarVendaProduto', ['linha' => 'nao-existe'])->assertStatus(422)->assertJson(['erro' => 'Venda não encontrada: nao-existe']);

    ($this->api)('vendaServico', ['paciente' => 'Ana Exemplo', 'servico' => 'Protocolo Exemplo', 'valor' => 900, 'meses' => 2, 'pagamentos' => [['forma' => 'Pix', 'valor' => 900]]])->assertOk();
    $pt = ($this->api)('listarVendasProtocolo')->json('itens.0');
    expect($pt)->toMatchArray(['id_protocolo' => 'PT0001', 'protocolo' => 'Protocolo Exemplo', 'comissao' => 100]);
    ($this->api)('atualizarVendaProtocolo', ['linha' => $pt['linha'], 'protocolo' => 'Protocolo Novo'])->assertJson(['atualizou' => ['protocolo']]);
    ($this->api)('cancelarVendaProtocolo', ['linha' => $pt['linha']])->assertExactJson(['ok' => true, 'linha' => $pt['linha']]);
    expect(($this->api)('listarVendasProtocolo')->json('itens.0'))->toMatchArray(['protocolo' => 'Protocolo Novo', 'status' => 'Cancelada']);

    // Aplicação: 5 mg saem do lote; cancelar devolve (uma vez) com movimento de ajuste.
    $produto = ($this->api)('cadastrarProdutoMounjaro', ['nome' => 'Injetável Exemplo', 'unidade_medida' => 'mg'])->json('id');
    $lote = ($this->api)('registrarEntradaLote', ['produto_id' => $produto, 'numero_lote' => 'LOTE-A', 'data_validade' => '2027-06-30', 'quantidade' => 20, 'data_entrada' => '2026-12-01'])->json('id');
    ($this->api)('aplicarMounjaro', ['paciente' => 'Ana Exemplo', 'produto_id' => $produto, 'quantidade' => 5])->assertOk();
    $apl = ($this->api)('listarAplicacoesMounjaro')->json('itens.0');
    expect($apl)->toMatchArray(['paciente' => 'Ana Exemplo', 'quantidade' => '5 mg', 'lote' => 'LOTE-A', 'status' => 'Ativa', 'data' => '2026-12-04']);

    ($this->api)('atualizarAplicacaoMounjaro', ['linha' => $apl['linha'], 'quantidade' => '6 UI'])->assertJson(['atualizou' => ['quantidade']]);
    expect(($this->api)('listarAplicacoesMounjaro')->json('itens.0.quantidade'))->toBe('6 mg')
        ->and((float) InjetavelLote::query()->where('public_id', $lote)->sole()->quantidade_disponivel)->toBe(15.0);

    ($this->api)('cancelarAplicacaoMounjaro', ['linha' => $apl['linha']])->assertJson(['ok' => true, 'estornado' => true]);
    ($this->api)('cancelarAplicacaoMounjaro', ['linha' => $apl['linha']])->assertJson(['estornado' => false]);
    expect((float) InjetavelLote::query()->where('public_id', $lote)->sole()->quantidade_disponivel)->toBe(20.0)
        ->and(InjetavelMovimento::query()->where('tipo', 'Ajuste')->sole()->only(['quantidade', 'observacoes']))->toBe(['quantidade' => '5.000', 'observacoes' => 'Estorno de aplicação cancelada']);
});

it('recepção não usa o Painel Central; as telas abrem; cada clínica vê o seu', function () {
    $this->login($this->a, $this->owner);
    ($this->fechar)();
    foreach (['form-controle-pagamentos', 'form-resumo-financeiro'] as $pagina) {
        $this->get($this->url($this->a, '/operacao/pinhabel/'.$pagina.'.html'))->assertOk()->assertDontSee('card PB09');
    }

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'reception'));
    foreach (['listarControlePagamentos', 'listarControlePagamentosConsultas', 'financeiroDaReferencia', 'listarVendasProduto', 'cancelarVendaProduto',
        'atualizarCirurgia', 'cancelarCirurgia', 'cancelarConsulta', 'cancelarAplicacaoMounjaro', 'listarPedidosCirurgia'] as $acao) {
        ($this->api)($acao, [])->assertForbidden();
    }

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarControlePagamentos', [], $this->b)->assertExactJson(['ok' => true, 'itens' => []]);
    ($this->api)('cancelarCirurgia', ['id_cirurgia' => 'C0001'], $this->b)->assertStatus(422);
});
