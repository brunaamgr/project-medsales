<?php

use App\Modules\Acompanhamento\Acoes\Gerais;
use App\Modules\Acompanhamento\ModeloReceita;
use App\Modules\Acompanhamento\Models\Mensagem;
use App\Modules\Acompanhamento\Models\Receituario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// AC03c: Configurações > Gerais do Acompanhamento copiado (ADR 0013): receituário com o papel
// timbrado (disco privado, pasta do cliente) e as mensagens para as pacientes (salvar e restaurar).

beforeEach(function () {
    Storage::fake('local');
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
    $this->modelo = fn (string $resto = '', $tenant = null) => $this->url($tenant ?? $this->a, '/operacao/acompanhamento/receituario/modelo'.$resto);
    $this->enviar = fn (UploadedFile $f, $tenant = null) => $this->post(($this->modelo)('', $tenant), ['arquivo' => $f], ['Accept' => 'application/json']);
    $this->pdf = fn (string $nome = 'papel.pdf') => UploadedFile::fake()->createWithContent($nome, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    $this->dados = fn (array $mais = []) => $mais + [
        'nome' => '  Dra. Exemplo  ', 'registro' => 'CRM-XX 0000', 'especialidade' => '', 'telefone' => '', 'email' => '',
        'instagram' => '', 'endereco' => 'Rua Exemplo, 1', 'modeloCaminho' => null, 'margemTopo' => 55, 'margemBase' => 45,
    ];
    $this->pasta = fn ($tenant) => 'tenants/'.$tenant->public_id.'/acompanhamento/receituario';
});

it('receituário: sem linha volta null, salva com os limites do legado e grava quem salvou', function () {
    ($this->as)($this->a, $this->owner);
    expect(($this->api)('receituario.carregar')->getContent())->toBe('null');

    ($this->api)('receituario.salvar', ($this->dados)(['nome' => '   ']))->assertStatus(422)->assertJson(['erro' => Gerais::MSG_NOME]);
    ($this->api)('receituario.salvar', ($this->dados)(['registro' => str_repeat('a', 61)]))->assertStatus(422)->assertJson(['erro' => 'Use até 60 letras.']);
    ($this->api)('receituario.salvar', ($this->dados)(['margemTopo' => 9]))->assertStatus(422)->assertJson(['erro' => Gerais::MSG_MARGEM]);
    ($this->api)('receituario.salvar', ($this->dados)(['margemBase' => 201]))->assertStatus(422)->assertJson(['erro' => Gerais::MSG_MARGEM]);
    ($this->api)('receituario.salvar', ($this->dados)(['margemBase' => '45']))->assertStatus(422)->assertJson(['erro' => Gerais::MSG_MARGEM]);
    // Caminho livre não entra: só o nome de um arquivo que está na pasta do cliente.
    ($this->api)('receituario.salvar', ($this->dados)(['modeloCaminho' => '../../outro/modelo.pdf']))->assertStatus(422)->assertJson(['erro' => Gerais::MSG_MODELO]);
    ($this->api)('receituario.salvar', ($this->dados)(['modeloCaminho' => 'modelo-01jzzzzzzzzzzzzzzzzzzzzzzz.pdf']))->assertStatus(422)->assertJson(['erro' => Gerais::MSG_MODELO]);

    ($this->api)('receituario.salvar', ($this->dados)())->assertOk()->assertJson(['nome' => 'Dra. Exemplo', 'especialidade' => null, 'modeloCaminho' => null]);
    ($this->api)('receituario.salvar', ($this->dados)(['telefone' => '(00) 0000-0000']))->assertOk();
    expect(($this->api)('receituario.carregar')->json())->toMatchArray(['nome' => 'Dra. Exemplo', 'telefone' => '(00) 0000-0000', 'margemTopo' => 55]);
    ($this->in)($this->a, function () {
        expect(Receituario::query()->count())->toBe(1)
            ->and(Receituario::query()->first()?->atualizado_por)->toBe($this->owner->name);
    });
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.receituario.salvo', 'tenant_id' => $this->a->id]);
});

it('papel timbrado: aceita PDF/PNG/JPG pelos bytes até 10 MB, troca apaga o antigo e voltar ao padrão também', function () {
    ($this->as)($this->a, $this->owner);
    $pasta = ($this->pasta)($this->a);

    ($this->enviar)(UploadedFile::fake()->createWithContent('papel.pdf', 'só texto, não é PDF'))->assertStatus(422)->assertJson(['erro' => ModeloReceita::MSG_TIPO]);
    ($this->enviar)(UploadedFile::fake()->createWithContent('papel.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'))->assertStatus(422)->assertJson(['erro' => ModeloReceita::MSG_TIPO]);
    ($this->enviar)(UploadedFile::fake()->create('grande.pdf', 10 * 1024 + 1, 'application/pdf'))->assertStatus(422)->assertJson(['erro' => ModeloReceita::MSG_TAMANHO]);
    $this->post(($this->modelo)(), [], ['Accept' => 'application/json'])->assertStatus(422);

    $primeiro = ($this->enviar)(($this->pdf)())->assertOk()->json('caminho');
    expect(ModeloReceita::nomeValido($primeiro))->toBeTrue()->and($primeiro)->toEndWith('.pdf');
    Storage::disk('local')->assertExists($pasta.'/'.$primeiro);
    $png = ($this->enviar)(UploadedFile::fake()->createWithContent('papel.jpg', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')))->assertOk()->json('caminho');
    // O tipo vem dos bytes: um PNG com nome .jpg é gravado como .png.
    expect($png)->toEndWith('.png');

    ($this->api)('receituario.salvar', ($this->dados)(['modeloCaminho' => $primeiro, 'margemTopo' => 60]))->assertOk();
    $this->get(($this->modelo)('/'.$primeiro))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    // O que está em uso não sai pela rota de apagar.
    $this->deleteJson(($this->modelo)('/'.$primeiro))->assertStatus(422);
    Storage::disk('local')->assertExists($pasta.'/'.$primeiro);

    // Trocar: o antigo sai do disco.
    ($this->api)('receituario.salvar', ($this->dados)(['modeloCaminho' => $png]))->assertOk();
    Storage::disk('local')->assertMissing($pasta.'/'.$primeiro);
    $this->get(($this->modelo)('/'.$primeiro))->assertNotFound();
    // Voltar ao padrão: o arquivo também sai.
    ($this->api)('receituario.salvar', ($this->dados)())->assertOk()->assertJson(['modeloCaminho' => null]);
    Storage::disk('local')->assertMissing($pasta.'/'.$png);

    // Enviado e não usado (a tela apaga quando o salvar falha); nome torto é 404.
    $solto = ($this->enviar)(($this->pdf)())->json('caminho');
    $this->deleteJson(($this->modelo)('/'.$solto))->assertOk();
    Storage::disk('local')->assertMissing($pasta.'/'.$solto);
    $this->deleteJson(($this->modelo)('/'.$solto))->assertOk();
    $this->get(($this->modelo)('/..%2F..%2Fsegredo.pdf'))->assertNotFound();
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.receituario.modelo_enviado', 'tenant_id' => $this->a->id]);
});

it('mensagens: grava só o que mudou, confere chave, tamanho, palavras e horário, e restaura', function () {
    ($this->as)($this->a, $this->owner);
    $salvar = fn (array $m) => ($this->api)('mensagens.salvar', $m + ['chave' => 'push_fim_dia', 'ativo' => true, 'titulo' => null, 'corpo' => null, 'horario' => null]);

    $salvar(['chave' => 'push_inventada'])->assertStatus(422)->assertJson(['erro' => 'Pedido inválido']);
    $salvar(['corpo' => str_repeat('a', 1001)])->assertStatus(422)->assertJson(['erro' => Gerais::MSG_MENSAGEM]);
    $salvar(['titulo' => str_repeat('a', 121)])->assertStatus(422)->assertJson(['erro' => Gerais::MSG_MENSAGEM]);
    $salvar(['corpo' => 'Faltam {faltam} de {total}, {nome}!'])->assertStatus(422)->assertJson(['erro' => Gerais::MSG_MENSAGEM]);
    $salvar(['horario' => '21:00'])->assertStatus(422)->assertJson(['erro' => 'Escolha entre 06:00 e 20:45 (nada de notificação de noite).']);
    $salvar(['horario' => '5:00'])->assertStatus(422);
    // Mensagem sem título ou sem horário não aceita esses campos.
    $salvar(['chave' => 'app_peso', 'titulo' => 'Título'])->assertStatus(422);
    $salvar(['chave' => 'push_hora', 'horario' => '10:00'])->assertStatus(422);
    $salvar(['chave' => 'whatsapp_convite', 'corpo' => 'Oi {nome}, entre no app.'])->assertStatus(422)->assertJson(['erro' => 'A mensagem precisa ter {link}.']);

    $salvar(['corpo' => 'Faltam {faltam} de {total}.', 'horario' => '19:30', 'ativo' => false])->assertOk();
    $salvar(['chave' => 'whatsapp_convite', 'ativo' => false, 'corpo' => 'Oi {nome}: {link}'])->assertOk();
    $lista = collect(($this->api)('mensagens.carregar')->json())->keyBy('chave');
    expect($lista['push_fim_dia'])->toMatchArray(['ativo' => false, 'corpo' => 'Faltam {faltam} de {total}.', 'titulo' => null])
        ->and(substr((string) $lista['push_fim_dia']['horario'], 0, 5))->toBe('19:30')
        // Convite do WhatsApp não desliga: fica ligada mesmo pedindo desligar.
        ->and($lista['whatsapp_convite']['ativo'])->toBeTrue();
    ($this->in)($this->a, fn () => expect(Mensagem::query()->where('chave', 'push_fim_dia')->value('atualizado_por'))->toBe($this->owner->name));

    // Sem nada mudado e ligada: volta ao padrão (a linha sai).
    $salvar([])->assertOk();
    expect(collect(($this->api)('mensagens.carregar')->json())->pluck('chave')->all())->toBe(['whatsapp_convite']);
    ($this->api)('mensagens.restaurar', ['chave' => 'whatsapp_convite'])->assertOk();
    ($this->api)('mensagens.restaurar', ['chave' => 'whatsapp_convite'])->assertOk();
    expect(($this->api)('mensagens.carregar')->json())->toBe([]);
    ($this->api)('mensagens.restaurar', ['chave' => 'nada'])->assertStatus(422);
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.mensagem.salva', 'tenant_id' => $this->a->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.mensagem.restaurada', 'tenant_id' => $this->a->id]);
});

it('gerais: outro cliente não vê nem mexe; ler é de quem vê, gravar e enviar só com a permissão das Configurações', function () {
    ($this->as)($this->a, $this->owner);
    $arquivo = ($this->enviar)(($this->pdf)())->json('caminho');
    ($this->api)('receituario.salvar', ($this->dados)(['modeloCaminho' => $arquivo]))->assertOk();
    ($this->api)('mensagens.salvar', ['chave' => 'push_medidas', 'ativo' => false, 'titulo' => null, 'corpo' => null, 'horario' => null])->assertOk();

    // Outro cliente: nada aparece, o arquivo do A não abre nem sai, e o nome dele não serve no B.
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    expect(($this->api)('receituario.carregar', [], $this->b)->getContent())->toBe('null')
        ->and(($this->api)('mensagens.carregar', [], $this->b)->json())->toBe([]);
    $this->get(($this->modelo)('/'.$arquivo, $this->b))->assertNotFound();
    $this->deleteJson(($this->modelo)('/'.$arquivo, $this->b))->assertOk();
    Storage::disk('local')->assertExists(($this->pasta)($this->a).'/'.$arquivo);
    ($this->api)('receituario.salvar', ($this->dados)(['modeloCaminho' => $arquivo]), $this->b)->assertStatus(422)->assertJson(['erro' => Gerais::MSG_MODELO]);
    ($this->api)('mensagens.restaurar', ['chave' => 'push_medidas'], $this->b)->assertOk();
    ($this->in)($this->a, fn () => expect(Mensagem::query()->count())->toBe(1));

    foreach (['nurse', 'reception'] as $papel) {
        ($this->as)($this->a, $this->member($this->a, $papel));
        ($this->api)('receituario.carregar')->assertOk()->assertJson(['modeloCaminho' => $arquivo]);
        ($this->api)('mensagens.carregar')->assertOk();
        $this->get(($this->modelo)('/'.$arquivo))->assertOk();
        ($this->api)('receituario.salvar', ($this->dados)())->assertForbidden();
        ($this->api)('mensagens.salvar', ['chave' => 'push_medidas', 'ativo' => true, 'titulo' => null, 'corpo' => null, 'horario' => null])->assertForbidden();
        ($this->api)('mensagens.restaurar', ['chave' => 'push_medidas'])->assertForbidden();
        ($this->enviar)(($this->pdf)())->assertForbidden();
        $this->deleteJson(($this->modelo)('/'.$arquivo))->assertForbidden();
    }

    foreach (['tenant_admin', 'manager', 'doctor'] as $papel) {
        ($this->as)($this->a, $this->member($this->a, $papel));
        ($this->enviar)(($this->pdf)())->assertOk();
        ($this->api)('mensagens.restaurar', ['chave' => 'push_medidas'])->assertOk();
    }
});
