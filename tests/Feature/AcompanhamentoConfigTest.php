<?php

use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\ModeloProtocolo;
use App\Modules\Acompanhamento\Models\MoldeFaixa;
use App\Modules\Acompanhamento\Models\MoldeTipo;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Acompanhamento\Models\TipoAcompanhamento;
use App\Modules\Acompanhamento\Models\TipoAtendimento;

// AC03a: Configurações do Acompanhamento copiado (ADR 0013): tipos de atendimento e de
// acompanhamento, protocolos e molde da agenda, com as regras e mensagens do legado.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $tenant) {
        $this->enableOperacao($tenant, 'mychelle');
        $this->enableAcompanhamento($tenant);
    }
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->as = function ($tenant, $user) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($tenant, $user);
    };
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/acompanhamento/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->item = fn (array $extra = []) => [
        'categoria' => null, 'titulo' => 'Creatina', 'detalhe' => '5 g por dia', 'frequencia' => 'diaria',
        'vezes_semana' => 3, 'duracao' => '30 dias', 'horario' => '08:00', ...$extra,
    ];
});

it('tipos de atendimento: cria no fim da ordem, renomeia, reordena e lê só o cliente', function () {
    ($this->as)($this->a, $this->owner);
    $consulta = ($this->api)('tiposAtendimento.criar', ['nome' => '  Primeira   consulta ', 'duracao' => 'um_dia'])->assertOk()->json('id');
    $acomp = ($this->api)('tiposAtendimento.criar', ['nome' => 'Acompanhamento', 'duracao' => 'periodo'])->assertOk()->json('id');
    $retorno = ($this->api)('tiposAtendimento.criar', ['nome' => 'Retorno', 'duracao' => 'um_dia'])->assertOk()->json('id');

    $tipos = ($this->api)('tiposAtendimento.carregar')->assertOk()->json();
    expect(array_column($tipos, 'nome'))->toBe(['Primeira consulta', 'Acompanhamento', 'Retorno'])
        ->and(array_column($tipos, 'ordem'))->toBe([1, 2, 3])
        ->and($tipos[1])->toMatchArray(['duracao' => 'periodo', 'arquivado' => false]);

    // Mesmo nome sem olhar maiúsculas nem acentos.
    ($this->api)('tiposAtendimento.criar', ['nome' => 'RETORNO', 'duracao' => 'um_dia'])->assertStatus(422)->assertJson(['erro' => 'Já existe um tipo com este nome.']);
    ($this->api)('tiposAtendimento.renomear', ['id' => $acomp, 'nome' => 'primeira cónsulta'])->assertStatus(422)->assertJson(['erro' => 'Já existe um tipo com este nome.']);
    ($this->api)('tiposAtendimento.renomear', ['id' => $acomp, 'nome' => 'Programa'])->assertOk();

    ($this->api)('tiposAtendimento.ordenar', ['ids' => [$retorno, $consulta, $acomp]])->assertOk();
    expect(array_column(($this->api)('tiposAtendimento.carregar')->json(), 'nome'))->toBe(['Retorno', 'Primeira consulta', 'Programa']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.tipo_atendimento.criado', 'resource_id' => $consulta]);

    // Outro cliente não vê nem mexe.
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    expect(($this->api)('tiposAtendimento.carregar', [], $this->b)->json())->toBe([]);
    ($this->api)('tiposAtendimento.renomear', ['id' => $consulta, 'nome' => 'Invasão'], $this->b)->assertNotFound();
    ($this->api)('tiposAtendimento.ordenar', ['ids' => [$consulta]], $this->b)->assertNotFound();
});

it('tipos de atendimento: sempre um ativo por duração e a duração travada depois de usada', function () {
    ($this->as)($this->a, $this->owner);
    $consulta = ($this->api)('tiposAtendimento.criar', ['nome' => 'Consulta', 'duracao' => 'um_dia'])->json('id');
    $programa = ($this->api)('tiposAtendimento.criar', ['nome' => 'Programa', 'duracao' => 'periodo'])->json('id');

    ($this->api)('tiposAtendimento.arquivar', ['id' => $consulta, 'arquivado' => true])->assertStatus(422)
        ->assertJson(['erro' => 'Precisa haver ao menos um tipo ativo "Um dia". Crie outro antes de arquivar este.']);
    ($this->api)('tiposAtendimento.mudarDuracao', ['id' => $programa, 'duracao' => 'um_dia'])->assertStatus(422)
        ->assertJson(['erro' => 'Precisa haver ao menos um tipo ativo "Com período". Crie outro antes de mudar este.']);

    $retorno = ($this->api)('tiposAtendimento.criar', ['nome' => 'Retorno', 'duracao' => 'um_dia'])->json('id');
    ($this->api)('tiposAtendimento.arquivar', ['id' => $consulta, 'arquivado' => true])->assertOk();
    ($this->api)('tiposAtendimento.arquivar', ['id' => $consulta, 'arquivado' => false])->assertOk();

    // Já usado num atendimento: a duração não muda mais.
    ($this->in)($this->a, function () use ($retorno) {
        $p = Paciente::query()->create(['nome' => 'Paciente Teste', 'email' => 'teste@example.test']);
        Acompanhamento::query()->create(['paciente_id' => $p->id, 'inicio' => '2026-12-01', 'fim' => '2026-12-01', 'modalidade' => 'consulta', 'tipo_atendimento_id' => $retorno]);
    });
    ($this->api)('tiposAtendimento.mudarDuracao', ['id' => $retorno, 'duracao' => 'periodo'])->assertStatus(422)
        ->assertJson(['erro' => 'Este tipo já é usado em atendimentos e não pode mudar de duração. Crie um tipo novo.']);
    ($this->api)('tiposAtendimento.mudarDuracao', ['id' => $consulta, 'duracao' => 'periodo'])->assertOk();
    expect(($this->in)($this->a, fn () => TipoAtendimento::query()->findOrFail($consulta)->duracao))->toBe('periodo');

    ($this->api)('tiposAtendimento.criar', ['nome' => 'X', 'duracao' => 'um_dia'])->assertStatus(422)->assertJson(['erro' => 'Dê um nome.']);
    ($this->api)('tiposAtendimento.criar', ['nome' => 'Sem duração', 'duracao' => 'semana'])->assertStatus(422)->assertJson(['erro' => 'Pedido inválido']);
});

it('tipos de acompanhamento: cria, renomeia, arquiva e reativa', function () {
    ($this->as)($this->a, $this->owner);
    $id = ($this->api)('tiposAcompanhamento.criar', ['nome' => 'Menopausa'])->assertOk()->json('id');
    ($this->api)('tiposAcompanhamento.criar', ['nome' => 'menopáusa'])->assertStatus(422)->assertJson(['erro' => 'Já existe um tipo com este nome.']);
    ($this->api)('tiposAcompanhamento.renomear', ['id' => $id, 'nome' => 'Climatério'])->assertOk();
    ($this->api)('tiposAcompanhamento.arquivar', ['id' => $id, 'arquivado' => true])->assertOk();

    expect(($this->api)('tiposAcompanhamento.carregar')->json())->toMatchArray([['id' => $id, 'nome' => 'Climatério', 'arquivado' => true, 'ordem' => null]]);
    ($this->api)('tiposAcompanhamento.arquivar', ['id' => $id, 'arquivado' => 'sim'])->assertStatus(422);
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.tipo_acompanhamento.arquivado', 'resource_id' => $id]);
});

it('protocolos: cria no formato do legado, lista, atualiza e apaga só do cliente', function () {
    ($this->as)($this->a, $this->owner);
    $id = ($this->api)('protocolos.criar', ['nome' => ' Emagrecimento,  fase 1 ', 'itens' => [
        ($this->item)(), ($this->item)(['titulo' => 'Água', 'detalhe' => '  ', 'frequencia' => 'semanal', 'duracao' => '', 'horario' => null, 'categoria' => 'hidratacao']),
    ]])->assertOk()->json('id');

    $lista = ($this->api)('protocolos.listar')->assertOk()->json();
    expect($lista)->toHaveCount(1)->and($lista[0]['nome'])->toBe('Emagrecimento, fase 1')
        ->and($lista[0]['itens'][1])->toBe([
            'categoria' => 'hidratacao', 'titulo' => 'Água', 'detalhe' => null, 'frequencia' => 'semanal',
            'vezes_semana' => 3, 'duracao' => 'Tempo indeterminado', 'horario' => null,
        ]);

    ($this->api)('protocolos.atualizar', ['id' => $id, 'nome' => 'Fase 2', 'itens' => [($this->item)()]])->assertOk();
    expect(($this->in)($this->a, fn () => ModeloProtocolo::query()->findOrFail($id)->itens))->toHaveCount(1);

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    expect(($this->api)('protocolos.listar', [], $this->b)->json())->toBe([]);
    ($this->api)('protocolos.apagar', ['id' => $id], $this->b)->assertNotFound()->assertJson(['erro' => 'Este protocolo não existe mais.']);

    ($this->as)($this->a, $this->owner);
    ($this->api)('protocolos.apagar', ['id' => $id])->assertOk();
    expect(($this->api)('protocolos.listar')->json())->toBe([]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.protocolo.apagado', 'resource_id' => $id]);
});

it('recusa protocolo torto com as mensagens da tela', function (array $dados, string $erro) {
    ($this->as)($this->a, $this->owner);
    $dados['itens'] = array_map(fn (array $i) => ($this->item)($i), $dados['itens'] ?? [[]]);
    ($this->api)('protocolos.criar', ['nome' => 'Protocolo', ...$dados])->assertStatus(422)->assertJson(['erro' => $erro]);
})->with([
    'sem nome' => [['nome' => ' a '], 'Dê um nome ao protocolo.'],
    'sem itens' => [['itens' => []], 'Inclua pelo menos um item no protocolo.'],
    'item sem conduta' => [['itens' => [['titulo' => '  ']]], 'Escreva a conduta (a primeira linha é o nome).'],
    'vezes fora de 1 a 7' => [['itens' => [['vezes_semana' => 8]]], 'Escolha de 1 a 7 vezes por semana.'],
    'horário inválido' => [['itens' => [['horario' => '25:00']]], 'Horário inválido.'],
    'frequência desconhecida' => [['itens' => [['frequencia' => 'anual']]], 'Pedido inválido'],
    'categoria desconhecida' => [['itens' => [['categoria' => 'magia']]], 'Pedido inválido'],
]);

it('molde: tipos e faixas em vários dias; salvar nos dias certos; apagar o tipo leva as faixas', function () {
    ($this->as)($this->a, $this->owner);
    $tipo = ($this->api)('molde.criarTipo', ['nome' => 'Primeira consulta', 'cor' => '#AA5500', 'ordem' => 0])->assertOk()->json('id');
    $outro = ($this->api)('molde.criarTipo', ['nome' => 'Retorno', 'cor' => '#335577', 'ordem' => 1])->assertOk()->json('id');
    ($this->api)('molde.criarFaixas', ['diasSemana' => [0, 2, 4], 'horaInicio' => '09:00', 'horaFim' => '12:00', 'tipoId' => $tipo])->assertOk();

    $molde = ($this->api)('molde.carregar')->json();
    expect($molde['tipos'][0])->toMatchArray(['nome' => 'Primeira consulta', 'cor' => '#aa5500'])
        ->and(array_column($molde['faixas'], 'dia_semana'))->toBe([0, 2, 4]);

    // Editar o grupo: segunda fica, quarta sai, terça entra, com novo horário e tipo.
    $grupo = array_column($molde['faixas'], 'id');
    ($this->api)('molde.salvarFaixaEmDias', ['grupo' => $grupo, 'dias' => [0, 1, 4], 'horaInicio' => '13:00', 'horaFim' => '15:30', 'tipoId' => $outro])->assertOk();
    $faixas = ($this->api)('molde.carregar')->json('faixas');
    expect(array_column($faixas, 'dia_semana'))->toBe([0, 1, 4])
        ->and(array_unique(array_column($faixas, 'hora_inicio')))->toBe(['13:00'])
        ->and(array_unique(array_column($faixas, 'tipo_id')))->toBe([$outro])
        ->and(in_array($grupo[0], array_column($faixas, 'id'), true))->toBeTrue();

    ($this->api)('molde.editarFaixa', ['id' => $faixas[0]['id'], 'diaSemana' => 3, 'horaInicio' => '08:00', 'horaFim' => '09:00', 'tipoId' => $tipo])->assertOk();
    ($this->api)('molde.apagarFaixa', ['id' => $faixas[1]['id']])->assertOk();
    ($this->api)('molde.apagarTipo', ['id' => $outro])->assertOk();
    expect(($this->in)($this->a, fn () => MoldeFaixa::query()->pluck('tipo_id')->all()))->toBe([$tipo])
        ->and(($this->in)($this->a, fn () => MoldeTipo::query()->count()))->toBe(1);

    // Validações da tela e outro cliente.
    ($this->api)('molde.criarFaixas', ['diasSemana' => [1], 'horaInicio' => '12:00', 'horaFim' => '09:00', 'tipoId' => $tipo])->assertStatus(422)->assertJson(['erro' => 'O fim tem de ser depois do início.']);
    ($this->api)('molde.criarFaixas', ['diasSemana' => [], 'horaInicio' => '09:00', 'horaFim' => '10:00', 'tipoId' => $tipo])->assertStatus(422)->assertJson(['erro' => 'Escolha pelo menos um dia.']);
    ($this->api)('molde.criarTipo', ['nome' => 'Cor torta', 'cor' => 'vermelho', 'ordem' => 2])->assertStatus(422)->assertJson(['erro' => 'Escolha uma cor.']);
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('molde.criarFaixas', ['diasSemana' => [1], 'horaInicio' => '09:00', 'horaFim' => '10:00', 'tipoId' => $tipo], $this->b)->assertStatus(422)->assertJson(['erro' => 'Escolha o tipo.']);
    ($this->api)('molde.apagarTipo', ['id' => $tipo], $this->b)->assertNotFound();
});

it('Configurações: quem vê lê os catálogos; gravar só com a permissão das Configurações', function () {
    ($this->in)($this->a, fn () => TipoAcompanhamento::query()->create(['nome' => 'Emagrecimento']));

    foreach (['nurse', 'reception'] as $papel) {
        ($this->as)($this->a, $this->member($this->a, $papel));
        ($this->api)('tiposAtendimento.carregar')->assertOk();
        ($this->api)('protocolos.listar')->assertOk();
        ($this->api)('tiposAtendimento.criar', ['nome' => 'Retorno', 'duracao' => 'um_dia'])->assertForbidden();
        ($this->api)('protocolos.criar', ['nome' => 'Fase 1', 'itens' => [($this->item)()]])->assertForbidden();
        ($this->api)('molde.criarTipo', ['nome' => 'Retorno', 'cor' => '#335577', 'ordem' => 0])->assertForbidden();
    }

    foreach (['tenant_admin', 'manager', 'doctor'] as $i => $papel) {
        ($this->as)($this->a, $this->member($this->a, $papel));
        ($this->api)('tiposAcompanhamento.criar', ['nome' => 'Tipo '.$papel])->assertOk();
    }

    ($this->as)($this->a, $this->owner);
    $this->get($this->url($this->a, '/operacao/acompanhamento/painel/configuracoes'))->assertOk()->assertSee('<div id="acompanhamento"></div>', false);
});
