'use strict';
// Motor de precificação — puro, sem DOM. Testável em Node e usado no navegador.

// (funções entram nas próximas tasks)

// Aceita número BR ("1.500,00", "12,5", "R$ 1.234,56") e também ponto-decimal
// ("2321.29", como os campos type=number gravam). Regra: se houver vírgula, ela é o
// decimal e os pontos são milhar; sem vírgula, o ponto é decimal (parseFloat normal).
function num(v) {
  if (typeof v === 'number') return isNaN(v) ? 0 : v;
  let s = String(v == null ? '' : v).trim();
  if (!s) return 0;
  s = s.replace(/[^0-9.,-]/g, '');           // tira R$, espaços, letras
  if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
  const n = parseFloat(s);
  return isNaN(n) ? 0 : n;
}

function somaCustosFixos(estrutura) {
  if (Array.isArray(estrutura)) return estrutura.reduce((s, item) => s + num(item.valor), 0);
  return Object.values(estrutura || {}).reduce((s, v) => s + num(v), 0);
}

function custoMinutoEstrutura(custosFixos) {
  const cf = custosFixos || {};
  const cap = cf.capacidade || {};
  const ocupPct = (cap.ocupacao === '' || cap.ocupacao == null) ? 100 : num(cap.ocupacao);
  const minutosMes = num(cap.salas) * num(cap.diasMes) * num(cap.horasDia) * 60 * (ocupPct / 100);
  if (minutosMes <= 0) return 0;
  return somaCustosFixos(cf.estrutura) / minutosMes;
}

// Soma o total % de um perfil de encargos ({ itens:[{ perc }] }).
function totalPercPerfilEncargos(perfil) {
  if (!perfil || !Array.isArray(perfil.itens)) return 0;
  return perfil.itens.reduce((s, it) => s + num(it && it.perc), 0);
}
// Encargos em R$ do profissional. Se o campo `encargos` marca um perfil
// ('perfil:<id>'), calcula salario × total% do perfil; senão usa o valor manual.
function encargosDoProfissional(prof, state) {
  const p = prof || {};
  const raw = String(p.encargos == null ? '' : p.encargos);
  const m = raw.match(/^perfil:(.+)$/);
  if (m) {
    const perfil = (((state || {}).perfisEncargos) || []).find(x => String(x.id) === m[1]);
    return perfil ? num(p.salario) * totalPercPerfilEncargos(perfil) / 100 : 0;
  }
  return num(p.encargos);
}
function custoMinutoProfissional(prof, state) {
  const p = prof || {};
  const minutosMes = num(p.horasMes) * 60;
  if (minutosMes <= 0) return 0;
  return (num(p.salario) + encargosDoProfissional(p, state) + num(p.beneficios)) / minutosMes;
}

// Custo mensal de um ativo (carro, maquina, equipamento, mobiliario): depreciacao
// linear ((aquisicao - residual) / vida util em meses) + custos recorrentes mensais.
function custoMensalAtivo(a) {
  const x = a || {};
  const vida = num(x.vidaUtilMeses);
  const deprec = vida > 0 ? Math.max(0, num(x.valorAquisicao) - num(x.valorResidual)) / vida : 0;
  // Custos recorrentes nomeados [{nome, valor}]: "Custos fixos do ativo" (custosFixosItens)
  // e "Custos de uso" (custosUsoItens). Campos/listas legados (manutencaoMensal,
  // seguroMensal, licencasMensal, outrosRecorrentes, outrosItens) somam para retrocompat.
  const somaItens = arr => (arr || []).reduce((s, it) => s + num(it.valor), 0);
  const recorrentes = num(x.manutencaoMensal) + num(x.seguroMensal) + num(x.licencasMensal) + num(x.outrosRecorrentes)
    + somaItens(x.outrosItens) + somaItens(x.custosFixosItens) + somaItens(x.custosUsoItens);
  return deprec + recorrentes;
}

// Custo operacional total: soma a folha (salario+encargos+beneficios) de todos os
// profissionais e divide pelas horas/minutos deles. Producao (folha e horas zeradas)
// nao entra. Retorna { mes, hora, minuto } (medias por hora/minuto trabalhado).
function custoOperacionalTotal(state) {
  const s = state || {};
  let folha = 0, horas = 0;
  (s.profissionais || []).forEach(p => {
    folha += num(p.salario) + encargosDoProfissional(p, s) + num(p.beneficios);
    horas += num(p.horasMes);
  });
  const minutos = horas * 60;
  return { mes: folha, hora: horas > 0 ? folha / horas : 0, minuto: minutos > 0 ? folha / minutos : 0 };
}

