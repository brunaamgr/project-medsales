<?php

use App\Modules\Acompanhamento\Acoes\Ficha;
use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\AtendFormulario;
use App\Modules\Acompanhamento\Models\AtendimentoTipoAcomp;
use App\Modules\Acompanhamento\Models\Consulta;
use App\Modules\Acompanhamento\Models\Convite;
use App\Modules\Acompanhamento\Models\FormularioPaciente;
use App\Modules\Acompanhamento\Models\FormularioVersao;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Acompanhamento\Models\PlanoItem;
use App\Modules\Acompanhamento\Models\Queixa;
use App\Modules\Acompanhamento\Models\TipoAcompanhamento;
use App\Modules\Acompanhamento\Models\TipoAtendimento;
use App\Modules\Operacao\Models\Legado\Consulta as AgendaOperacao;
use App\Modules\Operacao\Models\Legado\Paciente as CadastroOperacao;

// AC04a: ficha da paciente do Acompanhamento copiado (ADR 0013): leituras, o menu Ações, queixas e convite.
// Dados fictícios; "hoje" fixo em 03/12/2026 (São Paulo).

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(15, 0));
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

    // Paciente com uma consulta de 01/12, catálogos e dois formulários publicados.
    $this->cenario = fn ($tenant) => ($this->in)($tenant, function () {
        $paciente = Paciente::query()->create(['nome' => 'Paciente Exemplo', 'email' => 'paciente@exemplo.test', 'arquivada' => false, 'app_liberado' => true]);
        $periodo = TipoAtendimento::query()->create(['nome' => 'Programa', 'duracao' => 'periodo', 'arquivado' => false]);
        $umDia = TipoAtendimento::query()->create(['nome' => 'Consulta avulsa', 'duracao' => 'um_dia', 'arquivado' => false]);
        $tipoAcomp = TipoAcompanhamento::query()->create(['nome' => 'Climatério', 'arquivado' => false]);
        $consulta = Acompanhamento::query()->create([
            'paciente_id' => $paciente->id, 'inicio' => '2026-12-01', 'fim' => '2026-12-01', 'status' => 'ativo', 'modalidade' => 'consulta', 'tipo_atendimento_id' => $umDia->id,
        ]);
        $form1 = FormularioPaciente::query()->create(['nome' => 'Diário', 'arquivado' => false]);
        $v1 = FormularioVersao::query()->create(['formulario_id' => $form1->id, 'numero' => 1, 'rascunho' => false, 'publicada_em' => now(), 'form' => [
            'abas' => [['id' => 'humor', 'titulo' => 'Humor', 'secoes' => []], ['id' => 'sono', 'titulo' => 'Sono', 'secoes' => []]],
        ]]);
        $form2 = FormularioPaciente::query()->create(['nome' => 'Semanal', 'arquivado' => false]);
        $v2 = FormularioVersao::query()->create(['formulario_id' => $form2->id, 'numero' => 1, 'rascunho' => false, 'publicada_em' => now(), 'form' => [
            'abas' => [['id' => 'humor', 'titulo' => 'Humor', 'secoes' => []]],
        ]]);
        AtendFormulario::query()->create(['acompanhamento_id' => $consulta->id, 'paciente_id' => $paciente->id, 'versao_id' => $v1->id, 'form' => $v1->form, 'desde' => '2026-12-01']);
        foreach (['humor', 'sono'] as $aba) {
            PlanoItem::query()->create(['paciente_id' => $paciente->id, 'acompanhamento_id' => $consulta->id, 'tipo' => 'aba', 'aba_id' => $aba, 'frequencia' => 'diaria', 'ativo' => true]);
        }
        $registro = Consulta::query()->create(['paciente_id' => $paciente->id, 'acompanhamento_id' => $consulta->id, 'data' => '2026-12-01']);

        return compact('paciente', 'periodo', 'umDia', 'tipoAcomp', 'consulta', 'form1', 'form2', 'v1', 'v2', 'registro');
    });
});

