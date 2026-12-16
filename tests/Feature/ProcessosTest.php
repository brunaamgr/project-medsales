<?php

use App\Modules\Processos\Models\Check;
use App\Modules\Processos\Models\Pop;
use App\Modules\Processos\Models\Rotina;
use Illuminate\Support\Carbon;

// ADR 0021: Processos e Rotinas (POPs, rotina do dia e jornada), cópia do poperotinas.

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', 'America/Sao_Paulo'));
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableExternos($this->a, 'processos');
    $this->enableExternos($this->b, 'processos');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->recepcao = $this->member($this->a, 'reception');
    $this->gravar = fn (string $tipo, string $acao, array $dados, $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/processos/api'), compact('tipo', 'acao', 'dados'));
    $this->ler = fn (string $query, $tenant = null) => $this->getJson($this->url($tenant ?? $this->a, '/processos/api?'.$query));
    $this->pop = fn (array $extra = []) => $extra + ['id' => 'pop_1', 'titulo' => 'Abrir a clínica', 'categoria' => 'geral', 'resumo' => 'R', 'passos' => ['Um', '', 'Dois'], 'observacoes' => '', 'responsaveis' => ['Recepção'], 'status' => 'aprovado'];
});

afterEach(fn () => Carbon::setTestNow());

it('a página sai com a marca do cliente, sem senha nem dado da clínica de origem, e a aba Rotinas abre embutida', function () {
    $this->login($this->a, $this->owner);
    $pagina = $this->get($this->url($this->a, '/processos'))->assertOk()->assertHeader('X-Frame-Options', 'DENY');
    $rotinas = $this->get($this->url($this->a, '/processos/rotinas'))->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    foreach ([$pagina, $rotinas] as $resposta) {
        expect((string) $resposta->getContent())->toContain('Alfa')->toContain('"podeEditar":true')
            ->not->toContain('%%')->not->toContain('Pinhabel</')->not->toContain('LOGIN_PASSWORD')->not->toContain('googleapis');
    }
    $this->flushSession();
    $this->login($this->a, $this->recepcao);
    expect((string) $this->get($this->url($this->a, '/processos'))->assertOk()->getContent())->toContain('"podeEditar":false');
});

it('quem edita publica o POP; quem consulta só sugere e não vê nem altera os pendentes', function () {
    $this->login($this->a, $this->owner);
    ($this->gravar)('pop', 'salvar', ($this->pop)())->assertOk();
    ($this->ler)('tipo=pop')->assertOk()->assertJsonPath('dados.0.passos', ['Um', 'Dois'])->assertJsonPath('dados.0.status', 'aprovado');
    ($this->gravar)('pop', 'salvar', ($this->pop)(['titulo' => ' ']))->assertUnprocessable();

    $this->flushSession();
    $this->login($this->a, $this->recepcao);
    ($this->gravar)('pop', 'salvar', ($this->pop)(['titulo' => 'Outro']))->assertForbidden();
    ($this->gravar)('pop', 'salvar', ($this->pop)(['id' => 'pop_2', 'status' => 'aprovado']))->assertOk();
    ($this->ler)('tipo=pop')->assertJsonCount(1, 'dados');
    ($this->gravar)('pop', 'excluir', ['id' => 'pop_1'])->assertForbidden();

    $this->flushSession();
    $this->login($this->a, $this->owner);
    ($this->ler)('tipo=pop')->assertJsonCount(2, 'dados');
    $this->context()->run($this->a, fn () => expect(Pop::query()->where('codigo', 'pop_2')->sole())
        ->status->toBe('pendente')->criado_por->toBe($this->recepcao->name));
    ($this->gravar)('pop', 'excluir', ['id' => 'pop_2'])->assertOk();
    ($this->ler)('tipo=pop')->assertJsonCount(1, 'dados');
});

