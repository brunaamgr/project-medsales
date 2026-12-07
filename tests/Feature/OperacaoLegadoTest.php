<?php

use App\Core\Audit\Models\AuditLog;
use App\Modules\Operacao\Legado\Telas;
use App\Modules\Operacao\Models\Legado\Catalogo;
use App\Modules\Operacao\Models\Legado\SubcategoriaDespesa;

// MC01: base da cópia da Operação do legado (ADR 0012): hub, Configurações e a porta do Op.callApi.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $tenant) {
        $this->enableOperacao($tenant, 'mychelle');
    }
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    // Troca de pessoa no meio do teste: sai da sessão anterior e entra pelo login do cliente.
    $this->as = function ($tenant, $user) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($tenant, $user);
    };
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/api'), ['acao' => $acao, 'dados' => $dados]);
});

it('o índice da Operação é o hub copiado, com a marca, o contexto e a CSP da página', function () {
    ($this->as)($this->a, $this->owner);
    $resposta = $this->get($this->url($this->a, '/operacao'))->assertOk()
        ->assertSee('Gestão Operacional')->assertSee('<title>Operação · Alfa</title>', false)
        ->assertSee('<base href="/operacao/">', false)->assertSee('window.OP_CONTEXTO', false)
        ->assertDontSee('%%')->assertDontSee('supabase')->assertDontSee('Mychelle');

    $csp = $resposta->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", (string) $csp, $nonce);
    expect($csp)->toContain("script-src 'self' 'nonce-")->not->toContain('unsafe-eval')->toContain("frame-ancestors 'none'")
        ->and($resposta->getContent())->toContain('<script nonce="'.$nonce[1].'">');

    // Todo <script> inline leva o nonce; os demais vêm de arquivo do próprio sistema.
    preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/', (string) $resposta->getContent(), $inline);
    expect($inline[1])->each->toContain('nonce="'.$nonce[1].'"');
    preg_match_all('/<script[^>]*\bsrc="([^"]+)"/', (string) $resposta->getContent(), $arquivos);
    expect($arquivos[1])->each(fn ($a) => $a->toStartWith('/legado-operacao/shared/')->toMatch('/[?&]m=[1-9][0-9]+$/'));
});

it('o contexto traz só as telas liberadas para a pessoa', function () {
    $recepcao = $this->member($this->a, 'reception');
    ($this->as)($this->a, $recepcao);
    $html = (string) $this->get($this->url($this->a, '/operacao'))->assertOk()->getContent();
    preg_match('/window\.OP_CONTEXTO = (\{.*?\});<\/script>/', $html, $m);
    $ctx = json_decode($m[1], true);

    expect($ctx['telas'])->toBe(['agendamentos', 'orcamentos', 'orcamentos_abertos', 'exames', 'manual'])
        ->and($ctx['equipeUrl'])->toBeNull()
        ->and($ctx['nome'])->toBe($recepcao->name);
    // Sem a permissão das Configurações, a engrenagem fica escondida.
    expect($html)->toContain('id="btnEngrenagem" style="display:none"');
});

it('cliente sem a Operação não abre o painel; a agenda e a ficha antigas não existem mais (MC12)', function () {
    $c = $this->tenant('gama');
    ($this->as)($c, $this->member($c, 'tenant_owner'));

    $this->get($this->url($c, '/operacao'))->assertNotFound();
    $this->get($this->url($c, '/operacao/form-orcamento'))->assertNotFound();
    $this->postJson($this->url($c, '/operacao/api'), ['acao' => 'getConfig'])->assertNotFound();
});

it('toda tela do hub está copiada; endereço desconhecido é 404 e a permissão da tela vale', function () {
    ($this->as)($this->a, $this->owner);
    foreach (Telas::TELAS as $tela) {
        $this->get($this->url($this->a, '/operacao/'.$tela['pagina'].'.html'))->assertOk()->assertDontSee('ainda está sendo trazida');
    }
    foreach (array_keys(Telas::PAGINAS_EXTRAS) as $pagina) {
        $this->get($this->url($this->a, '/operacao/'.$pagina))->assertOk()->assertDontSee('ainda está sendo trazida');
    }
    $this->get($this->url($this->a, '/operacao/index.html'))->assertRedirect($this->url($this->a, '/operacao'));
    $this->get($this->url($this->a, '/operacao/form-inexistente'))->assertNotFound();

    ($this->as)($this->a, $this->member($this->a, 'reception'));
    $this->get($this->url($this->a, '/operacao/form-entradas'))->assertForbidden();
});

