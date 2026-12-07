<?php

use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\PedidoCirurgia;
use Illuminate\Support\Carbon;

// PB09 (ADR 0015): Painel cirúrgico da Pinhabel (agenda da consultora e pedidos de cirurgia).

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00', 'America/Sao_Paulo'));
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->agendar = fn (array $extra = []) => ($this->api)('agendarCirurgia', $extra + [
        'paciente' => 'Ana Exemplo', 'data' => '2026-12-20', 'horario' => '07:00', 'hospital' => 'Hospital Exemplo', 'procedimento' => 'Procedimento Exemplo',
    ])->assertOk()->json('id_agendamento');

    // Perfil só com o Painel cirúrgico (a consultora).
    $this->consultora = User::factory()->create(['name' => 'Consultora Exemplo']);
    $this->context()->run($this->a, function () {
        $role = (new Role)->forceFill(['tenant_id' => $this->a->id, 'slug' => 'so_painel_cirurgico', 'name' => 'Só Painel cirúrgico', 'access_level' => 20]);
        $role->save();
        $role->permissions()->attach(Permission::query()->where('slug', 'operacao.pinhabel_painel_cirurgico.view')->sole()->id, ['scope' => 'tenant']);
        Membership::query()->create(['user_id' => $this->consultora->id, 'status' => 'active'])->assignRole($role);
    });
});

afterEach(fn () => Carbon::setTestNow());

it('sem fechamento, a consultora edita e cancela só a agenda', function () {
    $this->login($this->a, $this->owner);
    $cg = ($this->agendar)(['paciente' => 'Bia Exemplo']);

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->consultora);
    ($this->api)('listarAgendaConsultora')->assertOk()->assertJson(['itens' => [[
        'id_agendamento' => $cg, 'data' => '2026-12-20', 'horario' => '07:00', 'paciente' => 'Bia Exemplo', 'convenio' => 'PARTICULAR',
        'hospital' => 'Hospital Exemplo', 'status' => 'Ativa', 'cancelada' => false,
    ]]]);

    ($this->api)('atualizarPelaAgenda', ['id_agendamento' => $cg, 'data' => '25/12/2026', 'horario' => '09:00', 'observacoes' => ''])->assertExactJson(['ok' => true, 'via' => 'agenda']);
    expect(AgendaCirurgica::query()->where('codigo', $cg)->sole())->horario->toBe('09:00')->observacoes->toBeNull()
        ->and(AgendaCirurgica::query()->where('codigo', $cg)->sole()->data?->toDateString())->toBe('2026-12-25');

    ($this->api)('cancelarPelaAgenda', ['id_agendamento' => $cg])->assertJson(['ok' => true, 'sincronizado' => 'agenda']);
    ($this->api)('cancelarPelaAgenda', ['id_agendamento' => $cg])->assertExactJson(['ok' => true, 'ja_cancelada' => true]);
    ($this->api)('listarAgendaConsultora')->assertJson(['itens' => [['status' => 'Cancelada', 'cancelada' => true]]]);
    ($this->api)('atualizarPelaAgenda', ['id_agendamento' => 'CG9999'])->assertStatus(422)->assertJson(['erro' => 'agendamento não encontrado: CG9999']);

    // Painel Central é outra tela.
    ($this->api)('listarControlePagamentos')->assertForbidden();
    ($this->api)('cancelarCirurgia', ['id_cirurgia' => 'C0001'])->assertForbidden();
});

it('com fechamento, editar e cancelar pela agenda passam pelo Painel Central', function () {
    $this->login($this->a, $this->owner);
    $c = ($this->api)('fecharCirurgia', [
        'paciente' => 'Ana Exemplo', 'consultora' => 'Consultora Exemplo', 'valor' => 10000, 'data_fechamento' => '2026-12-01',
        'valor_reserva' => 1000, 'pagamentos_reserva' => [['forma' => 'Pix', 'valor' => 1000]],
    ])->assertOk()->json('id_cirurgia');
    $cg = ($this->agendar)();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->consultora);
    ($this->api)('atualizarPelaAgenda', ['id_agendamento' => $cg, 'data' => '2026-12-28', 'hospital' => 'Outro Hospital'])
        ->assertOk()->assertJson(['ok' => true, 'via' => 'painel+agenda+calendar', 'id_cirurgia' => $c, 'agenda' => ['atualizada' => true, 'id_agendamento' => $cg]]);
    expect(FechamentoCirurgia::query()->where('codigo', $c)->sole()->data_cirurgia)->toBe('2026-12-28')
        ->and(AgendaCirurgica::query()->where('codigo', $cg)->sole()->hospital)->toBe('Outro Hospital');

    ($this->api)('cancelarPelaAgenda', ['id_agendamento' => $cg])->assertJson(['ok' => false, 'precisa_confirmar' => true, 'total_pago' => 1000]);
    expect(AgendaCirurgica::query()->where('codigo', $cg)->sole()->status)->toBe('Ativa');
    ($this->api)('cancelarPelaAgenda', ['id_agendamento' => $cg, 'confirmar_pagamento' => true])
        ->assertJson(['ok' => true, 'sincronizado' => 'painel+agenda+calendar', 'agendamento_id' => $cg]);
    expect(FechamentoCirurgia::query()->where('codigo', $c)->sole()->status)->toBe('Cancelada')
        ->and(AgendaCirurgica::query()->where('codigo', $cg)->sole()->status)->toBe('Cancelada');
});

