<?php

namespace App\Modules\Operacao\Pinhabel\Importacao;

use App\Modules\Bonificacoes\Models\Copia;
use App\Modules\Bonificacoes\Models\Estado;
use App\Modules\Precificacao\Models\Registro;
use App\Modules\Processos\Models\Check;
use App\Modules\Processos\Models\Etapa;
use App\Modules\Processos\Models\Pop;
use App\Modules\Processos\Models\Rotina;
use App\Modules\Scripts\Models\Categoria;
use App\Modules\Scripts\Models\Jornada;
use App\Modules\Scripts\Models\Profissional;
use App\Modules\Scripts\Models\Tipo;
use App\Modules\Scripts\Models\Video;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * ADR 0021: importa os sistemas externos da Pinhabel que viraram módulos, a partir do mesmo formato de export do
 * Supabase do PB12 (CSV "tabela" e "dados"). Grava no cliente do TenantContext atual. Quem chama abre a transação.
 *
 * As linhas chegam como objetos, e não como listas do PHP, para {} e [] continuarem diferentes no JSON guardado.
 */
final class ImportadorSistemas
{
    /** Módulo => tabelas do export. As da Precificação são as que a tela usa (Registro::TABELAS). */
    private const TABELAS = [
        'processos' => ['pops', 'rotinas', 'jornada', 'rotinas_checks'],
        'scripts' => ['scripts_profissionais', 'scripts_tipos_atendimento', 'scripts_jornadas', 'scripts_categorias', 'scripts_videos'],
        'bonificacoes' => ['simulador_bonificacao_estado', 'simulador_bonificacao_backup'],
    ];

    /** Ordem para apagar (filhos antes dos pais). */
    private const APAGAR = [
        'processos' => [Check::class, Etapa::class, Rotina::class, Pop::class],
        'scripts' => [Video::class, Categoria::class, Jornada::class, Tipo::class, Profissional::class],
        'bonificacoes' => [Copia::class, Estado::class],
        'precificacao' => [Registro::class],
    ];

    /** @var array<string, int> */
    private array $gravados = [];

    /** @var list<string> */
    private array $avisos = [];

    /** @return array<string, list<string>> */
    public static function modulos(): array
    {
        return self::TABELAS + ['precificacao' => array_keys(Registro::TABELAS)];
    }

    /**
     * @param  list<string>  $arquivos
     * @return array<string, list<stdClass>>
     */
    public static function ler(array $arquivos): array
    {
        $tabelas = [];
        foreach (Importador::lerJson($arquivos) as $nome => $json) {
            $linhas = json_decode($json);
            $tabelas[$nome] = array_values(array_filter(is_array($linhas) ? $linhas : [], fn (mixed $l): bool => $l instanceof stdClass));
        }

        return $tabelas;
    }

    /** Quantos registros o cliente atual já tem no módulo. */
    public static function existentes(string $modulo): int
    {
        return array_sum(array_map(fn (string $classe): int => $classe::query()->count(), self::APAGAR[$modulo] ?? []));
    }

    /**
     * Troca o conteúdo de um módulo do cliente atual pelo do export.
     *
     * @param  array<string, list<stdClass>>  $t
     * @return array{gravados: array<string, int>, avisos: list<string>}
     */
    public function importar(string $modulo, array $t): array
    {
        $this->gravados = [];
        $this->avisos = [];
        // A revisão segue contando: uma aba aberta antes da importação não pode gravar por cima.
        $revisao = $modulo === 'bonificacoes' ? (int) Estado::query()->max('revisao') : 0;
        foreach (self::APAGAR[$modulo] ?? [] as $classe) {
            $classe::query()->delete();
        }
        match ($modulo) {
            'processos' => $this->processos($t),
            'scripts' => $this->scripts($t),
            'bonificacoes' => $this->bonificacoes($t, $revisao + 1),
            'precificacao' => $this->precificacao($t),
            default => throw new RuntimeException("Sistema desconhecido: {$modulo}."),
        };

        return ['gravados' => $this->gravados, 'avisos' => $this->avisos];
    }

