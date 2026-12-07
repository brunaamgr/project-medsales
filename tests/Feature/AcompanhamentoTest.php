<?php

use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\Exame;
use App\Modules\Acompanhamento\Models\Mensagem;
use App\Modules\Acompanhamento\Models\MoldeFaixa;
use App\Modules\Acompanhamento\Models\MoldeTipo;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Acompanhamento\Models\PlanoItem;
use App\Modules\Acompanhamento\Models\PlanoRegistro;
use App\Modules\Acompanhamento\Models\ProximoPasso;
use App\Modules\Acompanhamento\Models\TipoAcompanhamento;
use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\Paciente as PacienteOperacao;

// AC01: base da cópia do Acompanhamento (ADR 0013): página React, porta do sb.chamar e as leituras do Início.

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
    $this->paciente = fn (string $nome, string $email, bool $arquivada = false) => Paciente::query()->create([
        'nome' => $nome, 'email' => $email, 'email_hash' => hash('sha256', strtolower($email)), 'arquivada' => $arquivada,
    ]);
});

it('o painel abre a tela React com a marca, o contexto e a CSP por nonce', function () {
    ($this->as)($this->a, $this->owner);
    $this->get($this->url($this->a, '/operacao/acompanhamento'))->assertRedirect('/operacao/acompanhamento/painel');

    $resposta = $this->get($this->url($this->a, '/operacao/acompanhamento/painel/pacientes/qualquer'))->assertOk()
        ->assertSee('<div id="acompanhamento"></div>', false)->assertSee('<title>Alfa</title>', false)
        ->assertDontSee('supabase')->assertDontSee('Mychelle');

    $html = (string) $resposta->getContent();
    preg_match('/window\.AC_CONTEXTO = (\{.*?\});<\/script>/', $html, $m);
    $ctx = json_decode($m[1], true);
    expect($ctx)->toMatchArray([
        'base' => '/operacao/acompanhamento', 'apiUrl' => '/operacao/acompanhamento/api', 'marca' => 'Alfa',
        'nome' => $this->owner->name, 'operacaoUrl' => '/operacao', 'logoUrl' => null,
    ]);

    $csp = (string) $resposta->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $csp, $nonce);
    expect($csp)->toContain("frame-src 'self'")->toContain("frame-ancestors 'none'")->not->toContain('unsafe-eval')
        ->and($html)->toContain('<script nonce="'.$nonce[1].'">window.AC_CONTEXTO');
});

it('sem a funcionalidade ou sem a permissão, nada do Acompanhamento abre', function () {
    $c = $this->tenant('gama');
    $this->enableOperacao($c, 'mychelle');
    ($this->as)($c, $this->member($c, 'tenant_owner'));
    $this->get($this->url($c, '/operacao/acompanhamento/painel'))->assertNotFound();
    $this->postJson($this->url($c, '/operacao/acompanhamento/api'), ['acao' => 'molde.carregar'])->assertNotFound();

    // Financeiro não tem o Acompanhamento.
    ($this->as)($this->a, $this->member($this->a, 'finance'));
    $this->get($this->url($this->a, '/operacao/acompanhamento/painel'))->assertForbidden();
    ($this->api)('molde.carregar')->assertForbidden();

    // Recepção tem.
    ($this->as)($this->a, $this->member($this->a, 'reception'));
    $this->get($this->url($this->a, '/operacao/acompanhamento/painel'))->assertOk();
    ($this->api)('molde.carregar')->assertOk()->assertExactJson(['tipos' => [], 'faixas' => []]);
});

