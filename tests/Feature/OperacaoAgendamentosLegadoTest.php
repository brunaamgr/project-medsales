<?php

use App\Modules\Operacao\Models\Legado\Configuracao;
use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\Paciente;

// MC02: tela Agendamentos copiada do legado (ADR 0012): pacientes, consultas e o recebimento lançado junto.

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

it('a tela Agendamentos é a de produção, com nonce, hash dos onclick e as regras da agenda do cliente', function () {
    ($this->in)($this->a, fn () => Configuracao::query()->create(['chave' => 'agenda_regras', 'valor' => json_encode([
        'tiposPorProfissional' => ['Dra. Exemplo' => ['Procedimento', 'Retorno']],
        'profissionalPadrao' => 'Dra. Exemplo', 'valorConsulta' => 500, 'valorReserva' => 'x',
    ])]));

    $resposta = $this->get($this->url($this->a, '/operacao/form-nova-consulta.html'))->assertOk()
        ->assertSee('Novo agendamento')->assertSee('<title>Agendamentos · Alfa</title>', false)->assertDontSee('%%')->assertDontSee('supabase');
    $html = (string) $resposta->getContent();
    $csp = (string) $resposta->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $csp, $nonce);

    preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/', $html, $inline);
    expect($inline[1])->toHaveCount(5)->each->toContain('nonce="'.$nonce[1].'"')
        ->and($csp)->toContain("'unsafe-hashes'")
        ->toContain("'sha256-".base64_encode(hash('sha256', 'resetar()', true))."'")
        ->toContain("'sha256-".base64_encode(hash('sha256', "location.href='index.html'", true))."'");

    preg_match('/window\.OP_CONTEXTO = (\{.*?\});<\/script>/', $html, $m);
    expect(json_decode($m[1], true)['agenda'])->toBe([
        'tiposPorProfissional' => ['Dra. Exemplo' => ['Procedimento', 'Retorno']],
        'profissionalPadrao' => 'Dra. Exemplo', 'valorConsulta' => 500, 'valorCheckup' => null, 'valorReserva' => null,
    ]);

    // Quem não tem a tela não abre.
    ($this->as)($this->a, $this->member($this->a, 'finance'));
    $this->get($this->url($this->a, '/operacao/form-nova-consulta'))->assertForbidden();
});

it('cadastrar paciente: código P####, mesma paciente sem acento não duplica, dados pessoais cifrados', function () {
    ($this->api)('cadastrarPaciente', ['nome' => 'José da Silva', 'cpf' => '529.982.247-25', 'celular' => '11999990000'])->assertExactJson(['ok' => true, 'id' => 'P0001', 'nome' => 'José da Silva']);
    ($this->api)('cadastrarPaciente', ['nome' => '  jose  DA silva '])->assertExactJson(['ok' => true, 'id' => 'P0001', 'nome' => 'José da Silva', 'ja_existia' => true]);
    ($this->api)('cadastrarPaciente', ['nome' => 'Ana Lima'])->assertJson(['id' => 'P0002']);
    ($this->api)('cadastrarPaciente', ['nome' => ' '])->assertStatus(422)->assertJson(['erro' => 'nome obrigatório']);

    $p = ($this->in)($this->a, fn () => Paciente::query()->where('codigo', 'P0001')->sole());
    expect($p->getRawOriginal('cpf'))->not->toContain('529')->and($p->getRawOriginal('celular'))->not->toContain('9999')
        ->and($p->cpf)->toBe('529.982.247-25')->and($p->cpf_hash)->not->toBeNull();

    ($this->api)('listarPacientes')->assertJsonPath('pacientes.0.nome', 'Ana Lima')->assertJsonPath('pacientes.1.id', 'P0001')->assertJsonPath('pacientes.1.cpf', '529.982.247-25');
});

