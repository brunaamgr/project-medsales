<?php

use App\Modules\PreAnamnese\Anexos;
use App\Modules\PreAnamnese\Conferencia;
use App\Modules\PreAnamnese\Envio;
use App\Modules\PreAnamnese\Models\Arquivo;
use App\Modules\PreAnamnese\Models\Resposta;
use App\Modules\PreAnamnese\Models\Versao;
use App\Modules\PreAnamnese\Perguntas;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// PN01 (ADR 0014): pré-anamnese copiada da produção. Formulário público no endereço do cliente,
// Respostas na Operação com o login do sistema. Dados fictícios.

beforeEach(function () {
    Storage::fake('local');
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $tenant) {
        $this->enableOperacao($tenant, 'mychelle');
        $this->enablePreAnamnese($tenant);
    }
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->as = function ($tenant, $user) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($tenant, $user);
    };
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pre-anamnese/api'), ['acao' => $acao, 'dados' => $dados]);

    $this->perguntas = [
        'versao' => 1, 'titulo_form' => 'Pré anamnese',
        'pagina' => ['intro' => "Linha um\nLinha <dois>", 'rodape' => 'Registro 0000', 'site' => 'https://clinica.example'],
        'sucesso' => ['titulo' => 'Recebemos', 'texto' => 'Obrigada.', 'assinatura' => 'Até breve.'],
        'etapas' => [
            ['id' => 'dados', 'tipo' => 'dados_pessoais', 'campos' => [
                ['id' => 'nome', 'tipo' => 'text', 'required' => true],
                ['id' => 'cpf', 'tipo' => 'cpf', 'required' => true],
                ['id' => 'nascimento', 'tipo' => 'data'],
            ]],
            ['id' => 'p01', 'tipo' => 'pergunta', 'num' => '01', 'label' => 'O que incomoda?', 'campos' => [
                ['id' => 'incomodo', 'tipo' => 'checkbox', 'required' => true, 'erro_faltando' => 'Marque ao menos uma opção.', 'opcoes' => [['valor' => 'Dor'], ['valor' => 'Outro', 'condicional' => 'outro']]],
            ], 'condicionais' => ['outro' => ['id' => 'incomodo_outro', 'tipo' => 'text']]],
            ['id' => 'p02', 'tipo' => 'pergunta', 'num' => '02', 'label' => 'Terapia hormonal?', 'campos' => [
                ['id' => 'terapia_hormonal', 'tipo' => 'radio', 'required' => true, 'opcoes' => [['valor' => 'Sim'], ['valor' => 'Não']]],
            ]],
            ['id' => 'p03', 'tipo' => 'pergunta', 'num' => '03', 'label' => 'Exames', 'campos' => [
                ['id' => 'exames', 'tipo' => 'arquivos', 'categorias' => [['id' => 'laboratorio', 'label' => 'Laboratório', 'aceita' => 'image/*,application/pdf']]],
            ]],
            ['id' => 'revisao', 'tipo' => 'revisao'],
        ],
    ];
    $this->publicar = fn ($tenant, ?array $dados = null) => ($this->in)($tenant, fn () => Versao::query()->create([
        'numero' => (int) Versao::query()->max('numero') + 1, 'dados' => $dados ?? $this->perguntas,
    ]));
    $this->envio = fn ($tenant) => Envio::novo($tenant);
    $this->subir = fn ($tenant, string $envio, UploadedFile $arquivo, string $categoria = 'laboratorio') => $this->post(
        $this->url($tenant, '/pre-anamnese/arquivos'), ['arquivo' => $arquivo, 'categoria' => $categoria, 'envio' => $envio], ['Accept' => 'application/json'],
    );
    // Arquivo de verdade: o fake do Laravel informa o tipo pela extensão; aqui ele é lido do conteúdo.
    $this->arquivo = function (string $nome, string $conteudo): UploadedFile {
        $caminho = tempnam(sys_get_temp_dir(), 'pa');
        file_put_contents($caminho, $conteudo);

        return new UploadedFile($caminho, $nome, null, null, true);
    };
    $this->pdf = fn (string $nome = 'exame.pdf') => ($this->arquivo)($nome, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    $this->enviar = fn ($tenant, string $envio, array $respostas, string $nome = 'Maria Exemplo', string $cpf = '529.982.247-25') => $this->postJson(
        $this->url($tenant, '/pre-anamnese/enviar'), ['nome' => $nome, 'cpf' => $cpf, 'respostas' => $respostas, 'envio' => $envio],
    );
    $this->validas = ['incomodo' => ['Dor', 'Outro'], 'incomodo_outro' => 'Cólica', 'terapia_hormonal' => 'Não', 'nascimento' => '1990-05-10'];
});