it('ação desconhecida ou pedido torto é recusado com a mensagem do legado', function () {
    ($this->as)($this->a, $this->owner);
    ($this->api)('nutri.qualquer')->assertStatus(422)->assertJson(['erro' => 'Ação ainda não disponível no sistema: nutri.qualquer']);
    $this->postJson($this->url($this->a, '/operacao/acompanhamento/api'), ['acao' => ['x']])->assertStatus(422);
    ($this->api)('agenda.carregar', ['de' => 'ontem', 'ate' => '2026-12-09'])->assertStatus(422)->assertJson(['erro' => 'Pedido inválido']);
    ($this->api)('inicio.carregar', ['desdeHora' => ''])->assertStatus(422);
    ($this->api)('mensagens.ler', ['chave' => '../x'])->assertStatus(422);
});

it('Início: só atendimentos ativos, plano ativo, marcações recentes, exames e passos em aberto, por cliente', function () {
    ($this->in)($this->a, function () {
        $p = ($this->paciente)('Paciente Teste', 'teste@example.test');
        $acomp = Acompanhamento::query()->create(['paciente_id' => $p->id, 'inicio' => '2026-11-01', 'fim' => '2027-01-31']);
        Acompanhamento::query()->create(['paciente_id' => $p->id, 'inicio' => '2026-12-02', 'fim' => '2026-12-02', 'modalidade' => 'consulta']);
        Acompanhamento::query()->create(['paciente_id' => $p->id, 'inicio' => '2026-01-01', 'fim' => '2026-03-01', 'status' => 'encerrado']);
        $item = PlanoItem::query()->create(['paciente_id' => $p->id, 'acompanhamento_id' => $acomp->id, 'tipo' => 'rotina', 'frequencia' => 'diaria', 'titulo' => 'Água', 'duracao' => '30 dias']);
        PlanoItem::query()->create(['paciente_id' => $p->id, 'acompanhamento_id' => $acomp->id, 'tipo' => 'rotina', 'frequencia' => 'diaria', 'ativo' => false]);
        PlanoRegistro::query()->create(['item_id' => $item->id, 'paciente_id' => $p->id, 'periodo' => '2026-12-01', 'feito' => true, 'registrado_em' => '2026-12-01 12:00:00']);
        PlanoRegistro::query()->create(['item_id' => $item->id, 'paciente_id' => $p->id, 'periodo' => '2026-10-01', 'feito' => true, 'registrado_em' => '2026-10-01 12:00:00']);
        Exame::query()->create(['paciente_id' => $p->id, 'arquivo_path' => 'x.pdf', 'enviado_por' => 'paciente', 'status' => 'lido']);
        Exame::query()->create(['paciente_id' => $p->id, 'arquivo_path' => 'y.pdf', 'enviado_por' => 'paciente', 'status' => 'analisado']);
        ProximoPasso::query()->create(['paciente_id' => $p->id, 'descricao' => 'Retorno', 'prazo' => '2026-12-20', 'tipo' => 'retorno']);
        ProximoPasso::query()->create(['paciente_id' => $p->id, 'descricao' => 'Feito', 'concluido_em' => now()]);
    });
    ($this->in)($this->b, fn () => ($this->paciente)('De Outro Cliente', 'outro@example.test'));

    ($this->as)($this->a, $this->owner);
    $r = ($this->api)('inicio.carregar', ['desdeHora' => '2026-11-12T03:00:00Z'])->assertOk()->json();

    expect($r['pacientes'])->toHaveCount(1)->and($r['pacientes'][0])->toMatchArray(['nome' => 'Paciente Teste', 'arquivada' => false])
        ->and($r['acompanhamentos'])->toHaveCount(1)->and($r['acompanhamentos'][0])->toMatchArray(['inicio' => '2026-11-01', 'fim' => '2027-01-31', 'status' => 'ativo'])
        ->and($r['consultas'])->toHaveCount(1)
        ->and($r['itens'])->toHaveCount(1)->and($r['itens'][0])->toMatchArray(['titulo' => 'Água', 'duracao' => '30 dias', 'ativo' => true])
        ->and($r['registros'])->toHaveCount(1)->and($r['registros'][0])->toMatchArray(['periodo' => '2026-12-01', 'registrado_em' => '2026-12-01T12:00:00+00:00'])
        ->and($r['exames'])->toHaveCount(1)->and($r['exames'][0]['status'])->toBe('lido')
        ->and($r['passos'])->toHaveCount(1)->and($r['passos'][0])->toMatchArray(['prazo' => '2026-12-20', 'concluido_em' => null]);

    // A marcação antiga vem pelo plano.marcasAntigas, só abaixo do corte.
    $antigas = ($this->api)('plano.marcasAntigas', ['ids' => [$r['itens'][0]['id']], 'antes' => ['coluna' => 'registrado_em', 'valor' => '2026-11-12T03:00:00Z']])->assertOk()->json();
    expect($antigas)->toHaveCount(1)->and($antigas[0]['periodo'])->toBe('2026-10-01');

    // O outro cliente não vê nada do primeiro.
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    $outro = ($this->api)('inicio.carregar', ['desdeHora' => '2026-11-12T03:00:00Z'], $this->b)->assertOk()->json();
    expect($outro['pacientes'])->toHaveCount(1)->and($outro['pacientes'][0]['nome'])->toBe('De Outro Cliente')->and($outro['itens'])->toBe([]);
    expect(($this->api)('plano.marcasAntigas', ['ids' => [$r['itens'][0]['id']]], $this->b)->assertOk()->json())->toBe([]);
});

