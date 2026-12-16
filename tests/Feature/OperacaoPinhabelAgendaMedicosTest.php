<?php

use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;

// PB16: Agenda dos médicos, só leitura (era agendacirurgica.clinicapinhabel.com.br).

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->pessoa = function (string $tela): User {
        $pessoa = User::factory()->create();
        $this->context()->run($this->a, function () use ($tela, $pessoa) {
            $role = (new Role)->forceFill(['tenant_id' => $this->a->id, 'slug' => 'so_'.$tela, 'name' => 'Só '.$tela, 'access_level' => 20]);
            $role->save();
            $role->permissions()->attach(Permission::query()->where('slug', "operacao.pinhabel_{$tela}.view")->sole()->id, ['scope' => 'tenant']);
            Membership::query()->create(['user_id' => $pessoa->id, 'status' => 'active'])->assignRole($role);
        });

        return $pessoa;
    };
    $this->cirurgia = fn ($tenant, array $dados) => $this->context()->run($tenant, fn () => AgendaCirurgica::query()->create($dados + ['codigo' => 'CG'.fake()->unique()->numerify('####'), 'status' => 'Ativa']));
});

it('lista as cirurgias do cliente em ordem, sem as canceladas, só com o que a tela mostra', function () {
    ($this->cirurgia)($this->a, ['paciente' => 'Bia Exemplo', 'data' => '2026-12-20', 'horario' => '10:00', 'medico' => 'Médico Exemplo']);
    ($this->cirurgia)($this->a, ['paciente' => 'Ana Exemplo', 'data' => '2026-12-20', 'horario' => '07:00', 'telefone' => '11900000000', 'convenio' => 'Convênio', 'hospital' => 'Hospital', 'procedimento' => 'Procedimento']);
    ($this->cirurgia)($this->a, ['paciente' => 'Cancelada Exemplo', 'data' => '2026-12-21', 'status' => 'Cancelada']);
    ($this->cirurgia)($this->a, ['paciente' => 'Sem Data Exemplo']);
    ($this->cirurgia)($this->b, ['paciente' => 'Outra Clínica', 'data' => '2026-12-20']);

    $this->login($this->a, ($this->pessoa)('agenda_medicos'));
    $r = ($this->api)('listarAgendaMedicos')->assertOk()->assertJson(['ok' => true, 'total' => 2]);
    expect(array_column($r->json('cirurgias'), 'paciente'))->toBe(['Ana Exemplo', 'Bia Exemplo'])
        ->and($r->json('cirurgias.0'))->toBe([
            'data' => '2026-12-20', 'horario' => '07:00', 'paciente' => 'Ana Exemplo', 'telefone' => '11900000000', 'convenio' => 'Convênio',
            'hospital' => 'Hospital', 'procedimento' => 'Procedimento', 'descricao' => '', 'observacoes' => '',
        ]);
});

it('o médico entra direto na agenda e não usa mais nada do painel', function () {
    $this->login($this->a, ($this->pessoa)('agenda_medicos'));

    $this->get($this->url($this->a, '/operacao/pinhabel'))->assertRedirect($this->url($this->a, '/operacao/pinhabel/agenda-medicos'));
    $this->get($this->url($this->a, '/operacao/pinhabel/agenda-medicos'))->assertOk()
        ->assertSee('Todas as cirurgias agendadas da clínica')->assertSee('/legado-pinhabel/shared/medico.js', false)->assertDontSee('%%', false);

    foreach (['index' => null, 'agenda-cirurgias' => 403, 'form-agendar-cirurgia' => 403, 'solicitar-cirurgia' => 403] as $pagina => $status) {
        $r = $this->get($this->url($this->a, '/operacao/pinhabel/'.$pagina));
        $status === null ? $r->assertRedirect() : $r->assertStatus($status);
    }
    // Inclui as ações abertas a todo o painel: lista de pacientes, pessoas e catálogos.
    foreach (['listarPacientes', 'listarOperadores', 'listarCatalogo', 'listarEmailsAgenda', 'seedCatalogoDespesa', 'listarAgendaConsultora', 'atualizarPelaAgenda', 'cancelarPelaAgenda', 'agendarCirurgia', 'listarPedidosCirurgia'] as $acao) {
        ($this->api)($acao)->assertForbidden();
    }
});

it('abre também para quem chega pelo Calendário ou pelo relógio do Agendar Cirurgia', function (string $tela, string $pagina) {
    $this->login($this->a, ($this->pessoa)($tela));

    $this->get($this->url($this->a, '/operacao/pinhabel/'.$pagina))->assertOk()->assertSee('href="agenda-medicos.html"', false)->assertDontSee('agendacirurgica.clinicapinhabel', false);
    $this->get($this->url($this->a, '/operacao/pinhabel/agenda-medicos'))->assertOk();
    ($this->api)('listarAgendaMedicos')->assertOk();
    ($this->api)('listarPacientes')->assertOk();
})->with([['painel_cirurgico', 'agenda-cirurgias'], ['agenda_cirurgica', 'form-agendar-cirurgia']]);

it('sem a permissão não abre nem lista', function () {
    $this->login($this->a, ($this->pessoa)('guia'));

    $this->get($this->url($this->a, '/operacao/pinhabel/agenda-medicos'))->assertForbidden();
    ($this->api)('listarAgendaMedicos')->assertForbidden();
});
