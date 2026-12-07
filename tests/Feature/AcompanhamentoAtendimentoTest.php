<?php

use App\Modules\Acompanhamento\Acoes\Atendimentos;
use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\Agendamento;
use App\Modules\Acompanhamento\Models\Anamnese;
use App\Modules\Acompanhamento\Models\AnamneseVersao;
use App\Modules\Acompanhamento\Models\Anotacao;
use App\Modules\Acompanhamento\Models\AtendAnamnese;
use App\Modules\Acompanhamento\Models\AtendFormulario;
use App\Modules\Acompanhamento\Models\AtendimentoTipoAcomp;
use App\Modules\Acompanhamento\Models\FormularioPaciente;
use App\Modules\Acompanhamento\Models\FormularioVersao;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Acompanhamento\Models\PlanoItem;
use App\Modules\Acompanhamento\Models\Queixa;
use App\Modules\Acompanhamento\Models\TipoAcompanhamento;
use App\Modules\Acompanhamento\Models\TipoAtendimento;

// AC02b: Novo atendimento de paciente já cadastrada no Acompanhamento copiado (ADR 0013).
// Grava tudo numa transação só; recusa volta como `falha` (etapa + mensagem do legado) sem nada gravado.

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

    // Catálogos e modelos publicados de exemplo (dados fictícios).
    $this->cenario = fn ($tenant) => ($this->in)($tenant, function () {
        $paciente = Paciente::query()->create(['nome' => 'Paciente Exemplo', 'email' => 'paciente@exemplo.test', 'arquivada' => false, 'app_liberado' => true]);
        $periodo = TipoAtendimento::query()->create(['nome' => 'Programa', 'duracao' => 'periodo', 'arquivado' => false]);
        $umDia = TipoAtendimento::query()->create(['nome' => 'Consulta avulsa', 'duracao' => 'um_dia', 'arquivado' => false]);
        $tipoAcomp = TipoAcompanhamento::query()->create(['nome' => 'Climatério', 'arquivado' => false]);
        $anamnese = Anamnese::query()->create(['nome' => 'Anamnese geral', 'uso' => 'anamnese', 'arquivado' => false]);
        $versaoAnamnese = AnamneseVersao::query()->create(['anamnese_id' => $anamnese->id, 'numero' => 1, 'rascunho' => false, 'publicada_em' => now(), 'form' => ['secoes' => []]]);
        $formulario = FormularioPaciente::query()->create(['nome' => 'Diário', 'arquivado' => false]);
        $versaoForm = FormularioVersao::query()->create(['formulario_id' => $formulario->id, 'numero' => 1, 'rascunho' => false, 'publicada_em' => now(), 'form' => [
            'abas' => [['id' => 'humor', 'titulo' => 'Humor', 'frequencia' => 'diaria', 'secoes' => []], ['id' => 'exames', 'titulo' => 'Exames', 'bloco' => 'exames', 'secoes' => []]],
            'rotinas' => [['categoria' => 'hidratacao', 'titulo' => 'Água', 'detalhe' => '2 litros', 'vezes_semana' => 7, 'horario' => null]],
        ]]);

        return compact('paciente', 'periodo', 'umDia', 'tipoAcomp', 'anamnese', 'versaoAnamnese', 'formulario', 'versaoForm');
    });

    // Os `valores` como a tela manda depois do validarNovoAtendimento.
    $this->valores = fn (array $c, array $mais = []) => $mais + [
        'cadastro' => null, 'inicio' => '2027-01-01', 'fim' => '2027-03-31', 'modalidade' => 'acompanhamento',
        'tipoAtendimentoId' => $c['periodo']->id, 'anamneseId' => $c['anamnese']->id, 'anamneseVersaoId' => $c['versaoAnamnese']->id,
        'formularioId' => $c['formulario']->id, 'formularioVersaoId' => $c['versaoForm']->id, 'tiposAcomp' => [$c['tipoAcomp']->id],
        'respostas' => ['queixa' => 'cansaço'],
        'plano' => [
            ['id' => 'x1', 'tipo' => 'rotina', 'abaId' => null, 'categoria' => 'suplemento', 'titulo' => 'Tomar vitamina D', 'detalhe' => null, 'frequencia' => 'semanal', 'vezesSemana' => 3, 'horario' => null, 'ativo' => true, 'ordem' => 0, 'duracao' => '30 dias'],
            ['id' => 'x2', 'tipo' => 'rotina', 'abaId' => null, 'categoria' => 'hidratacao', 'titulo' => 'agua', 'detalhe' => null, 'frequencia' => 'diaria', 'vezesSemana' => null, 'horario' => null, 'ativo' => true, 'ordem' => 1, 'duracao' => 'Até o fim do programa'],
            ['id' => 'x3', 'tipo' => 'aba', 'abaId' => 'humor', 'categoria' => null, 'titulo' => null, 'detalhe' => null, 'frequencia' => 'semanal', 'vezesSemana' => null, 'horario' => null, 'ativo' => true, 'ordem' => 2, 'duracao' => 'Até o fim do programa'],
            ['id' => 'x4', 'tipo' => 'aba', 'abaId' => 'nao-existe', 'categoria' => null, 'titulo' => null, 'detalhe' => null, 'frequencia' => 'semanal', 'vezesSemana' => null, 'horario' => null, 'ativo' => true, 'ordem' => 3, 'duracao' => 'Até o fim do programa'],
        ],
        'observacao' => null,
        'agendamentos' => [
            ['id' => 'a1', 'tipo' => 'consulta', 'profissional' => 'Nutricionista', 'descricao' => 'Retorno', 'data_prevista' => '2027-02-01', 'ordem' => 0],
            ['id' => 'a2', 'tipo' => 'tecnologia', 'profissional' => null, 'descricao' => 'Laser', 'data_prevista' => null, 'ordem' => 1],
        ],
        'queixas' => [
            ['id' => 'q1', 'texto' => 'Ondas de calor', 'medida' => 'intensidade', 'unidade' => null],
            ['id' => 'q2', 'texto' => 'Peso', 'medida' => 'numero', 'unidade' => 'kg'],
        ],
    ];
});

