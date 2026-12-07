<?php

use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\Fechamento;
use App\Modules\Operacao\Models\Legado\Orcamento;
use App\Modules\Operacao\Models\Legado\VendaServico;

// MC08a: Painel Central copiado do legado (ADR 0012): ficha completa, alertas, ajustes e exclusões.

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
    ($this->as)($this->a, $this->owner);

    // Cenário: Clara com consulta paga a mais, pacote fechado parcialmente pago e um orçamento; outra paciente à parte.
    ($this->api)('cadastrarPaciente', ['nome' => 'Clara Nunes']);
    ($this->api)('cadastrarPaciente', ['nome' => 'Outra Pessoa']);
    ($this->api)('novaConsulta', ['nome' => 'Clara Nunes', 'idPaciente' => 'P0001', 'dataConsulta' => '2026-11-10', 'valorConsulta' => 500]);
    ($this->api)('orcamento', ['nome' => 'Clara Nunes', 'idPaciente' => 'P0001', 'categoria' => 'Acompanhamento', 'tipo' => 'SOP', 'valor' => 1000]);
    ($this->api)('atualizarStatusOrcamento', ['idServico' => 'AC0001', 'status' => 'Fechado']);
    ($this->api)('orcamento', ['nome' => 'Clara Nunes', 'idPaciente' => 'P0001', 'categoria' => 'Protocolo', 'tipo' => 'Peeling', 'valor' => 300]);
    ($this->api)('recebimento', ['idServico' => 'CONS0001', 'idPaciente' => 'P0001', 'nome' => 'Clara Nunes', 'valor' => 650, 'formaPagamento' => 'Pix']);
    ($this->api)('recebimento', ['idServico' => 'AC0001', 'idPaciente' => 'P0001', 'nome' => 'Clara Nunes', 'valor' => 400, 'formaPagamento' => 'Pix']);
    ($this->api)('novaConsulta', ['nome' => 'Outra Pessoa', 'idPaciente' => 'P0002', 'valorConsulta' => 200]);
});

it('a tela é a de produção, com os 5 scripts com nonce e sem o nome da clínica', function () {
    $resposta = $this->get($this->url($this->a, '/operacao/form-dashboard'))->assertOk()->assertSee('<title>Painel Central · Alfa</title>', false)
        ->assertDontSee('%%')->assertDontSee('Mychelle')->assertDontSee('Chris')->assertSee('profCurto = String(i.profissional);', false);
    preg_match("/'nonce-([^']+)'/", (string) $resposta->headers->get('Content-Security-Policy'), $n);
    preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/', (string) $resposta->getContent(), $inline);
    expect($inline[1])->toHaveCount(7)->each->toContain('nonce="'.$n[1].'"');
});

it('ficha completa: tudo da paciente e só dela', function () {
    $f = ($this->api)('fichaPaciente', ['idPaciente' => 'P0001', 'nome' => 'clara nunes'])->assertOk()->json();
    expect(collect($f['fechamentos'])->pluck('codigo')->all())->toBe(['AC0001'])
        ->and($f['fechamentos'][0])->toMatchArray(['tabela' => 'operacao_fechamentos', 'categoria' => 'Acompanhamento', 'tipo' => 'SOP', 'valor' => 1000, 'status' => 'Fechado'])
        ->and(collect($f['orcamentos'])->pluck('codigo')->sort()->values()->all())->toBe(['AC0001', 'PR0001'])
        ->and(collect($f['consultas'])->pluck('codigo')->all())->toBe(['CONS0001'])
        ->and(collect($f['recebimentos'])->sum('valor'))->toEqual(1050)
        ->and($f['produtos'])->toBe([]);
    ($this->api)('fichaPaciente', [])->assertStatus(422);
});

it('alertas: serviço pago a mais e orçamento fechado sem pacote', function () {
    ($this->api)('listarServicosComExcesso')->assertExactJson(['excessos' => [
        ['tipo' => 'Consulta', 'codigo' => 'CONS0001', 'paciente' => 'Clara Nunes', 'valor' => 500, 'pago' => 650, 'excesso' => 150],
    ], 'total' => 1, 'somaExcesso' => 150]);

    ($this->api)('listarOrcamentosFechadosSemFechamento')->assertExactJson(['orfaos' => [], 'total' => 0]);
    ($this->in)($this->a, fn () => Orcamento::query()->where('codigo_servico', 'PR0001')->update(['status' => 'Fechado']));
    ($this->api)('listarOrcamentosFechadosSemFechamento')->assertJsonPath('total', 1)->assertJsonPath('orfaos.0.codigo', 'PR0001');

    // Reabrir o órfão volta para negociação; com pacote ou pagamento, recusa.
    ($this->api)('reabrirOrcamento', ['idServico' => 'PR0001'])->assertExactJson(['ok' => true]);
    expect(($this->in)($this->a, fn () => Orcamento::query()->where('codigo_servico', 'PR0001')->value('status')))->toBe('Negociação em aberto');
    ($this->api)('reabrirOrcamento', ['idServico' => 'AC0001'])->assertStatus(422)->assertJson(['erro' => 'não dá pra reabrir: já existe fechamento AC0001']);
});

