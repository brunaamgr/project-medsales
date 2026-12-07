<?php

use App\Modules\Acompanhamento\Acoes\Modelos;
use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\AnamneseVersao;
use App\Modules\Acompanhamento\Models\AtendFormulario;
use App\Modules\Acompanhamento\Models\FormularioPaciente;
use App\Modules\Acompanhamento\Models\FormularioVersao;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Acompanhamento\Models\TipoAtendimento;
use App\Modules\Operacao\Legado\AcaoRecusada;

// AC03b: Configurações do Acompanhamento copiado (ADR 0013): tipos de consulta e formulários da
// paciente, versionados (rascunho, publicar, descartar, duplicar), com as regras e mensagens do legado.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $tenant) {
        $this->enableOperacao($tenant, 'mychelle');
        $this->enableAcompanhamento($tenant);
    }
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->as = function ($tenant, $user) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($tenant, $user);
    };
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/acompanhamento/api'), ['acao' => $acao, 'dados' => $dados]);
    // Anamnese que passa na conferência: uma seção com uma escolha de duas opções.
    $this->anamnese = fn (array $opcoes = [['id' => 'bem', 'rotulo' => 'Bem'], ['id' => 'mal', 'rotulo' => 'Mal']]) => ['secoes' => [[
        'id' => 'habitos', 'titulo' => 'Hábitos', 'perguntas' => [['id' => 'sono', 'tipo' => 'escolha', 'rotulo' => 'Como dorme?', 'opcoes' => $opcoes]],
    ]], 'queixas' => false];
    $this->formulario = fn (bool $soEquipe = false) => ['boas_vindas' => 'Olá!', 'abas' => [
        ['id' => 'exames', 'titulo' => 'Exames', 'bloco' => 'exames', 'frequencia' => 'quando', 'secoes' => []],
        ['id' => 'semana', 'titulo' => 'Semana', 'frequencia' => 'semanal', 'secoes' => [[
            'id' => 'perguntas', 'titulo' => 'Semana', 'perguntas' => [['id' => 'humor', 'tipo' => 'escala_1_5', 'rotulo' => 'Humor', 'so_equipe' => $soEquipe]],
        ]]],
    ]];
});

it('tipos de consulta: cria no fim, separa do uso anamnese, recusa nome repetido, renomeia, ordena e arquiva', function () {
    ($this->as)($this->a, $this->owner);
    $retorno = ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => '  Retorno   mensal '])->assertOk()->json('id');
    $primeira = ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => 'Primeira consulta'])->assertOk()->json('id');

    $lista = ($this->api)('modelos.carregar', ['especie' => 'consulta'])->assertOk()->json();
    expect(array_column($lista, 'nome'))->toBe(['Retorno mensal', 'Primeira consulta'])
        ->and($lista[0])->toMatchArray(['ordem' => 1, 'arquivado' => false, 'versao' => null, 'temRascunho' => true]);
    // Anamneses e tipos de consulta dividem a tabela, mas cada lista vê só o próprio uso.
    expect(($this->api)('modelos.carregar', ['especie' => 'anamnese'])->json())->toBe([]);
    ($this->api)('modelos.criar', ['especie' => 'anamnese', 'nome' => 'Retorno mensal'])->assertOk();

    ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => 'RETÓRNO MENSAL'])->assertStatus(422)->assertJson(['erro' => 'Já existe um modelo com este nome.']);
    ($this->api)('modelos.renomear', ['especie' => 'consulta', 'id' => $primeira, 'nome' => 'retorno mensal'])->assertStatus(422)->assertJson(['erro' => 'Já existe um modelo com este nome.']);
    ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => 'X'])->assertStatus(422)->assertJson(['erro' => 'Dê um nome.']);
    ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => str_repeat('a', 81)])->assertStatus(422)->assertJson(['erro' => 'Nome muito longo (até 80 letras).']);
    ($this->api)('modelos.criar', ['especie' => 'outra', 'nome' => 'Tipo'])->assertStatus(422)->assertJson(['erro' => 'Pedido inválido']);
    ($this->api)('modelos.renomear', ['especie' => 'consulta', 'id' => $primeira, 'nome' => 'Avaliação inicial'])->assertOk();

    ($this->api)('modelos.reordenar', ['especie' => 'consulta', 'ids' => [$primeira, $retorno]])->assertOk();
    ($this->api)('modelos.arquivar', ['especie' => 'consulta', 'id' => $retorno, 'arquivado' => true])->assertOk();
    $lista = ($this->api)('modelos.carregar', ['especie' => 'consulta'])->json();
    expect(array_column($lista, 'nome'))->toBe(['Avaliação inicial', 'Retorno mensal'])
        ->and($lista[1]['arquivado'])->toBeTrue();
    // O id de um tipo de consulta não serve na lista de anamneses.
    ($this->api)('modelos.renomear', ['especie' => 'anamnese', 'id' => $primeira, 'nome' => 'Outro'])->assertNotFound()->assertJson(['erro' => 'Este modelo não existe mais. Recarregue a página.']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.modelo.criado', 'resource_id' => $retorno]);
});

