<?php

use App\Modules\Operacao\Models\Legado\Configuracao;
use App\Modules\Operacao\Models\Legado\Fechamento;
use App\Modules\Operacao\Models\Legado\FechamentoCirurgia;
use App\Modules\Operacao\Models\Legado\Orcamento;
use App\Modules\Operacao\Models\Legado\VendaServico;

// MC03: Orçamentos e Orçamentos em Aberto copiados do legado (ADR 0012), e os pacotes que o fechamento cria.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $tenant) {
        $this->enableOperacao($tenant, 'mychelle');
    }
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->as = function ($tenant, $user) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($tenant, $user);
    };
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->orc = fn (string $categoria, array $extra = []) => ($this->api)('orcamento', ['nome' => 'Luiza Prado', 'idPaciente' => 'P0001', 'categoria' => $categoria, 'tipo' => 'Plano '.$categoria, 'tempo' => 6, 'valor' => 1200, ...$extra]);
    ($this->as)($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Luiza Prado', 'celular' => '11988887777']);
});

it('as duas telas são as de produção; Termos só aparece com link configurado', function () {
    $this->get($this->url($this->a, '/operacao/form-orcamento'))->assertOk()->assertSee('Novo orçamento', false)
        ->assertDontSee('Termos</a>', false)->assertDontSee('%%')->assertDontSee('supabase');
    $this->get($this->url($this->a, '/operacao/form-orcamentos-abertos.html'))->assertOk()->assertSee('<title>Orçamentos em Aberto · Alfa</title>', false);

    ($this->in)($this->a, fn () => Configuracao::query()->create(['chave' => 'link_termos', 'valor' => 'https://termos.exemplo.com.br/']));
    $resposta = $this->get($this->url($this->a, '/operacao/form-orcamento'))->assertSee('href="https://termos.exemplo.com.br/"', false);
    expect((string) $resposta->headers->get('Content-Security-Policy'))->toContain("'sha256-".base64_encode(hash('sha256', 'resetar()', true))."'");
});

it('orçamento ganha o código da categoria, na sequência que o orçamento e o pacote dividem', function () {
    ($this->in)($this->a, fn () => VendaServico::query()->create(['codigo' => 'PR0007', 'paciente' => 'Importada']));

    ($this->orc)('Acompanhamento')->assertExactJson(['ok' => true, 'id' => 'AC0001']);
    ($this->orc)('Protocolo')->assertJson(['id' => 'PR0008']);
    ($this->orc)('Procedimento', ['tempo' => 3, 'sessoes' => 4])->assertJson(['id' => 'PC0001']);
    ($this->orc)('Cirurgia')->assertJson(['id' => 'CR0001']);
    ($this->orc)('Outra')->assertStatus(422)->assertJson(['erro' => 'categoria desconhecida: "Outra"']);

    $pc = ($this->in)($this->a, fn () => Orcamento::query()->where('codigo_servico', 'PC0001')->sole());
    expect($pc->tempo_meses)->toBeNull()->and($pc->status)->toBe('Negociação em aberto')->and($pc->getAttribute('sessoes'))->toBe(4);

    ($this->api)('listarOrcamentosAbertos')->assertJsonPath('total', 4)->assertJsonPath('statusFiltro', 'Negociação em aberto')
        ->assertJsonPath('orcamentos.0.celular', '11988887777');
});

it('fechar cria o pacote certo de cada categoria, uma vez só, e a agenda passa a vê-lo', function () {
    foreach (['Acompanhamento', 'Protocolo', 'Procedimento', 'Cirurgia'] as $categoria) {
        ($this->orc)($categoria);
    }

    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'AC0001', 'status' => 'Fechado', 'dataFechamento' => '2027-01-15'])
        ->assertExactJson(['ok' => true, 'criadoFechamento' => true, 'fechamento' => 'op_fechamentos', 'categoria' => 'Acompanhamento']);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'AC0001', 'status' => 'Fechado'])->assertJson(['criadoFechamento' => false, 'jaExistia' => true]);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'PR0001', 'status' => 'Fechado'])->assertJson(['fechamento' => 'op_vendas_servicos']);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'PC0001', 'status' => 'Fechado'])->assertJson(['fechamento' => 'op_fechamentos']);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'CR0001', 'status' => 'Fechado'])->assertJson(['fechamento' => 'op_fechamentos_cirurgia']);

    ($this->in)($this->a, function () {
        expect(Fechamento::query()->count())->toBe(2)
            ->and(Fechamento::query()->where('codigo', 'AC0001')->sole()->only(['categoria', 'tipo', 'data_fechamento', 'status']))
            ->toBe(['categoria' => 'Acompanhamento', 'tipo' => 'Plano Acompanhamento', 'data_fechamento' => '2027-01-15', 'status' => 'Fechado'])
            ->and(VendaServico::query()->sole()->only(['servico', 'consultora']))->toBe(['servico' => 'Plano Protocolo', 'consultora' => $this->owner->name])
            ->and(FechamentoCirurgia::query()->sole()->getAttribute('data_cirurgia'))->toBeNull();
    });

    // A agenda lista os pacotes por categoria (Procedimento não aparece em Acompanhamento) e agenda a sessão.
    ($this->api)('listarFechamentos', ['categoria' => 'Acompanhamento'])->assertJsonPath('total', 1)
        ->assertJsonPath('fechamentos.0.codigo', 'AC0001')->assertJsonPath('fechamentos.0.tempoPrevisto', 6)
        ->assertJsonPath('fechamentos.0.dataFechamento', '2027-01-15');
    ($this->api)('listarFechamentos', ['categoria' => 'Cirurgia'])->assertJsonPath('fechamentos.0.consultora', $this->owner->name);
    ($this->api)('novaConsulta', ['nome' => 'Luiza Prado', 'idPaciente' => 'P0001', 'tipoConsulta' => 'Acompanhamento', 'codigoServicoPai' => 'AC0001'])->assertJson(['id' => 'SA0001']);
    ($this->api)('listarOrcamentosAbertos', ['status' => 'Fechado'])->assertJsonPath('total', 4);
});