function custoIndiretoPorMinuto(state) {
  const s = state || {};
  // Custo de cada pessoa: custoMensal (modelo Plano 1) OU a folha (salario+encargos+
  // beneficios), o que estiver preenchido. Ativos entram pelo custo mensal (depreciacao
  // + recorrentes). Horas faturaveis: campo direto (Plano 1) OU dias x horas/dia.
  const totalPessoas = (s.pessoasIndiretas || []).reduce((a, p) => {
    const cm = num(p.custoMensal);
    return a + (cm > 0 ? cm : (num(p.salario) + encargosDoProfissional(p, s) + num(p.beneficios)));
  }, 0);
  const totalAtivos = (s.ativos || []).reduce((a, at) => a + custoMensalAtivo(at), 0);
  const totalServDesp = (s.servicosDespesas || []).reduce((a, sd) => a + num(sd.valor), 0);
  const totalMes = totalPessoas + totalAtivos + totalServDesp;
  const horas = num(s.horasFaturaveis) > 0 ? num(s.horasFaturaveis) : (num(s.diasProdutivos) * num(s.horasProdutivasDia));
  const minutos = horas * 60;
  if (minutos <= 0) return 0;
  return totalMes / minutos;
}

// Profissionais de um serviço, com o tempo(min) de cada um. Retrocompatível com
// o modelo antigo (profissionaisIds + um tempoMedio compartilhado).
function profissionaisDoServico(serv) {
  const s = serv || {};
  if (Array.isArray(s.profissionais) && s.profissionais.length) {
    // tempo pode vir como valor único (pp.tempo) ou como várias funções que SOMAM
    // (pp.tempos = [{funcao, tempo}]) — usado nas cirurgias (ex.: consultas + ato).
    return s.profissionais.map(pp => ({
      profissionalId: pp.profissionalId,
      tempo: (Array.isArray(pp.tempos) && pp.tempos.length)
        ? pp.tempos.reduce((a, t) => a + num(t.tempo), 0)
        : num(pp.tempo),
    }));
  }
  const t = num(s.tempoMedio);
  return (s.profissionaisIds || []).map(id => ({ profissionalId: id, tempo: t }));
}

// Tempo de ocupação da sala/estrutura. Prioridade:
// 1) campo explícito `tempoEstrutura` (min) preenchido no serviço;
// 2) senão, o MAIOR tempo entre os profissionais (assume trabalho em paralelo);
// 3) fallback ao tempoMedio antigo.
function tempoEstruturaServico(serv) {
  const s = serv || {};
  if (s.tempoEstrutura != null && String(s.tempoEstrutura).trim() !== '') return num(s.tempoEstrutura);
  const ps = profissionaisDoServico(s);
  const mx = ps.reduce((m, p) => Math.max(m, num(p.tempo)), 0);
  return mx > 0 ? mx : num(s.tempoMedio);
}

function comissoesProfissionais(protocolo, state) {
  let fixo = 0, percVenda = 0;
  const percSeen = new Set();
  (protocolo.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv) return;
    const cat = serv.categoria || '';
    const vezes = num(linha.vezes) > 0 ? num(linha.vezes) : 1;
    profissionaisDoServico(serv).forEach(pp => {
      const pid = pp.profissionalId;
      const prof = (state.profissionais || []).find(p => p.id === pid);
      if (!prof || prof.recebeComissao !== 'sim') return;
      (prof.regrasComissao || []).forEach(regra => {
        if (regra.considerarPrecificacao !== 'sim') return;
        if (!regra.tipoServico || regra.tipoServico !== cat) return;
        const val = num(regra.valor);
        if (regra.forma === 'fixo') fixo += val * vezes;
        else if (regra.forma === 'percentualVenda') {
          const key = pid + '|' + cat;
          if (!percSeen.has(key)) { percSeen.add(key); percVenda += val; }
        }
      });
    });
  });
  return { fixo, percVenda };
}

// Comissão pela CATEGORIA do que está sendo vendido (Consulta/Protocolo/
// Acompanhamento/Suplementos), somando as regras de TODOS os profissionais que
// têm comissão naquela categoria. Incide sobre o valor de VENDA (percVenda entra
// em `v`; fixo entra no custo). É o modelo usado na precificação (comissão =
// % sobre a venda, não sobre o custo).
function comissoesPorCategoria(categoria, state) {
  let fixo = 0, percVenda = 0;
  const cat = categoria || '';
  if (!cat) return { fixo, percVenda };
  const percSeen = new Set();
  (state.profissionais || []).forEach(prof => {
    if (!prof || prof.recebeComissao !== 'sim') return;
    (prof.regrasComissao || []).forEach(regra => {
      if (regra.considerarPrecificacao !== 'sim') return;
      if (!regra.tipoServico || regra.tipoServico !== cat) return;
      const val = num(regra.valor);
      if (regra.forma === 'fixo') fixo += val;
      else if (regra.forma === 'percentualVenda') {
        const key = prof.id + '|' + cat;
        if (!percSeen.has(key)) { percSeen.add(key); percVenda += val; }
      }
    });
  });
  return { fixo, percVenda };
}

// IDs das regras selecionadas para um profissional no serviço. Aceita MÚLTIPLAS
// (campoArr, ex.: regraComissaoIds) e é retrocompatível com a seleção única antiga
// (campoSingle, ex.: regraComissaoId).
function _idsSelecionados(pp, campoArr, campoSingle) {
  const arr = pp && pp[campoArr];
  if (Array.isArray(arr)) return arr.filter(Boolean);
  const s = pp && pp[campoSingle];
  return s ? [s] : [];
}

