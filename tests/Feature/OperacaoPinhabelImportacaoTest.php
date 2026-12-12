<?php

use App\Core\Audit\Models\AuditLog;
use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\AplicacaoInjetavel;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\EmailAgenda;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\GoogleFila;
use App\Modules\Operacao\Pinhabel\Models\InjetavelLote;
use App\Modules\Operacao\Pinhabel\Models\InjetavelMovimento;
use App\Modules\Operacao\Pinhabel\Models\Paciente;
use App\Modules\Operacao\Pinhabel\Models\SubcategoriaDespesa;

// PB12 (ADR 0015): importação da Operação da Pinhabel a partir do export do Supabase. Dados inventados.

function exportFalso(array $tabelas): string
{
    $arquivo = tempnam(sys_get_temp_dir(), 'pin').'.csv';
    $f = fopen($arquivo, 'w');
    fputcsv($f, ['tabela', 'dados'], ',', '"', '');
    foreach ($tabelas as $nome => $linhas) {
        fputcsv($f, [$nome, $linhas === [] ? '' : json_encode($linhas)], ',', '"', '');
    }
    fclose($f);

    return $arquivo;
}

function tabelasFalsas(): array
{
    return [
        'pacientes' => [
            ['id' => 'u-p1', 'codigo' => 'P0007', 'nome_completo' => 'Ana Exemplo', 'cpf' => '52998224725', 'telefone' => '(11) 90000-0001', 'data_nascimento' => '1990-01-02', 'email' => null, 'rg' => null, 'genero' => 'Feminino', 'cep' => null, 'endereco' => null, 'numero' => null, 'complemento' => null, 'bairro' => null, 'cidade' => 'Cidade Teste', 'convenio' => 'PARTICULAR', 'cadastro_finalizado' => null, 'created_at' => '2025-03-01T10:00:00.000+00:00', 'updated_at' => '2025-03-02T10:00:00.000+00:00'],
            ['id' => 'u-p2', 'codigo' => null, 'nome_completo' => 'Bia Teste', 'cpf' => null, 'telefone' => null, 'data_nascimento' => null, 'created_at' => '2025-03-01T10:00:00.000+00:00', 'updated_at' => '2025-03-01T10:00:00.000+00:00'],
        ],
        'consultas' => [
            ['id' => 'u-c1', 'codigo' => 'CO0001', 'paciente' => 'ana  EXEMPLO', 'data_agendamento' => '2025-03-01', 'data_consulta' => '2025-03-10', 'consultora' => 'Carla', 'medico' => 'Dr. Teste', 'tipo_atendimento' => 'Particular', 'reserva' => null, 'tipo_consulta' => 'Primeira consulta', 'local' => null, 'valor_consulta' => 500, 'nf_solicitada' => 'Sim', 'status_nf' => '', 'valor_nf' => null, 'data_envio_nf' => null, 'status' => 'Ativa'],
        ],
        'entradas' => [
            ['id' => 'u-e1', 'chave' => 'K-AAAA0001', 'id_paciente' => 'P0007', 'id_referencia' => 'CO0001', 'data' => '2025-03-10', 'paciente' => 'Ana Exemplo', 'origem' => null, 'forma_pagamento' => 'Pix', 'parcelas' => null, 'valor' => 500, 'tipo' => 'Consulta', 'tipo_lancamento' => 'Valor recebido', 'status' => 'Ativa', 'nf_solicitada' => null, 'status_nf' => null, 'valor_nf' => null, 'data_envio_nf' => null],
        ],
        'agenda_cirurgica' => [
            ['id' => 'u-a1', 'codigo' => 'AG0001', 'data' => '2025-04-01', 'horario' => '08:00', 'paciente' => 'Ana Exemplo', 'telefone' => null, 'convenio' => 'PARTICULAR', 'hospital' => 'Hospital Teste', 'procedimento' => 'Cirurgia teste', 'medico' => null, 'descricao' => null, 'observacoes' => null, 'status' => 'Ativa', 'calendar_event_id' => 'evento-google-real'],
        ],
        'emails_agenda' => [['id' => 1, 'nome' => 'Equipe', 'email' => 'equipe@exemplo.test', 'ativo' => true]],
        'catalogo_categorias_despesa' => [['id' => 'u-cat', 'nome' => 'Pessoal', 'ordem' => 1, 'criado_em' => '2025-01-01T00:00:00+00:00']],
        'catalogo_subcategorias_despesa' => [['id' => 'u-sub', 'categoria_id' => 'u-cat', 'nome' => 'Salário', 'ordem' => 1, 'criado_em' => '2025-01-01T00:00:00+00:00']],
        'mounjaro_produtos' => [['id' => 'u-prod', 'codigo' => 'MJ0001', 'nome' => 'Injetável teste', 'concentracao' => 'mg', 'unidade' => 'un', 'estoque_minimo' => 0, 'fabricante' => null, 'status' => 'Ativo', 'apresentacao' => '', 'created_at' => '2025-01-01T00:00:00+00:00']],
        'mounjaro_lotes' => [['id' => 'u-lote', 'codigo' => 'LT0001', 'produto_id' => 'u-prod', 'numero_lote' => 'L1', 'dose' => '5 mg', 'data_fabricacao' => '2025-01-01', 'data_validade' => '2026-01-01', 'quantidade_inicial' => 20, 'quantidade_disponivel' => 15, 'valor_unitario' => null, 'valor_total' => null, 'data_entrada' => '2025-01-05', 'fornecedor' => 'F', 'numero_nf' => null, 'local_armazenamento' => null, 'responsavel' => 'R', 'observacoes' => null, 'situacao' => 'Disponível', 'created_at' => '2025-01-05T00:00:00+00:00']],
        'mounjaro_movimentos' => [['id' => 'u-mov', 'chave' => 'K-MOV00001', 'tipo' => 'Aplicação', 'produto_id' => 'u-prod', 'lote_id' => 'u-lote', 'quantidade' => -5, 'data' => '2025-02-01', 'paciente' => 'Ana Exemplo', 'medico' => null, 'dosagem' => null, 'responsavel' => 'R', 'local_origem' => null, 'local_destino' => null, 'observacoes' => null, 'created_at' => '2025-02-01T00:00:00+00:00']],
        'aplicacoes_mounjaro' => [
            ['id' => 'u-ap1', 'data' => '2025-02-01', 'paciente' => 'Ana Exemplo', 'quantidade' => '5 mg', 'lote' => 'L1', 'status' => 'Ativa', 'origem_estoque' => 'injetaveis', 'lote_baixas' => [['lote_id' => 'u-lote', 'qtd' => 5], ['lote_id' => 'lote-apagado', 'qtd' => 1]]],
            ['id' => 'u-ap2', 'data' => '2024-12-01', 'paciente' => 'Ana Exemplo', 'quantidade' => '2,5 mg', 'lote' => null, 'status' => 'Ativa', 'origem_estoque' => null, 'lote_baixas' => null],
        ],
        'despesas_fixas' => [],
        'orcamentos' => [],
        'medicos_precos' => [['id' => 'x', 'valor' => 1]],
    ];
}

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->arquivo = exportFalso(tabelasFalsas());
    $this->contar = fn ($tenant, string $classe) => $this->context()->run($tenant, fn () => $classe::query()->count());
});