it('cria o atendimento inteiro numa transação: fotos, anamnese, plano com abas e rotinas do formulário, tipos, agendamentos e queixas', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);

    $r = ($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => ($this->valores)($c, ['observacao' => ['id' => 'o1', 'texto' => ' Nota clínica ']])])->assertOk()->json();
    expect($r)->not->toHaveKey('falha')
        ->and($r['progresso'])->toMatchArray(['fotos' => true, 'anamnese' => true, 'plano' => true, 'tipos' => true, 'agendamentos' => true, 'queixas' => true, 'anotacao' => true]);

    ($this->in)($this->a, function () use ($c, $r) {
        $atend = Acompanhamento::query()->findOrFail($r['progresso']['acompanhamentoId']);
        expect($atend->modalidade)->toBe('acompanhamento')->and($atend->status)->toBe('ativo')
            ->and($atend->tipo_atendimento_id)->toBe($c['periodo']->id)->and($atend->inicio->format('Y-m-d'))->toBe('2027-01-01');

        $anamnese = AtendAnamnese::query()->findOrFail($atend->id);
        expect($anamnese->versao_id)->toBe($c['versaoAnamnese']->id)->and($anamnese->respostas)->toBe(['queixa' => 'cansaço'])
            ->and($anamnese->atualizado_por)->toBe($this->owner->name);
        expect(AtendFormulario::query()->where('acompanhamento_id', $atend->id)->value('versao_id'))->toBe($c['versaoForm']->id);

        $itens = PlanoItem::query()->where('acompanhamento_id', $atend->id)->get();
        // Rotina da tela, a "agua" da tela virou a rotina do formulário (mesma conduta, sem acento), aba humor
        // com a frequência configurada (diária) e a aba de bloco que faltava entra como "quando acontecer".
        expect($itens)->toHaveCount(4)
            ->and($itens->firstWhere('titulo', 'Tomar vitamina D')?->vezes_semana)->toBe(3)
            ->and($itens->firstWhere('titulo', 'agua')?->detalhe)->toBe('2 litros')
            ->and($itens->firstWhere('aba_id', 'humor')?->frequencia)->toBe('diaria')
            ->and($itens->firstWhere('aba_id', 'exames')?->frequencia)->toBe('quando')
            ->and($itens->firstWhere('aba_id', 'nao-existe'))->toBeNull();

        expect(AtendimentoTipoAcomp::query()->where('acompanhamento_id', $atend->id)->pluck('tipo_id')->all())->toBe([$c['tipoAcomp']->id])
            ->and(Agendamento::query()->where('acompanhamento_id', $atend->id)->count())->toBe(2)
            ->and(Queixa::query()->where('paciente_id', $c['paciente']->id)->pluck('unidade', 'texto')->all())->toBe(['Ondas de calor' => null, 'Peso' => 'kg'])
            ->and(Anotacao::query()->value('texto'))->toBe('Nota clínica')
            ->and(Anotacao::query()->value('autora'))->toBe($this->owner->name);
    });
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.atendimento.criado', 'tenant_id' => $this->a->id]);

    // A base do próximo atendimento traz o plano, os tipos, as respostas e as queixas.
    $base = ($this->api)('novoAtendimento.base', ['id' => $c['paciente']->id])->assertOk()->json();
    expect($base['paciente'])->toMatchArray(['nome' => 'Paciente Exemplo', 'conta_ativa' => false])
        ->and($base['acompanhamentos'])->toHaveCount(1)
        ->and($base['itens'])->toHaveCount(4)
        ->and($base['tipos'])->toHaveCount(1)
        ->and($base['anamneses'][0]['respostas'])->toBe(['queixa' => 'cansaço'])
        ->and(array_column($base['queixas'], 'texto'))->toContain('Ondas de calor');
    expect(($this->api)('ficha.carregar', ['id' => $c['paciente']->id])->json('acompanhamentos.0.modalidade'))->toBe('acompanhamento');
});

