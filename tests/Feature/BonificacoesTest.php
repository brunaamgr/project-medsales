<?php

use App\Modules\Bonificacoes\Models\Copia;
use App\Modules\Bonificacoes\Models\Estado;

// ADR 0021: simulador de bonificação. O servidor guarda o estado cifrado e recusa gravação por cima de outra.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableExternos($this->a, 'bonificacoes');
    $this->enableExternos($this->b, 'bonificacoes');
    $this->login($this->a, $this->member($this->a, 'tenant_owner'));
    // Objeto vazio, texto vazio e espaço na ponta: os três precisam voltar iguais.
    $this->estado = fn (string $nome = 'Pessoa Exemplo ') => json_decode(json_encode(['v' => 9, 'cadastro' => ['pessoas' => [['nome' => $nome, 'cargo' => '']], 'faixas' => []], 'meses' => [['id' => 'm1', 'realizados' => new stdClass, 'valor' => 10.5]], 'mesAtivo' => null]));
    $this->salvar = fn ($estado, int $revisao) => $this->call('PUT', $this->url($this->a, '/bonificacoes/estado'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode(['estado' => $estado, 'versao' => 9, 'revisao' => $revisao]));
    $this->ler = fn () => $this->getJson($this->url($this->a, '/bonificacoes/estado'))->assertOk();
});

it('a página sai limpa: sem nomes, testes nem dados no navegador', function () {
    expect((string) $this->get($this->url($this->a, '/bonificacoes'))->assertOk()->getContent())->toContain('Alfa')
        ->not->toContain('%%')->not->toContain('CADASTRO_')->not->toContain('rodarTestes')->not->toContain('Pinhabel');
});

it('guarda o estado exatamente como veio, cifrado, e recusa a gravação de uma tela desatualizada', function () {
    ($this->ler)()->assertExactJson(['ok' => true, 'estado' => null, 'versao' => null, 'revisao' => 0]);
    ($this->salvar)(($this->estado)(), 0)->assertOk()->assertJson(['ok' => true, 'revisao' => 1]);
    $volta = json_decode((string) ($this->ler)()->getContent());
    expect(json_encode($volta->estado))->toBe(json_encode(($this->estado)()))->and($volta->revisao)->toBe(1);

    ($this->salvar)(($this->estado)('Outra aba'), 0)->assertConflict();
    ($this->salvar)(($this->estado)('Certa'), 1)->assertOk()->assertJson(['revisao' => 2]);
    ($this->salvar)(['cadastro' => 'x'], 2)->assertUnprocessable();
    $this->context()->run($this->a, fn () => expect((string) Estado::query()->sole()->getRawOriginal('estado'))->not->toContain('Certa'));
});

it('guarda só as 50 cópias mais novas e entrega cada uma para baixar', function () {
    for ($i = 1; $i <= 52; $i++) {
        $this->postJson($this->url($this->a, '/bonificacoes/copias'), ['estado' => ['v' => $i, 'cadastro' => ['pessoas' => []], 'meses' => []], 'versao' => $i, 'motivo' => 'antes-de-restaurar'])->assertOk();
    }
    $copias = $this->getJson($this->url($this->a, '/bonificacoes/copias'))->assertOk()->assertJsonCount(50, 'copias')->json('copias');
    $this->getJson($this->url($this->a, '/bonificacoes/copias/'.$copias[0]['id']))->assertOk()->assertJsonPath('estado.v', 52);
    $this->context()->run($this->a, fn () => expect(Copia::query()->count())->toBe(50)->and(Copia::query()->min('versao'))->toBe(3));

    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    $this->getJson($this->url($this->b, '/bonificacoes/copias/'.$copias[0]['id']))->assertNotFound();
    $this->getJson($this->url($this->b, '/bonificacoes/estado'))->assertJsonPath('revisao', 0);
});

it('só a Administração abre', function () {
    foreach (['manager', 'reception', 'doctor'] as $perfil) {
        $this->flushSession();
        $this->login($this->a, $this->member($this->a, $perfil));
        $this->get($this->url($this->a, '/bonificacoes'))->assertForbidden();
        $this->getJson($this->url($this->a, '/bonificacoes/estado'))->assertForbidden();
    }
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'tenant_admin'));
    $this->get($this->url($this->a, '/bonificacoes'))->assertOk();
});