it('rascunho: um por modelo, publicar confere e numera, publicada não muda e quem abre de novo ganha cópia', function () {
    ($this->as)($this->a, $this->owner);
    $id = ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => 'Retorno'])->json('id');

    $r = ($this->api)('modelos.rascunho', ['especie' => 'consulta', 'id' => $id])->assertOk()->json();
    expect($r['rascunho'])->toMatchArray(['modeloId' => $id, 'numero' => 1, 'rascunho' => true, 'publicada_em' => null, 'form' => ['secoes' => []]])
        ->and($r['publicadas'])->toBe([]);
    expect(($this->api)('modelos.rascunho', ['especie' => 'consulta', 'id' => $id])->json('rascunho.id'))->toBe($r['rascunho']['id']);
    $versao = $r['rascunho']['id'];

    // Vazio não publica; a conferência é a do legado, com a mesma mensagem.
    ($this->api)('modelos.publicar', ['especie' => 'consulta', 'versaoId' => $versao])->assertStatus(422)
        ->assertJson(['erro' => 'Antes de publicar: Anamnese: crie pelo menos uma pergunta.']);
    ($this->api)('modelos.salvarRascunho', ['especie' => 'consulta', 'versaoId' => $versao, 'form' => json_encode(($this->anamnese)([['id' => 'bem', 'rotulo' => 'Bem']]))])->assertOk();
    ($this->api)('modelos.publicar', ['especie' => 'consulta', 'versaoId' => $versao])->assertStatus(422)
        ->assertJson(['erro' => 'Antes de publicar: Anamnese: a pergunta "Como dorme?" precisa de pelo menos duas opções visíveis.']);

    ($this->api)('modelos.salvarRascunho', ['especie' => 'consulta', 'versaoId' => $versao, 'form' => json_encode(($this->anamnese)())])->assertOk();
    ($this->api)('modelos.publicar', ['especie' => 'consulta', 'versaoId' => $versao])->assertOk()->assertExactJson(['numero' => 1]);
    expect(($this->api)('modelos.carregar', ['especie' => 'consulta'])->json('0'))->toMatchArray(['versao' => 1, 'temRascunho' => false]);

    // Publicada não muda mais: nem pela API nem direto no model.
    ($this->api)('modelos.salvarRascunho', ['especie' => 'consulta', 'versaoId' => $versao, 'form' => json_encode(['secoes' => []])])->assertNotFound()->assertJson(['erro' => Modelos::MSG_RASCUNHO_SUMIU]);
    ($this->api)('modelos.descartar', ['especie' => 'consulta', 'versaoId' => $versao])->assertNotFound();
    expect(fn () => ($this->in)($this->a, fn () => AnamneseVersao::query()->findOrFail($versao)->update(['form' => ['secoes' => []]])))
        ->toThrow(AcaoRecusada::class, 'Esta versão já foi publicada e não muda mais. Recarregue a página para abrir um rascunho novo.');

    // Abrir de novo cria o rascunho 2 copiando a publicada; publicar vira a versão 2 e a 1 fica como estava.
    $r2 = ($this->api)('modelos.rascunho', ['especie' => 'consulta', 'id' => $id])->json();
    expect($r2['rascunho'])->toMatchArray(['numero' => 2, 'form' => ($this->anamnese)()])
        ->and($r2['publicadas'])->toHaveCount(1)
        ->and($r2['publicadas'][0]['publicada_em'])->not->toBeNull();
    $form2 = ($this->anamnese)();
    $form2['secoes'][0]['titulo'] = 'Rotina';
    ($this->api)('modelos.salvarRascunho', ['especie' => 'consulta', 'versaoId' => $r2['rascunho']['id'], 'form' => json_encode($form2)])->assertOk();
    ($this->api)('modelos.publicar', ['especie' => 'consulta', 'versaoId' => $r2['rascunho']['id']])->assertExactJson(['numero' => 2]);
    expect(($this->in)($this->a, fn () => AnamneseVersao::query()->findOrFail($versao)->form['secoes'][0]['titulo']))->toBe('Hábitos');

    // Descartar tira só o rascunho.
    $r3 = ($this->api)('modelos.rascunho', ['especie' => 'consulta', 'id' => $id])->json('rascunho.id');
    ($this->api)('modelos.descartar', ['especie' => 'consulta', 'versaoId' => $r3])->assertOk();
    expect(($this->api)('modelos.carregar', ['especie' => 'consulta'])->json('0'))->toMatchArray(['versao' => 2, 'temRascunho' => false]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.modelo.publicado', 'resource_id' => $versao]);

    // Duplicar copia a última publicada como rascunho 1 de um modelo novo.
    $copia = ($this->api)('modelos.duplicar', ['especie' => 'consulta', 'id' => $id, 'nome' => 'Cópia de Retorno'])->assertOk()->json('id');
    expect(($this->api)('modelos.rascunho', ['especie' => 'consulta', 'id' => $copia])->json('rascunho'))->toMatchArray(['numero' => 1, 'form' => $form2]);
});

