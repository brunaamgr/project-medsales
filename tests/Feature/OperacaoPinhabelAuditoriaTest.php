<?php

use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use Illuminate\Support\Carbon;

// PB10 (ADR 0015): Auditoria e Guia da Operação da Pinhabel.

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-03 23:30', 'America/Sao_Paulo'));
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->trocar = function ($tenant, User $user): void {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($tenant, $user);
    };
});

afterEach(fn () => Carbon::setTestNow());

it('lista as ações da Operação no formato da tela, com filtros e limite', function () {
    $this->login($this->a, $this->owner);
    $chave = ($this->api)('despesa', ['beneficiario' => 'Fornecedor Exemplo', 'valor' => 100, 'forma_pagamento' => 'Pix'])->assertOk()->json('chave');
    $cg = ($this->api)('agendarCirurgia', [
        'paciente' => 'Ana Exemplo', 'data' => '2026-12-20', 'horario' => '07:00', 'hospital' => 'Hospital Exemplo', 'procedimento' => 'Procedimento Exemplo',
    ])->assertOk()->json('id_agendamento');

    Carbon::setTestNow(Carbon::parse('2026-12-04 00:30', 'America/Sao_Paulo'));
    ($this->api)('cancelarSaida', ['chave' => $chave])->assertOk();
    ($this->api)('criarPedidoCirurgia', ['paciente' => 'Bia Exemplo'])->assertOk();
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'procedimentos', 'item' => 'Procedimento Novo'])->assertOk();

    $itens = ($this->api)('listarAcoes')->assertOk()->json('itens');
    expect(array_column($itens, 'tipo'))->toBe(['Catálogo', 'Pedido Cirurgia', 'Saída', 'Agendamento', 'Saída'])
        ->and(array_column($itens, 'acao'))->toBe(['CRIAR', 'CRIAR', 'CANCELAR', 'CRIAR', 'CRIAR'])
        ->and($itens[2])->toMatchArray([
            'data_hora' => '2026-12-04T03:30:00.000+00:00', 'operador' => $this->owner->name,
            'referencia' => $chave.' · Fornecedor Exemplo', 'detalhes' => 'Campos: status',
        ])
        ->and($itens[0]['referencia'])->toBe('Procedimento Novo')
        ->and($itens[1]['referencia'])->toBe('PC0001 · Bia Exemplo')
        ->and($itens[3]['referencia'])->toBe($cg.' · Ana Exemplo');

    expect(array_column(($this->api)('listarAcoes', ['tipo' => 'Saída', 'acao' => 'CRIAR'])->json('itens'), 'referencia'))->toBe([$chave.' · Fornecedor Exemplo'])
        ->and(($this->api)('listarAcoes', ['busca' => 'ana exemplo'])->json('itens'))->toHaveCount(1)
        ->and(($this->api)('listarAcoes', ['dataInicio' => '2026-12-04'])->json('itens'))->toHaveCount(3)
        ->and(($this->api)('listarAcoes', ['dataFim' => '03/12/2026'])->json('itens'))->toHaveCount(2)
        ->and(($this->api)('listarAcoes', ['limite' => 2])->json('itens'))->toHaveCount(2);
});

it('só quem tem as Configurações vê a Auditoria; cada clínica vê a sua', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('criarPedidoCirurgia', ['paciente' => 'Ana Exemplo'])->assertOk();
    $this->get($this->url($this->a, '/operacao/pinhabel/form-auditoria.html'))->assertOk()->assertSee('Auditoria')->assertDontSee('card PB10');

    ($this->trocar)($this->a, $this->member($this->a, 'reception'));
    ($this->api)('listarAcoes')->assertForbidden();
    $this->get($this->url($this->a, '/operacao/pinhabel/form-auditoria.html'))->assertForbidden();

    ($this->trocar)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarAcoes', [], $this->b)->assertExactJson(['ok' => true, 'itens' => []]);
});

it('o Guia abre copiado e as imagens dele pedem login e a tela Guia', function () {
    $imagem = '/operacao/pinhabel/img-guia/crm-calendario.png';
    $this->login($this->a, $this->member($this->a, 'reception'));
    $this->get($this->url($this->a, '/operacao/pinhabel/form-guia.html'))->assertOk()
        ->assertSee('Guia da Operação')->assertSee('src="img-guia/crm-calendario.png"', false)->assertDontSee('card PB10');
    $this->get($this->url($this->a, $imagem))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get($this->url($this->a, '/operacao/pinhabel/img-guia/nao-existe.png'))->assertNotFound();
    $this->get($this->url($this->a, '/operacao/pinhabel/img-guia/..%2F..%2Fmodule.php'))->assertNotFound();
    $this->get('/legado-pinhabel/img-guia/crm-calendario.png')->assertNotFound();

    // Perfil sem a tela Guia.
    $sem = User::factory()->create();
    $this->context()->run($this->a, function () use ($sem) {
        $role = (new Role)->forceFill(['tenant_id' => $this->a->id, 'slug' => 'so_painel', 'name' => 'Só Painel cirúrgico', 'access_level' => 20]);
        $role->save();
        $role->permissions()->attach(Permission::query()->where('slug', 'operacao.pinhabel_painel_cirurgico.view')->sole()->id, ['scope' => 'tenant']);
        Membership::query()->create(['user_id' => $sem->id, 'status' => 'active'])->assignRole($role);
    });
    ($this->trocar)($this->a, $sem);
    $this->get($this->url($this->a, $imagem))->assertForbidden();

    // Sem login: vai para o login.
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->get($this->url($this->a, $imagem))->assertRedirect($this->url($this->a, '/login'));
});
