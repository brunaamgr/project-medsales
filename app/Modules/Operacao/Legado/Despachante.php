<?php

namespace App\Modules\Operacao\Legado;

use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Legado\Acoes\Agendamentos;
use App\Modules\Operacao\Legado\Acoes\Base;
use App\Modules\Operacao\Legado\Acoes\Correcoes;
use App\Modules\Operacao\Legado\Acoes\Entradas;
use App\Modules\Operacao\Legado\Acoes\Estoque;
use App\Modules\Operacao\Legado\Acoes\Exames;
use App\Modules\Operacao\Legado\Acoes\Orcamentos;
use App\Modules\Operacao\Legado\Acoes\Painel;
use App\Modules\Operacao\Legado\Acoes\Saidas;
use App\Shared\Support\Transaction;

/**
 * Porta de entrada do Op.callApi(acao, dados) das telas copiadas (ADR 0012).
 * Cada ação tem a classe que a executa e a permissão exigida; sem permissão própria,
 * basta ter acesso ao painel. Ação que não está aqui ainda não foi copiada.
 */
final readonly class Despachante
{
    /** @var array<string, array{0: class-string, 1: string|list<string>|null}> permissão: nenhuma, uma, ou qualquer uma da lista */
    public const ACOES = [
        // MC01: hub e Configurações.
        'listarServicos' => [Base::class, null],
        'servicoAdicionarItem' => [Base::class, 'operacao.configuracoes.manage'],
        'servicoRemoverItem' => [Base::class, 'operacao.configuracoes.manage'],
        'servicoRenomearItem' => [Base::class, 'operacao.configuracoes.manage'],
        'listarCatalogoDespesa' => [Base::class, null],
        'cadastrarCategoriaDespesa' => [Base::class, 'operacao.configuracoes.manage'],
        'atualizarCategoriaDespesa' => [Base::class, 'operacao.configuracoes.manage'],
        'removerCategoriaDespesa' => [Base::class, 'operacao.configuracoes.manage'],
        'cadastrarSubcategoriaDespesa' => [Base::class, 'operacao.configuracoes.manage'],
        'atualizarSubcategoriaDespesa' => [Base::class, 'operacao.configuracoes.manage'],
        'removerSubcategoriaDespesa' => [Base::class, 'operacao.configuracoes.manage'],
        'getConfig' => [Base::class, null],
        'setConfig' => [Base::class, 'operacao.configuracoes.manage'],
        // MC02: Agendamentos. No legado quem agenda também lança o pagamento da consulta.
        'listarPacientes' => [Agendamentos::class, ['operacao.agendamentos.view', 'operacao.orcamentos.view', 'operacao.entradas.view', 'operacao.exames.view', 'operacao.painel_central.view']],
        'cadastrarPaciente' => [Agendamentos::class, ['operacao.agendamentos.view', 'operacao.orcamentos.view', 'operacao.entradas.view', 'operacao.exames.view']],
        'removerPaciente' => [Agendamentos::class, ['operacao.agendamentos.view', 'operacao.orcamentos.view', 'operacao.entradas.view', 'operacao.exames.view']],
        'listarAgendamentos' => [Agendamentos::class, ['operacao.agendamentos.view', 'operacao.entradas.view', 'operacao.painel_central.view', 'operacao.resumo_financeiro.view']],
        'novaConsulta' => [Agendamentos::class, ['operacao.agendamentos.view', 'operacao.entradas.view', 'operacao.painel_central.view']],
        'atualizarAgendamento' => [Agendamentos::class, ['operacao.agendamentos.view', 'operacao.entradas.view', 'operacao.painel_central.view']],
        'recebimento' => [Agendamentos::class, ['operacao.agendamentos.view', 'operacao.entradas.view', 'operacao.painel_central.view']],
        'removerRecebimento' => [Agendamentos::class, ['operacao.agendamentos.view', 'operacao.entradas.view', 'operacao.painel_central.view']],
        // MC03: Orçamentos e Orçamentos em Aberto. A tela de Orçamentos também fecha e desfaz.
        'orcamento' => [Orcamentos::class, ['operacao.orcamentos.view', 'operacao.entradas.view', 'operacao.painel_central.view']],
        'listarOrcamentosAbertos' => [Orcamentos::class, 'operacao.orcamentos_abertos.view'],
        'atualizarStatusOrcamento' => [Orcamentos::class, ['operacao.orcamentos.view', 'operacao.orcamentos_abertos.view', 'operacao.entradas.view', 'operacao.painel_central.view']],
        'removerOrcamento' => [Orcamentos::class, ['operacao.orcamentos.view', 'operacao.orcamentos_abertos.view', 'operacao.painel_central.view']],
        'listarFechamentos' => [Orcamentos::class, ['operacao.agendamentos.view', 'operacao.orcamentos_abertos.view', 'operacao.painel_central.view', 'operacao.entradas.view', 'operacao.resumo_financeiro.view']],
        // MC04: Entradas e Histórico de Entradas. Quem lança entrada também cria o serviço na hora (como no legado).
        'listarRecebimentos' => [Entradas::class, ['operacao.entradas.view', 'operacao.painel_central.view', 'operacao.resumo_financeiro.view']],
        'atualizarRecebimento' => [Entradas::class, ['operacao.entradas.view', 'operacao.painel_central.view']],
        'confirmarRecebimento' => [Entradas::class, 'operacao.entradas.view'],
        'listarServicosPaciente' => [Entradas::class, 'operacao.entradas.view'],
        'listarServicosIndex' => [Entradas::class, 'operacao.entradas.view'],
        'atualizarFechamento' => [Entradas::class, ['operacao.entradas.view', 'operacao.painel_central.view']],
        'vendaProduto' => [Entradas::class, ['operacao.entradas.view', 'operacao.painel_central.view']],
        'listarVendaProdutos' => [Entradas::class, ['operacao.entradas.view', 'operacao.painel_central.view', 'operacao.resumo_financeiro.view']],
        'atualizarVendaProduto' => [Entradas::class, ['operacao.entradas.view', 'operacao.painel_central.view']],
        // MC05: Saídas, Histórico de Saídas e Despesas Fixas (todas da tela Saídas).
        'despesa' => [Saidas::class, 'operacao.saidas.view'],
        'listarDespesas' => [Saidas::class, ['operacao.saidas.view', 'operacao.resumo_financeiro.view']],
        'atualizarDespesa' => [Saidas::class, 'operacao.saidas.view'],
        'removerDespesa' => [Saidas::class, 'operacao.saidas.view'],
        'antecipacao' => [Saidas::class, 'operacao.saidas.view'],
        'listarDespesasFixas' => [Saidas::class, 'operacao.saidas.view'],
        'cadastrarDespesaFixa' => [Saidas::class, 'operacao.saidas.view'],
        'atualizarDespesaFixa' => [Saidas::class, 'operacao.saidas.view'],
        'removerDespesaFixa' => [Saidas::class, 'operacao.saidas.view'],
        'gerarPendentesDespesasFixas' => [Saidas::class, 'operacao.saidas.view'],
        'listarBeneficiarios' => [Saidas::class, 'operacao.saidas.view'],
        'cadastrarBeneficiario' => [Saidas::class, 'operacao.saidas.view'],
        'atualizarBeneficiario' => [Saidas::class, 'operacao.saidas.view'],
        'removerBeneficiario' => [Saidas::class, 'operacao.saidas.view'],
        // MC06: Exames e Histórico Laboratório.
        'laboratorio' => [Exames::class, 'operacao.exames.view'],
        'listarLaboratorios' => [Exames::class, 'operacao.exames.view'],
        'atualizarLaboratorio' => [Exames::class, 'operacao.exames.view'],
        'removerLaboratorio' => [Exames::class, 'operacao.exames.view'],
        // MC07: Baixa de estoque (estoque) e Estoque por lotes (estoque_lotes). O badge do hub é visto por todos do painel.
        'alertasEstoque' => [Estoque::class, null],
        'listarCatalogoEstoque' => [Estoque::class, ['operacao.estoque.view', 'operacao.estoque_lotes.view']],
        'listarSaldoEstoque' => [Estoque::class, ['operacao.estoque.view', 'operacao.estoque_lotes.view']],
        'aplicarInjetavel' => [Estoque::class, 'operacao.estoque.view'],
        'cadastrarProdutoEstoque' => [Estoque::class, 'operacao.estoque_lotes.view'],
        'atualizarProdutoEstoque' => [Estoque::class, 'operacao.estoque_lotes.view'],
        'removerProdutoEstoque' => [Estoque::class, 'operacao.estoque_lotes.view'],
        'entrarEstoque' => [Estoque::class, 'operacao.estoque_lotes.view'],
        'saidaEstoque' => [Estoque::class, 'operacao.estoque_lotes.view'],
        // MC08a: Painel Central (leitura, ficha completa, alertas, ajustes e exclusões).
        'fichaPaciente' => [Painel::class, 'operacao.painel_central.view'],
        'listarOrcamentosFechadosSemFechamento' => [Painel::class, 'operacao.painel_central.view'],
        'listarServicosComExcesso' => [Painel::class, 'operacao.painel_central.view'],
        'removerAgendamento' => [Painel::class, 'operacao.painel_central.view'],
        'removerFechamento' => [Painel::class, 'operacao.painel_central.view'],
        'removerVendaProduto' => [Painel::class, 'operacao.painel_central.view'],
        'ajustarValorServico' => [Painel::class, 'operacao.painel_central.view'],
        'reabrirOrcamento' => [Painel::class, 'operacao.painel_central.view'],
        // MC08b: correções do Painel Central que movem dinheiro entre serviços (tudo numa transação).
        'moverConsultaParaFechamento' => [Correcoes::class, 'operacao.painel_central.view'],
        'moverFechamento' => [Correcoes::class, 'operacao.painel_central.view'],
        'moverProdutoPara' => [Correcoes::class, 'operacao.painel_central.view'],
        'separarExcessoEmNovoServico' => [Correcoes::class, 'operacao.painel_central.view'],
        'cancelarFechamentoComReembolso' => [Correcoes::class, 'operacao.painel_central.view'],
        // MC09: o Resumo Financeiro só lê (listarRecebimentos, listarDespesas, listarAgendamentos, listarFechamentos, listarVendaProdutos).
    ];

    public function __construct(private AccessResolver $access, private PaginaLegado $pagina) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function executar(User $user, string $acao, array $dados): array
    {
        [$classe, $permissao] = self::ACOES[$acao] ?? throw new AcaoRecusada('Ação ainda não disponível no sistema: '.$acao);

        $pode = $permissao === null || array_filter((array) $permissao, fn (string $p): bool => $this->access->allows($user, $p)) !== [];
        if (! $this->pagina->temAcesso($user) || ! $pode) {
            throw new AcaoRecusada('Você não tem permissão para isso.', 403);
        }

        $handler = app($classe);

        /** @var array<string, mixed> */
        return Transaction::run(fn (): mixed => $handler->{$acao}($dados));
    }
}