it('catálogos: adicionar, listar, renomear e remover, separados por cliente', function () {
    ($this->as)($this->a, $this->owner);
    ($this->api)('servicoAdicionarItem', ['tipo' => 'tipos_consulta', 'item' => '  Retorno '])->assertOk()->assertJson(['ok' => true, 'item' => 'Retorno']);
    ($this->api)('servicoAdicionarItem', ['tipo' => 'tipos_consulta', 'item' => 'Check-Up'])->assertOk();
    ($this->api)('servicoAdicionarItem', ['tipo' => 'tipos_consulta', 'item' => 'Retorno'])->assertOk();
    ($this->api)('listarServicos', ['tipo' => 'tipos_consulta'])->assertExactJson(['itens' => ['Check-Up', 'Retorno'], 'tipo' => 'tipos_consulta', 'fonte' => 'catalogos']);

    ($this->api)('servicoRenomearItem', ['tipo' => 'tipos_consulta', 'antigo' => 'Retorno', 'novo' => 'Check-Up'])->assertStatus(422)->assertJson(['erro' => 'Já existe um item com esse nome']);
    ($this->api)('servicoRenomearItem', ['tipo' => 'tipos_consulta', 'antigo' => 'Retorno', 'novo' => 'Retorno 30 dias'])->assertJson(['ok' => true, 'atualizados' => 1]);
    ($this->api)('servicoRemoverItem', ['tipo' => 'tipos_consulta', 'item' => 'Check-Up'])->assertJson(['ok' => true, 'removidos' => 1]);
    ($this->api)('listarServicos', ['tipo' => 'tipos_consulta'])->assertJson(['itens' => ['Retorno 30 dias']]);
    ($this->api)('servicoAdicionarItem', ['tipo' => 'Tipos Consulta!', 'item' => 'X'])->assertStatus(422)->assertJson(['erro' => 'tipo e item obrigatórios']);

    // O outro cliente não vê nada.
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarServicos', ['tipo' => 'tipos_consulta'], $this->b)->assertJson(['itens' => []]);
    expect(($this->in)($this->b, fn () => Catalogo::query()->count()))->toBe(0)
        ->and(($this->in)($this->a, fn () => AuditLog::query()->where('action', 'like', 'operacao.catalogo.%')->count()))->toBe(5);
});

it('categorias de despesa com subcategorias, e apagar a categoria leva as subs', function () {
    ($this->as)($this->a, $this->owner);
    $cat = ($this->api)('cadastrarCategoriaDespesa', ['nome' => 'Marketing'])->assertOk()->json('id');
    ($this->api)('cadastrarCategoriaDespesa', ['nome' => 'Aluguel', 'ordem' => -1])->assertOk();
    $sub = ($this->api)('cadastrarSubcategoriaDespesa', ['categoriaId' => $cat, 'nome' => 'Anúncios'])->assertOk()->json('id');
    ($this->api)('atualizarSubcategoriaDespesa', ['id' => $sub, 'nome' => 'Anúncios online'])->assertJson(['ok' => true]);
    ($this->api)('atualizarCategoriaDespesa', ['id' => $cat, 'nome' => 'Marketing e redes'])->assertJson(['ok' => true]);

    ($this->api)('listarCatalogoDespesa')->assertExactJson(['categorias' => [
        ['id' => ($this->api)('listarCatalogoDespesa')->json('categorias.0.id'), 'nome' => 'Aluguel', 'ordem' => -1, 'naoOperacional' => false, 'subcategorias' => []],
        ['id' => $cat, 'nome' => 'Marketing e redes', 'ordem' => 0, 'naoOperacional' => false, 'subcategorias' => [['id' => $sub, 'nome' => 'Anúncios online', 'ordem' => 0]]],
    ]]);

    ($this->api)('cadastrarSubcategoriaDespesa', ['categoriaId' => 'inexistente', 'nome' => 'X'])->assertStatus(422);
    ($this->api)('removerCategoriaDespesa', ['id' => $cat])->assertJson(['ok' => true]);
    expect(($this->in)($this->a, fn () => SubcategoriaDespesa::query()->count()))->toBe(0);

    // Id de outro cliente não serve.
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    $outra = ($this->api)('cadastrarCategoriaDespesa', ['nome' => 'Da Beta'], $this->b)->json('id');
    ($this->as)($this->a, $this->owner);
    ($this->api)('atualizarCategoriaDespesa', ['id' => $outra, 'nome' => 'Invadida'])->assertStatus(422);
});