it('carrega a ficha inteira e as leituras de apoio (formulário atual, prévia da troca, queixas e respostas)', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);

    $f = ($this->api)('ficha.carregar', ['id' => $c['paciente']->id])->assertOk()->json();
    expect($f['paciente'])->toMatchArray(['nome' => 'Paciente Exemplo', 'email' => 'paciente@exemplo.test', 'conta_ativa' => false, 'app_liberado' => true])
        ->and($f['paciente'])->not->toHaveKey('user_id')
        ->and($f['acompanhamentos'][0])->toMatchArray(['modalidade' => 'consulta', 'inicio' => '2026-12-01'])
        ->and($f['itens'])->toHaveCount(2)
        ->and($f['consultas'])->toBe([['id' => $c['registro']->id, 'data' => '2026-12-01']]);

    expect(($this->api)('formulario.atual', ['acompanhamento_id' => $c['consulta']->id])->json())
        ->toMatchArray(['formularioId' => $c['form1']->id, 'nome' => 'Diário', 'numero' => 1, 'desde' => '2026-12-01']);
    $previa = ($this->api)('formulario.previa', ['acompanhamento_id' => $c['consulta']->id, 'formulario_id' => $c['form2']->id])->assertOk()->json();
    expect($previa)->toMatchArray(['versaoId' => $c['v2']->id, 'mesmaVersao' => false, 'abas' => [['id' => 'sono', 'titulo' => 'Sono']]]);
    expect(($this->api)('formulario.previa', ['acompanhamento_id' => $c['consulta']->id, 'formulario_id' => $c['form1']->id])->json('mesmaVersao'))->toBeTrue();

    ($this->api)('queixas.criar', ['paciente_id' => $c['paciente']->id, 'texto' => ' Peso ', 'medida' => 'numero', 'unidade' => 'kg', 'inicial' => 72.5])->assertOk();
    $q = ($this->api)('ficha.queixas', ['paciente_id' => $c['paciente']->id])->assertOk()->json();
    expect($q['queixas'])->toHaveCount(1)->and($q['queixas'][0])->toMatchArray(['texto' => 'Peso', 'medida' => 'numero', 'unidade' => 'kg', 'inicial_em' => '2026-12-03'])
        ->and($q['evolucao'])->toBe([]);
    expect(($this->api)('ficha.queixasLigadas', ['acompanhamento_id' => $c['consulta']->id])->json('ligadas'))->toBeTrue();
    expect(($this->api)('ficha.respostas', ['paciente_id' => $c['paciente']->id])->json('fotos.0.versao_id'))->toBe($c['v1']->id);
});

it('troca o formulário: fecha a foto aberta, abre a nova versão e tira do plano as abas confirmadas; versão diferente da prévia é recusada', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);
    $dados = ['acompanhamento_id' => $c['consulta']->id, 'formulario_id' => $c['form2']->id, 'remover_abas' => ['sono']];

    ($this->api)('formulario.trocar', $dados + ['versao_id' => $c['v1']->id])->assertStatus(422)->assertJson(['erro' => Ficha::MSG_FORMULARIO_MUDOU]);
    ($this->api)('formulario.trocar', $dados + ['versao_id' => $c['v2']->id])->assertOk();
    // Repetir não refaz nada.
    ($this->api)('formulario.trocar', $dados + ['versao_id' => $c['v2']->id])->assertOk();

    ($this->in)($this->a, function () use ($c) {
        $fotos = AtendFormulario::query()->where('acompanhamento_id', $c['consulta']->id)->orderBy('desde')->orderBy('id')->get();
        expect($fotos)->toHaveCount(2)
            ->and($fotos->whereNull('ate')->first()?->versao_id)->toBe($c['v2']->id)
            ->and($fotos->firstWhere('versao_id', $c['v1']->id)?->ate?->format('Y-m-d'))->toBe('2026-12-03');
        expect(PlanoItem::query()->where('aba_id', 'sono')->value('ativo'))->toBeFalse()
            ->and(PlanoItem::query()->where('aba_id', 'humor')->value('ativo'))->toBeTrue();
    });
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.formulario.trocado', 'tenant_id' => $this->a->id]);
});

