<?php

use App\Core\Audit\Models\AuditLog;
use App\Core\Employees\AccessProfiles;
use App\Core\Employees\Profile;
use App\Core\Modules\Models\TenantModule;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Modules\Bonificacoes\Models\Estado;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use App\Modules\PainelComercial\Models\MetasDoMes;
use App\Modules\PainelComercial\Models\Pdi;
use App\Modules\PainelComercial\Models\Vendedora;

// GE4 (ADR 0021): painel individual, prévia pela regra do simulador e PDI. Números inventados e conferidos à mão.

beforeEach(function () {
    $this->travelTo('2026-10-10 12:00:00');
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $t) {
        $this->enable($t, 'operacao', ['pinhabel_painel', 'pinhabel_comercial']);
        $this->enableExternos($t, 'painelcomercial', 'bonificacoes');
    }
    $this->dona = $this->member($this->a, 'tenant_owner');
    $this->ana = $this->member($this->a, 'reception');
    $this->bia = $this->member($this->a, 'reception');
    $this->entrar = function (User $quem, $tenant = null): void {
        $this->flushSession();
        $this->login($tenant ?? $this->a, $quem);
    };
    $this->api = fn (string $caminho) => $this->getJson($this->url($this->a, '/painel-comercial/dados/'.$caminho));
    $this->vinculo = fn (User $u): string => $this->context()->run($this->a, fn () => Membership::query()->where('user_id', $u->id)->sole()->public_id);
    $this->salvar = fn (array $vendedoras, int $revisao = 0) => $this->putJson($this->url($this->a, '/painel-comercial/dados/configuracoes'), [
        'mes' => '2026-09', 'revisao' => $revisao, 'vendedoras' => $vendedoras,
        'metas' => array_replace_recursive(MetasDoMes::PADRAO, ['minima' => ['faturamento' => 20000], 'ideal' => ['faturamento' => 500000], 'superada' => ['faturamento' => 900000], 'extras' => []]),
    ]);
    $this->id = fn (string $nome): int => $this->context()->run($this->a, fn () => Vendedora::query()->where('nome', $nome)->sole()->id);

    $this->entrar->__invoke($this->dona);
    ($this->salvar)([['nome' => 'Ana', 'usuario' => ($this->vinculo)($this->ana)], ['nome' => 'Bia', 'usuario' => ($this->vinculo)($this->bia)]])->assertOk();

    $this->context()->run($this->a, function (): void {
        $n = 0;
        foreach (['2026-09-05', '2026-10-05', '2026-11-05'] as $dia) {
            foreach (['Ana', 'Bia'] as $quem) {
                FechamentoCirurgia::query()->create(['codigo' => 'C'.++$n, 'paciente' => "Paciente de {$quem}", 'consultora' => $quem, 'data_cirurgia' => $dia, 'valor' => 60000, 'valor_reserva' => 0, 'status' => 'Ativa']);
            }
            Consulta::query()->create(['codigo' => 'S'.++$n, 'paciente' => 'Paciente de Ana', 'consultora' => 'Ana', 'medico' => 'Médico Teste', 'data_consulta' => $dia, 'valor_consulta' => 1000, 'status' => 'Ativa']);
        }
    });
    $mes = fn (string $id, string $rotulo): array => [
        'id' => $id, 'rotulo' => $rotulo,
        'fontes' => [
            ['id' => 'f1', 'nome' => 'Cirurgias', 'quantidade' => 10, 'ticket' => 10000, 'faturamento' => 100000, 'pct' => 2],
            ['id' => 'f2', 'nome' => 'Consultas', 'quantidade' => 0, 'ticket' => 0, 'faturamento' => 5000, 'pct' => 10],
        ],
        'metas_gerais' => [
            ['indicador' => 'Avaliação', 'tipo' => 'numerica', 'direcao' => 'maior', 'meta' => 10, 'realizado' => 10, 'premio' => ['base' => 'fixo', 'valor' => 200]],
            ['indicador' => 'Meta da clínica', 'tipo' => 'numerica', 'direcao' => 'maior', 'meta' => 1, 'realizado' => 1, 'fontes' => ['f1'], 'premio' => ['base' => 'faturamento', 'valor' => 1]],
            ['indicador' => 'Não cumprida', 'tipo' => 'numerica', 'direcao' => 'maior', 'meta' => 10, 'realizado' => 9, 'premio' => ['base' => 'fixo', 'valor' => 9999]],
        ],
        'pessoas' => [
            'p1' => ['pesos' => ['f1' => 60, 'f2' => 50], 'metas' => [
                ['indicador' => 'Faturamento de cirurgias', 'tipo' => 'financeira', 'direcao' => 'maior', 'meta' => 100000, 'realizado' => 0, 'peso' => 50],
                ['indicador' => 'No-show', 'tipo' => 'numerica', 'direcao' => 'menor', 'meta' => 10, 'realizado' => 12, 'peso' => 50],
                ['indicador' => 'Extra', 'tipo' => 'numerica', 'direcao' => 'maior', 'meta' => 10, 'realizado' => 0, 'peso' => 50, 'extra' => true],
            ]],
            'p2' => ['pesos' => ['f1' => 40], 'metas' => [['indicador' => 'Resposta', 'tipo' => 'numerica', 'direcao' => 'maior', 'meta' => 100, 'realizado' => 70, 'peso' => 100]]],
        ],
    ];
    $this->simulador = fn (array $meses) => $this->context()->run($this->a, fn () => Estado::query()->create(['versao' => 1, 'revisao' => 1, 'estado' => json_decode((string) json_encode([
        'cadastro' => ['pessoas' => [['id' => 'p1', 'nome' => 'ANA'], ['id' => 'p2', 'nome' => 'Bia']], 'faixas' => [
            ['rotulo' => 'Meta superada', 'de' => 120, 'multiplicador' => 120], ['rotulo' => 'Meta mínima', 'de' => 80, 'multiplicador' => 80], ['rotulo' => 'Meta ideal', 'de' => 100, 'multiplicador' => 100],
        ]],
        'meses' => array_map(fn (string $r): array => $mes('m'.crc32($r), $r), $meses),
    ]))]));
    $this->plano = fn (array $pontos, int $revisao = 0) => $this->putJson($this->url($this->a, '/painel-comercial/dados/pdi/'.($this->id)('Ana')), compact('pontos', 'revisao'));
});