// Comissão dirigida pelos profissionais ATRIBUÍDOS a cada serviço, por UMA OU MAIS
// regras selecionadas ali (pp.regraComissaoIds). Substitui o modelo global-por-
// categoria: só entra quem está no serviço, com as regras escolhidas.
// % da venda entra em `v` (percVenda); valor fixo entra no custo (fixo × vezes).
function comissoesSelecionadasServico(protocolo, state) {
  let fixo = 0, percVenda = 0;
  const percSeen = new Set();
  (protocolo.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv || !Array.isArray(serv.profissionais)) return;
    const vezes = num(linha.vezes) > 0 ? num(linha.vezes) : 1;
    serv.profissionais.forEach(pp => {
      const prof = (state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (!prof || prof.recebeComissao !== 'sim') return;
      _idsSelecionados(pp, 'regraComissaoIds', 'regraComissaoId').forEach(rid => {
        const regra = (prof.regrasComissao || []).find(r => r.id === rid);
        // Sem regra, ou regra marcada para NÃO entrar na precificação → ignora.
        if (!regra || regra.considerarPrecificacao !== 'sim') return;
        // Imposto SOBRE a comissão: o preço cobre a comissão + o imposto dela (gross-up).
        const fator = 1 + num(regra.impostoComissao) / 100;
        const val = num(regra.valor) * fator;
        if (regra.forma === 'fixo') fixo += val * vezes;
        else if (regra.forma === 'percentualVenda') {
          const key = prof.id + '|' + regra.id;
          if (!percSeen.has(key)) { percSeen.add(key); percVenda += val; }
        }
      });
    });
  });
  return { fixo, percVenda };
}

// Comissao POR AREA: regras globais (state.custosVariaveis.comissoes) marcadas no
// servico (serv.comissoesAreaIds). Substitui o caminho por profissional. Cada regra:
// % da venda entra em `v` (percVenda, 1x por regra) OU R$ fixo entra no custo (x vezes).
// impostoComissao faz gross-up (o preco cobre a comissao + o imposto dela).
function comissoesDeAreaServico(protocolo, state) {
  const cv = state.custosVariaveis || {};
  let fixo = 0, percVenda = 0;
  const percSeen = new Set();
  (protocolo.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv || !Array.isArray(serv.comissoesAreaIds)) return;
    const vezes = num(linha.vezes) > 0 ? num(linha.vezes) : 1;
    serv.comissoesAreaIds.forEach(rid => {
      const regra = (cv.comissoes || []).find(r => r.id === rid);
      if (!regra || regra.considerarPrecificacao !== 'sim') return;
      const val = num(regra.valor) * (1 + num(regra.impostoComissao) / 100);
      if (regra.forma === 'fixo') fixo += val * vezes;
      else if (regra.forma === 'percentualVenda') {
        if (!percSeen.has(regra.id)) { percSeen.add(regra.id); percVenda += val; }
      }
    });
  });
  return { fixo, percVenda };
}

// Gratificacao POR AREA: igual a comissao, porem SEM imposto (sem gross-up).
function gratificacoesDeAreaServico(protocolo, state) {
  const cv = state.custosVariaveis || {};
  let fixo = 0, percVenda = 0;
  const percSeen = new Set();
  (protocolo.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv || !Array.isArray(serv.gratificacoesAreaIds)) return;
    const vezes = num(linha.vezes) > 0 ? num(linha.vezes) : 1;
    serv.gratificacoesAreaIds.forEach(rid => {
      const regra = (cv.gratificacoes || []).find(r => r.id === rid);
      if (!regra || regra.considerarPrecificacao !== 'sim') return;
      const val = num(regra.valor);
      if (regra.forma === 'fixo') fixo += val * vezes;
      else if (regra.forma === 'percentualVenda') {
        if (!percSeen.has(regra.id)) { percSeen.add(regra.id); percVenda += val; }
      }
    });
  });
  return { fixo, percVenda };
}

// Detalhe (para exibicao) das comissoes/gratificacoes POR AREA marcadas no item.
// Retorna [{ area, forma, valor, impostoComissao, vezes, tipo:'comissao'|'gratificacao' }].
function payoutsAreaDetalhe(item, state) {
  const pd = planoDeItem(item, state);
  const cv = pd.state.custosVariaveis || {};
  const out = [];
  const coletar = (idsKey, rulesKey, tipo, comImposto) => {
    (pd.plano.servicos || []).forEach(l => {
      const serv = (pd.state.servicos || []).find(s => s.id === l.servicoId);
      if (!serv || !Array.isArray(serv[idsKey])) return;
      const vezes = num(l.vezes) > 0 ? num(l.vezes) : 1;
      serv[idsKey].forEach(rid => {
        const regra = (cv[rulesKey] || []).find(r => r.id === rid);
        if (!regra || regra.considerarPrecificacao !== 'sim') return;
        out.push({ area: regra.area, forma: regra.forma, valor: num(regra.valor), impostoComissao: comImposto ? num(regra.impostoComissao) : 0, vezes, tipo });
      });
    });
  };
  coletar('comissoesAreaIds', 'comissoes', 'comissao', true);
  coletar('gratificacoesAreaIds', 'gratificacoes', 'gratificacao', false);
  return out;
}