it('transforma a consulta em acompanhamento na mesma linha, retoma de onde parou e confere as datas do legado', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);
    $base = ['id' => $c['consulta']->id, 'tipo_atendimento_id' => $c['periodo']->id];

    ($this->api)('atendimento.transformar', $base + ['inicio' => '2026-11-30', 'fim' => '2027-02-28'])->assertStatus(422)->assertJson(['erro' => Ficha::MSG_INICIO_ANTES_CONSULTA]);
    ($this->api)('atendimento.transformar', $base + ['inicio' => '2026-12-04', 'fim' => '2027-03-03'])->assertStatus(422)->assertJson(['erro' => Ficha::MSG_INICIO_FUTURO]);
    ($this->api)('atendimento.transformar', ['tipo_atendimento_id' => $c['umDia']->id] + $base + ['inicio' => '2026-12-02', 'fim' => '2027-03-01'])->assertStatus(422);

    $ok = $base + ['inicio' => '2026-12-02', 'fim' => '2027-03-01'];
    ($this->api)('atendimento.transformar', $ok)->assertOk();
    // A resposta se perdeu e a tela repete com os mesmos dados: segue; com outros dados: recarregar.
    ($this->api)('atendimento.transformar', $ok)->assertOk();
    ($this->api)('atendimento.transformar', array_merge($ok, ['fim' => '2027-04-01']))->assertStatus(422)->assertJson(['erro' => Ficha::MSG_MUDOU]);
    // As outras etapas do Transformar: tipos e formulário.
    ($this->api)('tiposAcomp.definir', ['acompanhamento_id' => $c['consulta']->id, 'tipos' => [$c['tipoAcomp']->id]])->assertOk();
    expect(($this->api)('tiposAcomp.doAtendimento', ['acompanhamento_id' => $c['consulta']->id])->json())->toBe([$c['tipoAcomp']->id]);

    ($this->in)($this->a, function () use ($c) {
        $a = Acompanhamento::query()->findOrFail($c['consulta']->id);
        expect(Acompanhamento::query()->count())->toBe(1)
            ->and($a->modalidade)->toBe('acompanhamento')->and($a->tipo_atendimento_id)->toBe($c['periodo']->id)
            ->and($a->inicio->format('Y-m-d'))->toBe('2026-12-02')->and($a->fim->format('Y-m-d'))->toBe('2027-03-01')
            ->and(PlanoItem::query()->where('acompanhamento_id', $a->id)->count())->toBe(2);
        expect(AtendimentoTipoAcomp::query()->where('acompanhamento_id', $a->id)->count())->toBe(1);
    });
    // Corrigir data só vale para consulta.
    ($this->api)('atendimento.corrigirData', ['id' => $c['consulta']->id, 'data' => '2026-12-02'])->assertStatus(422)->assertJson(['erro' => Ficha::MSG_NAO_E_CONSULTA]);
});

it('corrige a data da consulta junto com o registro dela, recusa sobreposição e encerra com fim no máximo hoje', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);

    ($this->api)('atendimento.corrigirData', ['id' => $c['consulta']->id, 'data' => '2026-11-28'])->assertOk();
    ($this->in)($this->a, function () use ($c) {
        expect(Acompanhamento::query()->findOrFail($c['consulta']->id)->fim->format('Y-m-d'))->toBe('2026-11-28')
            ->and(Consulta::query()->findOrFail($c['registro']->id)->data->format('Y-m-d'))->toBe('2026-11-28');
        Acompanhamento::query()->create(['paciente_id' => $c['paciente']->id, 'inicio' => '2026-12-10', 'fim' => '2027-03-09', 'status' => 'ativo', 'modalidade' => 'acompanhamento', 'tipo_atendimento_id' => $c['periodo']->id]);
    });
    ($this->api)('atendimento.corrigirData', ['id' => $c['consulta']->id, 'data' => '2026-12-15'])->assertStatus(422)->assertJson(['erro' => Ficha::MSG_SOBREPOSTO]);

    $programa = ($this->in)($this->a, fn () => Acompanhamento::query()->where('modalidade', 'acompanhamento')->firstOrFail());
    ($this->api)('atendimento.encerrar', ['id' => $programa->id])->assertOk();
    ($this->in)($this->a, function () use ($programa) {
        $a = $programa->fresh();
        // Começa depois de hoje: o fim não fica antes do início.
        expect($a->status)->toBe('encerrado')->and($a->fim->format('Y-m-d'))->toBe('2026-12-10');
    });
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.atendimento.encerrado', 'tenant_id' => $this->a->id]);
});