it('a regra do simulador paga pela fonte, pelo peso e pela faixa de cada pessoa', function () {
    ($this->simulador)(['outubro 2026']);
    $r = ($this->api)('previa?mes=2026-10')->assertOk()->assertJsonPath('simulador', true)->assertJsonPath('paga_aplicacoes', false)->json();
    [$ana, $bia] = $r['totais']['vendedoras'];
    // Ana: metas 120% e 80%, média 100 = ideal. 120.000×2%×60% + 1.000×10%×50% + prêmio de 200 + 1% de 100.000 ÷ 2 pessoas.
    expect([$ana['faixa'], $ana['cirurgias']['com'], $ana['consultas']['com'], $ana['premio'], $ana['comissao']])->toEqual(['Meta ideal', 1440, 50, 700, 2190])
        // Bia: 70%, abaixo de todas as faixas: só o prêmio das metas gerais.
        ->and([$bia['faixa'], $bia['cirurgias']['com'], $bia['comissao']])->toEqual(['Abaixo da mínima', 0, 700])
        ->and($r['totais']['time']['comissao'])->toEqual(2890)->and($r['totais']['time']['cirurgias']['fat'])->toEqual(120000)
        ->and($r['fontes'][0])->toEqual(['nome' => 'Cirurgias', 'categoria' => 'cirurgias', 'atual' => 120000, 'meta' => 100000, 'pct' => 2, 'qtd_meta' => 10])
        ->and($r['fontes'][1]['qtd_meta'])->toBeNull();
});

it('nesta regra o produto com Mounjaro no nome conta como protocolo', function () {
    ($this->simulador)(['Outubro 2026']);
    $this->context()->run($this->a, function (): void {
        foreach (['Creme', 'Aplicação de Mounjaro'] as $i => $produto) {
            VendaProduto::query()->create(['codigo' => "P{$i}", 'data' => '2026-10-06', 'paciente' => 'Paciente', 'consultora' => 'Ana', 'produto' => $produto, 'valor' => 100, 'status' => 'Ativa']);
        }
    });
    $t = ($this->api)('previa?mes=2026-10')->json('totais.time');
    expect([$t['produtos']['qtd'], $t['protocolos']['qtd']])->toBe([1, 1]);
});

