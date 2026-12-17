<?php

use App\Core\Audit\Models\AuditLog;
use App\Modules\Operacao\Pinhabel\Models\Catalogo;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\Pessoa;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use App\Modules\Operacao\Pinhabel\Models\VendaProtocolo;
use App\Modules\PainelComercial\Models\MetasDoMes;
use App\Modules\PainelComercial\Models\Vendedora;

// GE3 (ADR 0021): Painel Comercial. As regras de comissão são as da produção; aqui cada uma tem um número conferido à mão.

beforeEach(function () {
    $this->travelTo('2026-11-10 12:00:00');
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $t) {
        $this->enable($t, 'operacao', ['pinhabel_painel', 'pinhabel_comercial']);
        $this->enableExternos($t, 'painelcomercial', 'painelcontrole');
    }
    $this->dona = $this->member($this->a, 'tenant_owner');
    $this->login($this->a, $this->dona);
    $this->dados = fn (string $tela, string $consulta = '') => $this->getJson($this->url($this->a, "/painel-comercial/dados/{$tela}{$consulta}"));
    $this->metas = fn (array $mais = []): array => array_replace_recursive(MetasDoMes::PADRAO, [
        'minima' => ['faturamento' => 20000, 'tm' => 10000], 'ideal' => ['faturamento' => 50000, 'tm' => 15000], 'superada' => ['faturamento' => 100000, 'tm' => 20000], 'extras' => [],
    ], $mais);
    $this->salvar = fn (string $mes, array $metas, array $vendedoras = ['Ana', 'Bia'], int $revisao = 0) => $this->putJson($this->url($this->a, '/painel-comercial/dados/configuracoes'), ['mes' => $mes, 'metas' => $metas, 'revisao' => $revisao, 'vendedoras' => array_map(fn (string|array $v): array => is_array($v) ? $v : ['nome' => $v], $vendedoras)]);
    $this->n = 0;
    $this->cirurgia = fn (string $quem, string $data, float $valor, string $status = 'Ativa') => FechamentoCirurgia::query()->create(['codigo' => 'C'.++$this->n, 'paciente' => 'Paciente '.$this->n, 'consultora' => $quem, 'data_cirurgia' => $data, 'valor' => $valor, 'valor_reserva' => 0, 'status' => $status]);
    $this->consulta = fn (string $quem, string $data, float $valor, array $mais = []) => Consulta::query()->create($mais + ['codigo' => 'CS'.++$this->n, 'paciente' => 'Paciente '.$this->n, 'consultora' => $quem, 'medico' => 'Médico Teste', 'data_consulta' => $data, 'valor_consulta' => $valor, 'status' => 'Ativa']);
    $this->protocolo = fn (string $quem, string $data, float $valor, float $comissao) => VendaProtocolo::query()->create(['codigo' => 'PT'.++$this->n, 'data' => $data, 'paciente' => 'Paciente '.$this->n, 'consultora' => $quem, 'valor' => $valor, 'comissao' => $comissao, 'status' => 'Ativa']);
    $this->produto = fn (string $quem, string $data, float $valor, array $mais = []) => VendaProduto::query()->create($mais + ['codigo' => 'PR'.++$this->n, 'data' => $data, 'paciente' => 'Paciente '.$this->n, 'consultora' => $quem, 'produto' => 'Creme', 'valor' => $valor, 'status' => 'Ativa']);
});

it('as telas da gestão saem limpas, com a marca do cliente', function () {
    foreach (['', '/previsibilidade', '/configuracoes', '/previa', '/meu'] as $caminho) {
        $r = $this->get($this->url($this->a, '/painel-comercial'.$caminho))->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        expect((string) $r->getContent())->toContain('Alfa')->not->toContain('%%')->not->toContain('Pinhabel')->not->toContain('https://')->not->toContain('LOGIN_PASSWORD');
    }
});