// Gratificação SELECIONADA (uma ou mais) por profissional no serviço. Igual à
// comissão, porém SEM imposto. Usa pp.regraGratificacaoIds em prof.regrasGratificacao.
function gratificacoesSelecionadasServico(protocolo, state) {
  let fixo = 0, percVenda = 0;
  const percSeen = new Set();
  (protocolo.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv || !Array.isArray(serv.profissionais)) return;
    const vezes = num(linha.vezes) > 0 ? num(linha.vezes) : 1;
    serv.profissionais.forEach(pp => {
      const prof = (state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (!prof) return;
      _idsSelecionados(pp, 'regraGratificacaoIds', 'regraGratificacaoId').forEach(rid => {
        const regra = (prof.regrasGratificacao || []).find(r => r.id === rid);
        if (!regra || regra.considerarPrecificacao !== 'sim') return;
        const val = num(regra.valor);
        if (regra.forma === 'fixo') fixo += val * vezes;
        else if (regra.forma === 'percentualVenda') {
          const key = prof.id + '|' + regra.id;
          if (!percSeen.has(key)) { percSeen.add(key); percVenda += val; }
        }
      });
    });
  });
  return { fixo, percVenda };
}

// Total de repasses (comissão + gratificação) selecionados nos serviços — o que o
// preço precisa cobrir além dos custos. É o que entra na precificação.
function payoutsSelecionados(protocolo, state) {
  const c = comissoesDeAreaServico(protocolo, state);
  const g = gratificacoesDeAreaServico(protocolo, state);
  return { fixo: c.fixo + g.fixo, percVenda: c.percVenda + g.percVenda };
}

