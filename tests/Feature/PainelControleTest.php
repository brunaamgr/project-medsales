<?php

use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\Saida;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;

// ADR 0021: Painel de Controle. Só lê a Operação · linha Pinhabel do próprio cliente e devolve o mínimo de cada tela.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $t) {
        $this->enable($t, 'operacao', ['pinhabel_painel']);
        $this->enableExternos($t, 'painelcontrole');
    }
    $this->login($this->a, $this->member($this->a, 'tenant_owner'));
    $this->dados = fn (string $fonte) => $this->getJson($this->url($this->a, "/painel-controle/dados/{$fonte}"));
    $this->context()->run($this->a, function (): void {
        Consulta::query()->create(['codigo' => 'CS0001', 'paciente' => 'Paciente Um', 'medico' => 'Médico Teste', 'data_agendamento' => '2026-12-01', 'data_consulta' => '2026-12-10', 'valor_consulta' => 500, 'status' => 'Ativa']);
        Consulta::query()->create(['codigo' => 'CS0002', 'paciente' => 'Desmarcada', 'medico' => 'Médico Teste', 'valor_consulta' => 500, 'status' => 'Cancelada']);
        FechamentoCirurgia::query()->create(['codigo' => 'C0001', 'paciente' => 'Paciente Dois', 'data_fechamento' => '2026-11-20', 'data_cirurgia' => '2026-12-12', 'valor' => 10000, 'valor_reserva' => 0, 'status' => 'Ativa']);
        FechamentoCirurgia::query()->create(['codigo' => 'C0002', 'paciente' => 'Paciente Três', 'data_fechamento' => '2026-11-21', 'data_cirurgia' => 'a definir', 'valor' => 5000, 'valor_reserva' => 0, 'status' => 'Ativa']);
        Entrada::query()->create(['chave' => 'E1', 'id_referencia' => 'CS0001', 'data' => '2026-12-10', 'paciente' => 'Paciente Um', 'valor' => 200, 'parcelas' => 1, 'status' => 'Ativa', 'forma_pagamento' => 'Pix']);
        Entrada::query()->create(['chave' => 'E2', 'id_referencia' => 'C0001', 'data' => '2026-12-11', 'paciente' => 'Paciente Dois', 'valor' => 4000, 'parcelas' => 1, 'status' => 'Ativa', 'forma_pagamento' => 'Pix']);
        Saida::query()->create(['chave' => 'S1', 'data' => '2026-12-05', 'descricao' => 'Aluguel', 'valor' => 900, 'parcelas' => 1, 'status' => 'Ativa']);
        AgendaCirurgica::query()->create(['codigo' => 'CG0001', 'data' => '2026-12-12', 'horario' => '07:30', 'paciente' => 'Paciente Dois', 'status' => 'Ativa']);
        AgendaCirurgica::query()->create(['codigo' => 'CG0002', 'data' => '2026-12-13', 'paciente' => 'Desmarcada', 'status' => 'Cancelada']);
        VendaProduto::query()->create(['codigo' => 'V0001', 'data' => '2026-12-09', 'valor' => 80, 'status' => 'Ativa']);
    });
});

it('a casca e as sete telas saem limpas e só as telas abrem embutidas', function () {
    $casca = $this->get($this->url($this->a, '/painel-controle'))->assertOk()->assertHeader('X-Frame-Options', 'DENY');
    expect((string) $casca->getContent())->toContain('Alfa')->not->toContain('%%')->not->toContain('Pinhabel');
    foreach (['visao-geral', 'trafego', 'organico', 'crm', 'agendamentos', 'calendario', 'financeiro'] as $tela) {
        $r = $this->get($this->url($this->a, "/painel-controle/tela/{$tela}"))->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        expect((string) $r->getContent())->not->toContain('%%')->not->toContain('Rodrigo')->not->toContain('LOGIN_PASSWORD')->not->toContain('https://');
    }
    $this->get($this->url($this->a, '/painel-controle/tela/painel'))->assertNotFound();
});

it('os dados do financeiro batem com a Operação e não levam nome de paciente', function () {
    $r = ($this->dados)('fechamentos')->assertOk()->assertJsonCount(2, 'cirurgias')->assertJsonCount(2, 'entradas')->assertJsonCount(1, 'saidas')
        ->assertJsonPath('cirurgias.0.data_cirurgia', '2026-12-12')->assertJsonPath('cirurgias.1.data_cirurgia', '')
        ->assertJsonPath('entradas.1.id_cirurgia', 'C0001');
    expect($r->json('controle_pagamentos.0'))->toEqual(['id_cirurgia' => 'C0001', 'valor_cirurgia' => 10000, 'total_pago' => 4000, 'total_aberto' => 6000]);
    $agenda = ($this->dados)('agendamentos')->assertOk()->assertJsonCount(1, 'agendamentos')->assertJsonPath('agendamentos.0.valor_pago', 200);
    $produtos = ($this->dados)('produtos')->assertOk()->assertJsonPath('produtos.0.valor', 80);
    foreach ([$r, $agenda, $produtos] as $resposta) {
        expect((string) $resposta->getContent())->not->toContain('Paciente');
    }
});

it('a lista de consultas, o detalhe e o calendário deixam as canceladas de fora', function () {
    ($this->dados)('consultas')->assertOk()->assertJsonCount(1, 'itens')->assertJsonPath('itens.0.valor_aberto', 300);
    ($this->dados)('consultas/CS0001')->assertOk()->assertJsonCount(1, 'itens')->assertJsonPath('itens.0.valor', 200)->assertJsonMissingPath('itens.0.paciente');
    ($this->dados)('calendario')->assertOk()->assertJsonCount(1, 'cirurgias')->assertJsonPath('cirurgias.0.horario', '07:30');
});

it('um cliente não vê os números do outro e só a Administração abre', function () {
    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    $this->getJson($this->url($this->b, '/painel-controle/dados/fechamentos'))->assertOk()->assertJsonCount(0, 'cirurgias')->assertJsonCount(0, 'entradas');
    $this->getJson($this->url($this->b, '/painel-controle/dados/consultas/CS0001'))->assertOk()->assertJsonCount(0, 'itens');
    foreach (['manager', 'reception', 'doctor'] as $perfil) {
        $this->flushSession();
        $this->login($this->a, $this->member($this->a, $perfil));
        $this->get($this->url($this->a, '/painel-controle'))->assertForbidden();
        ($this->dados)('fechamentos')->assertForbidden();
    }
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'tenant_admin'));
    ($this->dados)('fechamentos')->assertOk();
});
