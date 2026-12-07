<?php

namespace App\Modules\Operacao\Pinhabel\Legado;

/**
 * Telas da Operação copiada da Pinhabel (ADR 0015): id da tela => chave do legado, nome, página e card.
 * Cada tela vira a funcionalidade "operacao.pinhabel_<id>" e a permissão "operacao.pinhabel_<id>.view" (ADR 0018);
 * sem as duas, o card some e a página não abre.
 * A chave do legado é a que as páginas copiadas usam (data-permissao, Op.temPermissao).
 */
final class Telas
{
    public const TELAS = [
        'agendamento' => ['chave' => 'agendamento', 'label' => 'Agendamento', 'pagina' => 'form-nova-consulta', 'card' => 'PB03'],
        'cirurgica' => ['chave' => 'cirurgica', 'label' => 'Fechamento Cirurgia', 'pagina' => 'form-fechar-cirurgia', 'card' => 'PB04'],
        'agenda_cirurgica' => ['chave' => 'agenda-cirurgica', 'label' => 'Agenda Cirúrgica', 'pagina' => 'form-agendar-cirurgia', 'card' => 'PB04'],
        'venda_produto' => ['chave' => 'venda-produto', 'label' => 'Venda de Produto', 'pagina' => 'form-venda-produto', 'card' => 'PB05'],
        'venda_protocolo' => ['chave' => 'venda-protocolo', 'label' => 'Venda de Protocolo', 'pagina' => 'form-venda-servico', 'card' => 'PB05'],
        'injetaveis' => ['chave' => 'injetaveis', 'label' => 'Injetáveis', 'pagina' => 'form-aplicacao-mounjaro', 'card' => 'PB06'],
        'estoque_injetaveis' => ['chave' => 'estoque-injetaveis', 'label' => 'Estoque de injetáveis', 'pagina' => 'form-estoque-mounjaro', 'card' => 'PB06'],
        'entradas' => ['chave' => 'entradas', 'label' => 'Entradas', 'pagina' => 'form-entradas', 'card' => 'PB07'],
        'historico_entradas' => ['chave' => 'historico-entradas', 'label' => 'Histórico de entradas', 'pagina' => 'form-listar-entradas', 'card' => 'PB07'],
        'saidas' => ['chave' => 'saidas', 'label' => 'Saídas', 'pagina' => 'form-saidas', 'card' => 'PB08'],
        'historico_saidas' => ['chave' => 'historico-saidas', 'label' => 'Histórico de saídas', 'pagina' => 'form-listar-saidas', 'card' => 'PB08'],
        'pagamentos' => ['chave' => 'pagamentos', 'label' => 'Painel Central', 'pagina' => 'form-controle-pagamentos', 'card' => 'PB09'],
        'guia' => ['chave' => 'guia', 'label' => 'Guia da Operação', 'pagina' => 'form-guia', 'card' => 'PB10'],
        'painel_cirurgico' => ['chave' => 'painel-cirurgico', 'label' => 'Painel cirúrgico', 'pagina' => 'painel-consultora', 'card' => 'PB09'],
        // Cards do hub que abrem outros sistemas da Pinhabel (continuam na Vercel).
        'comercial' => ['chave' => 'comercial', 'label' => 'Gestão (link)', 'pagina' => null, 'card' => 'PB02'],
        'poperotinas' => ['chave' => 'poperotinas', 'label' => 'POPs e Rotinas (link)', 'pagina' => null, 'card' => 'PB01'],
        'scripts' => ['chave' => 'scripts', 'label' => 'Scripts (link)', 'pagina' => null, 'card' => 'PB01'],
    ];

    /** Sub-acessos (o "reloginho" de um card): não contam para ser admin no legado. Sub => card principal. */
    public const SUBS = ['estoque_injetaveis', 'historico_entradas', 'historico_saidas'];

    public const PAI = ['estoque_injetaveis' => 'injetaveis', 'historico_entradas' => 'entradas', 'historico_saidas' => 'saidas'];

    /** Chave do legado da engrenagem (Configurações). */
    public const CHAVE_CONFIG = 'configuracoes';