it('agenda lê os agendamentos da Operação no período, com as pacientes e o e-mail do cadastro', function () {
    ($this->in)($this->a, function () {
        PacienteOperacao::query()->create(['codigo' => 'P0007', 'nome' => 'Paciente Teste', 'email' => 'cadastro@example.test']);
        Consulta::query()->create(['codigo' => 'CONS0001', 'paciente' => 'Paciente Teste', 'paciente_codigo' => 'P0007', 'data_consulta' => '2026-12-08', 'horario' => '09:00', 'status' => 'Agendado', 'tipo_consulta' => 'Retorno']);
        Consulta::query()->create(['codigo' => 'CONS0002', 'paciente' => 'Fora', 'data_consulta' => '2026-12-20']);
        ($this->paciente)('Paciente Teste', 'teste@example.test');
        ($this->paciente)('Arquivada', 'arq@example.test', true);
    });
    ($this->in)($this->b, fn () => Consulta::query()->create(['codigo' => 'CONS0001', 'paciente' => 'Outro', 'data_consulta' => '2026-12-08']));

    ($this->as)($this->a, $this->owner);
    $r = ($this->api)('agenda.carregar', ['de' => '2026-12-07', 'ate' => '2026-12-13'])->assertOk()->json();

    expect($r['linhas'])->toHaveCount(1)->and($r['linhas'][0])->toMatchArray([
        'data_consulta' => '2026-12-08', 'paciente' => 'Paciente Teste', 'paciente_codigo' => 'P0007', 'status' => 'Agendado', 'tipo_consulta' => 'Retorno',
    ])->and($r['linhas'][0]['id'])->toBeString()->not->toBe('1')
        ->and(array_column($r['pacientes'], 'nome'))->toBe(['Paciente Teste'])
        ->and($r['cadastros'])->toBe([['codigo' => 'P0007', 'email' => 'cadastro@example.test']]);
});