it('abre o formulário público sem login, com as perguntas, a marca e a CSP da página', function () {
    ($this->publicar)($this->a);

    $r = $this->get($this->url($this->a, '/pre-anamnese'))->assertOk();
    $html = $r->getContent();
    expect($html)->toContain('window.PA_CONTEXTO')
        ->toContain('"envio":')
        ->toContain('Pré-Consulta | Alfa')
        ->toContain('Linha um<br>')->toContain('Linha &lt;dois&gt;')
        ->toContain('Registro 0000 · <a href="https://clinica.example"')
        ->toContain('/legado-preanamnese/form-render.js?m=')
        ->not->toContain('supabase');
    expect($r->headers->get('Content-Security-Policy'))->toContain("script-src 'self' 'nonce-")
        ->and($r->headers->get('X-Robots-Tag'))->toContain('noindex');
});

it('dá 404 no formulário e nas Respostas com a funcionalidade desligada', function () {
    $c = $this->tenant('gama');
    $this->enableOperacao($c, 'mychelle');
    $dono = $this->member($c, 'tenant_owner');

    $this->get($this->url($c, '/pre-anamnese'))->assertNotFound();
    $this->postJson($this->url($c, '/pre-anamnese/enviar'), [])->assertNotFound();
    ($this->as)($c, $dono);
    $this->get($this->url($c, '/operacao/pre-anamnese'))->assertNotFound();
});

it('recebe a pré-anamnese inteira: cifra CPF e respostas, guarda a versão e prende os anexos', function () {
    ($this->publicar)($this->a);
    $envio = ($this->envio)($this->a);
    $id = ($this->subir)($this->a, $envio, ($this->pdf)())->assertOk()->json('path');

    ($this->enviar)($this->a, $envio, [...$this->validas, 'exames' => [['path' => $id, 'nome' => 'trocado.exe', 'tamanho' => 1]], 'inventada' => 'x'])
        ->assertOk()->assertJson(['ok' => true]);

    ($this->in)($this->a, function () use ($id) {
        $r = Resposta::query()->sole();
        expect($r->nome)->toBe('Maria Exemplo')
            ->and($r->cpf)->toBe('529.982.247-25')
            ->and($r->versao)->toBe(1)
            ->and($r->respostas)->toMatchArray(['incomodo' => ['Dor', 'Outro'], 'incomodo_outro' => 'Cólica', 'terapia_hormonal' => 'Não', 'nascimento' => '1990-05-10'])
            ->and($r->respostas)->not->toHaveKey('inventada')
            ->and($r->respostas['exames'])->toBe([['categoria' => 'laboratorio', 'nome' => 'exame.pdf', 'path' => $id, 'tamanho' => $r->arquivos()->sole()->tamanho, 'tipo' => 'application/pdf']]);
        expect(Arquivo::query()->sole()->resposta_id)->toBe($r->id);
    });
    // No banco, CPF e respostas ficam cifrados.
    $bruto = Resposta::query()->getQuery()->first();
    expect($bruto->cpf)->not->toContain('529')
        ->and($bruto->respostas)->not->toContain('Cólica');
    $this->assertDatabaseHas('audit_logs', ['action' => 'preanamnese.resposta.recebida', 'tenant_id' => $this->a->id]);
});

