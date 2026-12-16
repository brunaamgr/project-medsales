<?php

use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Models\InjetavelProduto;
use App\Modules\Precificacao\Models\Registro;

// ADR 0021: Precificação. Cada linha do legado é um registro cifrado do cliente; a tela fala com ele pelo banco.js.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $t) {
        $this->enable($t, 'operacao', ['pinhabel_painel']);
        $this->enableExternos($t, 'precificacao');
    }
    $this->login($this->a, $this->member($this->a, 'tenant_owner', User::factory()->create(['name' => 'Pessoa Dona'])));
    $this->gravar = fn (string $tabela, array $corpo) => $this->call('POST', $this->url($this->a, "/precificacao/registros/{$tabela}"), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($corpo));
    $this->ler = fn (string $tabela) => $this->getJson($this->url($this->a, "/precificacao/registros/{$tabela}"))->assertOk();
});

it('a tela e o estoque saem limpos, sem chave, login ou nome de outra clínica', function () {
    $tela = (string) $this->get($this->url($this->a, '/precificacao'))->assertOk()->assertHeader('X-Frame-Options', 'DENY')->getContent();
    $estoque = (string) $this->get($this->url($this->a, '/precificacao/estoque'))->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->getContent();
    $scripts = implode('', array_map(fn (string $f): string => (string) file_get_contents($f), glob(public_path('legado-precificacao/*'))));
    expect($tela)->toContain('Alfa')->toContain('"podeRevisar":true');
    foreach ([$tela, $estoque, $scripts] as $texto) {
        expect($texto)->not->toContain('%%')->not->toContain('supabase.co')->not->toContain('eyJ')->not->toContain('Rodrigo')->not->toContain('signInWithPassword')->not->toContain('SEED_');
    }
});

it('insere, troca só os campos enviados e devolve o conteúdo igual, cifrado no banco', function () {
    $linha = ($this->gravar)('precificacao_servicos', ['acao' => 'inserir', 'linhas' => [['dados' => ['nome' => ' Consulta ', 'obs' => '', 'vazio' => new stdClass, 'lista' => []], 'ordem' => 0]]])->assertOk()->json('linhas.0');
    expect($linha['id'])->toHaveLength(36);
    ($this->gravar)('precificacao_servicos', ['acao' => 'gravar', 'linhas' => [['id' => $linha['id'], 'ordem' => 3]]])->assertOk();
    expect((string) ($this->ler)('precificacao_servicos')->assertJsonCount(1, 'linhas')->assertJsonPath('linhas.0.ordem', 3)->getContent())
        ->toContain('"nome":" Consulta ","obs":"","vazio":{},"lista":[]');
    ($this->gravar)('precificacao_servicos', ['acao' => 'alterar', 'chaves' => [$linha['id']], 'valores' => ['ordem' => 5, 'id' => 'outro']])->assertOk()->assertJsonPath('linhas.0.id', $linha['id']);
    ($this->gravar)('precificacao_servicos', ['acao' => 'inserir', 'linhas' => [['id' => $linha['id']]]])->assertConflict();
    $this->context()->run($this->a, fn () => expect((string) Registro::query()->sole()->getRawOriginal('dados'))->not->toContain('Consulta'));
});

it('na gravação em lote, manter não passa por cima do custo que já existe', function () {
    $produto = fn (string $id, int $custo) => ['produto_id' => $id, 'dados' => ['custo' => $custo]];
    ($this->gravar)('precificacao_produtos', ['acao' => 'gravar', 'linhas' => [$produto('p1', 10)]])->assertOk();
    ($this->gravar)('precificacao_produtos', ['acao' => 'gravar', 'manter' => true, 'linhas' => [$produto('p1', 0), $produto('p2', 7)]])->assertOk()->assertJsonCount(1, 'linhas');
    ($this->ler)('precificacao_produtos')->assertJsonPath('linhas.0.dados.custo', 10)->assertJsonPath('linhas.1.dados.custo', 7);
});

