<?php

use App\Modules\Operacao\Legado\Telas;

// PC01: painel do cliente com menu lateral, caminho no topo, acesso rápido no Início e volta ao painel nas telas copiadas.

beforeEach(function () {
    $this->syncAccess();
    $this->a = $this->tenant('alfa');
    $this->enableOperacao($this->a, 'mychelle');
    $this->enablePreAnamnese($this->a);
    $this->enableAcompanhamento($this->a);
    $this->enableFeatures($this->a, 'core.inicio_atalhos');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->pagina = fn (string $tela) => '/operacao/'.Telas::TELAS[$tela]['pagina'].'"';
});

it('o hub da Operação volta ao painel principal pelo botão e pela marca', function () {
    $this->login($this->a, $this->owner);
    $html = (string) $this->get($this->url($this->a, '/operacao'))->assertOk()->getContent();

    expect($html)->toContain('<a href="/" class="topbar-back">← Painel</a>')
        ->toContain('<a href="/" class="brand" title="Ir para o painel principal">')
        ->not->toContain('%%INICIO_URL%%');
});

it('a dona vê o menu completo, o caminho e o acesso rápido a todas as telas', function () {
    $this->login($this->a, $this->owner);
    $resposta = $this->get($this->url($this->a, '/'))->assertOk()
        ->assertSee('Módulos')->assertSee('Gestão Operacional')->assertSee('Acompanhamento')->assertSee('Pré-anamnese')
        ->assertSee('Administração')->assertSee('Equipe')->assertSee('Identidade visual')->assertSee('Auditoria')
        ->assertSee('Minha senha')->assertSee('Acesso rápido')->assertSee('Áreas do sistema');

    $html = (string) $resposta->getContent();
    foreach (['agendamentos', 'orcamentos', 'exames', 'entradas', 'saidas', 'estoque', 'manual'] as $tela) {
        expect($html)->toContain(($this->pagina)($tela));
    }
    expect($html)->toContain('href="'.route('preanamnese.pagina').'"');

    // Telas internas mostram o caminho Início › Equipe › página.
    $this->get($this->url($this->a, '/perfis'))->assertOk()
        ->assertSeeInOrder(['aria-label="Caminho"', 'Início', 'Equipe', 'Perfis de acesso'], false);
});

it('a recepção vê só o que pode abrir no menu e no acesso rápido', function () {
    $recepcao = $this->member($this->a, 'reception');
    $this->login($this->a, $recepcao);
    $html = (string) $this->get($this->url($this->a, '/'))->assertOk()
        ->assertSee('Gestão Operacional')->assertDontSee('Administração')->assertDontSee('Identidade visual')
        ->getContent();

    foreach (['agendamentos', 'orcamentos', 'exames', 'manual'] as $tela) {
        expect($html)->toContain(($this->pagina)($tela));
    }
    foreach (['entradas', 'saidas', 'estoque', 'resumo_financeiro'] as $tela) {
        expect($html)->not->toContain(($this->pagina)($tela));
    }
});

it('sem a funcionalidade, o atalho e o item do menu somem', function () {
    $b = $this->tenant('beta');
    $this->enableOperacao($b, 'mychelle');
    $this->enableFeatures($b, 'core.inicio_atalhos');
    $this->login($b, $this->member($b, 'tenant_owner'));

    $this->get($this->url($b, '/'))->assertOk()->assertSee('Gestão Operacional')
        ->assertDontSee('Pré-anamnese')->assertDontSee('Acompanhamento');
});

it('o Acompanhamento recebe o endereço do painel principal', function () {
    $this->login($this->a, $this->owner);
    $html = (string) $this->get($this->url($this->a, '/operacao/acompanhamento/painel'))->assertOk()->getContent();

    expect($html)->toContain('"inicioUrl":"\/"');
});
