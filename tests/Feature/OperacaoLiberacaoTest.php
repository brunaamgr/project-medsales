<?php

use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Platform\SyncEntitlements;
use App\Core\Users\Models\User;

// OP11: liberação dos submódulos da Operação na plataforma, agrupada por linha (ADR 0018).

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $admin = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
    $this->post('http://admin.localhost/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);
    $this->state = fn ($tenant) => $this->context()->run($tenant, fn () => app(SyncEntitlements::class)->snapshot());
});

it('a página do cliente mostra a Operação por linha, com contador, marcar todos e aviso de duas linhas', function () {
    $this->enable($this->a, 'operacao', ['painel', 'entradas', 'pinhabel_painel']);

    $this->get("http://admin.localhost/clientes/{$this->a->public_id}")->assertOk()
        ->assertSeeInOrder(['Linha Mychelle', '2 de 12 liberados', 'Marcar todos', 'Entradas', 'Linha Pinhabel', '1 de 18 liberados', 'Injetáveis'])
        ->assertSee('Os cards precisam de Painel da Operação.')
        ->assertSee('Requer Injetáveis')
        ->assertSee('Este cliente tem mais de uma linha ligada.');

    $this->get("http://admin.localhost/clientes/{$this->b->public_id}")->assertOk()->assertDontSee('Este cliente tem mais de uma linha ligada.');
});

it('a página do módulo mostra uma linha por vez', function () {
    $this->get('http://admin.localhost/modulos/operacao')->assertOk()
        ->assertSee('Linha Mychelle')->assertSee('Linha Pinhabel')
        ->assertSee('Orçamentos em aberto')->assertDontSee('Fechamento Cirurgia');

    $this->get('http://admin.localhost/modulos/operacao?linha=pinhabel')->assertOk()
        ->assertSee('Fechamento Cirurgia')->assertSee('Painel Pinhabel: Injetáveis')->assertDontSee('Orçamentos em aberto');
});

it('liberar pela aba de uma linha não mexe no que o cliente tem da outra', function () {
    $this->enable($this->a, 'operacao', ['painel', 'entradas', 'saidas']);

    $pagina = (string) $this->get('http://admin.localhost/modulos/operacao?linha=pinhabel')->assertOk()->getContent();
    // O que ele tem da linha Mychelle vai escondido no formulário.
    expect($pagina)->toContain('name="tenants['.$this->a->public_id.'][features][]" value="operacao.entradas"');

    $linha = ['module' => 1, 'features' => ['operacao.painel', 'operacao.entradas', 'operacao.saidas', 'operacao.pinhabel_painel', 'operacao.pinhabel_entradas']];
    $conferencia = (string) $this->post('http://admin.localhost/modulos/operacao/liberacao', ['tenants' => [$this->a->public_id => $linha]])
        ->assertOk()->assertSee('Painel da Operação · Pinhabel')->assertDontSee('Entradas · Mychelle')->getContent();
    preg_match('/name="seen\['.$this->a->public_id.'\]" value="([a-f0-9]{64})"/', $conferencia, $seen);

    $this->put('http://admin.localhost/modulos/operacao/liberacao', ['tenants' => [$this->a->public_id => $linha], 'seen' => [$this->a->public_id => $seen[1]]])->assertRedirect();

    expect(($this->state)($this->a)['features'])->toEqualCanonicalizing(['operacao.painel', 'operacao.entradas', 'operacao.saidas', 'operacao.pinhabel_painel', 'operacao.pinhabel_entradas']);
});