it('lista de pacientes, molde e mensagens leem só o cliente da pessoa', function () {
    ($this->in)($this->a, function () {
        $p = ($this->paciente)('Ativa', 'ativa@example.test');
        ($this->paciente)('Arquivada', 'arq@example.test', true);
        Acompanhamento::query()->create(['paciente_id' => $p->id, 'inicio' => '2026-11-01', 'fim' => '2027-01-31']);
        $tipo = MoldeTipo::query()->create(['nome' => 'Retornos', 'cor' => '#336699']);
        MoldeFaixa::query()->create(['dia_semana' => 2, 'hora_inicio' => '08:00', 'hora_fim' => '12:00', 'tipo_id' => $tipo->id]);
        Mensagem::query()->create(['chave' => 'checkin', 'ativo' => false, 'corpo' => 'Oi']);
    });
    ($this->in)($this->b, fn () => Mensagem::query()->create(['chave' => 'checkin', 'corpo' => 'Do outro']));

    ($this->as)($this->a, $this->owner);
    $lista = ($this->api)('pacientes.lista', ['arquivadas' => false])->assertOk()->json();
    expect(array_column($lista['linhas'], 'nome'))->toBe(['Ativa'])->and($lista['linhas'][0]['email'])->toBe('ativa@example.test')
        ->and($lista['atendimentos'])->toHaveCount(1);
    expect(array_column(($this->api)('pacientes.lista', ['arquivadas' => true])->json('linhas'), 'nome'))->toBe(['Arquivada']);

    $molde = ($this->api)('molde.carregar')->assertOk()->json();
    expect($molde['tipos'][0])->toMatchArray(['nome' => 'Retornos', 'cor' => '#336699'])
        ->and($molde['faixas'][0])->toMatchArray(['dia_semana' => 2, 'hora_inicio' => '08:00', 'tipo_id' => $molde['tipos'][0]['id']]);

    ($this->api)('mensagens.carregar')->assertOk()->assertExactJson([['chave' => 'checkin', 'ativo' => false, 'titulo' => null, 'corpo' => 'Oi', 'horario' => null]]);
    ($this->api)('mensagens.ler', ['chave' => 'checkin'])->assertOk()->assertJson(['corpo' => 'Oi']);
    expect(($this->api)('mensagens.ler', ['chave' => 'lembrete'])->assertOk()->getContent())->toBe('null');
});

