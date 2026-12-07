<?php

use App\Modules\Operacao\Pinhabel\Models\Beneficiario;
use App\Modules\Operacao\Pinhabel\Models\Saida;

// PB08 (ADR 0015): Saídas, Histórico de saídas e Beneficiários da Operação da Pinhabel.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    // Payload da tela Saídas.
    $this->saida = fn (array $extra = []): array => $extra + [
        'data' => '2026-12-04', 'beneficiario' => 'Fornecedor Exemplo', 'categoria' => 'Materiais', 'subcategoria' => 'Descartáveis',
        'mes_competencia' => '2026-12', 'data_vencimento' => '2026-12-10', 'observacao' => 'Luvas',
        'valor' => 350.9, 'forma_pagamento' => 'Pix PJ', 'parcelas' => 1, 'pendente_confirmacao' => false,
    ];
});

it('lança saída no formato novo e no antigo', function () {
    $this->login($this->a, $this->owner);

    $chave = ($this->api)('despesa', ($this->saida)())->assertOk()->assertJson(['ok' => true])->json('chave');
    expect(Saida::query()->where('chave', $chave)->sole()->only(['beneficiario', 'categoria', 'valor', 'parcelas', 'status', 'pendente_confirmacao']))
        ->toBe(['beneficiario' => 'Fornecedor Exemplo', 'categoria' => 'Materiais', 'valor' => '350.90', 'parcelas' => 1, 'status' => 'Ativa', 'pendente_confirmacao' => false]);

    ($this->api)('despesa', ['descricao' => 'Conta de luz', 'subcategoria' => 'Energia', 'valor' => '120,50', 'forma_pagamento' => 'Boleto'])->assertOk();
    ($this->api)('despesa', ['valor' => 10])->assertStatus(422)->assertJson(['erro' => 'campos obrigatórios faltando: forma_pagamento']);

    $itens = ($this->api)('listarSaidas')->assertOk()->json('itens');
    expect($itens)->toHaveCount(2)
        ->and(collect($itens)->firstWhere('chave', $chave))->toMatchArray([
            'data' => '2026-12-04', 'mes_competencia' => '2026-12', 'data_vencimento' => '2026-12-10', 'observacao' => 'Luvas',
            'valor' => 350.9, 'forma_pagamento' => 'Pix PJ', 'despesa_fixa_id' => '', 'pendente_confirmacao' => false, 'descricao' => '',
        ]);
    expect(($this->api)('listarSaidas', ['busca' => 'luz'])->json('itens.0.descricao'))->toBe('Conta de luz');
});

it('edita só o que veio, limpa campo, confirma pendente e cancela sem apagar', function () {
    $this->login($this->a, $this->owner);
    $chave = ($this->api)('despesa', ($this->saida)(['pendente_confirmacao' => true]))->json('chave');

    ($this->api)('atualizarSaida', ['chave' => $chave, 'pendente_confirmacao' => false])
        ->assertExactJson(['ok' => true, 'linha' => $chave, 'atualizou' => ['pendente_confirmacao']]);
    ($this->api)('atualizarSaida', ['chave' => $chave, 'valor' => 400, 'observacao' => '', 'mes_competencia' => '2027-01', 'data_vencimento' => ''])
        ->assertJson(['atualizou' => ['valor', 'observacao', 'mes_competencia', 'data_vencimento']]);
    expect(Saida::query()->where('chave', $chave)->sole())
        ->valor->toBe('400.00')->observacao->toBeNull()->data_vencimento->toBeNull()->pendente_confirmacao->toBeFalse()
        ->and(Saida::query()->where('chave', $chave)->sole()->mes_competencia?->toDateString())->toBe('2027-01-01');

    ($this->api)('cancelarSaida', ['chave' => $chave])->assertExactJson(['ok' => true, 'linha' => $chave]);
    expect(($this->api)('listarSaidas')->json('itens.0.status'))->toBe('Cancelada');
    ($this->api)('cancelarSaida', ['chave' => 'K-NAOEXISTE'])->assertStatus(422)->assertJson(['erro' => 'Saída não encontrada: K-NAOEXISTE']);
});

