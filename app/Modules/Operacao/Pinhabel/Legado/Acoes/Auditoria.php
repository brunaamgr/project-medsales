<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\Models\AuditLog;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\AplicacaoInjetavel;
use App\Modules\Operacao\Pinhabel\Models\Beneficiario;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\DespesaFixa;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\Paciente;
use App\Modules\Operacao\Pinhabel\Models\PedidoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\Saida;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use App\Modules\Operacao\Pinhabel\Models\VendaProtocolo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Auditoria da Pinhabel (PB10), como o lib/auditoria.mjs da ponte dela, mas lendo o registro de
 * auditoria do core (append-only, só do tenant atual): cada evento "operacao_pinhabel.*" vira uma
 * linha da tela, com ação (CRIAR, EDITAR, CANCELAR, REMOVER), tipo, referência "código · nome"
 * (do registro como está hoje) e os campos que mudaram.
 */
final readonly class Auditoria
{
    use Dados;

    private const PREFIXO = 'operacao_pinhabel.';

    private const FUSO = 'America/Sao_Paulo';

    /** Tipo da tela pelo registro auditado; os demais pelo grupo do evento. */
    private const TIPO_DO_REGISTRO = [
        'FechamentoCirurgia' => 'Cirurgia',
        'AgendaCirurgica' => 'Agendamento',
        'Consulta' => 'Consulta',
        'Entrada' => 'Entrada',
        'Saida' => 'Saída',
        'VendaProduto' => 'Venda Produto',
        'VendaProtocolo' => 'Venda Protocolo',
        'AplicacaoInjetavel' => 'Aplicação',
        'PedidoCirurgia' => 'Pedido Cirurgia',
    ];

    private const TIPO_DO_GRUPO = [
        'paciente' => 'Paciente',
        'beneficiario' => 'Beneficiário',
        'catalogo' => 'Catálogo',
        'categoria_despesa' => 'Categoria de despesa',
        'subcategoria_despesa' => 'Subcategoria de despesa',
        'despesa_fixa' => 'Despesa fixa',
        'email_agenda' => 'E-mail da agenda',
        'estoque' => 'Estoque',
        'injetaveis' => 'Injetáveis',
        'pessoa' => 'Operador',
    ];

    /** Registro auditado => [classe, campo do código, campo do nome]. */
    private const REFERENCIAS = [
        'FechamentoCirurgia' => [FechamentoCirurgia::class, 'codigo', 'paciente'],
        'AgendaCirurgica' => [AgendaCirurgica::class, 'codigo', 'paciente'],
        'Consulta' => [Consulta::class, 'codigo', 'paciente'],
        'Entrada' => [Entrada::class, 'chave', 'paciente'],
        'Saida' => [Saida::class, 'chave', 'beneficiario'],
        'VendaProduto' => [VendaProduto::class, 'codigo', 'paciente'],
        'VendaProtocolo' => [VendaProtocolo::class, 'codigo', 'paciente'],
        'AplicacaoInjetavel' => [AplicacaoInjetavel::class, null, 'paciente'],
        'PedidoCirurgia' => [PedidoCirurgia::class, 'codigo', 'paciente'],
        'Paciente' => [Paciente::class, 'codigo', 'nome_completo'],
        'Beneficiario' => [Beneficiario::class, null, 'nome'],
        'DespesaFixa' => [DespesaFixa::class, null, 'nome'],
    ];

    /**
     * Filtros da tela: busca (na referência), tipo, ação, período (dia de São Paulo) e limite
     * (padrão 200, máximo 2000). Mais recentes primeiro.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarAcoes(array $dados): array
    {
        $busca = self::norm($this->texto($dados, 'busca'));
        $tipo = (string) $this->texto($dados, 'tipo');
        $acao = mb_strtoupper((string) $this->texto($dados, 'acao'));
        $de = $this->data($dados['dataInicio'] ?? null);
        $ate = $this->data($dados['dataFim'] ?? null);
        $limite = max(1, min(2000, $this->inteiro($dados, 'limite', 200)));

        $consulta = AuditLog::query()->where('action', 'like', self::PREFIXO.'%');
        if ($de !== null) {
            $consulta->where('created_at', '>=', Carbon::parse($de, self::FUSO)->startOfDay()->utc());
        }
        if ($ate !== null) {
            $consulta->where('created_at', '<=', Carbon::parse($ate, self::FUSO)->endOfDay()->utc());
        }

        $itens = [];
        $consulta->lazyByIdDesc(500)->chunk(500)->each(function ($lote) use (&$itens, $busca, $tipo, $acao, $limite): bool {
            /** @var Collection<int, AuditLog> $logs */
            $logs = collect($lote->all());
            $referencias = $this->referencias($logs);
            $operadores = User::query()->whereIn('id', $logs->pluck('actor_id')->filter()->unique()->all())->pluck('name', 'id');

            foreach ($logs as $log) {
                $item = $this->linha($log, $referencias, $operadores);
                if (($tipo !== '' && $item['tipo'] !== $tipo)
                    || ($acao !== '' && $item['acao'] !== $acao)
                    || ($busca !== '' && ! str_contains(self::norm($item['referencia']), $busca))) {
                    continue;
                }
                $itens[] = $item;
                if (count($itens) >= $limite) {
                    return false;
                }
            }

            return true;
        });

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * @param  array<string, string>  $referencias
     * @param  Collection<array-key, mixed>  $operadores
     * @return array{data_hora: string, operador: string, acao: string, tipo: string, referencia: string, detalhes: string}
     */
    private function linha(AuditLog $log, array $referencias, Collection $operadores): array
    {
        $evento = substr($log->action, strlen(self::PREFIXO));
        [$grupo, $sufixo] = array_pad(explode('.', $evento, 2), 2, '');
        $registro = (string) $log->getAttribute('resource_type');
        $chave = $registro.'#'.$log->getAttribute('resource_id');

        return [
            'data_hora' => $log->created_at->utc()->format('Y-m-d\TH:i:s.vP'),
            'operador' => (string) ($operadores[$log->actor_id] ?? ''),
            'acao' => self::acao($sufixo),
            'tipo' => self::TIPO_DO_REGISTRO[$registro] ?? self::TIPO_DO_GRUPO[$grupo] ?? ucfirst(str_replace('_', ' ', $grupo)),
            'referencia' => $referencias[$chave] ?? self::referenciaDoEvento($log),
            'detalhes' => self::detalhes($log),
        ];
    }

    private static function acao(string $sufixo): string
    {
        return match (true) {
            str_contains($sufixo, 'cancel') => 'CANCELAR',
            str_contains($sufixo, 'remov'), str_contains($sufixo, 'exclu') => 'REMOVER',
            str_contains($sufixo, 'atualiz'), str_contains($sufixo, 'edit'), str_contains($sufixo, 'renome'), str_contains($sufixo, 'corrig') => 'EDITAR',
            default => 'CRIAR',
        };
    }

    /**
     * "código · nome" de cada registro do lote, como está hoje (uma consulta por tipo).
     *
     * @param  Collection<int, AuditLog>  $logs
     * @return array<string, string>
     */
    private function referencias(Collection $logs): array
    {
        $saida = [];
        foreach ($logs->groupBy(fn (AuditLog $l): string => (string) $l->getAttribute('resource_type')) as $registro => $grupo) {
            if (! isset(self::REFERENCIAS[$registro])) {
                continue;
            }
            [$classe, $campoCodigo, $campoNome] = self::REFERENCIAS[$registro];
            $ids = $grupo->map(fn (AuditLog $l): string => (string) $l->getAttribute('resource_id'))->unique()->values()->all();
            /** @var Model $modelo */
            foreach ($classe::query()->whereIn('public_id', $ids)->get() as $modelo) {
                $partes = array_filter([
                    $campoCodigo === null ? null : (string) $modelo->getAttribute($campoCodigo),
                    trim((string) $modelo->getAttribute($campoNome)),
                ], fn (?string $p): bool => $p !== null && $p !== '');
                $saida[$registro.'#'.$modelo->getAttribute('public_id')] = implode(' · ', $partes);
            }
        }

        return $saida;
    }

    /** Evento sem registro (catálogos, e-mails da agenda...): o item que veio no próprio evento. */
    private static function referenciaDoEvento(AuditLog $log): string
    {
        $dados = ($log->after ?? []) + ($log->before ?? []);
        foreach (['item', 'para', 'produto', 'tipo'] as $campo) {
            if (isset($dados[$campo]) && is_scalar($dados[$campo]) && (string) $dados[$campo] !== '[mascarado]') {
                return (string) $dados[$campo];
            }
        }

        return '';
    }

    private static function detalhes(AuditLog $log): string
    {
        $campos = array_keys($log->after ?? $log->before ?? []);

        return $campos === [] ? '' : 'Campos: '.implode(', ', $campos);
    }
}