    /**
     * Chaves dos cards (CHAVES_PRINCIPAIS do hub): ter todas é ser admin (vê a engrenagem).
     *
     * @return list<string>
     */
    public static function chavesPrincipais(): array
    {
        $chaves = [];
        foreach (self::TELAS as $id => $tela) {
            if (! in_array($id, self::SUBS, true)) {
                $chaves[] = $tela['chave'];
            }
        }
        $chaves[] = self::CHAVE_CONFIG;

        return $chaves;
    }

    /** Páginas sem card próprio no hub: abrem pela tela de que fazem parte. */
    public const PAGINAS_EXTRAS = [
        'form-cadastrar-paciente' => ['tela' => 'agendamento', 'label' => 'Cadastrar Paciente', 'card' => 'PB02'],
        'agenda-cirurgias' => ['tela' => 'painel_cirurgico', 'label' => 'Agenda Cirúrgica', 'card' => 'PB09'],
        'solicitar-cirurgia' => ['tela' => 'painel_cirurgico', 'label' => 'Solicitar Cirurgia', 'card' => 'PB09'],
        'form-estoque' => ['tela' => 'venda_produto', 'label' => 'Estoque de Produtos', 'card' => 'PB05'],
        'form-despesas-fixas' => ['tela' => 'saidas', 'label' => 'Despesas Fixas', 'card' => 'PB08'],
        'form-resumo-financeiro' => ['tela' => 'pagamentos', 'label' => 'Resumo Financeiro', 'card' => 'PB09'],
    ];

    /** Páginas que pedem a engrenagem (Configurações) e não uma tela. */
    public const PAGINAS_CONFIG = [
        'form-auditoria' => ['label' => 'Auditoria', 'card' => 'PB10'],
    ];

    /**
     * Página (sem .html) => tela que libera (null = Configurações), nome e card em que ela é copiada.
     *
     * @return array{tela: string|null, label: string, card: string}|null
     */
    public static function pagina(string $pagina): ?array
    {
        foreach (self::TELAS as $id => $tela) {
            if ($tela['pagina'] === $pagina) {
                return ['tela' => $id, 'label' => $tela['label'], 'card' => $tela['card']];
            }
        }

        if (isset(self::PAGINAS_CONFIG[$pagina])) {
            return ['tela' => null] + self::PAGINAS_CONFIG[$pagina];
        }

        return self::PAGINAS_EXTRAS[$pagina] ?? null;
    }

    public static function permissao(string $tela): string
    {
        return "operacao.pinhabel_{$tela}.view";
    }

    /** Funcionalidade (submódulo) que libera a tela, dentro do módulo operacao (ADR 0018). */
    public static function funcionalidade(string $tela): string
    {
        return "pinhabel_{$tela}";
    }

    /**
     * Submódulos da linha Pinhabel: um por card do hub. Dependem do Painel da Operação da linha;
     * os sub-acessos dependem do card principal.
     *
     * @return array<string, array{name: string, default: bool, requires: string, inherits: string, group: string}>
     */
    public static function funcionalidades(): array
    {
        $out = [];
        foreach (self::TELAS as $id => $tela) {
            $out[self::funcionalidade($id)] = [
                'name' => $tela['label'].' · Pinhabel',
                'default' => false,
                'requires' => isset(self::PAI[$id]) ? self::funcionalidade(self::PAI[$id]) : 'pinhabel_painel',
                // Quem tinha o módulo da Pinhabel antes do ADR 0018 continua com todos os cards.
                'inherits' => 'operacao_pinhabel.painel',
                'group' => 'pinhabel',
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
            $out[self::permissao($id)] = ['description' => "Painel Pinhabel: {$tela['label']}", 'feature' => self::funcionalidade($id)];
        }

        return $out;
    }

    /**
     * Nomes de antes do ADR 0018 (módulo operacao_pinhabel) => nomes novos, para o access:sync levar os perfis.
     *
     * @return array<string, string>
     */
    public static function renomeadas(): array
    {
        $out = [];
        foreach (array_keys(self::TELAS) as $id) {
            $out["operacao_pinhabel.{$id}.view"] = self::permissao($id);
        }

        return $out;
    }
}
