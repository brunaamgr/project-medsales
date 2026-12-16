<?php

use App\Core\Audit\Models\AuditLog;
use App\Modules\Bonificacoes\Models\Copia;
use App\Modules\Bonificacoes\Models\Estado;
use App\Modules\Operacao\Pinhabel\Importacao\ImportadorSistemas;
use App\Modules\Precificacao\Models\Registro;
use App\Modules\Processos\Models\Check;
use App\Modules\Processos\Models\Pop;
use App\Modules\Scripts\Models\Categoria;
use App\Modules\Scripts\Models\Profissional;
use App\Modules\Scripts\Models\Tipo;
use App\Modules\Scripts\Models\Video;

// ADR 0021: importação de POPs, scripts, bonificações e preços da Pinhabel. Dados inventados.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enable($this->a, 'operacao', ['pinhabel_painel']);
    $this->enableExternos($this->a, 'processos', 'scripts', 'bonificacoes', 'precificacao');
    $this->dados = [
        'pops' => [['id' => 'pop_1', 'titulo' => 'Abrir a clínica', 'categoria' => 'geral', 'resumo' => 'R', 'passos' => ['Um', 'Dois'], 'observacoes' => '', 'responsaveis' => ['Recepção'], 'status' => 'aprovado', 'criado_por' => 'Equipe', 'criado_em' => '2026-01-02T12:00:00+00:00']],
        'rotinas' => [['id' => 'rot-1', 'pessoa' => 'Ana Exemplo', 'cargo' => 'Recepção', 'itens' => [['texto' => ' Ligar o ar ', 'frequencia' => 'diaria']]]],
        'jornada' => [['id' => 'j1', 'ordem' => 1, 'fase' => 'pre', 'titulo' => 'Contato', 'responsavel' => 'Ana', 'quando' => 'Dia 1', 'acoes' => ['Ligar'], 'observacoes' => null]],
        'rotinas_checks' => [
            ['id' => 'u1', 'rotina_id' => 'rot-1', 'pessoa' => 'Ana Exemplo', 'item_texto' => 'Ligar o ar', 'data' => '2026-01-05', 'feito_em' => '2026-01-05T11:00:00+00:00'],
            ['id' => 'u2', 'rotina_id' => 'rot-1', 'pessoa' => 'Ana Exemplo', 'item_texto' => 'Ligar o ar', 'data' => '2026-01-05', 'feito_em' => '2026-01-05T11:01:00+00:00'],
        ],
        'scripts_profissionais' => [['id' => 'uuid-prof', 'nome' => 'Médico Exemplo', 'tipos' => [], 'criado_em' => '2026-01-01T00:00:00+00:00']],
        'scripts_tipos_atendimento' => [['id' => 'uuid-tipo', 'nome' => 'Cirurgia', 'ordem' => 1, 'criado_em' => '2026-01-01T00:00:00+00:00']],
        'scripts_jornadas' => [],
        'scripts_categorias' => [['id' => 'uuid-cat', 'profissional_id' => 'uuid-prof', 'tipo_id' => 'uuid-tipo', 'nome' => 'Saudação', 'objetivo' => '', 'mensagens' => [['id' => 'm1', 'texto' => 'Olá', 'preferencia' => '']], 'criado_em' => '2026-01-01T00:00:00+00:00']],
        'scripts_videos' => [['id' => 'uuid-vid', 'profissional_id' => 'uuid-prof', 'tipo_id' => 'sumiu', 'assunto' => 'Vídeo', 'link' => 'javascript:alert(1)', 'sugestao_uso' => '', 'mensagem' => '', 'categorias' => [], 'criado_em' => '2026-01-01T00:00:00+00:00']],
        'simulador_bonificacao_estado' => [['id' => 1, 'estado' => ['v' => 13, 'meses' => new stdClass, 'cadastro' => ['pessoas' => []]], 'versao' => 13, 'updated_at' => '2026-01-01T00:00:00+00:00']],
        'simulador_bonificacao_backup' => [['id' => 2, 'estado' => ['v' => 12], 'versao' => 12, 'motivo' => 'segunda', 'criado_em' => '2026-01-02T00:00:00+00:00'], ['id' => 1, 'estado' => ['v' => 11], 'versao' => 11, 'motivo' => 'primeira', 'criado_em' => '2026-01-01T00:00:00+00:00']],
    ] + array_fill_keys(array_keys(Registro::TABELAS), []);
    $this->dados['precificacao_pessoas'] = [['id' => 'p1', 'nome' => 'Ana Exemplo', 'salario' => '5000', 'regras_comissao' => [], 'ordem' => 0, 'criado_em' => '2026-01-01T00:00:00+00:00']];
    $this->dados['precificacao_produtos'] = [['id' => 'uuid-x', 'produto_id' => 'ins:1', 'dados' => ['custo' => 1.5, 'extra' => new stdClass], 'atualizado_em' => '2026-02-01T00:00:00+00:00']];
    $this->arquivo = function (array $tabelas): string {
        $arquivo = tempnam(sys_get_temp_dir(), 'sis');
        $f = fopen($arquivo, 'w');
        fputcsv($f, ['tabela', 'dados'], ',', '"', '');
        foreach ($tabelas as $nome => $linhas) {
            fputcsv($f, [$nome, json_encode($linhas)], ',', '"', '');
        }
        fclose($f);

        return $arquivo;
    };
    $this->rodar = fn (array $opcoes = [], ?array $dados = null) => $this->artisan('pinhabel:importar-sistemas', ['cliente' => 'alfa', 'arquivos' => [($this->arquivo)($dados ?? $this->dados)]] + $opcoes);
});

