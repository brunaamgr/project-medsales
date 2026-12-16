<?php

namespace App\Modules\Operacao\Pinhabel\Legado;

use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Auditoria;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\CatalogoDespesas;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Catalogos;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Cirurgias;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Consultas;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Despesas;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Entradas;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Estoque;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Injetaveis;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Pacientes;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\PainelCentral;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\PainelCirurgico;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Pessoas;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Saidas;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Temperaturas;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Vendas;
use App\Shared\Support\Transaction;

/**
 * Porta de entrada do Op.callApi(acao, dados) das telas copiadas da Pinhabel (ADR 0015).
 * Cada ação tem a classe que a executa e a permissão exigida (nenhuma, uma ou qualquer uma da lista);
 * a lista cresce a cada card (PB02 em diante). Ação que não está aqui ainda não foi copiada.
 */
final readonly class Despachante
{
    private const CONFIG = 'operacao.pinhabel_configuracoes.manage';

    private const AGENDAMENTO = 'operacao.pinhabel_agendamento.view';

    private const AGENDA_CIRURGICA = 'operacao.pinhabel_agenda_cirurgica.view';

    private const FECHAMENTO = 'operacao.pinhabel_cirurgica.view';

    private const VENDA_PRODUTO = 'operacao.pinhabel_venda_produto.view';

    private const VENDA_PROTOCOLO = 'operacao.pinhabel_venda_protocolo.view';

    private const INJETAVEIS = 'operacao.pinhabel_injetaveis.view';

    private const ESTOQUE_INJETAVEIS = 'operacao.pinhabel_estoque_injetaveis.view';

    private const ENTRADAS = 'operacao.pinhabel_entradas.view';

    private const HISTORICO_ENTRADAS = 'operacao.pinhabel_historico_entradas.view';

    private const SAIDAS = 'operacao.pinhabel_saidas.view';

    private const HISTORICO_SAIDAS = 'operacao.pinhabel_historico_saidas.view';

    /** Painel Central (PB09): cirurgias, consultas, vendas e aplicações com pago e em aberto. */
    private const PAGAMENTOS = 'operacao.pinhabel_pagamentos.view';

    /** Painel cirúrgico (PB09): agenda das cirurgias da consultora e pedidos de cirurgia. */
    private const PAINEL_CIRURGICO = 'operacao.pinhabel_painel_cirurgico.view';

    /** Solicitação Cirúrgica (PB15): o card dos pedidos no hub, para quem não tem o Painel cirúrgico. */
    private const SOLICITACAO = 'operacao.pinhabel_solicitacao_cirurgica.view';

    /** Agenda dos médicos (PB16): também para quem chega a ela pelo Calendário ou pelo Agendar Cirurgia. */
    private const AGENDA_MEDICOS = 'operacao.pinhabel_agenda_medicos.view';

    /** Telas que cadastram paciente na hora (campo paciente com "+ cadastrar"). */
    private const CADASTRAM_PACIENTE = [
        'operacao.pinhabel_agendamento.view', 'operacao.pinhabel_cirurgica.view', 'operacao.pinhabel_agenda_cirurgica.view',
        'operacao.pinhabel_venda_produto.view', 'operacao.pinhabel_venda_protocolo.view', 'operacao.pinhabel_injetaveis.view',
        'operacao.pinhabel_entradas.view',
    ];

    /** @var array<string, array{0: class-string, 1: string|list<string>|null}> */
    public const ACOES = [
        // PB02: catálogos da engrenagem (leitura para todas as telas; mudança só nas Configurações).
        'listarCatalogo' => [Catalogos::class, null],
        // Adicionar também vale para quem cadastra procedimento na Agenda Cirúrgica e produto no
        // Estoque de Produtos (Catalogos limita o tipo de cada tela).
        // Convênio também na Solicitação Cirúrgica (adicionar e remover).
        'catalogoAdicionarItem' => [Catalogos::class, [self::CONFIG, self::AGENDA_CIRURGICA, self::VENDA_PRODUTO, self::PAINEL_CIRURGICO, self::SOLICITACAO]],
        'catalogoRemoverItem' => [Catalogos::class, [self::CONFIG, self::PAINEL_CIRURGICO, self::SOLICITACAO]],
        'catalogoRenomearItem' => [Catalogos::class, self::CONFIG],
        'catalogoEditarProduto' => [Catalogos::class, self::CONFIG],
        'listarEmailsAgenda' => [Catalogos::class, null],
        'salvarEmailAgenda' => [Catalogos::class, self::CONFIG],
        'removerEmailAgenda' => [Catalogos::class, self::CONFIG],
        'listarCatalogoDespesa' => [CatalogoDespesas::class, null],
        'seedCatalogoDespesa' => [CatalogoDespesas::class, null],
        'cadastrarCategoriaDespesa' => [CatalogoDespesas::class, self::CONFIG],
        'atualizarCategoriaDespesa' => [CatalogoDespesas::class, self::CONFIG],
        'removerCategoriaDespesa' => [CatalogoDespesas::class, self::CONFIG],
        'cadastrarSubcategoriaDespesa' => [CatalogoDespesas::class, self::CONFIG],
        'atualizarSubcategoriaDespesa' => [CatalogoDespesas::class, self::CONFIG],
        'removerSubcategoriaDespesa' => [CatalogoDespesas::class, self::CONFIG],
        // PB02: pacientes.
        'listarPacientes' => [Pacientes::class, null],
        'cadastrarPaciente' => [Pacientes::class, self::CADASTRAM_PACIENTE],
        // PB02: operadoras (consultora e painel de Gestão; Equipe e Perfis cuidam do resto).
        'listarOperadores' => [Pessoas::class, null],
        'adminListarOperadores' => [Pessoas::class, self::CONFIG],
        // PB10: Auditoria (só quem tem as Configurações, como o admin da ponte).
        'listarAcoes' => [Auditoria::class, self::CONFIG],
        'adminUpsertOperador' => [Pessoas::class, self::CONFIG],
        // PB03: nova consulta (e a entrada da reserva paga).
        'novaConsulta' => [Consultas::class, self::AGENDAMENTO],
        'buscarConsultasPaciente' => [Consultas::class, self::AGENDAMENTO],
        // PB04: agendar e fechar cirurgia (reserva no caixa e parcelas do cartão).
        'agendarCirurgia' => [Cirurgias::class, self::AGENDA_CIRURGICA],
        'buscarCirurgiaDoPaciente' => [Cirurgias::class, self::AGENDA_CIRURGICA],
        'buscarTelefonePaciente' => [Pacientes::class, self::AGENDA_CIRURGICA],
        'fecharCirurgia' => [Cirurgias::class, self::FECHAMENTO],
        'buscarCirurgiasPaciente' => [Cirurgias::class, self::FECHAMENTO],
        'buscarConsultoraDoPaciente' => [Pacientes::class, self::FECHAMENTO],
        // PB05: vendas de produto e protocolo; estoque de produtos (abre pelo relógio da Venda de Produto).
        'vendaProduto' => [Vendas::class, self::VENDA_PRODUTO],
        'vendaServico' => [Vendas::class, self::VENDA_PROTOCOLO],
        'listarEstoque' => [Estoque::class, self::VENDA_PRODUTO],
        'listarMovimentosEstoque' => [Estoque::class, self::VENDA_PRODUTO],
        'listarNumeracoesProduto' => [Estoque::class, self::VENDA_PRODUTO],
        'registrarCompraEstoque' => [Estoque::class, self::VENDA_PRODUTO],
        'listarCompras' => [Estoque::class, self::VENDA_PRODUTO],
        'atualizarCompraEstoque' => [Estoque::class, self::VENDA_PRODUTO],
        'excluirCompraEstoque' => [Estoque::class, self::VENDA_PRODUTO],
        'listarLogCompra' => [Estoque::class, self::VENDA_PRODUTO],
        // PB06: injetáveis (aplicação, venda de caneta, temperatura) e o estoque por lote (relógio).
        'listarProdutosMounjaro' => [Injetaveis::class, [self::INJETAVEIS, self::ESTOQUE_INJETAVEIS]],
        'listarLotesMounjaro' => [Injetaveis::class, [self::INJETAVEIS, self::ESTOQUE_INJETAVEIS]],
        'aplicarMounjaro' => [Injetaveis::class, self::INJETAVEIS],
        'vendaInjetavel' => [Injetaveis::class, self::INJETAVEIS],
        'listarTemperaturas' => [Temperaturas::class, self::INJETAVEIS],
        'registrarTemperatura' => [Temperaturas::class, self::INJETAVEIS],
        // Corrigir leitura: além da tela, só a gestão (Temperaturas confere).
        'atualizarTemperatura' => [Temperaturas::class, self::INJETAVEIS],
        'cadastrarProdutoMounjaro' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        'atualizarProdutoMounjaro' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        'excluirProdutoMounjaro' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        'registrarEntradaLote' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        'atualizarLoteMounjaro' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        'excluirLoteMounjaro' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        'registrarMovimentoMounjaro' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        'listarMovimentosMounjaroLote' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        'atualizarMovimentoMounjaro' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        'excluirMovimentoMounjaro' => [Injetaveis::class, self::ESTOQUE_INJETAVEIS],
        // PB07: lançar entrada (com o que a paciente ainda deve) e o histórico (relógio): editar, cancelar, auditar.
        'recebimento' => [Entradas::class, self::ENTRADAS],
        'cirurgiasEmAbertoPaciente' => [Entradas::class, self::ENTRADAS],
        'consultasEmAbertoPaciente' => [Entradas::class, self::ENTRADAS],
        'listarEntradas' => [Entradas::class, self::HISTORICO_ENTRADAS],
        'atualizarEntrada' => [Entradas::class, self::HISTORICO_ENTRADAS],
        'cancelarEntrada' => [Entradas::class, self::HISTORICO_ENTRADAS],
        'auditarInconsistencias' => [Entradas::class, self::HISTORICO_ENTRADAS],
        // PB08: saídas, beneficiários e despesas fixas (a tela das fixas é da Saídas); histórico pelo relógio.
        'despesa' => [Saidas::class, self::SAIDAS],
        'listarBeneficiarios' => [Despesas::class, self::SAIDAS],
        'cadastrarBeneficiario' => [Despesas::class, self::SAIDAS],
        'atualizarBeneficiario' => [Despesas::class, self::SAIDAS],
        'removerBeneficiario' => [Despesas::class, self::SAIDAS],
        'finalizarBeneficiario' => [Despesas::class, self::SAIDAS],
        'listarDespesasFixas' => [Despesas::class, self::SAIDAS],
        'cadastrarDespesaFixa' => [Despesas::class, self::SAIDAS],
        'atualizarDespesaFixa' => [Despesas::class, self::SAIDAS],
        'removerDespesaFixa' => [Despesas::class, self::SAIDAS],
        'gerarPendentesDespesasFixas' => [Despesas::class, self::SAIDAS],
        'listarSaidas' => [Saidas::class, self::HISTORICO_SAIDAS],
        'atualizarSaida' => [Saidas::class, self::HISTORICO_SAIDAS],
        'cancelarSaida' => [Saidas::class, self::HISTORICO_SAIDAS],
        // PB09: Painel Central (o relógio dele, o Resumo financeiro, usa listarEntradas e listarSaidas).
        'listarControlePagamentos' => [PainelCentral::class, self::PAGAMENTOS],
        'listarControlePagamentosConsultas' => [PainelCentral::class, self::PAGAMENTOS],
        'financeiroDaReferencia' => [PainelCentral::class, self::PAGAMENTOS],
        'listarVendasProduto' => [PainelCentral::class, self::PAGAMENTOS],
        'listarVendasProtocolo' => [PainelCentral::class, self::PAGAMENTOS],
        'listarAplicacoesMounjaro' => [PainelCentral::class, self::PAGAMENTOS],
        'atualizarVendaProduto' => [PainelCentral::class, self::PAGAMENTOS],
        'cancelarVendaProduto' => [PainelCentral::class, self::PAGAMENTOS],
        'atualizarVendaProtocolo' => [PainelCentral::class, self::PAGAMENTOS],
        'cancelarVendaProtocolo' => [PainelCentral::class, self::PAGAMENTOS],
        'atualizarAplicacaoMounjaro' => [PainelCentral::class, self::PAGAMENTOS],
        'cancelarAplicacaoMounjaro' => [PainelCentral::class, self::PAGAMENTOS],
        'buscarAgendamentoLigado' => [Cirurgias::class, self::PAGAMENTOS],
        'atualizarCirurgia' => [Cirurgias::class, self::PAGAMENTOS],
        'cancelarCirurgia' => [Cirurgias::class, self::PAGAMENTOS],
        'atualizarConsulta' => [Consultas::class, self::PAGAMENTOS],
        'cancelarConsulta' => [Consultas::class, self::PAGAMENTOS],
        // PB16: Agenda dos médicos, só leitura.
        'listarAgendaMedicos' => [PainelCirurgico::class, [self::AGENDA_MEDICOS, self::PAINEL_CIRURGICO, self::AGENDA_CIRURGICA]],
        // PB09: Painel cirúrgico (os pedidos também aparecem no Painel Central).
        'listarAgendaConsultora' => [PainelCirurgico::class, self::PAINEL_CIRURGICO],
        'atualizarPelaAgenda' => [PainelCirurgico::class, self::PAINEL_CIRURGICO],
        'cancelarPelaAgenda' => [PainelCirurgico::class, self::PAINEL_CIRURGICO],
        'listarPedidosCirurgia' => [PainelCirurgico::class, [self::PAGAMENTOS, self::PAINEL_CIRURGICO, self::SOLICITACAO]],
        'criarPedidoCirurgia' => [PainelCirurgico::class, [self::PAINEL_CIRURGICO, self::SOLICITACAO]],
        'atualizarPedidoCirurgia' => [PainelCirurgico::class, [self::PAINEL_CIRURGICO, self::SOLICITACAO]],
    ];

    public function __construct(private AccessResolver $access, private PaginaLegado $pagina) {}

    /**
     * Ações já copiadas (a lista cresce a cada card).
     *
     * @return array<string, array{0: class-string, 1: string|list<string>|null}>
     */
    public static function acoes(): array
    {
        return self::ACOES;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function executar(User $user, string $acao, array $dados): array
    {
        if (! $this->pagina->temAcesso($user)) {
            throw new AcaoRecusada('Você não tem permissão para isso.', 403);
        }

        [$classe, $permissao] = self::acoes()[$acao] ?? throw new AcaoRecusada('Ação ainda não disponível no sistema: '.$acao);

        $pode = $permissao === null
            ? ! $this->pagina->soConsulta($user)
            : array_filter((array) $permissao, fn (string $p): bool => $this->access->allows($user, $p)) !== [];
        if (! $pode) {
            throw new AcaoRecusada('Você não tem permissão para isso.', 403);
        }

        $handler = app($classe);

        /** @var array<string, mixed> $resultado */
        $resultado = Transaction::run(fn (): mixed => $handler->{$acao}($dados));

        // PB11: o envio ao Google Agenda sai depois de gravar, e o resultado vai na resposta.
        return app(GoogleAgenda::class)->concluir($resultado);
    }
}