    /** @param array<string, list<stdClass>> $t */
    private function processos(array $t): void
    {
        foreach ($t['pops'] ?? [] as $r) {
            $this->criar(new Pop, 'pops', $r, [
                'codigo' => $this->codigo('pops', $r), 'titulo' => self::txt($r, 'titulo'), 'categoria' => self::txt($r, 'categoria', 'geral'),
                'resumo' => self::txt($r, 'resumo'), 'passos' => self::lista($r, 'passos'), 'observacoes' => self::txt($r, 'observacoes'),
                'responsaveis' => self::lista($r, 'responsaveis'),
                // O que não está aprovado espera a gestão, como uma sugestão.
                'status' => self::txt($r, 'status') === Pop::APROVADO ? Pop::APROVADO : Pop::PENDENTE,
                'criado_por' => self::txt($r, 'criado_por'), 'criado_em' => self::data($r, 'criado_em'),
            ]);
        }
        foreach ($t['rotinas'] ?? [] as $r) {
            // O check compara o texto da tarefa sem espaços nas pontas.
            $itens = array_map(function (mixed $item): mixed {
                if ($item instanceof stdClass && is_string($item->texto ?? null)) {
                    $item->texto = trim($item->texto);
                }

                return $item;
            }, self::lista($r, 'itens'));
            $this->criar(new Rotina, 'rotinas', $r, [
                'codigo' => $this->codigo('rotinas', $r), 'pessoa' => self::txt($r, 'pessoa'), 'cargo' => self::txt($r, 'cargo'), 'itens' => $itens,
            ]);
        }
        foreach ($t['jornada'] ?? [] as $i => $r) {
            $this->criar(new Etapa, 'jornada', $r, [
                'codigo' => $this->codigo('jornada', $r), 'ordem' => is_numeric($r->ordem ?? null) ? max(0, (int) $r->ordem) : $i, 'fase' => self::txt($r, 'fase'),
                'titulo' => self::txt($r, 'titulo'), 'responsavel' => self::txt($r, 'responsavel'), 'quando' => self::txt($r, 'quando'),
                'acoes' => self::lista($r, 'acoes'), 'observacoes' => self::txt($r, 'observacoes'), 'ferramentas' => self::lista($r, 'ferramentas'),
            ]);
        }
        $vistos = [];
        foreach ($t['rotinas_checks'] ?? [] as $r) {
            $texto = trim(self::txt($r, 'item_texto'));
            $unico = [self::txt($r, 'rotina_id'), hash('sha256', $texto), self::txt($r, 'data')];
            if (isset($vistos[implode('|', $unico)])) {
                $this->avisos[] = 'rotinas_checks: tarefa marcada duas vezes no mesmo dia; ficou uma só.';

                continue;
            }
            $vistos[implode('|', $unico)] = true;
            $this->criar(new Check, 'rotinas_checks', $r, [
                'rotina_codigo' => $unico[0], 'pessoa' => self::txt($r, 'pessoa'), 'item_texto' => $texto, 'item_hash' => $unico[1],
                'data' => $unico[2], 'feito_em' => self::data($r, 'feito_em'),
            ]);
        }
    }

    /** @param array<string, list<stdClass>> $t */
    private function scripts(array $t): void
    {
        $profissionais = $tipos = [];
        foreach ($t['scripts_profissionais'] ?? [] as $r) {
            $profissionais[self::txt($r, 'id')] = $this->criar(new Profissional, 'scripts_profissionais', $r, [
                'nome' => self::txt($r, 'nome'), 'criado_em' => self::data($r, 'criado_em'),
            ])->getKey();
        }
        foreach ($t['scripts_tipos_atendimento'] ?? [] as $i => $r) {
            $tipos[self::txt($r, 'id')] = $this->criar(new Tipo, 'scripts_tipos_atendimento', $r, [
                'nome' => self::txt($r, 'nome'), 'ordem' => (int) ($r->ordem ?? $i), 'criado_em' => self::data($r, 'criado_em'),
            ])->getKey();
        }
        foreach ($t['scripts_jornadas'] ?? [] as $i => $r) {
            $this->criar(new Jornada, 'scripts_jornadas', $r, [
                'nome' => self::txt($r, 'nome'), 'etapas' => self::lista($r, 'etapas'), 'ordem' => (int) ($r->ordem ?? $i), 'criado_em' => self::data($r, 'criado_em'),
            ]);
        }
        foreach (['scripts_categorias', 'scripts_videos'] as $tabela) {
            foreach ($t[$tabela] ?? [] as $r) {
                $dono = $profissionais[self::txt($r, 'profissional_id')] ?? null;
                if ($dono === null) {
                    $this->avisos[] = "{$tabela}: uma linha aponta para um profissional que não veio no arquivo e ficou de fora.";

                    continue;
                }
                $tipo = self::txt($r, 'tipo_id');
                if ($tipo !== '' && ! isset($tipos[$tipo])) {
                    $this->avisos[] = "{$tabela}: uma linha tem um tipo de atendimento que não existe mais e ficou \"sem tipo\".";
                }
                $comum = ['profissional_id' => $dono, 'tipo_id' => $tipos[$tipo] ?? null, 'criado_em' => self::data($r, 'criado_em')];
                if ($tabela === 'scripts_categorias') {
                    $this->criar(new Categoria, $tabela, $r, $comum + [
                        'nome' => self::txt($r, 'nome'), 'objetivo' => self::txt($r, 'objetivo'), 'mensagens' => self::lista($r, 'mensagens'),
                    ]);

                    continue;
                }
                $link = trim(self::txt($r, 'link'));
                if ($link !== '' && preg_match('#^https?://[^\s]+$#i', $link) !== 1) {
                    $this->avisos[] = 'scripts_videos: um vídeo tinha link inválido e entrou sem o link.';
                    $link = '';
                }
                $this->criar(new Video, $tabela, $r, $comum + [
                    'assunto' => self::txt($r, 'assunto'), 'mensagem' => self::txt($r, 'mensagem'), 'link' => $link,
                    'sugestao_uso' => self::txt($r, 'sugestao_uso'), 'categorias' => self::lista($r, 'categorias'),
                ]);
            }
        }
    }