it('sem --gravar só simula', function () {
    ($this->rodar)()->expectsOutputToContain('Simulação concluída')->assertSuccessful();
    $this->context()->run($this->a, function () {
        foreach (array_keys(ImportadorSistemas::modulos()) as $modulo) {
            expect(ImportadorSistemas::existentes($modulo))->toBe(0);
        }
    });
});

it('grava os quatro sistemas no cliente, com as ligações e os formatos do legado', function () {
    ($this->rodar)(['--gravar' => true])->expectsOutputToContain('tarefa marcada duas vezes')->expectsOutputToContain('link inválido')->expectsOutputToContain('sem tipo')->assertSuccessful();

    $this->context()->run($this->a, function () {
        expect(Pop::query()->sole()->criado_em?->toDateString())->toBe('2026-01-02')
            ->and(Check::query()->sole()->item_hash)->toBe(hash('sha256', 'Ligar o ar'))
            ->and(Categoria::query()->sole())->tipo_id->toBe(Tipo::query()->sole()->id)->profissional_id->toBe(Profissional::query()->sole()->id)
            ->and(Video::query()->sole())->tipo_id->toBeNull()->link->toBe('')
            ->and(json_encode(Estado::query()->sole()->estado))->toContain('"meses":{}')->toContain('"pessoas":[]')
            ->and(Copia::query()->orderByDesc('id')->first()?->motivo)->toBe('segunda')
            ->and(Registro::query()->where('tabela', 'precificacao_produtos')->sole())->chave->toBe('ins:1')
            ->and((string) Registro::query()->where('tabela', 'precificacao_pessoas')->sole()->getRawOriginal('dados'))->not->toContain('5000');
        $log = AuditLog::query()->where('action', 'operacao_pinhabel.importacao_sistemas.concluida')->sole();
        expect(json_encode($log->toArray()))->not->toContain('Ana Exemplo');
    });
    $this->context()->run($this->b, fn () => expect(Registro::query()->count() + Pop::query()->count())->toBe(0));

    // O que entrou aparece nas telas.
    $this->login($this->a, $this->member($this->a, 'tenant_owner'));
    $linha = $this->getJson($this->url($this->a, '/precificacao/registros/precificacao_produtos'))->assertOk()->assertJsonPath('linhas.0.dados.custo', 1.5);
    expect((string) $linha->getContent())->toContain('"extra":{}')->toContain('2026-02-01');
    $this->getJson($this->url($this->a, '/bonificacoes/estado'))->assertOk()->assertJsonPath('versao', 13)->assertJsonPath('revisao', 1);
});

it('não mistura com o que já existe e --substituir troca só o sistema escolhido', function () {
    ($this->rodar)(['--gravar' => true])->assertSuccessful();
    ($this->rodar)(['--gravar' => true])->expectsOutputToContain('--substituir')->assertFailed();

    $novo = $this->dados;
    $novo['pops'][0]['titulo'] = 'Título novo';
    ($this->rodar)(['--gravar' => true, '--substituir' => true, '--so' => ['processos', 'bonificacoes']], $novo)->assertSuccessful();
    $this->context()->run($this->a, function () {
        expect(Pop::query()->sole()->titulo)->toBe('Título novo')
            // A aba aberta antes da importação não consegue gravar por cima.
            ->and(Estado::query()->sole()->revisao)->toBe(2)
            ->and(Profissional::query()->count())->toBe(1);
    });
});

it('se uma linha falha, nada fica gravado e a mensagem não mostra os dados', function () {
    $ruim = $this->dados;
    $ruim['precificacao_pessoas'][] = $ruim['precificacao_pessoas'][0];
    ($this->rodar)(['--gravar' => true], $ruim)->expectsOutputToContain('Nada foi gravado')->doesntExpectOutputToContain('Ana Exemplo')->assertFailed();
    $this->context()->run($this->a, fn () => expect(Pop::query()->count() + Registro::query()->count())->toBe(0));
});

it('recusa sistema desconhecido, sistema incompleto e arquivo sem essas tabelas', function () {
    ($this->rodar)(['--so' => ['gestao']])->expectsOutputToContain('Sistema desconhecido')->assertFailed();
    ($this->rodar)([], ['pops' => []])->expectsOutputToContain('Faltam: rotinas')->assertFailed();
    ($this->rodar)([], ['pacientes' => []])->expectsOutputToContain('nenhuma tabela')->assertFailed();
});

it('a consulta de exportação traz todas as tabelas e só lê', function () {
    $sql = (string) file_get_contents(base_path('docs/plano/pinhabel-sistemas-exportar.sql'));
    foreach (array_merge(...array_values(ImportadorSistemas::modulos())) as $tabela) {
        expect($sql)->toContain("from public.{$tabela} t)");
    }
    expect($sql)->not->toMatch('/\b(insert|update|delete|drop|alter|truncate)\b/i');
});