it('ajustar valor do serviço em cada tabela', function () {
    ($this->api)('ajustarValorServico', ['tipo' => 'Consulta', 'codigo' => 'CONS0001', 'valor' => 650])->assertExactJson(['ok' => true]);
    ($this->api)('ajustarValorServico', ['tipo' => 'Acompanhamento', 'codigo' => 'AC0001', 'valor' => 1200])->assertOk();
    ($this->api)('ajustarValorServico', ['tipo' => 'Protocolo', 'codigo' => 'PR0001', 'valor' => 10])->assertStatus(422);
    ($this->api)('ajustarValorServico', ['tipo' => 'Outro', 'codigo' => 'CONS0001', 'valor' => 1])->assertStatus(422)->assertJson(['erro' => 'tipo inválido: Outro']);
    ($this->api)('ajustarValorServico', ['tipo' => 'Consulta', 'codigo' => 'CONS0001', 'valor' => 0])->assertStatus(422);

    expect(($this->in)($this->a, fn () => [(float) Consulta::query()->where('codigo', 'CONS0001')->value('valor_consulta'), (float) Fechamento::query()->value('valor')]))->toBe([650.0, 1200.0]);
    ($this->api)('listarServicosComExcesso')->assertJsonPath('total', 0);
});

it('excluir com pagamento só com "remover pagamentos junto"; pacote apagado solta as sessões', function () {
    $cons = ($this->api)('listarAgendamentos')->json('agendamentos');
    $linhaClara = collect($cons)->firstWhere('idConsulta', 'CONS0001')['linha'];
    ($this->api)('removerAgendamento', ['linha' => $linhaClara])->assertStatus(422)
        ->assertJson(['erro' => 'Esse serviço tem 1 pagamento(s) vinculado(s) somando R$ 650,00. Apague os recebimentos primeiro em Histórico de Entradas, ou marque "remover pagamentos junto" pra apagar tudo de uma vez.']);
    ($this->api)('removerAgendamento', ['linha' => $linhaClara, 'forcarRemocaoRCs' => true])->assertExactJson(['ok' => true, 'codigo' => 'CONS0001', 'rcsRemovidos' => 1]);
    ($this->api)('removerAgendamento', ['linha' => collect($cons)->firstWhere('idConsulta', 'CONS0002')['linha']])->assertJson(['rcsRemovidos' => 0]);

    ($this->api)('novaConsulta', ['nome' => 'Clara Nunes', 'idPaciente' => 'P0001', 'tipoConsulta' => 'Acompanhamento', 'codigoServicoPai' => 'AC0001']);
    $id = ($this->api)('listarFechamentos', ['categoria' => 'Acompanhamento'])->json('fechamentos.0.id');
    ($this->api)('removerFechamento', ['categoria' => 'Acompanhamento', 'id' => $id, 'forcarRemocaoRCs' => true])->assertExactJson(['ok' => true, 'rcsRemovidos' => 1]);
    ($this->in)($this->a, function () {
        expect(Fechamento::query()->count())->toBe(0)
            ->and(Consulta::query()->where('codigo', 'SA0001')->value('codigo_servico_pai'))->toBeNull()
            ->and(Entrada::query()->count())->toBe(0);
    });

    $vp = ($this->api)('vendaProduto', ['nome' => 'Clara Nunes', 'idPaciente' => 'P0001', 'produto' => 'Sérum', 'valor' => 90])->json('linha');
    ($this->api)('removerVendaProduto', ['linha' => $vp])->assertExactJson(['ok' => true, 'rcsRemovidos' => 0]);
});

it('isolamento e permissão: Painel Central é do Financeiro; a Recepção não vê', function () {
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('fichaPaciente', ['idPaciente' => 'P0001'], $this->b)->assertExactJson(['fechamentos' => [], 'orcamentos' => [], 'consultas' => [], 'produtos' => [], 'recebimentos' => []]);
    ($this->api)('ajustarValorServico', ['tipo' => 'Consulta', 'codigo' => 'CONS0001', 'valor' => 1], $this->b)->assertStatus(422);
    expect(($this->in)($this->a, fn () => (float) VendaServico::query()->count()))->toBe(0.0);

    ($this->as)($this->a, $this->member($this->a, 'finance'));
    $this->get($this->url($this->a, '/operacao/form-dashboard'))->assertOk();
    ($this->api)('fichaPaciente', ['idPaciente' => 'P0001'])->assertOk();

    ($this->as)($this->a, $this->member($this->a, 'reception'));
    $this->get($this->url($this->a, '/operacao/form-dashboard'))->assertForbidden();
    ($this->api)('listarServicosComExcesso')->assertForbidden();
});