afterEach(fn () => @unlink($this->arquivo));

it('simula sem gravar nada e mostra o que entraria', function () {
    $this->artisan('pinhabel:importar', ['cliente' => $this->a->subdomain, 'arquivos' => [$this->arquivo]])
        ->expectsOutputToContain('SIMULAÇÃO')
        ->expectsOutputToContain('Paciente sem código no legado recebeu o código P0008.')
        ->expectsOutputToContain('Fora da importação: medicos_precos')
        ->expectsOutputToContain('nada foi gravado')
        ->assertSuccessful();

    expect(($this->contar)($this->a, Paciente::class))->toBe(0)
        ->and(($this->contar)($this->a, Entrada::class))->toBe(0);
});

it('grava no cliente certo, com vínculos, dados cifrados e sem mexer no Google', function () {
    $this->artisan('pinhabel:importar', ['cliente' => $this->a->subdomain, 'arquivos' => [$this->arquivo], '--gravar' => true])
        ->expectsOutputToContain('Importação concluída.')->assertSuccessful();

    $this->context()->run($this->a, function () {
        expect(Paciente::query()->pluck('codigo')->sort()->values()->all())->toBe(['P0007', 'P0008']);
        $ana = Paciente::query()->where('codigo', 'P0007')->firstOrFail();
        expect($ana->cpf)->toBe('52998224725')
            ->and($ana->getRawOriginal('cpf'))->not->toContain('52998224725')
            ->and($ana->created_at->toDateString())->toBe('2025-03-01');

        // Consulta liga à paciente pelo nome, sem acento e espaço sobrando.
        expect(Consulta::query()->firstOrFail()->paciente_id)->toBe($ana->id)
            ->and(Entrada::query()->firstOrFail()->parcelas)->toBe(1)
            ->and(SubcategoriaDespesa::query()->firstOrFail()->categoria_id)->not->toBeNull();

        // Lote e movimento ligados; a baixa aponta para o public_id novo do lote, a apagada fica vazia.
        $lote = InjetavelLote::query()->firstOrFail();
        expect(InjetavelMovimento::query()->firstOrFail()->lote_id)->toBe($lote->id);
        $aplicacoes = AplicacaoInjetavel::query()->orderBy('data')->get();
        expect($aplicacoes[1]->lote_baixas)->toBe([['lote_id' => $lote->public_id, 'qtd' => 5], ['lote_id' => '', 'qtd' => 1]])
            ->and($aplicacoes[0]->origem_estoque)->toBe('legado');

        // Importação de teste não toca a agenda real do Google.
        expect(AgendaCirurgica::query()->firstOrFail()->calendar_event_id)->toBeNull()
            ->and(EmailAgenda::query()->firstOrFail()->ativo)->toBeFalse()
            ->and(GoogleFila::query()->count())->toBe(0)
            ->and(AuditLog::query()->where('action', 'operacao_pinhabel.importacao.concluida')->count())->toBe(1);
    });

    expect(($this->contar)($this->b, Paciente::class))->toBe(0);
});