it('paga por categoria, com a cirurgia presa à meta do time', function () {
    ($this->salvar)('2026-11', ($this->metas)(['extras' => [['descricao' => 'Meta', 'atingida' => true], ['descricao' => 'Outra', 'atingida' => false]]]))->assertOk();
    $this->context()->run($this->a, function (): void {
        ($this->cirurgia)('Ana', '2026-11-05', 30000);
        ($this->cirurgia)('Bia', '25/11/2026', 25000);
        ($this->cirurgia)('Bia', '2026-11-26', 90000, 'Cancelada');
        ($this->cirurgia)('Bia', 'a combinar', 90000);
        ($this->consulta)('ANA ', '2026-11-03', 700);
        ($this->consulta)('Bia', '2026-11-30', 800);
        ($this->consulta)('Ana', '2026-11-04', 700, ['tipo_atendimento' => 'Plano']);
        ($this->consulta)('Ana', '2026-11-04', 700, ['tipo_consulta' => 'Retorno pós-operatório']);
        ($this->consulta)('Ana', '2026-12-01', 700);
        ($this->produto)('Ana', '2026-11-07', 200);
        ($this->produto)('Ana', '2026-11-07', 999, ['orcamento' => 'Em aberto']);
        ($this->protocolo)('Bia', '2026-11-08', 3000, 150);
        ($this->produto)('Quem saiu', '2026-11-09', 100);
    });

    $t = ($this->dados)('gestao', '?mes=2026-11')->assertOk()->assertJsonPath('totais.nivel', 'ideal')->assertJsonPath('paga_aplicacoes', false)->json('totais');
    // Cirurgias 55.000 (Ideal: 0,8%), consultas 1.500 (5%), produtos 300 (5%), protocolo 3.000 (1%), uma meta extra para cada uma.
    expect($t['tm'])->toEqual(27500)
        ->and([$t['time']['cirurgias']['com'], $t['time']['consultas']['com'], $t['time']['produtos']['com'], $t['time']['protocolos']['com'], $t['time']['aplicacoes']['com'], $t['time']['extras']])->toEqual([440, 75, 15, 30, 0, 200])
        ->and($t['time']['comissao'])->toEqual(760)->and($t['time']['faturamento'])->toEqual(59800)
        ->and(array_column($t['vendedoras'], 'nome'))->toBe(['Ana', 'Bia'])
        // Ana: 30.000×0,8% + 700×5% + 200×5% + 100. Bia: 25.000×0,8% + 800×5% + 3.000×1% + 100.
        ->and(array_column($t['vendedoras'], 'comissao'))->toEqual([385, 370])
        ->and($t['vendedoras'][1]['cirurgias']['itens'])->toHaveCount(1)->and($t['vendedoras'][1]['cirurgias']['itens'][0]['data'])->toBe('2026-11-25');
});

it('abaixo da Mínima a cirurgia paga zero e o resto continua', function () {
    ($this->salvar)('2026-11', ($this->metas)())->assertOk();
    $this->context()->run($this->a, function (): void {
        ($this->cirurgia)('Ana', '2026-11-05', 19999);
        ($this->consulta)('Ana', '2026-11-03', 1000);
    });
    $t = ($this->dados)('gestao')->assertJsonPath('mes', '2026-11')->assertJsonPath('totais.nivel', null)->json('totais');
    expect($t['time']['cirurgias'])->toMatchArray(['qtd' => 1, 'fat' => 19999, 'com' => 0])->and($t['time']['comissao'])->toEqual(50);
});

it('o valor fixo das aplicações vale pelo mês da venda, qualquer que seja o dia, e acaba em outubro de 2026', function () {
    ($this->salvar)('2026-09', ($this->metas)())->assertOk();
    $this->context()->run($this->a, function (): void {
        ($this->protocolo)('Ana', '2026-09-05', 3000, 150);
        ($this->protocolo)('Ana', '2026-09-25', 1000, 0);
        ($this->produto)('Ana', '2026-09-26', 500, ['produto' => 'Mounjaro 2,5 mg']);
        ($this->produto)('Ana', '2026-09-26', 40, ['produto' => 'Aplicação de Mounjaro']);
        ($this->protocolo)('Ana', '2026-10-05', 3000, 150);
    });
    $set = ($this->dados)('gestao', '?mes=2026-09')->assertJsonPath('paga_aplicacoes', true)->json('totais.time');
    // 150 gravados (3 meses) + 50 das duas vendas sem valor gravado; 1% sobre 4.500. "Aplicação" é produto comum.
    expect($set['aplicacoes'])->toEqual(['meses' => 5, 'com' => 250])->and($set['protocolos']['com'])->toEqual(45)->and($set['produtos']['fat'])->toEqual(40);
    $out = ($this->dados)('gestao', '?mes=2026-10')->json('totais.time');
    expect($out['aplicacoes'])->toEqual(['meses' => 0, 'com' => 0])->and($out['comissao'])->toEqual(30);
});

