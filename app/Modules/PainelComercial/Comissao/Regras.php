<?php

namespace App\Modules\PainelComercial\Comissao;

use App\Modules\PainelComercial\Models\MetasDoMes;

/**
 * Regras de bonificação (legado: lib/comissoes.ts). Só a cirurgia depende da meta do time: abaixo da Mínima ela paga
 * zero. Consulta, produto, protocolo e meta extra são sempre pagos. O nível sai só do faturamento de cirurgias; o
 * ticket médio é referência.
 *
 * @phpstan-import-type Venda from Vendas
 * @phpstan-import-type Categorias from Vendas
 * @phpstan-import-type Metas from MetasDoMes
 *
 * @phpstan-type Item array{data: string|null, descricao: string, produto: string, valor: float}
 * @phpstan-type Soma array{qtd: int, fat: float, com: float, itens: list<Item>}
 * @phpstan-type Quadro array{nome: string, faturamento: float, comissao: float, consultas: Soma, cirurgias: Soma, produtos: Soma, protocolos: Soma, aplicacoes: array{meses: int, com: float}, extras: float}
 */
final class Regras
{
    /** Desde este mês a gestão não paga mais o valor fixo por mês de protocolo ("Aplicações Mounjaro"). */
    public const FIM_DAS_APLICACOES = '2026-10';

    public static function pagaAplicacoes(string $mes): bool
    {
        return $mes < self::FIM_DAS_APLICACOES;
    }

    /**
     * @param  Metas  $metas
     * @return 'superada'|'ideal'|'minima'|null
     */
    public static function nivel(float $cirurgias, array $metas): ?string
    {
        foreach (['superada', 'ideal', 'minima'] as $nivel) {
            if ($metas[$nivel]['faturamento'] > 0 && $cirurgias >= $metas[$nivel]['faturamento']) {
                return $nivel;
            }
        }

        return null;
    }

    /**
     * @param  'superada'|'ideal'|'minima'|null  $nivel
     * @param  Metas  $metas
     */
    public static function percentualDeCirurgia(?string $nivel, array $metas): float
    {
        return match ($nivel) {
            'superada' => $metas['percentuais']['cirurgia_superada'],
            'ideal' => $metas['percentuais']['cirurgia_ideal'],
            'minima' => $metas['percentuais']['cirurgia_minima'],
            null => 0.0,
        };
    }

    /**
     * O quadro do time e o de cada vendedora ativa, da que mais faturou para a que menos faturou. O time soma também
     * as vendas de quem não está na lista de ativas.
     *
     * @param  Categorias  $vendas
     * @param  Metas  $metas
     * @param  list<string>  $vendedoras
     * @return array{nivel: string|null, pct_cirurgia: float, tm: float, extras_atingidas: int, time: Quadro, vendedoras: list<Quadro>}
     */
    public static function calcular(array $vendas, array $metas, array $vendedoras, string $mes): array
    {
        $doTime = $vendas;
        $doTime['cirurgias'] = array_values(array_filter($vendas['cirurgias'], fn (array $v): bool => $v['valor'] > 0));
        $cirurgias = (float) array_sum(array_column($doTime['cirurgias'], 'valor'));
        $nivel = self::nivel($cirurgias, $metas);
        $pct = self::percentualDeCirurgia($nivel, $metas);
        $atingidas = count(array_filter($metas['extras'], fn (array $e): bool => $e['atingida']));
        $extra = $atingidas * $metas['percentuais']['meta_extra'];

        $quadros = [];
        foreach ($vendedoras as $nome) {
            $quadros[] = self::quadro($nome, [
                'consultas' => self::dela($vendas['consultas'], $nome),
                'cirurgias' => self::dela($vendas['cirurgias'], $nome),
                'produtos' => self::dela($vendas['produtos'], $nome),
                'protocolos' => self::dela($vendas['protocolos'], $nome),
            ], $metas, $pct, $extra, $mes);
        }
        usort($quadros, fn (array $a, array $b): int => $b['faturamento'] <=> $a['faturamento']);

        return [
            'nivel' => $nivel,
            'pct_cirurgia' => $pct,
            'tm' => $doTime['cirurgias'] === [] ? 0.0 : $cirurgias / count($doTime['cirurgias']),
            'extras_atingidas' => $atingidas,
            'time' => self::quadro('Time', $doTime, $metas, $pct, $extra * max(1, count($vendedoras)), $mes),
            'vendedoras' => $quadros,
        ];
    }

    /**
     * @param  list<Venda>  $vendas
     * @return list<Venda>
     */
    private static function dela(array $vendas, string $nome): array
    {
        $chave = Vendas::normalizar($nome);

        return array_values(array_filter($vendas, fn (array $v): bool => Vendas::normalizar($v['vendedora']) === $chave));
    }

    /**
     * @param  Categorias  $vendas
     * @param  Metas  $metas
     * @return Quadro
     */
    private static function quadro(string $nome, array $vendas, array $metas, float $pctCirurgia, float $extras, string $mes): array
    {
        $p = $metas['percentuais'];
        $consultas = self::somar($vendas['consultas'], $p['consulta']);
        $cirurgias = self::somar($vendas['cirurgias'], $pctCirurgia);
        $produtos = self::somar($vendas['produtos'], $p['produto']);
        $protocolos = self::somar($vendas['protocolos'], $p['protocolo']);

        $aplicacoes = ['meses' => 0, 'com' => 0.0];
        foreach (self::pagaAplicacoes($mes) ? $vendas['protocolos'] : [] as $v) {
            // A Operação grava o valor fixo × meses; venda antiga, sem o valor gravado, conta um mês.
            $gravado = $v['comissao'] > 0;
            $aplicacoes['com'] += $gravado ? $v['comissao'] : $p['aplicacao'];
            $aplicacoes['meses'] += $gravado && $p['aplicacao'] > 0 ? (int) round($v['comissao'] / $p['aplicacao']) : 1;
        }

        return [
            'nome' => $nome,
            'faturamento' => $consultas['fat'] + $cirurgias['fat'] + $produtos['fat'] + $protocolos['fat'],
            'comissao' => $consultas['com'] + $cirurgias['com'] + $produtos['com'] + $protocolos['com'] + $aplicacoes['com'] + $extras,
            'consultas' => $consultas,
            'cirurgias' => $cirurgias,
            'produtos' => $produtos,
            'protocolos' => $protocolos,
            'aplicacoes' => $aplicacoes,
            'extras' => $extras,
        ];
    }

    /**
     * @param  list<Venda>  $vendas
     * @return Soma
     */
    private static function somar(array $vendas, float $pct): array
    {
        $fat = (float) array_sum(array_column($vendas, 'valor'));

        return [
            'qtd' => count($vendas),
            'fat' => $fat,
            'com' => $fat * $pct / 100,
            'itens' => array_map(fn (array $v): array => ['data' => $v['data'], 'descricao' => $v['paciente'], 'produto' => $v['produto'], 'valor' => $v['valor']], $vendas),
        ];
    }
}