it('a rotina do dia é marcada uma vez, com a pessoa do cadastro, e só o dia de hoje pode ser desmarcado', function () {
    $this->login($this->a, $this->owner);
    ($this->gravar)('rotina', 'salvar', ['id' => 'rot_1', 'pessoa' => 'Pessoa Exemplo', 'cargo' => 'Recepção', 'itens' => [['texto' => 'Conferir agenda', 'frequencia' => 'xpto']]])->assertOk();
    ($this->ler)('tipo=rotina')->assertJsonPath('dados.0.itens.0.frequencia', 'diaria');

    $this->flushSession();
    $this->login($this->a, $this->recepcao);
    ($this->gravar)('rotina', 'salvar', ['id' => 'rot_2', 'pessoa' => 'X', 'itens' => []])->assertForbidden();
    $tarefa = ['rotinaId' => 'rot_1', 'itemTexto' => 'Conferir agenda', 'pessoa' => 'Outra'];
    ($this->gravar)('check', 'marcar', $tarefa)->assertOk();
    ($this->gravar)('check', 'marcar', $tarefa)->assertOk();
    ($this->gravar)('check', 'marcar', ['itemTexto' => 'Inventada'] + $tarefa)->assertNotFound();
    ($this->ler)('tipo=check')->assertJsonCount(1, 'dados')->assertJsonPath('dados.0.pessoa', 'Pessoa Exemplo')->assertJsonPath('dados.0.data', '2026-12-15');

    Carbon::setTestNow(Carbon::parse('2026-12-16 23:30', 'America/Sao_Paulo'));
    $this->flushSession();
    $this->login($this->a, $this->recepcao);
    ($this->ler)('tipo=check')->assertJsonCount(0, 'dados');
    ($this->gravar)('check', 'desmarcar', $tarefa)->assertOk();
    ($this->ler)('tipo=check&historico=1&dias=7')->assertJsonCount(1, 'dados');
    ($this->gravar)('check', 'marcar', $tarefa)->assertOk();
    ($this->gravar)('check', 'desmarcar', $tarefa)->assertOk();
    $this->context()->run($this->a, fn () => expect(Check::query()->count())->toBe(1));
});

it('a jornada é salva inteira, na ordem da tela, e só por quem edita', function () {
    $this->login($this->a, $this->owner);
    $etapa = fn (string $id, array $extra = []) => $extra + ['id' => $id, 'fase' => 'captacao', 'titulo' => "Etapa {$id}", 'responsavel' => 'R', 'quando' => 'Q', 'acoes' => ['A'], 'observacoes' => '', 'ferramentas' => ['WhatsApp']];
    ($this->gravar)('jornada', 'salvarTodos', [$etapa('e1'), $etapa('e2')])->assertOk();
    ($this->gravar)('jornada', 'salvarTodos', [$etapa('e2'), $etapa('e3', ['fase' => 'xpto'])])->assertOk();
    $dados = ($this->ler)('tipo=jornada')->assertOk()->json('dados');
    expect(array_column($dados, 'id'))->toBe(['e2', 'e3'])->and($dados[1]['fase'])->toBe('captacao');
    ($this->gravar)('jornada', 'salvarTodos', [$etapa('e2'), $etapa('e2')])->assertUnprocessable();

    $this->flushSession();
    $this->login($this->a, $this->recepcao);
    ($this->gravar)('jornada', 'salvarTodos', [])->assertForbidden();
    ($this->ler)('tipo=jornada')->assertJsonCount(2, 'dados');
});

it('um cliente não vê nem altera o outro, e sem o módulo a tela não existe', function () {
    $this->context()->run($this->b, fn () => Rotina::query()->create(['codigo' => 'rot_1', 'pessoa' => 'Do Beta', 'cargo' => '', 'itens' => []]));
    $this->login($this->a, $this->owner);
    ($this->ler)('tipo=rotina')->assertJsonCount(0, 'dados');
    ($this->gravar)('rotina', 'excluir', ['id' => 'rot_1'])->assertNotFound();
    ($this->gravar)('xpto', 'salvar', [])->assertUnprocessable();

    $c = $this->tenant('gama');
    $this->flushSession();
    $this->login($c, $this->member($c, 'tenant_owner'));
    expect(($this->ler)('tipo=rotina', $c)->status())->toBeIn([403, 404]);
});

it('o Guia da Operação leva para cá em vez do site antigo', function () {
    $this->enableOperacao($this->a, 'pinhabel');
    $this->login($this->a, $this->member($this->a, 'tenant_owner'));
    $this->get($this->url($this->a, '/operacao/pinhabel/form-guia'))->assertOk()->assertSee('href="/processos"', false)->assertDontSee('poperotinas.clinicapinhabel');
});