it('pedidos de cirurgia: código PC, consultora logada, edição parcial e convênio na tela', function () {
    $this->login($this->a, $this->consultora);
    ($this->api)('criarPedidoCirurgia', ['paciente' => 'Ana Exemplo', 'convenio' => 'Convênio Exemplo', 'data_pedido' => '01/12/2026', 'consultora' => 'Ignorada'])
        ->assertExactJson(['ok' => true, 'codigo' => 'PC0001']);
    ($this->api)('criarPedidoCirurgia', ['paciente' => 'Bia Exemplo'])->assertJson(['codigo' => 'PC0002']);
    ($this->api)('criarPedidoCirurgia', ['paciente' => ''])->assertStatus(422)->assertJson(['erro' => 'paciente obrigatório']);

    $itens = ($this->api)('listarPedidosCirurgia')->assertOk()->json('itens');
    expect(array_column($itens, 'codigo'))->toBe(['PC0002', 'PC0001'])
        ->and($itens[1])->toMatchArray(['data_pedido' => '2026-12-01', 'paciente' => 'Ana Exemplo', 'convenio' => 'Convênio Exemplo', 'status' => 'Aguardando aprovação', 'consultora' => 'Consultora Exemplo', 'concluido' => false])
        ->and($itens[0]['data_pedido'])->toBe('2026-12-04');

    ($this->api)('atualizarPedidoCirurgia', ['id' => $itens[1]['id'], 'status' => 'Aprovado', 'historico' => 'Exames ok', 'concluido' => true])->assertExactJson(['ok' => true]);
    ($this->api)('atualizarPedidoCirurgia', ['codigo' => 'PC0002', 'convenio' => ''])->assertExactJson(['ok' => true]);
    ($this->api)('atualizarPedidoCirurgia', ['codigo' => 'PC0002'])->assertExactJson(['ok' => true, 'alterou' => 0]);
    ($this->api)('atualizarPedidoCirurgia', [])->assertStatus(422)->assertJson(['erro' => 'id ou codigo obrigatório']);
    expect(PedidoCirurgia::query()->where('codigo', 'PC0001')->sole())->status->toBe('Aprovado')->historico->toBe('Exames ok')->concluido->toBeTrue()
        ->and(PedidoCirurgia::query()->where('codigo', 'PC0002')->sole()->convenio)->toBeNull();

    // Convênio: a consultora cadastra e remove; outros catálogos, não.
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'convenios', 'item' => 'Convênio Novo'])->assertOk();
    ($this->api)('catalogoRemoverItem', ['tipo' => 'convenios', 'item' => 'Convênio Novo'])->assertOk();
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'procedimentos', 'item' => 'Outro'])->assertForbidden();
    ($this->api)('catalogoRemoverItem', ['tipo' => 'procedimentos', 'item' => 'Outro'])->assertForbidden();
});

it('recepção não usa; as telas abrem; cada clínica vê o seu', function () {
    $this->login($this->a, $this->consultora);
    ($this->api)('criarPedidoCirurgia', ['paciente' => 'Ana Exemplo'])->assertOk();
    foreach (['painel-consultora', 'agenda-cirurgias', 'solicitar-cirurgia'] as $pagina) {
        $this->get($this->url($this->a, '/operacao/pinhabel/'.$pagina.'.html'))->assertOk()->assertDontSee('card PB09');
    }

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'reception'));
    foreach (['listarAgendaConsultora', 'atualizarPelaAgenda', 'cancelarPelaAgenda', 'criarPedidoCirurgia', 'atualizarPedidoCirurgia', 'catalogoRemoverItem'] as $acao) {
        ($this->api)($acao, [])->assertForbidden();
    }

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarPedidosCirurgia', [], $this->b)->assertExactJson(['ok' => true, 'itens' => []]);
    ($this->api)('criarPedidoCirurgia', ['paciente' => 'Outra'], $this->b)->assertJson(['codigo' => 'PC0001']);
});