it('confere nome, CPF, escolha obrigatória e formato das respostas com as mensagens da tela', function () {
    ($this->publicar)($this->a);
    $envio = ($this->envio)($this->a);

    ($this->enviar)($this->a, $envio, $this->validas, 'Maria')->assertStatus(422)->assertJson(['erro' => Conferencia::MSG_NOME]);
    ($this->enviar)($this->a, $envio, $this->validas, 'Maria Exemplo', '529.982')->assertStatus(422)->assertJson(['erro' => Conferencia::MSG_CPF_INCOMPLETO]);
    ($this->enviar)($this->a, $envio, $this->validas, 'Maria Exemplo', '529.982.247-26')->assertStatus(422)->assertJson(['erro' => Conferencia::MSG_CPF]);
    ($this->enviar)($this->a, $envio, [...$this->validas, 'incomodo' => []])->assertStatus(422)->assertJson(['erro' => 'Marque ao menos uma opção.']);
    ($this->enviar)($this->a, $envio, array_diff_key($this->validas, ['terapia_hormonal' => 1]))->assertStatus(422)->assertJson(['erro' => Conferencia::MSG_FALTANDO]);
    ($this->enviar)($this->a, $envio, [...$this->validas, 'terapia_hormonal' => 'Talvez'])->assertStatus(422)->assertJson(['erro' => Conferencia::MSG_INVALIDO]);
    ($this->enviar)($this->a, $envio, [...$this->validas, 'nascimento' => '2999-01-01'])->assertStatus(422);
    ($this->enviar)($this->a, 'abc.123.def', $this->validas)->assertStatus(422)->assertJson(['erro' => Conferencia::MSG_ENVIO]);

    // Detalhe de opção desmarcada não entra.
    ($this->enviar)($this->a, $envio, [...$this->validas, 'incomodo' => ['Dor']])->assertOk();
    expect(($this->in)($this->a, fn () => Resposta::query()->sole()->respostas))->not->toHaveKey('incomodo_outro');
});

it('recusa anexo grande demais, de tipo não aceito ou disfarçado (tipo lido do conteúdo)', function () {
    ($this->publicar)($this->a);
    $envio = ($this->envio)($this->a);

    ($this->subir)($this->a, $envio, UploadedFile::fake()->create('grande.pdf', 51 * 1024))->assertStatus(413)->assertJson(['erro' => Anexos::MSG_GRANDE]);
    ($this->subir)($this->a, $envio, ($this->arquivo)('foto.jpg', '<html><body><script>alert(1)</script></body></html>'))->assertStatus(415)->assertJson(['erro' => Anexos::MSG_TIPO]);
    ($this->subir)($this->a, $envio, ($this->pdf)(), 'categoria_inexistente')->assertStatus(422);
    ($this->subir)($this->a, 'envio.falso.x', ($this->pdf)())->assertStatus(422);

    expect(($this->in)($this->a, fn () => Arquivo::query()->count()))->toBe(0);
});

it('não prende anexo de outro envio nem id inventado', function () {
    ($this->publicar)($this->a);
    $outro = ($this->envio)($this->a);
    $alheio = ($this->subir)($this->a, $outro, ($this->pdf)())->json('path');

    ($this->enviar)($this->a, ($this->envio)($this->a), [...$this->validas, 'exames' => [['path' => $alheio], ['path' => str_repeat('0', 26)]]])->assertOk();

    ($this->in)($this->a, function () {
        expect(Resposta::query()->sole()->respostas)->not->toHaveKey('exames')
            ->and(Arquivo::query()->sole()->resposta_id)->toBeNull();
    });
});

it('isola os clientes: envio, respostas e anexos de um não aparecem no outro', function () {
    ($this->publicar)($this->a);
    ($this->publicar)($this->b);
    $envioA = ($this->envio)($this->a);
    $id = ($this->subir)($this->a, $envioA, ($this->pdf)())->json('path');
    ($this->enviar)($this->a, $envioA, [...$this->validas, 'exames' => [['path' => $id]]])->assertOk();

    // O envio assinado de A não vale no endereço de B.
    ($this->enviar)($this->b, $envioA, $this->validas)->assertStatus(422)->assertJson(['erro' => Conferencia::MSG_ENVIO]);

    $donoB = $this->member($this->b, 'tenant_owner');
    ($this->as)($this->b, $donoB);
    expect(($this->api)('lista', [], $this->b)->assertOk()->json('total'))->toBe(0);
    $idResposta = ($this->in)($this->a, fn () => Resposta::query()->sole()->id);
    ($this->api)('ficha', ['id' => $idResposta], $this->b)->assertNotFound();
    $this->get($this->url($this->b, "/operacao/pre-anamnese/arquivos/{$id}"))->assertNotFound();
});