it('beneficiário: um por nome, criado no uso e com a categoria padrão retroativa', function () {
    $this->login($this->a, $this->owner);

    $id = ($this->api)('cadastrarBeneficiario', ['nome' => 'Laboratório Exemplo'])->assertOk()->json('beneficiario.id');
    ($this->api)('cadastrarBeneficiario', ['nome' => 'laboratório exemplo'])->assertJson(['ok' => true, 'jaExistia' => true, 'beneficiario' => ['id' => $id]]);
    ($this->api)('cadastrarBeneficiario', ['nome' => 'Vários Exemplo', 'semPadrao' => true])->assertOk();

    // Já existia sem padrão: grava a categoria usada; a segunda vez não muda.
    ($this->api)('finalizarBeneficiario', ['nome' => 'LABORATÓRIO EXEMPLO', 'categoria' => 'Exames', 'subcategoria' => 'Sangue'])->assertExactJson(['ok' => true, 'gravou' => true]);
    ($this->api)('finalizarBeneficiario', ['nome' => 'Laboratório Exemplo', 'categoria' => 'Outra'])->assertExactJson(['ok' => true, 'gravou' => false]);
    ($this->api)('finalizarBeneficiario', ['nome' => 'Vários Exemplo', 'categoria' => 'Exames'])->assertExactJson(['ok' => true, 'gravou' => false]);
    ($this->api)('finalizarBeneficiario', ['nome' => 'Novo Exemplo', 'categoria' => 'Materiais', 'subcategoria' => ''])->assertExactJson(['ok' => true, 'criado' => true, 'gravou' => true]);

    ($this->api)('listarBeneficiarios')->assertExactJson(['ok' => true, 'itens' => [
        ['id' => $id, 'nome' => 'Laboratório Exemplo', 'categoriaPadrao' => 'Exames', 'subcategoriaPadrao' => 'Sangue', 'semPadrao' => false],
        ['id' => Beneficiario::query()->where('nome', 'Novo Exemplo')->value('public_id'), 'nome' => 'Novo Exemplo', 'categoriaPadrao' => 'Materiais', 'subcategoriaPadrao' => '', 'semPadrao' => false],
        ['id' => Beneficiario::query()->where('nome', 'Vários Exemplo')->value('public_id'), 'nome' => 'Vários Exemplo', 'categoriaPadrao' => '', 'subcategoriaPadrao' => '', 'semPadrao' => true],
    ]]);

    ($this->api)('removerBeneficiario', ['id' => $id])->assertExactJson(['ok' => true]);
    expect(Beneficiario::query()->count())->toBe(2);
});

it('recepção não usa; o histórico pede o relógio; as telas abrem; cada clínica vê o seu', function () {
    $this->login($this->a, $this->member($this->a, 'reception'));
    foreach (['despesa', 'listarBeneficiarios', 'listarDespesasFixas', 'gerarPendentesDespesasFixas', 'listarSaidas', 'atualizarSaida', 'cancelarSaida'] as $acao) {
        ($this->api)($acao, [])->assertForbidden();
    }

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->a, $this->owner);
    ($this->api)('despesa', ($this->saida)())->assertOk();
    foreach (['form-saidas', 'form-listar-saidas', 'form-despesas-fixas'] as $pagina) {
        $this->get($this->url($this->a, '/operacao/pinhabel/'.$pagina.'.html'))->assertOk()->assertDontSee('card PB08');
    }

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarSaidas', [], $this->b)->assertExactJson(['ok' => true, 'itens' => []]);
    ($this->api)('cadastrarBeneficiario', ['nome' => 'Fornecedor Exemplo'], $this->b)->assertOk()->assertJsonMissing(['jaExistia' => true]);
});
