<?php

namespace App\Modules\PainelComercial\Comissao;

use Illuminate\Support\Str;

/**
 * Bonificação pela regra do simulador, o módulo Bonificações (legado: lib/bonificacao-simulador.ts). De cada fonte
 * (cirurgia, consulta, produto, protocolo), a pessoa recebe faturamento do time × % da fonte × peso dela × multiplicador
 * da faixa em que ela está. A faixa sai da média ponderada das metas dela. Meta geral cumprida paga um prêmio a mais.
 *
 * Valores do estado são os digitados na tela do simulador: o que faltar ou não for número vale zero.
 *
 * @phpstan-import-type Categorias from Vendas
 * @phpstan-import-type Venda from Vendas
 * @phpstan-import-type Quadro from Regras
 * @phpstan-import-type Soma from Regras
 *
 * @phpstan-type Fonte array{nome: string, categoria: string|null, atual: float, meta: float, pct: float, qtd_meta: int|null}
 * @phpstan-type Pesos array{consultas: float, cirurgias: float, produtos: float, protocolos: float}
 * @phpstan-type QuadroPessoal array{nome: string, faturamento: float, comissao: float, consultas: Soma, cirurgias: Soma, produtos: Soma, protocolos: Soma, aplicacoes: array{meses: int, com: float}, extras: float, faixa: string, atingimento: float, premio: float, pesos: Pesos}
 */
final class Simulador
{
    /** O painel da vendedora usa esta regra deste mês em diante; antes dele, a de Regras. */
    public const INICIO = '2026-10';

