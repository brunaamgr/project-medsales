<?php

namespace App\Modules\PainelComercial\Comissao;

use App\Modules\Operacao\Pinhabel\Models\AplicacaoInjetavel;
use App\Modules\Operacao\Pinhabel\Models\Catalogo;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use App\Modules\Operacao\Pinhabel\Models\VendaProtocolo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * As vendas da Operação · linha Pinhabel no formato da conta de bonificação (legado: lib/sheets.ts e lib/precos.ts).
 * Canceladas ficam sempre de fora.
 *
 * @phpstan-type Venda array{data: string|null, paciente: string, vendedora: string, valor: float, codigo: string, produto: string, comissao: float, paga: bool}
 * @phpstan-type Categorias array{consultas: list<Venda>, cirurgias: list<Venda>, produtos: list<Venda>, protocolos: list<Venda>}
 */
final class Vendas
{
    /** @return Categorias vendas com data no mês (AAAA-MM), só consultas que geram receita */
    public function doMes(string $mes): array
    {
        $inicio = CarbonImmutable::parse($mes.'-01');
        $periodo = [$inicio->toDateString(), $inicio->endOfMonth()->toDateTimeString()];

        $produtos = $protocolos = [];
        foreach (VendaProduto::query()->whereBetween('data', $periodo)->get() as $v) {
            // Orçamento em aberto ainda não é venda.
            if (self::cancelada($v->status) || preg_match('/em aberto/i', $v->orcamento) === 1) {
                continue;
            }
            $venda = self::venda($v->data?->toDateString(), $v->paciente, $v->consultora, (float) $v->valor, $v->codigo, (string) $v->produto, (float) $v->comissao);
            // Protocolo antigo, lançado como produto antes de ter tela própria.
            if (preg_match('/mounjaro|monjauro|protocolo.*emagrec/i', $venda['produto']) === 1 && preg_match('/aplica/i', $venda['produto']) !== 1) {
                $protocolos[] = $venda;
            } else {
                $produtos[] = $venda;
            }
        }
        foreach (VendaProtocolo::query()->whereBetween('data', $periodo)->get() as $v) {
            if (! self::cancelada($v->status)) {
                $protocolos[] = self::venda($v->data?->toDateString(), $v->paciente, $v->consultora, (float) $v->valor, $v->codigo, '', (float) $v->comissao);
            }
        }

        return [
            'consultas' => array_values(array_filter($this->consultas($periodo), fn (array $v): bool => $v['paga'])),
            'cirurgias' => array_values(array_filter($this->cirurgias(), fn (array $v): bool => str_starts_with((string) $v['data'], $mes))),
            'produtos' => self::porData($produtos),
            'protocolos' => self::porData($protocolos),
        ];
    }

    /**
     * Agenda a partir de um dia: todas as consultas (plano, cortesia e retorno contam com valor zero) e cirurgias.
     * Cirurgia sem data marcada ("a combinar") vem à parte.
     *
     * @return array{consultas: list<Venda>, cirurgias: list<Venda>, sem_data: list<Venda>}
     */
    public function aPartirDe(string $dia): array
    {
        $cirurgias = $this->cirurgias();

        return [
            'consultas' => $this->consultas([$dia, '9999-12-31']),
            'cirurgias' => array_values(array_filter($cirurgias, fn (array $v): bool => $v['data'] !== null && $v['data'] >= $dia)),
            'sem_data' => array_values(array_filter($cirurgias, fn (array $v): bool => $v['data'] === null)),
        ];
    }

    /** @return list<int> anos com algum lançamento, mais o atual */
    public function anos(int $atual): array
    {
        $datas = [
            ...Consulta::query()->whereNotNull('data_consulta')->distinct()->pluck('data_consulta')->all(),
            ...VendaProduto::query()->whereNotNull('data')->distinct()->pluck('data')->all(),
            ...VendaProtocolo::query()->whereNotNull('data')->distinct()->pluck('data')->all(),
            ...AplicacaoInjetavel::query()->distinct()->pluck('data')->all(),
            ...FechamentoCirurgia::query()->whereNotNull('data_fechamento')->distinct()->pluck('data_fechamento')->all(),
            ...FechamentoCirurgia::query()->whereNotNull('data_cirurgia')->distinct()->pluck('data_cirurgia')->map(self::data(...))->filter()->all(),
        ];
        $anos = [$atual => true];
        foreach ($datas as $data) {
            $anos[(int) substr((string) $data, 0, 4)] = true;
        }
        ksort($anos);

        return array_keys($anos);
    }