it('formulário da paciente: recusa "só da equipe" e form torto, confere as abas e publica', function () {
    ($this->as)($this->a, $this->owner);
    $id = ($this->api)('modelos.criar', ['especie' => 'formulario', 'nome' => 'Acompanhamento'])->json('id');
    $versao = ($this->api)('modelos.rascunho', ['especie' => 'formulario', 'id' => $id])->json('rascunho');
    expect($versao['form'])->toBe(['abas' => [], 'boas_vindas' => '']);

    foreach ([json_encode(($this->formulario)(true)), '{"secoes": []}', '[1, 2]', 'não é json', ''] as $form) {
        ($this->api)('modelos.salvarRascunho', ['especie' => 'formulario', 'versaoId' => $versao['id'], 'form' => $form])->assertStatus(422)->assertJson(['erro' => Modelos::MSG_FORM_RECUSADO]);
    }
    ($this->api)('modelos.publicar', ['especie' => 'formulario', 'versaoId' => $versao['id']])->assertStatus(422)->assertJson(['erro' => 'Antes de publicar: Crie pelo menos uma aba.']);

    ($this->api)('modelos.salvarRascunho', ['especie' => 'formulario', 'versaoId' => $versao['id'], 'form' => json_encode(($this->formulario)())])->assertOk();
    ($this->api)('modelos.publicar', ['especie' => 'formulario', 'versaoId' => $versao['id']])->assertExactJson(['numero' => 1]);
    expect(($this->in)($this->a, fn () => FormularioVersao::query()->findOrFail($versao['id'])->form))->toBe(($this->formulario)());

    // O id de uma versão de formulário não serve como tipo de consulta.
    ($this->api)('modelos.descartar', ['especie' => 'consulta', 'versaoId' => $versao['id']])->assertNotFound()->assertJson(['erro' => Modelos::MSG_RASCUNHO_SUMIU]);
});

