<?php

use App\Core\Users\Models\Membership;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Pacientes;
use App\Modules\Operacao\Pinhabel\Models\Catalogo;
use App\Modules\Operacao\Pinhabel\Models\Paciente;
use App\Modules\Operacao\Pinhabel\Models\Pessoa;

// PB02 (ADR 0015): Configurações, pacientes e operadoras da Operação da Pinhabel.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->contexto = function (string $html): array {
        preg_match('/window\.OP_CONTEXTO = (\{.*?\});<\/script>/', $html, $m);

        return json_decode($m[1], true);
    };
});

it('adiciona, lista, renomeia e remove itens de catálogo como o legado', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('catalogoAdicionarItem', ['tipo' => 'tipos_consulta', 'item' => 'Retorno', 'valor' => '250'])->assertOk()->assertJson(['ok' => true, 'adicionado' => 'Retorno']);
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'tipos_consulta', 'item' => ' retorno '])->assertStatus(422)->assertJson(['erro' => 'item já existe']);
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'xpto', 'item' => 'A'])->assertStatus(422)->assertJson(['erro' => 'tipo desconhecido']);
    ($this->api)('listarCatalogo', ['tipo' => 'tipos_consulta'])->assertOk()
        ->assertJson(['ok' => true, 'itens' => ['Retorno'], 'valores' => ['Retorno' => 250], 'protegidos' => []]);

    ($this->api)('catalogoRenomearItem', ['tipo' => 'tipos_consulta', 'de' => 'Retorno', 'para' => 'Retorno 30 dias'])->assertOk()->assertJson(['renomeado' => 'Retorno 30 dias']);
    ($this->api)('catalogoRemoverItem', ['tipo' => 'tipos_consulta', 'item' => 'retorno 30 dias'])->assertOk()->assertJson(['removido' => 'retorno 30 dias']);
    expect(Catalogo::query()->count())->toBe(0);

    // Hospitais ficam na tabela própria; tipo desconhecido lista vazio.
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'hospitais', 'item' => 'Hospital Exemplo'])->assertOk();
    ($this->api)('listarCatalogo', ['tipo' => 'hospitais'])->assertJson(['itens' => ['Hospital Exemplo']]);
    ($this->api)('listarCatalogo', ['tipo' => 'nada'])->assertJson(['ok' => true, 'itens' => []]);
});

it('protege os itens que o sistema usa pelo nome', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'formas_pagamento', 'item' => 'Crédito'])->assertOk();
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'formas_pagamento', 'item' => 'Pix Itaú'])->assertOk();

    ($this->api)('listarCatalogo', ['tipo' => 'formas_pagamento'])->assertJson(['protegidos' => ['Crédito']]);
    ($this->api)('catalogoRemoverItem', ['tipo' => 'formas_pagamento', 'item' => 'crédito'])
        ->assertStatus(422)->assertJson(['erro' => 'Esse item é usado pelo sistema e não pode ser excluído.']);
    ($this->api)('catalogoRenomearItem', ['tipo' => 'formas_pagamento', 'de' => 'Crédito', 'para' => 'Cartão'])
        ->assertStatus(422)->assertJson(['erro' => 'Esse item é usado pelo sistema e não pode ser renomeado.']);
    ($this->api)('catalogoRemoverItem', ['tipo' => 'formas_pagamento', 'item' => 'Pix Itaú'])->assertOk();
});

it('edita preço e tamanhos do produto', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'produtos', 'item' => 'Cinta'])->assertOk();

    ($this->api)('catalogoEditarProduto', ['nome' => 'cinta', 'valor' => '89.9', 'numeracoes' => 'P, M ,G,'])->assertOk()
        ->assertJson(['ok' => true, 'produto' => 'cinta', 'numeracoes' => 'P,M,G']);
    ($this->api)('listarCatalogo', ['tipo' => 'produtos'])->assertJson(['itens' => ['Cinta'], 'valores' => ['Cinta' => 89.9], 'numeracoes' => ['Cinta' => ['P', 'M', 'G']]]);
    ($this->api)('catalogoEditarProduto', ['nome' => 'Nada'])->assertStatus(422)->assertJson(['erro' => 'produto não encontrado: Nada']);
});