it('cliente sem categorias recebe o catálogo inicial do legado no servidor, uma vez só', function () {
    ($this->as)($this->a, $this->owner);
    $lista = ($this->api)('listarCatalogoDespesa')->assertOk()->json('categorias');
    $socios = collect($lista)->firstWhere('nome', 'Sócios e distribuição de lucros');

    expect($lista)->toHaveCount(22)
        ->and($lista[0]['nome'])->toBe('Pessoas, folha e benefícios')
        ->and(collect($lista)->sum(fn ($c) => count($c['subcategorias'])))->toBe(317)
        ->and($socios['naoOperacional'])->toBeTrue()
        ->and(collect($lista)->where('naoOperacional', true))->toHaveCount(1);

    ($this->api)('listarCatalogoDespesa')->assertJsonCount(22, 'categorias');
    expect(($this->in)($this->b, fn () => SubcategoriaDespesa::query()->count()))->toBe(0);
});

it('configurações: padrão do legado, gravar e recusar chave desconhecida', function () {
    ($this->as)($this->a, $this->owner);
    ($this->api)('getConfig')->assertExactJson(['dia_corte_cartao' => '8']);
    ($this->api)('setConfig', ['chave' => 'dia_corte_cartao', 'valor' => '12'])->assertJson(['ok' => true, 'valor' => '12']);
    ($this->api)('setConfig', ['chave' => 'agenda_emails', 'valor' => 'time@clinica.example'])->assertOk();
    ($this->api)('getConfig')->assertExactJson(['dia_corte_cartao' => '12', 'agenda_emails' => 'time@clinica.example']);
    ($this->api)('setConfig', ['chave' => 'qualquer', 'valor' => '1'])->assertStatus(422);

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('getConfig', [], $this->b)->assertExactJson(['dia_corte_cartao' => '8']);
});

it('sem a permissão das Configurações só lê; ação que não existe responde com erro', function () {
    ($this->as)($this->a, $this->member($this->a, 'reception'));
    ($this->api)('listarServicos', ['tipo' => 'produtos'])->assertOk();
    ($this->api)('getConfig')->assertOk();
    ($this->api)('servicoAdicionarItem', ['tipo' => 'produtos', 'item' => 'X'])->assertForbidden()->assertJson(['erro' => 'Você não tem permissão para isso.']);
    ($this->api)('setConfig', ['chave' => 'dia_corte_cartao', 'valor' => '1'])->assertForbidden();
    ($this->api)('listarRecebimentos')->assertForbidden();
    ($this->api)('apagarTudo')->assertStatus(422)->assertJson(['erro' => 'Ação ainda não disponível no sistema: apagarTudo']);
    $this->postJson($this->url($this->a, '/operacao/api'), ['acao' => ['x']])->assertStatus(422);

    // Quem não tem tela nenhuma do painel não usa a porta.
    ($this->as)($this->a, $this->member($this->a, 'patient'));
    ($this->api)('getConfig')->assertForbidden();
});

it('o hub recebe vazio de estoque e recebimentos até os cards deles', function () {
    ($this->as)($this->a, $this->owner);
    ($this->api)('alertasEstoque')->assertExactJson(['ok' => true, 'totalProdutos' => 0, 'vermelho' => 0, 'amarelo' => 0, 'itensVermelho' => [], 'itensAmarelo' => []]);
    ($this->api)('listarRecebimentos', ['limit' => 5000])->assertExactJson(['recebimentos' => [], 'total' => 0]);
});

it('os arquivos copiados não levam segredo nem o Supabase', function () {
    $arquivos = [...glob(public_path('legado-operacao/shared/*.{js,css}'), GLOB_BRACE) ?: [], ...glob(app_path('Modules/Operacao/Legado/Paginas/*.html')) ?: []];
    expect($arquivos)->not->toBeEmpty();

    foreach ($arquivos as $arquivo) {
        $conteudo = (string) file_get_contents($arquivo);
        expect($conteudo)->not->toMatch('/supabase\.co|createClient|eyJ[A-Za-z0-9_-]{20,}|SENHA_BOOTSTRAP|<removido>|@supabase|mychelle/i', basename($arquivo));
        // Célula vazia mostra "—" (no legado aparecia uma vírgula).
        expect($conteudo)->not->toMatch("/textContent\s*=\s*',';|\|\| ','[\s),;}\]]|[?:]\s*','\s*[:),;}\]]|cel\(','/", basename($arquivo));
    }
});

it('as telas da agenda e da ficha antigas saíram (MC12)', function () {
    ($this->as)($this->a, $this->owner);
    foreach (['/operacao/agenda', '/operacao/agenda/nova', '/operacao/cadastros', '/operacao/campos', '/pacientes'] as $rota) {
        $this->get($this->url($this->a, $rota))->assertNotFound();
    }
    // O Início leva ao hub copiado.
    $this->enableFeatures($this->a, 'core.inicio_atalhos');
    $this->get($this->url($this->a, '/'))->assertOk()->assertSee('Gestão Operacional');
});