// Mão de obra (folha) POR profissional, agregada nos serviços do item (× vezes).
// Para exibir "quanto cada pessoa custa" no simulador. A soma = b.pessoas (invariante).
// Retorna [{ profissionalId, custo }] apenas dos que têm custo/tempo.
function maoObraPorProfissional(item, state) {
  const pd = planoDeItem(item, state);
  const acc = {};
  (pd.plano.servicos || []).forEach(l => {
    const serv = (pd.state.servicos || []).find(s => s.id === l.servicoId);
    if (!serv) return;
    const vezes = num(l.vezes) > 0 ? num(l.vezes) : 1;
    profissionaisDoServico(serv).forEach(pp => {
      const prof = (state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (!prof) return;
      acc[pp.profissionalId] = (acc[pp.profissionalId] || 0) + custoMinutoProfissional(prof, state) * num(pp.tempo) * vezes;
    });
  });
  return Object.keys(acc).map(id => ({ profissionalId: id, custo: acc[id] }));
}

// Mão de obra DETALHADA por (serviço × profissional). Igual a maoObraPorProfissional,
// mas sem agregar por pessoa: numa Cirurgia, mostra o ato e cada consulta incluída em
// linhas separadas (especificado). `multi` indica que o item tem mais de um serviço
// (aí vale mostrar o nome do serviço). A soma = b.pessoas (mesma invariante).
function maoObraDetalhado(item, state) {
  const pd = planoDeItem(item, state);
  const out = [];
  const multi = (pd.plano.servicos || []).length > 1;
  (pd.plano.servicos || []).forEach(l => {
    const serv = (pd.state.servicos || []).find(s => s.id === l.servicoId);
    if (!serv) return;
    const vezes = num(l.vezes) > 0 ? num(l.vezes) : 1;
    profissionaisDoServico(serv).forEach(pp => {
      const prof = (pd.state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (!prof) return;
      const custo = custoMinutoProfissional(prof, pd.state) * num(pp.tempo) * vezes;
      if (!(custo > 0)) return;
      out.push({ profissionalId: prof.id, nome: prof.nome || '', servicoId: serv.id, servicoNome: serv.nome || '', vezes: vezes, multi: multi, custo: custo });
    });
  });
  return out;
}

// Comissão SELECIONADA por profissional (para exibição no simulador). Retorna
// [{ profissionalId, forma, valor, vezes }] — % fica em `valor` como percentual;
// `fixo` fica em `valor` como R$ por execução (multiplicar por `vezes` na exibição).
function comissaoPorProfissionalSelecionada(item, state) {
  const pd = planoDeItem(item, state);
  const out = [];
  (pd.plano.servicos || []).forEach(l => {
    const serv = (pd.state.servicos || []).find(s => s.id === l.servicoId);
    if (!serv || !Array.isArray(serv.profissionais)) return;
    const vezes = num(l.vezes) > 0 ? num(l.vezes) : 1;
    serv.profissionais.forEach(pp => {
      const prof = (state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (!prof || prof.recebeComissao !== 'sim') return;
      _idsSelecionados(pp, 'regraComissaoIds', 'regraComissaoId').forEach(rid => {
        const regra = (prof.regrasComissao || []).find(r => r.id === rid);
        if (!regra || regra.considerarPrecificacao !== 'sim') return;
        out.push({ profissionalId: pp.profissionalId, forma: regra.forma, valor: num(regra.valor), impostoComissao: num(regra.impostoComissao), vezes });
      });
    });
  });
  return out;
}

// Gratificação selecionada por profissional (para exibição no simulador). Sem imposto.
function gratificacaoPorProfissionalSelecionada(item, state) {
  const pd = planoDeItem(item, state);
  const out = [];
  (pd.plano.servicos || []).forEach(l => {
    const serv = (pd.state.servicos || []).find(s => s.id === l.servicoId);
    if (!serv || !Array.isArray(serv.profissionais)) return;
    const vezes = num(l.vezes) > 0 ? num(l.vezes) : 1;
    serv.profissionais.forEach(pp => {
      const prof = (state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (!prof) return;
      _idsSelecionados(pp, 'regraGratificacaoIds', 'regraGratificacaoId').forEach(rid => {
        const regra = (prof.regrasGratificacao || []).find(r => r.id === rid);
        if (!regra || regra.considerarPrecificacao !== 'sim') return;
        out.push({ profissionalId: pp.profissionalId, forma: regra.forma, valor: num(regra.valor), vezes });
      });
    });
  });
  return out;
}

// "Outros custos variáveis" atrelados aos serviços do protocolo (dedupe por id).
// Retorna { perc, fixo }: percentual (soma para v) e valor fixo (soma para os fixos).
function outrosDoProtocolo(protocolo, state) {
  const cv = state.custosVariaveis || {};
  let perc = 0, fixo = 0;
  const seen = new Set();
  (protocolo.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv) return;
    (serv.outrosIds || []).forEach(id => {
      if (seen.has(id)) return;
      seen.add(id);
      const o = (cv.outros || []).find(x => x.id === id);
      if (!o) return;
      if (o.tipo === 'fixo') fixo += num(o.valor);
      else perc += num(o.valor);
    });
  });
  return { perc, fixo };
}

// Valor por unidade de uma variação = custo da embalagem / qtd na embalagem.
function valorUnitarioVariacao(v) {
  if (!v) return 0;
  const q = num(v.quantidadeEmbalagem);
  const manual = q > 0 ? num(v.custoEmbalagem) / q : num(v.custoEmbalagem);
  // Regra: usa o MAIOR entre o custo manual (digitado) e o custo por unidade vindo
  // do estoque (maior lote/fabricante daquela apresentação). Manual vazio → usa o do
  // estoque; estoque maior → usa o do estoque; manual maior → mantém o manual.
  const estoque = num(v.custoEstoqueUnit);
  return Math.max(manual, estoque);
}
// Custo de uma linha {produtoId, variacaoId, quantidade}. Retrocompatível com
// produtos do modelo antigo (custoAquisicao) que ainda não migraram.
// modoDose === 'mg': cobra por dose (custo do frasco ÷ mg totais × mg usados),
// quando o produto tem mg total conhecido (ex.: tirzepatida 100 mg). Senão, por unidade.
function custoLinhaProduto(produto, linha) {
  if (!produto) return 0;
  const vs = produto.variacoes;
  const unit = (!vs || !vs.length) ? num(produto.custoAquisicao) : valorUnitarioVariacao(vs.find(x => x.id === (linha && linha.variacaoId)) || vs[0]);
  if (linha && linha.modoDose === 'mg') {
    const mgTot = mgTotaisDoFrasco(produto.dose);
    return mgTot > 0 ? unit * (num(linha.doseMg) / mgTot) : 0;
  }
  return unit * num(linha && linha.quantidade);
}

function custoDiretoProtocolo(protocolo, state) {
  let custoProdutos = 0;
  (protocolo.produtos || []).forEach(l => {
    const p = (state.produtos || []).find(x => x.id === l.produtoId);
    if (p) custoProdutos += custoLinhaProduto(p, l);
  });
  const cmEstrutura = custoMinutoEstrutura(state.custosFixos);
  let minutosTotais = 0, custoMaoObra = 0;
  (protocolo.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv) return;
    const vezes = num(linha.vezes) > 0 ? num(linha.vezes) : 1;
    // Estrutura: tempo de ocupação da sala = maior tempo entre os profissionais.
    minutosTotais += tempoEstruturaServico(serv) * vezes;
    (serv.produtos || []).forEach(l => {
      const p = (state.produtos || []).find(x => x.id === l.produtoId);
      if (p) custoProdutos += custoLinhaProduto(p, l) * vezes;
    });
    // Mão de obra: cada profissional pelo seu próprio tempo.
    let cmo = 0;
    profissionaisDoServico(serv).forEach(pp => {
      const prof = (state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (prof) cmo += custoMinutoProfissional(prof, state) * num(pp.tempo);
    });
    custoMaoObra += cmo * vezes;
  });
  const custoEstrutura = cmEstrutura * minutosTotais;
  // Custo indireto (pessoas/ativos/servicos): mesmo rateio da estrutura (pelo tempo
  // que o item ocupa), igual ao custoBreakdown. Sem isto, Protocolos e Programas
  // sairiam sem a fatia de indireto que os servicos avulsos ja absorvem.
  const custoIndireto = custoIndiretoPorMinuto(state) * minutosTotais;
  const variaveisFixos = payoutsSelecionados(protocolo, state).fixo + outrosDoProtocolo(protocolo, state).fixo;
  // Remuneração por produção (parte fixa) dos profissionais dos serviços: igual ao
  // custoBreakdown. Sem isto, Protocolos e Programas sairiam sem o custo de produção
  // que os serviços avulsos já cobram.
  const producao = remuneracaoProducaoServico(protocolo, state).fixo;
  return { custoProdutos, custoEstrutura, custoIndireto, custoMaoObra, variaveisFixos, producao,
    CD: custoProdutos + custoEstrutura + custoIndireto + custoMaoObra + variaveisFixos + producao };
}

// Achata um Protocolo OU Programa em {servicos, produtos}, expandindo os
// protocolos internos (× vezes) nos próprios serviços e produtos deles. Com isso
// o MESMO motor (custo direto, comissões, percentuais, precificar) serve para os
// dois — sem reescrever nada.
function expandir(item, state) {
  const servicos = [];
  const produtos = [];
  (item.produtos || []).forEach(l => produtos.push(Object.assign({}, l)));
  (item.servicos || []).forEach(l => servicos.push({ servicoId: l.servicoId, vezes: num(l.vezes) > 0 ? num(l.vezes) : 1 }));
  (item.protocolos || []).forEach(l => {
    const vezes = num(l.vezes) > 0 ? num(l.vezes) : 1;
    const proto = (state.protocolos || []).find(p => p.id === l.protocoloId);
    if (!proto) return;
    (proto.produtos || []).forEach(pl => produtos.push(Object.assign({}, pl, { quantidade: num(pl.quantidade) * vezes })));
    (proto.servicos || []).forEach(sl => servicos.push({ servicoId: sl.servicoId, vezes: (num(sl.vezes) > 0 ? num(sl.vezes) : 1) * vezes }));
  });
  return { servicos, produtos };
}

// Custo direto de um Programa = custo do "protocolo achatado" equivalente.
function custoDiretoPrograma(programa, state) {
  const plano = expandir(programa, state);
  plano.categoriaComissao = 'Acompanhamento';   // comissão do programa = categoria Acompanhamento
  return custoDiretoProtocolo(plano, state);
}

// Categoria de custo de um produto (mesma classificação do catálogo).
function categoriaProduto(p) {
  const c = String((p && p.categoria) || '').trim().toLowerCase();
  if (c.startsWith('supl')) return 'suplementos';
  if (c.startsWith('insum')) return 'insumos';
  if (c.startsWith('produt')) return 'produtos';
  return 'medicamentos';
}

// Normaliza QUALQUER item precificável em {plano:{servicos,produtos}, state} para o
// motor de custo. Trata 3 casos: serviço avulso (Consulta/Procedimento — tem
// profissionais, vira plano de 1 serviço com o próprio item injetado no lookup),
// programa (achata via expandir) e protocolo (já é um plano).
function planoDeItem(item, state) {
  // Cirurgia: ato cirúrgico + consultas incluídas (pré-op/retornos). O ato NÃO
  // rateia a estrutura da clínica (feito no hospital → tempoEstrutura = 0); cada
  // consulta incluída traz seu próprio custo (inclusive a estrutura da clínica dela).
  if (item && item.categoria === 'Cirurgia' && (item.profissionais || item.consultasIds)) {
    // Estrutura da clínica na cirurgia: soma do tempo de estrutura sinalizado por
    // pessoa (produção ou não). Sem sinalização, fica 0 (o ato é no hospital).
    const estruturaCir = (item.profissionais || []).reduce((a, pp) => a + num(pp.tempoEstrutura), 0);
    const ato = Object.assign({}, item, { tempoEstrutura: String(estruturaCir) });
    const consultas = (item.consultasIds || []).map(id => ({ servicoId: id, vezes: num((item.consultasQtd || {})[id]) > 0 ? num((item.consultasQtd || {})[id]) : 1 }));
    const st = Object.assign({}, state, {
      servicos: [].concat((state.servicos || []).filter(s => s.id !== item.id), [ato]),
    });
    return { plano: { servicos: [{ servicoId: item.id, vezes: 1 }].concat(consultas), produtos: [] }, state: st };
  }
  if (item.profissionais && !item.servicos) {
    const st = Object.assign({}, state, { servicos: [].concat((state.servicos || []).filter(s => s.id !== item.id), [item]) });
    return { plano: { servicos: [{ servicoId: item.id, vezes: 1 }], produtos: [] }, state: st };
  }
  if (item.protocolos) return { plano: expandir(item, state), state: state };
  return { plano: { servicos: item.servicos || [], produtos: item.produtos || [] }, state: state };
}

// Quebra do custo direto por CATEGORIA (para exibir no simulador). Aceita item
// (Serviço/Protocolo/Programa). `categoriaComissao` opcional sobrepõe a categoria
// usada nas comissões fixas. A soma das partes = o CD (invariante testado).
function custoBreakdown(item, state, categoriaComissao) {
  const pd = planoDeItem(item, state);
  const plano = pd.plano; state = pd.state;
  const prod = { medicamentos: 0, suplementos: 0, insumos: 0, produtos: 0 };
  function addProduto(l, vezes) {
    const p = (state.produtos || []).find(x => x.id === l.produtoId);
    if (p) prod[categoriaProduto(p)] += custoLinhaProduto(p, l) * (num(vezes) > 0 ? num(vezes) : 1);
  }
  (plano.produtos || []).forEach(l => addProduto(l, 1));   // expandir já embutiu as "vezes" na quantidade
  const cmEstrutura = custoMinutoEstrutura(state.custosFixos);
  let minutos = 0, minutosMaoObra = 0, pessoas = 0;
  (plano.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv) return;
    const vezes = num(linha.vezes) > 0 ? num(linha.vezes) : 1;
    minutos += tempoEstruturaServico(serv) * vezes;
    (serv.produtos || []).forEach(l => addProduto(l, vezes));
    let cmo = 0, tmin = 0;
    profissionaisDoServico(serv).forEach(pp => {
      const prof = (state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (prof) cmo += custoMinutoProfissional(prof, state) * num(pp.tempo);
      tmin += num(pp.tempo);
    });
    pessoas += cmo * vezes;
    minutosMaoObra += tmin * vezes;
  });
  const estrutura = cmEstrutura * minutos;
  const indiretos = custoIndiretoPorMinuto(state) * minutos;
  const cat = categoriaComissao || plano.categoriaComissao || item.categoriaComissao || (item.protocolos ? 'Acompanhamento' : 'Protocolo');
  const outros = payoutsSelecionados(plano, state).fixo + outrosDoProtocolo(plano, state).fixo;
  const producao = remuneracaoProducaoServico(plano, state).fixo;
  const total = estrutura + indiretos + pessoas + prod.medicamentos + prod.suplementos + prod.insumos + prod.produtos + outros + producao;
  return { estrutura, indiretos, pessoas, medicamentos: prod.medicamentos, suplementos: prod.suplementos, insumos: prod.insumos, produtos: prod.produtos, outros, producao, minutosEstrutura: minutos, minutosMaoObra: minutosMaoObra, total };
}