it('lista com busca pelo nome sem acento ou CPF completo, em páginas', function () {
    ($this->publicar)($this->a);
    ($this->in)($this->a, function () {
        Resposta::query()->create(['nome' => 'João da Silva', 'cpf' => '111.444.777-35', 'respostas' => ['terapia_hormonal' => 'Sim', 'motivo1' => 'x'], 'versao' => 1]);
        foreach (range(1, 100) as $i) {
            Resposta::query()->create(['nome' => "Paciente {$i} Exemplo", 'cpf' => '529.982.247-25', 'respostas' => [], 'versao' => 1]);
        }
    });
    ($this->as)($this->a, $this->owner);

    $p1 = ($this->api)('lista')->assertOk()->json();
    expect($p1['total'])->toBe(101)->and($p1['respostas'])->toHaveCount(100)->and($p1['temMais'])->toBeTrue();
    $p2 = ($this->api)('lista', ['pagina' => 2])->json();
    expect($p2['respostas'])->toHaveCount(1)->and($p2['temMais'])->toBeFalse();

    $joao = ($this->api)('lista', ['busca' => 'joao'])->json('respostas');
    expect($joao)->toHaveCount(1)
        ->and($joao[0]['respostas'])->toBe(['terapia_hormonal' => 'Sim']);
    expect(($this->api)('lista', ['busca' => '11144477735'])->json('total'))->toBe(1)
        ->and(($this->api)('lista', ['busca' => '111.444.777-35'])->json('total'))->toBe(1)
        ->and(($this->api)('lista', ['busca' => '100%'])->json('total'))->toBe(0);
});