it('recusa período que encosta em outro atendimento não encerrado com a mensagem do legado e não grava nada', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);
    ($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => ($this->valores)($c)])->assertOk();

    $r = ($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => ($this->valores)($c, ['inicio' => '2027-03-31', 'fim' => '2027-06-30'])])->assertOk()->json();
    expect($r)->toBe(['progresso' => [], 'falha' => ['etapa' => 'atendimento', 'mensagem' => Atendimentos::MSG_SOBREPOSTO]]);

    // Consulta (um dia) dentro do acompanhamento também encosta.
    $consulta = ($this->valores)($c, ['tipoAtendimentoId' => $c['umDia']->id, 'inicio' => '2027-02-10', 'fim' => '2027-02-10']);
    expect(($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => $consulta])->json('falha.mensagem'))->toBe(Atendimentos::MSG_SOBREPOSTO);

    // Encerrado não conta.
    ($this->in)($this->a, fn () => Acompanhamento::query()->update(['status' => 'encerrado']));
    $r = ($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => $consulta])->assertOk()->json();
    expect($r)->not->toHaveKey('falha');
    ($this->in)($this->a, function () {
        $consulta = Acompanhamento::query()->where('status', 'ativo')->firstOrFail();
        // A modalidade vem do tipo (um dia = consulta), não da tela; consulta não leva tipos de acompanhamento.
        expect($consulta->modalidade)->toBe('consulta')
            ->and(Acompanhamento::query()->count())->toBe(2)
            ->and(AtendimentoTipoAcomp::query()->where('acompanhamento_id', $consulta->id)->count())->toBe(0);
    });
});