function percentuaisVariaveis(protocolo, state, cartao) {
  const cv = state.custosVariaveis || {};
  let v = 0;
  const impSeen = new Set();
  (protocolo.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv) return;
    (serv.impostosIds || []).forEach(id => {
      if (impSeen.has(id)) return;
      impSeen.add(id);
      const imp = (cv.impostos || []).find(x => x.id === id);
      if (imp) v += num(imp.percentual);
    });
  });
  v += payoutsSelecionados(protocolo, state).percVenda;
  v += outrosDoProtocolo(protocolo, state).perc;
  v += remuneracaoProducaoServico(protocolo, state).percVenda;
  const c = cartao || {};
  if (c.maquinetaId && c.forma && c.forma !== 'nenhum') {
    const maq = (cv.maquinetas || []).find(m => m.id === c.maquinetaId);
    if (maq) {
      if (c.forma === 'debito') v += num(maq.debito);
      else if (c.forma === 'creditoVista') v += num(maq.creditoVista);
      else if (c.forma === 'parcela') {
        const p = (maq.parcelas || []).find(x => x.id === c.parcelaId);
        if (p) v += num(p.taxa);
      }
    }
  }
  return v / 100;
}

function precificar(cfg) {
  const { modo, meta: m0, CD: cd0, v: v0, g: g0 } = (cfg || {});
  let meta = num(m0), CD = num(cd0), v = num(v0), g = num(g0);
  if (1 - g <= 0) return { ok:false, motivo:'A comissão sobre o lucro chega a 100% ou mais — impossível formar preço.' };
  let preco;
  if (modo === 'preco') {
    preco = meta;
  } else if (modo === 'margem') {
    const m = meta / 100;
    const denom = (1 - g) * (1 - v) - m;
    if (denom <= 0) return { ok:false, motivo:'Os custos variáveis (com comissões) somados à margem desejada chegam a 100% ou mais do preço — impossível. Reduza a margem ou os custos.' };
    preco = (1 - g) * CD / denom;
  } else if (modo === 'lucro') {
    if (1 - v <= 0) return { ok:false, motivo:'Os custos variáveis somam 100% ou mais do preço — impossível formar preço.' };
    preco = (CD + meta / (1 - g)) / (1 - v);
  } else {
    return { ok:false, motivo:'Modo de precificação inválido.' };
  }
  const lucroBase = preco * (1 - v) - CD;
  const comissaoSobreLucro = g * lucroBase;
  const custoVariaveis = preco * v + comissaoSobreLucro; // parte da venda que varia (sem os fixos, que estão em CD)
  const custoTotal = CD + custoVariaveis;
  const lucro = preco - custoTotal;
  const margem = preco > 0 ? lucro / preco : 0;
  const markup = custoTotal > 0 ? preco / custoTotal : 0;
  return { ok:true, preco, custoVariaveis, comissaoSobreLucro, custoTotal, lucro, margem, markup };
}