it('consulta sem valor gravado usa o preço do tipo cadastrado na Operação', function () {
    $this->context()->run($this->a, function (): void {
        Catalogo::query()->create(['tipo' => 'tipos_consulta', 'nome' => 'Consulta Clínica', 'valor' => 700]);
        Catalogo::query()->create(['tipo' => 'tipos_consulta', 'nome' => 'Consulta Online', 'valor' => 800]);
        ($this->consulta)('Ana', '2026-11-03', 0, ['tipo_consulta' => 'consulta online']);
        ($this->consulta)('Ana', '2026-11-03', 0);
        ($this->consulta)('Ana', '2026-11-03', 650, ['tipo_consulta' => 'Consulta Online']);
    });
    expect(($this->dados)('gestao')->json('totais.time.consultas.fat'))->toEqual(2150);
});

it('a previsão soma de hoje em diante e só projeta bonificação no mês que alcança a meta', function () {
    ($this->salvar)('2026-11', ($this->metas)())->assertOk();
    $this->context()->run($this->a, function (): void {
        ($this->consulta)('Ana', '2026-11-09', 700);
        ($this->consulta)('Ana', '2026-11-10', 1000);
        ($this->consulta)('Bia', '2026-11-20', 700, ['tipo_atendimento' => 'Cortesia']);
        ($this->cirurgia)('ana', '2026-11-30', 20000);
        ($this->cirurgia)('Bia', '2027-01-15', 5000);
        ($this->cirurgia)('Bia', 'a combinar', 8000);
        ($this->cirurgia)('Bia', '', 1000, 'Cancelada');
    });
    $p = ($this->dados)('previsibilidade')->assertOk()->assertJsonCount(1, 'sem_data')->assertJsonPath('divisor', 2)->json();
    expect(array_column($p['meses'], 'mes'))->toBe(['2026-11', '2027-01'])
        ->and($p['meses'][0]['consultas'])->toHaveCount(2)->and($p['meses'][0]['consultas_fat'])->toEqual(1000)
        // 20.000×0,5% + 1.000×5%
        ->and(array_column($p['meses'], 'comissao'))->toEqual([150, 0])
        ->and($p['meses'][0]['cirurgias'][0]['vendedora'])->toBe('Ana');
});

it('cada mês guarda a sua configuração e o mês sem configuração usa a anterior', function () {
    ($this->dados)('configuracoes', '?mes=2026-05')->assertOk()->assertJsonPath('revisao', 0)->assertJsonPath('herdada_de', null)->assertJsonPath('metas.percentuais.consulta', 5)->assertJsonPath('metas.minima.faturamento', 0);
    ($this->salvar)('2026-08', ($this->metas)(['minima' => ['faturamento' => 8000]]))->assertOk()->assertJsonPath('revisao', 1);
    ($this->salvar)('2026-11', ($this->metas)(['minima' => ['faturamento' => 11000]]))->assertOk();
    $minima = fn (string $mes) => ($this->dados)('configuracoes', "?mes={$mes}")->json('metas.minima.faturamento');
    expect([$minima('2026-05'), $minima('2026-08'), $minima('2026-10'), $minima('2026-12')])->toEqual([11000, 8000, 8000, 11000]);
    ($this->dados)('configuracoes', '?mes=2026-10')->assertJsonPath('herdada_de', '2026-08');

    // Outra aba com a leitura antiga não apaga o que foi salvo.
    ($this->salvar)('2026-08', ($this->metas)(), revisao: 0)->assertStatus(409);
    ($this->salvar)('2026-08', ($this->metas)(), revisao: 1)->assertOk()->assertJsonPath('revisao', 2);
    $this->context()->run($this->a, function (): void {
        expect(MetasDoMes::query()->count())->toBe(2)->and(AuditLog::query()->where('action', 'painelcomercial.metas.salvas')->count())->toBe(3);
    });
});