it('grava, lista e remove os e-mails da agenda', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('salvarEmailAgenda', ['nome' => 'Recepção', 'email' => 'Recepcao@Exemplo.com'])->assertOk()->assertJson(['criado' => true]);
    ($this->api)('salvarEmailAgenda', ['nome' => 'Recepção 2', 'email' => 'recepcao@exemplo.com'])->assertOk()->assertJson(['atualizado' => true]);
    ($this->api)('salvarEmailAgenda', ['email' => 'sem-arroba'])->assertStatus(422)->assertJson(['erro' => 'e-mail inválido']);
    ($this->api)('listarEmailsAgenda')->assertOk()->assertExactJson(['emails' => [['nome' => 'Recepção 2', 'email' => 'recepcao@exemplo.com', 'ativo' => true]]]);
    ($this->api)('listarCatalogo', ['tipo' => 'emails_agenda'])->assertJson(['itens' => ['recepcao@exemplo.com']]);
    ($this->api)('removerEmailAgenda', ['email' => 'RECEPCAO@exemplo.com'])->assertOk();
    ($this->api)('listarEmailsAgenda')->assertExactJson(['emails' => []]);
});

it('carrega o catálogo de despesas da Pinhabel uma vez e mexe em categorias e subcategorias', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('listarCatalogoDespesa')->assertJson(['categorias' => [], 'total_esperado' => 22, 'completo' => false]);
    ($this->api)('seedCatalogoDespesa')->assertJson(['cat_inseridas' => 22, 'subs_inseridas' => 317]);
    ($this->api)('seedCatalogoDespesa')->assertJson(['cat_inseridas' => 0, 'subs_inseridas' => 0]);

    $lista = ($this->api)('listarCatalogoDespesa')->assertJson(['completo' => true, 'nao_operacionais' => ['Sócios e distribuição de lucros']])->json('categorias');
    expect($lista[0]['nome'])->toBe('Pessoas, folha e benefícios')
        ->and($lista[3]['subs'][16]['nome'])->toBe('Implantes/próteses e dispositivos');

    $id = ($this->api)('cadastrarCategoriaDespesa', ['nome' => 'Nova categoria'])->assertOk()->json('id');
    ($this->api)('cadastrarCategoriaDespesa', ['nome' => 'nova categoria'])->assertJson(['id' => $id, 'jaExistia' => true]);
    $sub = ($this->api)('cadastrarSubcategoriaDespesa', ['categoria_id' => $id, 'nome' => 'Sub'])->assertOk()->json('id');
    ($this->api)('atualizarSubcategoriaDespesa', ['id' => $sub, 'nome' => 'Sub 2'])->assertJson(['renomeado' => 'Sub 2']);
    ($this->api)('removerCategoriaDespesa', ['id' => $id])->assertOk();
    expect(collect(($this->api)('listarCatalogoDespesa')->json('categorias'))->pluck('nome'))->not->toContain('Nova categoria');
});

it('cadastra paciente com nome padronizado, código P e aviso de telefone repetido', function () {
    $this->login($this->a, $this->owner);

    ($this->api)('cadastrarPaciente', ['nome' => 'ab'])->assertStatus(422)->assertJson(['erro' => 'nome inválido']);
    ($this->api)('cadastrarPaciente', ['nome' => 'Paciente Exemplo'])->assertStatus(422)->assertJson(['erro' => 'telefone obrigatório (com DDD)']);

    ($this->api)('cadastrarPaciente', ['nome' => 'PACIENTE  DE exemplo,', 'telefone' => '(11) 90000-0001'])->assertOk()
        ->assertJson(['ok' => true, 'paciente' => 'Paciente de Exemplo', 'id_paciente' => 'P0001', 'operador' => $this->owner->name]);
    ($this->api)('cadastrarPaciente', ['nome' => 'paciente de exemplo', 'telefone' => '11900000009'])->assertStatus(422)->assertJson(['erro' => 'paciente já existe']);

    // Mesmo telefone: avisa sem gravar; com confirmar_telefone grava.
    ($this->api)('cadastrarPaciente', ['nome' => 'Outra Pessoa', 'telefone' => '11 90000 0001'])->assertOk()
        ->assertExactJson(['ok' => false, 'duplicata_telefone' => true, 'paciente_existente' => 'Paciente de Exemplo', 'telefone' => '11 90000 0001']);
    ($this->api)('cadastrarPaciente', ['nome' => 'Outra Pessoa', 'telefone' => '11 90000 0001', 'confirmar_telefone' => true])->assertOk()->assertJson(['id_paciente' => 'P0002']);

    ($this->api)('listarPacientes')->assertExactJson(['ok' => true, 'pacientes' => ['Outra Pessoa', 'Paciente de Exemplo']]);

    // Dados pessoais criptografados no banco.
    $p = Paciente::query()->where('codigo', 'P0001')->firstOrFail();
    expect($p->getRawOriginal('telefone'))->not->toContain('90000');

    expect(Pacientes::tituloNome("ana-maria d'angelo DOS santos"))->toBe("Ana-Maria D'Angelo dos Santos");
});