it('o agendar da Operação abre embutido só na mesma origem', function () {
    ($this->as)($this->a, $this->owner);
    $embed = $this->get($this->url($this->a, '/operacao/form-nova-consulta?embed=1'))->assertOk();
    expect($embed->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($embed->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")
        ->and($embed->getContent())->toContain('var PERMITIDOS = [window.location.origin];');

    $normal = $this->get($this->url($this->a, '/operacao/form-nova-consulta'))->assertOk();
    expect($normal->headers->get('X-Frame-Options'))->toBe('DENY')->and($normal->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
    expect($this->get($this->url($this->a, '/operacao/form-orcamento?embed=1'))->headers->get('X-Frame-Options'))->toBe('DENY');
});

// AC02a: lista e cadastro de paciente.

it('cadastra paciente com as regras da tela, e-mail cifrado e acesso ao app bloqueado', function () {
    ($this->as)($this->a, $this->owner);
    $id = ($this->api)('pacientes.inserir', ['nome' => '  Paciente   Nova ', 'email' => ' Nova@Example.TEST ', 'whatsapp' => '(11) 99999-0000', 'nascimento' => '1990-05-20'])
        ->assertOk()->json('id');

    ($this->in)($this->a, function () use ($id) {
        $p = Paciente::query()->findOrFail($id);
        expect($p->nome)->toBe('Paciente Nova')->and($p->email)->toBe('nova@example.test')->and($p->whatsapp)->toBe('(11) 99999-0000')
            ->and($p->nascimento)->toBe('1990-05-20')->and($p->app_liberado)->toBeFalse()->and($p->arquivada)->toBeFalse()
            ->and($p->getRawOriginal('email'))->not->toContain('nova@example.test')
            ->and($p->email_hash)->not->toBe(hash('sha256', 'nova@example.test'));
    });
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.paciente.cadastrada', 'resource_id' => $id]);

    // Mesmo e-mail (outra caixa) no mesmo cliente: a mensagem do legado.
    ($this->api)('pacientes.inserir', ['nome' => 'Outra', 'email' => 'NOVA@example.test'])->assertStatus(422)
        ->assertJson(['erro' => 'Já existe uma paciente com este e-mail. Se ela foi arquivada, encontre-a em Pacientes, no filtro Arquivadas, e reative.']);
    // Em outro cliente, o mesmo e-mail pode.
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('pacientes.inserir', ['nome' => 'Outra Clínica', 'email' => 'nova@example.test'], $this->b)->assertOk();
});

it('recusa cadastro torto com as mensagens da tela', function (array $dados, string $erro) {
    ($this->as)($this->a, $this->owner);
    ($this->api)('pacientes.inserir', $dados + ['nome' => 'Paciente Teste', 'email' => 'teste@example.test'])->assertStatus(422)->assertJson(['erro' => $erro]);
})->with([
    'nome curto' => [['nome' => ' Ab '], 'Informe o nome completo (mínimo de 3 letras).'],
    'e-mail' => [['email' => 'sem-arroba'], 'Informe um e-mail válido.'],
    'whatsapp' => [['whatsapp' => '1234'], 'O WhatsApp deve ter de 10 a 13 números, com DDD.'],
    'data inválida' => [['nascimento' => '2001-02-30'], 'Informe uma data de nascimento válida.'],
    'data futura' => [['nascimento' => '2999-01-01'], 'A data de nascimento não pode ser no futuro.'],
    'tipo errado' => [['nome' => ['x']], 'Pedido inválido'],
]);

it('arquiva e reativa; a lista separa ativas e arquivadas; só quem gerencia grava', function () {
    $id = ($this->in)($this->a, fn () => ($this->paciente)('Paciente Teste', 'teste@example.test')->id);
    ($this->as)($this->a, $this->owner);

    ($this->api)('pacientes.arquivar', ['id' => $id])->assertOk()->assertExactJson(['ok' => true]);
    expect(($this->api)('pacientes.lista', ['arquivadas' => false])->json('linhas'))->toBe([])
        ->and(array_column(($this->api)('pacientes.lista', ['arquivadas' => true])->json('linhas'), 'id'))->toBe([$id]);
    ($this->api)('pacientes.reativar', ['id' => $id])->assertOk();
    expect(array_column(($this->api)('pacientes.lista', ['arquivadas' => false])->json('linhas'), 'id'))->toBe([$id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.paciente.arquivada', 'resource_id' => $id]);

    // Paciente de outro cliente não é achada.
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('pacientes.arquivar', ['id' => $id], $this->b)->assertNotFound();

    // Enfermagem vê, mas não cadastra nem arquiva; Recepção e Médico(a) cadastram.
    ($this->as)($this->a, $this->member($this->a, 'nurse'));
    ($this->api)('pacientes.lista')->assertOk();
    ($this->api)('pacientes.inserir', ['nome' => 'Xyz Teste', 'email' => 'x@example.test'])->assertForbidden();
    ($this->api)('pacientes.arquivar', ['id' => $id])->assertForbidden();
    ($this->as)($this->a, $this->member($this->a, 'reception'));
    ($this->api)('pacientes.inserir', ['nome' => 'Xyz Teste', 'email' => 'x@example.test'])->assertOk();
    ($this->as)($this->a, $this->member($this->a, 'doctor'));
    ($this->api)('pacientes.inserir', ['nome' => 'Yzw Teste', 'email' => 'y@example.test'])->assertOk();
});

it('tipos de acompanhamento do filtro da lista, só do cliente', function () {
    ($this->in)($this->a, fn () => TipoAcompanhamento::query()->create(['nome' => 'Emagrecimento', 'ordem' => 1]));
    ($this->in)($this->b, fn () => TipoAcompanhamento::query()->create(['nome' => 'De outro']));
    ($this->as)($this->a, $this->owner);
    $tipos = ($this->api)('tiposAcompanhamento.carregar')->assertOk()->json();
    expect($tipos)->toHaveCount(1)->and($tipos[0])->toMatchArray(['nome' => 'Emagrecimento', 'arquivado' => false, 'ordem' => 1]);

    $this->get($this->url($this->a, '/operacao/acompanhamento/painel/pacientes/nova'))->assertOk()->assertSee('<div id="acompanhamento"></div>', false);
});
