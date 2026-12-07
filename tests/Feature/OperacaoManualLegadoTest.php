<?php

// MC10: Manual Operacional copiado do legado (ADR 0012), com o texto ajustado ao SaaS.

beforeEach(function () {
    $this->syncAccess();
    $this->a = $this->tenant('alfa');
    $this->enableOperacao($this->a, 'mychelle');
    $this->as = function ($user) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($this->a, $user);
    };
    ($this->as)($this->member($this->a, 'tenant_owner'));
});

it('o Manual é o de produção, com o login do SaaS e sem planilha, nome da clínica ou pessoa', function () {
    $this->get($this->url($this->a, '/operacao/form-manual.html'))->assertOk()
        ->assertSee('<title>Manual Operacional · Alfa</title>', false)->assertSee('O painel da Alfa gerencia 4 grandes áreas:', false)
        ->assertSee('Cada pessoa entra com o próprio login e senha.')->assertSee('Como agendar uma consulta')->assertSee('Dúvidas frequentes')
        ->assertDontSee('planilha')->assertDontSee('Mychelle')->assertDontSee('mychelleamaral')->assertDontSee('Bruna')->assertDontSee('%%');
});

it('todo atalho "Abrir … →" das páginas copiadas leva a uma tela que existe', function () {
    $paginas = glob(app_path('Modules/Operacao/Legado/Paginas/*.html')) ?: [];
    $existentes = array_map(fn (string $p): string => basename($p), $paginas);
    foreach ($paginas as $arquivo) {
        preg_match_all('/href="(form-[a-z-]+\.html)(?:\?[^"]*)?"/', (string) file_get_contents($arquivo), $m);
        foreach ($m[1] as $alvo) {
            expect(in_array($alvo, $existentes, true))->toBeTrue(basename($arquivo).' aponta para '.$alvo);
        }
    }
    $this->get($this->url($this->a, '/operacao/form-manual'))->assertSee('href="form-orcamento.html">Abrir Orçamentos →', false);
});

it('o índice (#seção) rola na própria página, mesmo com o <base> das páginas copiadas', function () {
    $this->get($this->url($this->a, '/operacao/form-manual'))->assertSee('a[href^="#"]', false)->assertSee('history.replaceState(null,"",location.pathname+location.search+"#"+id)', false);
});

it('o Manual respeita a permissão da tela', function () {
    ($this->as)($this->member($this->a, 'reception'));
    $this->get($this->url($this->a, '/operacao/form-manual'))->assertOk();
    ($this->as)($this->member($this->a, 'patient'));
    $this->get($this->url($this->a, '/operacao/form-manual'))->assertNotFound();
});