it('excluir leva junto o que depende da linha e recusa componente em uso', function () {
    foreach ([
        'operacao_insumos' => ['id' => 'i1', 'nome' => 'Seringa'],
        'operacao_insumo_apresentacoes' => ['id' => 'a1', 'insumo_id' => 'i1'],
        'operacao_insumo_produtos_fabricante' => ['id' => 'f1', 'apresentacao_id' => 'a1'],
        'operacao_suplemento_componentes' => ['id' => 'c1', 'nome' => 'Vitamina'],
        'operacao_suplementos' => ['id' => 's1', 'nome' => 'Pool'],
        'operacao_suplemento_composicao' => ['id' => 'k1', 'suplemento_id' => 's1', 'componente_id' => 'c1'],
    ] as $tabela => $linha) {
        ($this->gravar)($tabela, ['acao' => 'inserir', 'linhas' => [$linha]])->assertOk();
    }
    ($this->gravar)('operacao_insumos', ['acao' => 'excluir', 'chaves' => ['i1']])->assertOk();
    ($this->ler)('operacao_insumo_produtos_fabricante')->assertJsonCount(0, 'linhas');
    ($this->gravar)('operacao_suplemento_componentes', ['acao' => 'excluir', 'chaves' => ['c1']])->assertConflict();
    ($this->gravar)('operacao_suplementos', ['acao' => 'excluir', 'chaves' => ['s1']])->assertOk();
    ($this->gravar)('operacao_suplemento_componentes', ['acao' => 'excluir', 'chaves' => ['c1']])->assertOk();
});

it('recusa tabela fora da lista e corpo inválido', function () {
    $this->getJson($this->url($this->a, '/precificacao/registros/users'))->assertNotFound();
    ($this->gravar)('tenants', ['acao' => 'excluir', 'chaves' => ['1']])->assertNotFound();
    ($this->gravar)('precificacao_servicos', ['acao' => 'apagar_tudo'])->assertUnprocessable();
    ($this->gravar)('precificacao_servicos', ['acao' => 'inserir', 'linhas' => 'x'])->assertUnprocessable();
    ($this->gravar)('precificacao_config', ['acao' => 'gravar', 'linhas' => [['valor' => 1]]])->assertUnprocessable();
});

it('o selo de revisado é de quem tem a permissão e leva o nome de quem marcou', function () {
    $selo = ['acao' => 'gravar', 'linhas' => [['chave' => 'operacao_insumos:i1', 'revisado' => true, 'revisado_por' => 'Outra pessoa']]];
    ($this->gravar)('precificacao_revisoes', $selo)->assertOk()->assertJsonPath('linhas.0.revisado_por', 'Pessoa Dona');
    $pessoa = $this->member($this->a);
    $this->context()->run($this->a, function () use ($pessoa): void {
        $role = (new Role)->forceFill(['tenant_id' => $this->a->id, 'slug' => 'so_precos', 'name' => 'Só preços', 'access_level' => 20]);
        $role->save();
        $role->permissions()->sync([Permission::query()->where('slug', 'precificacao.painel.manage')->sole()->id => ['scope' => 'tenant']]);
        Membership::query()->where('user_id', $pessoa->id)->sole()->assignRole($role);
    });
    $this->flushSession();
    $this->login($this->a, $pessoa);
    $this->get($this->url($this->a, '/precificacao'))->assertOk()->assertSee('"podeRevisar":false', false);
    ($this->gravar)('precificacao_revisoes', $selo)->assertForbidden();
    ($this->ler)('precificacao_revisoes')->assertJsonCount(1, 'linhas');
});

it('um cliente não lê nem altera o do outro, e só a Administração abre', function () {
    ($this->gravar)('precificacao_pessoas', ['acao' => 'inserir', 'linhas' => [['id' => 'p1', 'salario' => '5000']]])->assertOk();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    $this->getJson($this->url($this->b, '/precificacao/registros/precificacao_pessoas'))->assertOk()->assertJsonCount(0, 'linhas');
    $this->postJson($this->url($this->b, '/precificacao/registros/precificacao_pessoas'), ['acao' => 'excluir', 'chaves' => ['p1']])->assertOk();
    $this->context()->run($this->a, fn () => expect(Registro::query()->count())->toBe(1));
    foreach (['manager', 'reception', 'doctor'] as $perfil) {
        $this->flushSession();
        $this->login($this->a, $this->member($this->a, $perfil));
        $this->get($this->url($this->a, '/precificacao'))->assertForbidden();
        $this->getJson($this->url($this->a, '/precificacao/registros/precificacao_pessoas'))->assertForbidden();
    }
});

it('a aba Estoque lê os injetáveis da Operação', function () {
    $this->context()->run($this->a, fn () => InjetavelProduto::query()->create(['codigo' => 'MJ0001', 'nome' => 'Injetável Teste', 'unidade_medida' => '90 mg', 'unidade' => 'mg', 'estoque_minimo' => 10, 'status' => 'Ativo']));
    $this->getJson($this->url($this->a, '/precificacao/estoque/dados'))->assertOk()->assertJsonPath('produtos.0.nome', 'Injetável Teste')->assertJsonPath('produtos.0.disponivel', 0)->assertJsonCount(0, 'lotes');
});