it('recusa importar por cima e substitui sem duplicar', function () {
    $this->artisan('pinhabel:importar', ['cliente' => $this->a->subdomain, 'arquivos' => [$this->arquivo], '--gravar' => true])->assertSuccessful();
    $this->artisan('pinhabel:importar', ['cliente' => $this->a->subdomain, 'arquivos' => [$this->arquivo], '--gravar' => true])
        ->expectsOutputToContain('Use --substituir')->assertFailed();

    $this->artisan('pinhabel:importar', ['cliente' => $this->a->subdomain, 'arquivos' => [$this->arquivo], '--gravar' => true, '--substituir' => true])
        ->assertSuccessful();

    expect(($this->contar)($this->a, Paciente::class))->toBe(2)
        ->and(($this->contar)($this->a, InjetavelLote::class))->toBe(1);
});

it('mantém o Google só na migração definitiva', function () {
    $this->artisan('pinhabel:importar', ['cliente' => $this->a->subdomain, 'arquivos' => [$this->arquivo], '--gravar' => true, '--com-google' => true])
        ->assertSuccessful();

    $this->context()->run($this->a, function () {
        expect(AgendaCirurgica::query()->firstOrFail()->calendar_event_id)->toBe('evento-google-real')
            ->and(EmailAgenda::query()->firstOrFail()->ativo)->toBeTrue();
    });
});

it('não grava nada se o arquivo vier cortado ou o cliente não existir', function () {
    $cortado = tempnam(sys_get_temp_dir(), 'pin').'.csv';
    file_put_contents($cortado, "tabela,dados\npacientes,\"[{\"\"codigo\"\":\"\"P1\"\"\"\n");

    $this->artisan('pinhabel:importar', ['cliente' => $this->a->subdomain, 'arquivos' => [$cortado], '--gravar' => true])
        ->expectsOutputToContain('veio cortada')->assertFailed();
    $this->artisan('pinhabel:importar', ['cliente' => 'nao-existe', 'arquivos' => [$this->arquivo]])
        ->expectsOutputToContain('Cliente não encontrado.')->assertFailed();
    @unlink($cortado);

    expect(($this->contar)($this->a, Paciente::class))->toBe(0);
});