it('códigos continuam do maior que já existe (dados importados)', function () {
    ($this->in)($this->a, fn () => Paciente::query()->create(['codigo' => 'P0041', 'nome' => 'Importada']));
    ($this->in)($this->a, fn () => Consulta::query()->create(['codigo' => 'CONS0120', 'paciente' => 'Importada', 'paciente_codigo' => 'P0041']));

    ($this->api)('cadastrarPaciente', ['nome' => 'Nova'])->assertJson(['id' => 'P0042']);
    ($this->api)('novaConsulta', ['nome' => 'Nova', 'idPaciente' => 'P0042', 'tipoConsulta' => 'Consulta'])->assertJson(['id' => 'CONS0121']);
    ($this->api)('novaConsulta', ['nome' => 'Nova', 'idPaciente' => 'P0042', 'tipoConsulta' => 'Acompanhamento'])->assertJson(['id' => 'SA0001']);
});

it('agendar, listar e atualizar como no legado', function () {
    ($this->api)('cadastrarPaciente', ['nome' => 'Maria Souza']);
    ($this->api)('novaConsulta', [
        'nome' => 'Maria Souza', 'dataConsulta' => '2027-03-10', 'horario' => '09:30', 'horarioFim' => '10:15', 'status' => 'Agendado',
        'tipoAtendimento' => 'Convênio', 'tipoConsulta' => 'Consulta', 'valorConsulta' => '750', 'reserva' => 'Reserva paga',
        'observacao' => 'Primeira vez', 'profissional' => 'Dra. Exemplo',
    ])->assertExactJson(['ok' => true, 'id' => 'CONS0001']);

    $ag = ($this->api)('listarAgendamentos')->assertJsonPath('total', 1)->json('agendamentos.0');
    expect($ag)->toMatchArray([
        'idConsulta' => 'CONS0001', 'idPaciente' => 'P0001', 'nome' => 'Maria Souza', 'data' => '2027-03-10', 'horario' => '09:30',
        'horarioFim' => '10:15', 'status' => 'Agendado', 'tipoAtendimento' => 'Convênio', 'valorConsulta' => 750,
        'reserva' => 'Reserva paga', 'profissional' => 'Dra. Exemplo', 'consultora' => $this->owner->name,
    ])->and($ag['dataAgendamento'])->toBe(now(config('app.display_timezone'))->format('Y-m-d'));
    // "Convênio" na tela é "Plano" no banco, como no legado.
    expect(($this->in)($this->a, fn () => Consulta::query()->sole()->tipo_atendimento))->toBe('Plano');

    ($this->api)('atualizarAgendamento', ['linha' => $ag['linha'], 'horario' => '11:00', 'observacao' => ''])->assertExactJson(['ok' => true, 'linha' => $ag['linha']]);
    ($this->api)('atualizarAgendamento', ['linha' => $ag['linha'], 'status' => 'Cancelado'])->assertOk();
    ($this->api)('listarAgendamentos')->assertJsonPath('agendamentos.0.horario', '11:00')->assertJsonPath('agendamentos.0.observacao', '')
        ->assertJsonPath('agendamentos.0.valorConsulta', 0);
    ($this->api)('atualizarAgendamento', ['linha' => $ag['linha']])->assertStatus(422)->assertJson(['erro' => 'nenhum campo pra atualizar']);

    // Paciente sem cadastro não agenda.
    ($this->api)('novaConsulta', ['nome' => 'Sem Cadastro'])->assertStatus(422)->assertJson(['erro' => 'paciente "Sem Cadastro" não está cadastrada com P####. Selecione no autocomplete ou cadastre antes de lançar.']);
});

