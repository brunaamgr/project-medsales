<?php

namespace App\Modules\PainelComercial\Comissao;

use App\Modules\PainelComercial\Models\MetasDoMes;

/**
 * Previsibilidade (legado: lib/previsao.ts): o que já está marcado de hoje em diante, mês a mês. A bonificação
 * projetada só aparece no mês em que as cirurgias marcadas já alcançam um nível; aí soma cirurgias e consultas.
 *
 * @phpstan-import-type Venda from Vendas
 * @phpstan-import-type Metas from MetasDoMes
 *
 * @phpstan-type Detalhe array{codigo: string, paciente: string, vendedora: string, data: string|null, valor: float}
 * @phpstan-type Linha array{mes: string, consultas_fat: float, cirurgias_fat: float, comissao: float, consultas: list<Detalhe>, cirurgias: list<Detalhe>}
 */
final class Previsao
{
    /**
     * @param  array{consultas: list<Venda>, cirurgias: list<Venda>, sem_data: list<Venda>}  $vendas
     * @param  Metas  $metas
     * @param  list<string>  $vendedoras
     * @return array{meses: list<Linha>, sem_data: list<Detalhe>, divisor: int}
     */
    public static function calcular(array $vendas, array $metas, array $vendedoras): array
    {
        $porMes = [];
        foreach (['consultas', 'cirurgias'] as $tipo) {
            foreach ($vendas[$tipo] as $v) {
                $mes = substr((string) $v['data'], 0, 7);
                $porMes[$mes] ??= ['consultas' => [], 'cirurgias' => []];
                $porMes[$mes][$tipo][] = self::detalhe($v, $vendedoras);
            }
        }
        ksort($porMes);

        $linhas = [];
        foreach ($porMes as $mes => $itens) {
            $consultas = (float) array_sum(array_column($itens['consultas'], 'valor'));
            $cirurgias = (float) array_sum(array_column($itens['cirurgias'], 'valor'));
            $nivel = Regras::nivel($cirurgias, $metas);
            $linhas[] = [
                'mes' => $mes,
                'consultas_fat' => $consultas,
                'cirurgias_fat' => $cirurgias,
                'comissao' => $nivel === null ? 0.0 : ($cirurgias * Regras::percentualDeCirurgia($nivel, $metas) + $consultas * $metas['percentuais']['consulta']) / 100,
                'consultas' => $itens['consultas'],
                'cirurgias' => $itens['cirurgias'],
            ];
        }

        return [
            'meses' => $linhas,
            'sem_data' => array_map(fn (array $v): array => self::detalhe($v, $vendedoras), $vendas['sem_data']),
            'divisor' => max(1, count($vendedoras)),
        ];
    }

    /**
     * O nome da vendedora sai com a grafia da lista de ativas, para o filtro da tela.
     *
     * @param  Venda  $v
     * @param  list<string>  $vendedoras
     * @return Detalhe
     */
    private static function detalhe(array $v, array $vendedoras): array
    {
        $nome = $v['vendedora'];
        foreach ($vendedoras as $ativa) {
            if (Vendas::normalizar($ativa) === Vendas::normalizar($nome)) {
                $nome = $ativa;
            }
        }

        return ['codigo' => $v['codigo'], 'paciente' => $v['paciente'], 'vendedora' => $nome, 'data' => $v['data'], 'valor' => $v['valor']];
    }
}