it('queixas: ponto de partida, deixar de acompanhar e limites do legado', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);

    ($this->api)('queixas.criar', ['paciente_id' => $c['paciente']->id, 'texto' => 'Ondas de calor', 'medida' => 'intensidade', 'unidade' => null, 'inicial' => null])->assertOk();
    ($this->api)('queixas.criar', ['paciente_id' => $c['paciente']->id, 'texto' => 'Peso', 'medida' => 'numero', 'unidade' => ''])->assertStatus(422)->assertJson(['erro' => 'Escreva a unidade (ex.: kg).']);
    ($this->api)('queixas.criar', ['paciente_id' => $c['paciente']->id, 'texto' => 'Dor', 'medida' => 'intensidade', 'inicial' => 11])->assertStatus(422)->assertJson(['erro' => 'Escolha uma nota de 0 a 10.']);
    $id = ($this->in)($this->a, fn () => Queixa::query()->value('id'));

    ($this->api)('queixas.definirInicial', ['id' => $id, 'medida' => 'intensidade', 'valor' => 7])->assertOk();
    ($this->api)('queixas.mudarAtiva', ['id' => $id, 'ativa' => false])->assertOk();
    ($this->in)($this->a, function () use ($id) {
        $q = Queixa::query()->findOrFail($id);
        expect((float) $q->inicial)->toBe(7.0)->and($q->inicial_em?->format('Y-m-d'))->toBe('2026-12-03')->and($q->ativa)->toBeFalse();
    });
});

it('convite: o banco guarda só o hash, gerar outro invalida o anterior e arquivada não recebe', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);

    $t1 = ($this->api)('convite.gerar', ['paciente_id' => $c['paciente']->id])->assertOk()->json('token');
    $t2 = ($this->api)('convite.gerar', ['paciente_id' => $c['paciente']->id])->assertOk()->json('token');
    expect($t1)->toBeString()->toHaveLength(40)->and($t2)->not->toBe($t1);

    ($this->in)($this->a, function () use ($t1, $t2) {
        $convites = Convite::query()->get();
        expect($convites)->toHaveCount(2)
            ->and($convites->pluck('token_hash')->all())->not->toContain($t1)->not->toContain($t2)
            ->and(Convite::query()->where('token_hash', hash('sha256', $t1))->firstOrFail()->expira_em->lte(now()))->toBeTrue()
            ->and(Convite::query()->where('token_hash', hash('sha256', $t2))->firstOrFail()->expira_em->isAfter(now()->addDays(13)))->toBeTrue();
    });
    $this->assertDatabaseMissing('audit_logs', ['action' => 'acompanhamento.convite.gerado', 'after' => $t2]);

    ($this->api)('pacientes.arquivar', ['id' => $c['paciente']->id])->assertOk();
    ($this->api)('convite.gerar', ['paciente_id' => $c['paciente']->id])->assertStatus(422)->assertJson(['erro' => Ficha::MSG_CONVITE]);
});

it('acesso ao app liga e desliga; excluir apaga a paciente e tudo dela em cascata, com auditoria', function () {
    $c = ($this->cenario)($this->a);
    ($this->as)($this->a, $this->owner);

    ($this->api)('pacientes.acessoApp', ['id' => $c['paciente']->id, 'liberado' => false])->assertOk();
    expect(($this->api)('ficha.carregar', ['id' => $c['paciente']->id])->json('paciente.app_liberado'))->toBeFalse();
    ($this->api)('pacientes.acessoApp', ['id' => $c['paciente']->id, 'liberado' => 'sim'])->assertStatus(422);

    ($this->api)('convite.gerar', ['paciente_id' => $c['paciente']->id])->assertStatus(200);
    ($this->api)('queixas.criar', ['paciente_id' => $c['paciente']->id, 'texto' => 'Dor', 'medida' => 'intensidade'])->assertOk();
    expect(($this->api)('pacientes.excluir', ['id' => $c['paciente']->id])->assertOk()->json())->toBe(['arquivosFicaram' => false]);

    ($this->in)($this->a, function () {
        expect(Paciente::query()->count())->toBe(0)->and(Acompanhamento::query()->count())->toBe(0)->and(PlanoItem::query()->count())->toBe(0)
            ->and(AtendFormulario::query()->count())->toBe(0)->and(Consulta::query()->count())->toBe(0)
            ->and(Queixa::query()->count())->toBe(0)->and(Convite::query()->count())->toBe(0);
    });
    $this->assertDatabaseHas('audit_logs', ['action' => 'acompanhamento.paciente.excluida', 'tenant_id' => $this->a->id]);
    expect(($this->api)('ficha.carregar', ['id' => $c['paciente']->id])->getContent())->toBe('null');
});