    private const MESES = ['janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    /** @var array<string, mixed> */
    private array $mes;

    /** @var array<string, list<Venda>> */
    private array $vendas;

    /** @var array<string, array{id: string, pool: float}> categoria => fonte do simulador */
    private array $fontes = [];

    /**
     * @param  array<string, mixed>  $estado
     * @param  array<string, mixed>  $mes
     * @param  Categorias  $vendas
     */
    private function __construct(private readonly array $estado, array $mes, array $vendas)
    {
        $this->mes = $mes;
        $this->vendas = self::separar($vendas);
        foreach (self::lista($mes['fontes'] ?? null) as $f) {
            $categoria = self::categoriaDaFonte(self::texto($f['nome'] ?? null));
            if ($categoria !== null) {
                $this->fontes[$categoria] = ['id' => self::texto($f['id'] ?? null), 'pool' => $this->faturamento($categoria) * self::numero($f['pct'] ?? null) / 100];
            }
        }
    }

    /**
     * Nulo quando o simulador não tem o mês, que é achado pelo nome ("Outubro 2026").
     *
     * @param  array<string, mixed>|null  $estado
     * @param  Categorias  $vendas
     */
    public static function doMes(?array $estado, string $mes, array $vendas): ?self
    {
        $rotulo = self::MESES[(int) substr($mes, 5) - 1].' '.substr($mes, 0, 4);
        foreach (self::lista($estado['meses'] ?? null) as $m) {
            if (Vendas::normalizar(self::texto($m['rotulo'] ?? null)) === $rotulo) {
                return new self($estado ?? [], $m, $vendas);
            }
        }

        return null;
    }

    /**
     * No formato de Regras::calcular, mais o que é só desta regra: faixa, prêmio das metas gerais e pesos de cada uma.
     * O nível "ideal" é o que a produção devolve para o time: aqui o nível é de cada pessoa.
     *
     * @param  list<string>  $vendedoras
     * @return array{nivel: 'ideal', time: Quadro, vendedoras: list<QuadroPessoal>}
     */
    public function calcular(array $vendedoras): array
    {
        $premio = $this->premioDasMetasGerais();
        $quadros = array_map(fn (string $nome): array => $this->quadroDe($nome, $premio), $vendedoras);
        $soma = function (string $categoria) use ($quadros): array {
            $com = 0.0;
            foreach ($quadros as $q) {
                $com += match ($categoria) {
                    'consultas' => $q['consultas']['com'],
                    'cirurgias' => $q['cirurgias']['com'],
                    'produtos' => $q['produtos']['com'],
                    default => $q['protocolos']['com'],
                };
            }

            return $this->parte($categoria, null, $com);
        };
        $time = ['consultas' => $soma('consultas'), 'cirurgias' => $soma('cirurgias'), 'produtos' => $soma('produtos'), 'protocolos' => $soma('protocolos')];

        return [
            'nivel' => 'ideal',
            'time' => [
                'nome' => 'Time',
                'faturamento' => (float) array_sum(array_column($time, 'fat')),
                'comissao' => (float) array_sum(array_column($quadros, 'comissao')),
                'aplicacoes' => ['meses' => 0, 'com' => 0.0],
                'extras' => 0.0,
            ] + $time,
            'vendedoras' => $quadros,
        ];
    }

    /** @return list<Fonte> o que cada fonte já faturou e a meta dela no simulador */
    public function fontes(): array
    {
        $fontes = [];
        foreach (self::lista($this->mes['fontes'] ?? null) as $f) {
            $categoria = self::categoriaDaFonte(self::texto($f['nome'] ?? null));
            $qtd = self::numero($f['quantidade'] ?? null);
            $fontes[] = [
                'nome' => self::texto($f['nome'] ?? null),
                'categoria' => $categoria,
                'atual' => $categoria === null ? 0.0 : $this->faturamento($categoria),
                'meta' => self::numero($f['faturamento'] ?? null),
                'pct' => self::numero($f['pct'] ?? null),
                'qtd_meta' => $qtd > 0 && self::numero($f['ticket'] ?? null) > 0 ? (int) round($qtd) : null,
            ];
        }

        return $fontes;
    }

    /** @return QuadroPessoal */
    private function quadroDe(string $nome, float $premio): array
    {
        $dados = null;
        foreach (self::lista($this->estado['cadastro']['pessoas'] ?? null) as $p) {
            if (Vendas::normalizar(self::texto($p['nome'] ?? null)) === Vendas::normalizar($nome)) {
                $dados = $this->mes['pessoas'][self::texto($p['id'] ?? null)] ?? null;
                break;
            }
        }
        $atingimento = is_array($dados) ? $this->atingimento(self::lista($dados['metas'] ?? null)) : 0.0;
        [$faixa, $multiplicador] = is_array($dados) ? $this->faixa($atingimento) : ['Fora do simulador neste mês', 0.0];

        $peso = fn (string $categoria): float => is_array($dados) ? self::numero($dados['pesos'][$this->fontes[$categoria]['id'] ?? ''] ?? null) : 0.0;
        $pesos = ['consultas' => $peso('consultas'), 'cirurgias' => $peso('cirurgias'), 'produtos' => $peso('produtos'), 'protocolos' => $peso('protocolos')];
        $com = fn (string $categoria, float $peso): array => $this->parte($categoria, $nome, ($this->fontes[$categoria]['pool'] ?? 0.0) * $peso / 100 * $multiplicador / 100);
        $partes = ['consultas' => $com('consultas', $pesos['consultas']), 'cirurgias' => $com('cirurgias', $pesos['cirurgias']), 'produtos' => $com('produtos', $pesos['produtos']), 'protocolos' => $com('protocolos', $pesos['protocolos'])];

        return [
            'nome' => $nome,
            'faturamento' => (float) array_sum(array_column($partes, 'fat')),
            'comissao' => (float) array_sum(array_column($partes, 'com')) + $premio,
            'aplicacoes' => ['meses' => 0, 'com' => 0.0],
            'extras' => 0.0,
            'faixa' => $faixa,
            'atingimento' => $atingimento,
            'premio' => $premio,
            'pesos' => $pesos,
        ] + $partes;
    }

    /** @return Soma as vendas da categoria (de uma vendedora, ou do time) com a comissão já calculada */
    private function parte(string $categoria, ?string $nome, float $comissao): array
    {
        $vendas = $nome === null ? $this->vendas[$categoria] : Regras::dela($this->vendas[$categoria], $nome);

        return ['com' => $comissao] + Regras::somar($vendas, 0);
    }

    /**
     * Média das metas da pessoa, pelo peso de cada uma, em %. Sem meta com peso, 100.
     *
     * @param  list<array<string, mixed>>  $metas
     */
    private function atingimento(array $metas): float
    {
        $metas = array_filter($metas, fn (array $m): bool => ! (bool) ($m['extra'] ?? false));
        $pesos = array_sum(array_map(fn (array $m): float => self::numero($m['peso'] ?? null), $metas));
        if ($pesos <= 0) {
            return 100.0;
        }

        return array_sum(array_map(fn (array $m): float => $this->pctDaMeta($m) * self::numero($m['peso'] ?? null), $metas)) / $pesos;
    }

    /** @param array<string, mixed> $m */
    private function pctDaMeta(array $m): float
    {
        $tipo = $m['tipo'] ?? '';
        if ($tipo === 'conformidade' || $tipo === 'prazo') {
            $previstos = self::numero($m['previstos'] ?? null);

            return $previstos <= 0 ? 0.0 : self::numero($m['cumpridos'] ?? null) / $previstos * 100;
        }
        $meta = self::numero($m['meta'] ?? null);
        if ($meta <= 0) {
            return 0.0;
        }
        // Meta que fala de uma fonte lê o realizado das vendas; as outras (no-show, resposta…) usam o digitado.
        $categoria = self::categoriaDaMeta(self::texto($m['indicador'] ?? null));
        $realizado = match (true) {
            $categoria === null => self::numero($m['realizado'] ?? null),
            $tipo === 'financeira' => $this->faturamento($categoria),
            default => (float) count($this->vendas[$categoria]),
        };

        return ($m['direcao'] ?? '') === 'menor'
            ? max(0.0, min(200.0, (2 * $meta - $realizado) / $meta * 100))
            : min(200.0, $realizado / $meta * 100);
    }

    /** @return array{string, float} rótulo e multiplicador em % */
    private function faixa(float $atingimento): array
    {
        $faixas = self::lista($this->estado['cadastro']['faixas'] ?? null);
        usort($faixas, fn (array $a, array $b): int => self::numero($a['de'] ?? null) <=> self::numero($b['de'] ?? null));
        $atual = ['Abaixo da mínima', 0.0];
        foreach ($faixas as $f) {
            // Folga do ponto flutuante: 100% calculado em partes não pode cair na faixa de baixo.
            if ($atingimento + 1e-9 >= self::numero($f['de'] ?? null)) {
                $atual = [self::texto($f['rotulo'] ?? null), self::numero($f['multiplicador'] ?? null)];
            }
        }

        return $atual;
    }

    /** O que cada pessoa recebe pelas metas gerais cumpridas. */
    private function premioDasMetasGerais(): float
    {
        $pessoas = max(1, count(self::lista($this->estado['cadastro']['pessoas'] ?? null)));
        $total = 0.0;
        foreach (self::lista($this->mes['metas_gerais'] ?? null) as $g) {
            $meta = self::numero($g['meta'] ?? null);
            $realizado = self::numero($g['realizado'] ?? null);
            $valor = self::numero($g['premio']['valor'] ?? null);
            $cumprida = $meta > 0 && (($g['direcao'] ?? '') === 'menor' ? $realizado <= $meta : $realizado >= $meta);
            if (! $cumprida || $valor <= 0 || trim(self::texto($g['indicador'] ?? null)) === '') {
                continue;
            }
            $total += match ($g['premio']['base'] ?? '') {
                'fixo' => $valor,
                'meta' => ($g['tipo'] ?? '') === 'financeira' ? $meta * $valor / 100 / $pessoas : 0.0,
                'faturamento' => $this->metaDasFontes($g['fontes'] ?? null) * $valor / 100 / $pessoas,
                default => 0.0,
            };
        }

        return $total;
    }

    /** Meta de faturamento das fontes escolhidas; nenhuma escolhida são todas. */
    private function metaDasFontes(mixed $ids): float
    {
        $ids = is_array($ids) ? $ids : [];
        $total = 0.0;
        foreach (self::lista($this->mes['fontes'] ?? null) as $f) {
            if ($ids === [] || in_array($f['id'] ?? null, $ids, true)) {
                $total += max(0.0, self::numero($f['faturamento'] ?? null));
            }
        }

        return $total;
    }

    private function faturamento(string $categoria): float
    {
        return (float) array_sum(array_column($this->vendas[$categoria], 'valor'));
    }

    /**
     * Nesta regra, todo produto com Mounjaro, protocolo ou emagrecimento no nome conta como protocolo, até a aplicação.
     *
     * @param  Categorias  $vendas
     * @return array<string, list<Venda>>
     */
    private static function separar(array $vendas): array
    {
        $ehProtocolo = fn (array $v): bool => preg_match('/mounjaro|protocolo|emagrec/i', $v['produto']) === 1;
        $protocolos = $produtos = [];
        foreach ($vendas['protocolos'] as $v) {
            // Sem nome de produto, veio da tela Venda de Protocolo.
            $v['produto'] === '' || $ehProtocolo($v) ? $protocolos[] = $v : $produtos[] = $v;
        }
        foreach ($vendas['produtos'] as $v) {
            $ehProtocolo($v) ? $protocolos[] = $v : $produtos[] = $v;
        }

        return ['consultas' => $vendas['consultas'], 'cirurgias' => $vendas['cirurgias'], 'produtos' => $produtos, 'protocolos' => $protocolos];
    }

    private static function categoriaDaFonte(string $nome): ?string
    {
        $n = Vendas::normalizar($nome);

        return match (true) {
            str_starts_with($n, 'cirurgia') => 'cirurgias',
            str_starts_with($n, 'consulta') => 'consultas',
            str_starts_with($n, 'produto') => 'produtos',
            str_starts_with($n, 'protocolo'), str_contains($n, 'emagrec') => 'protocolos',
            default => null,
        };
    }

    private static function categoriaDaMeta(string $indicador): ?string
    {
        $n = Vendas::normalizar($indicador);

        return match (true) {
            str_contains($n, 'cirurgi') => 'cirurgias',
            Str::contains($n, ['consult', 'agend']) => 'consultas',
            Str::contains($n, ['protocol', 'emagrec']) => 'protocolos',
            str_contains($n, 'produto') => 'produtos',
            str_contains($n, 'acompanh') => 'cirurgias',
            default => null,
        };
    }

    /** @return list<array<string, mixed>> */
    private static function lista(mixed $valor): array
    {
        return is_array($valor) ? array_values(array_filter($valor, is_array(...))) : [];
    }

    private static function numero(mixed $valor): float
    {
        return is_numeric($valor) ? (float) $valor : 0.0;
    }

    private static function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