it('marca consultora e painel de Gestão pela tela Operadoras e devolve no contexto', function () {
    $consultora = $this->member($this->a, 'reception');
    $this->login($this->a, $this->owner);
    $id = Membership::query()->where('user_id', $consultora->id)->value('public_id');

    $lista = ($this->api)('adminListarOperadores')->assertOk()->json('operadores');
    expect(collect($lista)->pluck('nome'))->toContain($consultora->name, $this->owner->name);
    expect(collect($lista)->firstWhere('nome', $this->owner->name)['admin'])->toBeTrue();

    ($this->api)('adminUpsertOperador', ['id' => $id, 'consultora' => $consultora->name, 'urlGestao' => 'https://evil.example.com'])
        ->assertStatus(422)->assertJson(['erro' => 'link de Gestão inválido (use um https de clinicapinhabel.com.br)']);
    ($this->api)('adminUpsertOperador', ['id' => $id, 'consultora' => $consultora->name, 'urlGestao' => 'https://painel.clinicapinhabel.com.br/'])->assertOk();
    // Sem link: preserva o atual.
    ($this->api)('adminUpsertOperador', ['id' => $id, 'consultora' => $consultora->name])->assertOk();

    $o = collect(($this->api)('listarOperadores')->json('operadores'))->firstWhere('nome', $consultora->name);
    expect($o)->toMatchArray(['consultora' => $consultora->name, 'urlGestao' => 'https://painel.clinicapinhabel.com.br/'])->not->toHaveKey('id');

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $consultora);
    $ctx = ($this->contexto)((string) $this->get($this->url($this->a, '/operacao/pinhabel'))->getContent());
    expect($ctx)->toMatchArray(['consultora' => $consultora->name, 'urlGestao' => 'https://painel.clinicapinhabel.com.br/', 'equipeUrl' => null])
        ->and($ctx['permissoes'])->not->toContain('configuracoes');
});

it('mostra a engrenagem a quem gerencia e recusa as mudanças a quem não gerencia', function () {
    $this->login($this->a, $this->owner);
    $ctx = ($this->contexto)((string) $this->get($this->url($this->a, '/operacao/pinhabel'))->getContent());
    expect($ctx['permissoes'])->toContain('configuracoes')->and($ctx['equipeUrl'])->not->toBeNull();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'reception'));
    ($this->api)('listarCatalogo', ['tipo' => 'locais'])->assertOk();
    ($this->api)('listarPacientes')->assertOk();
    ($this->api)('cadastrarPaciente', ['nome' => 'Paciente Exemplo', 'telefone' => '11900000001'])->assertOk();
    foreach (['catalogoAdicionarItem', 'catalogoRemoverItem', 'salvarEmailAgenda', 'cadastrarCategoriaDespesa', 'adminListarOperadores', 'adminUpsertOperador'] as $acao) {
        ($this->api)($acao, ['tipo' => 'locais', 'item' => 'X'])->assertForbidden();
    }
    expect(Pessoa::query()->count())->toBe(0);
});

it('cada clínica vê só os próprios cadastros e a página Cadastrar Paciente é a de produção', function () {
    $this->login($this->a, $this->owner);
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'locais', 'item' => 'Sala 1'])->assertOk();
    ($this->api)('cadastrarPaciente', ['nome' => 'Paciente Exemplo', 'telefone' => '11900000001'])->assertOk();
    $this->get($this->url($this->a, '/operacao/pinhabel/form-cadastrar-paciente.html'))->assertOk()
        ->assertSee('Cadastrar paciente')->assertDontSee('card PB02')->assertDontSee('data/catalogo.js');

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarCatalogo', ['tipo' => 'locais'], $this->b)->assertJson(['itens' => []]);
    ($this->api)('listarPacientes', [], $this->b)->assertExactJson(['ok' => true, 'pacientes' => []]);
    ($this->api)('cadastrarPaciente', ['nome' => 'Paciente Exemplo', 'telefone' => '11900000001'], $this->b)->assertOk()->assertJson(['id_paciente' => 'P0001']);
});