it('agenda da ficha: as linhas com o P#### da paciente e as sem código com o mesmo nome, nunca as de outra', function () {
    $c = ($this->cenario)($this->a);
    ($this->in)($this->a, function () {
        CadastroOperacao::query()->create(['codigo' => 'P0007', 'nome' => 'Paciente Exemplo', 'email' => 'PACIENTE@exemplo.test']);
        AgendaOperacao::query()->create(['codigo' => 'CONS0001', 'paciente' => 'Nome no cadastro', 'paciente_codigo' => 'P0007', 'data_consulta' => '2026-12-08', 'horario' => '09:00', 'status' => 'Agendado']);
        AgendaOperacao::query()->create(['codigo' => 'CONS0002', 'paciente' => 'paciente exemplo', 'data_consulta' => '2026-11-20']);
        AgendaOperacao::query()->create(['codigo' => 'CONS0003', 'paciente' => 'Outra Pessoa', 'data_consulta' => '2026-12-09']);
        AgendaOperacao::query()->create(['codigo' => 'CONS0004', 'paciente' => 'Outra Pessoa', 'paciente_codigo' => 'P0008', 'data_consulta' => '2026-12-09']);
    });
    ($this->in)($this->b, fn () => AgendaOperacao::query()->create(['codigo' => 'CONS0001', 'paciente' => 'Paciente Exemplo', 'data_consulta' => '2026-12-08']));
    ($this->as)($this->a, $this->owner);

    $linhas = ($this->api)('ficha.horarios', ['paciente_id' => $c['paciente']->id])->assertOk()->json();
    expect(array_column($linhas, 'data_consulta'))->toEqualCanonicalizing(['2026-12-08', '2026-11-20'])
        ->and(array_column($linhas, 'paciente'))->not->toContain('Outra Pessoa');
});

it('RBAC: ler pede ver o Acompanhamento; mexer no atendimento pede a permissão do atendimento; excluir pede a de pacientes', function () {
    $c = ($this->cenario)($this->a);
    foreach (['nurse', 'reception'] as $papel) {
        ($this->as)($this->a, $this->member($this->a, $papel));
        ($this->api)('ficha.carregar', ['id' => $c['paciente']->id])->assertOk();
        ($this->api)('ficha.horarios', ['paciente_id' => $c['paciente']->id])->assertOk();
        ($this->api)('atendimento.encerrar', ['id' => $c['consulta']->id])->assertForbidden();
        ($this->api)('convite.gerar', ['paciente_id' => $c['paciente']->id])->assertForbidden();
        ($this->api)('queixas.criar', ['paciente_id' => $c['paciente']->id, 'texto' => 'Dor', 'medida' => 'intensidade'])->assertForbidden();
    }
    ($this->as)($this->a, $this->member($this->a, 'doctor'));
    ($this->api)('atendimento.corrigirData', ['id' => $c['consulta']->id, 'data' => '2026-12-02'])->assertOk();
    ($this->as)($this->a, $this->member($this->a, 'tenant_admin'));
    ($this->api)('pacientes.acessoApp', ['id' => $c['paciente']->id, 'liberado' => false])->assertOk();
    ($this->in)($this->a, fn () => expect(Paciente::query()->count())->toBe(1));
});

it('isola por cliente: nada da paciente de outro cliente é lido nem alterado', function () {
    $c = ($this->cenario)($this->a);
    $outro = ($this->cenario)($this->b);
    ($this->as)($this->a, $this->owner);

    expect(($this->api)('ficha.carregar', ['id' => $outro['paciente']->id])->getContent())->toBe('null')
        ->and(($this->api)('formulario.atual', ['acompanhamento_id' => $outro['consulta']->id])->getContent())->toBe('null');
    ($this->api)('ficha.queixas', ['paciente_id' => $outro['paciente']->id])->assertNotFound();
    ($this->api)('atendimento.encerrar', ['id' => $outro['consulta']->id])->assertStatus(422);
    ($this->api)('atendimento.corrigirData', ['id' => $outro['consulta']->id, 'data' => '2026-11-30'])->assertStatus(422);
    ($this->api)('convite.gerar', ['paciente_id' => $outro['paciente']->id])->assertStatus(422);
    ($this->api)('pacientes.excluir', ['id' => $outro['paciente']->id])->assertNotFound();
    ($this->api)('formulario.trocar', ['acompanhamento_id' => $c['consulta']->id, 'formulario_id' => $outro['form2']->id, 'remover_abas' => []])->assertStatus(422);

    ($this->in)($this->b, function () use ($outro) {
        $a = Acompanhamento::query()->findOrFail($outro['consulta']->id);
        expect($a->status)->toBe('ativo')->and($a->inicio->format('Y-m-d'))->toBe('2026-12-01')
            ->and(Paciente::query()->count())->toBe(1)->and(Convite::query()->count())->toBe(0);
    });
});