it('excluir: modelo sem uso sai com as versões; usado num atendimento só é arquivado', function () {
    ($this->as)($this->a, $this->owner);
    $livre = ($this->api)('modelos.criar', ['especie' => 'formulario', 'nome' => 'Rascunho de teste'])->json('id');
    ($this->api)('modelos.excluir', ['especie' => 'formulario', 'id' => $livre])->assertOk()->assertExactJson(['arquivado' => false]);
    expect(($this->in)($this->a, fn () => [FormularioPaciente::query()->count(), FormularioVersao::query()->count()]))->toBe([0, 0]);

    $usado = ($this->api)('modelos.criar', ['especie' => 'formulario', 'nome' => 'Acompanhamento'])->json('id');
    $versao = ($this->api)('modelos.rascunho', ['especie' => 'formulario', 'id' => $usado])->json('rascunho.id');
    ($this->api)('modelos.salvarRascunho', ['especie' => 'formulario', 'versaoId' => $versao, 'form' => json_encode(($this->formulario)())])->assertOk();
    ($this->api)('modelos.publicar', ['especie' => 'formulario', 'versaoId' => $versao])->assertOk();
    ($this->in)($this->a, function () use ($versao) {
        $tipo = TipoAtendimento::query()->create(['nome' => 'Programa', 'duracao' => 'periodo', 'arquivado' => false, 'ordem' => 1]);
        $p = Paciente::query()->create(['nome' => 'Paciente Teste', 'email' => 'teste@example.test']);
        $a = Acompanhamento::query()->create(['paciente_id' => $p->id, 'inicio' => '2026-12-01', 'fim' => '2027-03-01', 'modalidade' => 'programa', 'tipo_atendimento_id' => $tipo->id]);
        AtendFormulario::query()->create(['acompanhamento_id' => $a->id, 'paciente_id' => $p->id, 'versao_id' => $versao, 'form' => ['abas' => []], 'desde' => '2026-12-01']);
    });

    ($this->api)('modelos.excluir', ['especie' => 'formulario', 'id' => $usado])->assertOk()->assertExactJson(['arquivado' => true]);
    expect(($this->api)('modelos.carregar', ['especie' => 'formulario'])->json('0'))->toMatchArray(['id' => $usado, 'arquivado' => true, 'versao' => 1]);
    ($this->api)('modelos.excluir', ['especie' => 'formulario', 'id' => 'inexistente'])->assertNotFound()->assertJson(['erro' => 'Este modelo não existe mais. Recarregue a página.']);
});

it('modelos: outro cliente não vê nem mexe; ler é de quem vê, gravar só com a permissão das Configurações', function () {
    ($this->as)($this->a, $this->owner);
    $id = ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => 'Retorno'])->json('id');
    $versao = ($this->api)('modelos.rascunho', ['especie' => 'consulta', 'id' => $id])->json('rascunho.id');

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    expect(($this->api)('modelos.carregar', ['especie' => 'consulta'], $this->b)->json())->toBe([]);
    ($this->api)('modelos.rascunho', ['especie' => 'consulta', 'id' => $id], $this->b)->assertNotFound();
    ($this->api)('modelos.renomear', ['especie' => 'consulta', 'id' => $id, 'nome' => 'Invasão'], $this->b)->assertNotFound();
    ($this->api)('modelos.salvarRascunho', ['especie' => 'consulta', 'versaoId' => $versao, 'form' => json_encode(['secoes' => []])], $this->b)->assertNotFound();
    ($this->api)('modelos.excluir', ['especie' => 'consulta', 'id' => $id], $this->b)->assertNotFound();
    ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => 'Retorno'], $this->b)->assertOk();

    foreach (['nurse', 'reception'] as $papel) {
        ($this->as)($this->a, $this->member($this->a, $papel));
        ($this->api)('modelos.carregar', ['especie' => 'formulario'])->assertOk();
        ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => 'Tipo '.$papel])->assertForbidden();
        ($this->api)('modelos.rascunho', ['especie' => 'consulta', 'id' => $id])->assertForbidden();
        ($this->api)('modelos.salvarRascunho', ['especie' => 'consulta', 'versaoId' => $versao, 'form' => json_encode(['secoes' => []])])->assertForbidden();
        ($this->api)('modelos.publicar', ['especie' => 'consulta', 'versaoId' => $versao])->assertForbidden();
    }

    foreach (['tenant_admin', 'manager', 'doctor'] as $papel) {
        ($this->as)($this->a, $this->member($this->a, $papel));
        ($this->api)('modelos.criar', ['especie' => 'consulta', 'nome' => 'Tipo '.$papel])->assertOk();
    }
});
