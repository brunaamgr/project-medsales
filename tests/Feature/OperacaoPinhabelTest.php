<?php

use App\Core\Modules\Exceptions\InvalidModuleManifest;
use App\Core\Modules\ModuleManifest;

// PB01 (ADR 0015): Operação da Pinhabel como módulo próprio, cópia congelada da produção dela.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'mychelle');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->contexto = function (string $html): array {
        preg_match('/window\.OP_CONTEXTO = (\{.*?\});<\/script>/', $html, $m);

        return json_decode($m[1], true);
    };
});

it('abre o hub copiado da Pinhabel em /operacao/pinhabel, com a marca, o contexto e a CSP', function () {
    $this->login($this->a, $this->owner);
    $resposta = $this->get($this->url($this->a, '/operacao/pinhabel'))->assertOk()
        ->assertSee('<title>Operação · Alfa</title>', false)
        ->assertSee('<base href="/operacao/pinhabel/">', false)
        ->assertSee('<a href="/" class="topbar-painel">← Painel</a>', false)
        ->assertSee('href="form-nova-consulta.html"', false)
        ->assertSee('href="painel-consultora"', false);

    $html = (string) $resposta->getContent();
    // Nada do legado que não pode vir: lista pública de pacientes, fontes externas, token, domínio antigo, marcadores.
    expect($html)->not->toContain('data/catalogo.js')->not->toContain('fonts.googleapis')->not->toContain('<removido>')
        ->not->toContain('operacaopinhabel.medsalesbr.com')->not->toContain('%%')
        ->toContain('/legado-pinhabel/shared/operacao.js?v=')->toContain('/legado-pinhabel/icons/icon-512.png?m=');

    $csp = (string) $resposta->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $csp, $nonce);
    expect($csp)->toContain("connect-src 'self'")->toContain("frame-ancestors 'none'")->not->toContain('googleapis');
    preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/', $html, $inline);
    expect($inline[1])->each->toContain('nonce="'.$nonce[1].'"');

    $ctx = ($this->contexto)($html);
    expect($ctx['nome'])->toBe($this->owner->name)
        ->and($ctx['apiUrl'])->toBe('/operacao/pinhabel/api')
        // A engrenagem (configuracoes) entra para quem gerencia as Configurações (PB02).
        ->and($ctx['permissoes'])->toContain('agendamento', 'cirurgica', 'injetaveis', 'estoque-injetaveis', 'pagamentos', 'configuracoes');
});

it('a recepção recebe só as chaves do perfil e não abre as outras telas', function () {
    $recepcao = $this->member($this->a, 'reception');
    $this->login($this->a, $recepcao);

    $ctx = ($this->contexto)((string) $this->get($this->url($this->a, '/operacao/pinhabel'))->assertOk()->getContent());
    expect($ctx['permissoes'])->toBe(['agendamento', 'guia']);

    $this->get($this->url($this->a, '/operacao/pinhabel/form-nova-consulta.html'))->assertOk()->assertSee('Agendar consulta')->assertDontSee('card PB03');
    $this->get($this->url($this->a, '/operacao/pinhabel/form-entradas'))->assertForbidden();
    $this->get($this->url($this->a, '/operacao/pinhabel/form-auditoria'))->assertForbidden();
    $this->get($this->url($this->a, '/operacao/pinhabel/form-nao-existe'))->assertNotFound();
    $this->get($this->url($this->a, '/operacao/pinhabel/index.html'))->assertRedirect('/operacao/pinhabel');
});

it('todas as telas do hub estão copiadas, no visual da Pinhabel', function () {
    $this->login($this->a, $this->owner);

    $this->get($this->url($this->a, '/operacao/pinhabel/form-guia'))->assertOk()
        ->assertSee('Guia da Operação')->assertDontSee('ainda está sendo trazida');
    $this->get($this->url($this->a, '/operacao/pinhabel/form-auditoria'))->assertOk()->assertDontSee('card PB10');
});

it('a API responde no formato do legado: ação não copiada e pedido inválido', function () {
    $this->login($this->a, $this->owner);

    $this->postJson($this->url($this->a, '/operacao/pinhabel/api'), ['acao' => 'aplicacaoMounjaro', 'dados' => []])
        ->assertStatus(422)->assertJson(['erro' => 'Ação ainda não disponível no sistema: aplicacaoMounjaro']);
    $this->postJson($this->url($this->a, '/operacao/pinhabel/api'), ['acao' => ['x']])
        ->assertStatus(422)->assertJson(['erro' => 'Pedido inválido']);
});

it('cada cliente vê só a própria Operação', function () {
    // Pinhabel não abre a Operação da Mychelle, e o contrário.
    $this->login($this->a, $this->owner);
    $this->get($this->url($this->a, '/operacao'))->assertNotFound();
    $this->get($this->url($this->a, '/'))->assertOk()->assertSee('Gestão Operacional')
        ->assertSee('href="'.route('operacao_pinhabel.home').'"', false);

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    $this->get($this->url($this->b, '/operacao/pinhabel'))->assertNotFound();
    $this->get($this->url($this->b, '/operacao'))->assertOk()->assertSee('<title>Operação · Beta</title>', false);
});

it('o JS servido não traz o token nem o endereço da API de produção', function () {
    $js = (string) file_get_contents(public_path('legado-pinhabel/shared/operacao.js'));

    expect($js)->toContain('OP_CONTEXTO')->toContain("'X-CSRF-TOKEN'")
        ->not->toContain('SCRIPT_KEY')->not->toContain('painel-operacao-deploy.vercel.app')->not->toContain('script.google.com');
});

it('o caminho próprio do módulo precisa ser simples', function () {
    expect(ModuleManifest::fromArray(['slug' => 'x', 'name' => 'X', 'url' => 'a/b'], '/tmp')->urlPrefix())->toBe('a/b')
        ->and(ModuleManifest::fromArray(['slug' => 'x', 'name' => 'X'], '/tmp')->urlPrefix())->toBe('x');
    ModuleManifest::fromArray(['slug' => 'x', 'name' => 'X', 'url' => '../fora'], '/tmp');
})->throws(InvalidModuleManifest::class);
