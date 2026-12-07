<?php

use App\Modules\Operacao\Models\Legado\Exame;

// MC06: Exames e Histórico Laboratório copiados do legado (ADR 0012).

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
    ($this->api)('cadastrarPaciente', ['nome' => 'Rita Moura']);
});

it('as duas telas são as de produção', function () {
    $resposta = $this->get($this->url($this->a, '/operacao/form-laboratorio'))->assertOk()->assertSee('<title>Laboratório · Alfa</title>', false)->assertDontSee('%%')->assertDontSee('supabase');
    expect((string) $resposta->headers->get('Content-Security-Policy'))->toContain("'unsafe-hashes'");
    $this->get($this->url($this->a, '/operacao/form-historico-laboratorio.html'))->assertOk()->assertSee('<title>Histórico Laboratório · Alfa</title>', false);
});

it('enviar, listar, editar e apagar exame, ligado à paciente', function () {
    $hoje = now(config('app.display_timezone'))->format('Y-m-d');
    ($this->api)('laboratorio', ['nome' => 'Rita Moura', 'exame' => 'Citologia', 'local' => 'Lab Centro', 'tipoAtendimento' => 'Particular'])->assertExactJson(['ok' => true]);
    ($this->api)('laboratorio', ['nome' => 'Sem Cadastro', 'exame' => 'X'])->assertStatus(422);

    $e = ($this->api)('listarLaboratorios')->assertJsonPath('total', 1)->json('laboratorios.0');
    expect($e)->toMatchArray(['dataEntrega' => $hoje, 'dataRetirada' => '', 'local' => 'Lab Centro', 'nome' => 'Rita Moura', 'exame' => 'Citologia', 'situacao' => 'Enviado']);
    expect(($this->in)($this->a, fn () => Exame::query()->sole()->paciente_codigo))->toBe('P0001');

    ($this->api)('atualizarLaboratorio', ['linha' => $e['linha'], 'situacao' => 'Retirado', 'dataRetirada' => '2027-01-20'])->assertExactJson(['ok' => true, 'linha' => $e['linha']]);
    ($this->api)('listarLaboratorios')->assertJsonPath('laboratorios.0.situacao', 'Retirado')->assertJsonPath('laboratorios.0.dataRetirada', '2027-01-20');
    ($this->api)('atualizarLaboratorio', ['linha' => $e['linha']])->assertStatus(422);
    ($this->api)('removerLaboratorio', ['linha' => $e['linha']])->assertJson(['ok' => true]);
    ($this->api)('removerLaboratorio', ['linha' => $e['linha']])->assertStatus(422);
});

it('isolamento e permissões: Exames é da Recepção; o Financeiro não vê', function () {
    ($this->api)('laboratorio', ['nome' => 'Rita Moura', 'exame' => 'Citologia']);
    $linha = ($this->api)('listarLaboratorios')->json('laboratorios.0.linha');

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarLaboratorios', [], $this->b)->assertExactJson(['laboratorios' => [], 'total' => 0]);
    ($this->api)('removerLaboratorio', ['linha' => $linha], $this->b)->assertStatus(422);

    ($this->as)($this->a, $this->member($this->a, 'reception'));
    ($this->api)('listarLaboratorios')->assertJsonPath('total', 1);
    ($this->as)($this->a, $this->member($this->a, 'finance'));
    $this->get($this->url($this->a, '/operacao/form-laboratorio'))->assertForbidden();
    ($this->api)('laboratorio', ['nome' => 'Rita Moura'])->assertForbidden();
});