it('o painel da vendedora usa o simulador de outubro em diante, e a tela Gestão continua na regra das Configurações', function () {
    ($this->simulador)(['Setembro 2026', 'Outubro 2026']);
    // Regra das Configurações: 120.000 passa a Mínima (0,5%). Ana: 60.000×0,5% + 1.000×5%.
    expect(($this->api)('gestao?mes=2026-10')->json('totais.time.comissao'))->toEqual(650);
    // A prévia usa o simulador em qualquer mês que ele tenha.
    ($this->api)('previa?mes=2026-09')->assertJsonPath('simulador', true);
    ($this->api)('previa/'.($this->id)('Ana').'?mes=2026-09')->assertJsonPath('simulador', true);

    ($this->entrar)($this->ana);
    $mes = fn (string $m): array => ($this->api)("meu?mes={$m}")->assertOk()->json();
    expect([$mes('2026-09')['simulador'], $mes('2026-09')['quadro']['comissao'], $mes('2026-09')['nivel'], $mes('2026-09')['proximo']])->toEqual([false, 350, 'minima', 'ideal'])
        // Prevista: 60.000×0,8% + 50.
        ->and($mes('2026-09')['prevista'])->toEqual(530)
        ->and([$mes('2026-10')['simulador'], $mes('2026-10')['quadro']['comissao'], $mes('2026-10')['proximo']])->toEqual([true, 2190, 'superada'])
        // O simulador não tem novembro: volta a regra das Configurações.
        ->and([$mes('2026-11')['simulador'], $mes('2026-11')['quadro']['comissao']])->toEqual([false, 350]);
});

it('a vendedora vê só os números dela e não abre as telas da gestão', function () {
    ($this->entrar)($this->bia);
    $this->get($this->url($this->a, '/painel-comercial/meu'))->assertOk();
    // Dizer quem é no endereço não muda nada.
    $r = ($this->api)('meu?mes=2026-10&vendedora='.($this->id)('Ana'))->assertOk()->assertJsonPath('nome', 'Bia');
    expect((string) $r->getContent())->not->toContain('Ana')->not->toContain('121000');
    foreach (['', '/configuracoes', '/previa', '/previa/'.($this->id)('Ana'), '/dados/gestao', '/dados/previa', '/dados/previa/'.($this->id)('Ana'), '/dados/pdi/'.($this->id)('Ana')] as $caminho) {
        $this->getJson($this->url($this->a, '/painel-comercial'.$caminho))->assertForbidden();
    }
    $this->get($this->url($this->a, '/'))->assertOk()->assertSee('Minha bonificação');

    // Quem não está ligado a uma vendedora recebe o aviso, e o menu não mostra o painel.
    ($this->entrar)($this->member($this->a, 'reception'));
    expect(($this->api)('meu')->assertNotFound()->json('erro'))->toContain('não está ligado');
    $this->get($this->url($this->a, '/'))->assertOk()->assertDontSee('Minha bonificação');
    // Perfil sem a permissão não entra.
    ($this->entrar)($this->member($this->a, 'doctor'));
    ($this->api)('meu')->assertForbidden();
});

it('abre para a vendedora com o perfil Comum, que tem alcance por unidade', function () {
    $carla = User::factory()->create();
    $this->context()->run($this->a, function () use ($carla): void {
        Membership::query()->create(['user_id' => $carla->id, 'status' => 'active'])->assignRole(app(AccessProfiles::class)->role(Profile::Comum));
        Vendedora::query()->where('nome', 'Bia')->sole()->fill(['user_id' => $carla->id])->save();
    });
    ($this->entrar)($carla);
    ($this->api)('meu')->assertOk()->assertJsonPath('nome', 'Bia');
    ($this->api)('gestao')->assertForbidden();
});