    /** @return list<string> consultoras que já venderam, para sugerir na configuração */
    public function consultoras(): array
    {
        $nomes = [];
        foreach ([Consulta::query(), FechamentoCirurgia::query(), VendaProduto::query(), VendaProtocolo::query()] as $consulta) {
            foreach ($consulta->whereNotNull('consultora')->distinct()->pluck('consultora') as $nome) {
                $nomes[self::normalizar($nome)] ??= trim($nome);
            }
        }
        unset($nomes['']);
        ksort($nomes);

        return array_values($nomes);
    }

    public static function normalizar(?string $nome): string
    {
        return trim(Str::lower(Str::ascii((string) $nome)));
    }

    /**
     * @param  array{string, string}  $periodo
     * @return list<Venda>
     */
    private function consultas(array $periodo): array
    {
        $precos = [];
        foreach (Catalogo::query()->where('tipo', 'tipos_consulta')->get() as $tipo) {
            $precos[self::normalizar($tipo->nome)] = (float) $tipo->valor;
        }
        $vendas = [];
        foreach (Consulta::query()->whereBetween('data_consulta', $periodo)->orderBy('data_consulta')->orderBy('id')->get() as $c) {
            if (self::cancelada($c->status)) {
                continue;
            }
            $tipo = self::normalizar($c->tipo_consulta);
            $paga = ! in_array(self::normalizar($c->tipo_atendimento), ['plano', 'cortesia'], true) && ! str_contains($tipo, 'retorno');
            // O valor gravado na consulta vale mais que o preço do tipo; sem tipo, o da consulta clínica.
            $valor = (float) $c->valor_consulta > 0 ? (float) $c->valor_consulta : ($precos[$tipo] ?? $precos['consulta clinica'] ?? 0.0);
            $vendas[] = self::venda($c->data_consulta?->toDateString(), $c->paciente, $c->consultora, $paga ? $valor : 0.0, $c->codigo, paga: $paga);
        }

        return $vendas;
    }

    /** @return list<Venda> data_cirurgia é texto na origem: o período é conferido aqui, e não no banco */
    private function cirurgias(): array
    {
        $vendas = [];
        foreach (FechamentoCirurgia::query()->orderBy('id')->get() as $f) {
            if (! self::cancelada($f->status)) {
                $vendas[] = self::venda(self::data($f->data_cirurgia), $f->paciente, $f->consultora, (float) $f->valor, $f->codigo);
            }
        }

        return self::porData($vendas);
    }

    /**
     * @param  list<Venda>  $vendas
     * @return list<Venda>
     */
    private static function porData(array $vendas): array
    {
        usort($vendas, fn (array $a, array $b): int => $a['data'] <=> $b['data']);

        return $vendas;
    }

    /** @return Venda */
    private static function venda(?string $data, ?string $paciente, ?string $vendedora, float $valor, string $codigo, string $produto = '', float $comissao = 0.0, bool $paga = true): array
    {
        return ['data' => $data, 'paciente' => (string) $paciente, 'vendedora' => trim((string) $vendedora), 'valor' => $valor, 'codigo' => $codigo, 'produto' => $produto, 'comissao' => $comissao, 'paga' => $paga];
    }

    private static function cancelada(?string $status): bool
    {
        return preg_match('/cancel/i', (string) $status) === 1;
    }

    /** "AAAA-MM-DD" ou "DD/MM/AAAA", com ou sem hora; qualquer outro texto não é data. */
    private static function data(?string $valor): ?string
    {
        $texto = trim((string) $valor);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]|$)/', $texto, $m) === 1) {
            [$ano, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})(?:[ T]|$)#', $texto, $m) === 1) {
            [$ano, $mes, $dia] = [(int) $m[3], (int) $m[2], (int) $m[1]];
        } else {
            return null;
        }

        return checkdate($mes, $dia, $ano) ? sprintf('%04d-%02d-%02d', $ano, $mes, $dia) : null;
    }
}
