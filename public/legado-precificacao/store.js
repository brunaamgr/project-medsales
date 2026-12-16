'use strict';
// Estado inicial. Em produção havia uma cópia de tudo no localStorage; aqui os dados só existem no servidor (ADR 0021).

function uid() {
  return 'id-' + Date.now().toString(36) + '-' + Math.floor(Math.random() * 1e6).toString(36);
}

function defaultState() {
  return {
    version: 3,
    custosFixos: {
      // Lista editável de itens de estrutura
      estrutura: [
        'Aluguel','Condomínio','IPTU','Energia elétrica','Água','Internet','Telefonia',
        'Sistemas (ERP/CRM/prontuário)','Marketing fixo','Contabilidade','Limpeza',
        'Segurança','Seguro','Manutenção','Outros'
      ].map(nome => ({ id: uid(), nome, valor: '' })),
      capacidade: { salas: '', diasMes: '', horasDia: '', ocupacao: '' }
    },
    profissionais: [],
    tiposServico: ['Consulta','Protocolo','Procedimento','Cirurgia','Exame','Retorno','Pacote'], // UI: "Categorias de serviço"
    produtoCategorias: ['Injetáveis','Preenchedores','Descartáveis','Medicamentos','Antissépticos','Materiais'],
    produtoSubcategorias: [],
    // Produto = medicamento com 1+ dosagens (variações):
    // {id, nome, categoria, subcategoria, controlado:bool, unidade,
    //  variacoes:[{id, dosagem, quantidadeEmbalagem, custoEmbalagem}]}
    // valor por unidade = custoEmbalagem / quantidadeEmbalagem
    produtos: [],
    custosVariaveis: {
      maquinetas: [],   // {id, nome, debito, creditoVista, parcelas:[{id, de, ate, taxa}]}
      impostos: [],
      outros: [],       // {id, nome, tipo:'fixo'|'percentual', valor} — atrelados aos serviços
      comissoes: [],     // {id, area, forma:'percentualVenda'|'fixo', valor, impostoComissao, considerarPrecificacao}: comissao por area (Plano 2A)
      gratificacoes: [], // {id, area, forma:'percentualVenda'|'fixo', valor, considerarPrecificacao}: gratificacao por area (sem imposto)
    },
    servicos: [],     // {id, nome, categoria, profissionais:[{profissionalId,tempo}], tempoEstrutura, produtos:[{produtoId,variacaoId,quantidade}], impostosIds:[], outrosIds:[]}
    protocolos: [],   // {id, nome, duracao, servicos:[{servicoId,vezes}], produtos:[{produtoId,variacaoId,quantidade}]}
    programas: [],    // {id, nome, duracao, servicos:[{servicoId,vezes}], protocolos:[{protocoloId,vezes}], produtos:[{produtoId,variacaoId,quantidade}]}
    precificacoes: [], // {id, tipo:'protocolo'|'programa', refId, refNome, modo, metaValor, cartao:{maquinetaId,forma,parcelaId}, resultado, salvoEm}
    pessoasIndiretas: [],
    perfisEncargos: [],   // {id, nome, itens:[{nome, perc}]} — encargos de folha reutilizáveis
    ativos: [],
    servicosDespesas: [],
    horasFaturaveis: '',
    diasProdutivos: '',
    horasProdutivasDia: '',
  };
}

const Store = { uid, defaultState };
if (typeof module !== 'undefined' && module.exports) {
  module.exports = Store;
} else {
  (typeof globalThis !== 'undefined' ? globalThis : this).Store = Store;
}