it('recusa versão que não é a publicada atual, consulta com mais de um dia e limites, sem gravar nada', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);
    $executar = fn (array $mais) => ($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => ($this->valores)($c, $mais)])->assertOk()->json('falha');

    ($this->in)($this->a, fn () => AnamneseVersao::query()->create(['anamnese_id' => $c['anamnese']->id, 'numero' => 2, 'rascunho' => false, 'publicada_em' => now(), 'form' => ['secoes' => []]]));
    expect($executar([]))->toBe(['etapa' => 'fotos', 'mensagem' => Atendimentos::MSG_VERSAO_SUMIU]);
    $atual = ($this->api)('anamnese.versaoPublicada', ['especie' => 'anamnese', 'modelo_id' => $c['anamnese']->id])->assertOk()->json();
    expect($atual['numero'])->toBe(2);

    $ok = ['anamneseVersaoId' => $atual['versaoId']];
    expect($executar($ok + ['tipoAtendimentoId' => $c['umDia']->id]))->toMatchArray(['etapa' => 'atendimento'])
        ->and($executar($ok + ['queixas' => [['id' => 'q', 'texto' => str_repeat('a', 501), 'medida' => 'intensidade', 'unidade' => null]]]))->toBe(['etapa' => 'queixas', 'mensagem' => 'Use até 500 letras.'])
        ->and($executar($ok + ['queixas' => [['id' => 'q', 'texto' => 'Peso', 'medida' => 'numero', 'unidade' => '']]]))->toBe(['etapa' => 'queixas', 'mensagem' => 'Escreva a unidade (ex.: kg).'])
        ->and($executar($ok + ['observacao' => ['id' => 'o', 'texto' => str_repeat('a', 5001)]]))->toBe(['etapa' => 'anotacao', 'mensagem' => 'Use até 5000 letras.'])
        ->and($executar($ok + ['agendamentos' => [['id' => 'a', 'tipo' => 'consulta', 'profissional' => str_repeat('a', 121), 'descricao' => null, 'data_prevista' => null]]]))->toBe(['etapa' => 'agendamentos', 'mensagem' => 'Use até 120 letras.'])
        ->and($executar($ok + ['agendamentos' => [['id' => 'a', 'tipo' => 'tecnologia', 'profissional' => 'X', 'descricao' => str_repeat('a', 501), 'data_prevista' => null]]]))->toBe(['etapa' => 'agendamentos', 'mensagem' => 'Use até 500 letras.']);

    ($this->in)($this->a, function () {
        expect(Acompanhamento::query()->count())->toBe(0)->and(PlanoItem::query()->count())->toBe(0)->and(Queixa::query()->count())->toBe(0);
    });
});

it('RBAC: ler pede ver o Acompanhamento; criar pede a permissão nova (enfermagem e recepção não criam)', function () {
    $c = ($this->cenario)($this->a);
    foreach (['nurse', 'reception'] as $papel) {
        ($this->as)($this->a, $this->member($this->a, $papel));
        ($this->api)('novoAtendimento.base', ['id' => $c['paciente']->id])->assertOk();
        ($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => ($this->valores)($c)])->assertForbidden();
    }
    foreach (['tenant_admin', 'manager', 'doctor'] as $papel) {
        ($this->as)($this->a, $this->member($this->a, $papel));
        ($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => ($this->valores)($c)])->assertOk();
    }
    ($this->in)($this->a, fn () => expect(Acompanhamento::query()->count())->toBe(1));
});

it('isola por cliente: paciente, modelos e tipos de outro cliente não servem', function () {
    $c = ($this->cenario)($this->a);
    $outro = ($this->cenario)($this->b);
    ($this->as)($this->a, $this->owner);

    expect(($this->api)('novoAtendimento.base', ['id' => $outro['paciente']->id])->getContent())->toBe('null')
        ->and(($this->api)('ficha.carregar', ['id' => $outro['paciente']->id])->getContent())->toBe('null')
        ->and(($this->api)('anamnese.versaoPublicada', ['especie' => 'anamnese', 'modelo_id' => $outro['anamnese']->id])->getContent())->toBe('null');
    expect(($this->api)('novoAtendimento.executar', ['paciente_id' => $outro['paciente']->id, 'valores' => ($this->valores)($c)])->json('falha.etapa'))->toBe('paciente')
        ->and(($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => ($this->valores)($outro)])->json('falha.etapa'))->toBe('atendimento')
        ->and(($this->api)('novoAtendimento.executar', ['paciente_id' => $c['paciente']->id, 'valores' => ($this->valores)($c, ['tiposAcomp' => [$outro['tipoAcomp']->id]])])->json('falha.etapa'))->toBe('tipos');

    ($this->in)($this->b, fn () => expect(Acompanhamento::query()->count())->toBe(0));
    ($this->in)($this->a, fn () => expect(Acompanhamento::query()->count())->toBe(0));
});