// Remuneracao POR PRODUCAO: regras {area, forma, valor} do profissional, marcadas
// no servico via pp.producaoRuleIds. fixo -> custo; percentualVenda -> sobre a venda.
function remuneracaoProducaoServico(protocolo, state) {
  let fixo = 0, percVenda = 0;
  const percSeen = new Set();
  (protocolo.servicos || []).forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv || !Array.isArray(serv.profissionais)) return;
    const vezes = num(linha.vezes) > 0 ? num(linha.vezes) : 1;
    serv.profissionais.forEach(pp => {
      const ids = pp.producaoRuleIds || [];
      if (!ids.length) return;
      const prof = (state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (!prof || !Array.isArray(prof.regrasProducao)) return;
      ids.forEach(rid => {
        const regra = prof.regrasProducao.find(r => r.id === rid);
        if (!regra) return;
        const val = num(regra.valor);
        if (regra.forma === 'fixo') fixo += val * vezes;
        else if (regra.forma === 'percentualVenda') {
          if (!percSeen.has(rid)) { percSeen.add(rid); percVenda += val; }
        }
      });
    });
  });
  return { fixo, percVenda };
}
// Detalhe (para exibicao) por profissional.
function remuneracaoProducaoDetalhe(item, state) {
  const pd = planoDeItem(item, state);
  const out = [];
  (pd.plano.servicos || []).forEach(linha => {
    const serv = (pd.state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv || !Array.isArray(serv.profissionais)) return;
    serv.profissionais.forEach(pp => {
      const ids = pp.producaoRuleIds || [];
      if (!ids.length) return;
      const prof = (pd.state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (!prof || !Array.isArray(prof.regrasProducao)) return;
      ids.forEach(rid => {
        const regra = prof.regrasProducao.find(r => r.id === rid);
        if (!regra) return;
        out.push({ profissionalId: prof.id, nome: prof.nome || '', area: regra.area, forma: regra.forma, valor: num(regra.valor) });
      });
    });
  });
  return out;
}

// Converte um valor+unidade de massa para mg. Retorna null se a unidade nao for de massa.
function massaEmMg(valor, unidade) {
  const n = num(valor);
  if (!(n > 0)) return null;
  const u = String(unidade || '').trim().toLowerCase();
  if (u === 'mg') return n;
  if (u === 'g')  return n * 1000;
  if (u === 'mcg' || u === 'µg' || u === 'ug') return n / 1000;
  return null;   // UI, UFC, %, etc.: nao converte
}
// Volume em mL a partir de um texto tipo "2 mL", "4 ml", "1 L".
function volumeEmMl(texto) {
  const s = String(texto || '').trim();
  const m = s.match(/([\d.,]+)/);
  if (!m) return 0;
  const val = num(m[1]);
  return /l\b/i.test(s) && !/ml/i.test(s) ? val * 1000 : val;
}
// mg totais de um frasco/ampola a partir da dose cadastrada. null quando nao da pra saber.
// dose = { tipo, valor, unidade, volume }.
function mgTotaisDoFrasco(dose) {
  if (!dose) return null;
  const tipo = String(dose.tipo || '');
  const mg = massaEmMg(dose.valor, dose.unidade);
  if (tipo === 'Dose por unidade') return mg;
  if (tipo === 'Concentração') {
    const ml = volumeEmMl(dose.volume);
    return (mg != null && ml > 0) ? mg * ml : null;
  }
  return null;
}
// Custo do medicamento usado. modo 'mg' = frasco/mgTotais*mg; modo 'frasco' = frasco*qtd.
function custoDeUsoMedicamento(args) {
  const custoFrasco = num(args && args.custoFrasco);
  const quantidade = num(args && args.quantidade);
  if (args && args.modo === 'mg') {
    const mgTotais = num(args.mgTotais);
    return mgTotais > 0 ? (custoFrasco / mgTotais) * quantidade : 0;
  }
  return custoFrasco * quantidade;
}

const Calc = { num, somaCustosFixos, custoMinutoEstrutura, custoMinutoProfissional, custoIndiretoPorMinuto, custoMensalAtivo, custoOperacionalTotal, profissionaisDoServico, tempoEstruturaServico, comissoesProfissionais, comissoesPorCategoria, comissoesSelecionadasServico, gratificacoesSelecionadasServico, comissoesDeAreaServico, gratificacoesDeAreaServico, payoutsAreaDetalhe, payoutsSelecionados, maoObraPorProfissional, comissaoPorProfissionalSelecionada, gratificacaoPorProfissionalSelecionada, outrosDoProtocolo, custoDiretoProtocolo, expandir, custoDiretoPrograma, custoBreakdown, categoriaProduto, planoDeItem, percentuaisVariaveis, precificar, valorUnitarioVariacao, custoLinhaProduto, massaEmMg, mgTotaisDoFrasco, custoDeUsoMedicamento, remuneracaoProducaoServico, remuneracaoProducaoDetalhe, totalPercPerfilEncargos, encargosDoProfissional, maoObraDetalhado };

// Dual-export: CommonJS (node --test) ou global do navegador.
if (typeof module !== 'undefined' && module.exports) {
  module.exports = Calc;
} else {
  (typeof globalThis !== 'undefined' ? globalThis : this).Calc = Calc;
}
