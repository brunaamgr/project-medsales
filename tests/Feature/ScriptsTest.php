<?php

// ADR 0021: Scripts do Comercial (profissionais, tipos, categorias, vídeos e jornadas).

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableExternos($this->a, 'scripts');
    $this->enableExternos($this->b, 'scripts');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->recepcao = $this->member($this->a, 'reception');
    $this->api = fn (string $tabela, string $acao, array $dados = [], ?string $id = null, $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/scripts/api'), ['tabela' => "scripts_{$tabela}", 'acao' => $acao, 'dados' => $dados, 'id' => $id]);
});

it('a página sai com a marca, sem login próprio nem endereço do banco antigo', function () {
    $this->login($this->a, $this->owner);
    expect((string) $this->get($this->url($this->a, '/scripts'))->assertOk()->getContent())->toContain('Alfa')
        ->not->toContain('%%')->not->toContain('supabase')->not->toContain('modalLogin')->not->toContain('cdn.');
});

it('quem edita cria, altera e exclui; o tipo excluído deixa os scripts sem tipo', function () {
    $this->login($this->a, $this->owner);
    $pro = ($this->api)('profissionais', 'criar', ['nome' => 'Dra. Exemplo'])->assertOk()->json('dados.id');
    $tipo = ($this->api)('tipos_atendimento', 'criar', ['nome' => 'Primeira consulta', 'ordem' => 99])->assertOk()->assertJsonPath('dados.ordem', 1)->json('dados.id');
    $cat = ($this->api)('categorias', 'criar', ['profissional_id' => $pro, 'tipo_id' => $tipo, 'nome' => 'Abertura', 'objetivo' => '', 'mensagens' => [['id' => 'm1', 'texto' => 'Olá', 'preferencia' => '', 'extra' => 'x']]])
        ->assertOk()->assertJsonPath('dados.mensagens', [['id' => 'm1', 'texto' => 'Olá', 'preferencia' => '']])->json('dados.id');
    ($this->api)('categorias', 'alterar', ['nome' => 'Boas-vindas', 'tenant_id' => $this->b->id], $cat)->assertOk()->assertJsonPath('dados.nome', 'Boas-vindas')->assertJsonMissingPath('dados.tenant_id');
    ($this->api)('tipos_atendimento', 'excluir', [], $tipo)->assertOk();
    ($this->api)('categorias', 'listar')->assertJsonPath('dados.0.tipo_id', null)->assertJsonPath('dados.0.mensagens.0.texto', 'Olá');

    $video = ['profissional_id' => $pro, 'assunto' => 'Pós', 'mensagem' => 'Veja', 'sugestao_uso' => '', 'categorias' => ['Abertura']];
    ($this->api)('videos', 'criar', $video + ['link' => 'javascript:alert(1)'])->assertUnprocessable();
    ($this->api)('videos', 'criar', $video + ['link' => 'https://exemplo.test/v'])->assertOk();
    ($this->api)('jornadas', 'criar', ['nome' => 'Padrão', 'etapas' => [['id' => 'e1', 'titulo' => 'T', 'descricao' => 'D']]])->assertOk();
    ($this->api)('profissionais', 'criar', ['nome' => ''])->assertUnprocessable();
    ($this->api)('xpto', 'listar')->assertUnprocessable();
});

it('quem só consulta lista e não grava', function () {
    $this->flushSession();
    $this->login($this->a, $this->recepcao);
    expect((string) $this->get($this->url($this->a, '/scripts'))->assertOk()->getContent())->toContain('"podeEditar":false');
    ($this->api)('profissionais', 'listar')->assertOk();
    foreach (['criar', 'alterar', 'excluir'] as $acao) {
        ($this->api)('profissionais', $acao, ['nome' => 'X'], 'x')->assertForbidden();
    }
});

it('um cliente não alcança registro do outro', function () {
    $dono = $this->member($this->b, 'tenant_owner');
    $this->login($this->b, $dono);
    $alheio = ($this->api)('profissionais', 'criar', ['nome' => 'Do Beta'], null, $this->b)->assertOk()->json('dados.id');

    $this->flushSession();
    $this->login($this->a, $this->owner);
    ($this->api)('profissionais', 'listar')->assertJsonCount(0, 'dados');
    ($this->api)('profissionais', 'alterar', ['nome' => 'X'], $alheio)->assertNotFound();
    ($this->api)('profissionais', 'excluir', [], $alheio)->assertNotFound();
    ($this->api)('categorias', 'criar', ['profissional_id' => $alheio, 'nome' => 'X', 'mensagens' => []])->assertNotFound();
});