it('recusa valores inválidos e vendedora repetida, e mantém o registro de quem continua', function () {
    ($this->salvar)('2026-11', ($this->metas)(), ['Ana', 'Bia'])->assertOk();
    $id = fn (string $nome) => $this->context()->run($this->a, fn () => Vendedora::query()->where('nome', $nome)->value('id'));
    $ana = $id('Ana');
    ($this->salvar)('2026-11', ($this->metas)(), ['Bia', 'bia'], 1)->assertStatus(422);
    ($this->salvar)('2026-11', ($this->metas)(['percentuais' => ['consulta' => 500]]), revisao: 1)->assertStatus(422);
    ($this->salvar)('2026-11', ($this->metas)(['minima' => ['faturamento' => -1]]), revisao: 1)->assertStatus(422);
    ($this->salvar)('2026-13', ($this->metas)())->assertStatus(422);
    ($this->salvar)('2026-11', ($this->metas)(), ['Carla', 'Aná'], 1)->assertOk();
    expect($id('Aná'))->toBe($ana)->and($id('Bia'))->toBeNull();
    expect(array_column(($this->dados)('configuracoes')->json('vendedoras'), 'nome'))->toBe(['Carla', 'Aná']);
});

it('um cliente não vê os números do outro e só a Administração abre', function () {
    ($this->salvar)('2026-11', ($this->metas)())->assertOk();
    $this->context()->run($this->a, fn () => ($this->cirurgia)('Ana', '2026-11-20', 30000));
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    $this->getJson($this->url($this->b, '/painel-comercial/dados/gestao?mes=2026-11'))->assertOk()->assertJsonPath('vendedoras', [])->assertJsonPath('totais.time.cirurgias.qtd', 0)->assertJsonPath('metas.minima.faturamento', 0);
    $this->getJson($this->url($this->b, '/painel-comercial/dados/previsibilidade'))->assertOk()->assertJsonCount(0, 'meses');
    $this->getJson($this->url($this->b, '/painel-comercial/dados/configuracoes'))->assertOk()->assertJsonPath('consultoras', []);
    foreach (['manager', 'reception', 'doctor'] as $perfil) {
        $this->flushSession();
        $this->login($this->a, $this->member($this->a, $perfil));
        $this->get($this->url($this->a, '/painel-comercial'))->assertForbidden();
        ($this->dados)('gestao')->assertForbidden();
        ($this->salvar)('2026-11', ($this->metas)(), revisao: 1)->assertForbidden();
    }
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'tenant_admin'));
    ($this->dados)('gestao')->assertOk();
});

it('o card Gestão e a aba Bonificações abrem o módulo, e o link antigo da vendedora abre o painel dela', function () {
    $contexto = function (string $caminho, string $nome): array {
        $html = (string) $this->get($this->url($this->a, $caminho))->assertOk()->getContent();
        preg_match('/window\.'.$nome.' = (\{.*?\});<\/script>/', $html, $m);

        return json_decode($m[1], true);
    };
    $gestao = function (?string $url) use ($contexto): ?string {
        $this->context()->run($this->a, fn () => Pessoa::query()->updateOrCreate(['user_id' => $this->dona->id], ['url_gestao' => $url]));

        return $contexto('/operacao/pinhabel', 'OP_CONTEXTO')['urlGestao'];
    };
    expect($gestao(null))->toBe('/painel-comercial')
        ->and($gestao('https://painelcomercial.clinicapinhabel.com.br/'))->toBe('/painel-comercial')
        ->and($gestao('https://painelcentral.clinicapinhabel.com.br/'))->toBe('/painel-controle')
        ->and($gestao('https://painelcomercial.clinicapinhabel.com.br/v/exemplo'))->toBe('/painel-comercial/meu')
        ->and($contexto('/painel-controle', 'MS_CONTEXTO')['comercialUrl'])->toBe('/painel-comercial');

    // Sem o módulo, a aba some e o card fica com o endereço do cadastro.
    $c = $this->tenant('gama');
    $this->enable($c, 'operacao', ['pinhabel_painel', 'pinhabel_comercial']);
    $this->enableExternos($c, 'painelcontrole');
    $this->flushSession();
    $this->a = $c;
    $this->dona = $this->member($c, 'tenant_owner');
    $this->login($c, $this->dona);
    expect($contexto('/painel-controle', 'MS_CONTEXTO')['comercialUrl'])->toBeNull()->and($gestao(null))->toBeNull();
});