it('a gestão escreve o plano e a vendedora só marca a tarefa e escreve o resultado do plano dela', function () {
    $pontos = ($this->plano)([['titulo' => 'Abordagem', 'tarefas' => [['descricao' => 'Ligar em 1 hora', 'feito' => true, 'resultado' => 'inventado pela gestão']]]])->assertOk()->json('pontos');
    $tarefa = $pontos[0]['tarefas'][0];
    expect($tarefa)->toMatchArray(['feito' => false, 'resultado' => '']);
    $marcar = fn (array $mais = []) => $this->putJson($this->url($this->a, '/painel-comercial/dados/meu/pdi'), $mais + ['tarefa' => $tarefa['id'], 'feito' => true, 'resultado' => 'Subiu 10%']);

    ($this->entrar)($this->bia);
    $marcar()->assertStatus(409);
    ($this->api)('meu')->assertJsonPath('pdi', []);
    ($this->entrar)($this->ana);
    $marcar(['descricao' => 'Trocada', 'pontos' => [], 'titulo' => 'Trocado'])->assertOk();
    $marcar(['resultado' => str_repeat('a', 2001)])->assertStatus(422);
    ($this->plano)([])->assertForbidden();
    ($this->api)('meu')->assertJsonPath('pdi.0.titulo', 'Abordagem')->assertJsonPath('pdi.0.tarefas.0', ['id' => $tarefa['id'], 'descricao' => 'Ligar em 1 hora', 'feito' => true, 'resultado' => 'Subiu 10%']);

    // A gestão muda o texto com a tela aberta antes da marcação: o que a vendedora fez continua.
    ($this->entrar)($this->dona);
    $pontos[0]['tarefas'][0]['descricao'] = 'Ligar em 30 minutos';
    ($this->plano)($pontos, 1)->assertOk()->assertJsonPath('pontos.0.tarefas.0', ['id' => $tarefa['id'], 'descricao' => 'Ligar em 30 minutos', 'feito' => true, 'resultado' => 'Subiu 10%']);
    ($this->plano)($pontos, 1)->assertStatus(409);
    ($this->plano)([['titulo' => '', 'tarefas' => []]], 2)->assertStatus(422);

    $this->context()->run($this->a, function (): void {
        expect((string) Pdi::query()->sole()->getRawOriginal('pontos'))->not->toContain('Abordagem')
            ->and(json_encode(AuditLog::query()->where('action', 'painelcomercial.pdi.salvo')->get()))->not->toContain('Abordagem');
    });
});

it('liga cada vendedora a um usuário da equipe do próprio cliente, e só a um', function () {
    [$ana, $bia] = [($this->vinculo)($this->ana), ($this->vinculo)($this->bia)];
    $ids = [($this->id)('Ana'), ($this->id)('Bia')];
    ($this->salvar)([['nome' => 'Ana', 'usuario' => $ana], ['nome' => 'Bia', 'usuario' => $ana]], 1)->assertStatus(422);
    $outro = $this->member($this->b, 'reception');
    $deFora = $this->context()->run($this->b, fn () => Membership::query()->where('user_id', $outro->id)->sole()->public_id);
    ($this->salvar)([['nome' => 'Ana', 'usuario' => $deFora]], 1)->assertStatus(422);
    // Trocar os usuários entre as duas e mudar um nome mantém os registros, e o plano vai junto.
    ($this->plano)([['titulo' => 'Abordagem', 'tarefas' => []]])->assertOk();
    ($this->salvar)([['id' => $ids[0], 'nome' => 'Ana Maria', 'usuario' => $bia], ['id' => $ids[1], 'nome' => 'Bia', 'usuario' => $ana]], 1)->assertOk();
    expect([($this->id)('Ana Maria'), ($this->id)('Bia')])->toBe($ids);
    ($this->api)('pdi/'.$ids[0])->assertOk()->assertJsonPath('pontos.0.titulo', 'Abordagem');
    expect(($this->api)('configuracoes')->json('vendedoras'))->toBe([['id' => $ids[0], 'nome' => 'Ana Maria', 'usuario' => $bia], ['id' => $ids[1], 'nome' => 'Bia', 'usuario' => $ana]]);
    ($this->entrar)($this->bia);
    ($this->api)('meu')->assertJsonPath('nome', 'Ana Maria');
});

it('outro cliente não alcança a vendedora, o plano nem o simulador daqui, e sem o módulo Bonificações vale a regra das Configurações', function () {
    ($this->simulador)(['Outubro 2026']);
    $id = ($this->id)('Ana');
    ($this->entrar)($this->member($this->b, 'tenant_owner'), $this->b);
    foreach (["/previa/{$id}", "/dados/previa/{$id}", "/dados/pdi/{$id}"] as $caminho) {
        $this->getJson($this->url($this->b, '/painel-comercial'.$caminho))->assertNotFound();
    }
    $this->putJson($this->url($this->b, "/painel-comercial/dados/pdi/{$id}"), ['revisao' => 0, 'pontos' => []])->assertNotFound();
    $this->getJson($this->url($this->b, '/painel-comercial/dados/previa?mes=2026-10'))->assertOk()->assertJsonPath('simulador', false);

    $this->context()->run($this->a, fn () => TenantModule::query()->whereHas('module', fn ($q) => $q->where('slug', 'bonificacoes'))->update(['enabled' => false]));
    ($this->entrar)($this->dona);
    ($this->api)('previa?mes=2026-10')->assertOk()->assertJsonPath('simulador', false);
});
