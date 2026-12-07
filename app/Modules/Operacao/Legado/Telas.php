<?php

namespace App\Modules\Operacao\Legado;

/**
 * Telas do painel copiado (Op.TELAS do legado, ADR 0012): id da tela => nome e página.
 * Cada tela vira uma permissão "operacao.<id>.view"; quem não tem não vê o card nem abre a página.
 */
final class Telas
{
    public const TELAS = [
        'agendamentos' => ['label' => 'Agendamentos', 'pagina' => 'form-nova-consulta', 'card' => 'MC02'],
        'orcamentos' => ['label' => 'Orçamentos', 'pagina' => 'form-orcamento', 'card' => 'MC03'],
        'orcamentos_abertos' => ['label' => 'Orçamentos em aberto', 'pagina' => 'form-orcamentos-abertos', 'card' => 'MC03'],
        'entradas' => ['label' => 'Entradas', 'pagina' => 'form-entradas', 'card' => 'MC04'],
        'saidas' => ['label' => 'Saídas', 'pagina' => 'form-saidas', 'card' => 'MC05'],
        'painel_central' => ['label' => 'Painel Central', 'pagina' => 'form-dashboard', 'card' => 'MC08'],
        'exames' => ['label' => 'Exames', 'pagina' => 'form-laboratorio', 'card' => 'MC06'],
        'resumo_financeiro' => ['label' => 'Resumo Financeiro', 'pagina' => 'form-resumo-financeiro', 'card' => 'MC09'],
        'manual' => ['label' => 'Manual', 'pagina' => 'form-manual', 'card' => 'MC10'],
        'estoque' => ['label' => 'Estoque', 'pagina' => 'form-aplicacoes', 'card' => 'MC07'],
        'estoque_lotes' => ['label' => 'Estoque (lotes)', 'pagina' => 'form-estoque', 'card' => 'MC07'],
    ];

    /** Páginas sem card próprio no hub: abrem pela tela de que fazem parte. */
    public const PAGINAS_EXTRAS = [
        'form-historico-entradas' => ['tela' => 'entradas', 'label' => 'Histórico de Entradas', 'card' => 'MC04'],
        'form-historico-saidas' => ['tela' => 'saidas', 'label' => 'Histórico de Saídas', 'card' => 'MC05'],
        'form-despesas-fixas' => ['tela' => 'saidas', 'label' => 'Despesas Fixas', 'card' => 'MC05'],
        'form-historico-laboratorio' => ['tela' => 'exames', 'label' => 'Histórico Laboratório', 'card' => 'MC06'],
    ];

    /**
     * Página (sem .html) => tela que libera, nome e card em que ela é copiada.
     *
     * @return array{tela: string, label: string, card: string}|null
     */
    public static function pagina(string $pagina): ?array
    {
        foreach (self::TELAS as $id => $tela) {
            if ($tela['pagina'] === $pagina) {
                return ['tela' => $id, 'label' => $tela['label'], 'card' => $tela['card']];
            }
        }

        return self::PAGINAS_EXTRAS[$pagina] ?? null;
    }

    public static function permissao(string $tela): string
    {
        return "operacao.{$tela}.view";
    }

    /** Funcionalidade (submódulo) que libera a tela, dentro do módulo operacao (ADR 0018). */
    public static function funcionalidade(string $tela): string
    {
        return $tela;
    }

    /**
     * Submódulos da linha Mychelle: um por card do hub, todos dependem do Painel da Operação.
     *
     * @return array<string, array{name: string, default: bool, requires: string, inherits: string, group: string}>
     */
    public static function funcionalidades(): array
    {
        $out = [];
        foreach (self::TELAS as $id => $tela) {
            $out[self::funcionalidade($id)] = [
                'name' => $tela['label'].' · Mychelle',
                'default' => false,
                'requires' => 'painel',
                // Quem tinha o painel inteiro antes do ADR 0018 continua com todos os cards.
                'inherits' => 'operacao.painel',
                'group' => 'mychelle',
            ];
        }

        return $out;
    }

    /** @return array<string, string> permissão => nome da tela */
    public static function permissoes(): array
    {
        $out = [];
        foreach (self::TELAS as $id => $tela) {
            $out[self::permissao($id)] = $tela['label'];
        }

        return $out;
    }

    /**
     * Permissões das telas para o manifesto, cada uma presa ao submódulo da tela (ADR 0018).
     *
     * @return array<string, array{description: string, feature: string}>
     */
    public static function permissoesDoManifesto(): array
    {
        $out = [];
        foreach (self::TELAS as $id => $tela) {
            $out[self::permissao($id)] = ['description' => "Painel: {$tela['label']}", 'feature' => self::funcionalidade($id)];
        }

        return $out;
    }
}