it('recebimento do agendamento: crédito confirmado, outra forma com data futura aguardando, e remover', function () {
    ($this->api)('cadastrarPaciente', ['nome' => 'Clara Reis']);
    $base = ['idServico' => 'CONS0001', 'idPaciente' => 'P0001', 'nome' => 'Clara Reis', 'valor' => 300, 'tipoEntrada' => 'Reserva paga'];
    $futuro = now(config('app.display_timezone'))->addDays(5)->format('Y-m-d');

    ($this->api)('recebimento', [...$base, 'formaPagamento' => 'Cartão de crédito', 'data' => $futuro, 'numParcelas' => 3])->assertJson(['ok' => true, 'id' => 'RC0001', 'statusPagamento' => 'confirmado']);
    $pix = ($this->api)('recebimento', [...$base, 'formaPagamento' => 'Pix', 'data' => $futuro])->assertJson(['id' => 'RC0002', 'statusPagamento' => 'aguardando'])->json('linha');
    ($this->api)('recebimento', [...$base, 'formaPagamento' => 'Pix'])->assertJson(['statusPagamento' => 'confirmado']);
    ($this->api)('recebimento', [...$base, 'idServico' => ''])->assertStatus(422);

    ($this->api)('removerRecebimento', ['linha' => $pix])->assertExactJson(['ok' => true, 'linha' => $pix]);
    ($this->api)('removerRecebimento', ['linha' => $pix])->assertStatus(422);
});

it('cada cliente vê e altera só os próprios agendamentos', function () {
    ($this->api)('cadastrarPaciente', ['nome' => 'Paciente Alfa']);
    ($this->api)('novaConsulta', ['nome' => 'Paciente Alfa', 'tipoConsulta' => 'Consulta'])->assertOk();
    $linha = ($this->api)('listarAgendamentos')->json('agendamentos.0.linha');
    expect($linha)->toBeString()->toHaveLength(26);

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarAgendamentos', [], $this->b)->assertExactJson(['agendamentos' => [], 'total' => 0]);
    ($this->api)('listarPacientes', [], $this->b)->assertExactJson(['pacientes' => []]);
    ($this->api)('atualizarAgendamento', ['linha' => $linha, 'status' => 'Cancelado'], $this->b)->assertStatus(422);
    expect(($this->in)($this->a, fn () => Consulta::query()->sole()->status))->toBe('Agendada');
    // A sequência é por cliente.
    ($this->api)('cadastrarPaciente', ['nome' => 'Paciente Beta'], $this->b)->assertJson(['id' => 'P0001']);
});

it('permissões: o financeiro não abre a Agenda, mas pela tela de Entradas agenda e lança (como no legado); quem não tem tela nenhuma não usa', function () {
    ($this->as)($this->a, $this->member($this->a, 'finance'));
    $this->get($this->url($this->a, '/operacao/form-nova-consulta'))->assertForbidden();
    ($this->api)('novaConsulta', ['nome' => 'X'])->assertStatus(422);
    ($this->api)('listarPacientes')->assertOk();
    ($this->api)('recebimento', ['idServico' => 'CONS0001', 'idPaciente' => 'P0009', 'nome' => 'X', 'valor' => 10])->assertOk();

    ($this->as)($this->a, $this->member($this->a, 'patient'));
    ($this->api)('listarAgendamentos')->assertForbidden();
});

it('remover paciente pelo autocompletar só sem vínculos', function () {
    ($this->api)('cadastrarPaciente', ['nome' => 'Com Consulta']);
    ($this->api)('cadastrarPaciente', ['nome' => 'Sem Nada']);
    ($this->api)('novaConsulta', ['nome' => 'Com Consulta', 'idPaciente' => 'P0001']);

    ($this->api)('removerPaciente', ['codigo' => 'P0001', 'nome' => 'Com Consulta'])->assertStatus(422)
        ->assertJson(['erro' => 'Não dá pra apagar, paciente tem: 1 consulta(s). Se for pra remover mesmo, apague os vínculos primeiro.']);
    ($this->api)('removerPaciente', ['codigo' => 'P0002', 'nome' => 'Sem Nada'])->assertExactJson(['ok' => true]);
    ($this->api)('listarPacientes')->assertJsonCount(1, 'pacientes');
    ($this->api)('removerPaciente', [])->assertStatus(422);
});
