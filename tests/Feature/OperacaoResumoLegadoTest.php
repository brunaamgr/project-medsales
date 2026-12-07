<?php

use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;

// MC09: Resumo Financeiro copiado do legado (ADR 0012): só leitura.

beforeEach(function () {
    $this->syncAccess();
    $this->a = $this->tenant('alfa');
    $this->enableOperacao($this->a, 'mychelle');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->as = function ($user) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($this->a, $user);
    };
    $this->api = fn (string $acao, array $dados = []) => $this->postJson($this->url($this->a, '/operacao/api'), ['acao' => $acao, 'dados' => $dados]);

    // Perfil do cliente só com o Resumo Financeiro.
    $this->leitora = User::factory()->create();
    $this->context()->run($this->a, function () {
        $role = (new Role)->forceFill(['tenant_id' => $this->a->id, 'slug' => 'so_resumo', 'name' => 'Só Resumo', 'access_level' => 20]);
        $role->save();
        $role->permissions()->attach(Permission::query()->where('slug', 'operacao.resumo_financeiro.view')->sole()->id, ['scope' => 'tenant']);
        Membership::query()->create(['user_id' => $this->leitora->id, 'status' => 'active'])->assignRole($role);
    });

    ($this->as)($this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Lia Prado']);
    ($this->api)('novaConsulta', ['nome' => 'Lia Prado', 'idPaciente' => 'P0001', 'valorConsulta' => 400]);
    ($this->api)('recebimento', ['idServico' => 'CONS0001', 'idPaciente' => 'P0001', 'nome' => 'Lia Prado', 'valor' => 400, 'formaPagamento' => 'Pix']);
    ($this->api)('despesa', ['descricao' => 'Luz', 'categoria' => 'Estrutura e ocupação', 'valor' => 150]);
    ($this->api)('despesa', ['descricao' => 'Retirada', 'categoria' => 'Sócios e distribuição de lucros', 'valor' => 5000]);
});

it('a tela é a de produção, sem o nome da clínica nem do banco', function () {
    $resposta = $this->get($this->url($this->a, '/operacao/form-resumo-financeiro.html'))->assertOk()
        ->assertSee('<title>Resumo Financeiro · Alfa</title>', false)->assertDontSee('%%')->assertDontSee('Sicredi')->assertDontSee('Mychelle')
        ->assertDontSee('SENHA_RESUMO')->assertDontSee('Área restrita, digite a senha');
    preg_match("/'nonce-([^']+)'/", (string) $resposta->headers->get('Content-Security-Policy'), $n);
    preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/', (string) $resposta->getContent(), $inline);
    expect($inline[1])->each->toContain('nonce="'.$n[1].'"');
});

it('quem só tem o Resumo lê as cinco listas, sem as saídas dos sócios, e não grava nada', function () {
    ($this->as)($this->leitora);
    $this->get($this->url($this->a, '/operacao/form-resumo-financeiro'))->assertOk();

    ($this->api)('listarRecebimentos')->assertJsonPath('total', 1);
    ($this->api)('listarAgendamentos')->assertJsonPath('total', 1);
    ($this->api)('listarFechamentos', ['categoria' => 'Acompanhamento'])->assertOk();
    ($this->api)('listarVendaProdutos')->assertOk();
    ($this->api)('listarDespesas')->assertJsonPath('total', 1)->assertJsonPath('despesas.0.descricao', 'Luz');

    ($this->api)('despesa', ['descricao' => 'X', 'valor' => 1])->assertForbidden();
    ($this->api)('recebimento', ['idServico' => 'CONS0001', 'nome' => 'Lia Prado', 'valor' => 1])->assertForbidden();
    ($this->api)('novaConsulta', ['nome' => 'Lia Prado'])->assertForbidden();
    ($this->api)('removerAgendamento', ['linha' => 'x'])->assertForbidden();
    $this->get($this->url($this->a, '/operacao/form-entradas'))->assertForbidden();
});

it('a Recepção não abre o Resumo', function () {
    ($this->as)($this->member($this->a, 'reception'));
    $this->get($this->url($this->a, '/operacao/form-resumo-financeiro'))->assertForbidden();
    ($this->api)('listarDespesas')->assertForbidden();
});