it('reabrir apaga o pacote, mas não quando já tem pagamento', function () {
    ($this->orc)('Acompanhamento');
    ($this->orc)('Protocolo');
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'AC0001', 'status' => 'Fechado']);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'PR0001', 'status' => 'Fechado']);
    ($this->api)('recebimento', ['idServico' => 'PR0001', 'idPaciente' => 'P0001', 'nome' => 'Luiza Prado', 'valor' => 100, 'formaPagamento' => 'Pix']);

    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'AC0001', 'status' => 'Perdido'])->assertJson(['ok' => true, 'fechamentoRemovido' => true]);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'PR0001', 'status' => 'Perdido'])->assertStatus(422)
        ->assertJson(['erro' => 'Não dá pra reabrir: esse orçamento já foi fechado e tem pagamento vinculado. Apague os recebimentos primeiro em Histórico de Entradas.']);

    ($this->in)($this->a, function () {
        expect(Fechamento::query()->count())->toBe(0)
            ->and(VendaServico::query()->count())->toBe(1)
            ->and(Orcamento::query()->where('codigo_servico', 'PR0001')->sole()->status)->toBe('Fechado')
            ->and(Orcamento::query()->where('codigo_servico', 'AC0001')->sole()->status)->toBe('Perdido');
    });
});

it('excluir é recusado quando já virou pacote ou tem recebimento', function () {
    ($this->orc)('Acompanhamento');
    ($this->orc)('Cirurgia');
    ($this->orc)('Procedimento');
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'AC0001', 'status' => 'Fechado']);
    ($this->api)('recebimento', ['idServico' => 'CR0001', 'idPaciente' => 'P0001', 'nome' => 'Luiza Prado', 'valor' => 50]);

    ($this->api)('removerOrcamento', ['idServico' => 'AC0001'])->assertStatus(422)->assertJson(['erro' => 'não dá pra excluir: AC0001 já virou fechamento. Cancele o fechamento primeiro se foi engano.']);
    ($this->api)('removerOrcamento', ['idServico' => 'CR0001'])->assertStatus(422)->assertJson(['erro' => 'não dá pra excluir: CR0001 tem recebimento vinculado. Apague os pagamentos primeiro em Histórico de Entradas.']);
    ($this->api)('removerOrcamento', ['idServico' => 'PC0001'])->assertExactJson(['ok' => true]);
    ($this->api)('removerOrcamento', ['idServico' => 'PC0001'])->assertStatus(422)->assertJson(['erro' => 'orçamento não encontrado: PC0001']);
});

it('pacote sem orçamento (feito direto no legado) recupera o orçamento ao mudar o status', function () {
    ($this->in)($this->a, fn () => FechamentoCirurgia::query()->create(['codigo' => 'CR0031', 'paciente' => 'Luiza Prado', 'paciente_codigo' => 'P0001', 'tipo' => 'Ninfoplastia', 'valor' => 9000, 'data_fechamento' => '2026-10-01', 'status' => 'Fechado']));

    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'CR0031', 'status' => 'Perdido'])->assertJson(['ok' => true]);
    ($this->in)($this->a, function () {
        expect(Orcamento::query()->sole()->only(['codigo_servico', 'categoria', 'tipo', 'status', 'data']))
            ->toBe(['codigo_servico' => 'CR0031', 'categoria' => 'Cirurgia', 'tipo' => 'Ninfoplastia', 'status' => 'Perdido', 'data' => '2026-10-01'])
            ->and(FechamentoCirurgia::query()->count())->toBe(0);
    });
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'XX0001', 'status' => 'Fechado'])->assertStatus(422);
});

it('isolamento por cliente e permissões das duas telas', function () {
    ($this->orc)('Acompanhamento');

    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('listarOrcamentosAbertos', ['status' => 'all'], $this->b)->assertJsonPath('total', 0);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'AC0001', 'status' => 'Fechado'], $this->b)->assertStatus(422);
    ($this->api)('removerOrcamento', ['idServico' => 'AC0001'], $this->b)->assertStatus(422);
    expect(($this->in)($this->a, fn () => Orcamento::query()->sole()->status))->toBe('Negociação em aberto');

    // Recepção tem as duas telas. O Financeiro não lista orçamentos em aberto; cria pela tela de Entradas e corrige pelo Painel Central (como no legado).
    ($this->as)($this->a, $this->member($this->a, 'reception'));
    ($this->api)('listarOrcamentosAbertos')->assertOk();
    ($this->as)($this->a, $this->member($this->a, 'finance'));
    ($this->api)('listarOrcamentosAbertos')->assertForbidden();
    $this->get($this->url($this->a, '/operacao/form-orcamento'))->assertForbidden();
    $this->get($this->url($this->a, '/operacao/form-orcamentos-abertos'))->assertForbidden();
});