it('abre a ficha e os anexos com auditoria; anexo sai como download seguro', function () {
    ($this->publicar)($this->a);
    $envio = ($this->envio)($this->a);
    $id = ($this->subir)($this->a, $envio, ($this->pdf)())->json('path');
    ($this->enviar)($this->a, $envio, [...$this->validas, 'exames' => [['path' => $id]]])->assertOk();
    $resposta = ($this->in)($this->a, fn () => Resposta::query()->sole());
    ($this->as)($this->a, $this->owner);

    $ficha = ($this->api)('ficha', ['id' => $resposta->id])->assertOk()->json();
    expect($ficha)->toMatchArray(['nome' => 'Maria Exemplo', 'cpf' => '529.982.247-25', 'versao' => 1])
        ->and($ficha['respostas']['incomodo_outro'])->toBe('Cólica');
    $this->assertDatabaseHas('audit_logs', ['action' => 'preanamnese.resposta.vista', 'resource_id' => $resposta->id]);

    $ver = $this->get($this->url($this->a, "/operacao/pre-anamnese/arquivos/{$id}"))->assertOk();
    expect($ver->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($ver->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($ver->headers->get('Content-Security-Policy'))->toContain('sandbox');
    $baixar = $this->get($this->url($this->a, "/operacao/pre-anamnese/arquivos/{$id}?baixar=1"))->assertOk();
    expect($baixar->headers->get('Content-Disposition'))->toStartWith('attachment');
    $this->assertDatabaseHas('audit_logs', ['action' => 'preanamnese.arquivo.aberto', 'resource_id' => $id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'preanamnese.arquivo.baixado', 'resource_id' => $id]);

    // Anexo ainda solto (sem resposta) não abre.
    $solto = ($this->subir)($this->a, ($this->envio)($this->a), ($this->pdf)())->json('path');
    $this->get($this->url($this->a, "/operacao/pre-anamnese/arquivos/{$solto}"))->assertNotFound();
});

it('salva as perguntas como nova versão; as respostas guardam a versão em que foram dadas', function () {
    ($this->as)($this->a, $this->owner);
    expect(($this->api)('config')->assertOk()->json('dados'))->toBeNull();

    // O modelo mínimo do editor (tela vazia) salva.
    ($this->api)('config.salvar', ['dados' => Perguntas::MODELO_MINIMO])->assertOk()->assertJson(['numero' => 1]);
    ($this->api)('config.salvar', ['dados' => $this->perguntas])->assertOk()->assertJson(['numero' => 2]);
    expect(($this->api)('config')->json('dados.etapas.1.id'))->toBe('p01');
    $this->assertDatabaseHas('audit_logs', ['action' => 'preanamnese.perguntas.salvas', 'tenant_id' => $this->a->id]);

    $semCpf = $this->perguntas;
    $semCpf['etapas'][0]['campos'] = [['id' => 'nome', 'tipo' => 'text']];
    ($this->api)('config.salvar', ['dados' => $semCpf])->assertStatus(422)->assertJson(['erro' => 'A tela de dados precisa ter o nome e o CPF.']);
    $revisaoNoMeio = $this->perguntas;
    $revisaoNoMeio['etapas'][] = ['id' => 'p09', 'tipo' => 'pergunta', 'campos' => []];
    ($this->api)('config.salvar', ['dados' => $revisaoNoMeio])->assertStatus(422);
    $repetido = $this->perguntas;
    $repetido['etapas'][2]['campos'][0]['id'] = 'incomodo';
    ($this->api)('config.salvar', ['dados' => $repetido])->assertStatus(422);

    ($this->enviar)($this->a, ($this->envio)($this->a), $this->validas)->assertOk();
    expect(($this->in)($this->a, fn () => Resposta::query()->sole()->versao))->toBe(2);
});

it('aplica as permissões: recepção não abre, enfermagem só vê, médico edita', function () {
    ($this->publicar)($this->a);
    $recepcao = $this->member($this->a, 'reception');
    $enfermagem = $this->member($this->a, 'nurse');
    $medico = $this->member($this->a, 'doctor');

    ($this->as)($this->a, $recepcao);
    $this->get($this->url($this->a, '/operacao/pre-anamnese'))->assertForbidden();
    ($this->api)('lista')->assertForbidden();
    expect($this->get($this->url($this->a, '/operacao'))->getContent())->not->toContain('data-op-preanamnese');

    ($this->as)($this->a, $enfermagem);
    $pagina = $this->get($this->url($this->a, '/operacao/pre-anamnese'))->assertOk()->getContent();
    expect($pagina)->toContain('"podeEditar":false')->toContain('id="btnConfig" hidden')
        ->toContain('<a href="/operacao" class="topbar-back">← Voltar</a>');
    ($this->api)('lista')->assertOk();
    ($this->api)('config.salvar', ['dados' => $this->perguntas])->assertForbidden();

    ($this->as)($this->a, $medico);
    expect($this->get($this->url($this->a, '/operacao/pre-anamnese'))->getContent())->toContain('"podeEditar":true');
    ($this->api)('config.salvar', ['dados' => $this->perguntas])->assertOk();
});

it('o card do hub abre as Respostas no sistema quando a funcionalidade está ligada', function () {
    ($this->as)($this->a, $this->owner);
    $hub = $this->get($this->url($this->a, '/operacao'))->assertOk()->getContent();
    expect($hub)->toContain('<a class="card-hub" href="/operacao/pre-anamnese" data-op-preanamnese>')
        ->not->toContain('%%LINK_PREANAMNESE%%');
});

it('apaga os anexos soltos depois de 24 h e importa as perguntas por comando', function () {
    ($this->publicar)($this->a);
    $envio = ($this->envio)($this->a);
    $solto = ($this->subir)($this->a, $envio, ($this->pdf)())->json('path');
    $caminho = ($this->in)($this->a, fn () => Arquivo::query()->sole()->caminho);
    Storage::disk('local')->assertExists($caminho);

    $this->artisan('operacao:preanamnese-limpar')->assertSuccessful();
    Storage::disk('local')->assertExists($caminho);

    $this->travel(25)->hours();
    $this->artisan('operacao:preanamnese-limpar')->assertSuccessful();
    Storage::disk('local')->assertMissing($caminho);
    expect(($this->in)($this->a, fn () => Arquivo::query()->whereKey($solto)->exists()))->toBeFalse();

    $json = tempnam(sys_get_temp_dir(), 'pa');
    file_put_contents($json, json_encode($this->perguntas));
    $this->artisan('operacao:preanamnese-importar', ['tenant' => 'beta', 'arquivo' => $json])->assertSuccessful();
    @unlink($json);
    expect(($this->in)($this->b, fn () => Versao::atual()?->numero))->toBe(1)
        ->and(($this->in)($this->a, fn () => Versao::atual()?->numero))->toBe(1);
});

it('limita cada rota pública no próprio contador: muitos anexos não bloqueiam o envio', function () {
    ($this->publicar)($this->a);
    $envio = ($this->envio)($this->a);
    foreach (range(1, 12) as $i) {
        ($this->subir)($this->a, $envio, ($this->pdf)("exame-{$i}.pdf"))->assertOk();
    }
    ($this->enviar)($this->a, $envio, $this->validas)->assertOk();

    foreach (range(1, 9) as $i) {
        ($this->enviar)($this->a, $envio, $this->validas)->assertOk();
    }
    ($this->enviar)($this->a, $envio, $this->validas)->assertStatus(429);
});