    /** @param array<string, list<stdClass>> $t */
    private function bonificacoes(array $t, int $revisao): void
    {
        $estados = $t['simulador_bonificacao_estado'] ?? [];
        if (count($estados) > 1) {
            throw new RuntimeException('O arquivo tem mais de um programa de bonificação; o esperado é um só.');
        }
        foreach ($estados as $r) {
            $this->criar(new Estado, 'simulador_bonificacao_estado', $r, [
                'estado' => self::objeto($r, 'estado'), 'versao' => (int) ($r->versao ?? 0), 'revisao' => $revisao, 'atualizado_em' => self::data($r, 'updated_at'),
            ]);
        }
        $copias = $t['simulador_bonificacao_backup'] ?? [];
        // A tela mostra da mais nova para a mais antiga pela ordem de gravação.
        usort($copias, fn (stdClass $a, stdClass $b): int => (int) ($a->id ?? 0) <=> (int) ($b->id ?? 0));
        foreach ($copias as $r) {
            $this->criar(new Copia, 'simulador_bonificacao_backup', $r, [
                'estado' => self::objeto($r, 'estado'), 'versao' => (int) ($r->versao ?? 0), 'motivo' => mb_substr(self::txt($r, 'motivo'), 0, 32), 'criado_em' => self::data($r, 'criado_em'),
            ]);
        }
    }

    /** @param array<string, list<stdClass>> $t */
    private function precificacao(array $t): void
    {
        foreach (Registro::TABELAS as $tabela => $coluna) {
            foreach ($t[$tabela] ?? [] as $r) {
                $chave = self::txt($r, $coluna);
                if ($chave === '') {
                    throw new RuntimeException("Uma linha de {$tabela} veio sem identificação ({$coluna}).");
                }
                $criado = self::data($r, 'criado_em', self::data($r, 'created_at'));
                $alterado = self::data($r, 'atualizado_em', $criado);
                // A data da última alteração passa a ser a do registro; dentro dos dados ela ficaria parada.
                unset($r->atualizado_em);
                $this->criar(new Registro, $tabela, $r, ['tabela' => $tabela, 'chave' => $chave, 'dados' => $r, 'created_at' => $criado, 'updated_at' => $alterado]);
            }
        }
    }

    /**
     * @template T of Model
     *
     * @param  T  $model
     * @param  array<string, mixed>  $campos
     * @return T
     */
    private function criar(Model $model, string $tabela, stdClass $origem, array $campos): Model
    {
        try {
            $model->forceFill($campos)->save();
        } catch (Throwable $e) {
            // A mensagem do banco traz os valores da linha (salário, paciente): mostra só onde parou.
            throw new RuntimeException("Erro ao gravar {$tabela} (".self::txt($origem, 'id', '?').'): '.class_basename($e).' '.$e->getCode(), 0, $e);
        }
        $this->gravados[$tabela] = ($this->gravados[$tabela] ?? 0) + 1;

        return $model;
    }

    private function codigo(string $tabela, stdClass $r): string
    {
        $codigo = self::txt($r, 'id');
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $codigo) !== 1) {
            throw new RuntimeException("Uma linha de {$tabela} veio com identificação inválida.");
        }

        return $codigo;
    }

    private static function txt(stdClass $r, string $campo, string $padrao = ''): string
    {
        $valor = $r->{$campo} ?? null;

        return is_string($valor) || is_int($valor) || is_float($valor) ? (string) $valor : $padrao;
    }

    /** @return list<mixed> */
    private static function lista(stdClass $r, string $campo): array
    {
        $valor = $r->{$campo} ?? null;

        return is_array($valor) ? array_values($valor) : [];
    }

    private static function objeto(stdClass $r, string $campo): stdClass
    {
        $valor = $r->{$campo} ?? null;

        return $valor instanceof stdClass ? $valor : throw new RuntimeException("O programa de bonificação veio sem o campo {$campo}.");
    }

    /** O legado guarda com fuso; o banco do SaaS guarda em UTC. */
    private static function data(stdClass $r, string $campo, ?Carbon $padrao = null): Carbon
    {
        $valor = self::txt($r, $campo);

        return $valor === '' ? ($padrao ?? now()) : Carbon::parse($valor)->setTimezone(config()->string('app.timezone'));
    }
}
