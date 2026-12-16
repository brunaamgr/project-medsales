'use strict';
// UI: navegação + views. Injeção de DOM sempre por createElement/textContent.

// `sb` vem do banco.js: as chamadas são as de produção, o destino é o servidor do sistema.
const TABELA_ESTADO = 'precificacao_estado';

let state = Store.defaultState();
// O último estado gravado, para o "sair e descartar". Em produção era a cópia do localStorage.
let copiaSalva = '{}';
function guardarCopia() { copiaSalva = JSON.stringify(state); }
// Grava de verdade (no servidor). Enquanto há alterações pendentes em
// Configurações, NÃO grava (nem sync, nem precificação) — só o "Salvar" explícito
// (que passa _salvandoConfig=true) commita, garantindo o double-check.
function persistDireto() {
  if (configDirty && !_salvandoConfig) return;
  state._rev = (Calc.num(state._rev) || 0) + 1; guardarCopia(); salvarRemoto();
}
// Em Configurações as mudanças ficam PENDENTES (não gravam) até a pessoa clicar
// "Salvar" na barra — double-check. Fora de Configurações (ex.: precificar no
// Início), grava normal.
let configDirty = false;
let _salvandoConfig = false;
function persist() {
  if (ehAreaSetup(currentArea) && !_salvandoConfig) { marcarConfigSujo(); return; }
  persistDireto();
}
// Exclusões salvam JÁ (não ficam pendentes na barra) — é ação deliberada e precisa
// sumir de vez, senão volta no reload. Commita também eventuais edições pendentes.
function persistExcluir() {
  _salvandoConfig = true; persistDireto(); _salvandoConfig = false;
  configDirty = false; atualizarBarraSalvar();
}
function marcarConfigSujo() { configDirty = true; atualizarBarraSalvar(); }
function atualizarBarraSalvar() {
  const bar = document.getElementById('config-savebar');
  if (bar) bar.style.display = configDirty ? 'block' : 'none';
}

// ── Revisão de quem revisa (selo "revisado" por item de cadastro) ───────────────
// O status fica no próprio estado da Precificação (mapa item→revisado), sem tocar
// no banco. Chave = "<tabela>:<id>". Vale na hora p/ itens atuais e futuros, e é
// compartilhado por todos os logins da MESMA clínica .
const usuarioNome = window.MS_CONTEXTO.usuario || '';
// Só quem tem a permissão de revisão dá o "OK". As demais pessoas veem os selos e o que falta revisar.
function podeRevisar() { return !!window.MS_CONTEXTO.podeRevisar; }
function revisoesMap() { if (!state.revisoes) state.revisoes = {}; return state.revisoes; }
function chaveRevisao(tabela, id) { return tabela + ':' + id; }
function estaRevisado(tabela, id) { const r = revisoesMap()[chaveRevisao(tabela, id)]; return !!(r && r.ok); }
function marcarRevisado(tabela, id, ok) {
  const m = revisoesMap(); const k = chaveRevisao(tabela, id);
  if (ok) m[k] = { ok: true, em: new Date().toISOString(), por: usuarioNome };
  else delete m[k];
  salvarRevisaoLinha(k, ok ? m[k] : null);   // grava só ESTA revisão (item por item)
  persistRevisao();                           // mantém backup no blob (a tabela é a fonte)
}
// Grava JÁ (não fica pendente na barra de Configurações) sem apagar o savebar.
function persistRevisao() { const prev = _salvandoConfig; _salvandoConfig = true; persistDireto(); _salvandoConfig = prev; }

// ── CUSTOS "item por item" em tabelas (Fase 1 da migração) ──────────────────
// Cada custo/pessoa/maquineta/imposto/outro é uma LINHA independente (salva
// sozinha, sem sobrescrever os outros). O formato EM MEMÓRIA (state.custosFixos/
// profissionais/custosVariaveis) continua idêntico — só muda de onde carrega e
// como grava. O Simulador segue lendo state sem alteração.
const TAB_ESTRUTURA = 'precificacao_estrutura', TAB_PESSOAS = 'precificacao_pessoas',
      TAB_MAQ = 'precificacao_maquinetas', TAB_IMP = 'precificacao_impostos',
      TAB_OUTROS = 'precificacao_outros_variaveis', TAB_CONFIG = 'precificacao_config';
const S = v => (v == null ? '' : String(v));   // guarda como string (ponto decimal)
function _rowEstrutura(x, i) { return { id: x.id, nome: x.nome || '', valor: S(x.valor), ordem: i }; }
function _rowPessoa(x, i)    { return { id: x.id, nome: x.nome || '', cargo: x.cargo || '', tipo_contratacao: x.tipoContratacao || '', horas_mes: S(x.horasMes), salario: S(x.salario), encargos: S(x.encargos), beneficios: S(x.beneficios), recebe_comissao: x.recebeComissao || 'nao', regras_comissao: _mesclarRegras(x), ordem: i }; }
// Comissão e gratificação moram no mesmo jsonb `regras_comissao`, com etiqueta `tipo`
// (sem migração de banco). Merge para gravar; split ao carregar (_splitRegras).
function _mesclarRegras(x) {
  const com = (x.regrasComissao || []).map(r => Object.assign({}, r, { tipo: 'comissao' }));
  const grat = (x.regrasGratificacao || []).map(r => Object.assign({}, r, { tipo: 'gratificacao' }));
  const prod = (x.regrasProducao || []).map(r => Object.assign({}, r, { tipo: 'producao' }));
  return com.concat(grat).concat(prod);
}
function _splitRegras(todas) {
  const arr = todas || [];
  return {
    regrasComissao: arr.filter(r => r && r.tipo !== 'gratificacao' && r.tipo !== 'producao'),
    regrasGratificacao: arr.filter(r => r && r.tipo === 'gratificacao'),
    regrasProducao: arr.filter(r => r && r.tipo === 'producao'),
  };
}
function _rowMaq(x, i)       { return { id: x.id, nome: x.nome || '', debito: S(x.debito), credito_vista: S(x.creditoVista), parcelas: x.parcelas || [], ordem: i }; }
function _rowImp(x, i)       { return { id: x.id, nome: x.nome || '', area: x.area || '', percentual: S(x.percentual), ordem: i }; }
function _rowOutro(x, i)     { return { id: x.id, nome: x.nome || '', tipo: x.tipo || 'percentual', valor: S(x.valor), ordem: i }; }

async function _upsertRow(tabela, row) { const { error } = await sb.from(tabela).upsert(row); if (error) { console.error(error); toast('Erro ao salvar: ' + error.message, 'error'); } }
async function _deleteRow(tabela, id)  { const { error } = await sb.from(tabela).delete().eq('id', id); if (error) { console.error(error); toast('Erro ao excluir: ' + error.message, 'error'); } }
function _ordem(arr, item) { const i = arr.indexOf(item); return i < 0 ? arr.length : i; }

function salvarEstruturaItem(item, cf) { _upsertRow(TAB_ESTRUTURA, _rowEstrutura(item, _ordem((cf || state.custosFixos).estrutura, item))); }
function salvarPessoaItem(item)  { _upsertRow(TAB_PESSOAS, _rowPessoa(item, _ordem(state.profissionais, item))); }
function salvarMaqItem(item)     { _upsertRow(TAB_MAQ, _rowMaq(item, _ordem(state.custosVariaveis.maquinetas, item))); }
function salvarImpItem(item)     { _upsertRow(TAB_IMP, _rowImp(item, _ordem(state.custosVariaveis.impostos, item))); }
function salvarOutroItem(item)   { _upsertRow(TAB_OUTROS, _rowOutro(item, _ordem(state.custosVariaveis.outros, item))); }
// Grava uma chave de precificacao_config SEM depender de ON CONFLICT: acha a
// linha pela chave e atualiza pelo id, ou insere. Funciona tanto com
// unique(chave). `soSeNaoExiste` é para a
// migração 1×: nunca sobrescreve o que a pessoa já gravou.
async function gravarConfig(chave, valor, soSeNaoExiste) {
  const { data, error } = await sb.from(TAB_CONFIG).select('id').eq('chave', chave).limit(1);
  if (error) throw error;
  if (data && data.length) {
    if (soSeNaoExiste) return;
    const r = await sb.from(TAB_CONFIG).update({ valor, atualizado_em: new Date().toISOString() }).eq('id', data[0].id);
    if (r.error) throw r.error;
  } else {
    const r = await sb.from(TAB_CONFIG).insert({ chave, valor });
    if (r.error) throw r.error;
  }
}
// Erro de gravação vira aviso na tela: em silêncio, o sintoma era "mudei,
// recarreguei, voltou o que estava".
async function salvarCapacidade() {
  try { await gravarConfig('capacidade', state.custosFixos.capacidade || {}, false); }
  catch (e) { console.error('Capacidade:', e); toast('Não consegui salvar a capacidade da clínica: ' + (e && e.message ? e.message : e), 'error'); }
}
function salvarComissoesArea() {
  gravarConfig('comissoes_area', (state.custosVariaveis && state.custosVariaveis.comissoes) || [], false)
    .catch(e => { console.error(e); toast('Não consegui salvar as comissões por área.', 'error'); });
}
function salvarGratificacoesArea() {
  gravarConfig('gratificacoes_area', (state.custosVariaveis && state.custosVariaveis.gratificacoes) || [], false)
    .catch(e => { console.error(e); toast('Não consegui salvar as gratificações por área.', 'error'); });
}
// Perfil de encargos padrão (CLT Lucro Presumido). Percentuais são ponto de
// partida, a clínica confirma com o contador. Total aproximado: 65%.
function perfilEncargosPadrao() {
  return { id: Store.uid(), nome: 'CLT Presumido', itens: [
    { nome: 'FGTS', perc: '8' },
    { nome: '13º salário (1/12)', perc: '8.33' },
    { nome: 'Férias + 1/3', perc: '11.11' },
    { nome: 'INSS patronal + RAT + terceiros', perc: '28' },
    { nome: 'Incidências (FGTS + INSS sobre 13º e férias)', perc: '5.5' },
    { nome: 'Rescisão provisionada', perc: '4' },
  ] };
}
function salvarPerfisEncargos() {
  gravarConfig('perfis_encargos', state.perfisEncargos || [], false)
    .catch(e => { console.error(e); toast('Não consegui salvar os perfis de encargos.', 'error'); });
}

// Debounce por chave (edição inline da estrutura, por tecla digitada).
const _debTimers = {};
function salvarDebounced(key, fn) {
  if (_debTimers[key]) clearTimeout(_debTimers[key].t);
  _debTimers[key] = { fn, t: setTimeout(() => { delete _debTimers[key]; fn(); }, 400) };
}
// Ao sair da página (F5, fechar, trocar de aba), dispara na hora o que ainda
// estava esperando o debounce. Sem isto, "mudei e atualizei" perdia a última
// edição da capacidade: o blob tinha essa proteção, os campos por item não.
function descarregarDebounced() {
  Object.keys(_debTimers).forEach(k => {
    const d = _debTimers[k]; clearTimeout(d.t); delete _debTimers[k];
    try { d.fn(); } catch (e) { console.error(e); }
  });
}

// Carrega as 6 tabelas para o formato em memória (as tabelas são a fonte).
async function carregarCustosDasTabelas() {
  const [est, pes, maq, imp, out, cfg] = await Promise.all([
    sb.from(TAB_ESTRUTURA).select('*').order('ordem'),
    sb.from(TAB_PESSOAS).select('*').order('ordem'),
    sb.from(TAB_MAQ).select('*').order('ordem'),
    sb.from(TAB_IMP).select('*').order('ordem'),
    sb.from(TAB_OUTROS).select('*').order('ordem'),
    sb.from(TAB_CONFIG).select('*'),
  ]);
  const err = est.error || pes.error || maq.error || imp.error || out.error || cfg.error;
  if (err) throw err;
  state.custosFixos = state.custosFixos || {};
  state.custosFixos.estrutura = (est.data || []).map(r => ({ id: r.id, nome: r.nome || '', valor: r.valor == null ? '' : r.valor }));
  const capRow = (cfg.data || []).find(r => r.chave === 'capacidade');
  state.custosFixos.capacidade = capRow ? (capRow.valor || {}) : (state.custosFixos.capacidade || { salas: '', diasMes: '', horasDia: '', ocupacao: '' });
  const indRow = (cfg.data || []).find(r => r.chave === 'pessoas_indiretas');
  state.pessoasIndiretas = (indRow && Array.isArray(indRow.valor)) ? indRow.valor : (state.pessoasIndiretas || []);
  const ativosRow = (cfg.data || []).find(r => r.chave === 'ativos');
  state.ativos = (ativosRow && Array.isArray(ativosRow.valor)) ? ativosRow.valor : (state.ativos || []);
  const sdRow = (cfg.data || []).find(r => r.chave === 'servicos_despesas');
  state.servicosDespesas = (sdRow && Array.isArray(sdRow.valor)) ? sdRow.valor : (state.servicosDespesas || []);
  const hfRow = (cfg.data || []).find(r => r.chave === 'horas_faturaveis');
  state.horasFaturaveis = (hfRow && hfRow.valor != null) ? hfRow.valor : (state.horasFaturaveis || '');
  const dpRow = (cfg.data || []).find(r => r.chave === 'dias_produtivos');
  state.diasProdutivos = (dpRow && dpRow.valor != null) ? dpRow.valor : (state.diasProdutivos || '');
  const hpdRow = (cfg.data || []).find(r => r.chave === 'horas_produtivas_dia');
  state.horasProdutivasDia = (hpdRow && hpdRow.valor != null) ? hpdRow.valor : (state.horasProdutivasDia || '');
  state.custosVariaveis = state.custosVariaveis || {};
  const comRow = (cfg.data || []).find(r => r.chave === 'comissoes_area');
  state.custosVariaveis.comissoes = (comRow && Array.isArray(comRow.valor)) ? comRow.valor : (state.custosVariaveis.comissoes || []);
  const gratRow = (cfg.data || []).find(r => r.chave === 'gratificacoes_area');
  state.custosVariaveis.gratificacoes = (gratRow && Array.isArray(gratRow.valor)) ? gratRow.valor : (state.custosVariaveis.gratificacoes || []);
  const perfisRow = (cfg.data || []).find(r => r.chave === 'perfis_encargos');
  state.perfisEncargos = (perfisRow && Array.isArray(perfisRow.valor)) ? perfisRow.valor : (state.perfisEncargos || []);
  if (!state.perfisEncargos.length) {   // seed do padrão CLT Presumido (só se ainda não houver)
    state.perfisEncargos = [perfilEncargosPadrao()];
    gravarConfig('perfis_encargos', state.perfisEncargos, true).catch(() => {});
  }
  state.profissionais = (pes.data || []).map(r => { const sp = _splitRegras(r.regras_comissao); return { id: r.id, nome: r.nome || '', cargo: r.cargo || '', tipoContratacao: r.tipo_contratacao || '', horasMes: r.horas_mes || '', salario: r.salario || '', encargos: r.encargos || '', beneficios: r.beneficios || '', recebeComissao: r.recebe_comissao || 'nao', regrasComissao: sp.regrasComissao, regrasProducao: sp.regrasProducao, regrasGratificacao: sp.regrasGratificacao, recebeGratificacao: sp.regrasGratificacao.length ? 'sim' : 'nao' }; });
  state.custosVariaveis = state.custosVariaveis || {};
  state.custosVariaveis.maquinetas = (maq.data || []).map(r => ({ id: r.id, nome: r.nome || '', debito: r.debito || '', creditoVista: r.credito_vista || '', parcelas: r.parcelas || [] }));
  state.custosVariaveis.impostos = (imp.data || []).map(r => ({ id: r.id, nome: r.nome || '', area: r.area || '', percentual: r.percentual || '' }));
  state.custosVariaveis.outros = (out.data || []).map(r => ({ id: r.id, nome: r.nome || '', tipo: r.tipo || 'percentual', valor: r.valor || '' }));
}

// Migração 1× por clínica: se as tabelas estão vazias e o documento tem dados,
// copia o documento → tabelas (preservando ids). NÃO apaga o documento (backup).
async function migrarCustosParaTabelas() {
  const [cEst, cPes, cMaq, cImp, cOut] = await Promise.all([
    sb.from(TAB_ESTRUTURA).select('id', { count: 'exact', head: true }),
    sb.from(TAB_PESSOAS).select('id', { count: 'exact', head: true }),
    sb.from(TAB_MAQ).select('id', { count: 'exact', head: true }),
    sb.from(TAB_IMP).select('id', { count: 'exact', head: true }),
    sb.from(TAB_OUTROS).select('id', { count: 'exact', head: true }),
  ]);
  const vazias = !(cEst.count || cPes.count || cMaq.count || cImp.count || cOut.count);
  if (!vazias) return false;
  const cf = state.custosFixos || {}, cv = state.custosVariaveis || {};
  const ins = async (tab, rows) => { if (rows.length) { const { error } = await sb.from(tab).insert(rows); if (error) throw error; } };
  await ins(TAB_ESTRUTURA, (cf.estrutura || []).map(_rowEstrutura));
  await ins(TAB_PESSOAS, (state.profissionais || []).map(_rowPessoa));
  await ins(TAB_MAQ, (cv.maquinetas || []).map(_rowMaq));
  await ins(TAB_IMP, (cv.impostos || []).map(_rowImp));
  await ins(TAB_OUTROS, (cv.outros || []).map(_rowOutro));
  if (cf.capacidade && Object.values(cf.capacidade).some(v => v !== '' && v != null)) {
    await gravarConfig('capacidade', cf.capacidade, true);   // só se ainda não houver
  }
  return true;
}

// ── PRECIFICAÇÃO "item por item" (Fase 2): serviços/protocolos/programas ─────
// Modelos ricos → guardados inteiros em `dados` (jsonb). Protocolos/programas
// mantêm o espelho p/ o operacional (opId fica dentro de `dados`).
const TAB_SERVICOS = 'precificacao_servicos', TAB_PROTOCOLOS = 'precificacao_protocolos', TAB_PROGRAMAS = 'precificacao_programas';
function _rowJson(x, i) { return { id: x.id, dados: x, ordem: i }; }
function salvarServicoItem(item)   { _upsertRow(TAB_SERVICOS, _rowJson(item, _ordem(state.servicos, item))); }
function salvarProtocoloItem(item) { _upsertRow(TAB_PROTOCOLOS, _rowJson(item, _ordem(state.protocolos, item))); }
function salvarProgramaItem(item)  { _upsertRow(TAB_PROGRAMAS, _rowJson(item, _ordem(state.programas, item))); }

async function carregarPrecificacaoDasTabelas() {
  const [srv, pro, prg] = await Promise.all([
    sb.from(TAB_SERVICOS).select('*').order('ordem'),
    sb.from(TAB_PROTOCOLOS).select('*').order('ordem'),
    sb.from(TAB_PROGRAMAS).select('*').order('ordem'),
  ]);
  const err = srv.error || pro.error || prg.error;
  if (err) throw err;
  state.servicos = (srv.data || []).map(r => Object.assign({}, r.dados, { id: r.id }));
  state.protocolos = (pro.data || []).map(r => Object.assign({}, r.dados, { id: r.id }));
  state.programas = (prg.data || []).map(r => Object.assign({}, r.dados, { id: r.id }));
}

async function migrarPrecificacaoParaTabelas() {
  const [cS, cPr, cPg] = await Promise.all([
    sb.from(TAB_SERVICOS).select('id', { count: 'exact', head: true }),
    sb.from(TAB_PROTOCOLOS).select('id', { count: 'exact', head: true }),
    sb.from(TAB_PROGRAMAS).select('id', { count: 'exact', head: true }),
  ]);
  if (cS.count || cPr.count || cPg.count) return false;
  const ins = async (tab, arr) => { const rows = (arr || []).map(_rowJson); if (rows.length) { const { error } = await sb.from(tab).insert(rows); if (error) throw error; } };
  await ins(TAB_SERVICOS, state.servicos);
  await ins(TAB_PROTOCOLOS, state.protocolos);
  await ins(TAB_PROGRAMAS, state.programas);
  return true;
}

// ── PROPOSTAS "item por item" (Fase 3): propostas por paciente + precificações
// salvas. Uma tabela só, com `tipo` distinguindo as duas.
const TAB_PROPOSTAS = 'precificacao_propostas';
function _rowProposta(x, tipo, i) { return { id: x.id, tipo: tipo, dados: x, ordem: i }; }
function salvarPropostaItem(item)          { _upsertRow(TAB_PROPOSTAS, _rowProposta(item, 'proposta', _ordem(state.propostas, item))); }
function salvarPrecificacaoSalvaItem(item) { _upsertRow(TAB_PROPOSTAS, _rowProposta(item, 'precificacao', _ordem(state.precificacoes, item))); }

async function carregarPropostasDasTabelas() {
  const { data, error } = await sb.from(TAB_PROPOSTAS).select('*').order('ordem');
  if (error) throw error;
  const all = data || [];
  state.propostas = all.filter(r => r.tipo === 'proposta').map(r => Object.assign({}, r.dados, { id: r.id }));
  state.precificacoes = all.filter(r => r.tipo === 'precificacao').map(r => Object.assign({}, r.dados, { id: r.id }));
}

async function migrarPropostasParaTabelas() {
  const { count } = await sb.from(TAB_PROPOSTAS).select('id', { count: 'exact', head: true });
  if (count) return false;
  const ins = async (arr, tipo) => { const rows = (arr || []).map((x, i) => _rowProposta(x, tipo, i)); if (rows.length) { const { error } = await sb.from(TAB_PROPOSTAS).insert(rows); if (error) throw error; } };
  await ins(state.propostas, 'proposta');
  await ins(state.precificacoes, 'precificacao');
  return true;
}

// ── PRODUTOS "item por item" (Fase 4): catálogo + custo, 1 LINHA por produto ──
// Antes o catálogo/custo vivia só no documento (blob) → 2 pessoas editando se
// sobrescreviam. Agora cada produto tem sua linha (salva sozinho) e a lista é a
// FONTE no reload (mesmo que o blob ainda seja gravado como backup, ele é ignorado
// para produtos). O catálogo derivado do estoque segue remontado por
// sincronizarCatalogoParaProdutos, preservando o custo desta tabela.
const TAB_PRODUTOS = 'precificacao_produtos';
function _rowProduto(x) { return { produto_id: String(x.id), dados: x, atualizado_em: new Date().toISOString() }; }
function salvarProdutoItem(prod) {
  if (!prod || prod.id == null) return;
  sb.from(TAB_PRODUTOS).upsert(_rowProduto(prod), { onConflict: 'produto_id' })
    .then(({ error }) => { if (error) { console.error(error); toast('Erro ao salvar produto: ' + error.message, 'error'); } });
}
// Persiste em lote SÓ os produtos que ainda não têm linha (ignoreDuplicates) — NUNCA
// sobrescreve os existentes. Assim o sync em background não atropela um custo que
// outra pessoa acabou de salvar por-linha (só a edição por-linha sobrescreve a linha).
async function salvarTodosProdutos() {
  const rows = (state.produtos || []).filter(p => p && p.id != null).map(_rowProduto);
  if (!rows.length) return;
  const { error } = await sb.from(TAB_PRODUTOS).upsert(rows, { onConflict: 'produto_id', ignoreDuplicates: true });
  if (error) console.error('salvarTodosProdutos', error);
}
function excluirProdutoItem(id) {
  if (id == null) return;
  sb.from(TAB_PRODUTOS).delete().eq('produto_id', String(id)).then(({ error }) => { if (error) { console.error(error); toast('Não foi possível salvar: ' + error.message, 'error'); } });
}
async function carregarProdutosDasTabelas() {
  const { data, error } = await sb.from(TAB_PRODUTOS).select('produto_id,dados');
  if (error) throw error;
  if (data && data.length) state.produtos = data.map(r => r.dados).filter(Boolean);
}
async function migrarProdutosParaTabelas() {
  const { count } = await sb.from(TAB_PRODUTOS).select('produto_id', { count: 'exact', head: true });
  if (count) return false;                 // já migrado
  await salvarTodosProdutos();             // copia os produtos do blob → tabela
  return true;
}

// ── REVISÕES "item por item": as bolinhas de "revisado" de quem revisa ──────────
const TAB_REVISOES = 'precificacao_revisoes';
function salvarRevisaoLinha(chave, obj) {
  if (obj) {
    sb.from(TAB_REVISOES).upsert({ chave: chave, revisado: true, revisado_por: obj.por || null, revisado_em: obj.em || new Date().toISOString() }, { onConflict: 'chave' })
      .then(({ error }) => { if (error) { console.error(error); toast('Não foi possível salvar: ' + error.message, 'error'); } });
  } else {
    sb.from(TAB_REVISOES).delete().eq('chave', chave).then(({ error }) => { if (error) { console.error(error); toast('Não foi possível salvar: ' + error.message, 'error'); } });
  }
}
async function carregarRevisoesDasTabelas() {
  const { data, error } = await sb.from(TAB_REVISOES).select('*');
  if (error) throw error;
  const m = {};
  (data || []).forEach(r => { if (r.revisado) m[r.chave] = { ok: true, em: r.revisado_em, por: r.revisado_por || '' }; });
  state.revisoes = m;
}
async function migrarRevisoesParaTabelas() {
  const { count } = await sb.from(TAB_REVISOES).select('chave', { count: 'exact', head: true });
  if (count) return false;
  const m = state.revisoes || {};
  const rows = Object.keys(m).filter(k => m[k] && m[k].ok).map(k => ({ chave: k, revisado: true, revisado_por: m[k].por || null, revisado_em: m[k].em || new Date().toISOString() }));
  if (rows.length) { const { error } = await sb.from(TAB_REVISOES).insert(rows); if (error) throw error; }
  return true;
}

// Selo clicável. onToggle (opcional) é chamado após alternar — p/ atualizar o contador.
function revisaoBadge(tabela, id, onToggle) {
  const b = el('button', 'revisao-badge'); b.type = 'button';
  const marca = podeRevisar();               // só quem revisa pode clicar
  if (!marca) b.classList.add('so-leitura');
  function pintar() {
    const ok = estaRevisado(tabela, id);
    b.classList.toggle('ok', ok);
    clear(b);
    const r = revisoesMap()[chaveRevisao(tabela, id)];
    const dt = (r && r.em) ? ' em ' + new Date(r.em).toLocaleDateString('pt-BR') : '';
    if (ok) {
      b.appendChild(iconeSVG('check'));
      b.title = marca ? ('Revisado' + dt + ' · clique para desfazer') : ('Revisado' + ((r && r.por) ? ' por ' + r.por : '') + dt);
    } else {
      b.title = marca ? 'A revisar · clique para marcar como revisado' : 'Aguardando revisão';
    }
    b.setAttribute('aria-label', b.title);
  }
  if (marca) {
    b.addEventListener('click', (e) => {
      e.stopPropagation();
      marcarRevisado(tabela, id, !estaRevisado(tabela, id));
      pintar();
      if (onToggle) onToggle();
    });
  }
  pintar();
  return b;
}

// ── Helpers de DOM ────────────────────────────────────────────
function el(tag, cls, text) {
  const n = document.createElement(tag);
  if (cls) n.className = cls;
  if (text != null) n.textContent = text;
  return n;
}
function clear(node) { node.replaceChildren(); }
const money = (n) => Calc.num(n).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const pct = (n) => Calc.num(n).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%';

// ── Campo de formulário com two-way binding ───────────────────
// spec: { key, label, type:'money'|'percent'|'number'|'text'|'select', options?, placeholder? }
function inputField(spec, obj, onChange) {
  const field = el('div', 'field');
  field.appendChild(el('label', 'field-label', spec.label));
  // Select vira combobox com BUSCA (melhor experiência que o <select> nativo).
  if (spec.type === 'select') {
    field.appendChild(comboBusca(spec.options || [], obj[spec.key], v => { obj[spec.key] = v; if (onChange) onChange(); }, { vazio: spec.placeholder || '— selecione —', mostrarVazio: spec.mostrarVazio === true, semBusca: (spec.options || []).length <= 6 }));
    return field;
  }
  const wrap = el('div', 'input-wrap');

  let input;
  {
    input = el('input', 'input');
    input.type = (spec.type === 'text') ? 'text' : 'number';
    if (spec.type !== 'text') { input.min = '0'; input.step = 'any'; input.inputMode = 'decimal'; }
    if (spec.placeholder) input.placeholder = spec.placeholder;
    input.value = obj[spec.key] != null ? obj[spec.key] : '';
  }

  if (spec.type === 'money') { input.classList.add('has-left'); wrap.appendChild(Object.assign(el('span', 'affix left', 'R$'), {})); }
  if (spec.type === 'percent') { input.classList.add('has-right'); }

  input.addEventListener('input', () => {
    obj[spec.key] = input.value;
    if (onChange) onChange();
  });
  wrap.appendChild(input);
  if (spec.type === 'percent') wrap.appendChild(el('span', 'affix right', '%'));
  field.appendChild(wrap);
  return field;
}

// ── Select com BUSCA (combobox) — melhor experiência que o <select> nativo ────
// Ao abrir, mostra um campo de pesquisa em cima e as opções filtradas embaixo.
// `opcoes`: array de strings OU de {value,label}. `onChange(value)`.
// `opts`: { vazio (placeholder), mostrarVazio (mostra opção de limpar, default true) }.
// Retorna o elemento de controle; expõe `._setOpcoes(novas, valor?)` p/ carga assíncrona.
function comboBusca(opcoes, valor, onChange, opts) {
  opts = opts || {};
  const vazio = opts.vazio || '— selecione —';
  const placeholder = opts.placeholder || 'Pesquisar…';
  const mostrarVazio = opts.mostrarVazio !== false;
  const semBusca = opts.semBusca === true;   // esconde o campo "Pesquisar…" (listas curtas)
  const permitirNovo = opts.permitirNovo === true;   // lista cadastrável: "＋ Adicionar '<texto>'"
  const onNovo = typeof opts.onNovo === 'function' ? opts.onNovo : null;
  const norm = s => (typeof normalizarTxt === 'function' ? normalizarTxt(s) : String(s || '').toLowerCase());
  function normalizar(arr) { return (arr || []).map(o => (o && typeof o === 'object') ? { value: o.value, label: o.label } : { value: o, label: String(o) }); }
  let lista = normalizar(opcoes);
  let atual = (valor == null ? '' : valor);
  if (atual !== '' && !lista.some(o => String(o.value) === String(atual))) lista.push({ value: atual, label: String(atual) });

  const wrap = el('div'); wrap.style.cssText = 'position:relative;';
  const botao = el('button', 'input'); botao.type = 'button';
  botao.style.cssText = 'text-align:left; display:flex; align-items:center; justify-content:space-between; gap:8px; cursor:pointer; width:100%;';
  const txt = el('span'); txt.style.cssText = 'overflow:hidden; text-overflow:ellipsis; white-space:nowrap;';
  const cae = el('span', null, '▾'); cae.style.cssText = 'opacity:.45; flex:none;';
  botao.appendChild(txt); botao.appendChild(cae); wrap.appendChild(botao);

  function rotulo(v) { const o = lista.find(x => String(x.value) === String(v)); return o ? o.label : (v ? String(v) : ''); }
  function pintarBotao() { const r = rotulo(atual); txt.textContent = r || vazio; txt.style.color = r ? 'var(--ink)' : 'var(--muted)'; }
  pintarBotao();

  const painel = el('div'); painel.style.cssText = 'position:absolute; top:calc(100% + 4px); left:0; right:0; z-index:90; background:#fff; border:1px solid var(--card-border-strong); border-radius:10px; box-shadow:var(--shadow-card); padding:6px; display:none; max-height:300px;';
  const busca = el('input', 'input'); busca.type = 'text'; busca.placeholder = placeholder; busca.style.marginBottom = '6px';
  const listaBox = el('div'); listaBox.style.cssText = 'max-height:230px; overflow-y:auto;';
  if (!semBusca) painel.appendChild(busca); painel.appendChild(listaBox); wrap.appendChild(painel);

  function item(o, ehVazio) {
    const it = el('button'); it.type = 'button'; it.textContent = o.label;
    const sel = String(o.value) === String(atual);
    const bg = sel ? 'rgba(22,38,63,0.10)' : 'transparent';
    it.style.cssText = 'display:block; width:100%; text-align:left; border:none; background:' + bg + '; padding:8px 10px; border-radius:8px; cursor:pointer; font-size:14px; color:' + (ehVazio ? 'var(--muted)' : 'var(--ink)') + ';';
    it.addEventListener('mouseenter', () => { it.style.background = 'rgba(22,38,63,0.06)'; });
    it.addEventListener('mouseleave', () => { it.style.background = bg; });
    it.addEventListener('mousedown', e => { e.preventDefault(); });   // não perde foco antes do click
    it.addEventListener('click', () => { atual = o.value; pintarBotao(); fechar(); onChange(o.value); });
    return it;
  }
  function pintarLista() {
    clear(listaBox);
    const nq = norm(busca.value);
    const txtNovo = String(busca.value || '').trim();
    if (mostrarVazio && !nq) listaBox.appendChild(item({ value: '', label: vazio }, true));
    // Lista cadastrável: se o texto digitado não existe, oferece "＋ Adicionar".
    if (permitirNovo && txtNovo && !lista.some(o => norm(o.label) === nq)) {
      const add = el('button'); add.type = 'button'; add.textContent = '＋ Adicionar “' + txtNovo + '”';
      add.style.cssText = 'display:block; width:100%; text-align:left; border:none; background:var(--accent-soft); color:var(--gold-dark); padding:8px 10px; border-radius:8px; cursor:pointer; font-size:14px; font-weight:600; margin-bottom:4px;';
      add.addEventListener('mousedown', e => e.preventDefault());
      add.addEventListener('click', () => {
        if (!lista.some(o => String(o.value) === txtNovo)) lista.push({ value: txtNovo, label: txtNovo });
        atual = txtNovo; pintarBotao(); fechar();
        if (onNovo) onNovo(txtNovo);
        onChange(txtNovo);
      });
      listaBox.appendChild(add);
    }
    const arr = lista.filter(o => !nq || norm(o.label).includes(nq));
    if (!arr.length && !(permitirNovo && txtNovo)) { const p = el('div', 'sub', 'Nada encontrado.'); p.style.padding = '8px 10px'; listaBox.appendChild(p); return; }
    arr.forEach(o => listaBox.appendChild(item(o, false)));
  }
  let aberto = false;
  function abrir() {
    aberto = true; painel.style.display = 'block'; busca.value = ''; pintarLista();
    // Abre pra CIMA se não couber embaixo (evita o menu sumir/precisar rolar em modais).
    painel.style.top = 'calc(100% + 4px)'; painel.style.bottom = 'auto';
    const rb = botao.getBoundingClientRect();
    const abaixo = window.innerHeight - rb.bottom;
    const ph = painel.offsetHeight;
    if (abaixo < ph + 8 && rb.top > abaixo) { painel.style.top = 'auto'; painel.style.bottom = 'calc(100% + 4px)'; }
    setTimeout(() => { if (!semBusca) busca.focus(); document.addEventListener('mousedown', onDoc); }, 0);
  }
  function fechar() { aberto = false; painel.style.display = 'none'; document.removeEventListener('mousedown', onDoc); }
  function onDoc(e) { if (!wrap.contains(e.target)) fechar(); }
  botao.addEventListener('click', e => { e.stopPropagation(); aberto ? fechar() : abrir(); });
  busca.addEventListener('input', pintarLista);

  wrap._setOpcoes = (novas, novoValor) => {
    lista = normalizar(novas);
    if (novoValor !== undefined) atual = (novoValor == null ? '' : novoValor);
    if (atual !== '' && !lista.some(o => String(o.value) === String(atual))) lista.push({ value: atual, label: String(atual) });
    pintarBotao(); if (aberto) pintarLista();
  };
  wrap._getValor = () => atual;
  return wrap;
}
// Campo (label + combobox com busca). Drop-in dos vários "campoSelect".
function campoSelectBusca(label, opcoes, valor, onChange, opts) {
  const f = el('div', 'field');
  if (label) f.appendChild(el('label', 'field-label', label));
  const ctrl = comboBusca(opcoes, valor, onChange, opts || {});
  f.appendChild(ctrl); f._combo = ctrl; return f;
}

// Renderiza um formulário (lista de specs) dentro de container, ligado a obj.
function renderForm(container, specs, obj, onChange, gridClass) {
  const grid = el('div', gridClass || 'grid-2');
  specs.forEach(spec => grid.appendChild(inputField(spec, obj, onChange)));
  container.appendChild(grid);
}

// ── Lista CRUD genérica ───────────────────────────────────────
// columns: [{ label, get:(item)=>string }]
// Ícones minimalistas (traço, herdam a cor do botão via currentColor).
const ICONS = {
  money: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>',
  pencil: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>',
  trash: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>',
  gear: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg>',
  simulador: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="3" x2="3" y2="21"/><line x1="3" y1="21" x2="21" y2="21"/><path d="M7 15l3-4 3 2 5-6"/></svg>',
  propostas: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
  cadastros: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7h-9"/><path d="M14 17H5"/><circle cx="17" cy="17" r="3"/><circle cx="7" cy="7" r="3"/></svg>',
  custos: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
  precificacao: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
  logout: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
  menu: '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>',
  back: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>',
  estoque: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>',
  check: '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
  eye: '<svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
  eyeOff: '<svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>',
};
// Cria o NÓ svg de um ícone (DOMParser, não innerHTML — SVG constante e confiável).
function iconeSVG(name) {
  const doc = new DOMParser().parseFromString(ICONS[name] || '<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml');
  return doc.documentElement;
}
// Botão só-ícone. `title`/`aria-label` mantêm o texto pra acessibilidade e tooltip.
function iconBtn(name, title, danger) {
  const b = el('button', 'btn-icon' + (danger ? ' btn-icon-danger' : ''));
  b.type = 'button'; b.title = title; b.setAttribute('aria-label', title);
  b.appendChild(iconeSVG(name));
  return b;
}
function renderCrudList(container, opts) {
  const { items, columns, emptyMsg, onEdit, onRemove, editLabel, editIcon, extra, busca, rowDecorate, revisaoTabela } = opts;
  if (!items.length) {
    container.appendChild(el('p', 'empty', emptyMsg || 'Nada cadastrado ainda.'));
    return;
  }
  // Contador de "a revisar" (só quando há selo de revisão). Conta sobre TODOS os
  // itens, não só os filtrados pela busca — pra ele saber o total que falta.
  let resumoEl = null;
  function atualizarResumo() {
    if (!resumoEl) return;
    const faltam = items.filter(it => it && it.id != null && !estaRevisado(revisaoTabela, it.id)).length;
    clear(resumoEl);
    if (faltam > 0) { resumoEl.className = 'revisao-resumo'; resumoEl.appendChild(el('span', 'revisao-dot')); resumoEl.appendChild(document.createTextNode(faltam + (faltam === 1 ? ' a revisar' : ' a revisar'))); }
    else { resumoEl.className = 'revisao-resumo ok'; resumoEl.appendChild(iconeSVG('check')); resumoEl.appendChild(document.createTextNode('Tudo revisado')); }
  }
  if (revisaoTabela) { resumoEl = el('div', 'revisao-resumo'); container.appendChild(resumoEl); }
  function buildTable(lista, alvo) {
    clear(alvo);
    if (!lista.length) { const p = el('p', 'sub', 'Nenhum resultado para a busca.'); p.style.padding = '8px 2px'; alvo.appendChild(p); return; }
    const table = el('table', 'list');
    const thead = el('thead'); const trh = el('tr');
    if (revisaoTabela) { const th = el('th', 'col-revisao'); th.title = 'Revisão'; trh.appendChild(th); }
    columns.forEach(c => trh.appendChild(el('th', null, c.label)));
    trh.appendChild(el('th', null, ''));
    thead.appendChild(trh); table.appendChild(thead);
    const tbody = el('tbody');
    lista.forEach((item, i) => {
      const tr = el('tr');
      if (revisaoTabela) {
        const tdRev = el('td', 'col-revisao');
        if (item && item.id != null) tdRev.appendChild(revisaoBadge(revisaoTabela, item.id, atualizarResumo));
        tr.appendChild(tdRev);
      }
      columns.forEach(c => { const td = el('td', null, c.get(item)); td.setAttribute('data-label', c.label || ''); tr.appendChild(td); });
      const tdActions = el('td', 'col-acoes');
      const actions = el('div', 'row-actions');
      if (onEdit) { const b = iconBtn(editIcon || 'pencil', editLabel || 'Editar'); b.addEventListener('click', () => onEdit(item)); actions.appendChild(b); }
      (extra || []).forEach(a => { const b = iconBtn(a.icon || 'pencil', a.label); b.addEventListener('click', () => a.onClick(item)); actions.appendChild(b); });
      if (onRemove) { const b = iconBtn('trash', 'Excluir', true); b.addEventListener('click', () => onRemove(item)); actions.appendChild(b); }
      tdActions.appendChild(actions); tr.appendChild(tdActions);
      tbody.appendChild(tr);
      if (rowDecorate) rowDecorate(item, tr, i);
    });
    table.appendChild(tbody);
    // Container com scroll horizontal: em telas médias evita a tabela vazar do cartão;
    // no mobile o CSS (.list vira cartões) assume e não há scroll lateral.
    const wrap = el('div', 'table-wrap'); wrap.appendChild(table); alvo.appendChild(wrap);
  }
  if (busca) {
    const inp = el('input', 'input'); inp.type = 'text';
    inp.placeholder = (typeof busca === 'string') ? busca : 'Pesquisar…';
    // buscaSlot: renderiza a busca num container externo (ex.: no cabeçalho, ao
    // lado do botão "+ Cadastrar"); senão, acima da lista como antes.
    if (opts.buscaSlot) { clear(opts.buscaSlot); inp.style.cssText = 'width:100%; margin:0;'; opts.buscaSlot.appendChild(inp); }
    else { inp.style.cssText = 'max-width:360px; margin-bottom:10px;'; container.appendChild(inp); }
    const box = el('div'); container.appendChild(box);
    const filtrar = () => {
      const q = normalizarTxt(inp.value);
      const lista = !q ? items : items.filter(it => normalizarTxt(columns.map(c => String(c.get(it) == null ? '' : c.get(it))).join(' ')).includes(q));
      buildTable(lista, box);
    };
    inp.addEventListener('input', filtrar);
    filtrar();
    atualizarResumo();
    return;
  }
  // Sem busca: a tabela vai num box próprio para que o clear() do buildTable NÃO
  // apague o resumo (que fica no container, acima do box).
  const box = el('div'); container.appendChild(box);
  buildTable(items, box);
  atualizarResumo();
}

// Card "Faltam cadastrar" — mostra, no topo de uma lista, quantos itens-PAI ainda
// não têm nenhum filho (ex.: princípios sem medicamento; medicamentos sem
// apresentação). Um botão abre um popup com a lista inteira, e cada item tem um
// botão que já abre o cadastro do filho vinculado àquele pai — sem copiar/colar.
// Some quando não falta nada.
//   itens: [{ id, nome }]   onCadastrar(item): abre o cadastro já vinculado.
function cardPendencias(container, titulo, itens, dica, onCadastrar, cadastrarLabel) {
  if (!itens || !itens.length) return;
  const c = el('div', 'card');
  c.style.cssText = 'margin-bottom:14px; border-left:3px solid var(--amber, #B7791F); background:#FCF9F2;';
  const h = el('h2', null, 'Faltam cadastrar · ' + titulo + ' (' + itens.length + ')');
  h.style.fontSize = '16px'; c.appendChild(h);
  if (dica) { const p = el('p', 'sub', dica); p.style.marginTop = '-2px'; c.appendChild(p); }
  const acao = el('div'); acao.style.marginTop = '10px';
  const btn = el('button', 'btn btn-primary', 'Ver lista e cadastrar (' + itens.length + ')');
  btn.style.flex = 'none';
  btn.addEventListener('click', () => abrirListaPendencias(titulo, dica, itens, onCadastrar, cadastrarLabel));
  acao.appendChild(btn); c.appendChild(acao);
  container.appendChild(c);
}

// Popup com a lista completa de pendências. Cada linha: nome + botão que abre o
// cadastro daquele item. Tem busca no topo pra achar rápido quando são muitos.
function abrirListaPendencias(titulo, dica, itens, onCadastrar, cadastrarLabel) {
  const modal = el('div', 'modal');
  const backdrop = el('div', 'modal-backdrop');
  const card = el('div', 'modal-card');
  card.style.cssText = 'max-width:560px; width:100%; display:flex; flex-direction:column; max-height:82vh;';
  card.appendChild(el('h3', null, 'Faltam cadastrar · ' + titulo));
  if (dica) card.appendChild(el('p', 'sub', dica));

  const busca = el('input', 'input'); busca.type = 'text'; busca.placeholder = 'Pesquisar…';
  busca.style.margin = '10px 0'; card.appendChild(busca);

  const lista = el('div');
  lista.style.cssText = 'overflow-y:auto; flex:1; margin:0 -4px; border-top:1px solid #EFE6D4;';
  card.appendChild(lista);

  let done = false;
  const fechar = () => { if (done) return; done = true; document.removeEventListener('keydown', onKey); modal.remove(); };
  const onKey = (e) => { if (e.key === 'Escape') { e.preventDefault(); fechar(); } };

  function pintar(filtro) {
    clear(lista);
    const termo = (filtro || '').trim().toLowerCase();
    const vis = termo ? itens.filter(i => (i.nome || '').toLowerCase().includes(termo)) : itens;
    if (!vis.length) { lista.appendChild(el('p', 'sub', 'Nada encontrado.')); return; }
    vis.forEach(item => {
      const row = el('div');
      row.style.cssText = 'display:flex; align-items:center; justify-content:space-between; gap:12px; padding:9px 4px; border-bottom:1px solid #F1EAD9;';
      const nome = el('span', null, item.nome || '(sem nome)');
      nome.style.cssText = 'font-size:14px; color:#2b2b2b; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;';
      const b = el('button', 'btn btn-primary', cadastrarLabel || 'Cadastrar');
      b.style.cssText = 'flex:none; padding:6px 14px; font-size:13px;';
      b.addEventListener('click', () => { fechar(); onCadastrar(item); });
      row.appendChild(nome); row.appendChild(b); lista.appendChild(row);
    });
  }
  busca.addEventListener('input', () => pintar(busca.value));
  pintar('');

  const actions = el('div', 'modal-actions');
  const btnFechar = el('button', 'btn btn-ghost', 'Fechar');
  btnFechar.addEventListener('click', fechar);
  actions.appendChild(btnFechar); card.appendChild(actions);

  modal.appendChild(backdrop); modal.appendChild(card);
  document.body.appendChild(modal);
  backdrop.addEventListener('click', fechar);
  document.addEventListener('keydown', onKey);
  busca.focus();
}

// ── Navegação ─────────────────────────────────────────────────────────────────
// DIA A DIA (abas grandes na tela inicial): Simulador · Propostas.
// CONFIGURAÇÃO (só na engrenagem, quando precisar ajustar): Cadastros · Custos · Precificação.
const MAIN_TABS = [
  { id: 'simulador', label: 'Simulador', icon: 'simulador' },
  { id: 'propostas', label: 'Propostas', icon: 'propostas' },
];
const AREAS_MENU = [
  { id: 'cadastros',    label: 'Cadastros',    icon: 'cadastros',    hint: 'A base bruta: Produtos e Insumos.' },
  { id: 'custos',       label: 'Custos',       icon: 'custos',       hint: 'Estrutura, pessoas e variáveis.' },
  { id: 'precificacao', label: 'Precificação', icon: 'precificacao', hint: 'Estrutura de precificação de todos os serviços' },
  { id: 'estoque',      label: 'Estoque',      icon: 'estoque',      hint: 'Controle de estoque — sincronizado com o painel operacional.' },
];
// Rótulo/descrição de cada área (usado no topo do workspace).
function areaInfo(id) {
  return MAIN_TABS.concat(AREAS_MENU).find(a => a.id === id)
    || { id: 'simulador', label: 'Simulador', hint: '' };
}
const AREA_HINTS = {
  simulador: 'Monte a proposta e negocie preço, desconto e pagamento em tempo real.',
  propostas: 'Propostas salvas por paciente — o que foi oferecido em cada fechamento.',
};
// Sub-abas (menu suspenso) de cada área.
const CADASTROS_TABS = [
  { id: 'catalogo',        label: 'Produtos e Insumos', render: renderProdutos },
];
const CUSTOS_TABS = [
  { id: 'custosFixos',     label: 'Custos indiretos', render: renderCustosFixos },
  { id: 'profissionais',   label: 'Operacional',      render: renderProfissionais },
  { id: 'custoProdutos',   label: 'Farmácia',  render: renderCustoProdutos },
  { id: 'custosVariaveis', label: 'Variáveis', render: renderCustosVariaveis },
];
// Precificação = montar cada item (puxando de Cadastros + Custos) + formar o preço.
const PRECIFICACAO_TABS = [
  { id: 'consultas',       label: 'Consultas',       render: r => renderServicos(r, 'Consulta') },
  { id: 'cirurgias',       label: 'Cirurgias',       render: r => renderServicos(r, 'Cirurgia') },
  { id: 'procedimentos',   label: 'Procedimentos',   render: r => renderServicos(r, 'Procedimento') },
  { id: 'protocolos',      label: 'Protocolos',      render: renderProtocolos },
  { id: 'acompanhamentos', label: 'Acompanhamentos', render: renderProgramas },
];
function ehAreaSetup(a) { return a === 'cadastros' || a === 'custos' || a === 'precificacao'; }   // áreas com "Salvar" (estado)
function ehConfig(a) { return ehAreaSetup(a) || a === 'estoque'; }   // áreas dentro de Configurações (mostram a sidebar)
let currentArea = 'simulador';
// Dois modos: "dia a dia" (Simulador/Propostas) e "Configurações" (engrenagem).
// Guardam a última área de cada modo p/ a engrenagem e o "Voltar" voltarem certo.
let ultimoApp = 'simulador';        // última tela do dia a dia
let ultimaConfig = 'cadastros';     // última tela de Configurações
let currentCadastroTab = 'catalogo';
let currentCustoTab = 'custosFixos';
let currentPrecificacaoTab = 'consultas';

// Lembra em que "página" o usuário estava, pra o F5/refresh não jogar tudo de
// volta pro Simulador. É só preferência de tela (localStorage, por navegador) —
// não é dado da clínica, então fica no navegador.
const NAV_KEY = 'precificacao_nav_v1';
const NAV_AREAS_VALIDAS = ['simulador', 'propostas', 'cadastros', 'custos', 'precificacao', 'estoque'];
function salvarNav() {
  try {
    localStorage.setItem(NAV_KEY, JSON.stringify({
      area: currentArea, cadastroTab: currentCadastroTab, custoTab: currentCustoTab,
      precTab: currentPrecificacaoTab, prodSub: currentProdSub, cadNivel: currentCadNivel,
    }));
  } catch (e) {}
}
function restaurarNav() {
  currentArea = 'simulador';
  // sessionStorage sobrevive ao F5, mas é zerado ao FECHAR/reabrir a aba. Se não
  // existe, é uma abertura NOVA do app → começa no Simulador (não em Configurações).
  // Se existe, foi um F5 na mesma aba → restaura exatamente onde você estava.
  let mesmaAba = false;
  try { mesmaAba = !!sessionStorage.getItem('prec_sessao_ativa'); sessionStorage.setItem('prec_sessao_ativa', '1'); } catch (e) {}
  if (!mesmaAba) return;   // app aberto do zero → Simulador
  try {
    const n = JSON.parse(localStorage.getItem(NAV_KEY) || 'null');
    if (!n) return;
    if (NAV_AREAS_VALIDAS.includes(n.area)) currentArea = n.area;
    if (n.cadastroTab) currentCadastroTab = n.cadastroTab;
    if (n.custoTab) currentCustoTab = n.custoTab;
    if (n.precTab) currentPrecificacaoTab = n.precTab;
    if (n.prodSub) currentProdSub = n.prodSub;
    if (n.cadNivel) currentCadNivel = n.cadNivel;
  } catch (e) { currentArea = 'simulador'; }
}

// Migração de estado ao carregar (idempotente): serviços do modelo antigo
// (tempoMedio + profissionaisIds) → profissionais:[{profissionalId,tempo}];
// garante o array de programas.
function migrarEstado() {
  let mudou = false;
  (state.servicos || []).forEach(s => {
    if (!Array.isArray(s.profissionais)) {
      s.profissionais = (s.profissionaisIds || []).map(id => ({ profissionalId: id, tempo: s.tempoMedio }));
      mudou = true;
    }
  });
  if (!Array.isArray(state.programas)) { state.programas = []; mudou = true; }
  return mudou;
}

// ── Integração com o estoque (painel de operação) ──────────────
// Os produtos são espelho da tabela operacao_mounjaro_produtos (do catálogo desta tela). Aqui só se informa o CUSTO; a identidade
// (nome/categoria) vem do estoque. Categoria = as 3 subáreas.
const PROD_SUBAREAS = ['Medicamentos', 'Suplementos', 'Insumos', 'Produtos'];
const TABELA_ESTOQUE_PRODUTOS = 'operacao_mounjaro_produtos';
let currentProdSub = 'Medicamentos';
// Níveis do cadastro dentro da subárea Medicamentos (cadeia do estoque).
const CAD_NIVEIS = [{ id: 'principios', label: 'Princípios ativos' }, { id: 'medicamentos', label: 'Medicamentos' }, { id: 'apresentacoes', label: 'Apresentações' }];
let currentCadNivel = 'principios';
// Primeiro nível de cada subárea (Medicamentos e Suplementos têm cadeia de níveis;
// Insumos é cadastro simples). Usado ao trocar de subárea no seletor.
function primeiroNivel(sub) {
  if (sub === 'Suplementos') return 'pools';
  if (sub === 'Insumos') return 'insumos';
  if (sub === 'Produtos') return 'produtos';
  return 'principios';
}

// Pluraliza a unidade quando a quantidade > 1 (ex.: "30 cápsula" → "30 cápsulas").
// Símbolos de medida (mL, g, UI…) não pluralizam; unidade já no plural é mantida.
function pluralUn(unidade, qtd) {
  var u = String(unidade || '').trim();
  if (!u) return u;
  if (/^(ml|l|g|mg|mcg|kg|ui|un|ufc|meq|cm|mm|m)$/i.test(u)) return u;   // símbolos: não mudam
  var n = (typeof Calc !== 'undefined' && Calc.num) ? Calc.num(qtd) : parseFloat(String(qtd).replace(',', '.'));
  if (n > 1 && !/s$/i.test(u)) return u + 's';
  return u;
}

function normalizarSubarea(cat) {
  const c = String(cat || '').trim().toLowerCase();
  if (c.startsWith('supl')) return 'Suplementos';
  if (c.startsWith('insum')) return 'Insumos';
  if (c.startsWith('produt')) return 'Produtos';
  return 'Medicamentos';
}

// Puxa a lista viva do estoque e concilia com state.produtos (por id):
// atualiza nome/categoria dos existentes, insere os novos (custo em branco) e
// remove os que sumiram do estoque. Lança erro se não conseguir ler (offline).
async function sincronizarProdutosComEstoque() {
  const { data, error } = await sb
    .from(TABELA_ESTOQUE_PRODUTOS)
    .select('id, nome, categoria, status, unidade_medida, classe_terapeutica, subclasse, controle_regulatorio')
    .order('nome', { ascending: true });
  if (error) throw error;
  const ativos = (data || []).filter(p => (p.status || 'Ativo') !== 'Inativo');
  const idsEstoque = new Set(ativos.map(p => String(p.id)));
  ativos.forEach(e => {
    const id = String(e.id);
    const sub = normalizarSubarea(e.categoria);
    const nome = String(e.nome || '').trim();
    const existing = state.produtos.find(p => String(p.id) === id);
    if (existing) {
      existing.nome = nome;
      existing.categoria = sub;
      existing.doEstoque = true;
      existing.removidoDoEstoque = false;   // reativa se voltou ao estoque
      delete existing.removidoEm;
      existing.classe_terapeutica = e.classe_terapeutica || '';
      existing.subclasse = e.subclasse || '';
      existing.controle_regulatorio = e.controle_regulatorio || '';
      if (e.unidade_medida && !existing.unidade) existing.unidade = e.unidade_medida;
    } else {
      state.produtos.push({
        id, nome, categoria: sub, subcategoria: '', controlado: false,
        unidade: e.unidade_medida || '', variacoes: [novaVariacao()], doEstoque: true,
        classe_terapeutica: e.classe_terapeutica || '', subclasse: e.subclasse || '', controle_regulatorio: e.controle_regulatorio || '',
      });
    }
  });
  // Produtos que sumiram do estoque NÃO saem: ficam desativados, com aviso,
  // preservando o custo já digitado (só marca a data na primeira detecção).
  const hoje = new Date().toLocaleDateString('pt-BR');
  state.produtos.forEach(p => {
    if (p.doEstoque && !idsEstoque.has(String(p.id)) && !p.removidoDoEstoque) {
      p.removidoDoEstoque = true;
      p.removidoEm = hoje;
    }
  });
  persistDireto();   // sincronização é operação de sistema — não marca "pendente"
}

// Liga os CADASTROS NOVOS (Insumos e Suplementos em cadeia) à precificação:
// cada apresentação vira um "produto precificável" em state.produtos (origem
// 'catalogo'), reaproveitando todo o motor de custo. O custo BASE fica guardado
// nas variacoes (por id estável = apresentacaoId) — preservado entre sincronizações.
// Maior custo POR UNIDADE vindo do estoque, por apresentação (id). Usado pela regra
// MAX do custo na precificação (ideia C): junta os lotes de medicamento/suplemento/
// insumo e, por apresentação, guarda o maior valor_unitário. Se não houver entrada
// no estoque, a apresentação não entra no mapa (a precificação usa só o manual).
async function custoEstoquePorApresentacao() {
  const mapa = {};   // apid -> { min, max } do custo por unidade dos lotes
  const push = (apid, val) => {
    if (!apid) return; const v = Calc.num(val); if (!(v > 0)) return;
    const m = mapa[apid] || (mapa[apid] = { min: v, max: v });
    if (v > m.max) m.max = v; if (v < m.min) m.min = v;
  };
  try { const { data } = await sb.from('operacao_medicamento_lotes').select('medicamento_id,valor_unitario'); (data || []).forEach(l => push(String(l.medicamento_id), l.valor_unitario)); } catch (e) {}
  try { const { data } = await sb.from('operacao_suplemento_lotes').select('apresentacao_id,valor_unitario'); (data || []).forEach(l => push(String(l.apresentacao_id), l.valor_unitario)); } catch (e) {}
  try { const { data } = await sb.from('operacao_insumo_lotes').select('apresentacao_id,valor_unitario'); (data || []).forEach(l => push(String(l.apresentacao_id), l.valor_unitario)); } catch (e) {}
  return mapa;
}
// Extrai o id da apresentação a partir do id do produto do catálogo ('catmed:<id>' etc.).
function _apresIdDeCat(catId) {
  const s = String(catId || '');
  if (s.startsWith('catmed:')) return s.slice(7);
  if (s.startsWith('catins:')) return s.slice(7);
  if (s.startsWith('catsup:apr:')) return s.slice(11);
  if (s.startsWith('catsup:pool:apr:')) return s.slice(16);
  if (s.startsWith('catprod:')) return s.slice(8);   // revenda: sem lote → est fica null
  return null;   // pool sem apresentação não tem lote por apresentação
}
async function sincronizarCatalogoParaProdutos() {
  let insApres = [], insMap = {}, pools = [], compApres = [], compMap = {}, medApres = [], prodApres = [], prodMap = {};
  try {
    const [ia, ins, sp, sa, comps, ma, pa, prs] = await Promise.all([
      catListarInsumoApresentacoes(), catListarInsumos(),
      catListarPools(), catListarComponenteApresentacoes(), catListarComponentes(),
      catListarApresentacoes(),
      catListarProdutoApresentacoes(), catListarProdutosRev(),
    ]);
    insApres = ia; pools = sp; compApres = sa; medApres = ma; prodApres = pa;
    (ins || []).forEach(i => { insMap[String(i.id)] = i; });
    (comps || []).forEach(c => { compMap[String(c.id)] = c; });
    (prs || []).forEach(p => { prodMap[String(p.id)] = p; });
  } catch (e) { console.error('catálogo→produtos', e); return; }

  const novos = [];
  // Medicamentos: cada APRESENTAÇÃO da cadeia (marca+forma+dosagem+embalagem) vira produto.
  // Dedupe por conteúdo (marca+forma+dosagem) — o banco pode ter apresentações repetidas.
  const vistosMed = new Set();
  medApres.forEach(a => {
    const detalhe = [a.forma_farmaceutica, a.dosagem_texto].filter(Boolean).join(' · ');
    const princ = a.principio_ativo || '', com = a.nome_comercial || '';
    // Nome = princípio + nome comercial (ex.: "Aripiprazol · Genérico"); se forem iguais
    // ou faltar um, usa o que houver.
    const nomeBase = (princ && com && normalizarTxt(princ) !== normalizarTxt(com)) ? (princ + ' · ' + com) : (com || princ || 'Medicamento');
    const qtd = (a.quantidade_embalagem !== '' && a.quantidade_embalagem != null) ? a.quantidade_embalagem : '';
    // Dedupe inclui embalagem+quantidade+volume — senão apresentações que só mudam a
    // embalagem (Caixa 10 vs 30) ou o volume (100 vs 150 mL) colapsariam numa só.
    const chave = normalizarTxt(nomeBase + '|' + detalhe + '|' + (a.tipo_embalagem || '') + '|' + qtd + '|' + (a.volume_unidade || ''));
    if (vistosMed.has(chave)) return;   // pula a duplicata real (mesma tudo)
    vistosMed.add(chave);
    const vol = a.volume_unidade ? ' de ' + a.volume_unidade : '';
    const embalagem = (a.tipo_embalagem || '') + (qtd !== '' ? ' · ' + qtd + ' ' + pluralUn(a.unidade_interna || 'un', qtd) : '') + vol;
    novos.push({ id: 'catmed:' + a.id, categoria: 'Medicamentos', qtd: qtd,
      nome: nomeBase + (detalhe ? ' · ' + detalhe : ''),
      dose: { tipo: a.tipo_dosagem || '', valor: a.dose_valor, unidade: a.dose_unidade, volume: a.volume_unidade },
      farmacia: { nome: nomeBase, detalhe: detalhe || '—', embalagem: embalagem || '—' } });
  });
  insApres.forEach(a => {
    const insu = insMap[String(a.insumo_id)] || {};
    const specs = [];
    if (a.calibre) specs.push(a.calibre);
    if (a.medida_tamanho) specs.push(a.medida_tamanho);
    if (a.volume_valor !== '' && a.volume_valor != null) specs.push(a.volume_valor + (a.volume_unidade ? ' ' + a.volume_unidade : ''));
    const detalhe = specs.join(' · ');
    const qtd = (a.quantidade_internas !== '' && a.quantidade_internas != null) ? a.quantidade_internas : '';
    const embalagem = (a.tipo_embalagem || '') + (qtd !== '' ? ' · ' + qtd + ' ' + pluralUn(a.unidade_interna || 'un', qtd) : '');
    const nomeBase = insu.nome || a.insumo_nome || 'Insumo';
    novos.push({ id: 'catins:' + a.id, categoria: 'Insumos', qtd: qtd,
      nome: nomeBase + (detalhe ? ' · ' + detalhe : ''),
      farmacia: { nome: nomeBase, detalhe: detalhe || '—', embalagem: embalagem || '—' } });
  });
  // Produtos (revenda): cada APRESENTAÇÃO vira um item de catálogo (custo vem da
  // Farmácia — revenda não tem lote/estoque de custo). Assim entra na precificação.
  prodApres.forEach(a => {
    const prod = prodMap[String(a.produto_id)] || {};
    const specs = [];
    if (a.apresentacao) specs.push(a.apresentacao);
    if (a.dose_valor !== '' && a.dose_valor != null) specs.push(a.dose_valor + (a.dose_unidade ? ' ' + a.dose_unidade : ''));
    if (a.volume_valor !== '' && a.volume_valor != null) specs.push(a.volume_valor + (a.volume_unidade ? ' ' + a.volume_unidade : ''));
    const detalhe = specs.join(' · ');
    const qtd = (a.quantidade_internas !== '' && a.quantidade_internas != null) ? a.quantidade_internas : '';
    const embalagem = (a.tipo_embalagem || '') + (qtd !== '' ? ' · ' + qtd + ' ' + pluralUn(a.unidade_interna || 'un', qtd) : '');
    const nomeBase = prod.nome || a.produto_nome || 'Produto';
    novos.push({ id: 'catprod:' + a.id, categoria: 'Produtos', qtd: qtd,
      nome: nomeBase + (detalhe ? ' · ' + detalhe : ''),
      farmacia: { nome: nomeBase, detalhe: detalhe || '—', embalagem: embalagem || '—' } });
  });
  // Fórmulas compostas (pools): quando têm apresentação (suplemento_id), cada uma vira
  // produto com dose/embalagem/volume (igual às isoladas). Pools sem apresentação
  // aparecem no nível do pool (nome + fornecedor).
  let poolApres = [];
  try { poolApres = (await sb.from(TABELA_SUP_APRES).select('*').not('suplemento_id', 'is', null)).data || []; } catch (e) {}
  const poolNome = {}; pools.forEach(p => { poolNome[String(p.id)] = p.nome; });
  const poolsComApres = new Set();
  poolApres.forEach(a => {
    poolsComApres.add(String(a.suplemento_id));
    const base = poolNome[String(a.suplemento_id)] || a.suplemento_nome || 'Fórmula composta';
    const dose = (a.dose_valor != null && a.dose_valor !== '') ? a.dose_valor + (a.dose_unidade ? ' ' + a.dose_unidade : '') : '';
    const vol = a.peso_volume_unidade ? String(a.peso_volume_unidade) : '';
    const emb = [a.tipo_embalagem, vol].filter(Boolean).join(' · ') || '—';
    novos.push({ id: 'catsup:pool:apr:' + a.id, categoria: 'Suplementos', qtd: '',
      nome: base + ' (fórmula composta)' + (dose ? ' · ' + dose : '') + (vol ? ' · ' + vol : ''),
      farmacia: { nome: base + ' (fórmula composta)', detalhe: dose || 'Fórmula composta (mistura pronta)', embalagem: emb } });
  });
  pools.forEach(p => { if (poolsComApres.has(String(p.id))) return; novos.push({ id: 'catsup:pool:' + p.id, categoria: 'Suplementos', qtd: '',
    nome: (p.nome || 'Fórmula composta') + ' (fórmula composta)',
    farmacia: { nome: p.nome || 'Fórmula composta', detalhe: 'Fórmula composta (mistura pronta)', embalagem: p.fornecedor || '—' } }); });
  compApres.forEach(a => {
    const cc = compMap[String(a.componente_id)] || {};
    const dose = (a.dose_valor !== '' && a.dose_valor != null) ? a.dose_valor + (a.dose_unidade ? ' ' + a.dose_unidade : '') : '';
    const vol = a.peso_volume_unidade ? String(a.peso_volume_unidade) : '';
    const emb = [a.tipo_embalagem, vol].filter(Boolean).join(' · ') || '—';
    novos.push({ id: 'catsup:apr:' + a.id, categoria: 'Suplementos', qtd: '',
      nome: (cc.nome || 'Componente') + (dose ? ' · ' + dose : '') + (vol ? ' · ' + vol : ''),
      dose: { tipo: 'Dose por unidade', valor: a.dose_valor, unidade: a.dose_unidade, volume: a.peso_volume_unidade },
      farmacia: { nome: cc.nome || 'Componente', detalhe: dose || '—', embalagem: emb } });
  });

  const estoqueCusto = await custoEstoquePorApresentacao();   // maior custo/unid do estoque, por apresentação
  const anteriores = {};
  (state.produtos || []).forEach(p => { if (p.origem === 'catalogo') anteriores[p.id] = p; });
  const naoCatalogo = (state.produtos || []).filter(p => p.origem !== 'catalogo');
  const catalogo = novos.map(n => {
    const ant = anteriores[n.id];
    const custo = (ant && ant.variacoes && ant.variacoes[0]) ? ant.variacoes[0].custoEmbalagem : '';   // preserva o custo já digitado
    const vid = (ant && ant.variacoes && ant.variacoes[0] && ant.variacoes[0].id) || Store.uid();
    const apresId = _apresIdDeCat(n.id);
    const est = apresId ? estoqueCusto[apresId] : null;   // { min, max } do estoque, se houver
    const custoEstoqueUnit = est ? est.max : 0;           // ideia C: teto do estoque (usado no cálculo)
    const custoEstoqueUnitMin = est ? est.min : 0;        // ideia D: opção mais barata disponível
    // quantidade da embalagem vem do CADASTRO (auto) — no editor de custo é só o valor.
    const variacao = { id: vid, dosagem: '', quantidadeEmbalagem: (n.qtd !== '' && n.qtd != null) ? n.qtd : 1, custoEmbalagem: custo, custoEstoqueUnit: custoEstoqueUnit, custoEstoqueUnitMin: custoEstoqueUnitMin };
    return { id: n.id, nome: n.nome, categoria: n.categoria, origem: 'catalogo', doEstoque: false, variacoes: [variacao], farmacia: n.farmacia, dose: n.dose || null };
  });
  state.produtos = naoCatalogo.concat(catalogo);
  persistDireto();
}

// ── Cadastro do CATÁLOGO (Fase 1) — escreve nas MESMAS tabelas do estoque ──────
// Etapa 1: Princípio ativo (categoria Medicamentos) → operacao_mounjaro_produtos.
// Mesmos campos/normalização do painel de operação, para os dois apps baterem.
function normalizarTxt(s) {
  return String(s || '').trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
}
const CLASSES_TERAPEUTICAS = ['Analgésico', 'Anti-inflamatório', 'Antidepressivo', 'Antipsicótico', 'Ansiolítico', 'Anticonvulsivante', 'Estabilizador do humor', 'Hipnótico', 'Sedativo', 'Anestésico geral', 'Anestésico local', 'Antiemético', 'Anti-histamínico', 'Corticoide', 'Laxante', 'Antiulceroso', 'Antidiabético', 'Antibiótico'];
const CONTROLE_REGULATORIO = ['Sem controle especial', 'Venda sob prescrição', 'Retinoides sistêmicos (C2)', 'Imunossupressores (C3)', 'Antirretrovirais (C4)', 'Anabolizantes (C5)', 'Entorpecentes (A1)', 'Entorpecentes (A2)', 'Psicotrópicos (A3)', 'Psicotrópicos (B1)', 'Psicotrópicos (B2)'];
const SUBCLASSES_DEFAULT = {
  'Analgésico': ['Analgésicos não opioides', 'Opioides fracos', 'Opioides fortes', 'Agonistas opioides', 'Agonistas-antagonistas opioides', 'Analgésicos de ação central'],
  'Anti-inflamatório': ['Anti-inflamatórios não esteroides (AINEs)', 'Inibidores seletivos da COX-2', 'Corticoides', 'Anti-inflamatórios tópicos', 'Antirreumáticos modificadores da doença'],
  'Antidepressivo': ['Inibidores seletivos da recaptação de serotonina (ISRS)', 'Inibidores da recaptação de serotonina e noradrenalina (IRSN)', 'Antidepressivos tricíclicos', 'Inibidores da monoaminoxidase (IMAO)', 'Antidepressivos noradrenérgicos e serotoninérgicos', 'Moduladores da serotonina', 'Inibidores da recaptação de noradrenalina e dopamina'],
  'Antipsicótico': ['Antipsicóticos típicos', 'Antipsicóticos atípicos', 'Agonistas parciais dopaminérgicos', 'Antagonistas dopaminérgicos', 'Antagonistas serotoninérgicos e dopaminérgicos'],
  'Ansiolítico': ['Benzodiazepínicos', 'Azapironas', 'Anti-histamínicos com ação ansiolítica', 'Moduladores gabapentinoides'],
  'Anticonvulsivante': ['Bloqueadores de canais de sódio', 'Moduladores de canais de cálcio', 'Potencializadores do GABA', 'Antagonistas glutamatérgicos', 'Ligantes da proteína SV2A', 'Inibidores da anidrase carbônica'],
  'Estabilizador do humor': ['Sais de lítio', 'Anticonvulsivantes estabilizadores do humor', 'Antipsicóticos com ação estabilizadora'],
  'Hipnótico': ['Benzodiazepínicos hipnóticos', 'Não benzodiazepínicos', 'Agonistas melatoninérgicos', 'Antagonistas de orexina', 'Barbitúricos'],
  'Sedativo': ['Benzodiazepínicos hipnóticos', 'Não benzodiazepínicos', 'Agonistas melatoninérgicos', 'Antagonistas de orexina', 'Barbitúricos'],
  'Antiemético': ['Antagonistas dopaminérgicos', 'Antagonistas serotoninérgicos 5-HT3', 'Anti-histamínicos H1', 'Antagonistas de neurocinina NK1', 'Anticolinérgicos', 'Canabinoides antieméticos'],
  'Anti-histamínico': ['Anti-histamínicos de primeira geração', 'Anti-histamínicos de segunda geração', 'Anti-histamínicos tópicos', 'Antagonistas H2'],
  'Corticoide': ['Glicocorticoides', 'Mineralocorticoides', 'Corticoides sistêmicos', 'Corticoides tópicos', 'Corticoides inalatórios'],
  'Laxante': ['Formadores de massa', 'Osmóticos', 'Estimulantes', 'Emolientes', 'Lubrificantes', 'Agonistas de receptores intestinais'],
  'Antiulceroso': ['Antiácidos', 'Inibidores da bomba de prótons', 'Antagonistas dos receptores H2', 'Protetores da mucosa gástrica', 'Análogos de prostaglandinas'],
  'Antidiabético': ['Biguanidas', 'Sulfonilureias', 'Meglitinidas', 'Inibidores de DPP-4', 'Agonistas de GLP-1', 'Inibidores de SGLT2', 'Tiazolidinedionas', 'Inibidores da alfa-glicosidase', 'Insulinas de ação rápida', 'Insulinas de ação intermediária', 'Insulinas de ação prolongada'],
  'Antibiótico': ['Penicilinas', 'Cefalosporinas', 'Carbapenêmicos', 'Monobactâmicos', 'Macrolídeos', 'Lincosamidas', 'Tetraciclinas', 'Aminoglicosídeos', 'Quinolonas e fluoroquinolonas', 'Sulfonamidas', 'Glicopeptídeos', 'Oxazolidinonas', 'Nitroimidazóis', 'Rifamicinas', 'Polimixinas'],
};
function subclassesDe(classe) {
  const base = SUBCLASSES_DEFAULT[classe] || [];
  const extra = ((state && state.subclassesExtra && state.subclassesExtra[classe]) || []);
  return base.concat(extra.filter(x => base.indexOf(x) < 0));
}
// Listas cadastráveis: defaults + extras salvos no estado (aparecem nas próximas).
function classesTerapeuticasAll() {
  const ex = (state && state.classesTerapeuticasExtra) || [];
  return CLASSES_TERAPEUTICAS.concat(ex.filter(x => CLASSES_TERAPEUTICAS.indexOf(x) < 0));
}
function controlesRegulatoriosAll() {
  const ex = (state && state.controlesExtra) || [];
  return CONTROLE_REGULATORIO.concat(ex.filter(x => CONTROLE_REGULATORIO.indexOf(x) < 0));
}
// Salva um valor novo numa lista de extras do estado e grava na hora.
function _addExtra(campo, valor, classePai) {
  valor = String(valor || '').trim(); if (!valor) return;
  if (campo === 'subclasse') {
    state.subclassesExtra = state.subclassesExtra || {};
    const arr = state.subclassesExtra[classePai] = state.subclassesExtra[classePai] || [];
    if (arr.indexOf(valor) < 0) arr.push(valor);
  } else {
    const key = campo === 'classe' ? 'classesTerapeuticasExtra' : 'controlesExtra';
    state[key] = state[key] || [];
    if (state[key].indexOf(valor) < 0) state[key].push(valor);
  }
  try { guardarCopia(); salvarRemoto(); } catch (e) { console.error(e); }
}

// Cadastra um princípio ativo (Medicamentos) na tabela compartilhada do estoque.
async function catCadastrarPrincipio(dados) {
  const principio = String(dados.principio_ativo || '').trim();
  if (!principio) throw new Error('Informe o nome do princípio ativo.');
  const payload = {
    nome: principio, categoria: 'Medicamentos', unidade_medida: 'mg', estoque_minimo: 0,
    status: dados.status || 'Ativo',
    principio_ativo: principio, principio_ativo_norm: normalizarTxt(principio),
    classe_terapeutica: dados.classe_terapeutica || null,
    subclasse: dados.subclasse || null,
    mecanismo_acao: dados.mecanismo_acao || null,
    controle_regulatorio: dados.controle_regulatorio || null,
    observacoes: dados.observacoes || null,
  };
  const { error } = await sb.from(TABELA_ESTOQUE_PRODUTOS).insert(payload);
  if (error) {
    if (/23505|duplicate|unique/i.test(String(error.message || error))) throw new Error('Este princípio ativo já está cadastrado.');
    throw error;
  }
  return { ok: true };
}

// Busca a linha completa de um princípio (para editar os campos clínicos).
async function catBuscarPrincipio(id) {
  const { data, error } = await sb.from(TABELA_ESTOQUE_PRODUTOS)
    .select('id, principio_ativo, nome, classe_terapeutica, subclasse, mecanismo_acao, controle_regulatorio, observacoes, status')
    .eq('id', String(id)).limit(1);
  if (error) throw error;
  return (data && data[0]) || null;
}

async function catAtualizarPrincipio(dados) {
  const id = String(dados.id || '').trim();
  if (!id) throw new Error('princípio sem identificador.');
  const principio = String(dados.principio_ativo || '').trim();
  if (!principio) throw new Error('Informe o nome do princípio ativo.');
  const patch = {
    nome: principio, principio_ativo: principio, principio_ativo_norm: normalizarTxt(principio),
    classe_terapeutica: dados.classe_terapeutica || null,
    subclasse: dados.subclasse || null,
    mecanismo_acao: dados.mecanismo_acao || null,
    controle_regulatorio: dados.controle_regulatorio || null,
    observacoes: dados.observacoes || null,
    status: dados.status || 'Ativo',
  };
  const { error } = await sb.from(TABELA_ESTOQUE_PRODUTOS).update(patch).eq('id', id);
  if (error) {
    if (/23505|duplicate|unique/i.test(String(error.message || error))) throw new Error('Este princípio ativo já está cadastrado.');
    throw error;
  }
  return { ok: true };
}

const TABELA_MED_LOTES = 'operacao_medicamento_lotes';
const TABELA_MED_SAIDAS = 'operacao_medicamento_saidas';

// Conta os lotes de estoque ligados a esta cadeia (fabricantes / apresentações).
async function _contarLotesMed({ fabIds }) {
  if (!fabIds || !fabIds.length) return 0;
  const { data, error } = await sb.from(TABELA_MED_LOTES).select('id').in('produto_fabricante_id', fabIds);
  if (error) throw error;
  return (data || []).length;
}

// Delete tolerante: se a coluna/tabela de estoque não existir nesse banco, ignora.
async function _delEstoquePor(table, col, ids) {
  if (!ids || !ids.length) return;
  const { error } = await sb.from(table).delete().in(col, ids);
  if (error) {
    const msg = String(error.code || error.message || error);
    if (/42703|42P01|does not exist|column .* of relation|relation .* does not exist/i.test(msg)) return;
    throw error;
  }
}

// Apaga o ESTOQUE (saídas + lotes) da cadeia, na ordem certa (filhos antes dos pais).
async function _apagarEstoqueMedicamento({ fabIds, apresIds }) {
  await _delEstoquePor(TABELA_MED_SAIDAS, 'produto_fabricante_id', fabIds);
  await _delEstoquePor(TABELA_MED_SAIDAS, 'medicamento_id', apresIds);
  await _delEstoquePor(TABELA_MED_LOTES, 'produto_fabricante_id', fabIds);
  await _delEstoquePor(TABELA_MED_LOTES, 'medicamento_id', apresIds);
}

// Levanta a cadeia (apresentações + fabricantes) de um princípio.
async function _cadeiaPrincipio(pid) {
  const { data: aps, error: eAps } = await sb.from(TABELA_APRESENTACOES).select('id').eq('principio_ativo_id', pid);
  if (eAps) throw eAps;
  const apresIds = (aps || []).map(a => String(a.id));
  let fabIds = [];
  if (apresIds.length) {
    const { data: fabs, error: eF } = await sb.from(TABELA_PROD_FAB).select('id').in('apresentacao_id', apresIds);
    if (eF) throw eF;
    fabIds = (fabs || []).map(f => String(f.id));
  }
  return { apresIds, fabIds };
}

// Quantos lotes de estoque estão presos a este princípio? (para o aviso na tela)
async function catContarEstoquePrincipio(id) {
  const { fabIds } = await _cadeiaPrincipio(String(id));
  return _contarLotesMed({ fabIds });
}

async function catExcluirPrincipio(id) {
  const pid = String(id);
  const { apresIds, fabIds } = await _cadeiaPrincipio(pid);
  // Apaga também o ESTOQUE (saídas + lotes) — a tela já confirmou isso com o usuário.
  await _apagarEstoqueMedicamento({ fabIds, apresIds });
  // Cadeia do catálogo: fabricante → apresentação → marca → princípio.
  if (fabIds.length) { const { error } = await sb.from(TABELA_PROD_FAB).delete().in('id', fabIds); if (error) throw error; }
  { const { error } = await sb.from(TABELA_APRESENTACOES).delete().eq('principio_ativo_id', pid); if (error) throw error; }
  { const { error } = await sb.from(TABELA_MARCAS).delete().eq('principio_ativo_id', pid); if (error) throw error; }
  { const { error } = await sb.from(TABELA_ESTOQUE_PRODUTOS).delete().eq('id', pid); if (error) throw error; }
  return { ok: true };
}

// ── Suplementos e Insumos (produto simples) → operacao_mounjaro_produtos ──────
const UNIDADES_MEDIDA = ['un', 'mg', 'ml', 'g', 'mcg', 'UI'];
async function catCadastrarProdutoGeral(dados) {
  const nome = String(dados.nome || '').trim();
  if (!nome) throw new Error('Informe o nome.');
  const { error } = await sb.from(TABELA_ESTOQUE_PRODUTOS).insert({
    nome, categoria: dados.categoria, unidade_medida: dados.unidade_medida || 'un',
    estoque_minimo: Number(dados.estoque_minimo) || 0, status: dados.status || 'Ativo',
  });
  if (error) {
    if (/23505|duplicate|unique/i.test(String(error.message || error))) throw new Error('Este item já está cadastrado.');
    throw error;
  }
  return { ok: true };
}
async function catBuscarProdutoGeral(id) {
  const { data, error } = await sb.from(TABELA_ESTOQUE_PRODUTOS)
    .select('id, nome, categoria, unidade_medida, estoque_minimo, status').eq('id', String(id)).limit(1);
  if (error) throw error;
  return (data && data[0]) || null;
}
async function catAtualizarProdutoGeral(dados) {
  const id = String(dados.id || '').trim(); if (!id) throw new Error('item sem identificador.');
  const nome = String(dados.nome || '').trim(); if (!nome) throw new Error('Informe o nome.');
  const { error } = await sb.from(TABELA_ESTOQUE_PRODUTOS).update({
    nome, unidade_medida: dados.unidade_medida || 'un',
    estoque_minimo: Number(dados.estoque_minimo) || 0, status: dados.status || 'Ativo',
  }).eq('id', id);
  if (error) throw error;
  return { ok: true };
}

// ── Nível 2: Medicamento (marca comercial) → operacao_medicamento_marcas ──────
const TABELA_MARCAS = 'operacao_medicamento_marcas';
async function catListarMarcas() {
  const { data, error } = await sb.from(TABELA_MARCAS).select('*').order('nome_comercial', { ascending: true });
  if (error) throw error;
  // nome do princípio ativo vem dos produtos já espelhados
  const nomePorId = {};
  (state.produtos || []).forEach(p => { nomePorId[String(p.id)] = p.nome || ''; });
  return (data || []).map(m => ({
    id: String(m.id), nome_comercial: m.nome_comercial || '',
    principio_ativo_id: m.principio_ativo_id ? String(m.principio_ativo_id) : '',
    principio_ativo: m.principio_ativo_id ? (nomePorId[String(m.principio_ativo_id)] || '—') : '—',
    status: m.status || 'Ativo', observacoes: m.observacoes || '',
  }));
}
async function catCadastrarMarca(dados) {
  const nome = String(dados.nome_comercial || '').trim();
  if (!nome) throw new Error('Informe o nome do medicamento.');
  const { error } = await sb.from(TABELA_MARCAS).insert({
    nome_comercial: nome, nome_comercial_norm: normalizarTxt(nome),
    principio_ativo_id: dados.principio_ativo_id || null,
    status: dados.status || 'Ativo', observacoes: dados.observacoes || null,
  });
  if (error) throw error;
  return { ok: true };
}
async function catAtualizarMarca(dados) {
  const id = String(dados.id || '').trim();
  if (!id) throw new Error('medicamento sem identificador.');
  const nome = String(dados.nome_comercial || '').trim();
  if (!nome) throw new Error('Informe o nome do medicamento.');
  const { error } = await sb.from(TABELA_MARCAS).update({
    nome_comercial: nome, nome_comercial_norm: normalizarTxt(nome),
    principio_ativo_id: dados.principio_ativo_id || null,
    status: dados.status || 'Ativo', observacoes: dados.observacoes || null,
  }).eq('id', id);
  if (error) throw error;
  // Propaga o nome (denormalizado) para as apresentações desta marca — senão elas
  // ficam com o nome antigo. O estoque já faz isso; mantém os dois apps em sincronia.
  const prin = (state.produtos || []).find(p => String(p.id) === String(dados.principio_ativo_id));
  const patch = { nome_comercial: nome };
  if (prin) patch.principio_ativo = prin.nome || prin.principio_ativo || null;
  try { await sb.from(TABELA_APRESENTACOES).update(patch).eq('marca_id', id); } catch (e) { console.warn('propagação de nome falhou (não-fatal):', e); }
  return { ok: true };
}
// Conta o estoque (lotes) de TODAS as apresentações do medicamento — p/ avisar antes de excluir.
async function catContarEstoqueMarca(id) {
  const { data: aps, error } = await sb.from(TABELA_APRESENTACOES).select('id').eq('marca_id', String(id));
  if (error) throw error;
  const apresIds = (aps || []).map(a => String(a.id));
  if (!apresIds.length) return 0;
  const { data: fabs } = await sb.from(TABELA_PROD_FAB).select('id').in('apresentacao_id', apresIds);
  const fabIds = (fabs || []).map(f => String(f.id));
  return _contarLotesMed({ fabIds });
}
async function catExcluirMarca(id) {
  const mid = String(id);
  // CASCATA: apaga apresentações do medicamento + seus fabricantes + estoque (lotes/saídas).
  // Sem isso, as apresentações ficavam órfãs e voltavam como "produto fantasma" na precificação.
  const { data: aps, error: eA } = await sb.from(TABELA_APRESENTACOES).select('id').eq('marca_id', mid);
  if (eA) throw eA;
  const apresIds = (aps || []).map(a => String(a.id));
  if (apresIds.length) {
    const { data: fabs } = await sb.from(TABELA_PROD_FAB).select('id').in('apresentacao_id', apresIds);
    const fabIds = (fabs || []).map(f => String(f.id));
    await _apagarEstoqueMedicamento({ fabIds, apresIds });
    if (fabIds.length) { const { error } = await sb.from(TABELA_PROD_FAB).delete().in('id', fabIds); if (error) throw error; }
    const { error: eDel } = await sb.from(TABELA_APRESENTACOES).delete().in('id', apresIds); if (eDel) throw eDel;
  }
  const { error } = await sb.from(TABELA_MARCAS).delete().eq('id', mid);
  if (error) throw error;
  return { ok: true };
}

// ── Nível 3: Apresentação (dose/forma/embalagem) → operacao_medicamentos ──────
const TABELA_APRESENTACOES = 'operacao_medicamentos';
const FORMAS_FARMACEUTICAS = ['Comprimido', 'Cápsula', 'Drágea', 'Solução oral', 'Suspensão oral', 'Xarope', 'Gotas', 'Sachê', 'Pó', 'Granulado', 'Solução injetável', 'Suspensão injetável', 'Emulsão injetável', 'Creme', 'Pomada', 'Gel', 'Loção', 'Spray nasal', 'Aerossol', 'Adesivo transdérmico', 'Supositório', 'Óvulo vaginal'];
const VIAS_ADMINISTRACAO = ['Oral', 'Sublingual', 'Bucal', 'Intravenosa', 'Intramuscular', 'Subcutânea', 'Intradérmica', 'Intranasal', 'Inalatória', 'Tópica', 'Transdérmica', 'Retal', 'Otológica'];
const TIPOS_EMBALAGEM = ['Caixa', 'Frasco', 'Ampola', 'Blister', 'Envelope/Sachê', 'Bisnaga', 'Tubo', 'Pote', 'Bolsa', 'Flaconete'];
const TIPOS_LIBERACAO = ['Imediata', 'Prolongada', 'Controlada', 'Retardada', 'Lenta', 'Modificada', 'Gastro-resistente'];
const TIPOS_DOSAGEM = ['Dose por unidade', 'Concentração', 'Percentual', 'Potência', 'Não se aplica'];
const UNIDADES_INTERNAS = ['comprimido', 'comprimidos', 'cápsula', 'cápsulas', 'drágea', 'drágeas', 'ampola', 'ampolas', 'frasco', 'frascos', 'sachê', 'sachês', 'seringa', 'seringas', 'mL', 'dose', 'doses', 'unidade', 'unidades'];
const TIPO_DOSE_CFG = {
  'Dose por unidade': { unidades: ['mg', 'mcg', 'g', 'UI', 'mEq'], refs: ['comprimido', 'cápsula', 'drágea', 'sachê', 'dose', 'acionamento', 'seringa', 'unidade', 'não se aplica'] },
  'Concentração':     { unidades: ['mg', 'mcg', 'g', 'UI'], refs: ['mL', 'L', 'g'] },
  'Percentual':       { unidades: ['%'], refs: [] },
  'Potência':         { unidades: ['UI', 'U'], refs: ['mL', 'frasco', 'ampola', 'dose', 'não se aplica'] },
  'Não se aplica':    { unidades: [], refs: [] },
};
// Monta a descrição da dosagem: "50 mg/comprimido", "1 mg/mL", "0,9%".
function gerarDosagemTexto(d) {
  const valor = String(d.dose_valor || '').trim();
  if (!valor) return '';
  const un = d.dose_unidade || '', ref = d.dose_referencia || '', tipo = d.tipo_dosagem || '';
  if (tipo === 'Percentual' || un === '%') return valor + (un === '%' ? '%' : (un ? ' ' + un : ''));
  const vu = valor + (un ? ' ' + un : '');
  if (ref && ref !== 'não se aplica' && tipo !== 'Não se aplica') return vu + '/' + ref;
  return vu;
}
// Denormaliza nome/princípio da marca (mesmo _dadosDaMarca do operacao.js).
async function catDadosDaMarca(marcaId) {
  const { data: md, error } = await sb.from(TABELA_MARCAS).select('*').eq('id', String(marcaId)).limit(1);
  if (error) throw error;
  const marca = md && md[0]; if (!marca) throw new Error('Medicamento (marca) não encontrado.');
  let prNome = '';
  if (marca.principio_ativo_id) {
    const { data: pd } = await sb.from(TABELA_ESTOQUE_PRODUTOS).select('principio_ativo, nome').eq('id', String(marca.principio_ativo_id)).limit(1);
    if (pd && pd[0]) prNome = pd[0].principio_ativo || pd[0].nome || '';
  }
  return { marca, principioNome: prNome };
}
async function catListarApresentacoes() {
  const { data, error } = await sb.from(TABELA_APRESENTACOES).select('*').order('nome_comercial', { ascending: true });
  if (error) throw error;
  return (data || []).map(m => ({
    id: String(m.id), marca_id: m.marca_id ? String(m.marca_id) : '', nome_comercial: m.nome_comercial || '',
    principio_ativo: m.principio_ativo || '', forma_farmaceutica: m.forma_farmaceutica || '', via_administracao: m.via_administracao || '',
    tipo_liberacao: m.tipo_liberacao || '', tipo_dosagem: m.tipo_dosagem || '', dose_valor: m.dose_valor || '',
    dose_unidade: m.dose_unidade || '', dose_referencia: m.dose_referencia || '', dosagem_texto: m.dosagem_texto || '',
    volume_unidade: m.volume_unidade || '', quantidade_embalagem: m.quantidade_embalagem || '', tipo_embalagem: m.unidade_estoque || '',
    unidade_interna: m.unidade_interna || '', status: m.status || 'Ativo', observacoes: m.observacoes || '',
  }));
}
function _payloadApresentacao(dados, marca, principioNome) {
  return {
    marca_id: String(dados.marca_id), principio_ativo_id: marca.principio_ativo_id || null,
    principio_ativo: principioNome, nome_comercial: marca.nome_comercial || null,
    forma_farmaceutica: dados.forma_farmaceutica || null, via_administracao: dados.via_administracao || null, tipo_liberacao: dados.tipo_liberacao || null,
    tipo_dosagem: dados.tipo_dosagem || null, dose_valor: dados.dose_valor || null, dose_unidade: dados.dose_unidade || null,
    dose_referencia: dados.dose_referencia || null, dosagem_texto: gerarDosagemTexto(dados) || null,
    volume_unidade: dados.volume_unidade || null, unidade_estoque: dados.tipo_embalagem || null,
    quantidade_embalagem: dados.quantidade_embalagem || null, unidade_interna: dados.unidade_interna || null,
    status: dados.status || 'Ativo', observacoes: dados.observacoes || null,
  };
}
async function catCadastrarApresentacao(dados) {
  if (!String(dados.marca_id || '').trim()) throw new Error('Selecione o medicamento.');
  const d = await catDadosDaMarca(dados.marca_id);
  const payload = _payloadApresentacao(dados, d.marca, d.principioNome);
  // Trava de duplicata: uma apresentação (medicamento + forma + dose + embalagem) só
  // pode existir UMA vez. O que varia entre compras (fabricante/lote/preço) é registrado
  // no Estoque, não aqui. Evita o "custo em branco" causado por apresentações repetidas.
  const norm = v => normalizarTxt(String(v == null ? '' : v));
  const { data: iguais } = await sb.from(TABELA_APRESENTACOES)
    .select('id,forma_farmaceutica,dosagem_texto,unidade_estoque,quantidade_embalagem,volume_unidade')
    .eq('marca_id', payload.marca_id);
  const jaExiste = (iguais || []).some(a =>
    norm(a.forma_farmaceutica) === norm(payload.forma_farmaceutica) &&
    norm(a.dosagem_texto) === norm(payload.dosagem_texto) &&
    norm(a.unidade_estoque) === norm(payload.unidade_estoque) &&
    norm(a.quantidade_embalagem) === norm(payload.quantidade_embalagem) &&
    norm(a.volume_unidade) === norm(payload.volume_unidade));
  if (jaExiste) throw new Error('Essa apresentação já está cadastrada (mesmo medicamento, forma, dose e embalagem). Fabricante e lote você registra no Estoque, não aqui.');
  const { error } = await sb.from(TABELA_APRESENTACOES).insert(payload);
  if (error) throw error; return { ok: true };
}
async function catAtualizarApresentacao(dados) {
  const id = String(dados.id || '').trim(); if (!id) throw new Error('apresentação sem identificador.');
  if (!String(dados.marca_id || '').trim()) throw new Error('Selecione o medicamento.');
  const d = await catDadosDaMarca(dados.marca_id);
  const { error } = await sb.from(TABELA_APRESENTACOES).update(_payloadApresentacao(dados, d.marca, d.principioNome)).eq('id', id);
  if (error) throw error; return { ok: true };
}
// Cadeia (fabricantes) de uma apresentação isolada.
async function _cadeiaApresentacao(apid) {
  const { data: fabs, error: eF } = await sb.from(TABELA_PROD_FAB).select('id').eq('apresentacao_id', apid);
  if (eF) throw eF;
  return { apresIds: [apid], fabIds: (fabs || []).map(f => String(f.id)) };
}

async function catContarEstoqueApresentacao(id) {
  const { fabIds } = await _cadeiaApresentacao(String(id));
  return _contarLotesMed({ fabIds });
}

async function catExcluirApresentacao(id) {
  const apid = String(id);
  const { apresIds, fabIds } = await _cadeiaApresentacao(apid);
  // Apaga também o ESTOQUE (saídas + lotes) — a tela já confirmou isso com o usuário.
  await _apagarEstoqueMedicamento({ fabIds, apresIds });
  if (fabIds.length) { const { error } = await sb.from(TABELA_PROD_FAB).delete().in('id', fabIds); if (error) throw error; }
  const { error } = await sb.from(TABELA_APRESENTACOES).delete().eq('id', apid);
  if (error) throw error; return { ok: true };
}

// ── Nível 4: Produto por fabricante → operacao_produtos_fabricante ────────────
const TABELA_PROD_FAB = 'operacao_produtos_fabricante';
const CATEGORIAS_REGULATORIAS = ['Referência', 'Genérico', 'Similar'];
async function catListarProdutosFabricante() {
  const { data, error } = await sb.from(TABELA_PROD_FAB).select('*').order('created_at', { ascending: false });
  if (error) throw error;
  // junta info da apresentação
  const apMap = {};
  try {
    const { data: aps } = await sb.from(TABELA_APRESENTACOES).select('id, nome_comercial, dosagem_texto, forma_farmaceutica, principio_ativo');
    (aps || []).forEach(a => { apMap[String(a.id)] = a; });
  } catch (e) {}
  return (data || []).map(p => {
    const ap = apMap[String(p.apresentacao_id)] || {};
    return {
      id: String(p.id), apresentacao_id: p.apresentacao_id ? String(p.apresentacao_id) : '',
      fabricante: p.fabricante || '', categoria_regulatoria: p.categoria_regulatoria || '',
      registro_anvisa: p.registro_anvisa || '', ean_gtin: p.ean_gtin || '', codigo_fabricante: p.codigo_fabricante || '',
      status: p.status || 'Ativo', observacoes: p.observacoes || '',
      nome_comercial: ap.nome_comercial || '', dosagem_texto: ap.dosagem_texto || '', forma_farmaceutica: ap.forma_farmaceutica || '',
    };
  });
}
function _payloadFab(dados) {
  return {
    apresentacao_id: String(dados.apresentacao_id), fabricante: dados.fabricante || null,
    categoria_regulatoria: dados.categoria_regulatoria || null, registro_anvisa: dados.registro_anvisa || null,
    ean_gtin: dados.ean_gtin || null, codigo_fabricante: dados.codigo_fabricante || null,
    status: dados.status || 'Ativo', observacoes: dados.observacoes || null,
  };
}
async function catCadastrarProdutoFabricante(dados) {
  if (!String(dados.apresentacao_id || '').trim()) throw new Error('Selecione a apresentação.');
  const { error } = await sb.from(TABELA_PROD_FAB).insert(_payloadFab(dados));
  if (error) throw error; return { ok: true };
}
async function catAtualizarProdutoFabricante(dados) {
  const id = String(dados.id || '').trim(); if (!id) throw new Error('produto sem identificador.');
  if (!String(dados.apresentacao_id || '').trim()) throw new Error('Selecione a apresentação.');
  const { error } = await sb.from(TABELA_PROD_FAB).update(_payloadFab(dados)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirProdutoFabricante(id) {
  const { error } = await sb.from(TABELA_PROD_FAB).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// ═══════════════════════ MÓDULO SUPLEMENTOS ═══════════════════════
// DOIS cadastros separados (não se misturam — estoques diferentes):
//  • POOL (comprado pronto): nome comercial + composição (componente+dose) + fornecedor.
//  • COMPONENTE PURO: componente único → apresentações (doses) → fabricantes.
const SUP_NIVEIS = [
  { id: 'pools', label: 'Fórmulas compostas' },
  { id: 'componentes', label: 'Componentes' },
  { id: 'apresentacoes', label: 'Apresentações' },
];
// Categorias e unidades (dropdowns).
const SUP_CAT_COMPONENTE = ['Vitamina', 'Mineral', 'Aminoácido', 'Ácido graxo', 'Probiótico', 'Prebiótico', 'Extrato vegetal / Fitonutriente', 'Coenzima', 'Fibra', 'Carboidrato', 'Proteína / Peptídeo', 'Enzima', 'Outro'];
const SUP_UNIDADES_COMPONENTE = ['mg', 'g', 'mcg', 'UI', 'UFC'];
// Nível 2 (suplemento): classificação interna (não regulatória).
const SUP_CAT_SUPLEMENTO = ['Nootrópico / Cognição', 'Sono / Relaxamento', 'Humor / Emocional', 'Energia / Metabolismo', 'Imunidade', 'Saúde intestinal / Probiótico', 'Vitamínico / Mineral', 'Ômega / Ácido graxo', 'Proteico / Aminoácidos', 'Outro'];
// Nível 3 (apresentação): forma, via, embalagem e unidades.
const SUP_FORMAS = ['Cápsula', 'Comprimido', 'Tablete', 'Pó', 'Líquido', 'Sachê', 'Goma', 'Gel', 'Spray'];
const SUP_VIAS = ['Oral', 'Sublingual', 'Tópico', 'Outro'];
const SUP_EMBALAGENS = ['Ampola', 'Caixa', 'Frasco', 'Pote', 'Sachê', 'Blister', 'Lata', 'Refil'];
const SUP_UNIDADES_INTERNAS = ['Cápsula', 'Comprimido', 'Tablete', 'Sachê', 'Goma', 'Scoop', 'Dose', 'mL', 'g'];
const SUP_UNIDADES_PESO_VOL = ['mg', 'g', 'mL', 'L'];
// Composição: unidade do nutriente e referência da quantidade.
const SUP_UNIDADES_COMPOSICAO = ['mg', 'g', 'mcg', 'UI', 'UFC', '%', 'mL'];
const SUP_REFERENCIAS = ['Por porção', 'Por cápsula', 'Por comprimido', 'Por tablete', 'Por sachê', 'Por dose', 'Por embalagem', 'Por 100 g'];

// ═══════════════════════ MÓDULO INSUMOS ═══════════════════════
// Cadeia: Insumo (identidade) → Apresentação/Especificação (técnica+embalagem) → Produto por fabricante.
const INSUMO_NIVEIS = [
  { id: 'insumos', label: 'Insumos' },
  { id: 'apresentacoes', label: 'Apresentações' },
];
const INSUMO_CATEGORIAS = ['Agulha', 'Seringa', 'Cateter', 'Equipo', 'Curativo', 'Coleta', 'Descartável', 'Material para infusão', 'Material para monitorização', 'Proteção / EPI', 'Outro'];
const INSUMO_SIMNAO = ['Sim', 'Não'];

// ═══════════════════════ MÓDULO PRODUTOS (revenda) ═══════════════════════
// Cadeia: Produto (identidade) → Apresentação → Fabricante. Espelha o Insumo.
const PRODUTO_NIVEIS = [
  { id: 'produtos', label: 'Produtos' },
  { id: 'apresentacoes', label: 'Apresentações' },
];
const PRODUTO_CATEGORIAS = ['Medicamento', 'Cosmético', 'Suplemento', 'Dermocosmético', 'Higiene', 'Outro'];
const INSUMO_ESTERIL = ['Sim', 'Não', 'Não se aplica'];
const INSUMO_COM_AGULHA = ['Sim', 'Não', 'Não se aplica'];
const INSUMO_UNIDADES_VOLUME = ['mL', 'L', 'U', 'outro'];
const INSUMO_UNIDADES_COMPRIMENTO = ['mm', 'cm', 'm'];
const INSUMO_TIPOS_EMBALAGEM = ['Caixa', 'Pacote', 'Unidade', 'Envelope', 'Rolo', 'Frasco', 'Outro'];
const INSUMO_UNIDADES_INTERNAS = ['Unidade', 'Agulha', 'Seringa', 'Cateter', 'Eletrodo', 'Lanceta', 'Compressa', 'Rolo', 'Equipo', 'Outro'];
// Campos técnicos condicionais por categoria (embalagem/qtd/unidade interna são sempre exibidos).
// Chaves: medida, calibre, volume, comprimento, material, esteril, com_agulha.
const INSUMO_CAMPOS_TODOS = ['medida', 'calibre', 'volume', 'comprimento', 'material', 'esteril', 'com_agulha'];
const INSUMO_CAMPOS_POR_CAT = {
  'Agulha':   ['calibre', 'medida', 'comprimento', 'esteril'],
  'Seringa':  ['volume', 'com_agulha', 'esteril'],
  'Cateter':  ['calibre', 'comprimento', 'esteril'],
  'Curativo': ['medida', 'comprimento', 'material'],
  'Coleta':   ['volume', 'calibre', 'material'],
  'Equipo':   ['comprimento', 'esteril'],
  'Material para infusão': ['calibre', 'comprimento', 'esteril'],
  'Material para monitorização': ['medida', 'material', 'esteril'],
  'Proteção / EPI': ['material'],
  'Descartável': ['medida', 'material', 'esteril'],
  'Outro': ['medida', 'material', 'esteril'],
};
// Sem categoria mapeada → conjunto genérico enxuto (NÃO todos os campos, senão
// itens sem categoria/"Outro" apareciam com volume/calibre/agulha — cara de seringa).
function insumoCamposDe(cat) { return INSUMO_CAMPOS_POR_CAT[cat] || ['medida', 'material', 'esteril']; }

// ── Nível 1: Componentes / Nutrientes → operacao_suplemento_componentes ───────
const TABELA_SUP_COMPONENTES = 'operacao_suplemento_componentes';
async function catListarComponentes() {
  const { data, error } = await sb.from(TABELA_SUP_COMPONENTES).select('*').order('nome', { ascending: true });
  if (error) throw error;
  return (data || []).map(c => ({
    id: String(c.id), nome: c.nome || '', categoria: c.categoria || '',
    nome_cientifico: c.nome_cientifico || '', unidade_padrao: c.unidade_padrao || '',
    status: c.status || 'Ativo', observacoes: c.observacoes || '',
  }));
}
function _payloadComponente(dados) {
  return {
    nome: String(dados.nome || '').trim(), nome_norm: normalizarTxt(dados.nome),
    categoria: dados.categoria || null, nome_cientifico: dados.nome_cientifico || null,
    unidade_padrao: dados.unidade_padrao || null, status: dados.status || 'Ativo',
    observacoes: dados.observacoes || null,
  };
}
async function catCadastrarComponente(dados) {
  if (!String(dados.nome || '').trim()) throw new Error('Informe o nome do componente.');
  const { error } = await sb.from(TABELA_SUP_COMPONENTES).insert(_payloadComponente(dados));
  if (error) {
    if (/23505|duplicate|unique/i.test(String(error.message || error))) throw new Error('Este componente já está cadastrado.');
    throw error;
  }
  return { ok: true };
}
async function catBuscarComponente(id) {
  const { data, error } = await sb.from(TABELA_SUP_COMPONENTES).select('*').eq('id', String(id)).limit(1);
  if (error) throw error; return (data && data[0]) || null;
}
async function catAtualizarComponente(dados) {
  const id = String(dados.id || '').trim(); if (!id) throw new Error('componente sem identificador.');
  if (!String(dados.nome || '').trim()) throw new Error('Informe o nome do componente.');
  const { error } = await sb.from(TABELA_SUP_COMPONENTES).update(_payloadComponente(dados)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirComponente(id) {
  const { error } = await sb.from(TABELA_SUP_COMPONENTES).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// ── POOLS (comprados prontos) → operacao_suplementos ─────────────────────────
// Nome comercial + fornecedor. A composição (componente+dose) mora em
// operacao_suplemento_composicao ligada ao pool (suplemento_id) — excluir o pool
// cascateia a composição (FK on delete cascade).
const TABELA_POOLS = 'operacao_suplementos';
async function catListarPools() {
  const { data, error } = await sb.from(TABELA_POOLS).select('*').order('nome', { ascending: true });
  if (error) throw error;
  return (data || []).map(p => ({
    id: String(p.id), nome: p.nome || '', fornecedor: p.fornecedor || '',
    status: p.status || 'Ativo', observacoes: p.observacoes || '',
  }));
}
function _payloadPool(d) {
  return {
    nome: String(d.nome || '').trim(), nome_norm: normalizarTxt(d.nome),
    fornecedor: d.fornecedor || null,
    status: d.status || 'Ativo', observacoes: d.observacoes || null,
  };
}
async function catCadastrarPool(d) {
  if (!String(d.nome || '').trim()) throw new Error('Informe o nome comercial do pool.');
  const { data, error } = await sb.from(TABELA_POOLS).insert(_payloadPool(d)).select('id').limit(1);
  if (error) {
    if (/23505|duplicate|unique/i.test(String(error.message || error))) throw new Error('Este pool já está cadastrado.');
    throw error;
  }
  return { ok: true, id: data && data[0] ? String(data[0].id) : '' };
}
async function catAtualizarPool(d) {
  const id = String(d.id || '').trim(); if (!id) throw new Error('pool sem identificador.');
  if (!String(d.nome || '').trim()) throw new Error('Informe o nome comercial do pool.');
  const { error } = await sb.from(TABELA_POOLS).update(_payloadPool(d)).eq('id', id);
  if (error) throw error; return { ok: true, id };
}
async function catExcluirPool(id) {
  const { error } = await sb.from(TABELA_POOLS).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// Composição do pool (componente + dose) → operacao_suplemento_composicao.
// quantidade = dose. Reconciliação simples: apaga tudo do pool e reinsere.
const TABELA_SUP_COMPOSICAO = 'operacao_suplemento_composicao';
async function catListarComposicaoPool(poolId) {
  const { data, error } = await sb.from(TABELA_SUP_COMPOSICAO).select('*')
    .eq('suplemento_id', String(poolId)).order('criado_em', { ascending: true });
  if (error) throw error;
  return (data || []).map(c => ({
    id: String(c.id), componente_id: c.componente_id ? String(c.componente_id) : '',
    componente_nome: c.componente_nome || '', quantidade: c.quantidade == null ? '' : c.quantidade,
    unidade: c.unidade || '',
  }));
}
async function catSalvarComposicaoPool(poolId, linhas) {
  const pid = String(poolId);
  const { error: eDel } = await sb.from(TABELA_SUP_COMPOSICAO).delete().eq('suplemento_id', pid);
  if (eDel) throw eDel;
  // Aceita linhas com NOME (digitado livre) mesmo sem componente_id — pool é
  // transcrição do rótulo; não exige pré-cadastrar cada ingrediente.
  const validas = (linhas || []).filter(l => (l.componente_nome || '').trim() || l.componente_id);
  if (!validas.length) return { ok: true };
  const num = v => (v === '' || v == null ? null : Number(v));
  const rows = validas.map(l => ({
    suplemento_id: pid, componente_id: l.componente_id || null, componente_nome: (l.componente_nome || '').trim() || null,
    quantidade: num(l.quantidade), unidade: l.unidade || null,
  }));
  const { error } = await sb.from(TABELA_SUP_COMPOSICAO).insert(rows);
  if (error) throw error; return { ok: true };
}

// ── APRESENTAÇÕES do componente puro → operacao_suplemento_apresentacoes ──────
// Cada apresentação pertence a um COMPONENTE, com dose própria (ex.: Vit C 80 mg).
const TABELA_SUP_APRES = 'operacao_suplemento_apresentacoes';
async function catListarComponenteApresentacoes() {
  // Só as apresentações de SUBSTÂNCIA ISOLADA (têm componente_id). As de fórmula
  // composta (suplemento_id) aparecem no nível de fórmulas compostas, não aqui.
  const { data, error } = await sb.from(TABELA_SUP_APRES).select('*').not('componente_id', 'is', null).order('criado_em', { ascending: false });
  if (error) throw error;
  return (data || []).map(a => ({
    id: String(a.id), componente_id: a.componente_id ? String(a.componente_id) : '',
    dose_valor: a.dose_valor == null ? '' : a.dose_valor, dose_unidade: a.dose_unidade || '',
    forma_apresentacao: a.forma_apresentacao || '', via_uso: a.via_uso || '',
    tipo_embalagem: a.tipo_embalagem || '', peso_volume_unidade: a.peso_volume_unidade || '',
    status: a.status || 'Ativo', observacoes: a.observacoes || '',
  }));
}
function _payloadComponenteApres(d) {
  const num = v => (v === '' || v == null ? null : Number(v));
  return {
    componente_id: d.componente_id || null,
    dose_valor: num(d.dose_valor), dose_unidade: d.dose_unidade || null,
    forma_apresentacao: d.forma_apresentacao || null, via_uso: d.via_uso || null,
    tipo_embalagem: d.tipo_embalagem || null, peso_volume_unidade: d.peso_volume_unidade || null,
    status: d.status || 'Ativo', observacoes: d.observacoes || null,
  };
}
async function catCadastrarComponenteApres(d) {
  if (!d.componente_id) throw new Error('Selecione o componente.');
  const { error } = await sb.from(TABELA_SUP_APRES).insert(_payloadComponenteApres(d));
  if (error) throw error; return { ok: true };
}
async function catAtualizarComponenteApres(d) {
  const id = String(d.id || '').trim(); if (!id) throw new Error('apresentação sem identificador.');
  if (!d.componente_id) throw new Error('Selecione o componente.');
  const { error } = await sb.from(TABELA_SUP_APRES).update(_payloadComponenteApres(d)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirComponenteApres(id) {
  const { error } = await sb.from(TABELA_SUP_APRES).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// ── Nível 4: Produto por fabricante → operacao_suplemento_produtos_fabricante ─
const TABELA_SUP_FAB = 'operacao_suplemento_produtos_fabricante';
async function catListarSuplementoFabricantes() {
  const { data, error } = await sb.from(TABELA_SUP_FAB).select('*').order('criado_em', { ascending: false });
  if (error) throw error;
  return (data || []).map(p => ({
    id: String(p.id), apresentacao_id: p.apresentacao_id ? String(p.apresentacao_id) : '',
    fabricante: p.fabricante || '', ean_gtin: p.ean_gtin || '',
    situacao_regulatoria: p.situacao_regulatoria || '', numero_registro: p.numero_registro || '',
    status: p.status || 'Ativo', observacoes: p.observacoes || '',
  }));
}
function _payloadSupFab(d) {
  return {
    apresentacao_id: d.apresentacao_id || null, fabricante: d.fabricante || null,
    ean_gtin: d.ean_gtin || null, situacao_regulatoria: d.situacao_regulatoria || null,
    numero_registro: d.numero_registro || null, status: d.status || 'Ativo', observacoes: d.observacoes || null,
  };
}
async function catCadastrarSuplementoFabricante(d) {
  if (!d.apresentacao_id) throw new Error('Selecione a apresentação.');
  const { error } = await sb.from(TABELA_SUP_FAB).insert(_payloadSupFab(d));
  if (error) throw error; return { ok: true };
}
async function catAtualizarSuplementoFabricante(d) {
  const id = String(d.id || '').trim(); if (!id) throw new Error('produto sem identificador.');
  if (!d.apresentacao_id) throw new Error('Selecione a apresentação.');
  const { error } = await sb.from(TABELA_SUP_FAB).update(_payloadSupFab(d)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirSuplementoFabricante(id) {
  const { error } = await sb.from(TABELA_SUP_FAB).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// ═══════════ CRUD INSUMOS ═══════════
// ── Nível 1: Insumo (identidade) → operacao_insumos ──────────────────────────
const TABELA_INSUMOS = 'operacao_insumos';
async function catListarInsumos() {
  const { data, error } = await sb.from(TABELA_INSUMOS).select('*').order('nome', { ascending: true });
  if (error) throw error;
  return (data || []).map(i => ({
    id: String(i.id), nome: i.nome || '', categoria: i.categoria || '', subcategoria: i.subcategoria || '',
    descartavel: i.descartavel || '', uso_unico: i.uso_unico || '',
    status: i.status || 'Ativo', observacoes: i.observacoes || '',
  }));
}
function _payloadInsumo(d) {
  return {
    nome: String(d.nome || '').trim(), nome_norm: normalizarTxt(d.nome),
    categoria: d.categoria || null, subcategoria: d.subcategoria || null,
    descartavel: d.descartavel || null, uso_unico: d.uso_unico || null,
    status: d.status || 'Ativo', observacoes: d.observacoes || null,
  };
}
async function catCadastrarInsumo(d) {
  if (!String(d.nome || '').trim()) throw new Error('Informe o nome do insumo.');
  if (!d.categoria) throw new Error('Selecione a categoria.');
  const { error } = await sb.from(TABELA_INSUMOS).insert(_payloadInsumo(d));
  if (error) {
    if (/23505|duplicate|unique/i.test(String(error.message || error))) throw new Error('Este insumo já está cadastrado.');
    throw error;
  }
  return { ok: true };
}
async function catAtualizarInsumo(d) {
  const id = String(d.id || '').trim(); if (!id) throw new Error('insumo sem identificador.');
  if (!String(d.nome || '').trim()) throw new Error('Informe o nome do insumo.');
  const { error } = await sb.from(TABELA_INSUMOS).update(_payloadInsumo(d)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirInsumo(id) {
  const { error } = await sb.from(TABELA_INSUMOS).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// ── Nível 2: Apresentação/Especificação → operacao_insumo_apresentacoes ───────
const TABELA_INSUMO_APRES = 'operacao_insumo_apresentacoes';
async function catListarInsumoApresentacoes() {
  const { data, error } = await sb.from(TABELA_INSUMO_APRES).select('*').order('criado_em', { ascending: false });
  if (error) throw error;
  return (data || []).map(a => ({
    id: String(a.id), insumo_id: a.insumo_id ? String(a.insumo_id) : '', insumo_nome: a.insumo_nome || '',
    medida_tamanho: a.medida_tamanho || '', calibre: a.calibre || '',
    volume_valor: a.volume_valor == null ? '' : a.volume_valor, volume_unidade: a.volume_unidade || '',
    comprimento_valor: a.comprimento_valor == null ? '' : a.comprimento_valor, comprimento_unidade: a.comprimento_unidade || '',
    material: a.material || '', esteril: a.esteril || '', com_agulha: a.com_agulha || '',
    tipo_embalagem: a.tipo_embalagem || '', quantidade_internas: a.quantidade_internas == null ? '' : a.quantidade_internas,
    unidade_interna: a.unidade_interna || '', status: a.status || 'Ativo', observacoes: a.observacoes || '',
  }));
}
function _payloadInsumoApres(d) {
  const num = v => (v === '' || v == null ? null : Number(v));
  return {
    insumo_id: d.insumo_id || null, insumo_nome: d.insumo_nome || null,
    medida_tamanho: d.medida_tamanho || null, calibre: d.calibre || null,
    volume_valor: num(d.volume_valor), volume_unidade: d.volume_unidade || null,
    comprimento_valor: num(d.comprimento_valor), comprimento_unidade: d.comprimento_unidade || null,
    material: d.material || null, esteril: d.esteril || null, com_agulha: d.com_agulha || null,
    tipo_embalagem: d.tipo_embalagem || null, quantidade_internas: num(d.quantidade_internas),
    unidade_interna: d.unidade_interna || null, status: d.status || 'Ativo', observacoes: d.observacoes || null,
  };
}
async function catCadastrarInsumoApres(d) {
  if (!d.insumo_id) throw new Error('Selecione o insumo.');
  const { error } = await sb.from(TABELA_INSUMO_APRES).insert(_payloadInsumoApres(d));
  if (error) throw error; return { ok: true };
}
async function catAtualizarInsumoApres(d) {
  const id = String(d.id || '').trim(); if (!id) throw new Error('apresentação sem identificador.');
  if (!d.insumo_id) throw new Error('Selecione o insumo.');
  const { error } = await sb.from(TABELA_INSUMO_APRES).update(_payloadInsumoApres(d)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirInsumoApres(id) {
  const { error } = await sb.from(TABELA_INSUMO_APRES).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// ── Nível 3: Produto por fabricante → operacao_insumo_produtos_fabricante ─────
const TABELA_INSUMO_FAB = 'operacao_insumo_produtos_fabricante';
async function catListarInsumoFabricantes() {
  const { data, error } = await sb.from(TABELA_INSUMO_FAB).select('*').order('criado_em', { ascending: false });
  if (error) throw error;
  return (data || []).map(p => ({
    id: String(p.id), apresentacao_id: p.apresentacao_id ? String(p.apresentacao_id) : '',
    fabricante: p.fabricante || '', codigo_fabricante: p.codigo_fabricante || '',
    ean_gtin: p.ean_gtin || '', registro_anvisa: p.registro_anvisa || '',
    status: p.status || 'Ativo', observacoes: p.observacoes || '',
  }));
}
function _payloadInsumoFab(d) {
  return {
    apresentacao_id: d.apresentacao_id || null, fabricante: d.fabricante || null,
    codigo_fabricante: d.codigo_fabricante || null, ean_gtin: d.ean_gtin || null,
    registro_anvisa: d.registro_anvisa || null, status: d.status || 'Ativo', observacoes: d.observacoes || null,
  };
}
async function catCadastrarInsumoFab(d) {
  if (!d.apresentacao_id) throw new Error('Selecione a apresentação.');
  if (!String(d.fabricante || '').trim()) throw new Error('Informe o fabricante/marca.');
  const { error } = await sb.from(TABELA_INSUMO_FAB).insert(_payloadInsumoFab(d));
  if (error) throw error; return { ok: true };
}
async function catAtualizarInsumoFab(d) {
  const id = String(d.id || '').trim(); if (!id) throw new Error('produto sem identificador.');
  if (!d.apresentacao_id) throw new Error('Selecione a apresentação.');
  const { error } = await sb.from(TABELA_INSUMO_FAB).update(_payloadInsumoFab(d)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirInsumoFab(id) {
  const { error } = await sb.from(TABELA_INSUMO_FAB).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// ═══════════ CRUD PRODUTOS (revenda) ═══════════
// ── Nível 1: Produto (identidade) → operacao_produtos ────────────────────────
const TABELA_PRODUTOS_REV = 'operacao_produtos';
async function catListarProdutosRev() {
  const { data, error } = await sb.from(TABELA_PRODUTOS_REV).select('*').order('nome', { ascending: true });
  if (error) throw error;
  return (data || []).map(p => ({
    id: String(p.id), nome: p.nome || '', categoria: p.categoria || '', subcategoria: p.subcategoria || '',
    marca: p.marca || '', status: p.status || 'Ativo', observacoes: p.observacoes || '',
  }));
}
function _payloadProdutoRev(d) {
  return {
    nome: String(d.nome || '').trim(), nome_norm: normalizarTxt(d.nome),
    categoria: d.categoria || null, subcategoria: d.subcategoria || null,
    marca: d.marca || null, status: d.status || 'Ativo', observacoes: d.observacoes || null,
  };
}
async function catCadastrarProdutoRev(d) {
  if (!String(d.nome || '').trim()) throw new Error('Informe o nome do produto.');
  if (!d.categoria) throw new Error('Selecione a categoria.');
  const { error } = await sb.from(TABELA_PRODUTOS_REV).insert(_payloadProdutoRev(d));
  if (error) {
    if (/23505|duplicate|unique/i.test(String(error.message || error))) throw new Error('Este produto já está cadastrado.');
    throw error;
  }
  return { ok: true };
}
async function catAtualizarProdutoRev(d) {
  const id = String(d.id || '').trim(); if (!id) throw new Error('produto sem identificador.');
  if (!String(d.nome || '').trim()) throw new Error('Informe o nome do produto.');
  const { error } = await sb.from(TABELA_PRODUTOS_REV).update(_payloadProdutoRev(d)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirProdutoRev(id) {
  const { error } = await sb.from(TABELA_PRODUTOS_REV).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// ── Nível 2: Apresentação → operacao_produto_apresentacoes ───────────────────
const TABELA_PRODUTO_APRES = 'operacao_produto_apresentacoes';
async function catListarProdutoApresentacoes() {
  const { data, error } = await sb.from(TABELA_PRODUTO_APRES).select('*').order('criado_em', { ascending: false });
  if (error) throw error;
  return (data || []).map(a => ({
    id: String(a.id), produto_id: a.produto_id ? String(a.produto_id) : '', produto_nome: a.produto_nome || '',
    apresentacao: a.apresentacao || '',
    dose_valor: a.dose_valor == null ? '' : a.dose_valor, dose_unidade: a.dose_unidade || '',
    volume_valor: a.volume_valor == null ? '' : a.volume_valor, volume_unidade: a.volume_unidade || '',
    tipo_embalagem: a.tipo_embalagem || '', quantidade_internas: a.quantidade_internas == null ? '' : a.quantidade_internas,
    unidade_interna: a.unidade_interna || '', status: a.status || 'Ativo', observacoes: a.observacoes || '',
  }));
}
function _payloadProdutoApres(d) {
  const num = v => (v === '' || v == null ? null : Number(v));
  return {
    produto_id: d.produto_id || null, produto_nome: d.produto_nome || null,
    apresentacao: d.apresentacao || null,
    dose_valor: num(d.dose_valor), dose_unidade: d.dose_unidade || null,
    volume_valor: num(d.volume_valor), volume_unidade: d.volume_unidade || null,
    tipo_embalagem: d.tipo_embalagem || null, quantidade_internas: num(d.quantidade_internas),
    unidade_interna: d.unidade_interna || null, status: d.status || 'Ativo', observacoes: d.observacoes || null,
  };
}
async function catCadastrarProdutoApres(d) {
  if (!d.produto_id) throw new Error('Selecione o produto.');
  const { error } = await sb.from(TABELA_PRODUTO_APRES).insert(_payloadProdutoApres(d));
  if (error) throw error; return { ok: true };
}
async function catAtualizarProdutoApres(d) {
  const id = String(d.id || '').trim(); if (!id) throw new Error('apresentação sem identificador.');
  if (!d.produto_id) throw new Error('Selecione o produto.');
  const { error } = await sb.from(TABELA_PRODUTO_APRES).update(_payloadProdutoApres(d)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirProdutoApres(id) {
  const { error } = await sb.from(TABELA_PRODUTO_APRES).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// ── Nível 3: Fabricante → operacao_produto_fabricantes ───────────────────────
const TABELA_PRODUTO_FAB = 'operacao_produto_fabricantes';
async function catListarProdutoFabricantes() {
  const { data, error } = await sb.from(TABELA_PRODUTO_FAB).select('*').order('criado_em', { ascending: false });
  if (error) throw error;
  return (data || []).map(p => ({
    id: String(p.id), apresentacao_id: p.apresentacao_id ? String(p.apresentacao_id) : '',
    fabricante: p.fabricante || '', codigo_fabricante: p.codigo_fabricante || '',
    ean_gtin: p.ean_gtin || '', registro_anvisa: p.registro_anvisa || '',
    status: p.status || 'Ativo', observacoes: p.observacoes || '',
  }));
}
function _payloadProdutoFab(d) {
  return {
    apresentacao_id: d.apresentacao_id || null, fabricante: d.fabricante || null,
    codigo_fabricante: d.codigo_fabricante || null, ean_gtin: d.ean_gtin || null,
    registro_anvisa: d.registro_anvisa || null, status: d.status || 'Ativo', observacoes: d.observacoes || null,
  };
}
async function catCadastrarProdutoFab(d) {
  if (!d.apresentacao_id) throw new Error('Selecione a apresentação.');
  if (!String(d.fabricante || '').trim()) throw new Error('Informe o fabricante/marca.');
  const { error } = await sb.from(TABELA_PRODUTO_FAB).insert(_payloadProdutoFab(d));
  if (error) throw error; return { ok: true };
}
async function catAtualizarProdutoFab(d) {
  const id = String(d.id || '').trim(); if (!id) throw new Error('fabricante sem identificador.');
  if (!d.apresentacao_id) throw new Error('Selecione a apresentação.');
  const { error } = await sb.from(TABELA_PRODUTO_FAB).update(_payloadProdutoFab(d)).eq('id', id);
  if (error) throw error; return { ok: true };
}
async function catExcluirProdutoFab(id) {
  const { error } = await sb.from(TABELA_PRODUTO_FAB).delete().eq('id', String(id));
  if (error) throw error; return { ok: true };
}

// Troca de área (com aviso se houver alterações pendentes ao sair do setup).
async function trocarArea(id) {
  if (id === currentArea) return;
  // Sair de uma área de setup (Cadastros/Custos) com pendências → confirma o descarte.
  if (ehAreaSetup(currentArea) && !ehAreaSetup(id) && configDirty) {
    if (!(await confirmar('Você tem alterações não salvas. Sair mesmo assim? As alterações serão descartadas.', { titulo: 'Sair sem salvar?', okLabel: 'Sair e descartar', perigo: true }))) return;
    state = Object.assign(Store.defaultState(), JSON.parse(copiaSalva)); configDirty = false;
  }
  currentArea = id; renderAll();
  // Ao entrar em Precificação/Simulador, atualiza os produtos precificáveis com os
  // cadastros novos (insumos/suplementos) — assim aparecem sem precisar recarregar.
  if (id === 'precificacao' || id === 'simulador') {
    sincronizarCatalogoParaProdutos().then(() => redesenharSemAtrapalhar(id)).catch(() => {});
  }
}

// Fecha o drawer da sidebar no mobile.
function fecharDrawer() { const app = document.getElementById('app'); if (app) app.classList.remove('nav-open'); }

// Marca compacta (logo + nome) reutilizada no topo.
function brandInline() {
  const brand = el('a', 'brand-inline'); brand.href = window.MS_CONTEXTO.inicioUrl; brand.title = 'Voltar ao início'; brand.style.textDecoration = 'none';
  const logo = el('img', 'brand-logo'); logo.src = window.MS_CONTEXTO.logoUrl; logo.alt = '';
  const name = el('div', 'name');
  name.appendChild(el('b', null, window.MS_CONTEXTO.marca));
  name.appendChild(el('span', null, 'Precificação'));
  brand.appendChild(logo); brand.appendChild(name);
  return brand;
}

// ── Sidebar — só existe no modo CONFIGURAÇÕES ─────────────────────────────
// No dia a dia (Simulador/Propostas) a sidebar some e a tela fica cheia.
function renderSidebar() {
  const side = document.getElementById('sidebar');
  const app = document.getElementById('app');
  const modo = ehConfig(currentArea) ? 'config' : 'app';
  if (app) app.classList.toggle('no-side', modo === 'app');
  if (!side) return;
  clear(side);
  if (modo !== 'config') return;   // dia a dia: sem menu lateral

  // Cabeçalho: voltar ao sistema + título "Configurações".
  const head = el('div', 'side-config-head');
  const back = el('button', 'side-back'); back.type = 'button';
  back.appendChild(iconeSVG('back')); back.appendChild(el('span', null, 'Voltar ao sistema'));
  back.addEventListener('click', () => { fecharDrawer(); trocarArea(ultimoApp); });
  head.appendChild(back);
  head.appendChild(el('div', 'side-config-title', 'Configurações'));
  side.appendChild(head);

  const g = el('div', 'side-group');
  AREAS_MENU.forEach(a => {
    const b = el('button', 'side-item' + (a.id === currentArea ? ' active' : '')); b.type = 'button';
    if (a.icon) b.appendChild(iconeSVG(a.icon));
    b.appendChild(el('span', null, a.label));
    b.addEventListener('click', () => { fecharDrawer(); trocarArea(a.id); });
    g.appendChild(b);
  });
  side.appendChild(g);

  side.appendChild(el('div', 'side-spacer'));
  const foot = el('div', 'side-foot');
  const user = el('div', 'side-user');
  user.appendChild(el('span', 'dot'));
  user.appendChild(el('span', null, usuarioNome || 'Conta da clínica'));
  foot.appendChild(user);
  const sair = el('a', 'side-logout'); sair.href = window.MS_CONTEXTO.inicioUrl;
  sair.appendChild(iconeSVG('back')); sair.appendChild(el('span', null, 'Início do sistema'));
  foot.appendChild(sair);
  side.appendChild(foot);

  const scrim = document.getElementById('sidebar-scrim');
  if (scrim && !scrim._wired) { scrim._wired = true; scrim.addEventListener('click', fecharDrawer); }
}

// ── Topbar — muda conforme o modo ─────────────────────────────────────────
// Dia a dia: marca + engrenagem (abre Configurações) + abas Simulador/Propostas.
// Configurações: hambúrguer (mobile) + título da área + descrição.
function renderTopbar() {
  const bar = document.getElementById('topbar');
  if (!bar) return;
  clear(bar);
  const modo = ehConfig(currentArea) ? 'config' : 'app';
  bar.classList.toggle('topbar-app', modo === 'app');
  bar.classList.toggle('topbar-config', modo === 'config');

  if (modo === 'app') {
    const row = el('div', 'topbar-row');
    row.appendChild(brandInline());
    const gear = el('button', 'btn-icon gear-btn'); gear.type = 'button';
    gear.title = 'Configurações'; gear.setAttribute('aria-label', 'Configurações');
    gear.appendChild(iconeSVG('gear'));
    gear.addEventListener('click', () => trocarArea(ultimaConfig));
    row.appendChild(gear);
    bar.appendChild(row);

    const tabs = el('div', 'main-tabs');
    MAIN_TABS.forEach(t => {
      const b = el('button', t.id === currentArea ? 'active' : ''); b.type = 'button'; b.textContent = t.label;
      b.addEventListener('click', () => trocarArea(t.id));
      tabs.appendChild(b);
    });
    bar.appendChild(tabs);
    return;
  }

  // Configurações
  const hamb = el('button', 'btn-icon hamb'); hamb.type = 'button';
  hamb.title = 'Menu'; hamb.setAttribute('aria-label', 'Menu');
  hamb.appendChild(iconeSVG('menu'));
  hamb.addEventListener('click', () => { const app = document.getElementById('app'); if (app) app.classList.toggle('nav-open'); });
  bar.appendChild(hamb);

  const info = areaInfo(currentArea);
  const titles = el('div', 'topbar-titles');
  titles.appendChild(el('h1', null, info.label));
  const hint = info.hint || AREA_HINTS[currentArea] || '';
  if (hint) titles.appendChild(el('p', null, hint));
  bar.appendChild(titles);
}

// Renderiza uma área com sub-abas em menu suspenso ("Tipo") + botão Salvar fixo.
function renderAreaComAbas(root, tabs, subLabel, getTab, setTab) {
  let tabId = getTab();
  if (!tabs.some(t => t.id === tabId)) { tabId = tabs[0].id; setTab(tabId); }
  // Sub-seções como "segmented control" (só quando há mais de uma).
  if (tabs.length > 1) {
    const seg = el('div', 'segmented');
    tabs.forEach(t => {
      const b = el('button', null, t.label); b.type = 'button';
      if (t.id === tabId) b.classList.add('active');
      b.addEventListener('click', () => { setTab(t.id); renderAll(); });
      seg.appendChild(b);
    });
    root.appendChild(seg);
  }
  const tabRoot = el('div'); root.appendChild(tabRoot);
  (tabs.find(t => t.id === tabId) || tabs[0]).render(tabRoot);
  renderSavebar(root);
}

// Botão "Salvar" minimalista e FIXO (canto inferior direito), só com pendências.
function renderSavebar(root) {
  const bar = el('div'); bar.id = 'config-savebar';
  bar.style.cssText = 'position:fixed; right:20px; bottom:20px; z-index:50; display:' + (configDirty ? 'block' : 'none') + ';';
  const btnSalvar = el('button', 'btn btn-primary', 'Salvar alterações');
  btnSalvar.style.cssText = 'padding:12px 22px; box-shadow:0 8px 28px rgba(22,38,63,0.30);';
  btnSalvar.addEventListener('click', () => {
    _salvandoConfig = true; persistDireto(); _salvandoConfig = false;
    configDirty = false; atualizarBarraSalvar();
    toast('Alterações salvas.', 'info');
  });
  bar.appendChild(btnSalvar); root.appendChild(bar);
}

// Abas do DIA A DIA (Simulador · Propostas), sempre visíveis abaixo do cabeçalho.
// Estilo minimalista: texto, sem ícone; a ativa fica navy com um traço embaixo.
function renderMainTabs() {
  const nav = document.getElementById('tabs');
  if (!nav) return;
  clear(nav);
  nav.style.cssText = 'display:flex; gap:26px; margin-bottom:24px; border-bottom:1px solid var(--card-border);';
  MAIN_TABS.forEach(t => {
    const ativo = currentArea === t.id;
    const b = el('button'); b.type = 'button'; b.textContent = t.label;
    b.style.cssText = 'background:none; border:none; cursor:pointer; padding:6px 2px 12px; font-family:var(--poppins);'
      + ' font-size:15px; font-weight:600; transition:color .15s ease;'
      + (ativo ? ' color:var(--gold-dark); border-bottom:2px solid var(--gold);'
               : ' color:var(--muted); border-bottom:2px solid transparent;');
    if (!ativo) { b.addEventListener('mouseenter', () => b.style.color = 'var(--gold-dark)'); b.addEventListener('mouseleave', () => b.style.color = 'var(--muted)'); }
    b.addEventListener('click', () => trocarArea(t.id));
    nav.appendChild(b);
  });
}

// Redesenha depois de uma atualização em segundo plano; se a pessoa estiver com um formulário aberto ou
// digitando, espera ela terminar.
function redesenharSemAtrapalhar(area) {
  if (currentArea !== area) return;
  const foco = document.activeElement;
  const digitando = foco && /^(INPUT|TEXTAREA|SELECT)$/.test(foco.tagName);
  if (digitando || configDirty || document.querySelector('.modal:not([hidden])')) { setTimeout(() => redesenharSemAtrapalhar(area), 1000); return; }
  renderAll();
}
function renderAll() {
  if (ehConfig(currentArea)) ultimaConfig = currentArea; else ultimoApp = currentArea;
  salvarNav();
  renderSidebar();
  renderTopbar();
  const root = document.getElementById('views');
  clear(root);
  if (currentArea === 'cadastros') renderAreaComAbas(root, CADASTROS_TABS, 'Cadastro', () => currentCadastroTab, v => currentCadastroTab = v);
  else if (currentArea === 'custos') renderAreaComAbas(root, CUSTOS_TABS, 'Tipo de custo', () => currentCustoTab, v => currentCustoTab = v);
  else if (currentArea === 'precificacao') renderAreaComAbas(root, PRECIFICACAO_TABS, 'Tipo', () => currentPrecificacaoTab, v => currentPrecificacaoTab = v);
  else if (currentArea === 'estoque') renderEstoque(root);
  else if (currentArea === 'propostas') renderPropostas(root);
  else renderSimulador(root);
}

// ══════════ ESTOQUE — embute as telas do painel OPERACIONAL ══════════
// Só visualização: entrada, aplicação e baixa são feitas na Operação.
let currentEstoqueTab = 'controle';
const ESTOQUE_TABS = [
  // Só visualização, sincronizado com o painel de Operação (lê as tabelas reais
  // mounjaro_* via view). O cadastro/entradas/saídas são feitos na Operação.
  { id: 'controle', label: 'Estoque Injetáveis', src: window.MS_CONTEXTO.estoqueUrl },
];
function renderEstoque(root) {
  if (!ESTOQUE_TABS.some(t => t.id === currentEstoqueTab)) currentEstoqueTab = 'controle';
  const seg = el('div', 'segmented');
  ESTOQUE_TABS.forEach(t => {
    const b = el('button', t.id === currentEstoqueTab ? 'active' : '', t.label); b.type = 'button';
    b.addEventListener('click', () => { if (t.id === currentEstoqueTab) return; currentEstoqueTab = t.id; renderAll(); });
    seg.appendChild(b);
  });
  root.appendChild(seg);

  const tab = ESTOQUE_TABS.find(t => t.id === currentEstoqueTab) || ESTOQUE_TABS[0];
  const wrap = el('div', 'estoque-frame-wrap');
  // Overlay "Carregando…" — cobre o branco do iframe enquanto ele busca a página
  // + o operacao.js + consulta o banco. Some quando o conteúdo aparece.
  const load = el('div', 'estoque-loading');
  load.appendChild(el('div', 'estoque-spinner'));
  load.appendChild(el('div', null, 'Carregando estoque…'));
  wrap.appendChild(load);
  const frame = el('iframe', 'estoque-frame');
  frame.src = tab.src; frame.title = tab.label; frame.setAttribute('loading', 'eager');
  frame.addEventListener('load', () => {
    frame.classList.add('carregado');   // fade-in por cima do overlay
  });
  wrap.appendChild(frame);
  root.appendChild(wrap);
}

// ══════════ SIMULADOR DE VENDAS (área principal) — B2 ══════════
// Seleção do item → composição do que está incluso → custo interno (por categoria)
// → 3 preços de referência (mínimo saudável / recomendado / tabela) + barra visual.
// A negociação em tempo real (semáforo, desconto máximo) chega nas fases B3/B4.
function _fmtQtd(n) { return (n % 1 === 0 ? String(n) : Calc.num(n).toLocaleString('pt-BR')) + '×'; }
function composicaoLinhas(item, state) {
  const pd = Calc.planoDeItem(item, state);
  const plano = pd.plano, st = pd.state;
  const linhas = [];
  const servMap = {};
  (plano.servicos || []).forEach(l => { const s = (st.servicos || []).find(x => x.id === l.servicoId); const nome = (s && s.nome) || 'serviço'; servMap[nome] = (servMap[nome] || 0) + (Calc.num(l.vezes) || 1); });
  Object.keys(servMap).forEach(nome => linhas.push(_fmtQtd(servMap[nome]) + ' ' + nome));
  const prodMap = {};
  function addProd(id, q) { const p = (st.produtos || []).find(x => x.id === id); const nome = (p && p.nome) || 'produto'; prodMap[nome] = (prodMap[nome] || 0) + q; }
  (plano.produtos || []).forEach(l => addProd(l.produtoId, Calc.num(l.quantidade) || 1));
  (plano.servicos || []).forEach(l => { const s = (st.servicos || []).find(x => x.id === l.servicoId); if (s) (s.produtos || []).forEach(pl => addProd(pl.produtoId, (Calc.num(pl.quantidade) || 1) * (Calc.num(l.vezes) || 1))); });
  Object.keys(prodMap).forEach(nome => linhas.push(_fmtQtd(prodMap[nome]) + ' ' + nome));
  return linhas;
}
function _campoNum(label, obj, key, tipo, onChange) {
  const f = el('div', 'field'); f.appendChild(el('label', 'field-label', label));
  const iw = el('div', 'input-wrap');
  const i = el('input', 'input'); i.type = 'text'; i.value = (obj[key] != null ? obj[key] : '');
  if (tipo === 'percent') { i.classList.add('has-right'); iw.appendChild(i); iw.appendChild(el('span', 'affix right', '%')); }
  else if (tipo === 'money') { i.classList.add('has-left'); iw.appendChild(el('span', 'affix left', 'R$')); iw.appendChild(i); }
  else iw.appendChild(i);
  i.addEventListener('input', () => { obj[key] = i.value; if (onChange) onChange(); });
  f.appendChild(iw); return f;
}
function _campoTexto(label, obj, key) {
  const f = el('div', 'field'); f.appendChild(el('label', 'field-label', label));
  const i = el('input', 'input'); i.type = 'text'; i.value = (obj[key] != null ? obj[key] : '');
  i.addEventListener('input', () => { obj[key] = i.value; });
  f.appendChild(i); return f;
}
// Descreve a forma de pagamento escolhida (para a proposta salva).
function descricaoPagamento(cartao, maquinetas) {
  if (!cartao || !cartao.maquinetaId) return 'À vista / sem cartão';
  const maq = (maquinetas || []).find(m => m.id === cartao.maquinetaId);
  const nome = maq ? (maq.nome || 'Cartão') : 'Cartão';
  if (cartao.forma === 'debito') return nome + ' — débito';
  if (cartao.forma === 'creditoVista') return nome + ' — crédito à vista';
  if (cartao.forma === 'parcela') {
    const p = maq && (maq.parcelas || []).find(x => x.id === cartao.parcelaId);
    return nome + (p ? ' — ' + p.de + ' a ' + p.ate + 'x' : ' — parcelado');
  }
  return nome;
}
function _cardPreco(titulo, valor, sub, cor) {
  const c = el('div', 'card'); c.style.cssText = 'padding:14px; text-align:center;';
  c.appendChild(el('div', 'field-label', titulo));
  const v = el('div'); v.style.cssText = 'font-family:var(--serif); font-weight:700; font-size:22px; color:' + cor + '; margin:4px 0;';
  v.textContent = valor > 0 ? money(valor) : '—'; c.appendChild(v);
  c.appendChild(el('p', 'sub', sub));
  return c;
}
function _barraPrecos(out, min, tabela, rec) {
  const vals = [min, tabela, rec].filter(v => v > 0);
  if (vals.length < 2) return;
  const lo = Math.min.apply(null, vals), hi = Math.max.apply(null, vals);
  const span = (hi - lo) || 1;
  const wrap = el('div'); wrap.style.cssText = 'margin:34px 10px 10px; position:relative; height:8px; border-radius:999px; background:linear-gradient(90deg, var(--red-bg), var(--amber-bg), var(--green-bg)); border:1px solid var(--card-border);';
  function marker(v, label, cor) {
    if (!(v > 0)) return;
    const pos = ((v - lo) / span) * 100;
    const m = el('div'); m.style.cssText = 'position:absolute; top:-5px; width:3px; height:18px; border-radius:2px; background:' + cor + '; left:' + pos + '%; transform:translateX(-50%);';
    const lab = el('div'); lab.style.cssText = 'position:absolute; top:-26px; left:' + pos + '%; transform:translateX(-50%); font-size:10px; white-space:nowrap; color:' + cor + '; font-family:var(--poppins); font-weight:600;'; lab.textContent = label;
    wrap.appendChild(m); wrap.appendChild(lab);
  }
  marker(min, 'mínimo', 'var(--amber)');
  marker(tabela, 'tabela', 'var(--gold-dark)');
  marker(rec, 'ideal', 'var(--green)');
  out.appendChild(wrap);
}
// Renegociação: quando aberta a partir de uma proposta salva, guarda o item + nome
// para o Simulador pré-carregar. Consumido 1x ao entrar no Simulador.
let _renegociar = null;
let _renegociarMeds = null;   // medicamentos usados, ao reabrir uma proposta salva
function renderSimulador(root) {
  const TIPOS = [
    { tipo: 'consulta',       label: 'Consulta',       categoria: 'Consulta',       colecao: () => (state.servicos || []).filter(s => s.categoria === 'Consulta') },
    { tipo: 'cirurgia',       label: 'Cirurgia',       categoria: 'Cirurgia',       colecao: () => (state.servicos || []).filter(s => s.categoria === 'Cirurgia') },
    { tipo: 'procedimento',   label: 'Procedimento',   categoria: 'Procedimento',   colecao: () => (state.servicos || []).filter(s => s.categoria !== 'Consulta' && s.categoria !== 'Cirurgia') },
    { tipo: 'acompanhamento', label: 'Acompanhamento', categoria: 'Acompanhamento', colecao: () => state.programas || [] },
    { tipo: 'protocolo',      label: 'Protocolo',      categoria: 'Protocolo',      colecao: () => state.protocolos || [] },
    { tipo: 'produto',        label: 'Produto',        categoria: 'Produto',        colecao: () => (state.produtos || []).filter(p => p.origem === 'catalogo' && normalizarSubarea(p.categoria) === 'Produtos') },
  ];
  const disp = TIPOS.filter(t => t.colecao().length);

  if (!disp.length) {
    const vazio = el('div', 'card');
    vazio.appendChild(el('p', 'empty', 'Nenhum item para simular ainda. Cadastre uma Consulta, Procedimento, Cirurgia, Protocolo ou Acompanhamento em Configurações → Precificação.'));
    root.appendChild(vazio); return;
  }

  function cfg() { return disp.find(t => t.tipo === ui.tipo) || disp[0]; }
  function itemAtual() { return cfg().colecao().find(x => x.id === ui.refId); }
  // Lista única com TODOS os itens de todos os tipos (value = "tipo|id"). O tipo fica
  // como sufixo discreto no rótulo só para diferenciar itens de categorias distintas.
  function todosItens() {
    const out = [];
    disp.forEach(t => t.colecao().forEach(x => out.push({ value: t.tipo + '|' + x.id, label: (x.nome || '(sem nome)') + ' · ' + t.label })));
    return out;
  }
  // Pré-seleciona uma Cirurgia quando houver (a maioria das simulações parte daí);
  // se não existir cirurgia cadastrada, cai no primeiro tipo disponível.
  const _tipoInicial = disp.find(t => t.tipo === 'cirurgia') || disp[0];
  const _prim = (_tipoInicial.colecao()[0] || {});
  const ui = { tipo: _tipoInicial.tipo, refId: _prim.id };

  // Se viemos de "Nova simulação" numa proposta: pré-seleciona o item e o paciente.
  let _pacienteInicial = '';
  if (_renegociar) {
    const rg = _renegociar; _renegociar = null;
    _pacienteInicial = rg.pacienteNome || '';
    let t = rg.refTipo ? disp.find(x => x.tipo === rg.refTipo) : null;
    let id = rg.refId || '';
    if (!t || !t.colecao().some(i => i.id === id)) {   // fallback por nome (propostas antigas)
      t = disp.find(x => x.label === rg.tipoLabel && x.colecao().some(i => (i.nome || '') === rg.itemNome))
        || disp.find(x => x.colecao().some(i => (i.nome || '') === rg.itemNome)) || null;
      const it = t ? t.colecao().find(i => (i.nome || '') === rg.itemNome) : null;
      id = it ? it.id : '';
    }
    if (t && id) { ui.tipo = t.tipo; ui.refId = id; }
  }

  // Seleção enxuta: um único menu com todos os itens.
  const selCard = el('div', 'card');
  const fItem = el('div', 'field'); fItem.appendChild(el('label', 'field-label', 'Item para simular'));
  fItem.appendChild(comboBusca(todosItens(), ui.tipo + '|' + ui.refId, v => {
    const part = String(v).split('|'); ui.tipo = part[0]; ui.refId = part[1]; atualizar();
  }, { placeholder: 'Pesquisar item…', mostrarVazio: false }));
  selCard.appendChild(fItem);
  // Nome do paciente: logo abaixo do item (usado ao salvar a proposta).
  const paciente = { nome: _pacienteInicial || '' };
  // Medicamentos aplicados na sessão (lançados no simulador, não no cadastro do item).
  // Cada linha: { produtoId, modo: 'mg'|'frasco', quantidade }.
  const medsUsados = (_renegociarMeds && _renegociarMeds.slice()) || [];
  _renegociarMeds = null;
  const fPac = el('div', 'field'); fPac.style.marginTop = '10px';
  fPac.appendChild(el('label', 'field-label', 'Nome do paciente *'));
  const inpPac = el('input', 'input'); inpPac.type = 'text'; inpPac.placeholder = 'Digite o nome completo'; inpPac.value = paciente.nome;
  inpPac.addEventListener('input', () => { paciente.nome = inpPac.value; });
  fPac.appendChild(inpPac); selCard.appendChild(fPac);
  root.appendChild(selCard);

  const out = el('div'); root.appendChild(out);

  // Simulação de PRODUTO avulso (revenda): custo → margem → preço, com comissão de
  // Produto (padrão 5%) e imposto ajustáveis. Autocontido (não usa o motor de serviço).
  function renderSimuladorProduto(item) {
    const custoUnit = Calc.valorUnitarioVariacao(item.variacoes && item.variacoes[0]) || 0;
    const negoc = { qtd: 1, margem: '', comissao: 8, imposto: '', desconto: '' };

    const cCusto = el('div', 'card'); cCusto.style.cssText = 'padding:14px; margin-top:12px; background:#fff;';
    cCusto.appendChild(el('div', 'field-label', 'Custo do produto'));
    const rowC = el('div'); rowC.style.cssText = 'display:flex; justify-content:space-between; padding:3px 0; font-size:13px;';
    rowC.appendChild(el('span', null, 'Custo por unidade')); rowC.appendChild(el('span', null, money(custoUnit)));
    cCusto.appendChild(rowC);
    if (custoUnit <= 0) cCusto.appendChild(el('p', 'sub', 'Defina o custo deste produto em Custos → Farmácia (categoria Produtos).'));
    out.appendChild(cCusto);

    const cNeg = el('div', 'card'); cNeg.style.cssText = 'padding:16px; margin-top:16px;';
    const h = el('h2', null, 'Simular venda do produto'); h.style.fontSize = '16px'; cNeg.appendChild(h);
    cNeg.appendChild(el('p', 'sub', 'Custo → margem → preço. A margem é sobre a venda; comissão e imposto também.'));
    const g = el('div', 'grid-3'); cNeg.appendChild(g);
    function campo(lab, key) {
      const f = el('div', 'field'); f.appendChild(el('label', 'field-label', lab));
      const i = el('input', 'input'); i.type = 'number'; i.min = '0'; i.step = 'any'; i.value = (negoc[key] === '' ? '' : negoc[key]);
      i.addEventListener('input', () => { negoc[key] = i.value; recalc(); });
      f.appendChild(i); return f;
    }
    g.appendChild(campo('Quantidade', 'qtd'));
    g.appendChild(campo('Margem desejada (%)', 'margem'));
    g.appendChild(campo('Comissão Produto (%)', 'comissao'));
    g.appendChild(campo('Imposto (%)', 'imposto'));
    g.appendChild(campo('Desconto (%)', 'desconto'));
    const resBox = el('div'); resBox.style.marginTop = '12px'; cNeg.appendChild(resBox);
    out.appendChild(cNeg);

    function recalc() {
      clear(resBox);
      const qtd = Calc.num(negoc.qtd) > 0 ? Calc.num(negoc.qtd) : 1;
      const CD = custoUnit * qtd;
      const v = (Calc.num(negoc.comissao) + Calc.num(negoc.imposto)) / 100;
      const margem = Calc.num(negoc.margem);
      const linha = (lab, val, cor, forte) => { const r = el('div'); r.style.cssText = 'display:flex; justify-content:space-between; align-items:baseline; padding:4px 0; font-size:14px;'; r.appendChild(el('span', null, lab)); const s = el('span'); s.style.cssText = 'font-family:var(--serif); font-weight:700; font-size:' + (forte ? '18px' : '15px') + '; color:' + (cor || 'var(--ink)') + ';'; s.textContent = val; r.appendChild(s); return r; };
      resBox.appendChild(linha('Custo total', money(CD), 'var(--muted)'));
      if (!(margem > 0)) { resBox.appendChild(el('p', 'sub', 'Informe a margem desejada para ver o preço.')); return; }
      const rec = Calc.precificar({ modo: 'margem', meta: margem, CD, v });
      if (!rec.ok) { resBox.appendChild(el('p', 'sub', rec.motivo || 'Não foi possível formar o preço.')); return; }
      resBox.appendChild(linha('Preço ideal (margem ' + margem + '%)', money(rec.preco), 'var(--green)', true));
      const desc = Calc.num(negoc.desconto) / 100;
      if (desc > 0) {
        const precoFinal = rec.preco * (1 - desc);
        const real = Calc.precificar({ modo: 'preco', meta: precoFinal, CD, v });
        resBox.appendChild(linha('Preço com desconto (' + Calc.num(negoc.desconto) + '%)', money(precoFinal), 'var(--gold-dark)'));
        if (real.ok) resBox.appendChild(linha('Lucro', money(real.lucro) + '  ·  margem real ' + pct(real.margem * 100), real.lucro >= 0 ? 'var(--green)' : 'var(--red)'));
      } else {
        resBox.appendChild(linha('Lucro', money(rec.lucro) + '  ·  margem ' + pct(rec.margem * 100), 'var(--green)'));
      }
    }
    recalc();
  }

  function atualizar() {
    clear(out);
    const item = itemAtual(); if (!item) return;
    const categoria = cfg().categoria;
    if (categoria === 'Produto') { renderSimuladorProduto(item); return; }
    const ehCirurgia = categoria === 'Cirurgia';

    // 1) Composição
    const cComp = el('div', 'card'); cComp.style.cssText = 'padding:14px; margin-top:12px;';
    cComp.appendChild(el('div', 'field-label', 'O que está incluso'));
    const linhas = composicaoLinhas(item, state);
    if (!linhas.length) cComp.appendChild(el('p', 'sub', 'Item sem serviços/produtos cadastrados.'));
    else linhas.forEach(t => { const p = el('p', 'sub'); p.style.margin = '2px 0'; p.textContent = '• ' + t; cComp.appendChild(p); });
    out.appendChild(cComp);

    // 2) Custo interno (quebra por categoria)
    const b = Calc.custoBreakdown(item, state, categoria);
    // Medicamentos usados nesta sessão (custo extra somado ao item).
    const _prodPorId = {}; (state.produtos || []).forEach(p => { _prodPorId[String(p.id)] = p; });
    function custoLinhaMed(linha) {
      const p = _prodPorId[String(linha.produtoId)]; if (!p) return 0;
      const custoFrasco = Calc.valorUnitarioVariacao((p.variacoes || [])[0]) || 0;
      const mgTot = Calc.mgTotaisDoFrasco(p.dose);
      const modo = (mgTot > 0) ? 'mg' : 'frasco';
      return Calc.custoDeUsoMedicamento({ custoFrasco, modo, mgTotais: mgTot, quantidade: Calc.num(linha.quantidade) });
    }
    const custoMedsExtra = medsUsados.reduce((s, l) => s + custoLinhaMed(l), 0);
    b.total += custoMedsExtra;
    const cCusto = el('div', 'card'); cCusto.style.cssText = 'padding:14px; margin-top:12px; background:#fff;';
    cCusto.appendChild(el('div', 'field-label', 'Custo interno'));
    const _linhaCusto = (lab, val) => { const row = el('div'); row.style.cssText = 'display:flex; justify-content:space-between; padding:3px 0; font-size:13px;'; row.appendChild(el('span', null, lab)); row.appendChild(el('span', null, money(val))); return row; };
    const _sub = (lab, valTxt) => { const row = el('div'); row.style.cssText = 'display:flex; justify-content:space-between; padding:1px 0 1px 16px; font-size:12px; color:var(--muted);'; row.appendChild(el('span', null, lab)); row.appendChild(el('span', null, valTxt)); return row; };
    [['Estrutura', b.estrutura], ['Custo indireto', b.indiretos], ['Pessoas', b.pessoas], ['Medicamentos/Injetáveis', b.medicamentos], ['Suplementos', b.suplementos], ['Insumos', b.insumos], ['Produtos', b.produtos], ['Outros custos diretos', b.outros]]
      .forEach(function (par) {
        if (!par[1]) return;
        cCusto.appendChild(_linhaCusto(par[0], par[1]));
        // Detalhe minimalista de Pessoas: quanto de folha por profissional.
        if (par[0] === 'Pessoas') {
          Calc.maoObraDetalhado(item, state).forEach(d => {
            cCusto.appendChild(_sub('• ' + (d.nome || '(sem nome)') + (d.multi ? ' · ' + (d.servicoNome || 'serviço') : ''), money(d.custo)));
          });
        }
      });
    // Remuneração por produção: mostra para fixo E para % (que soma R$ 0 no custo fixo,
    // mas incide sobre a venda). O R$ do % aparece na negociação, onde o preço é conhecido.
    const prodDet = Calc.remuneracaoProducaoDetalhe(item, state);
    if (prodDet.length) {
      const hrow = el('div'); hrow.style.cssText = 'display:flex; justify-content:space-between; padding:3px 0; font-size:13px;';
      hrow.appendChild(el('span', null, 'Remuneração por produção'));
      hrow.appendChild(el('span', null, b.producao > 0 ? money(b.producao) : ''));
      cCusto.appendChild(hrow);
      prodDet.forEach(d => {
        const txt = d.forma === 'fixo' ? money(d.valor) : (d.valor + '% da venda');
        cCusto.appendChild(_sub('• ' + (d.nome || '(sem nome)'), txt));
      });
    }
    if (custoMedsExtra > 0) cCusto.appendChild(_linhaCusto('Medicamentos usados (sessão)', custoMedsExtra));
    const tot = el('div'); tot.style.cssText = 'display:flex; justify-content:space-between; padding:8px 0 0; margin-top:4px; border-top:1px solid var(--card-border); font-weight:700;';
    tot.appendChild(el('span', null, 'Custo total')); tot.appendChild(el('span', null, money(b.total))); cCusto.appendChild(tot);

    // Variáveis SOBRE A VENDA (não são custo de execução — incidem sobre o preço):
    // impostos e comissão (esta, por profissional). Mostradas para você saber exatamente.
    let impPct = 0; const _seenImp = new Set();
    const pdv = Calc.planoDeItem(item, state);
    (pdv.plano.servicos || []).forEach(l => {
      const s = (state.servicos || []).find(x => x.id === l.servicoId); if (!s) return;
      (s.impostosIds || []).forEach(id => {
        if (_seenImp.has(id)) return; _seenImp.add(id);
        const imp = ((state.custosVariaveis || {}).impostos || []).find(x => x.id === id);
        if (imp) impPct += Calc.num(imp.percentual);
      });
    });
    const _detArea = Calc.payoutsAreaDetalhe(item, state);
    const comLista = _detArea.filter(x => x.tipo === 'comissao');
    const gratLista = _detArea.filter(x => x.tipo === 'gratificacao');
    if (impPct > 0 || comLista.length || gratLista.length) {
      const varBox = el('div'); varBox.style.cssText = 'margin-top:10px; padding-top:8px; border-top:1px dashed var(--card-border);';
      varBox.appendChild(el('div', 'field-label', 'Variáveis sobre a venda'));
      const _linhaPct = (lab, valTxt) => { const r = el('div'); r.style.cssText = 'display:flex; justify-content:space-between; padding:3px 0; font-size:13px;'; r.appendChild(el('span', null, lab)); r.appendChild(el('span', null, valTxt)); return r; };
      const _cab = lab => { const r = el('div'); r.style.cssText = 'display:flex; justify-content:space-between; padding:3px 0; font-size:13px;'; r.appendChild(el('span', null, lab)); r.appendChild(el('span', null, '')); varBox.appendChild(r); };
      const _nome = id => { const p = (state.profissionais || []).find(x => x.id === id); return (p && p.nome) || '(sem nome)'; };
      if (impPct > 0) varBox.appendChild(_linhaPct('Impostos', pct(impPct)));
      if (comLista.length) {
        _cab('Comissões');
        comLista.forEach(c => {
          const imp = Calc.num(c.impostoComissao);
          let txt;
          if (c.forma === 'fixo') {
            const base = c.valor * (c.vezes || 1);
            txt = money(base * (1 + imp / 100)) + (imp > 0 ? ' (fixo, c/ imp. ' + pct(imp) + ')' : ' (fixo)');
          } else {
            txt = imp > 0 ? (pct(c.valor) + ' + imp. ' + pct(imp) + ' = ' + pct(c.valor * (1 + imp / 100)) + ' da venda') : (pct(c.valor) + ' da venda');
          }
          varBox.appendChild(_sub('• ' + (c.area || 'Área'), txt));
        });
      }
      if (gratLista.length) {
        _cab('Gratificações');
        gratLista.forEach(gr => {
          const txt = gr.forma === 'fixo' ? money(gr.valor * (gr.vezes || 1)) + ' (fixo)' : pct(gr.valor) + ' da venda';
          varBox.appendChild(_sub('• ' + (gr.area || 'Área'), txt));
        });
      }
      cCusto.appendChild(varBox);
    }
    out.appendChild(cCusto);

    // ── Bloco: Medicamentos usados nesta sessão ──────────────────────────────
    const cMed = el('div', 'card'); cMed.style.cssText = 'padding:16px; margin-top:16px;';
    const hMed = el('h2', null, 'Medicamentos usados nesta sessão'); hMed.style.fontSize = '16px'; cMed.appendChild(hMed);
    cMed.appendChild(el('p', 'sub', 'Lance o que foi aplicado e a dose. Substância única cobra por mg; fórmula composta cobra por ampola/frasco. O custo entra no total e nos preços.'));
    const medOpcoes = (state.produtos || [])
      .filter(p => (p.categoria === 'Medicamentos' || p.categoria === 'Suplementos'))
      .filter(p => Calc.valorUnitarioVariacao((p.variacoes || [])[0]) > 0)
      .map(p => ({ value: String(p.id), label: p.nome || '(sem nome)' }));
    const medListBox = el('div'); cMed.appendChild(medListBox);
    function renderMedLinhas() {
      clear(medListBox);
      if (!medsUsados.length) { const e = el('p', 'sub', 'Nenhum medicamento lançado.'); e.style.marginTop = '6px'; medListBox.appendChild(e); }
      medsUsados.forEach((linha, idx) => {
        const p = _prodPorId[String(linha.produtoId)];
        const mgTot = p ? Calc.mgTotaisDoFrasco(p.dose) : null;
        const modo = (mgTot > 0) ? 'mg' : 'frasco';
        linha.modo = modo;
        const wrap = el('div', 'card'); wrap.style.cssText = 'padding:12px 38px 12px 12px; margin-top:8px; position:relative; background:#fff;';
        const g = el('div', 'grid-3');
        const fSel = el('div', 'field'); fSel.appendChild(el('label', 'field-label', 'Medicamento'));
        fSel.appendChild(comboBusca(medOpcoes, String(linha.produtoId || ''), v => { linha.produtoId = v; atualizar(); }, { placeholder: 'Pesquisar…', mostrarVazio: false }));
        g.appendChild(fSel);
        const fq = el('div', 'field'); fq.appendChild(el('label', 'field-label', modo === 'mg' ? 'Dose usada (mg)' : 'Ampolas/frascos usados'));
        const iq = el('input', 'input'); iq.type = 'number'; iq.min = '0'; iq.step = 'any';
        iq.value = (linha.quantidade == null ? '' : linha.quantidade);
        iq.addEventListener('change', () => { linha.quantidade = iq.value; atualizar(); });
        fq.appendChild(iq); g.appendChild(fq);
        const fc = el('div', 'field'); fc.appendChild(el('label', 'field-label', 'Custo'));
        const vc = el('div'); vc.style.cssText = 'padding:8px 0; font-family:var(--serif); font-weight:700;';
        vc.textContent = money(custoLinhaMed(linha)); fc.appendChild(vc); g.appendChild(fc);
        wrap.appendChild(g);
        if (p && modo === 'frasco' && String(p.categoria) === 'Medicamentos') {
          const av = el('p', 'sub', 'Cadastro sem dose por mg: cobrando por frasco.'); av.style.margin = '4px 0 0'; wrap.appendChild(av);
        }
        const rm = el('button', null, '×'); rm.type = 'button'; rm.title = 'Remover';
        rm.style.cssText = 'position:absolute; top:6px; right:6px; width:26px; height:26px; padding:0; line-height:24px; text-align:center; border:none; background:transparent; color:var(--muted); font-size:20px; cursor:pointer; border-radius:6px;';
        rm.addEventListener('click', () => { medsUsados.splice(idx, 1); atualizar(); });
        wrap.appendChild(rm);
        medListBox.appendChild(wrap);
      });
    }
    renderMedLinhas();
    const addMed = el('button', 'btn btn-ghost', '＋ Adicionar medicamento'); addMed.style.marginTop = '10px';
    addMed.addEventListener('click', () => { medsUsados.push({ produtoId: '', modo: 'frasco', quantidade: '' }); atualizar(); });
    cMed.appendChild(addMed);
    out.appendChild(cMed);

    // 3) Preços de referência
    const margemDes = Calc.num(item.margemDesejada), margemMin = Calc.num(item.margemMinima), precoTab = Calc.num(item.precoTabela);
    if (margemDes <= 0 && margemMin <= 0 && precoTab <= 0) {
      const aviso = el('div', 'avisos'); aviso.style.marginTop = '12px';
      aviso.appendChild(el('div', 'avisos-titulo', 'Preço-base ainda não definido'));
      aviso.appendChild(el('div', 'avisos-item', 'Defina margem desejada, margem mínima e preço sugerido deste item na engrenagem → Precificação (bloco "Preço-base") para ver os preços de referência.'));
      out.appendChild(aviso); return;
    }
    const recRec = margemDes > 0 ? precoRecomendado(item, state, margemDes, categoria, custoMedsExtra) : null;
    const recMin = margemMin > 0 ? precoRecomendado(item, state, margemMin, categoria, custoMedsExtra) : null;
    const pMin = recMin && recMin.ok ? recMin.preco : 0;
    const pRec = recRec && recRec.ok ? recRec.preco : 0;

    const grid = el('div', 'grid-3'); grid.style.marginTop = '12px';
    grid.appendChild(_cardPreco('Preço mínimo saudável', pMin, 'margem mín. ' + (margemMin || '—') + '%', 'var(--amber)'));
    grid.appendChild(_cardPreco('Preço recomendado', pRec, 'margem ' + (margemDes || '—') + '%', 'var(--green)'));
    grid.appendChild(_cardPreco('Preço de tabela', precoTab, 'cadastrado', 'var(--gold-dark)'));
    out.appendChild(grid);
    _barraPrecos(out, pMin, precoTab, pRec);

    // 4) Negociação em tempo real (B3): mexe nas condições → resultado + semáforo.
    const negoc = { preco: (precoTab > 0 ? precoTab : (pRec || pMin || 0)), descontoPct: '', cartao: { maquinetaId: '', forma: '', parcelaId: '' },
      entradaPct: 30, nParcelas: 1, margemSuperiorPct: (margemDes > 0 ? margemDes + 10 : ''), recebimento: 'antecipado' };
    const pd = Calc.planoDeItem(item, state); pd.plano.categoriaComissao = categoria;
    const vBase = Calc.percentuaisVariaveis(pd.plano, pd.state, null);   // impostos + comissão (sem cartão)
    const maquinetas = (state.custosVariaveis && state.custosVariaveis.maquinetas) || [];

    const cNeg = el('div', 'card'); cNeg.style.cssText = 'padding:16px; margin-top:16px;';
    const hNeg = el('h2', null, 'Condição da proposta'); hNeg.style.fontSize = '16px'; cNeg.appendChild(hNeg);
    cNeg.appendChild(el('p', 'sub', 'Mexa nas condições e veja o resultado na hora.'));
    const gForm = el('div', 'grid-2'); cNeg.appendChild(gForm);
    gForm.appendChild(_campoNum('Preço', negoc, 'preco', 'money', recalc));
    gForm.appendChild(_campoNum('Desconto', negoc, 'descontoPct', 'percent', recalc));

    const fMaq = el('div', 'field'); fMaq.appendChild(el('label', 'field-label', 'Pagamento (maquineta)'));
    fMaq.appendChild(comboBusca(maquinetas.map(m => ({ value: m.id, label: m.nome || '(sem nome)' })), negoc.cartao.maquinetaId, v => { negoc.cartao = { maquinetaId: v, forma: v ? 'debito' : '', parcelaId: '' }; renderForma(); recalc(); }, { vazio: 'À vista / sem cartão', mostrarVazio: true }));
    cNeg.appendChild(fMaq);
    const formaHolder = el('div'); cNeg.appendChild(formaHolder);
    function renderForma() {
      clear(formaHolder);
      if (!negoc.cartao.maquinetaId) return;
      const maq = maquinetas.find(m => m.id === negoc.cartao.maquinetaId);
      const atual = negoc.cartao.forma === 'parcela' ? ('parcela:' + negoc.cartao.parcelaId) : negoc.cartao.forma;
      const opcoesForma = [{ value: 'debito', label: 'Débito' }, { value: 'creditoVista', label: 'Crédito à vista' }]
        .concat((maq ? (maq.parcelas || []) : []).map(p => ({ value: 'parcela:' + p.id, label: 'De ' + p.de + ' a ' + p.ate + 'x — ' + Calc.num(p.taxa).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%' })));
      const f = el('div', 'field'); f.appendChild(el('label', 'field-label', 'Forma'));
      f.appendChild(comboBusca(opcoesForma, atual, v => { if (v.indexOf('parcela:') === 0) { negoc.cartao.forma = 'parcela'; negoc.cartao.parcelaId = v.slice(8); } else { negoc.cartao.forma = v; negoc.cartao.parcelaId = ''; } recalc(); }, { mostrarVazio: false }));
      formaHolder.appendChild(f);
    }
    renderForma();

    if (ehCirurgia) {
      const gCir = el('div', 'grid-2'); gCir.style.marginTop = '8px'; cNeg.appendChild(gCir);
      gCir.appendChild(_campoNum('Entrada', negoc, 'entradaPct', 'percent', recalc));
      gCir.appendChild(_campoNum('Nº de parcelas', negoc, 'nParcelas', 'number', recalc));
      gCir.appendChild(_campoNum('Margem superior', negoc, 'margemSuperiorPct', 'percent', recalc));
      const fReceb = el('div', 'field'); fReceb.appendChild(el('label', 'field-label', 'Recebimento'));
      fReceb.appendChild(comboBusca([{ value:'antecipado', label:'Antecipado (~30 dias)' }, { value:'mesames', label:'Mês a mês' }], negoc.recebimento, v => { negoc.recebimento = v; recalc(); }, { mostrarVazio:false }));
      gCir.appendChild(fReceb);
    }

    const resBox = el('div'); resBox.style.marginTop = '12px'; cNeg.appendChild(resBox);
    out.appendChild(cNeg);

    let ultimoResultado = null;   // guarda o cálculo atual p/ salvar a proposta
    function recalc() {
      clear(resBox);
      const vCartao = Calc.percentuaisVariaveis(pd.plano, pd.state, negoc.cartao);
      const cardFeePct = Math.max(0, vCartao - vBase);
      // Desconto travado em 0–100% (evita desconto negativo aumentando o preço,
      // ou > 100% virando valor negativo e proposta com margem negativa "válida").
      const descontoPct = Math.min(100, Math.max(0, Calc.num(negoc.descontoPct)));
      const valor = Calc.num(negoc.preco) * (1 - descontoPct / 100);
      const r = Calc.precificar({ modo: 'preco', meta: valor, CD: b.total, v: vCartao });
      if (!r.ok) { ultimoResultado = null; resBox.appendChild(el('p', 'sub', r.motivo || 'Não foi possível calcular.')); return; }
      const taxaCartao = valor * cardFeePct;
      const margem = r.margem;
      ultimoResultado = { valor: valor, taxaCartao: taxaCartao, custoTotal: r.custoTotal, lucro: r.lucro, margem: margem };
      function linha(k, v, hero) {
        const row = el('div'); row.style.cssText = 'display:flex; justify-content:space-between; align-items:baseline; padding:5px 0;' + (hero ? '' : ' border-top:1px dashed var(--card-border);');
        row.appendChild(el('span', hero ? 'field-label' : 'sub', k));
        const val = el('span'); val.style.cssText = 'font-family:var(--serif); font-weight:700; font-size:' + (hero ? '22px' : '15px') + '; color:var(--ink);'; val.textContent = v;
        row.appendChild(val); resBox.appendChild(row);
      }
      linha('Valor da proposta', money(valor), true);
      if (taxaCartao > 0) linha('Taxa do cartão', '– ' + money(taxaCartao));
      linha('Custo total', money(r.custoTotal));
      linha('Lucro estimado', money(r.lucro));
      linha('Margem final', pct(margem * 100));
      const horas = b.minutosMaoObra / 60;
      if (horas > 0) linha('Lucro por hora de equipe', money(r.lucro / horas));

      let cor = 'var(--green)', bg = 'var(--green-bg)', bd = 'var(--green-border)', txt = '🟢 Venda saudável';
      if (margemMin > 0 && margem < margemMin / 100) { cor = 'var(--red)'; bg = 'var(--red-bg)'; bd = 'var(--red-border)'; txt = '🔴 Abaixo da margem mínima'; }
      else if (margemDes > 0 && margem < margemDes / 100) { cor = 'var(--amber)'; bg = 'var(--amber-bg)'; bd = 'var(--amber-border)'; txt = '🟡 Atenção — abaixo da margem desejada'; }
      const sem = el('div'); sem.style.cssText = 'margin-top:12px; padding:12px 16px; border-radius:var(--radius); font-family:var(--poppins); font-weight:700; font-size:15px; color:' + cor + '; background:' + bg + '; border:1px solid ' + bd + ';'; sem.textContent = txt;
      resBox.appendChild(sem);

      // B4 — Desconto máximo saudável (mantém a margem ≥ mínima nesta condição).
      if (margemMin > 0) {
        const box = el('div'); box.style.cssText = 'margin-top:10px; padding:12px 16px; border-radius:var(--radius); background:var(--card-bg); border:1px dashed var(--card-border-strong);';
        const mMin = margemMin / 100;
        const folga = (1 - vCartao) - mMin;   // (1−v) − margem mínima
        const precoBase = Calc.num(negoc.preco);
        if (folga <= 0) {
          box.appendChild(el('p', 'sub', 'Nesta forma de pagamento, a margem mínima de ' + margemMin + '% não é alcançável (as taxas + custos já a ultrapassam). Reveja o pagamento.'));
        } else {
          const valorMin = b.total / folga;                       // menor valor que respeita a margem mínima
          const descMaxPct = precoBase > 0 ? Math.max(0, (1 - valorMin / precoBase) * 100) : 0;
          const podeReduzir = valor - valorMin;                   // do valor atual até o piso saudável
          const t1 = el('div'); t1.style.cssText = 'font-family:var(--poppins); font-weight:700; font-size:14px; color:var(--gold-dark);';
          t1.textContent = 'Desconto máximo saudável nesta condição: ' + pct(descMaxPct);
          box.appendChild(t1);
          const t2 = el('p', 'sub'); t2.style.margin = '3px 0 0';
          t2.textContent = podeReduzir > 0.005
            ? 'Você ainda pode reduzir até ' + money(podeReduzir) + ' sem furar a margem mínima (piso saudável: ' + money(valorMin) + ').'
            : 'Você já está no limite da margem mínima — não dá para reduzir mais sem furá-la.';
          box.appendChild(t2);
        }
        resBox.appendChild(box);
      }

      // ── D — "Medicamentos com melhor margem disponível no estoque" ───────────
      // Para cada produto do protocolo, se o estoque tem uma opção MAIS BARATA que o
      // custo usado (o teto do C), mostra a economia possível — mais margem pra negociar.
      try {
        const prods = (pd.plano && pd.plano.produtos) || [];
        const byId = {}; (pd.state.produtos || []).forEach(p => { byId[String(p.id)] = p; });
        const sugestoes = [];
        prods.forEach(lp => {
          const p = byId[String(lp.produtoId)]; if (!p || !p.variacoes) return;
          const v = p.variacoes.find(x => x.id === lp.variacaoId) || p.variacoes[0]; if (!v) return;
          const usado = Calc.valorUnitarioVariacao(v);        // custo/unid usado (teto)
          const minEst = Calc.num(v.custoEstoqueUnitMin);     // opção mais barata no estoque
          if (minEst > 0 && minEst < usado - 0.0001) {
            const qtd = Calc.num(lp.quantidade) || 0;
            sugestoes.push({ nome: p.nome || 'Produto', usado: usado, min: minEst, economia: (usado - minEst) * qtd });
          }
        });
        if (sugestoes.length) {
          const box2 = el('div'); box2.style.cssText = 'margin-top:10px; padding:12px 16px; border-radius:var(--radius); background:var(--green-bg); border:1px solid var(--green-border);';
          const t = el('div'); t.style.cssText = 'font-family:var(--poppins); font-weight:700; font-size:14px; color:var(--green);';
          t.textContent = 'Medicamentos com melhor margem disponível no estoque';
          box2.appendChild(t);
          const sub = el('p', 'sub', 'Há opções mais baratas no estoque. Usando o lote mais barato, sobra mais margem pra negociar:'); sub.style.margin = '3px 0 6px'; box2.appendChild(sub);
          sugestoes.forEach(s => {
            const row = el('div'); row.style.cssText = 'display:flex; justify-content:space-between; gap:12px; padding:3px 0; border-top:1px dashed var(--card-border);';
            row.appendChild(el('span', 'sub', s.nome + ' — usa ' + money(s.usado) + '/unid, há a ' + money(s.min) + '/unid'));
            const e = el('span'); e.style.cssText = 'font-family:var(--serif); font-weight:700; color:var(--green); white-space:nowrap;'; e.textContent = '+ ' + money(s.economia);
            row.appendChild(e); box2.appendChild(row);
          });
          resBox.appendChild(box2);
        }
      } catch (e) { console.error('sugestões estoque', e); }

      // ── Simulação da CIRURGIA (entrada · parcelas · líquido · cronograma · equilíbrio) ──
      if (ehCirurgia) {
        const wrap = el('div'); wrap.style.cssText = 'margin-top:14px; padding:14px 16px; border-radius:var(--radius); background:var(--card-bg); border:1px solid var(--card-border-strong);';
        wrap.appendChild(el('div', 'field-label', 'Simulação da cirurgia'));
        function rowc(k, v, cor, forte) {
          const row = el('div'); row.style.cssText = 'display:flex; justify-content:space-between; gap:12px; padding:3px 0; font-size:13px;';
          row.appendChild(el('span', 'sub', k));
          const s = el('span'); s.style.cssText = 'white-space:nowrap; font-weight:' + (forte ? '700' : '600') + '; color:' + (cor || 'var(--ink)') + ';'; s.textContent = v;
          row.appendChild(s); return row;
        }
        // Faixa de valores (mínimo permitido · ideal · margem superior)
        const mSup = Calc.num(negoc.margemSuperiorPct);
        const recSup = mSup > 0 ? precoRecomendado(item, state, mSup, categoria, custoMedsExtra) : null;
        const pSup = recSup && recSup.ok ? recSup.preco : 0;
        wrap.appendChild(rowc('Valor mínimo permitido (margem ' + (margemMin || '—') + '%)', pMin ? money(pMin) : '—', 'var(--amber)'));
        wrap.appendChild(rowc('Valor ideal (margem ' + (margemDes || '—') + '%)', pRec ? money(pRec) : '—', 'var(--green)'));
        wrap.appendChild(rowc('Valor com margem superior (' + (mSup || '—') + '%)', pSup ? money(pSup) : '—', 'var(--gold-dark)'));
        // Ponto de equilíbrio (lucro zero nesta forma de pagamento)
        const equilibrio = (1 - vCartao) > 0 ? b.total / (1 - vCartao) : 0;
        wrap.appendChild(rowc('Ponto de equilíbrio (lucro zero)', equilibrio > 0 ? money(equilibrio) : '—', 'var(--red)'));

        // Entrada + parcelamento + líquido
        const entradaPct = Math.min(100, Math.max(0, Calc.num(negoc.entradaPct)));
        const entrada = valor * entradaPct / 100;
        const financiado = Math.max(0, valor - entrada);
        const nParc = Math.max(1, Math.round(Calc.num(negoc.nParcelas)) || 1);
        const taxaFin = financiado * cardFeePct;             // taxa do cartão só sobre o parcelado
        const valorParcela = nParc > 0 ? financiado / nParc : 0;
        const finLiq = financiado - taxaFin;                 // parcelado já líquido de taxa
        const liquido = valor - taxaFin;                     // entrada (sem taxa) + parcelado líquido

        const sep = el('div'); sep.style.cssText = 'margin-top:8px; padding-top:6px; border-top:1px solid var(--card-border);'; wrap.appendChild(sep);
        wrap.appendChild(rowc('Entrada (' + entradaPct + '%)', money(entrada)));
        wrap.appendChild(rowc('Parcelado', financiado > 0 ? (nParc + 'x de ' + money(valorParcela)) : '—'));
        if (taxaFin > 0) wrap.appendChild(rowc('Taxa do cartão (sobre o parcelado)', '– ' + money(taxaFin), 'var(--red)'));
        wrap.appendChild(rowc('Valor líquido no caixa', money(liquido), 'var(--green)', true));

        // Cronograma dos recebimentos
        const cron = el('div'); cron.style.marginTop = '8px';
        cron.appendChild(el('div', 'sub', 'Cronograma dos recebimentos (' + (negoc.recebimento === 'mesames' ? 'mês a mês' : 'antecipado') + '):'));
        if (entrada > 0) cron.appendChild(rowc('Entrada — hoje', money(entrada)));
        if (negoc.recebimento === 'mesames') {
          const parcLiq = nParc > 0 ? finLiq / nParc : 0;
          for (let i = 1; i <= Math.min(nParc, 12); i++) cron.appendChild(rowc(i + 'ª parcela — D+' + (30 * i), money(parcLiq)));
          if (nParc > 12) cron.appendChild(el('p', 'sub', '… (+' + (nParc - 12) + ' parcelas de ' + money(nParc > 0 ? finLiq / nParc : 0) + ')'));
        } else {
          cron.appendChild(rowc('Parcelado líquido — ~D+30', money(finLiq)));
        }
        wrap.appendChild(cron);

        // Alerta de queda de margem
        if (margemDes > 0 && margem < margemDes / 100 - 1e-9) {
          const al = el('div'); al.style.cssText = 'margin-top:10px; padding:10px 14px; border-radius:var(--radius); background:var(--amber-bg); border:1px solid var(--amber-border); color:var(--amber); font-weight:600; font-size:13.5px;';
          al.textContent = 'Com este desconto e esta forma de pagamento, sua margem cai de ' + pct(margemDes) + ' (ideal) para ' + pct(margem * 100) + '.';
          wrap.appendChild(al);
        }
        resBox.appendChild(wrap);
      }
    }
    recalc();

    // Salvar proposta (com o nome do paciente) — pro fechamento ver depois.
    const salvarWrap = el('div'); salvarWrap.style.cssText = 'margin-top:14px; padding-top:12px; border-top:1px solid var(--card-border);';
    const prop = { observacoes: '' };
    salvarWrap.appendChild(_campoTexto('Observações (opcional)', prop, 'observacoes'));
    const btnSalvarProp = el('button', 'btn btn-primary', 'Salvar proposta'); btnSalvarProp.style.marginTop = '10px';
    btnSalvarProp.addEventListener('click', () => {
      if (!paciente.nome.trim()) { toast('Informe o nome do paciente (acima, abaixo do item).', 'error'); return; }
      if (!ultimoResultado) { toast('Ajuste a proposta antes de salvar.', 'error'); return; }
      state.propostas = state.propostas || [];
      state.propostas.push({
        id: Store.uid(), salvoEm: new Date().toISOString(),
        pacienteNome: paciente.nome.trim(), observacoes: prop.observacoes.trim(),
        tipo: cfg().label, itemNome: item.nome || '(sem nome)',
        refTipo: ui.tipo, refId: ui.refId,   // p/ reabrir no Simulador ao renegociar

        composicao: composicaoLinhas(item, state),
        precoBase: Calc.num(negoc.preco), descontoPct: Calc.num(negoc.descontoPct),
        pagamento: descricaoPagamento(negoc.cartao, maquinetas),
        valor: ultimoResultado.valor, taxaCartao: ultimoResultado.taxaCartao,
        custoTotal: ultimoResultado.custoTotal, lucro: ultimoResultado.lucro, margem: ultimoResultado.margem,
        medicamentosUsados: medsUsados.filter(l => l.produtoId && Calc.num(l.quantidade) > 0)
          .map(l => ({ produtoId: l.produtoId, nome: (_prodPorId[String(l.produtoId)] || {}).nome || '', modo: l.modo, quantidade: l.quantidade, custo: custoLinhaMed(l) })),
      });
      salvarPropostaItem(state.propostas[state.propostas.length - 1]);   // grava só esta proposta na tabela
      toast('Proposta de ' + paciente.nome.trim() + ' salva. Veja em Propostas.', 'info');
      paciente.nome = ''; inpPac.value = '';   // limpa o nome do paciente (fica no selCard)
      atualizar();   // limpa os demais campos
    });
    salvarWrap.appendChild(btnSalvarProp);
    cNeg.appendChild(salvarWrap);
  }

  atualizar();
}

// ══════════ ÁREA PROPOSTAS ══════════
// Propostas salvas no simulador (com nome do paciente) — para o fechamento ver
// o que foi oferecido. Guardadas em state.propostas (mesmo blob do estado).
function verProposta(p, onChange) {
  const modal = el('div', 'modal');
  const backdrop = el('div', 'modal-backdrop'); backdrop.addEventListener('click', fechar);
  const cardM = el('div', 'modal-card'); cardM.style.cssText += 'width:min(94vw,470px); max-height:86vh; overflow-y:auto; text-align:left;';
  cardM.appendChild(el('h3', null, 'Proposta — ' + (p.pacienteNome || '')));
  cardM.appendChild(el('p', null, (p.tipo ? p.tipo + ': ' : '') + (p.itemNome || '') + (p.salvoEm ? '  ·  ' + new Date(p.salvoEm).toLocaleString('pt-BR') : '')));
  if ((p.composicao || []).length) {
    cardM.appendChild(el('div', 'field-label', 'O que foi oferecido'));
    p.composicao.forEach(t => { const l = el('p', 'sub'); l.style.margin = '2px 0'; l.textContent = '• ' + t; cardM.appendChild(l); });
  }
  const box = el('div'); box.style.marginTop = '10px'; cardM.appendChild(box);
  function ln(k, v) { const row = el('div'); row.style.cssText = 'display:flex; justify-content:space-between; align-items:baseline; padding:5px 0; border-top:1px dashed var(--card-border);'; row.appendChild(el('span', 'sub', k)); const s = el('span'); s.style.cssText = 'font-family:var(--serif); font-weight:700;'; s.textContent = v; row.appendChild(s); box.appendChild(row); }
  if (Calc.num(p.precoBase) > 0) ln('Preço base', money(p.precoBase));
  if (Calc.num(p.descontoPct) > 0) ln('Desconto', pct(p.descontoPct));
  if (p.pagamento) ln('Pagamento', p.pagamento);
  ln('Valor da proposta', money(p.valor));
  (p.medicamentosUsados || []).forEach(m => {
    const un = m.modo === 'mg' ? ' mg' : ' fr.';
    ln('• ' + (m.nome || 'Medicamento') + ' (' + m.quantidade + un + ')', money(m.custo));
  });
  if (Calc.num(p.custoTotal) > 0) ln('Custo total', money(p.custoTotal));
  ln('Lucro', money(p.lucro));
  ln('Margem', pct(Calc.num(p.margem) * 100));
  if (p.observacoes) { const h = el('div', 'field-label'); h.style.marginTop = '10px'; h.textContent = 'Observações'; cardM.appendChild(h); const o = el('p', 'sub'); o.textContent = p.observacoes; cardM.appendChild(o); }
  const actions = el('div', 'modal-actions');
  // Excluir (discreto, à esquerda) — saiu da lista, fica aqui no detalhe.
  const btnDel = el('button', 'btn btn-ghost', 'Excluir'); btnDel.style.marginRight = 'auto'; btnDel.style.color = 'var(--red)';
  btnDel.addEventListener('click', async () => {
    if (!(await confirmar('Excluir a proposta de "' + (p.pacienteNome || '') + '"?', { titulo: 'Excluir proposta', okLabel: 'Excluir', perigo: true }))) return;
    state.propostas = (state.propostas || []).filter(x => x.id !== p.id); _deleteRow(TAB_PROPOSTAS, p.id);
    fechar(); if (typeof onChange === 'function') onChange();
  });
  actions.appendChild(btnDel);
  // Nova simulação (renegociar): abre o Simulador com o MESMO item e paciente. Não
  // edita esta proposta; se salvar, vira uma NOVA proposta (mesmo nome + data de hoje).
  const btnReneg = el('button', 'btn btn-secondary', 'Nova simulação');
  btnReneg.addEventListener('click', () => {
    _renegociar = { pacienteNome: p.pacienteNome || '', refTipo: p.refTipo || '', refId: p.refId || '', itemNome: p.itemNome || '', tipoLabel: p.tipo || '' };
    _renegociarMeds = (p.medicamentosUsados || []).map(m => ({ produtoId: m.produtoId, modo: m.modo, quantidade: m.quantidade }));
    fechar();
    trocarArea('simulador');
  });
  actions.appendChild(btnReneg);
  const ok = el('button', 'btn btn-primary', 'Fechar'); ok.addEventListener('click', fechar); actions.appendChild(ok); cardM.appendChild(actions);
  modal.appendChild(backdrop); modal.appendChild(cardM); document.body.appendChild(modal);
  function fechar() { modal.remove(); }
}
function renderPropostas(root) {
  state.propostas = state.propostas || [];
  const card = el('div', 'card');
  card.appendChild(el('h2', null, 'Propostas'));
  card.appendChild(el('p', 'sub', 'Marque o retorno de cada proposta (ganha/perdida). Clique para ver os detalhes ou renegociar.'));

  let filtroStatus = 'aberta';
  const stStatus = p => (p.status === 'ganha' || p.status === 'perdida') ? p.status : 'aberta';
  const FILTROS = [['aberta', 'Em aberto'], ['ganha', 'Ganhas'], ['perdida', 'Perdidas']];

  const chips = el('div'); chips.style.cssText = 'display:flex; gap:8px; flex-wrap:wrap; margin-top:12px;';
  card.appendChild(chips);
  const listBox = el('div'); listBox.style.marginTop = '14px'; card.appendChild(listBox);
  root.appendChild(card);

  function pintarChips() {
    clear(chips);
    FILTROS.forEach(([val, lab]) => {
      const n = state.propostas.filter(p => stStatus(p) === val).length;
      const ativo = filtroStatus === val;
      const b = el('button', null, lab + ' (' + n + ')');
      b.style.cssText = 'padding:7px 14px; border-radius:999px; font-size:12.5px; font-weight:600; cursor:pointer; border:1px solid ' + (ativo ? 'var(--gold)' : 'var(--card-border)') + '; background:' + (ativo ? 'var(--gold)' : 'transparent') + '; color:' + (ativo ? '#fff' : 'var(--text)') + ';';
      b.addEventListener('click', () => { filtroStatus = val; pintarChips(); renderLista(); });
      chips.appendChild(b);
    });
  }

  function marcar(p, novo) {
    p.status = (stStatus(p) === novo) ? 'aberta' : novo;   // clicar de novo volta pra "em aberto"
    salvarPropostaItem(p);
    pintarChips(); renderLista();
  }
  function botaoStatus(simbolo, ativo, corAtiva, titulo, onClick) {
    const b = el('button', null, simbolo); b.type = 'button'; b.title = titulo; b.setAttribute('aria-label', titulo);
    b.style.cssText = 'width:30px; height:30px; padding:0; line-height:28px; text-align:center; border-radius:8px; cursor:pointer; font-size:15px; font-weight:700; flex:none; border:1px solid ' + (ativo ? corAtiva : 'var(--card-border)') + '; background:' + (ativo ? corAtiva : 'transparent') + '; color:' + (ativo ? '#fff' : 'var(--muted)') + ';';
    b.addEventListener('click', (e) => { e.stopPropagation(); onClick(); });
    return b;
  }

  function renderLista() {
    clear(listBox);
    let lista = state.propostas.filter(p => stStatus(p) === filtroStatus);
    lista.sort((a, b) => String(b.salvoEm || '').localeCompare(String(a.salvoEm || '')));
    if (!lista.length) {
      listBox.appendChild(el('p', 'empty', state.propostas.length ? 'Nenhuma proposta neste filtro.' : 'Nenhuma proposta salva ainda. Vá ao Simulador, monte uma condição e clique em “Salvar proposta”.'));
      return;
    }
    lista.forEach(p => {
      const row = el('div');
      row.style.cssText = 'display:flex; align-items:center; gap:14px; padding:14px 16px; margin-top:10px; border:1px solid var(--card-border);'
        + ' border-radius:var(--radius-lg); background:#fff; cursor:pointer; transition:box-shadow .15s ease, border-color .15s ease;';
      row.addEventListener('mouseenter', () => { row.style.boxShadow = 'var(--shadow-card)'; row.style.borderColor = 'var(--card-border-strong)'; });
      row.addEventListener('mouseleave', () => { row.style.boxShadow = 'none'; row.style.borderColor = 'var(--card-border)'; });
      row.addEventListener('click', () => verProposta(p, () => { pintarChips(); renderLista(); }));

      const info = el('div'); info.style.flex = '1'; info.style.minWidth = '0';
      const nome = el('div'); nome.style.cssText = 'font-family:var(--serif); font-weight:700; font-size:17px; color:var(--gold-dark);';
      const data = p.salvoEm ? new Date(p.salvoEm).toLocaleDateString('pt-BR') : '';
      nome.textContent = (p.pacienteNome || '(sem nome)') + (data ? '  ·  ' + data : '');
      const sub = el('div', 'sub'); sub.style.margin = '2px 0 0';
      sub.textContent = (p.tipo ? p.tipo + ': ' : '') + (p.itemNome || '—');
      info.appendChild(nome); info.appendChild(sub);

      const valor = el('div'); valor.style.cssText = 'font-family:var(--serif); font-weight:700; font-size:19px; color:var(--ink); white-space:nowrap;';
      valor.textContent = money(p.valor);

      const acoes = el('div'); acoes.style.cssText = 'display:flex; gap:6px; flex:none;';
      acoes.appendChild(botaoStatus('✓', stStatus(p) === 'ganha', 'var(--green)', 'Marcar como ganha', () => marcar(p, 'ganha')));
      acoes.appendChild(botaoStatus('✕', stStatus(p) === 'perdida', 'var(--red)', 'Marcar como perdida', () => marcar(p, 'perdida')));

      row.appendChild(info); row.appendChild(valor); row.appendChild(acoes);
      listBox.appendChild(row);
    });
  }

  pintarChips();
  renderLista();
}

// ── Área: Início — lista de serviços precificados ──────────────
function renderInicio(root) {
  const card = el('div', 'card');
  const header = el('div');
  header.style.display = 'flex';
  header.style.justifyContent = 'space-between';
  header.style.alignItems = 'center';
  header.style.gap = '12px';
  const titleWrap = el('div');
  titleWrap.appendChild(el('h2', null, 'Serviços precificados'));
  titleWrap.appendChild(el('p', 'sub', 'Protocolos já precificados e salvos.'));
  header.appendChild(titleWrap);
  const addBtn = el('button', 'btn btn-primary', '＋ Precificar');
  addBtn.addEventListener('click', () => renderPrecificarFluxo());
  header.appendChild(addBtn);
  card.appendChild(header);

  const listBox = el('div');
  listBox.style.marginTop = '14px';
  card.appendChild(listBox);
  root.appendChild(card);

  renderLista();

  function renderLista() {
    clear(listBox);
    if (!state.precificacoes.length) {
      listBox.appendChild(el('p', 'empty', 'Nenhum serviço precificado ainda. Clique em ＋ Precificar.'));
      return;
    }
    renderCrudList(listBox, {
      items: state.precificacoes,
      emptyMsg: 'Nenhum serviço precificado ainda. Clique em ＋ Precificar.',
      columns: [
        { label: 'Item', get: x => x.refNome || x.protocoloNome || '—' },
        { label: 'Tipo', get: x => ({ programa:'Programa', consulta:'Consulta', suplemento:'Suplemento' }[x.tipo] || 'Protocolo') },
        { label: 'Preço', get: x => money(x.resultado.preco) },
        { label: 'Margem', get: x => pct(x.resultado.margem * 100) },
        { label: 'Markup', get: x => (x.resultado.markup != null ? x.resultado.markup.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '×' : '—') },
        { label: 'Data', get: x => x.salvoEm ? new Date(x.salvoEm).toLocaleDateString('pt-BR') : '—' },
      ],
      onRemove: x => { state.precificacoes = state.precificacoes.filter(y => y.id !== x.id); _deleteRow(TAB_PROPOSTAS, x.id); renderLista(); },
    });
  }

  function renderPrecificarFluxo() {
    clear(root);
    const voltarBar = el('div');
    voltarBar.style.marginBottom = '14px';
    const voltarBtn = el('button', 'btn btn-ghost', '◀ Voltar');
    voltarBtn.addEventListener('click', () => { clear(root); renderInicio(root); });
    voltarBar.appendChild(voltarBtn);
    root.appendChild(voltarBar);
    renderPrecificacao(root, () => { clear(root); renderInicio(root); });
  }
}

// ── Área: Configurações — sub-nav com as abas de cadastro (uma linha só) ────
// Vendas → Produtos: como um produto/suplemento avulso é precificado. Por enquanto
// é uma tela didática (explica de onde vem cada fator); regras próprias de markup
// de produto entram aqui quando forem definidas.
function renderRegrasVendaProduto(root) {
  const card = el('div', 'card');
  card.appendChild(el('h2', null, 'Venda de produto'));
  card.appendChild(el('p', 'sub', 'Como um produto ou suplemento avulso é precificado quando vendido ao paciente. Cada fator é configurado no bloco indicado.'));
  const passos = [
    ['1. Custo do produto', 'Vem do catálogo em Produtos e Insumos (custo por unidade). É a base do preço.'],
    ['2. Markup e percentuais', 'Aplica o markup, impostos e taxas definidos em Custos → Variáveis.'],
    ['3. Comissão de Suplementos', 'Se houver regra da categoria "Suplementos" em Custos → Pessoas, ela entra sobre o valor de venda.'],
  ];
  passos.forEach(([t, d]) => {
    const row = el('div'); row.style.cssText = 'padding:12px 0; border-top:1px solid var(--card-border);';
    row.appendChild(el('div', 'field-label', t));
    const p = el('p', 'sub'); p.style.margin = '3px 0 0'; p.textContent = d; row.appendChild(p);
    card.appendChild(row);
  });
  const nota = el('p', 'sub'); nota.style.marginTop = '14px';
  nota.textContent = 'Para precificar um produto avulso, vá em Início → “O que precificar” → Suplemento.';
  card.appendChild(nota);
  root.appendChild(card);
}

const CAPACIDADE_SPECS = [
  { key:'salas', label:'Salas/consultórios produtivos', type:'number', placeholder:'1' },
  { key:'diasMes', label:'Dias de funcionamento/mês', type:'number', placeholder:'22' },
  { key:'horasDia', label:'Horas de funcionamento/dia', type:'number', placeholder:'8' },
  { key:'ocupacao', label:'Taxa de ocupação', type:'percent', placeholder:'100' },
];

function renderCustosFixos(root) {
  const cf = state.custosFixos;

  const card1 = el('div', 'card');
  card1.appendChild(el('h2', null, 'Estrutura'));
  card1.appendChild(el('p', 'sub', 'Custos mensais para manter a clínica funcionando, com ou sem atendimento.'));
  const listaBox = el('div');
  card1.appendChild(listaBox);
  const addBtn = el('button', 'btn btn-ghost', '＋ Adicionar custo fixo');
  addBtn.style.marginTop = '10px';
  addBtn.addEventListener('click', () => {
    const novo = { id: Store.uid(), nome: '', valor: '' };
    cf.estrutura.push(novo);
    salvarEstruturaItem(novo, cf);
    renderListaEstrutura();
    atualizarResumo();
  });
  card1.appendChild(addBtn);
  root.appendChild(card1);

  function renderListaEstrutura() {
    clear(listaBox);
    if (!cf.estrutura.length) {
      listaBox.appendChild(el('p', 'empty', 'Nenhum custo fixo cadastrado.'));
      return;
    }
    cf.estrutura.forEach(item => {
      const row = el('div', 'grid-3');
      row.style.marginBottom = '8px';
      row.style.alignItems = 'center';

      const nomeInput = el('input', 'input');
      nomeInput.type = 'text';
      nomeInput.placeholder = 'Nome do custo fixo';
      nomeInput.value = item.nome != null ? item.nome : '';
      nomeInput.addEventListener('input', () => {
        item.nome = nomeInput.value;
        salvarDebounced(item.id, () => salvarEstruturaItem(item, cf));
      });

      const wrap = el('div', 'input-wrap');
      const valorInput = el('input', 'input has-left');
      valorInput.type = 'number';
      valorInput.min = '0';
      valorInput.step = 'any';
      valorInput.inputMode = 'decimal';
      valorInput.value = item.valor != null ? item.valor : '';
      wrap.appendChild(el('span', 'affix left', 'R$'));
      wrap.appendChild(valorInput);
      valorInput.addEventListener('input', () => {
        item.valor = valorInput.value;
        salvarDebounced(item.id, () => salvarEstruturaItem(item, cf));
        atualizarResumo();
      });

      const rmWrap = el('div');
      rmWrap.style.display = 'flex';
      rmWrap.style.gap = '6px';
      const rm = el('button', 'btn btn-danger', '×');
      rm.addEventListener('click', () => {
        cf.estrutura = cf.estrutura.filter(x => x.id !== item.id);
        _deleteRow(TAB_ESTRUTURA, item.id);
        renderListaEstrutura();
        atualizarResumo();
      });
      rmWrap.appendChild(rm);

      row.appendChild(nomeInput);
      row.appendChild(wrap);
      row.appendChild(rmWrap);
      listaBox.appendChild(row);
    });
  }
  renderListaEstrutura();

  const card2 = el('div', 'card');
  card2.appendChild(el('h2', null, 'Capacidade da clínica'));
  card2.appendChild(el('p', 'sub', 'Permite calcular o custo por minuto da estrutura.'));
  renderForm(card2, CAPACIDADE_SPECS, cf.capacidade, () => { salvarDebounced('capacidade', salvarCapacidade); atualizarResumo(); }, 'grid-2');

  const resumo = el('div', 'result');
  resumo.id = 'cf-resumo';
  card2.appendChild(resumo);
  // card2 (Capacidade) e anexado mais abaixo, depois dos cadastros (Pessoas, Ativos).

  const cardP = el('div', 'card');
  cardP.appendChild(el('h2', null, 'Pessoas'));
  cardP.appendChild(el('p', 'sub', 'Pessoas indiretas: sustentam a clínica inteira (limpeza, adm, recepção, coordenação). Não entram em nenhum serviço; são rateadas pela capacidade produtiva abaixo.'));
  const pBox = el('div'); cardP.appendChild(pBox);
  const salvarIndiretos = () => { gravarConfig('pessoas_indiretas', state.pessoasIndiretas || [], false).catch(e => { console.error(e); toast('Não consegui salvar as pessoas.', 'error'); }); };
  const folhaMes = p => Calc.num(p.custoMensal) > 0 ? Calc.num(p.custoMensal) : (Calc.num(p.salario) + Calc.encargosDoProfissional(p, state) + Calc.num(p.beneficios));
  // Fonte unica das somas dos grupos indiretos (usada pelos subtotais e resumos), para
  // nunca divergirem entre si nem do motor.
  const totaisIndiretos = () => ({
    pessoas: (state.pessoasIndiretas || []).reduce((a, p) => a + folhaMes(p), 0),
    ativos: (state.ativos || []).reduce((a, at) => a + Calc.custoMensalAtivo(at), 0),
    servicos: (state.servicosDespesas || []).reduce((a, sd) => a + Calc.num(sd.valor), 0),
  });
  const pTotBox = el('div', 'result'); pTotBox.style.marginTop = '10px';
  function pintarTotalPessoas() {
    clear(pTotBox);
    if (!(state.pessoasIndiretas || []).length) return;
    const total = totaisIndiretos().pessoas;
    const r = el('div', 'result-row'); r.appendChild(el('span', 'k', 'Total')); r.appendChild(el('span', 'v', money(total))); pTotBox.appendChild(r);
  }
  function renderPessoasInd() {
    clear(pBox);
    if (!(state.pessoasIndiretas || []).length) { pBox.appendChild(el('p', 'empty', 'Nenhuma pessoa indireta cadastrada.')); pintarTotalPessoas(); return; }
    state.pessoasIndiretas.forEach(item => {
      const row = el('div', 'card'); row.style.cssText = 'padding:12px; margin-bottom:8px; position:relative;';
      const g = el('div', 'grid-2');
      const campo = (label, key, prefixo) => {
        const f = el('div', 'field'); f.style.margin = '0'; f.appendChild(el('label', 'field-label', label));
        if (prefixo) {
          const wrap = el('div', 'input-wrap'); const inp = el('input', 'input has-left'); inp.type = 'number'; inp.min = '0'; inp.step = 'any';
          inp.value = item[key] != null ? item[key] : ''; wrap.appendChild(el('span', 'affix left', prefixo)); wrap.appendChild(inp);
          inp.addEventListener('input', () => { item[key] = inp.value; salvarDebounced('ind-' + item.id + '-' + key, salvarIndiretos); atualizarResumoInd(); });
          f.appendChild(wrap);
        } else {
          const inp = el('input', 'input'); inp.type = 'text'; inp.value = item[key] != null ? item[key] : '';
          inp.addEventListener('input', () => { item[key] = inp.value; salvarDebounced('ind-' + item.id + '-' + key, salvarIndiretos); });
          f.appendChild(inp);
        }
        return f;
      };
      // Encargos: perfil reutilizável (salário × total%) ou valor manual (R$).
      const campoEncargosInd = (it) => {
        const f = el('div', 'field'); f.style.margin = '0'; f.appendChild(el('label', 'field-label', 'Encargos'));
        const raw = String(it.encargos == null ? '' : it.encargos);
        const ehPerfil = /^perfil:/.test(raw);
        const sel = el('select', 'input');
        (state.perfisEncargos || []).forEach(p => { const o = el('option', null, p.nome + ' (' + Calc.totalPercPerfilEncargos(p).toLocaleString('pt-BR', { maximumFractionDigits: 2 }) + '%)'); o.value = 'perfil:' + p.id; if (o.value === raw) o.selected = true; sel.appendChild(o); });
        const oMan = el('option', null, 'Informar manualmente (R$)'); oMan.value = '__manual__'; if (!ehPerfil) oMan.selected = true; sel.appendChild(oMan);
        sel.addEventListener('change', () => { it.encargos = sel.value === '__manual__' ? '' : sel.value; salvarDebounced('ind-' + it.id + '-encargos', salvarIndiretos); renderPessoasInd(); atualizarResumoInd(); });
        f.appendChild(sel);
        if (ehPerfil) {
          const info = el('p', 'sub'); info.style.margin = '4px 0 0'; info.textContent = 'Encargos: ' + money(Calc.encargosDoProfissional(it, state)) + ' (salário × total do perfil)';
          f.appendChild(info);
        } else {
          const wrap = el('div', 'input-wrap'); wrap.style.marginTop = '4px'; const inp = el('input', 'input has-left'); inp.type = 'number'; inp.min = '0'; inp.step = 'any'; inp.value = raw;
          wrap.appendChild(el('span', 'affix left', 'R$')); wrap.appendChild(inp);
          inp.addEventListener('input', () => { it.encargos = inp.value; salvarDebounced('ind-' + it.id + '-encargos', salvarIndiretos); atualizarResumoInd(); });
          f.appendChild(wrap);
        }
        return f;
      };
      g.appendChild(campo('Nome', 'nome'));
      g.appendChild(campo('Cargo', 'cargo'));
      // Tipo de contratação: Prestador de serviço não tem encargos nem benefícios.
      const fTipo = el('div', 'field'); fTipo.style.margin = '0'; fTipo.appendChild(el('label', 'field-label', 'Tipo de contratação'));
      const selTipo = el('select', 'input');
      const optVazio = el('option', null, '(selecione)'); optVazio.value = ''; selTipo.appendChild(optVazio);
      TIPOS_CONTRATACAO.forEach(t => { const o = el('option', null, t); o.value = t; if ((item.tipoContratacao || '') === t) o.selected = true; selTipo.appendChild(o); });
      selTipo.addEventListener('change', () => {
        item.tipoContratacao = selTipo.value;
        if (item.tipoContratacao === 'Prestador de serviço') { item.encargos = ''; item.beneficios = ''; }
        salvarDebounced('ind-' + item.id + '-tipo', salvarIndiretos); renderPessoasInd(); atualizarResumoInd();
      });
      fTipo.appendChild(selTipo);
      g.appendChild(fTipo);
      g.appendChild(campo('Salário', 'salario', 'R$'));
      if (item.tipoContratacao !== 'Prestador de serviço') {
        g.appendChild(campoEncargosInd(item));
        g.appendChild(campo('Benefícios', 'beneficios', 'R$'));
      }
      row.appendChild(g);
      const rmHead = el('div'); rmHead.style.cssText = 'display:flex; justify-content:flex-end; margin-bottom:2px;';
      const rm = el('button', 'btn btn-danger', '×'); rm.style.cssText = 'padding:4px 12px;';
      rm.addEventListener('click', () => { state.pessoasIndiretas = state.pessoasIndiretas.filter(x => x.id !== item.id); salvarIndiretos(); renderPessoasInd(); atualizarResumoInd(); });
      rmHead.appendChild(rm); row.insertBefore(rmHead, row.firstChild);
      pBox.appendChild(row);
    });
    pintarTotalPessoas();
  }
  renderPessoasInd();
  const addP = el('button', 'btn btn-ghost', '＋ Adicionar pessoa'); addP.style.marginTop = '10px';
  addP.addEventListener('click', () => { state.pessoasIndiretas = state.pessoasIndiretas || []; state.pessoasIndiretas.push({ id: Store.uid(), nome: '', cargo: '', tipoContratacao: '', salario: '', encargos: '', beneficios: '' }); salvarIndiretos(); renderPessoasInd(); atualizarResumoInd(); });
  cardP.appendChild(addP);
  cardP.appendChild(pTotBox);
  root.appendChild(cardP);

  const cardA = el('div', 'card');
  cardA.appendChild(el('h2', null, 'Ativos'));
  const subAtivos = el('p', 'sub');
  subAtivos.appendChild(document.createTextNode('Bens duráveis como carro, máquinas, equipamentos, mobiliário.'));
  subAtivos.appendChild(el('br'));
  subAtivos.appendChild(document.createTextNode('O custo mensal e a depreciação entram no mesmo rateio das pessoas (capacidade produtiva).'));
  cardA.appendChild(subAtivos);
  const aBox = el('div'); cardA.appendChild(aBox);
  const salvarAtivos = () => { gravarConfig('ativos', state.ativos || [], false).catch(e => { console.error(e); toast('Não consegui salvar os ativos.', 'error'); }); };
  function renderAtivos() {
    clear(aBox);
    if (!(state.ativos || []).length) { aBox.appendChild(el('p', 'empty', 'Nenhum ativo cadastrado.')); return; }
    state.ativos.forEach(item => {
      // Migra valores de versoes anteriores (campos Manutencao/Seguro/Licencas dedicados
      // ou a lista unica "Outros recorrentes") para a lista visivel "Custos fixos do
      // ativo", para nada ficar somado de forma invisivel.
      (function migrarLegado() {
        const legado = [];
        const add = (nome, v) => { if (Calc.num(v) > 0) legado.push({ nome, valor: v }); };
        add('Manutenção', item.manutencaoMensal);
        add('Seguro', item.seguroMensal);
        add('Licenças/contratos', item.licencasMensal);
        add('Outros', item.outrosRecorrentes);
        (item.outrosItens || []).forEach(it => { if (Calc.num(it.valor) > 0) legado.push({ nome: it.nome || 'Outros', valor: it.valor }); });
        if (legado.length) {
          item.custosFixosItens = (item.custosFixosItens || []).concat(legado);
          delete item.manutencaoMensal; delete item.seguroMensal; delete item.licencasMensal; delete item.outrosRecorrentes; delete item.outrosItens;
          salvarAtivos();
        }
      })();
      const row = el('div', 'card'); row.style.cssText = 'padding:12px; margin-bottom:8px; position:relative;';
      const custoLabel = el('div', 'result'); custoLabel.style.marginTop = '8px';
      function pintarCusto() {
        clear(custoLabel);
        const total = Calc.custoMensalAtivo(item);
        const uso = (item.custosUsoItens || []).reduce((s, it) => s + Calc.num(it.valor), 0);
        const fixo = total - uso;   // fixo = depreciação + custos fixos (+ legados); uso = custos de uso
        custoLabel.appendChild(el('div', 'field-label', 'Custo mensal do ativo'));
        const lin = (k, v, cls) => { const r = el('div', 'result-row' + (cls ? ' ' + cls : '')); r.appendChild(el('span', 'k', k)); r.appendChild(el('span', 'v', v)); custoLabel.appendChild(r); };
        lin('Custo fixo', money(fixo), 'sub');
        lin('Custo de uso', money(uso), 'sub');
        lin('Total', money(total));
      }
      const campoA = (label, key, prefixo, tipoNum) => {
        const f = el('div', 'field'); f.style.margin = '0'; f.appendChild(el('label', 'field-label', label));
        if (prefixo) {
          const wrap = el('div', 'input-wrap'); const inp = el('input', 'input has-left'); inp.type = 'number'; inp.min = '0'; inp.step = 'any';
          inp.value = item[key] != null ? item[key] : ''; wrap.appendChild(el('span', 'affix left', prefixo)); wrap.appendChild(inp);
          inp.addEventListener('input', () => { item[key] = inp.value; salvarDebounced('ativo-' + item.id + '-' + key, salvarAtivos); pintarCusto(); atualizarResumoInd(); });
          f.appendChild(wrap);
        } else {
          const inp = el('input', 'input'); inp.type = tipoNum ? 'number' : 'text'; if (tipoNum) { inp.min = '0'; inp.step = 'any'; }
          inp.value = item[key] != null ? item[key] : '';
          inp.addEventListener('input', () => { item[key] = inp.value; salvarDebounced('ativo-' + item.id + '-' + key, salvarAtivos); pintarCusto(); atualizarResumoInd(); });
          f.appendChild(inp);
        }
        return f;
      };
      const g = el('div', 'grid-2');
      g.appendChild(campoA('Nome do ativo', 'nome'));
      g.appendChild(campoA('Vida útil (meses)', 'vidaUtilMeses', null, true));
      g.appendChild(campoA('Valor de aquisição', 'valorAquisicao', 'R$'));
      g.appendChild(campoA('Valor residual (fim da vida útil)', 'valorResidual', 'R$'));
      row.appendChild(g);
      // Custos recorrentes nomeados, separados em dois grupos (mesmo bloco do ativo):
      // "Custos fixos do ativo" (seguro, IPVA...) e "Custos de uso" (gasolina, pedagio...).
      function blocoRecorrente(titulo, chaveArr, placeholder, rotuloAdd) {
        item[chaveArr] = item[chaveArr] || [];
        const box = el('div'); box.style.marginTop = '10px';
        box.appendChild(el('label', 'field-label', titulo));
        const lista = el('div'); box.appendChild(lista);
        function pintarLista() {
          clear(lista);
          item[chaveArr].forEach((it, idx) => {
            const lin = el('div'); lin.style.cssText = 'display:flex; gap:8px; align-items:center; margin:4px 0;';
            const nomeInp = el('input', 'input'); nomeInp.type = 'text'; nomeInp.placeholder = placeholder; nomeInp.value = it.nome != null ? it.nome : ''; nomeInp.style.flex = '1';
            nomeInp.addEventListener('input', () => { it.nome = nomeInp.value; salvarDebounced('ativo-' + item.id + '-' + chaveArr + 'n-' + idx, salvarAtivos); });
            const wrap = el('div', 'input-wrap'); wrap.style.cssText = 'max-width:140px; flex:none;';
            const valInp = el('input', 'input has-left'); valInp.type = 'number'; valInp.min = '0'; valInp.step = 'any'; valInp.value = it.valor != null ? it.valor : '';
            wrap.appendChild(el('span', 'affix left', 'R$')); wrap.appendChild(valInp);
            valInp.addEventListener('input', () => { it.valor = valInp.value; salvarDebounced('ativo-' + item.id + '-' + chaveArr + 'v-' + idx, salvarAtivos); pintarCusto(); atualizarResumoInd(); });
            const rmR = el('button', null, '×'); rmR.type = 'button'; rmR.title = 'Remover'; rmR.style.cssText = 'width:32px; height:32px; border:1px solid var(--card-border); background:transparent; border-radius:8px; cursor:pointer; color:var(--muted); flex:none;';
            rmR.addEventListener('click', () => { item[chaveArr].splice(idx, 1); salvarAtivos(); pintarLista(); pintarCusto(); atualizarResumoInd(); });
            lin.appendChild(nomeInp); lin.appendChild(wrap); lin.appendChild(rmR);
            lista.appendChild(lin);
          });
        }
        pintarLista();
        const add = el('button', 'btn btn-ghost', rotuloAdd || '＋ Adicionar custo'); add.style.marginTop = '6px';
        add.addEventListener('click', () => { item[chaveArr].push({ nome: '', valor: '' }); salvarAtivos(); pintarLista(); });
        box.appendChild(add);
        row.appendChild(box);
      }
      blocoRecorrente('Custos fixos do ativo', 'custosFixosItens', 'Nome (ex.: Seguro, IPVA, licença)', '＋ Adicionar custo fixo');
      blocoRecorrente('Custos de uso', 'custosUsoItens', 'Nome (ex.: Gasolina, pedágio, estacionamento)', '＋ Adicionar custo de uso');
      pintarCusto(); row.appendChild(custoLabel);
      const rmHead = el('div'); rmHead.style.cssText = 'display:flex; justify-content:flex-end; margin-bottom:2px;';
      const rm = el('button', 'btn btn-danger', '×'); rm.style.cssText = 'padding:4px 12px;';
      rm.addEventListener('click', () => { state.ativos = state.ativos.filter(x => x.id !== item.id); salvarAtivos(); renderAtivos(); atualizarResumoInd(); });
      rmHead.appendChild(rm); row.insertBefore(rmHead, row.firstChild);
      aBox.appendChild(row);
    });
  }
  renderAtivos();
  const addA = el('button', 'btn btn-ghost', '＋ Adicionar ativo'); addA.style.marginTop = '10px';
  addA.addEventListener('click', () => { state.ativos = state.ativos || []; state.ativos.push({ id: Store.uid(), nome: '', valorAquisicao: '', valorResidual: '', vidaUtilMeses: '', custosFixosItens: [], custosUsoItens: [] }); salvarAtivos(); renderAtivos(); atualizarResumoInd(); });
  cardA.appendChild(addA);
  root.appendChild(cardA);

  const cardSD = el('div', 'card');
  cardSD.appendChild(el('h2', null, 'Serviços e Despesas'));
  cardSD.appendChild(el('p', 'sub', 'Custos mensais que sustentam a operação (cursos, marketing, consultorias...). Rateados pela capacidade produtiva, junto com pessoas e ativos.'));
  const sdBox = el('div'); cardSD.appendChild(sdBox);
  const salvarSD = () => { gravarConfig('servicos_despesas', state.servicosDespesas || [], false).catch(e => { console.error(e); toast('Não consegui salvar serviços e despesas.', 'error'); }); };
  const sdTotBox = el('div', 'result'); sdTotBox.style.marginTop = '10px';
  function pintarTotalSD() {
    clear(sdTotBox);
    if (!(state.servicosDespesas || []).length) return;
    const total = totaisIndiretos().servicos;
    const r = el('div', 'result-row'); r.appendChild(el('span', 'k', 'Total')); r.appendChild(el('span', 'v', money(total))); sdTotBox.appendChild(r);
  }
  function renderSD() {
    clear(sdBox);
    if (!(state.servicosDespesas || []).length) { sdBox.appendChild(el('p', 'empty', 'Nenhum serviço ou despesa cadastrado.')); pintarTotalSD(); return; }
    state.servicosDespesas.forEach(item => {
      const row = el('div', 'grid-3'); row.style.marginBottom = '8px'; row.style.alignItems = 'center';
      const nomeInput = el('input', 'input'); nomeInput.type = 'text'; nomeInput.placeholder = 'Nome (ex.: Marketing, Curso, Consultoria)'; nomeInput.value = item.nome != null ? item.nome : '';
      nomeInput.addEventListener('input', () => { item.nome = nomeInput.value; salvarDebounced('sd-' + item.id, salvarSD); });
      const wrap = el('div', 'input-wrap');
      const valorInput = el('input', 'input has-left'); valorInput.type = 'number'; valorInput.min = '0'; valorInput.step = 'any'; valorInput.inputMode = 'decimal';
      valorInput.value = item.valor != null ? item.valor : '';
      wrap.appendChild(el('span', 'affix left', 'R$')); wrap.appendChild(valorInput);
      valorInput.addEventListener('input', () => { item.valor = valorInput.value; salvarDebounced('sd-' + item.id, salvarSD); atualizarResumoInd(); });
      const rmWrap = el('div'); rmWrap.style.display = 'flex'; rmWrap.style.gap = '6px';
      const rm = el('button', 'btn btn-danger', '×');
      rm.addEventListener('click', () => { state.servicosDespesas = state.servicosDespesas.filter(x => x.id !== item.id); salvarSD(); renderSD(); atualizarResumoInd(); });
      rmWrap.appendChild(rm);
      row.appendChild(nomeInput); row.appendChild(wrap); row.appendChild(rmWrap);
      sdBox.appendChild(row);
    });
    pintarTotalSD();
  }
  renderSD();
  const addSD = el('button', 'btn btn-ghost', '＋ Adicionar'); addSD.style.marginTop = '10px';
  addSD.addEventListener('click', () => { state.servicosDespesas = state.servicosDespesas || []; state.servicosDespesas.push({ id: Store.uid(), nome: '', valor: '' }); salvarSD(); renderSD(); atualizarResumoInd(); });
  cardSD.appendChild(addSD);
  cardSD.appendChild(sdTotBox);
  root.appendChild(cardSD);

  root.appendChild(card2);   // Capacidade da clinica: bloco de calculo, depois dos cadastros

  const cardHF = el('div', 'card');
  cardHF.appendChild(el('h2', null, 'Capacidade produtiva'));
  cardHF.appendChild(el('p', 'sub', 'Capacidade produtiva prevista da clínica (dias produtivos × horas por dia). É a régua que divide os custos indiretos de pessoas, ativos e serviços.'));
  const gHF = el('div', 'grid-2');
  const campoHF = (label, key, chave) => {
    const f = el('div', 'field'); f.style.margin = '0'; f.appendChild(el('label', 'field-label', label));
    const inp = el('input', 'input'); inp.type = 'number'; inp.min = '0'; inp.step = 'any';
    inp.value = state[key] != null ? state[key] : '';
    inp.addEventListener('input', () => { state[key] = inp.value; salvarDebounced(chave, () => gravarConfig(chave, state[key], false).catch(e => { console.error(e); toast('Não consegui salvar.', 'error'); })); atualizarResumoInd(); });
    f.appendChild(inp); return f;
  };
  gHF.appendChild(campoHF('Dias produtivos / mês', 'diasProdutivos', 'dias_produtivos'));
  gHF.appendChild(campoHF('Horas produtivas / dia', 'horasProdutivasDia', 'horas_produtivas_dia'));
  cardHF.appendChild(gHF);
  const resumoInd = el('div', 'result'); resumoInd.id = 'ci-resumo'; cardHF.appendChild(resumoInd);
  root.appendChild(cardHF);

  function atualizarResumoInd() {
    const box = document.getElementById('ci-resumo'); if (!box) return; clear(box);
    const t = totaisIndiretos();
    const totalPessoas = t.pessoas, totalAtivos = t.ativos, totalSD = t.servicos;
    const cmin = Calc.custoIndiretoPorMinuto(state);
    const linha = (k, v, cls) => { const r = el('div', 'result-row' + (cls ? ' ' + cls : '')); r.appendChild(el('span', 'k', k)); r.appendChild(el('span', 'v', v)); box.appendChild(r); };
    linha('Pessoas', money(totalPessoas), 'sub');
    linha('Ativos', money(totalAtivos), 'sub');
    linha('Serviços e Despesas', money(totalSD), 'sub');
    linha('Custo indireto por hora', cmin > 0 ? money(cmin * 60) : '-');
    linha('Custo indireto por minuto', cmin > 0 ? money(cmin) : '-');
    if (cmin <= 0 && (totalPessoas + totalAtivos + totalSD) > 0) {
      box.appendChild(el('p', 'sub', 'Atenção: preencha Dias produtivos e Horas produtivas/dia. Sem isso, o custo indireto NÃO entra no preço.'));
    }
    atualizarResumoTotal();
  }
  atualizarResumoInd();

  // Bloco final: consolida TODO o custo indireto (estrutura + pessoas + ativos).
  const cardTot = el('div', 'card');
  cardTot.appendChild(el('h2', null, 'Custo indireto total'));
  const subTot = el('p', 'sub');
  subTot.appendChild(document.createTextNode('Soma de tudo que é indireto: a estrutura (rateada pela capacidade da clínica) e as pessoas, ativos e serviços (rateados pela capacidade produtiva).'));
  subTot.appendChild(el('br'));
  subTot.appendChild(document.createTextNode('É o custo por minuto que cada serviço absorve pelo tempo que ocupa.'));
  cardTot.appendChild(subTot);
  const totBox = el('div', 'result'); totBox.id = 'ci-total'; cardTot.appendChild(totBox);
  root.appendChild(cardTot);
  function atualizarResumoTotal() {
    const box = document.getElementById('ci-total'); if (!box) return; clear(box);
    const estruturaMes = Calc.somaCustosFixos(cf.estrutura);
    const estruturaMin = Calc.custoMinutoEstrutura(cf);
    const t = totaisIndiretos();
    const totalPessoas = t.pessoas, totalAtivos = t.ativos, totalSD = t.servicos;
    const indiretosMin = Calc.custoIndiretoPorMinuto(state);
    const totalMes = estruturaMes + totalPessoas + totalAtivos + totalSD;
    const totalMin = estruturaMin + indiretosMin;
    const linha = (k, v, cls) => { const r = el('div', 'result-row' + (cls ? ' ' + cls : '')); r.appendChild(el('span', 'k', k)); r.appendChild(el('span', 'v', v)); box.appendChild(r); };
    linha('Estrutura', money(estruturaMes), 'sub');
    linha('Pessoas', money(totalPessoas), 'sub');
    linha('Ativos', money(totalAtivos), 'sub');
    linha('Serviços', money(totalSD), 'sub');
    linha('Custo indireto total', money(totalMes));
    linha('Custo indireto total por hora', totalMin > 0 ? money(totalMin * 60) : '-');
    linha('Custo indireto total por minuto', totalMin > 0 ? money(totalMin) : '-');
  }
  atualizarResumoTotal();

  atualizarResumo();

  function atualizarResumo() {
    const box = document.getElementById('cf-resumo');
    if (!box) return;
    clear(box);
    const total = Calc.somaCustosFixos(cf.estrutura);
    const cm = Calc.custoMinutoEstrutura(cf);
    const rowTotal = el('div', 'result-row');
    rowTotal.appendChild(el('span', 'k', 'Total de custos fixos / mês'));
    rowTotal.appendChild(el('span', 'v', money(total)));
    box.appendChild(rowTotal);
    const rowHora = el('div', 'result-row');
    rowHora.appendChild(el('span', 'k', 'Custo da estrutura por hora'));
    rowHora.appendChild(el('span', 'v', cm > 0 ? money(cm * 60) : '-'));
    box.appendChild(rowHora);
    const rowMin = el('div', 'result-row');
    rowMin.appendChild(el('span', 'k', 'Custo da estrutura por minuto'));
    rowMin.appendChild(el('span', 'v', cm > 0 ? money(cm) : '-'));
    box.appendChild(rowMin);
    if (cm <= 0) box.appendChild(el('p', 'sub', 'Preencha salas, dias e horas para calcular o custo por minuto.'));
    atualizarResumoTotal();
  }
}

const TIPOS_CONTRATACAO = ['Prestador de serviço','CLT','Pró-labore','Produção'];
const AREAS_LISTA = ['Consulta', 'Cirurgia', 'Procedimento', 'Protocolo', 'Acompanhamento', 'Farmácia', 'Produtos'];

function renderProfissionais(root) {
  const card = el('div', 'card');
  cardHeaderAcao(card, 'Profissionais', 'O sistema calcula o custo por minuto de cada profissional.', '+ Novo profissional', () => abrirEditor(null));

  const listBox = el('div');
  card.appendChild(listBox);

  const editorBox = montarEditorModal('prof-editor');   // editor abre em pop-up
  root.appendChild(card);

  const cardOp = el('div', 'card');
  cardOp.appendChild(el('h2', null, 'Custo fixo operacional total'));
  cardOp.appendChild(el('p', 'sub', 'Soma da folha (salário + encargos + benefícios) de quem executa serviço, pela hora e pelo minuto trabalhados. Quem é por produção não entra (não tem folha).'));
  const opBox = el('div', 'result'); opBox.id = 'op-resumo'; cardOp.appendChild(opBox);
  root.appendChild(cardOp);

  // ── Perfis de encargos (folha) reutilizáveis ──────────────────────────────
  const cardPE = el('div', 'card');
  cardHeaderAcao(cardPE, 'Perfis de encargos', 'Modelos reutilizáveis de encargos da folha (FGTS, 13º, férias, INSS patronal...). No cadastro de cada profissional CLT você escolhe um perfil. Os percentuais são ponto de partida: confirme com o contador.', '+ Novo perfil', () => { state.perfisEncargos = state.perfisEncargos || []; state.perfisEncargos.push({ id: Store.uid(), nome: 'Novo perfil', itens: [] }); salvarPerfisEncargos(); renderPerfis(); });
  const peBox = el('div'); cardPE.appendChild(peBox);
  root.appendChild(cardPE);
  function renderPerfis() {
    clear(peBox);
    const perfis = state.perfisEncargos || [];
    if (!perfis.length) { peBox.appendChild(el('p', 'empty', 'Nenhum perfil. Clique em "+ Novo perfil".')); return; }
    perfis.forEach(perfil => {
      perfil.itens = perfil.itens || [];
      const wrap = el('div', 'card'); wrap.style.cssText = 'padding:12px 38px 12px 12px; margin-top:10px; position:relative; background:#fff;';
      const fn = el('div', 'field'); fn.appendChild(el('label', 'field-label', 'Nome do perfil'));
      const inN = el('input', 'input'); inN.value = perfil.nome || ''; inN.addEventListener('input', () => { perfil.nome = inN.value; salvarDebounced('perfil-' + perfil.id + '-nome', salvarPerfisEncargos); });
      fn.appendChild(inN); wrap.appendChild(fn);
      const parcBox = el('div'); parcBox.style.marginTop = '6px'; wrap.appendChild(parcBox);
      const totBox = el('div'); totBox.style.cssText = 'display:flex; justify-content:space-between; padding:8px 0 0; margin-top:6px; border-top:1px solid var(--card-border); font-weight:700; font-size:13px;'; wrap.appendChild(totBox);
      function pintarTot() { clear(totBox); const t = Calc.totalPercPerfilEncargos(perfil); totBox.appendChild(el('span', null, 'Total de encargos')); totBox.appendChild(el('span', null, t.toLocaleString('pt-BR', { maximumFractionDigits: 2 }) + '% do salário')); }
      function renderParc() {
        clear(parcBox);
        perfil.itens.forEach((it, idx) => {
          const row = el('div'); row.style.cssText = 'display:flex; gap:8px; align-items:center; margin-top:6px;';
          const inNome = el('input', 'input'); inNome.placeholder = 'Ex.: FGTS'; inNome.value = it.nome || ''; inNome.style.flex = '1';
          inNome.addEventListener('input', () => { it.nome = inNome.value; salvarDebounced('perfil-' + perfil.id + '-pn-' + idx, salvarPerfisEncargos); });
          const wp = el('div', 'input-wrap'); wp.style.maxWidth = '110px';
          const inP = el('input', 'input has-right'); inP.type = 'number'; inP.step = 'any'; inP.value = (it.perc == null ? '' : it.perc); inP.style.textAlign = 'right';
          inP.addEventListener('input', () => { it.perc = inP.value; salvarDebounced('perfil-' + perfil.id + '-pp-' + idx, salvarPerfisEncargos); pintarTot(); });
          wp.appendChild(inP); wp.appendChild(el('span', 'affix right', '%'));
          const rm = el('button', null, '×'); rm.type = 'button'; rm.style.cssText = 'width:26px; height:26px; padding:0; border:none; background:transparent; color:var(--muted); font-size:18px; cursor:pointer;';
          rm.addEventListener('click', () => { perfil.itens.splice(idx, 1); salvarPerfisEncargos(); renderParc(); pintarTot(); });
          row.appendChild(inNome); row.appendChild(wp); row.appendChild(rm); parcBox.appendChild(row);
        });
        const add = el('button', 'btn btn-ghost', '＋ Adicionar parcela'); add.style.marginTop = '8px';
        add.addEventListener('click', () => { perfil.itens.push({ nome: '', perc: '' }); salvarPerfisEncargos(); renderParc(); pintarTot(); });
        parcBox.appendChild(add);
      }
      renderParc(); pintarTot();
      const rmP = el('button', null, '×'); rmP.type = 'button'; rmP.title = 'Remover perfil';
      rmP.style.cssText = 'position:absolute; top:6px; right:6px; width:26px; height:26px; padding:0; border:none; background:transparent; color:var(--muted); font-size:20px; cursor:pointer;';
      rmP.addEventListener('click', async () => { if (!(await confirmar('Remover o perfil "' + (perfil.nome || '') + '"?', { titulo: 'Remover perfil', okLabel: 'Remover', perigo: true }))) return; state.perfisEncargos = state.perfisEncargos.filter(x => x.id !== perfil.id); salvarPerfisEncargos(); renderPerfis(); });
      wrap.appendChild(rmP);
      peBox.appendChild(wrap);
    });
  }
  renderPerfis();

  renderLista();

  function atualizarResumoOp() {
    const box = document.getElementById('op-resumo'); if (!box) return; clear(box);
    const r = Calc.custoOperacionalTotal(state);
    const linha = (k, v) => { const row = el('div', 'result-row'); row.appendChild(el('span', 'k', k)); row.appendChild(el('span', 'v', v)); box.appendChild(row); };
    linha('Custo operacional total', money(r.mes));
    linha('Custo operacional por hora', r.hora > 0 ? money(r.hora) : '-');
    linha('Custo operacional por minuto', r.minuto > 0 ? money(r.minuto) : '-');
  }

  function renderLista() {
    clear(listBox);
    renderCrudList(listBox, {
      items: state.profissionais,
      emptyMsg: 'Nenhum profissional cadastrado.',
      columns: [
        { label:'Nome', get:p => p.nome || '—' },
        { label:'Cargo', get:p => p.cargo || '—' },
        { label:'Contratação', get:p => p.tipoContratacao || '—' },
        { label:'Custo/min', get:p => money(Calc.custoMinutoProfissional(p, state)) },
        { label:'Custo/hora', get:p => money(Calc.custoMinutoProfissional(p, state) * 60) },
        { label:'Comissão', get:p => p.recebeComissao === 'sim' ? 'Sim' : 'Não' },
      ],
      onEdit: p => abrirEditor(p),
      onRemove: p => { state.profissionais = state.profissionais.filter(x => x.id !== p.id); _deleteRow(TAB_PESSOAS, p.id); renderLista(); },
    });
    atualizarResumoOp();
  }

  function abrirEditor(prof) {
    const isNew = !prof;
    const draft = isNew
      ? { id: Store.uid(), nome:'', cargo:'', tipoContratacao:TIPOS_CONTRATACAO[0], salario:'', encargos:'', beneficios:'', horasMes:'', recebeComissao:'nao', regrasComissao:[], regrasProducao:[], recebeGratificacao:'nao', regrasGratificacao:[] }
      : JSON.parse(JSON.stringify(prof));
    draft.recebeComissao = draft.recebeComissao || 'nao';
    draft.regrasComissao = draft.regrasComissao || [];
    draft.regrasProducao = draft.regrasProducao || [];
    draft.recebeGratificacao = draft.recebeGratificacao || 'nao';
    draft.regrasGratificacao = draft.regrasGratificacao || [];
    const box = document.getElementById('prof-editor');
    clear(box);
    const editor = el('div', 'card');
    editor.style.marginTop = '14px';
    editor.appendChild(el('h2', null, isNew ? 'Novo profissional' : 'Editar profissional'));
    renderForm(editor, [
      { key:'nome', label:'Nome', type:'text' },
      { key:'cargo', label:'Cargo', type:'text' },
      { key:'tipoContratacao', label:'Tipo de contratação', type:'select', options: TIPOS_CONTRATACAO.map(t => ({ value:t, label:t })) },
    ], draft, () => renderDinamico(), 'grid-2');
    // Folha (salário/encargos...) só para quem NÃO é por produção. Recriado ao trocar
    // o tipo de contratação.
    const dinamico = el('div'); editor.appendChild(dinamico);

    function renderDinamico() {
      clear(dinamico);
      const ehProducao = draft.tipoContratacao === 'Produção';
      const ehPrestador = draft.tipoContratacao === 'Prestador de serviço';
      if (!ehProducao) {
        // Prestador de serviço não tem encargos (nota fiscal, sem vínculo CLT).
        if (ehPrestador) draft.encargos = '';
        // Encargos: escolhe um perfil (salário × total%) ou informa manualmente.
        const encBox = el('div');
        function renderEncargos() {
          clear(encBox);
          const raw = String(draft.encargos == null ? '' : draft.encargos);
          const ehPerfil = /^perfil:/.test(raw);
          const f = el('div', 'field'); f.appendChild(el('label', 'field-label', 'Encargos'));
          const sel = el('select', 'input');
          (state.perfisEncargos || []).forEach(p => {
            const o = el('option', null, p.nome + ' (' + Calc.totalPercPerfilEncargos(p).toLocaleString('pt-BR', { maximumFractionDigits: 2 }) + '%)');
            o.value = 'perfil:' + p.id; if (o.value === raw) o.selected = true; sel.appendChild(o);
          });
          const oMan = el('option', null, 'Informar manualmente (R$)'); oMan.value = '__manual__'; if (!ehPerfil) oMan.selected = true; sel.appendChild(oMan);
          sel.addEventListener('change', () => { draft.encargos = sel.value === '__manual__' ? '' : sel.value; renderEncargos(); });
          f.appendChild(sel); encBox.appendChild(f);
          if (ehPerfil) {
            const info = el('p', 'sub'); info.style.marginTop = '4px';
            info.textContent = 'Encargos calculados: ' + money(Calc.encargosDoProfissional(draft, state)) + ' (salário × total do perfil). Ajuste os percentuais no card "Perfis de encargos".';
            encBox.appendChild(info);
          } else {
            renderForm(encBox, [{ key: 'encargos', label: 'Encargos (R$)', type: 'money' }], draft, null, 'grid-1');
          }
        }
        const campos = [
          { key:'horasMes', label:'Horas trabalhadas/mês', type:'number', placeholder:'160' },
          { key:'salario', label:'Salário / remuneração fixa', type:'money' },
          { key:'beneficios', label:'Benefícios', type:'money' },
        ];
        renderForm(dinamico, campos, draft, ehPrestador ? null : renderEncargos, 'grid-2');
        if (!ehPrestador) { dinamico.appendChild(encBox); renderEncargos(); }
      } else {
        draft.regrasProducao = draft.regrasProducao || [];
        const secao = el('div'); secao.style.marginTop = '4px';
        secao.appendChild(el('p', 'sub', 'Pago por produção: sem folha. Cadastre aqui como ela ganha por atender (área, forma e valor). Na precificação, ao selecionar a profissional no serviço, você marca qual regra vale.'));
        const hh = el('div', 'field-label', 'Remuneração por produção'); hh.style.marginTop = '8px'; secao.appendChild(hh);
        const lista = el('div'); secao.appendChild(lista);
        function renderRegrasProd() {
          clear(lista);
          if (!draft.regrasProducao.length) { const p0 = el('p', 'sub', 'Nenhuma regra ainda. Clique em Adicionar.'); p0.style.marginTop = '4px'; lista.appendChild(p0); }
          draft.regrasProducao.forEach((regra, idx) => {
            const wrap = el('div', 'card'); wrap.style.cssText = 'padding:12px 38px 12px 12px; margin-top:8px; position:relative; background:#fff;';
            const g = el('div', 'grid-3');
            const fa = el('div', 'field'); fa.appendChild(el('label', 'field-label', 'Área'));
            const sa = el('select', 'input'); [''].concat(AREAS_LISTA).forEach(a => { const o = el('option', null, a || '— selecione —'); o.value = a; if (a === (regra.area || '')) o.selected = true; sa.appendChild(o); });
            sa.addEventListener('change', () => { regra.area = sa.value; });
            fa.appendChild(sa); g.appendChild(fa);
            const ff = el('div', 'field'); ff.appendChild(el('label', 'field-label', 'Forma'));
            const sf = el('select', 'input'); [['percentualVenda', '% da venda'], ['fixo', 'R$ fixo']].forEach(par => { const o = el('option', null, par[1]); o.value = par[0]; if (par[0] === (regra.forma || 'percentualVenda')) o.selected = true; sf.appendChild(o); });
            sf.addEventListener('change', () => { regra.forma = sf.value; renderRegrasProd(); });
            ff.appendChild(sf); g.appendChild(ff);
            const fv = el('div', 'field'); fv.appendChild(el('label', 'field-label', regra.forma === 'fixo' ? 'Valor (R$)' : 'Valor (%)'));
            const iv = el('input', 'input'); iv.type = 'number'; iv.min = '0'; iv.step = 'any'; iv.value = (regra.valor == null ? '' : regra.valor);
            iv.addEventListener('input', () => { regra.valor = iv.value; });
            fv.appendChild(iv); g.appendChild(fv);
            wrap.appendChild(g);
            const rm = el('button', null, '×'); rm.type = 'button'; rm.title = 'Remover';
            rm.style.cssText = 'position:absolute; top:6px; right:6px; width:26px; height:26px; padding:0; line-height:24px; text-align:center; border:none; background:transparent; color:var(--muted); font-size:20px; cursor:pointer;';
            rm.addEventListener('click', () => { draft.regrasProducao.splice(idx, 1); renderRegrasProd(); });
            wrap.appendChild(rm);
            lista.appendChild(wrap);
          });
        }
        renderRegrasProd();
        const addR = el('button', 'btn btn-ghost', '＋ Adicionar'); addR.style.marginTop = '8px';
        addR.addEventListener('click', () => { draft.regrasProducao.push({ id: Store.uid(), area: '', forma: 'percentualVenda', valor: '' }); renderRegrasProd(); });
        secao.appendChild(addR);
        dinamico.appendChild(secao);
      }
    }
    renderDinamico();

    const actions = el('div'); actions.style.marginTop = '10px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', () => {
      // Produção não tem folha: zera salário/encargos/benefícios/horas (o custo dela
      // vem das regras de produção, não da folha).
      if (draft.tipoContratacao === 'Produção') { draft.salario = ''; draft.encargos = ''; draft.beneficios = ''; draft.horasMes = ''; }
      // Prestador de serviço não gera encargos: garante que não sobre valor escondido.
      if (draft.tipoContratacao === 'Prestador de serviço') draft.encargos = '';
      const i = state.profissionais.findIndex(x => x.id === draft.id);
      if (i >= 0) state.profissionais[i] = draft; else state.profissionais.push(draft);
      salvarPessoaItem(draft); clear(box); renderLista();
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar');
    cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar);
    editor.appendChild(actions);
    box.appendChild(editor);
  }
}

const UNIDADES = ['un','ampola','frasco','seringa','caixa','ml','mg','g','UI','kit'];

// Um select ligado a obj[key]. options = array de strings. Ao escolher "__add__",
// mostra um input pra digitar um novo valor; onAdd(novoValor) deve persisti-lo na lista de origem.
function selectGerenciavel(spec, obj, options, onAdd, onChange) {
  const field = el('div', 'field');
  field.appendChild(el('label', 'field-label', spec.label));
  const sel = el('select', 'input');
  const mk = (val, label, selected) => { const o = el('option', null, label); o.value = val; if (selected) o.selected = true; sel.appendChild(o); };
  mk('', '— selecione —', !obj[spec.key]);
  options.forEach(opt => mk(opt, opt, obj[spec.key] === opt));
  mk('__add__', spec.addLabel || '＋ Adicionar…', false);
  field.appendChild(sel);
  const addWrap = el('div'); addWrap.style.marginTop = '6px'; addWrap.style.display = 'none';
  const addInput = el('input', 'input'); addInput.placeholder = spec.addPlaceholder || 'Novo valor';
  const addBtn = el('button', 'btn btn-ghost', 'OK'); addBtn.style.marginTop = '6px';
  addWrap.appendChild(addInput); addWrap.appendChild(addBtn); field.appendChild(addWrap);
  sel.addEventListener('change', () => {
    if (sel.value === '__add__') { addWrap.style.display = 'block'; addInput.focus(); sel.value = obj[spec.key] || ''; }
    else { obj[spec.key] = sel.value; if (onChange) onChange(); }
  });
  addBtn.addEventListener('click', () => {
    const val = (addInput.value || '').trim();
    if (val) { if (onAdd) onAdd(val); obj[spec.key] = val; if (onChange) onChange(); }
    addWrap.style.display = 'none'; addInput.value = '';
  });
  return field;
}

function novaVariacao() { return { id: Store.uid(), dosagem: '', quantidadeEmbalagem: 1, custoEmbalagem: '' }; }

// ── Custos → Custo de medicamentos/insumos ───────────────────────────────────
// A identidade (nome/categoria) vem do estoque (só-leitura). Aqui só o CUSTO
// (dosagens: qtd na embalagem + custo da embalagem → valor por unidade). Foi
// movido de Cadastros para cá — Cadastros ficou só a base, sem preço/custo.
// Estado da categoria selecionada na Farmácia (persiste na sessão).
let _farmaciaCat = 'Medicamentos';
function renderCustoProdutos(root) {
  const card = el('div', 'card');
  const header = el('div', 'card-head'); card.appendChild(header);   // título à esquerda, busca à direita
  const headText = el('div'); headText.style.minWidth = '0'; header.appendChild(headText);
  headText.appendChild(el('h2', null, 'Farmácia'));
  headText.appendChild(el('p', 'sub', 'O custo de compra de referência de cada produto. Cadastra-se UMA vez por apresentação e vale para todos os protocolos/consultas que o usarem. Custo por unidade = custo da embalagem ÷ quantidade na embalagem. (Quando o estoque tiver o custo real do lote, ele sobrepõe este base.)'));
  const headRight = el('div', 'card-head-right'); header.appendChild(headRight);
  const buscaSlot = el('div', 'head-busca'); headRight.appendChild(buscaSlot);

  // Seletor de categoria (Medicamentos / Suplementos / Insumos).
  card.appendChild(campoSelectBusca('Categoria', ['Medicamentos', 'Suplementos', 'Insumos', 'Produtos'], _farmaciaCat, v => { _farmaciaCat = v || 'Medicamentos'; renderLista(); }, { mostrarVazio: false, semBusca: true }));

  const listBox = el('div'); listBox.style.marginTop = '12px'; card.appendChild(listBox);
  const editorBox = el('div'); editorBox.id = 'custo-prod-editor'; card.appendChild(editorBox);
  root.appendChild(card);

  const semCusto = p => { const v = (p.variacoes || [])[0]; return !(v && v.custoEmbalagem !== '' && v.custoEmbalagem != null); };
  function custoDaLinha(p) {
    // Sem custo informado mostra R$ 0,00 (não mais "— a definir") — fica editável direto.
    return semCusto(p) ? money(0) : money(Calc.valorUnitarioVariacao((p.variacoes || [])[0]));
  }
  const idxCusto = 3;
  const colunas = [
    { label:'Produto', get:p => (p.farmacia && p.farmacia.nome) || p.nome || '—' },
    { label:'Apresentação', get:p => (p.farmacia && p.farmacia.detalhe) || '—' },
    { label:'Embalagem', get:p => (p.farmacia && p.farmacia.embalagem) || '—' },
    { label:'Custo/unidade', get:custoDaLinha },
  ];
  // Célula de custo: âmbar enquanto está R$ 0,00 (não informado) + EDIÇÃO INLINE por
  // duplo clique. Digita, e ao clicar fora (blur) ou Enter salva sozinho (upsert por
  // linha). Esc cancela. Salva só a célula, sem re-renderizar a lista (mantém a busca).
  const decorarCusto = (p, tr) => {
    const td = tr.children[idxCusto];
    if (!td) return;
    const pintarCor = () => {
      if (semCusto(p)) { td.style.color = 'var(--amber)'; td.style.fontWeight = '600'; }
      else { td.style.color = ''; td.style.fontWeight = ''; }
    };
    pintarCor();
    td.style.cursor = 'pointer';
    td.title = 'Duplo clique para editar o custo';
    td.addEventListener('dblclick', () => {
      if (td.querySelector('input')) return;
      const v = (p.variacoes || [])[0] || {};
      const atual = (v.custoEmbalagem === '' || v.custoEmbalagem == null) ? '' : String(v.custoEmbalagem).replace('.', ',');
      const inp = el('input', 'input'); inp.type = 'text'; inp.value = atual; inp.placeholder = '0,00';
      inp.style.cssText = 'width:110px; margin:0; padding:4px 8px; text-align:right;';
      clear(td); td.appendChild(inp); inp.focus(); inp.select();
      let done = false;
      const restaurar = () => { clear(td); td.appendChild(document.createTextNode(custoDaLinha(p))); pintarCor(); };
      const gravar = () => {
        if (done) return; done = true;
        const novo = inp.value.trim() === '' ? '' : Calc.num(inp.value);
        if (!p.variacoes || !p.variacoes.length) p.variacoes = [novaVariacao()];
        p.variacoes[0].custoEmbalagem = novo;
        salvarProdutoItem(p);
        restaurar();
      };
      inp.addEventListener('blur', gravar);
      inp.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); inp.blur(); }
        else if (e.key === 'Escape') { e.preventDefault(); if (!done) { done = true; inp.removeEventListener('blur', gravar); restaurar(); } }
      });
    });
  };
  function renderLista() {
    clear(listBox); clear(buscaSlot);
    // Farmácia mostra as APRESENTAÇÕES cadastradas (catálogo), não os princípios do estoque.
    const itens = state.produtos.filter(p => p.origem === 'catalogo' && normalizarSubarea(p.categoria) === _farmaciaCat);

    // Suplementos: separa em Fórmulas compostas (mistura pronta) e Substâncias
    // isoladas — o tipo já vem no id do produto (catsup:pool:* vs catsup:apr:*).
    if (_farmaciaCat === 'Suplementos') {
      const ehComposta = p => String(p.id || '').indexOf('catsup:pool:') === 0;
      const inp = el('input', 'input'); inp.type = 'text'; inp.placeholder = 'Pesquisar suplemento…';
      inp.style.cssText = 'width:100%; margin:0;'; buscaSlot.appendChild(inp);
      const grupos = [
        ['Fórmulas compostas', itens.filter(ehComposta)],
        ['Substâncias isoladas', itens.filter(p => !ehComposta(p))],
      ];
      const pintar = () => {
        clear(listBox);
        const q = normalizarTxt(inp.value);
        const filtra = arr => !q ? arr : arr.filter(it => normalizarTxt(colunas.map(c => String(c.get(it) == null ? '' : c.get(it))).join(' ')).includes(q));
        grupos.forEach(([titulo, arr]) => {
          const secao = el('div'); secao.style.marginTop = '16px';
          const h = el('h3', null, titulo + ' (' + arr.length + ')');
          h.style.cssText = 'font-size:12px; margin:0 0 8px; color:var(--gold, #9a7b3f); text-transform:uppercase; letter-spacing:.08em; font-weight:700;';
          secao.appendChild(h);
          const box = el('div'); secao.appendChild(box); listBox.appendChild(secao);
          renderCrudList(box, {
            items: filtra(arr),
            emptyMsg: 'Nenhum item neste grupo ainda (cadastre em Cadastros → Produtos e Insumos).',
            columns: colunas,
            onEdit: p => abrirEditorCustoProduto(p, editorBox, renderLista),
            editLabel: 'Editar custo', editIcon: 'pencil',
            rowDecorate: decorarCusto,
          });
        });
      };
      inp.addEventListener('input', pintar);
      pintar();
      return;
    }

    renderCrudList(listBox, {
      items: itens,
      emptyMsg: 'Nenhum item em ' + _farmaciaCat + ' ainda (cadastre em Cadastros → Produtos e Insumos).',
      columns: colunas,
      busca: 'Pesquisar produto…',
      buscaSlot: buscaSlot,
      onEdit: p => abrirEditorCustoProduto(p, editorBox, renderLista),
      editLabel: 'Editar custo',
      editIcon: 'pencil',
      rowDecorate: decorarCusto,
    });
  }
  renderLista();
}

// Editor de custo de um produto (dosagens). `box` = onde renderizar; `afterSave`
// = callback pós-salvar (re-render da lista de origem). Grava em state.produtos.
function abrirEditorCustoProduto(prod, box, afterSave) {
  const draft = JSON.parse(JSON.stringify(prod));
  if (!draft.variacoes || !draft.variacoes.length) draft.variacoes = [novaVariacao()];
  // Abre num pop-up (modal), não mais embaixo da lista.
  const modal = el('div', 'modal');
  const backdrop = el('div', 'modal-backdrop'); modal.appendChild(backdrop);
  const editor = el('div', 'modal-card'); editor.style.cssText += 'width:min(94vw,460px); max-height:86vh; overflow-y:auto; text-align:left;';
  modal.appendChild(editor);
  function fecharModal() { modal.remove(); document.removeEventListener('keydown', onEsc); }
  function onEsc(e) { if (e.key === 'Escape') fecharModal(); }
  backdrop.addEventListener('click', fecharModal);
  document.addEventListener('keydown', onEsc);
  // Cabeçalho leve: rótulo pequeno + nome do produto + apresentação (cinza).
  const faHead = prod.farmacia || {};
  const head = el('div'); head.style.marginBottom = '6px';
  const lbl = el('div', null, 'Custo'); lbl.style.cssText = 'font-family:var(--poppins); font-size:11px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:var(--muted); margin-bottom:2px;';
  const tit = el('div', null, faHead.nome || draft.nome || 'Produto'); tit.style.cssText = 'font-family:var(--serif); font-weight:600; font-size:20px; line-height:1.15; color:var(--gold-dark);';
  head.appendChild(lbl); head.appendChild(tit);
  if (faHead.detalhe && faHead.detalhe !== '—') { const s = el('p', 'sub', faHead.detalhe); s.style.margin = '3px 0 0'; head.appendChild(s); }
  editor.appendChild(head);

  // Produtos do catálogo (insumo/suplemento): 1 apresentação e a quantidade da
  // embalagem vem do cadastro → aqui é SÓ o valor (custo da embalagem).
  if (prod.origem === 'catalogo') {
    const v = draft.variacoes[0];
    const fa = prod.farmacia || {};
    editor.appendChild(el('p', 'sub', 'Custo de compra da embalagem. A quantidade por embalagem vem do cadastro; na precificação você escolhe quantas unidades usa.'));
    const emb = el('div', 'field'); const embTxt = el('div', 'sub'); embTxt.style.margin = '0';
    embTxt.textContent = (fa.embalagem && fa.embalagem !== '—') ? fa.embalagem : '1 unidade (defina a quantidade no cadastro para ratear)';
    emb.appendChild(embTxt); editor.appendChild(emb);
    editor.appendChild(inputField({ key: 'custoEmbalagem', label: 'Custo da embalagem (R$)', type: 'money' }, v, upd));
    const info = el('p', 'sub'); info.style.marginTop = '4px'; editor.appendChild(info);
    const infoEst = el('p', 'sub'); infoEst.style.marginTop = '2px'; infoEst.style.color = 'var(--gold-dark)'; editor.appendChild(infoEst);
    function upd() {
      const q = Calc.num(v.quantidadeEmbalagem) || 1;
      info.textContent = 'Custo por unidade: ' + money(Calc.valorUnitarioVariacao(v)) + ' (usa o maior entre manual e estoque)';
      const est = Calc.num(v.custoEstoqueUnit);
      const manual = Calc.num(v.custoEmbalagem) / q;
      infoEst.textContent = est > 0
        ? ('Estoque: ' + money(est) + '/unid' + (est > manual ? ' — usado no cálculo (maior que o manual)' : (manual > 0 ? ' (manual maior, mantém o manual)' : '')))
        : '';
    }
    upd();
    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar custo');
    salvar.addEventListener('click', () => {
      const i = state.produtos.findIndex(x => String(x.id) === String(draft.id));
      if (i >= 0) { state.produtos[i].variacoes = draft.variacoes; salvarProdutoItem(state.produtos[i]); }
      persist(); fecharModal(); if (afterSave) afterSave();
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', fecharModal);
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    document.body.appendChild(modal);
    return;
  }

  editor.appendChild(el('p', 'sub', 'Subárea: ' + normalizarSubarea(draft.categoria) + ' · nome e categoria vêm do estoque (só-leitura). Aqui você define o custo.'));
  if (draft.removidoDoEstoque) {
    const aviso = el('div', 'avisos'); aviso.style.marginTop = '10px';
    aviso.appendChild(el('div', 'avisos-titulo', 'Produto removido do estoque'));
    aviso.appendChild(el('div', 'avisos-item', 'Este produto não está mais no painel de estoque' + (draft.removidoEm ? ' (detectado em ' + draft.removidoEm + ')' : '') + '. Foi mantido aqui, desativado, com o custo preservado. Se voltar ao estoque, reativa sozinho.'));
    editor.appendChild(aviso);
  }

  const dh = el('h2', null, 'Dosagens'); dh.style.fontSize='16px'; dh.style.marginTop='14px'; editor.appendChild(dh);
  editor.appendChild(el('p', 'sub', 'Cada dosagem tem seu custo. Valor por unidade = custo da embalagem ÷ quantidade na embalagem.'));
  const variaBox = el('div'); editor.appendChild(variaBox);
  const addVar = el('button', 'btn btn-ghost', '＋ Adicionar dosagem');
  addVar.addEventListener('click', () => { draft.variacoes.push(novaVariacao()); renderVarias(); });
  editor.appendChild(addVar);
  function renderVarias() {
    clear(variaBox);
    draft.variacoes.forEach((v, idx) => {
      const wrap = el('div', 'card'); wrap.style.padding='12px'; wrap.style.marginTop='8px';
      const g = el('div', 'grid-3');
      g.appendChild(inputField({ key:'dosagem', label:'Dosagem', type:'text' }, v, null));
      g.appendChild(inputField({ key:'quantidadeEmbalagem', label:'Qtd na embalagem', type:'number' }, v, upd));
      g.appendChild(inputField({ key:'custoEmbalagem', label:'Custo da embalagem', type:'money' }, v, upd));
      wrap.appendChild(g);
      const info = el('p', 'sub'); info.style.marginTop='4px'; wrap.appendChild(info);
      function upd() { info.textContent = 'Valor por unidade: ' + money(Calc.valorUnitarioVariacao(v)); }
      upd();
      if (draft.variacoes.length > 1) {
        const rmv = el('button', 'btn btn-danger', '× Remover dosagem'); rmv.style.marginTop='8px';
        rmv.addEventListener('click', () => { draft.variacoes.splice(idx,1); renderVarias(); });
        wrap.appendChild(rmv);
      }
      variaBox.appendChild(wrap);
    });
  }
  renderVarias();

  const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display='flex'; actions.style.gap='8px';
  const salvar = el('button', 'btn btn-primary', 'Salvar custo');
  salvar.addEventListener('click', () => {
    const i = state.produtos.findIndex(x => String(x.id) === String(draft.id));
    if (i >= 0) state.produtos[i].variacoes = draft.variacoes;
    persist(); fecharModal(); if (afterSave) afterSave();
  });
  const cancelar = el('button', 'btn btn-ghost', 'Cancelar');
  cancelar.addEventListener('click', fecharModal);
  actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
  document.body.appendChild(modal);
}

// Rótulo de uma variação p/ dropdown: "300 mg/10 ml — R$ 3,56/un"
function rotuloVariacao(v) {
  return (v.dosagem || 'Dose única') + ' — ' + money(Calc.valorUnitarioVariacao(v)) + '/un';
}

// Linha "produto + dosagem + quantidade" reutilizada em Serviços e Protocolos.
// filtroProduto (opcional): predicado p/ limitar quais produtos aparecem (ex.: só Insumos).
function linhaProdutoPicker(linha, onRemove, filtroProduto, onChange) {
  const _fire = () => { if (typeof onChange === 'function') onChange(); };
  const row = el('div'); row.style.marginBottom = '10px';
  const lista = state.produtos.filter(filtroProduto || (() => true));
  const selP = comboBusca(lista.map(p => ({ value: p.id, label: p.nome || '(sem nome)' })), linha.produtoId, v => {
    linha.produtoId = v;
    const p = state.produtos.find(x => x.id === v);
    linha.variacaoId = (p && p.variacoes && p.variacoes[0]) ? p.variacoes[0].id : undefined;
    renderSub(); _fire();
  }, { placeholder: 'Pesquisar item…', mostrarVazio: false });
  const sub = el('div'); sub.style.marginTop = '6px';
  row.appendChild(selP); row.appendChild(sub);
  // Sub-linha: apresentação + (por frasco: quantidade) OU (por dose: mg). O seletor de
  // modo só aparece quando o produto tem mg total conhecido (ex.: tirzepatida).
  function renderSub() {
    clear(sub);
    const p = state.produtos.find(x => x.id === linha.produtoId);
    const vs = (p && p.variacoes) || [];
    if (!vs.find(v => v.id === linha.variacaoId)) linha.variacaoId = vs[0] ? vs[0].id : undefined;
    const mgTot = p ? Calc.mgTotaisDoFrasco(p.dose) : null;
    if (!(mgTot > 0) && linha.modoDose === 'mg') linha.modoDose = 'unidade';
    const flex = el('div'); flex.style.cssText = 'display:flex; gap:6px; align-items:center; flex-wrap:wrap;';
    const selV = comboBusca(vs.map(v => ({ value: v.id, label: rotuloVariacao(v) })), linha.variacaoId, v => { linha.variacaoId = v; _fire(); }, { placeholder: 'Apresentação…', mostrarVazio: false });
    selV.style.flex = '1'; selV.style.minWidth = '140px'; flex.appendChild(selV);
    if (mgTot > 0) {
      const selModo = el('select', 'input'); selModo.style.maxWidth = '160px';
      [['unidade', 'Por frasco/unid.'], ['mg', 'Por dose (mg)']].forEach(par => { const o = el('option', null, par[1]); o.value = par[0]; if ((linha.modoDose || 'unidade') === par[0]) o.selected = true; selModo.appendChild(o); });
      selModo.addEventListener('change', () => { linha.modoDose = selModo.value; renderSub(); _fire(); });
      flex.appendChild(selModo);
    }
    if (linha.modoDose === 'mg' && mgTot > 0) {
      const wd = el('div'); wd.style.cssText = 'display:inline-flex; align-items:center; gap:4px;';
      const iD = el('input', 'input'); iD.type = 'number'; iD.min = '0'; iD.step = 'any'; iD.value = (linha.doseMg == null ? '' : linha.doseMg); iD.placeholder = 'mg'; iD.style.maxWidth = '80px';
      iD.addEventListener('input', () => { linha.doseMg = iD.value; _fire(); });
      wd.appendChild(iD); wd.appendChild(el('span', 'sub', 'mg de ' + mgTot + ' mg'));
      flex.appendChild(wd);
    } else {
      const qtd = el('input', 'input'); qtd.type = 'number'; qtd.min = '0'; qtd.step = 'any'; qtd.value = linha.quantidade; qtd.placeholder = 'Qtd'; qtd.style.maxWidth = '90px';
      qtd.addEventListener('input', () => { linha.quantidade = qtd.value; _fire(); });
      flex.appendChild(qtd);
    }
    const rm = el('button', 'btn btn-danger', '×'); rm.addEventListener('click', onRemove);
    flex.appendChild(rm);
    sub.appendChild(flex);
  }
  renderSub();
  return row;
}

// Linha "serviço + × vezes" (para Protocolos e Programas).
function linhaServicoPicker(linha, onRemove, onChange) {
  const _fire = () => { if (typeof onChange === 'function') onChange(); };
  const row = el('div'); row.style.display = 'flex'; row.style.gap = '6px'; row.style.marginBottom = '8px'; row.style.alignItems = 'center';
  const sel = el('select', 'input');
  state.servicos.forEach(s => { const o = el('option', null, s.nome || '(sem nome)'); o.value = s.id; if (s.id === linha.servicoId) o.selected = true; sel.appendChild(o); });
  if (!linha.servicoId && state.servicos[0]) linha.servicoId = state.servicos[0].id;
  sel.addEventListener('change', () => { linha.servicoId = sel.value; _fire(); });
  const vezes = el('input', 'input'); vezes.type = 'number'; vezes.min = '1'; vezes.step = 'any'; vezes.value = linha.vezes || 1; vezes.title = 'Quantas vezes'; vezes.style.maxWidth = '90px';
  vezes.addEventListener('input', () => { linha.vezes = vezes.value; _fire(); });
  const rm = el('button', 'btn btn-danger', '×'); rm.addEventListener('click', onRemove);
  row.appendChild(sel); row.appendChild(el('span', 'sub', '×')); row.appendChild(vezes); row.appendChild(rm);
  return row;
}

// Seção "título + botão adicionar + lista de linhas" para montar compostos
// (Protocolos e Programas). `fabricaLinha(linha, onRemove)` devolve o DOM da linha.
function blocoComposto(editor, titulo, sub, arr, novaLinha, fabricaLinha, vazioMsg, onChange) {
  const _fire = () => { if (typeof onChange === 'function') onChange(); };
  const h = el('h2', null, titulo); h.style.fontSize = '16px'; h.style.marginTop = '14px'; editor.appendChild(h);
  if (sub) editor.appendChild(el('p', 'sub', sub));
  const box = el('div'); editor.appendChild(box);
  const add = el('button', 'btn btn-ghost', '＋ Adicionar');
  add.addEventListener('click', () => { arr.push(novaLinha()); render(); _fire(); });
  editor.appendChild(add);
  function render() {
    clear(box);
    if (!arr.length) { box.appendChild(el('p', 'sub', vazioMsg || 'Nenhum item.')); return; }
    arr.forEach((linha, idx) => box.appendChild(fabricaLinha(linha, () => { arr.splice(idx, 1); render(); _fire(); })));
  }
  render();
  return { render };
}

// Linha "protocolo + × vezes" (para Programas).
function linhaProtocoloPicker(linha, onRemove, onChange) {
  const _fire = () => { if (typeof onChange === 'function') onChange(); };
  const row = el('div'); row.style.display = 'flex'; row.style.gap = '6px'; row.style.marginBottom = '8px'; row.style.alignItems = 'center';
  const sel = el('select', 'input');
  state.protocolos.forEach(p => { const o = el('option', null, p.nome || '(sem nome)'); o.value = p.id; if (p.id === linha.protocoloId) o.selected = true; sel.appendChild(o); });
  if (!linha.protocoloId && state.protocolos[0]) linha.protocoloId = state.protocolos[0].id;
  sel.addEventListener('change', () => { linha.protocoloId = sel.value; _fire(); });
  const vezes = el('input', 'input'); vezes.type = 'number'; vezes.min = '1'; vezes.step = 'any'; vezes.value = linha.vezes || 1; vezes.title = 'Quantas vezes'; vezes.style.maxWidth = '90px';
  vezes.addEventListener('input', () => { linha.vezes = vezes.value; _fire(); });
  const rm = el('button', 'btn btn-danger', '×'); rm.addEventListener('click', onRemove);
  row.appendChild(sel); row.appendChild(el('span', 'sub', '×')); row.appendChild(vezes); row.appendChild(rm);
  return row;
}

function renderProdutos(root) {
  // Mesmo formato de Custos/Vendas: a Categoria fica FORA do card (dropdown no
  // topo); ao selecionar, o card abaixo mostra o TÍTULO da categoria + explicação.
  const subNav = el('div'); root.appendChild(subNav);   // categoria = segmentado (igual às abas de Custos)
  const card = el('div', 'card'); card.style.marginTop = '14px';
  const header = el('div', 'card-head'); card.appendChild(header);   // título (+ dica) à esquerda; busca + botão à direita
  const headText = el('div'); headText.style.minWidth = '0'; header.appendChild(headText);
  const headRight = el('div', 'card-head-right'); header.appendChild(headRight);
  const buscaSlot = el('div', 'head-busca'); headRight.appendChild(buscaSlot);   // busca entra aqui (níveis com pesquisa)
  const acoesBox = el('div'); acoesBox.style.flex = 'none'; headRight.appendChild(acoesBox);
  const statusBox = el('div'); card.appendChild(statusBox);
  const nivelNav = el('div'); nivelNav.style.marginTop = '12px'; card.appendChild(nivelNav);   // níveis = menu suspenso largura total (igual à Categoria da Farmácia)
  const listBox = el('div'); card.appendChild(listBox);
  const editorBox = montarEditorModal('prod-editor');   // editor abre em pop-up
  root.appendChild(card);

  // Título + explicação de cada categoria (troca junto com o dropdown).
  const CAT_INFO = {
    Medicamentos: 'Substâncias e medicamentos. Cadastro em cadeia: princípio ativo → medicamento → apresentação → produto por fabricante.',
    Suplementos: 'Dois cadastros: FÓRMULAS COMPOSTAS (compradas prontas: nome comercial + composição) e SUBSTÂNCIAS ISOLADAS (substância → apresentações → fabricantes). Fornecedor/lote é no Estoque.',
    Insumos: 'Materiais usados nos procedimentos (seringas, agulhas, cateteres...). Cadastro em cadeia: insumo → apresentação/especificação → produto por fabricante. Campos técnicos mudam conforme a categoria.',
    Produtos: 'Produtos de revenda (cosméticos, dermocosméticos, suplementos de balcão...). Cadastro em cadeia: produto → apresentação → fabricante.',
  };
  function pintarHeader() {
    clear(headText);
    headText.appendChild(el('h2', null, currentProdSub));
    // Dica do nível atual embaixo do título (ex.: "Qual é a substância").
    const a = acaoDoNivel();
    const dica = (a && a.dica) || CAT_INFO[currentProdSub] || '';
    if (dica) headText.appendChild(el('p', 'sub', dica));
  }

  function pintarSubNav() {
    clear(subNav);
    // Categoria = segmented control no topo (igual às sub-abas de Custos).
    const seg = el('div', 'segmented');
    PROD_SUBAREAS.forEach(sa => {
      const b = el('button', sa === currentProdSub ? 'active' : '', sa); b.type = 'button';
      b.addEventListener('click', () => {
        if (sa === currentProdSub) return;
        currentProdSub = sa; currentCadNivel = primeiroNivel(sa);
        clear(editorBox); pintarSubNav(); pintarHeader(); pintarNivelNav(); pintarAcoes(); renderLista();
      });
      seg.appendChild(b);
    });
    subNav.appendChild(seg);
  }
  // Contagem por subcategoria (nível) de Medicamentos. `null` = ainda não carregou
  // (aí a aba mostra só o nome, sem "(n)", até o fetch voltar).
  const nivelCounts = { principios: null, medicamentos: null, apresentacoes: null, fabricantes: null };
  let _nivelCountsBusy = false;
  let _nivelCountsStale = true;   // recarrega no 1º render e após cada cadastro/exclusão
  async function atualizarNivelCounts() {
    if (_nivelCountsBusy) return;
    _nivelCountsBusy = true;
    _nivelCountsStale = false;    // limpa antes de repintar (evita re-fetch em loop)
    // Princípios ativos = os medicamentos já espelhados no estado (contagem local, instantânea).
    nivelCounts.principios = state.produtos.filter(p => p.origem !== 'catalogo' && normalizarSubarea(p.categoria) === 'Medicamentos').length;
    try {
      // `head:true` traz só o total (COUNT), sem baixar as linhas — três contagens numa ida.
      const [m, a, f] = await Promise.all([
        sb.from(TABELA_MARCAS).select('id', { count: 'exact', head: true }),
        sb.from(TABELA_APRESENTACOES).select('id', { count: 'exact', head: true }),
        sb.from(TABELA_PROD_FAB).select('id', { count: 'exact', head: true }),
      ]);
      if (!m.error) nivelCounts.medicamentos = m.count ?? 0;
      if (!a.error) nivelCounts.apresentacoes = a.count ?? 0;
      if (!f.error) nivelCounts.fabricantes = f.count ?? 0;
    } catch (e) { /* offline: mantém a última contagem conhecida */ }
    _nivelCountsBusy = false;
    pintarNivelNav();
  }
  // Config do menu suspenso "O que cadastrar": opções + valor atual + como trocar.
  // Em Suplementos, o menu tem só Pools/Puros; o sub (Componentes/Apresentações)
  // é escolhido depois num segmentado (um por vez).
  function nivelDropdownConfig() {
    if (currentProdSub === 'Medicamentos') {
      const opcoes = CAD_NIVEIS.map(n => { const c = nivelCounts[n.id]; return { value: n.id, label: n.label + (c == null ? '' : ' (' + c + ')') }; });
      return { opcoes, valor: currentCadNivel, aoTrocar: v => { currentCadNivel = v; } };
    }
    if (currentProdSub === 'Suplementos') {
      const opcoes = [{ value: 'pools', label: 'Fórmulas compostas' }, { value: 'puros', label: 'Substâncias isoladas' }];
      const valor = currentCadNivel === 'pools' ? 'pools' : 'puros';
      return { opcoes, valor, aoTrocar: v => { currentCadNivel = (v === 'pools') ? 'pools' : (currentCadNivel === 'pools' ? 'componentes' : currentCadNivel); } };
    }
    if (currentProdSub === 'Insumos') {
      return { opcoes: INSUMO_NIVEIS.map(n => ({ value: n.id, label: n.label })), valor: currentCadNivel, aoTrocar: v => { currentCadNivel = v; } };
    }
    if (currentProdSub === 'Produtos') {
      return { opcoes: PRODUTO_NIVEIS.map(n => ({ value: n.id, label: n.label })), valor: currentCadNivel, aoTrocar: v => { currentCadNivel = v; } };
    }
    return { opcoes: [], valor: '', aoTrocar: () => {} };
  }
  function pintarNivelNav() {
    clear(nivelNav);
    // Medicamentos: mantém a contagem local fresca + refetch das do banco (aparecem no rótulo).
    if (currentProdSub === 'Medicamentos') {
      nivelCounts.principios = state.produtos.filter(p => p.origem !== 'catalogo' && normalizarSubarea(p.categoria) === 'Medicamentos').length;
      if (_nivelCountsStale && !_nivelCountsBusy) atualizarNivelCounts();
    }
    const cfg = nivelDropdownConfig();
    if (!cfg.opcoes.length) return;
    // Mesmo combo da Farmácia (abre largura total), mas SEM busca (poucas opções).
    nivelNav.appendChild(campoSelectBusca('O que cadastrar', cfg.opcoes, cfg.valor, v => {
      if (!v || v === cfg.valor) return;
      cfg.aoTrocar(v); clear(editorBox); pintarHeader(); pintarNivelNav(); pintarAcoes(); renderLista();
    }, { mostrarVazio: false, semBusca: true }));
  }
  // Marca a contagem como desatualizada e repinta (a repintura dispara o refetch).
  function invalidarNivelCounts() { _nivelCountsStale = true; pintarNivelNav(); }

  function renderLista() {
    salvarNav();
    clear(listBox); clear(buscaSlot);   // limpa a busca do cabeçalho (níveis sem pesquisa não a repõem)
    if (currentProdSub === 'Medicamentos' && currentCadNivel === 'medicamentos') { renderMarcas(); return; }
    if (currentProdSub === 'Medicamentos' && currentCadNivel === 'apresentacoes') { renderApresentacoes(); return; }
    if (currentProdSub === 'Medicamentos' && currentCadNivel === 'fabricantes') { renderFabricantes(); return; }
    if (currentProdSub === 'Suplementos') {
      if (currentCadNivel === 'pools') { renderPools(); return; }
      renderPurosView(); return;   // componentes/apresentacoes → segmentado (um por vez)
    }
    if (currentProdSub === 'Insumos') {
      if (currentCadNivel === 'insumos') { renderInsumos(); return; }
      if (currentCadNivel === 'apresentacoes') { renderInsumoApresentacoes(); return; }
      if (currentCadNivel === 'fabricantes') { renderInsumoFabricantes(); return; }
      listBox.appendChild(el('p', 'empty', 'Selecione um nível acima.'));
      return;
    }
    if (currentProdSub === 'Produtos') {
      if (currentCadNivel === 'produtos') { renderProdutosRev(); return; }
      if (currentCadNivel === 'apresentacoes') { renderProdutoApresentacoes(); return; }
      if (currentCadNivel === 'fabricantes') { renderProdutoFabricantes(); return; }
      listBox.appendChild(el('p', 'empty', 'Selecione um nível acima.'));
      return;
    }
    // Só os itens do Cadastro (estoque). Os produtos-de-catálogo (origem 'catalogo',
    // usados na precificação) NÃO aparecem aqui — evita excluir com id sintético.
    const itens = state.produtos.filter(p => p.origem !== 'catalogo' && normalizarSubarea(p.categoria) === currentProdSub);
    // Só Medicamentos (princípios ativos) carrega dados clínicos vindos da operação.
    const ehMedicamento = currentProdSub === 'Medicamentos';
    const colunas = [
      { label:'Nome', get:p => p.nome || '—' },
    ];
    if (ehMedicamento) {
      // Mostra a classe/controle sincronizados da operação — assim dá pra conferir
      // de bate-pronto se o cadastro clínico veio junto.
      colunas.push({ label:'Classe terapêutica', get:p => p.classe_terapeutica || '— não cadastrada' });
      colunas.push({ label:'Controle', get:p => p.controle_regulatorio || '—' });
    }
    // Custo saiu daqui (Cadastros é só a base). Custo agora em Custos → "Custo de medicamentos/insumos".
    colunas.push(
      { label:'Dosagens', get:p => (p.variacoes || []).map(v => v.dosagem || 'única').join(', ') || '—' },
    );
    renderCrudList(listBox, {
      items: itens,
      revisaoTabela: 'operacao_mounjaro_produtos',
      emptyMsg: 'Nenhum produto em ' + currentProdSub + '. Cadastre no painel de estoque.',
      columns: colunas,
      busca: 'Pesquisar por nome, classe…',
      buscaSlot: buscaSlot,
      onEdit: p => (ehMedicamento ? abrirCadastroPrincipio(p) : abrirCadastroGeral(p, currentProdSub)),
      editLabel: 'Cadastro',
      editIcon: 'pencil',
      onRemove: p => (ehMedicamento ? excluirPrincipio(p) : excluirGeral(p)),
      rowDecorate: (p, tr) => {
        // Item "fantasma" (removido do estoque): esmaece e avisa na linha do Nome.
        if (p.removidoDoEstoque) {
          tr.style.opacity = '0.65';
          const nomeCel = tr.children[0];
          if (nomeCel) { const w = el('span'); w.style.cssText = 'color:var(--amber); font-weight:600; font-size:12px; margin-left:8px;'; w.textContent = '⚠ Removido do estoque' + (p.removidoEm ? ' · ' + p.removidoEm : ''); nomeCel.appendChild(w); }
        }
        // Nome do medicamento sempre em navy (não dourado, mesmo sem classe cadastrada).
        if (ehMedicamento) { const cel = tr.children[1]; if (cel) cel.style.color = 'var(--gold)'; }
      },
    });
  }

  // O editor de custo saiu daqui (Cadastros é só a base). Agora é a função global
  // abrirEditorCustoProduto, usada no bloco Custos → "Custo de medicamentos/insumos".

  // Botão de cadastro (Etapa 1: só Medicamentos) + editor do princípio ativo.
  // Linha "botão de cadastrar + dica curta ao lado" (padrão dos níveis).
  function linhaBotaoDica(label, dica, onClick) {
    const linha = el('div'); linha.style.display = 'flex'; linha.style.alignItems = 'center'; linha.style.gap = '10px'; linha.style.flexWrap = 'wrap';
    const b = el('button', 'btn btn-primary', label); b.addEventListener('click', onClick); linha.appendChild(b);
    if (dica) { const d = el('span', 'sub', dica); d.style.margin = '0'; linha.appendChild(d); }
    return linha;
  }
  // Ação do nível atual: { label, dica, abrir } — usada pelo cabeçalho (dica) e
  // pelo botão (label + abrir). Botão à direita, dica embaixo do título.
  function acaoDoNivel() {
    if (currentProdSub === 'Medicamentos') {
      const labels = { principios: '+ Cadastrar princípio ativo', medicamentos: '+ Cadastrar medicamento', apresentacoes: '+ Cadastrar apresentação' };
      const abrir = { principios: () => abrirCadastroPrincipio(), medicamentos: () => abrirCadastroMarca(), apresentacoes: () => abrirCadastroApresentacao() };
      const dicas = {
        principios: 'Qual é a substância',
        medicamentos: 'Qual é o medicamento/nome comercial pelo qual ele é identificado',
        apresentacoes: 'De que forma e dosagem esse medicamento existe',
      };
      return { label: labels[currentCadNivel] || labels.principios, dica: dicas[currentCadNivel] || '', abrir: abrir[currentCadNivel] || abrir.principios };
    }
    if (currentProdSub === 'Suplementos') {
      if (currentCadNivel === 'pools') return { label: '+ Cadastrar fórmula composta', dica: 'Comprada pronta: nome comercial + composição (substância + dose). Fornecedor/lote é no Estoque.', abrir: () => abrirCadastroPool() };
      if (currentCadNivel === 'apresentacoes') return { label: '+ Cadastrar apresentação', dica: 'Dose do componente puro (ex.: Vitamina C · 80 mg)', abrir: () => abrirCadastroComponenteApres() };
      return { label: '+ Cadastrar componente', dica: 'Base única de nutrientes (ex.: Vitamina C, Alfa GPC)', abrir: () => abrirCadastroComponente() };
    }
    if (currentProdSub === 'Insumos') {
      const cfg = {
        insumos: { label: '+ Cadastrar insumo', dica: 'A identidade geral (ex.: Agulha hipodérmica) — sem medida/calibre/fabricante', abrir: () => abrirCadastroInsumo() },
        apresentacoes: { label: '+ Cadastrar apresentação', dica: 'A especificação técnica + embalagem (ex.: 22G · 25×7 mm · caixa com 100)', abrir: () => abrirCadastroInsumoApres() },
      };
      return cfg[currentCadNivel] || null;
    }
    if (currentProdSub === 'Produtos') {
      const cfg = {
        produtos: { label: '+ Cadastrar produto', dica: 'A identidade geral (ex.: Protetor solar) — sem apresentação/fabricante', abrir: () => abrirCadastroProdutoRev() },
        apresentacoes: { label: '+ Cadastrar apresentação', dica: 'A apresentação + embalagem (ex.: FPS 50 · 50 mL · bisnaga)', abrir: () => abrirCadastroProdutoApres() },
      };
      return cfg[currentCadNivel] || null;
    }
    return null;
  }
  function pintarAcoes() {
    clear(acoesBox);
    const a = acaoDoNivel();
    if (a && a.label) {
      const b = el('button', 'btn btn-primary', a.label); b.style.flex = 'none';
      b.addEventListener('click', a.abrir);
      acoesBox.appendChild(b);
    }
  }

  // ── Nível Medicamento (marca) — lista + editor ──────────────────────────────
  function renderMarcas() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando medicamentos…'));
    catListarMarcas().then(marcas => {
      clear(listBox);
      // Faltam cadastrar: princípios ativos que ainda não têm nenhum medicamento.
      const principios = state.produtos.filter(p => p.origem !== 'catalogo' && normalizarSubarea(p.categoria) === 'Medicamentos');
      const comMarca = new Set(marcas.map(m => String(m.principio_ativo_id)));
      const semMarca = principios.filter(p => !comMarca.has(String(p.id)))
        .map(p => ({ id: p.id, nome: p.nome || '(sem nome)' }))
        .sort((a, b) => a.nome.localeCompare(b.nome));
      cardPendencias(listBox, 'princípios ativos sem medicamento', semMarca,
        'Cadastre um medicamento (marca) para cada um destes princípios ativos.',
        item => { abrirCadastroMarca(null, { principioId: item.id }); document.getElementById('prod-editor').scrollIntoView({ behavior: 'smooth', block: 'start' }); },
        'Cadastrar medicamento');
      renderCrudList(listBox, {
        items: marcas,
        revisaoTabela: 'operacao_medicamento_marcas',
        emptyMsg: 'Nenhum medicamento cadastrado. Clique em "+ Cadastrar medicamento".',
        busca: 'Pesquisar medicamento ou princípio…',
        buscaSlot: buscaSlot,
        columns: [
          { label:'Medicamento', get:m => m.nome_comercial || '—' },
          { label:'Princípio ativo', get:m => m.principio_ativo || '—' },
        ],
        onEdit: m => abrirCadastroMarca(m),
        onRemove: m => excluirMarca(m),
      });
    }).catch(e => {
      console.error(e); clear(listBox);
      listBox.appendChild(el('p', 'empty', 'Não foi possível carregar os medicamentos (verifique conexão/login).'));
    });
  }

  function abrirCadastroMarca(m, opts) {
    const editando = !!m;
    const draft = editando
      ? { id: m.id, nome_comercial: m.nome_comercial || '', principio_ativo_id: m.principio_ativo_id || '', status: m.status || 'Ativo', observacoes: m.observacoes || '' }
      : { id:'', nome_comercial:'', principio_ativo_id: (opts && opts.principioId) || '', status:'Ativo', observacoes:'' };
    const box = document.getElementById('prod-editor'); clear(box);
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar medicamento' : 'Cadastrar medicamento'));
    editor.appendChild(el('p', 'sub', 'Marca comercial vinculada a um princípio ativo — vai para o catálogo compartilhado.'));

    const fNome = el('div', 'field'); fNome.appendChild(el('label', 'field-label', 'Nome do medicamento *'));
    const iNome = el('input', 'input'); iNome.type = 'text'; iNome.placeholder = 'Ex.: Cymbalta'; iNome.value = draft.nome_comercial;
    iNome.addEventListener('input', () => draft.nome_comercial = iNome.value); fNome.appendChild(iNome); editor.appendChild(fNome);

    editor.appendChild(campoSelectBusca('Princípio ativo *',
      state.produtos.filter(p => normalizarSubarea(p.categoria) === 'Medicamentos').map(p => ({ value: p.id, label: p.nome || '(sem nome)' })),
      draft.principio_ativo_id, v => draft.principio_ativo_id = v, { placeholder: 'Pesquisar princípio ativo…' }));

    const fObs = el('div', 'field'); fObs.appendChild(el('label', 'field-label', 'Observações'));
    const iObs = el('input', 'input'); iObs.type = 'text'; iObs.placeholder = 'Opcional'; iObs.value = draft.observacoes;
    iObs.addEventListener('input', () => draft.observacoes = iObs.value); fObs.appendChild(iObs); editor.appendChild(fObs);

    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', async () => {
      if (!draft.nome_comercial.trim()) { toast('Informe o nome do medicamento.', 'error'); return; }
      if (!draft.principio_ativo_id) { toast('Selecione o princípio ativo.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarMarca(draft); else await catCadastrarMarca(draft);
        toast(editando ? 'Medicamento atualizado.' : 'Medicamento cadastrado.', 'info');
        clear(box); renderMarcas(); invalidarNivelCounts();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    box.appendChild(editor);
  }

  async function excluirMarca(m) {
    let aviso = 'Excluir o medicamento "' + (m.nome_comercial || '') + '"? Isso apaga também as apresentações vinculadas.';
    try { const un = await catContarEstoqueMarca(m.id); if (un > 0) aviso += ' ATENÇÃO: há ' + un + ' unidade(s) em estoque que também serão apagadas.'; } catch (e) {}
    if (!(await confirmar(aviso, { titulo: 'Excluir medicamento', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirMarca(m.id); toast('Medicamento e apresentações excluídos.', 'info'); clear(document.getElementById('prod-editor')); renderMarcas(); invalidarNivelCounts(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ── Nível Apresentação — lista + editor (dose/forma/embalagem) ──────────────
  function renderApresentacoes() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando apresentações…'));
    Promise.all([catListarApresentacoes(), catListarMarcas()]).then(([aps, marcas]) => {
      clear(listBox);
      // Faltam cadastrar: medicamentos (marcas) que ainda não têm nenhuma apresentação.
      const comApres = new Set(aps.map(a => String(a.marca_id)));
      const semApres = marcas.filter(m => !comApres.has(String(m.id)))
        .map(m => ({ id: m.id, nome: m.nome_comercial || '(sem nome)' }))
        .sort((a, b) => a.nome.localeCompare(b.nome));
      cardPendencias(listBox, 'medicamentos sem apresentação', semApres,
        'Cadastre uma apresentação (dose/forma/embalagem) para cada um destes medicamentos.',
        item => { abrirCadastroApresentacao(null, { marcaId: item.id }); document.getElementById('prod-editor').scrollIntoView({ behavior: 'smooth', block: 'start' }); },
        'Cadastrar apresentação');
      // "a validar": sem quantidade de unidades internas OU obs marcada → precisa revisar.
      const precisaRevisar = a => !a.quantidade_embalagem || /validar/i.test(a.observacoes || '');
      renderCrudList(listBox, {
        items: aps,
        revisaoTabela: 'operacao_medicamentos',
        emptyMsg: 'Nenhuma apresentação cadastrada. Clique em "+ Cadastrar apresentação".',
        busca: 'Pesquisar medicamento, forma, dosagem…',
        buscaSlot: buscaSlot,
        columns: [
          { label:'Medicamento', get:a => a.nome_comercial || '—' },
          { label:'Forma', get:a => a.forma_farmaceutica || '—' },
          { label:'Dosagem', get:a => a.dosagem_texto || '—' },
          { label:'Embalagem', get:a => precisaRevisar(a)
              ? '⚠️ a validar'
              : ((a.tipo_embalagem || '—') + (a.quantidade_embalagem ? ' · ' + a.quantidade_embalagem + (a.unidade_interna ? ' ' + pluralUn(a.unidade_interna, a.quantidade_embalagem) : '') : '')) },
        ],
        onEdit: a => abrirCadastroApresentacao(a),
        onRemove: a => excluirApresentacao(a),
        rowDecorate: (a, tr) => {
          if (precisaRevisar(a)) { const c = tr.children[3]; if (c) { c.style.color = 'var(--amber)'; c.style.fontWeight = '600'; c.title = a.observacoes || 'Revisar quantidade/volume'; } }
        },
      });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar as apresentações (conexão/login).')); });
  }

  function abrirCadastroApresentacao(a, opts) {
    const editando = !!a;
    const draft = editando ? Object.assign({}, a)
      : { id:'', marca_id: (opts && opts.marcaId) || '', forma_farmaceutica:'', via_administracao:'', tipo_liberacao:'', tipo_dosagem:'', dose_valor:'', dose_unidade:'', dose_referencia:'', volume_unidade:'', quantidade_embalagem:'', tipo_embalagem:'', unidade_interna:'', status:'Ativo', observacoes:'' };
    const box = document.getElementById('prod-editor'); clear(box);
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar apresentação' : 'Cadastrar apresentação'));
    editor.appendChild(el('p', 'sub', 'Dose, forma e embalagem — vinculada a um medicamento. Vai para o catálogo compartilhado.'));

    function campoInput(label, ph, valor, onInput, tipo) {
      const f = el('div', 'field'); f.appendChild(el('label', 'field-label', label));
      const i = el('input', 'input'); i.type = tipo || 'text'; i.placeholder = ph || ''; if (valor != null) i.value = valor;
      i.addEventListener('input', () => onInput(i.value)); f.appendChild(i); return { f, i };
    }
    function campoSelect(label, opcoes, valor, onChange) {
      const f = el('div', 'field'); f.appendChild(el('label', 'field-label', label));
      const sel = comboBusca(opcoes, valor, onChange, { mostrarVazio: true });
      f.appendChild(sel); return { f, sel };
    }
    function pop(sel, opcoes, valor) { if (sel && sel._setOpcoes) sel._setOpcoes(opcoes, valor); }   // repopula um combo

    const fMarca = el('div', 'field'); fMarca.appendChild(el('label', 'field-label', 'Medicamento *'));
    const selMarca = comboBusca([], draft.marca_id, v => draft.marca_id = v, { placeholder: 'Pesquisar medicamento…' });
    fMarca.appendChild(selMarca); editor.appendChild(fMarca);
    catListarMarcas().then(marcas => {
      selMarca._setOpcoes(marcas.map(m => ({ value: m.id, label: (m.nome_comercial || '—') + (m.principio_ativo ? ' · ' + m.principio_ativo : '') })), draft.marca_id);
    }).catch(() => {});

    const g1 = el('div', 'grid-2'); editor.appendChild(g1);
    g1.appendChild(campoSelect('Forma farmacêutica', FORMAS_FARMACEUTICAS, draft.forma_farmaceutica, v => draft.forma_farmaceutica = v).f);
    g1.appendChild(campoSelect('Via de administração', VIAS_ADMINISTRACAO, draft.via_administracao, v => draft.via_administracao = v).f);

    const dh = el('h2', null, 'Dosagem'); dh.style.fontSize = '16px'; dh.style.marginTop = '14px'; editor.appendChild(dh);
    const preview = el('p', 'sub'); preview.style.marginTop = '2px';
    function atualizarPreview() { preview.textContent = 'Descrição: ' + (gerarDosagemTexto(draft) || '—'); }
    let unSel, refSel;
    const gd = el('div', 'grid-2'); editor.appendChild(gd);
    const tipoDose = campoSelect('Tipo de dosagem', TIPOS_DOSAGEM, draft.tipo_dosagem, v => {
      draft.tipo_dosagem = v; const cfg = TIPO_DOSE_CFG[v] || { unidades: [], refs: [] };
      draft.dose_unidade = ''; draft.dose_referencia = '';
      if (unSel) pop(unSel, cfg.unidades, ''); if (refSel) pop(refSel, cfg.refs, ''); atualizarPreview();
    });
    gd.appendChild(tipoDose.f);
    gd.appendChild(campoInput('Valor', 'Ex.: 50', draft.dose_valor, v => { draft.dose_valor = v; atualizarPreview(); }).f);
    const cfg0 = TIPO_DOSE_CFG[draft.tipo_dosagem] || { unidades: [], refs: [] };
    const gd2 = el('div', 'grid-2'); editor.appendChild(gd2);
    const unC = campoSelect('Unidade', cfg0.unidades, draft.dose_unidade, v => { draft.dose_unidade = v; atualizarPreview(); });
    unSel = unC.sel; gd2.appendChild(unC.f);
    const refC = campoSelect('Referência', cfg0.refs, draft.dose_referencia, v => { draft.dose_referencia = v; atualizarPreview(); });
    refSel = refC.sel; gd2.appendChild(refC.f);
    editor.appendChild(preview); atualizarPreview();

    const eh = el('h2', null, 'Embalagem'); eh.style.fontSize = '16px'; eh.style.marginTop = '14px'; editor.appendChild(eh);
    const g3 = el('div', 'grid-2'); editor.appendChild(g3);
    g3.appendChild(campoInput('Volume por unidade', 'Ex.: 1 mL', draft.volume_unidade, v => draft.volume_unidade = v).f);
    g3.appendChild(campoSelect('Tipo de embalagem', TIPOS_EMBALAGEM, draft.tipo_embalagem, v => draft.tipo_embalagem = v).f);
    const g4 = el('div', 'grid-2'); editor.appendChild(g4);
    g4.appendChild(campoInput('Qtd de unidades internas', 'Ex.: 30', draft.quantidade_embalagem, v => draft.quantidade_embalagem = v, 'number').f);
    g4.appendChild(campoSelect('Unidade interna', UNIDADES_INTERNAS, draft.unidade_interna, v => draft.unidade_interna = v).f);

    editor.appendChild(campoInput('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v).f);

    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', async () => {
      if (!draft.marca_id) { toast('Selecione o medicamento.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarApresentacao(draft); else await catCadastrarApresentacao(draft);
        toast(editando ? 'Apresentação atualizada.' : 'Apresentação cadastrada.', 'info');
        clear(box); renderApresentacoes(); invalidarNivelCounts();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    box.appendChild(editor);
  }

  async function excluirApresentacao(a) {
    const rotulo = (a.nome_comercial || '') + (a.dosagem_texto ? ' (' + a.dosagem_texto + ')' : '');
    let nLotes = 0;
    try { nLotes = await catContarEstoqueApresentacao(a.id); } catch (e) { console.error(e); }
    const msg = nLotes > 0
      ? '⚠️ A apresentação de "' + rotulo + '" tem ' + nLotes + ' lote(s) de estoque cadastrados. Excluir vai apagar TAMBÉM todo esse estoque e o histórico de saídas no painel de Estoque. Deseja continuar?'
      : 'Excluir a apresentação de "' + rotulo + '"?';
    if (!(await confirmar(msg, { titulo: 'Excluir apresentação', okLabel: nLotes > 0 ? 'Excluir tudo' : 'Excluir', perigo: true }))) return;
    try { await catExcluirApresentacao(a.id); toast('Apresentação excluída.', 'info'); clear(document.getElementById('prod-editor')); renderApresentacoes(); invalidarNivelCounts(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ── Nível Produto por fabricante — lista + editor ───────────────────────────
  function rotuloApresentacao(a) {
    return (a.nome_comercial || '—') + (a.dosagem_texto ? ' · ' + a.dosagem_texto : '') + (a.forma_farmaceutica ? ' · ' + a.forma_farmaceutica : '');
  }
  function renderFabricantes() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando produtos por fabricante…'));
    catListarProdutosFabricante().then(itens => {
      clear(listBox);
      renderCrudList(listBox, {
        items: itens,
        revisaoTabela: 'operacao_produtos_fabricante',
        emptyMsg: 'Nenhum produto por fabricante. Clique em "+ Cadastrar produto por fabricante".',
        columns: [
          { label:'Medicamento', get:p => p.nome_comercial || '—' },
          { label:'Dosagem', get:p => p.dosagem_texto || '—' },
          { label:'Fabricante', get:p => p.fabricante || '⚠️ a validar' },
          { label:'Categoria', get:p => p.categoria_regulatoria || '⚠️ a validar' },
          { label:'Anvisa', get:p => p.registro_anvisa || '—' },
        ],
        onEdit: p => abrirCadastroFabricante(p),
        onRemove: p => excluirFabricante(p),
      });
      // Realça em âmbar os campos pendentes (fabricante/categoria "a validar").
      const trs = listBox.querySelectorAll('table.list tbody tr');
      itens.forEach((p, i) => {
        if (!trs[i]) return;
        if (!p.fabricante) { const c = trs[i].children[2]; if (c) { c.style.color = 'var(--amber)'; c.style.fontWeight = '600'; } }
        if (!p.categoria_regulatoria) { const c = trs[i].children[3]; if (c) { c.style.color = 'var(--amber)'; c.style.fontWeight = '600'; } }
      });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); });
  }

  function abrirCadastroFabricante(p) {
    const editando = !!p;
    const draft = editando ? Object.assign({}, p)
      : { id:'', apresentacao_id:'', fabricante:'', categoria_regulatoria:'', registro_anvisa:'', ean_gtin:'', codigo_fabricante:'', status:'Ativo', observacoes:'' };
    const box = document.getElementById('prod-editor'); clear(box);
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar produto por fabricante' : 'Cadastrar produto por fabricante'));
    editor.appendChild(el('p', 'sub', 'Fabricante, registro e GTIN de uma apresentação. É o nível que o estoque usa nas entradas/baixas.'));

    function campoInput(label, ph, valor, onInput) {
      const f = el('div', 'field'); f.appendChild(el('label', 'field-label', label));
      const i = el('input', 'input'); i.type = 'text'; i.placeholder = ph || ''; if (valor != null) i.value = valor;
      i.addEventListener('input', () => onInput(i.value)); f.appendChild(i); editor.appendChild(f);
    }
    function campoSelect(label, opcoes, valor, onChange) {
      editor.appendChild(campoSelectBusca(label, opcoes, valor, onChange, { mostrarVazio: true }));
    }

    // Apresentação (select com busca, carregado async)
    const fAp = el('div', 'field'); fAp.appendChild(el('label', 'field-label', 'Apresentação *'));
    const comboAp = comboBusca([], draft.apresentacao_id, v => draft.apresentacao_id = v, { placeholder: 'Pesquisar apresentação…' });
    fAp.appendChild(comboAp); editor.appendChild(fAp);
    catListarApresentacoes().then(aps => {
      comboAp._setOpcoes(aps.map(a => ({ value: a.id, label: rotuloApresentacao(a) })), draft.apresentacao_id);
    }).catch(() => {});

    campoInput('Fabricante', 'Ex.: EMS, Eurofarma', draft.fabricante, v => draft.fabricante = v);
    campoSelect('Categoria regulatória', CATEGORIAS_REGULATORIAS, draft.categoria_regulatoria, v => draft.categoria_regulatoria = v);
    campoInput('Registro Anvisa', 'Opcional', draft.registro_anvisa, v => draft.registro_anvisa = v);
    campoInput('GTIN / EAN', 'Código de barras', draft.ean_gtin, v => draft.ean_gtin = v);
    campoInput('Código do fabricante', 'Opcional', draft.codigo_fabricante, v => draft.codigo_fabricante = v);
    campoInput('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v);

    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', async () => {
      if (!draft.apresentacao_id) { toast('Selecione a apresentação.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarProdutoFabricante(draft); else await catCadastrarProdutoFabricante(draft);
        toast(editando ? 'Produto atualizado.' : 'Produto por fabricante cadastrado.', 'info');
        clear(box); renderFabricantes(); invalidarNivelCounts();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    box.appendChild(editor);
  }

  async function excluirFabricante(p) {
    if (!(await confirmar('Excluir o produto por fabricante "' + (p.fabricante || '') + '" de ' + (p.nome_comercial || '') + '?', { titulo: 'Excluir produto', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirProdutoFabricante(p.id); toast('Produto excluído.', 'info'); clear(document.getElementById('prod-editor')); renderFabricantes(); invalidarNivelCounts(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ══════════ SUPLEMENTOS · Nível 1: Componentes / Nutrientes ══════════
  function renderComponentes(alvo) {
    const box = alvo || listBox;
    clear(box);
    box.appendChild(el('p', 'sub', 'Carregando componentes…'));
    catListarComponentes().then(itens => {
      clear(box);
      renderCrudList(box, {
        items: itens,
        busca: 'Pesquisar substância…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_suplemento_componentes',
        emptyMsg: 'Nenhum componente cadastrado. Clique em "+ Cadastrar componente".',
        columns: [
          { label:'Componente', get:c => c.nome || '—' },
          { label:'Categoria', get:c => c.categoria || '—' },
          { label:'Nome comercial', get:c => c.nome_cientifico || '—' },
          { label:'Unidade padrão', get:c => c.unidade_padrao || '—' },
        ],
        onEdit: c => abrirCadastroComponente(c),
        onRemove: c => excluirComponente(c),
      });
    }).catch(e => { console.error(e); clear(box); box.appendChild(el('p', 'empty', 'Não foi possível carregar os componentes (verifique conexão/login).')); });
  }

  function abrirCadastroComponente(c) {
    const editando = !!c;
    const draft = editando
      ? { id: c.id, nome: c.nome || '', categoria: c.categoria || '', nome_cientifico: c.nome_cientifico || '', unidade_padrao: c.unidade_padrao || '', status: c.status || 'Ativo', observacoes: c.observacoes || '' }
      : { id: '', nome: '', categoria: '', nome_cientifico: '', unidade_padrao: '', status: 'Ativo', observacoes: '' };
    const box = document.getElementById('prod-editor'); clear(box);
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar componente' : 'Cadastrar componente'));
    editor.appendChild(el('p', 'sub', 'Base de nutrientes reutilizável. A quantidade real é definida na composição de cada suplemento.'));

    function selectField(label, opcoes, valor, onChange, incluirVazio) {
      const vazioEhOpcao = incluirVazio && (opcoes || []).map(String).includes(String(incluirVazio));
      return campoSelectBusca(label, opcoes, valor, onChange, { vazio: vazioEhOpcao ? '— selecione —' : (incluirVazio || '— selecione —'), mostrarVazio: !vazioEhOpcao });
    }
    function inputTexto(label, ph, valor, onInput) {
      const f = el('div', 'field'); f.appendChild(el('label', 'field-label', label));
      const i = el('input', 'input'); i.type = 'text'; i.placeholder = ph || ''; i.value = valor || '';
      i.addEventListener('input', () => onInput(i.value)); f.appendChild(i); return f;
    }

    editor.appendChild(inputTexto('Nome do componente *', 'Ex.: Vitamina B12', draft.nome, v => draft.nome = v));
    const g = el('div', 'grid-2'); editor.appendChild(g);
    g.appendChild(selectField('Categoria *', SUP_CAT_COMPONENTE, draft.categoria, v => draft.categoria = v));
    g.appendChild(selectField('Unidade padrão', SUP_UNIDADES_COMPONENTE, draft.unidade_padrao, v => draft.unidade_padrao = v, '—'));
    editor.appendChild(inputTexto('Nome comercial', 'Ex.: nome da marca do produto', draft.nome_cientifico, v => draft.nome_cientifico = v));
    editor.appendChild(inputTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));

    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', async () => {
      if (!draft.nome.trim()) { toast('Informe o nome do componente.', 'error'); return; }
      if (!draft.categoria) { toast('Selecione a categoria.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarComponente(draft); else await catCadastrarComponente(draft);
        toast(editando ? 'Componente atualizado.' : 'Componente cadastrado.', 'info');
        clear(box); renderLista();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    box.appendChild(editor);
  }

  async function excluirComponente(c) {
    if (!(await confirmar('Excluir o componente "' + (c.nome || '') + '"?', { titulo: 'Excluir componente', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirComponente(c.id); toast('Componente excluído.', 'info'); clear(document.getElementById('prod-editor')); renderLista(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ── Helpers de formulário reaproveitados pelos editores de Suplemento ────────
  function supCampoTexto(label, ph, valor, onInput, tipo) {
    const f = el('div', 'field'); f.appendChild(el('label', 'field-label', label));
    const i = el('input', 'input'); i.type = tipo || 'text'; i.placeholder = ph || ''; i.value = (valor == null ? '' : valor);
    i.addEventListener('input', () => onInput(i.value)); f.appendChild(i); return f;
  }
  function supCampoSelect(label, opcoes, valor, onChange, vazio) {
    // Combobox com busca. Se o "vazio" é uma das opções (ex.: Status 'Ativo'),
    // é um campo com default → sem opção de limpar; senão é opcional (pode limpar).
    const vazioEhOpcao = vazio && (opcoes || []).map(String).includes(String(vazio));
    return campoSelectBusca(label, opcoes, valor, onChange, {
      vazio: vazioEhOpcao ? '— selecione —' : (vazio || '— selecione —'),
      mostrarVazio: !vazioEhOpcao,
    });
  }
  function supActions(box, salvarFn) {
    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', () => salvarFn(salvar));
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); return actions;
  }

  // ══════════ SUPLEMENTOS · POOLS (comprados prontos) ══════════
  function renderPools() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando fórmulas compostas…'));
    Promise.all([catListarPools(), sb.from(TABELA_SUP_COMPOSICAO).select('suplemento_id,componente_nome,quantidade,unidade')]).then(([itens, compRes]) => {
      clear(listBox);
      // Resumo da composição por fórmula: substância + dose (quando informada). Se ainda
      // não houver composição cadastrada, usa o que estiver escrito nas observações.
      const compPorPool = {};
      (compRes.data || []).forEach(c => {
        const k = String(c.suplemento_id);
        const dose = (c.quantidade != null && c.quantidade !== '') ? ' ' + c.quantidade + (c.unidade ? ' ' + c.unidade : '') : '';
        (compPorPool[k] = compPorPool[k] || []).push((c.componente_nome || '') + dose);
      });
      const resumoComp = p => { const n = (compPorPool[String(p.id)] || []).filter(x => x.trim()); return n.length ? n.join(', ') : (p.observacoes || '—'); };
      renderCrudList(listBox, {
        items: itens,
        busca: 'Pesquisar fórmula composta…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_suplementos',
        emptyMsg: 'Nenhuma fórmula composta cadastrada. Clique em "+ Cadastrar fórmula composta".',
        columns: [
          { label:'Nome comercial', get:p => p.nome || '—' },
          { label:'Composição', get:resumoComp },
        ],
        onEdit: p => abrirCadastroPool(p),
        onRemove: p => excluirPool(p),
      });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar as fórmulas compostas (verifique conexão/login).')); });
  }

  async function abrirCadastroPool(p) {
    const box = document.getElementById('prod-editor'); clear(box);
    box.appendChild(el('p', 'sub', 'Carregando…'));
    const editando = !!p;
    const draft = editando ? Object.assign({}, p) : { id:'', nome:'', fornecedor:'', status:'Ativo', observacoes:'' };
    draft.composicao = [];
    let componentesCache = [], apresCache = [];
    try {
      componentesCache = await catListarComponentes();
      apresCache = await catListarComponenteApresentacoes();   // apresentações das substâncias isoladas
      if (editando) draft.composicao = await catListarComposicaoPool(p.id);
    } catch (e) { console.error(e); clear(box); box.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); return; }
    clear(box);
    // Opções = apresentações (substância · dose), pra a composição sair sempre da
    // apresentação (dose/unidade fixas), sem digitar dose solta.
    const _compNome = {}; componentesCache.forEach(c => { _compNome[String(c.id)] = c.nome; });
    const apresById = {}; apresCache.forEach(a => { apresById[String(a.id)] = a; });
    function _labelApres(a) { const dose = (a.dose_valor !== '' && a.dose_valor != null) ? a.dose_valor + (a.dose_unidade ? ' ' + a.dose_unidade : '') : ''; return (_compNome[String(a.componente_id)] || 'Substância') + (dose ? ' · ' + dose : ''); }
    const apresOpcoes = apresCache.map(a => ({ value: a.id, label: _labelApres(a) }));
    // Ao editar: casa cada linha salva (componente+dose+unidade) com uma apresentação.
    draft.composicao.forEach(l => { const m = apresCache.find(a => String(a.componente_id) === String(l.componente_id) && String(a.dose_valor) === String(l.quantidade) && (a.dose_unidade || '') === (l.unidade || '')); l.apresentacao_id = m ? m.id : ''; });

    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar fórmula composta' : 'Cadastrar fórmula composta'));
    editor.appendChild(el('p', 'sub', 'Comprada pronta: nome comercial + as substâncias que vêm dentro. Digite cada substância (e a dose, se quiser) e adicione uma por uma. Fornecedor/lote é registrado no Estoque, na entrada.'));
    editor.appendChild(supCampoTexto('Nome comercial *', 'Ex.: Pool Cognitivo', draft.nome, v => draft.nome = v));

    const ch = el('h2', null, 'Composição'); ch.style.fontSize = '16px'; ch.style.marginTop = '14px'; editor.appendChild(ch);
    const compBox = el('div'); editor.appendChild(compBox);
    const addComp = el('button', 'btn btn-ghost', '＋ Adicionar substância');
    addComp.addEventListener('click', () => { draft.composicao.push({ componente_nome:'', quantidade:'', unidade:'' }); renderComp(); });
    editor.appendChild(addComp);
    function renderComp() {
      clear(compBox);
      if (!draft.composicao.length) { const p2 = el('p', 'sub', 'Nenhuma substância adicionada ainda.'); p2.style.marginTop = '6px'; compBox.appendChild(p2); return; }
      draft.composicao.forEach((linha, idx) => {
        const wrap = el('div', 'card'); wrap.style.cssText = 'padding:12px 38px 12px 12px; margin-top:8px; position:relative;';
        const grid = el('div', 'grid-3');
        // Substância — TEXTO LIVRE (digita e adiciona, sem depender de cadastro prévio).
        grid.appendChild(supCampoTexto('Substância', 'Ex.: Vitamina B12', linha.componente_nome, v => linha.componente_nome = v));
        // Quantidade (dose) — opcional.
        const fq = el('div', 'field'); fq.appendChild(el('label', 'field-label', 'Quantidade'));
        const iq = el('input', 'input'); iq.type = 'number'; iq.min = '0'; iq.step = 'any';
        iq.value = (linha.quantidade == null ? '' : linha.quantidade); iq.placeholder = 'Opcional';
        iq.addEventListener('input', () => { linha.quantidade = iq.value; });
        fq.appendChild(iq); grid.appendChild(fq);
        // Unidade — dropdown curto e cadastrável (mg, g, mcg…), opcional.
        grid.appendChild(campoSelectBusca('Unidade', SUP_UNIDADES_COMPOSICAO.map(u => ({ value: u, label: u })), linha.unidade, v => linha.unidade = v, { mostrarVazio: true, permitirNovo: true }));
        wrap.appendChild(grid);
        // × minimalista no canto (remove a substância) — cinza parado, vermelho no hover.
        const rmv = el('button', null, '×'); rmv.type = 'button';
        rmv.title = 'Remover substância'; rmv.setAttribute('aria-label', 'Remover substância');
        rmv.style.cssText = 'position:absolute; top:6px; right:6px; width:26px; height:26px; padding:0; line-height:24px; text-align:center; border:none; background:transparent; color:var(--muted,#9aa0a6); font-size:20px; cursor:pointer; border-radius:6px;';
        rmv.addEventListener('mouseenter', () => { rmv.style.color = 'var(--danger,#c0392b)'; rmv.style.background = 'rgba(192,57,43,.08)'; });
        rmv.addEventListener('mouseleave', () => { rmv.style.color = 'var(--muted,#9aa0a6)'; rmv.style.background = 'transparent'; });
        rmv.addEventListener('click', () => { draft.composicao.splice(idx, 1); renderComp(); });
        wrap.appendChild(rmv);
        compBox.appendChild(wrap);
      });
    }
    renderComp();

    editor.appendChild(supCampoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));
    editor.appendChild(supActions(box, async salvar => {
      if (!draft.nome.trim()) { toast('Informe o nome comercial do pool.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        const r = editando ? await catAtualizarPool(draft) : await catCadastrarPool(draft);
        const pid = r.id || draft.id;
        await catSalvarComposicaoPool(pid, draft.composicao);
        toast(editando ? 'Pool atualizado.' : 'Pool cadastrado.', 'info');
        clear(box); renderPools();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    }));
    box.appendChild(editor);
  }

  async function excluirPool(p) {
    if (!(await confirmar('Excluir a fórmula composta "' + (p.nome || '') + '"? A composição dela também será removida.', { titulo: 'Excluir fórmula composta', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirPool(p.id); toast('Fórmula composta excluída.', 'info'); clear(document.getElementById('prod-editor')); renderPools(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ══════════ SUPLEMENTOS · Apresentações do componente puro ══════════
  function renderComponenteApresentacoes(alvo) {
    const box = alvo || listBox;
    clear(box);
    box.appendChild(el('p', 'sub', 'Carregando apresentações…'));
    Promise.all([catListarComponenteApresentacoes(), catListarComponentes()]).then(([itens, comps]) => {
      const mapC = {}; comps.forEach(c => { mapC[String(c.id)] = c.nome; });
      clear(box);
      renderCrudList(box, {
        items: itens,
        busca: 'Pesquisar apresentação…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_suplemento_apresentacoes',
        emptyMsg: 'Nenhuma apresentação cadastrada. Clique em "+ Cadastrar apresentação".',
        columns: [
          { label:'Componente', get:a => mapC[String(a.componente_id)] || '—' },
          { label:'Dose', get:a => (a.dose_valor !== '' && a.dose_valor != null) ? (a.dose_valor + (a.dose_unidade ? ' ' + a.dose_unidade : '')) : '—' },
          { label:'Embalagem', get:a => a.tipo_embalagem || '—' },
        ],
        onEdit: a => abrirCadastroComponenteApres(a),
        onRemove: a => excluirComponenteApres(a),
      });
    }).catch(e => { console.error(e); clear(box); box.appendChild(el('p', 'empty', 'Não foi possível carregar as apresentações (conexão/login).')); });
  }

  // "Puros" = dois blocos (Componentes | Apresentações) como SEGMENTADO — mostra
  // um por vez (igual às categorias de cima), não os dois juntos.
  function renderPurosView() {
    clear(listBox);
    const seg = el('div', 'segmented');
    [['componentes', 'Componentes'], ['apresentacoes', 'Apresentações']].forEach(([id, label]) => {
      const b = el('button', currentCadNivel === id ? 'active' : '', label); b.type = 'button';
      b.addEventListener('click', () => { if (currentCadNivel === id) return; currentCadNivel = id; clear(editorBox); pintarHeader(); pintarAcoes(); renderLista(); });
      seg.appendChild(b);
    });
    listBox.appendChild(seg);
    const box = el('div'); box.style.marginTop = '12px'; listBox.appendChild(box);
    if (currentCadNivel === 'apresentacoes') renderComponenteApresentacoes(box);
    else renderComponentes(box);
  }

  async function abrirCadastroComponenteApres(a) {
    const box = document.getElementById('prod-editor'); clear(box);
    box.appendChild(el('p', 'sub', 'Carregando…'));
    let componentesCache = [];
    try { componentesCache = await catListarComponentes(); }
    catch (e) { console.error(e); clear(box); box.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); return; }
    clear(box);
    const editando = !!a;
    const draft = editando ? Object.assign({}, a)
      : { id:'', componente_id:'', dose_valor:'', dose_unidade:'', forma_apresentacao:'', via_uso:'', tipo_embalagem:'', peso_volume_unidade:'', status:'Ativo', observacoes:'' };
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar apresentação' : 'Cadastrar apresentação'));
    editor.appendChild(el('p', 'sub', 'A dose e a embalagem em que você compra o componente puro (ex.: Vitamina C · 80 mg).'));

    editor.appendChild(campoSelectBusca('Componente *', componentesCache.map(c => ({ value: c.id, label: c.nome + (c.categoria ? ' · ' + c.categoria : '') })), draft.componente_id, v => { draft.componente_id = v; }, { placeholder: 'Pesquisar componente…' }));

    const gd = el('div', 'grid-2'); editor.appendChild(gd);
    gd.appendChild(supCampoTexto('Dose *', 'Ex.: 80', draft.dose_valor, v => draft.dose_valor = v, 'number'));
    gd.appendChild(supCampoSelect('Unidade', SUP_UNIDADES_COMPOSICAO, draft.dose_unidade, v => draft.dose_unidade = v, '—'));
    const ge = el('div', 'grid-2'); editor.appendChild(ge);
    ge.appendChild(supCampoSelect('Tipo de embalagem', SUP_EMBALAGENS, draft.tipo_embalagem, v => draft.tipo_embalagem = v, '—'));
    ge.appendChild(supCampoTexto('Volume por unidade/ampola', 'Ex.: 10 mL', draft.peso_volume_unidade, v => draft.peso_volume_unidade = v));
    editor.appendChild(supCampoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));
    editor.appendChild(supActions(box, async salvar => {
      if (!draft.componente_id) { toast('Selecione o componente.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarComponenteApres(draft); else await catCadastrarComponenteApres(draft);
        toast(editando ? 'Apresentação atualizada.' : 'Apresentação cadastrada.', 'info');
        clear(box); renderLista();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    }));
    box.appendChild(editor);
  }

  async function excluirComponenteApres(a) {
    if (!(await confirmar('Excluir esta apresentação?', { titulo: 'Excluir apresentação', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirComponenteApres(a.id); toast('Apresentação excluída.', 'info'); clear(document.getElementById('prod-editor')); renderLista(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ══════════ SUPLEMENTOS · Produto por fabricante (do componente puro) ══════════
  function rotuloComponenteApres(a, mapC) {
    const nome = mapC ? (mapC[String(a.componente_id)] || '—') : '—';
    const dose = (a.dose_valor !== '' && a.dose_valor != null) ? ' · ' + a.dose_valor + (a.dose_unidade ? ' ' + a.dose_unidade : '') : '';
    return nome + dose;
  }
  function renderSupFabricantes() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando produtos por fabricante…'));
    Promise.all([catListarSuplementoFabricantes(), catListarComponenteApresentacoes(), catListarComponentes()]).then(([itens, aps, comps]) => {
      const mapC = {}; comps.forEach(c => { mapC[String(c.id)] = c.nome; });
      const mapAp = {}; aps.forEach(a => { mapAp[String(a.id)] = a; });
      clear(listBox);
      renderCrudList(listBox, {
        items: itens,
        busca: 'Pesquisar fabricante…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_suplemento_produtos_fabricante',
        emptyMsg: 'Nenhum produto por fabricante. Clique em "+ Cadastrar produto por fabricante".',
        columns: [
          { label:'Componente / dose', get:p => { const a = mapAp[String(p.apresentacao_id)]; return a ? rotuloComponenteApres(a, mapC) : '—'; } },
          { label:'Fabricante', get:p => p.fabricante || '⚠️ a validar' },
          { label:'Situação', get:p => p.situacao_regulatoria || '—' },
        ],
        onEdit: p => abrirCadastroSupFabricante(p),
        onRemove: p => excluirSupFabricante(p),
      });
      const trs = listBox.querySelectorAll('table.list tbody tr');
      itens.forEach((p, i) => { if (!p.fabricante && trs[i]) { const c = trs[i].children[1]; if (c) { c.style.color = 'var(--amber)'; c.style.fontWeight = '600'; } } });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); });
  }

  async function abrirCadastroSupFabricante(p) {
    const box = document.getElementById('prod-editor'); clear(box);
    box.appendChild(el('p', 'sub', 'Carregando…'));
    let apsCache = [], compsCache = [];
    try { [apsCache, compsCache] = await Promise.all([catListarComponenteApresentacoes(), catListarComponentes()]); }
    catch (e) { console.error(e); clear(box); box.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); return; }
    const mapC = {}; compsCache.forEach(c => { mapC[String(c.id)] = c.nome; });
    clear(box);
    const editando = !!p;
    const draft = editando ? Object.assign({}, p)
      : { id:'', apresentacao_id:'', fabricante:'', ean_gtin:'', situacao_regulatoria:'', numero_registro:'', status:'Ativo', observacoes:'' };
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar produto por fabricante' : 'Cadastrar produto por fabricante'));
    editor.appendChild(el('p', 'sub', 'A marca/fabricante de uma apresentação de componente puro.'));

    editor.appendChild(campoSelectBusca('Apresentação *', apsCache.map(a => ({ value: a.id, label: rotuloComponenteApres(a, mapC) })), draft.apresentacao_id, v => draft.apresentacao_id = v, { placeholder: 'Pesquisar apresentação…' }));

    editor.appendChild(supCampoTexto('Fabricante / marca', 'Ex.: Essential Nutrition', draft.fabricante, v => draft.fabricante = v));
    const gf = el('div', 'grid-2'); editor.appendChild(gf);
    gf.appendChild(supCampoTexto('GTIN / EAN', 'Código de barras', draft.ean_gtin, v => draft.ean_gtin = v));
    gf.appendChild(supCampoTexto('Nº de registro / notificação', 'Opcional', draft.numero_registro, v => draft.numero_registro = v));
    editor.appendChild(supCampoTexto('Situação regulatória', 'Ex.: Registro Anvisa / Notificação / Isento', draft.situacao_regulatoria, v => draft.situacao_regulatoria = v));
    editor.appendChild(supCampoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));
    editor.appendChild(supActions(box, async salvar => {
      if (!draft.apresentacao_id) { toast('Selecione a apresentação.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarSuplementoFabricante(draft); else await catCadastrarSuplementoFabricante(draft);
        toast(editando ? 'Produto atualizado.' : 'Produto por fabricante cadastrado.', 'info');
        clear(box); renderSupFabricantes();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    }));
    box.appendChild(editor);
  }

  async function excluirSupFabricante(p) {
    if (!(await confirmar('Excluir o produto "' + (p.fabricante || 'sem fabricante') + '"?', { titulo: 'Excluir produto', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirSuplementoFabricante(p.id); toast('Produto excluído.', 'info'); clear(document.getElementById('prod-editor')); renderSupFabricantes(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ══════════ INSUMOS · Nível 1: Insumo (identidade) ══════════
  function renderInsumos() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando insumos…'));
    catListarInsumos().then(itens => {
      clear(listBox);
      renderCrudList(listBox, {
        items: itens,
        busca: 'Pesquisar insumo…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_insumos',
        emptyMsg: 'Nenhum insumo cadastrado. Clique em "+ Cadastrar insumo".',
        columns: [
          { label:'Insumo', get:i => i.nome || '—' },
          { label:'Categoria', get:i => i.categoria || '—' },
          { label:'Subcategoria', get:i => i.subcategoria || '—' },
          { label:'Descartável', get:i => i.descartavel || '—' },
        ],
        onEdit: i => abrirCadastroInsumo(i),
        onRemove: i => excluirInsumo(i),
      });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar os insumos (verifique conexão/login).')); });
  }

  function abrirCadastroInsumo(i) {
    const editando = !!i;
    const draft = editando
      ? { id: i.id, nome: i.nome || '', categoria: i.categoria || '', subcategoria: i.subcategoria || '', descartavel: i.descartavel || '', uso_unico: i.uso_unico || '', status: i.status || 'Ativo', observacoes: i.observacoes || '' }
      : { id: '', nome: '', categoria: '', subcategoria: '', descartavel: '', uso_unico: '', status: 'Ativo', observacoes: '' };
    const box = document.getElementById('prod-editor'); clear(box);
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar insumo' : 'Cadastrar insumo'));
    editor.appendChild(el('p', 'sub', 'Só a identidade geral. Medida, calibre, volume, embalagem e fabricante ficam nos níveis seguintes.'));
    editor.appendChild(supCampoTexto('Nome do insumo *', 'Ex.: Agulha hipodérmica', draft.nome, v => draft.nome = v));
    editor.appendChild(supCampoSelect('Categoria *', INSUMO_CATEGORIAS, draft.categoria, v => draft.categoria = v, '—'));
    editor.appendChild(supCampoTexto('Subcategoria', 'Opcional · ex.: Agulha para insulina', draft.subcategoria, v => draft.subcategoria = v));
    const g = el('div', 'grid-2'); editor.appendChild(g);
    g.appendChild(supCampoSelect('Descartável?', INSUMO_SIMNAO, draft.descartavel, v => draft.descartavel = v, '—'));
    g.appendChild(supCampoSelect('Uso único?', INSUMO_SIMNAO, draft.uso_unico, v => draft.uso_unico = v, '—'));
    editor.appendChild(supCampoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));
    editor.appendChild(supActions(box, async salvar => {
      if (!draft.nome.trim()) { toast('Informe o nome do insumo.', 'error'); return; }
      if (!draft.categoria) { toast('Selecione a categoria.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarInsumo(draft); else await catCadastrarInsumo(draft);
        toast(editando ? 'Insumo atualizado.' : 'Insumo cadastrado.', 'info');
        clear(box); renderInsumos();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    }));
    box.appendChild(editor);
  }

  async function excluirInsumo(i) {
    if (!(await confirmar('Excluir o insumo "' + (i.nome || '') + '"? As apresentações e produtos ligados a ele também serão removidos.', { titulo: 'Excluir insumo', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirInsumo(i.id); toast('Insumo excluído.', 'info'); clear(document.getElementById('prod-editor')); renderInsumos(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ══════════ INSUMOS · Nível 2: Apresentação / Especificação ══════════
  function resumoEspecInsumo(a) {
    const specs = [];
    if (a.calibre) specs.push(a.calibre);
    if (a.medida_tamanho) specs.push(a.medida_tamanho);
    if (a.volume_valor !== '' && a.volume_valor != null) specs.push(a.volume_valor + (a.volume_unidade ? ' ' + a.volume_unidade : ''));
    if (a.comprimento_valor !== '' && a.comprimento_valor != null) specs.push(a.comprimento_valor + (a.comprimento_unidade ? ' ' + a.comprimento_unidade : ''));
    if (a.esteril === 'Sim') specs.push('estéril');
    return specs.join(' · ') || '—';
  }
  function embalagemInsumo(a) {
    if (!a.tipo_embalagem) return '—';
    const qt = (a.quantidade_internas !== '' && a.quantidade_internas != null) ? ' ' + a.quantidade_internas + (a.unidade_interna ? ' ' + pluralUn(a.unidade_interna.toLowerCase(), a.quantidade_internas) : '') : '';
    return a.tipo_embalagem + qt;
  }
  function rotuloInsumoApres(a) {
    let s = a.insumo_nome || '—';
    const esp = resumoEspecInsumo(a); if (esp !== '—') s += ' · ' + esp;
    const emb = embalagemInsumo(a); if (emb !== '—') s += ' · ' + emb;
    return s;
  }
  function renderInsumoApresentacoes() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando apresentações…'));
    catListarInsumoApresentacoes().then(itens => {
      clear(listBox);
      renderCrudList(listBox, {
        items: itens,
        busca: 'Pesquisar apresentação…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_insumo_apresentacoes',
        emptyMsg: 'Nenhuma apresentação cadastrada. Clique em "+ Cadastrar apresentação".',
        columns: [
          { label:'Insumo', get:a => a.insumo_nome || '—' },
          { label:'Especificação', get:a => resumoEspecInsumo(a) },
          { label:'Embalagem', get:a => embalagemInsumo(a) },
        ],
        onEdit: a => abrirCadastroInsumoApres(a),
        onRemove: a => excluirInsumoApres(a),
      });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar as apresentações (conexão/login).')); });
  }

  async function abrirCadastroInsumoApres(a) {
    const box = document.getElementById('prod-editor'); clear(box);
    box.appendChild(el('p', 'sub', 'Carregando…'));
    let insumosCache = [];
    try { insumosCache = await catListarInsumos(); }
    catch (e) { console.error(e); clear(box); box.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); return; }
    clear(box);
    const editando = !!a;
    const draft = editando ? Object.assign({}, a)
      : { id:'', insumo_id:'', insumo_nome:'', medida_tamanho:'', calibre:'', volume_valor:'', volume_unidade:'', comprimento_valor:'', comprimento_unidade:'', material:'', esteril:'', com_agulha:'', tipo_embalagem:'', quantidade_internas:'', unidade_interna:'', status:'Ativo', observacoes:'' };
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar apresentação' : 'Cadastrar apresentação'));
    editor.appendChild(el('p', 'sub', 'Características técnicas + embalagem de um insumo. Os campos técnicos mudam conforme a categoria.'));

    // Insumo vinculado (define a categoria → campos técnicos condicionais).
    editor.appendChild(campoSelectBusca('Insumo vinculado *', insumosCache.map(i => ({ value: i.id, label: i.nome + (i.categoria ? ' · ' + i.categoria : '') })), draft.insumo_id, v => {
      draft.insumo_id = v;
      const ins = insumosCache.find(x => String(x.id) === String(v));
      draft.insumo_nome = ins ? ins.nome : '';
      limparTecnicosForaDaCat();   // evita a "cara de seringa": não herdar volume/agulha etc. da categoria anterior
      renderTecnicos();
    }, { placeholder: 'Pesquisar insumo…' }));

    // Bloco de campos técnicos condicionais (por categoria do insumo).
    const tecBox = el('div'); editor.appendChild(tecBox);
    function catAtual() { const ins = insumosCache.find(x => String(x.id) === String(draft.insumo_id)); return ins ? ins.categoria : ''; }
    // Ao trocar de insumo, zera os campos técnicos que NÃO pertencem à nova
    // categoria — evita dados incoerentes (ex.: algodão herdando o volume de uma seringa).
    const TEC_PROPS = { medida:['medida_tamanho'], calibre:['calibre'], material:['material'], esteril:['esteril'], com_agulha:['com_agulha'], volume:['volume_valor','volume_unidade'], comprimento:['comprimento_valor','comprimento_unidade'] };
    function limparTecnicosForaDaCat() {
      const permitidos = insumoCamposDe(catAtual());
      Object.keys(TEC_PROPS).forEach(key => { if (!permitidos.includes(key)) TEC_PROPS[key].forEach(p => draft[p] = ''); });
    }
    function campoTecnico(key) {
      if (key === 'medida') return supCampoTexto('Medida / tamanho', 'Ex.: 25 x 7 mm', draft.medida_tamanho, v => draft.medida_tamanho = v);
      if (key === 'calibre') return supCampoTexto('Calibre', 'Ex.: 22G', draft.calibre, v => draft.calibre = v);
      if (key === 'material') return supCampoTexto('Material', 'Ex.: polipropileno', draft.material, v => draft.material = v);
      if (key === 'esteril') return supCampoSelect('Estéril?', INSUMO_ESTERIL, draft.esteril, v => draft.esteril = v, '—');
      if (key === 'com_agulha') return supCampoSelect('Com agulha?', INSUMO_COM_AGULHA, draft.com_agulha, v => draft.com_agulha = v, '—');
      if (key === 'volume') {
        const g = el('div', 'grid-2');
        g.appendChild(supCampoTexto('Volume / capacidade', 'Ex.: 10', draft.volume_valor, v => draft.volume_valor = v, 'number'));
        g.appendChild(supCampoSelect('Unidade', INSUMO_UNIDADES_VOLUME, draft.volume_unidade, v => draft.volume_unidade = v, '—'));
        return g;
      }
      if (key === 'comprimento') {
        const g = el('div', 'grid-2');
        g.appendChild(supCampoTexto('Comprimento / largura', 'Ex.: 4,5', draft.comprimento_valor, v => draft.comprimento_valor = v, 'number'));
        g.appendChild(supCampoSelect('Unidade', INSUMO_UNIDADES_COMPRIMENTO, draft.comprimento_unidade, v => draft.comprimento_unidade = v, '—'));
        return g;
      }
      return el('div');
    }
    function renderTecnicos() {
      clear(tecBox);
      if (!draft.insumo_id) { const p = el('p', 'sub', 'Selecione o insumo para ver os campos técnicos da categoria.'); p.style.marginTop = '4px'; tecBox.appendChild(p); return; }
      const cat = catAtual();
      const th = el('h2', null, 'Especificação técnica'); th.style.fontSize = '16px'; th.style.marginTop = '14px'; tecBox.appendChild(th);
      const dica = el('p', 'sub', 'Campos técnicos da categoria "' + (cat || '—') + '".'); dica.style.marginTop = '-2px'; tecBox.appendChild(dica);
      insumoCamposDe(cat).forEach(key => tecBox.appendChild(campoTecnico(key)));
    }
    renderTecnicos();

    // Embalagem (sempre) — obrigatórios.
    const eh = el('h2', null, 'Embalagem'); eh.style.fontSize = '16px'; eh.style.marginTop = '14px'; editor.appendChild(eh);
    editor.appendChild(supCampoSelect('Tipo de embalagem *', INSUMO_TIPOS_EMBALAGEM, draft.tipo_embalagem, v => draft.tipo_embalagem = v, '—'));
    const g2 = el('div', 'grid-2'); editor.appendChild(g2);
    g2.appendChild(supCampoTexto('Qtd de unidades internas *', 'Ex.: 100', draft.quantidade_internas, v => draft.quantidade_internas = v, 'number'));
    g2.appendChild(supCampoSelect('Unidade interna *', INSUMO_UNIDADES_INTERNAS, draft.unidade_interna, v => draft.unidade_interna = v, '—'));

    editor.appendChild(supCampoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));
    editor.appendChild(supActions(box, async salvar => {
      if (!draft.insumo_id) { toast('Selecione o insumo.', 'error'); return; }
      if (!draft.tipo_embalagem) { toast('Selecione o tipo de embalagem.', 'error'); return; }
      if (draft.quantidade_internas === '' || draft.quantidade_internas == null) { toast('Informe a quantidade de unidades internas.', 'error'); return; }
      if (!draft.unidade_interna) { toast('Selecione a unidade interna.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarInsumoApres(draft); else await catCadastrarInsumoApres(draft);
        toast(editando ? 'Apresentação atualizada.' : 'Apresentação cadastrada.', 'info');
        clear(box); renderInsumoApresentacoes();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    }));
    box.appendChild(editor);
  }

  async function excluirInsumoApres(a) {
    if (!(await confirmar('Excluir esta apresentação de "' + (a.insumo_nome || '') + '"? Os produtos por fabricante ligados também serão removidos.', { titulo: 'Excluir apresentação', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirInsumoApres(a.id); toast('Apresentação excluída.', 'info'); clear(document.getElementById('prod-editor')); renderInsumoApresentacoes(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ══════════ INSUMOS · Nível 3: Produto por fabricante ══════════
  function renderInsumoFabricantes() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando produtos por fabricante…'));
    Promise.all([catListarInsumoFabricantes(), catListarInsumoApresentacoes()]).then(([itens, aps]) => {
      const mapAp = {}; aps.forEach(a => { mapAp[String(a.id)] = a; });
      clear(listBox);
      renderCrudList(listBox, {
        items: itens,
        busca: 'Pesquisar fabricante…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_insumo_produtos_fabricante',
        emptyMsg: 'Nenhum produto por fabricante. Clique em "+ Cadastrar produto por fabricante".',
        columns: [
          { label:'Apresentação', get:p => { const a = mapAp[String(p.apresentacao_id)]; return a ? rotuloInsumoApres(a) : '—'; } },
          { label:'Fabricante', get:p => p.fabricante || '⚠️ a validar' },
          { label:'Código', get:p => p.codigo_fabricante || '—' },
        ],
        onEdit: p => abrirCadastroInsumoFab(p),
        onRemove: p => excluirInsumoFab(p),
      });
      const trs = listBox.querySelectorAll('table.list tbody tr');
      itens.forEach((p, i) => { if (!p.fabricante && trs[i]) { const c = trs[i].children[1]; if (c) { c.style.color = 'var(--amber)'; c.style.fontWeight = '600'; } } });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); });
  }

  async function abrirCadastroInsumoFab(p) {
    const box = document.getElementById('prod-editor'); clear(box);
    box.appendChild(el('p', 'sub', 'Carregando…'));
    let apsCache = [];
    try { apsCache = await catListarInsumoApresentacoes(); }
    catch (e) { console.error(e); clear(box); box.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); return; }
    clear(box);
    const editando = !!p;
    const draft = editando ? Object.assign({}, p)
      : { id:'', apresentacao_id:'', fabricante:'', codigo_fabricante:'', ean_gtin:'', registro_anvisa:'', status:'Ativo', observacoes:'' };
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar produto por fabricante' : 'Cadastrar produto por fabricante'));
    editor.appendChild(el('p', 'sub', 'A marca comercial de uma apresentação de insumo (ex.: Seringa 10 mL — SR).'));

    editor.appendChild(campoSelectBusca('Apresentação vinculada *', apsCache.map(a => ({ value: a.id, label: rotuloInsumoApres(a) })), draft.apresentacao_id, v => draft.apresentacao_id = v, { placeholder: 'Pesquisar apresentação…' }));

    editor.appendChild(supCampoTexto('Fabricante / marca *', 'Ex.: SR, BD', draft.fabricante, v => draft.fabricante = v));
    const gf = el('div', 'grid-2'); editor.appendChild(gf);
    gf.appendChild(supCampoTexto('Código do fabricante', 'Opcional', draft.codigo_fabricante, v => draft.codigo_fabricante = v));
    gf.appendChild(supCampoTexto('EAN / GTIN', 'Opcional', draft.ean_gtin, v => draft.ean_gtin = v));
    editor.appendChild(supCampoTexto('Registro Anvisa', 'Opcional, quando aplicável', draft.registro_anvisa, v => draft.registro_anvisa = v));
    editor.appendChild(supCampoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));
    editor.appendChild(supActions(box, async salvar => {
      if (!draft.apresentacao_id) { toast('Selecione a apresentação.', 'error'); return; }
      if (!draft.fabricante.trim()) { toast('Informe o fabricante/marca.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarInsumoFab(draft); else await catCadastrarInsumoFab(draft);
        toast(editando ? 'Produto atualizado.' : 'Produto por fabricante cadastrado.', 'info');
        clear(box); renderInsumoFabricantes();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    }));
    box.appendChild(editor);
  }

  async function excluirInsumoFab(p) {
    if (!(await confirmar('Excluir o produto "' + (p.fabricante || 'sem fabricante') + '"?', { titulo: 'Excluir produto', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirInsumoFab(p.id); toast('Produto excluído.', 'info'); clear(document.getElementById('prod-editor')); renderInsumoFabricantes(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ══════════ PRODUTOS (revenda) · Nível 1: Produto (identidade) ══════════
  function renderProdutosRev() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando produtos…'));
    catListarProdutosRev().then(itens => {
      clear(listBox);
      renderCrudList(listBox, {
        items: itens,
        busca: 'Pesquisar produto…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_produtos',
        emptyMsg: 'Nenhum produto cadastrado. Clique em "+ Cadastrar produto".',
        columns: [
          { label:'Produto', get:p => p.nome || '—' },
          { label:'Categoria', get:p => p.categoria || '—' },
          { label:'Subcategoria', get:p => p.subcategoria || '—' },
          { label:'Marca', get:p => p.marca || '—' },
        ],
        onEdit: p => abrirCadastroProdutoRev(p),
        onRemove: p => excluirProdutoRev(p),
      });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar os produtos (verifique conexão/login).')); });
  }

  function abrirCadastroProdutoRev(p) {
    const editando = !!p;
    const draft = editando
      ? { id: p.id, nome: p.nome || '', categoria: p.categoria || '', subcategoria: p.subcategoria || '', marca: p.marca || '', status: p.status || 'Ativo', observacoes: p.observacoes || '' }
      : { id: '', nome: '', categoria: '', subcategoria: '', marca: '', status: 'Ativo', observacoes: '' };
    const box = document.getElementById('prod-editor'); clear(box);
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar produto' : 'Cadastrar produto'));
    editor.appendChild(el('p', 'sub', 'Só a identidade geral. Apresentação, embalagem e fabricante ficam nos níveis seguintes.'));
    editor.appendChild(supCampoTexto('Nome do produto *', 'Ex.: Protetor solar facial', draft.nome, v => draft.nome = v));
    editor.appendChild(supCampoSelect('Categoria (tipo) *', PRODUTO_CATEGORIAS, draft.categoria, v => draft.categoria = v, '—'));
    const g = el('div', 'grid-2'); editor.appendChild(g);
    g.appendChild(supCampoTexto('Subcategoria', 'Opcional · ex.: Facial', draft.subcategoria, v => draft.subcategoria = v));
    g.appendChild(supCampoTexto('Marca', 'Opcional · ex.: La Roche', draft.marca, v => draft.marca = v));
    editor.appendChild(supCampoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));
    editor.appendChild(supActions(box, async salvar => {
      if (!draft.nome.trim()) { toast('Informe o nome do produto.', 'error'); return; }
      if (!draft.categoria) { toast('Selecione a categoria.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarProdutoRev(draft); else await catCadastrarProdutoRev(draft);
        toast(editando ? 'Produto atualizado.' : 'Produto cadastrado.', 'info');
        clear(box); renderProdutosRev();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    }));
    box.appendChild(editor);
  }

  async function excluirProdutoRev(p) {
    if (!(await confirmar('Excluir o produto "' + (p.nome || '') + '"? As apresentações e fabricantes ligados a ele também serão removidos.', { titulo: 'Excluir produto', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirProdutoRev(p.id); toast('Produto excluído.', 'info'); clear(document.getElementById('prod-editor')); renderProdutosRev(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ══════════ PRODUTOS (revenda) · Nível 2: Apresentação ══════════
  function resumoEspecProdutoRev(a) {
    const specs = [];
    if (a.apresentacao) specs.push(a.apresentacao);
    if (a.dose_valor !== '' && a.dose_valor != null) specs.push(a.dose_valor + (a.dose_unidade ? ' ' + a.dose_unidade : ''));
    if (a.volume_valor !== '' && a.volume_valor != null) specs.push(a.volume_valor + (a.volume_unidade ? ' ' + a.volume_unidade : ''));
    return specs.join(' · ') || '—';
  }
  function embalagemProdutoRev(a) {
    if (!a.tipo_embalagem) return '—';
    const qt = (a.quantidade_internas !== '' && a.quantidade_internas != null) ? ' ' + a.quantidade_internas + (a.unidade_interna ? ' ' + pluralUn(a.unidade_interna.toLowerCase(), a.quantidade_internas) : '') : '';
    return a.tipo_embalagem + qt;
  }
  function rotuloProdutoApres(a) {
    let s = a.produto_nome || '—';
    const esp = resumoEspecProdutoRev(a); if (esp !== '—') s += ' · ' + esp;
    const emb = embalagemProdutoRev(a); if (emb !== '—') s += ' · ' + emb;
    return s;
  }
  function renderProdutoApresentacoes() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando apresentações…'));
    catListarProdutoApresentacoes().then(itens => {
      clear(listBox);
      renderCrudList(listBox, {
        items: itens,
        busca: 'Pesquisar apresentação…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_produto_apresentacoes',
        emptyMsg: 'Nenhuma apresentação cadastrada. Clique em "+ Cadastrar apresentação".',
        columns: [
          { label:'Produto', get:a => a.produto_nome || '—' },
          { label:'Apresentação', get:a => resumoEspecProdutoRev(a) },
          { label:'Embalagem', get:a => embalagemProdutoRev(a) },
        ],
        onEdit: a => abrirCadastroProdutoApres(a),
        onRemove: a => excluirProdutoApres(a),
      });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar as apresentações (conexão/login).')); });
  }

  async function abrirCadastroProdutoApres(a) {
    const box = document.getElementById('prod-editor'); clear(box);
    box.appendChild(el('p', 'sub', 'Carregando…'));
    let produtosCache = [];
    try { produtosCache = await catListarProdutosRev(); }
    catch (e) { console.error(e); clear(box); box.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); return; }
    clear(box);
    const editando = !!a;
    const draft = editando ? Object.assign({}, a)
      : { id:'', produto_id:'', produto_nome:'', apresentacao:'', dose_valor:'', dose_unidade:'', volume_valor:'', volume_unidade:'', tipo_embalagem:'', quantidade_internas:'', unidade_interna:'', status:'Ativo', observacoes:'' };
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar apresentação' : 'Cadastrar apresentação'));
    editor.appendChild(el('p', 'sub', 'Forma, dose, volume e embalagem de um produto.'));

    // Produto vinculado.
    editor.appendChild(campoSelectBusca('Produto vinculado *', produtosCache.map(p => ({ value: p.id, label: p.nome + (p.categoria ? ' · ' + p.categoria : '') })), draft.produto_id, v => {
      draft.produto_id = v;
      const prod = produtosCache.find(x => String(x.id) === String(v));
      draft.produto_nome = prod ? prod.nome : '';
    }, { placeholder: 'Pesquisar produto…' }));

    editor.appendChild(supCampoTexto('Apresentação', 'Ex.: Creme, gel, cápsula', draft.apresentacao, v => draft.apresentacao = v));
    const gd = el('div', 'grid-2'); editor.appendChild(gd);
    gd.appendChild(supCampoTexto('Dose / concentração', 'Ex.: 500', draft.dose_valor, v => draft.dose_valor = v, 'number'));
    gd.appendChild(supCampoSelect('Unidade da dose', SUP_UNIDADES_COMPOSICAO, draft.dose_unidade, v => draft.dose_unidade = v, '—'));
    const gv = el('div', 'grid-2'); editor.appendChild(gv);
    gv.appendChild(supCampoTexto('Volume / capacidade', 'Ex.: 50', draft.volume_valor, v => draft.volume_valor = v, 'number'));
    gv.appendChild(supCampoSelect('Unidade', INSUMO_UNIDADES_VOLUME, draft.volume_unidade, v => draft.volume_unidade = v, '—'));

    // Embalagem.
    const eh = el('h2', null, 'Embalagem'); eh.style.fontSize = '16px'; eh.style.marginTop = '14px'; editor.appendChild(eh);
    editor.appendChild(supCampoSelect('Tipo de embalagem', INSUMO_TIPOS_EMBALAGEM, draft.tipo_embalagem, v => draft.tipo_embalagem = v, '—'));
    const g2 = el('div', 'grid-2'); editor.appendChild(g2);
    g2.appendChild(supCampoTexto('Qtd de unidades internas', 'Ex.: 1', draft.quantidade_internas, v => draft.quantidade_internas = v, 'number'));
    g2.appendChild(supCampoSelect('Unidade interna', INSUMO_UNIDADES_INTERNAS, draft.unidade_interna, v => draft.unidade_interna = v, '—'));

    editor.appendChild(supCampoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));
    editor.appendChild(supActions(box, async salvar => {
      if (!draft.produto_id) { toast('Selecione o produto.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarProdutoApres(draft); else await catCadastrarProdutoApres(draft);
        toast(editando ? 'Apresentação atualizada.' : 'Apresentação cadastrada.', 'info');
        clear(box); renderProdutoApresentacoes();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    }));
    box.appendChild(editor);
  }

  async function excluirProdutoApres(a) {
    if (!(await confirmar('Excluir esta apresentação de "' + (a.produto_nome || '') + '"? Os fabricantes ligados também serão removidos.', { titulo: 'Excluir apresentação', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirProdutoApres(a.id); toast('Apresentação excluída.', 'info'); clear(document.getElementById('prod-editor')); renderProdutoApresentacoes(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ══════════ PRODUTOS (revenda) · Nível 3: Fabricante ══════════
  function renderProdutoFabricantes() {
    clear(listBox);
    listBox.appendChild(el('p', 'sub', 'Carregando fabricantes…'));
    Promise.all([catListarProdutoFabricantes(), catListarProdutoApresentacoes()]).then(([itens, aps]) => {
      const mapAp = {}; aps.forEach(a => { mapAp[String(a.id)] = a; });
      clear(listBox);
      renderCrudList(listBox, {
        items: itens,
        busca: 'Pesquisar fabricante…', buscaSlot: buscaSlot,
        revisaoTabela: 'operacao_produto_fabricantes',
        emptyMsg: 'Nenhum fabricante cadastrado. Clique em "+ Cadastrar fabricante".',
        columns: [
          { label:'Apresentação', get:p => { const a = mapAp[String(p.apresentacao_id)]; return a ? rotuloProdutoApres(a) : '—'; } },
          { label:'Fabricante', get:p => p.fabricante || '⚠️ a validar' },
          { label:'Código', get:p => p.codigo_fabricante || '—' },
        ],
        onEdit: p => abrirCadastroProdutoFab(p),
        onRemove: p => excluirProdutoFab(p),
      });
      const trs = listBox.querySelectorAll('table.list tbody tr');
      itens.forEach((p, i) => { if (!p.fabricante && trs[i]) { const c = trs[i].children[1]; if (c) { c.style.color = 'var(--amber)'; c.style.fontWeight = '600'; } } });
    }).catch(e => { console.error(e); clear(listBox); listBox.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); });
  }

  async function abrirCadastroProdutoFab(p) {
    const box = document.getElementById('prod-editor'); clear(box);
    box.appendChild(el('p', 'sub', 'Carregando…'));
    let apsCache = [];
    try { apsCache = await catListarProdutoApresentacoes(); }
    catch (e) { console.error(e); clear(box); box.appendChild(el('p', 'empty', 'Não foi possível carregar (conexão/login).')); return; }
    clear(box);
    const editando = !!p;
    const draft = editando ? Object.assign({}, p)
      : { id:'', apresentacao_id:'', fabricante:'', codigo_fabricante:'', ean_gtin:'', registro_anvisa:'', status:'Ativo', observacoes:'' };
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar fabricante' : 'Cadastrar fabricante'));
    editor.appendChild(el('p', 'sub', 'A marca comercial de uma apresentação de produto (ex.: Protetor FPS 50 — La Roche).'));

    editor.appendChild(campoSelectBusca('Apresentação vinculada *', apsCache.map(a => ({ value: a.id, label: rotuloProdutoApres(a) })), draft.apresentacao_id, v => draft.apresentacao_id = v, { placeholder: 'Pesquisar apresentação…' }));

    editor.appendChild(supCampoTexto('Fabricante / marca *', 'Ex.: La Roche, Vichy', draft.fabricante, v => draft.fabricante = v));
    const gf = el('div', 'grid-2'); editor.appendChild(gf);
    gf.appendChild(supCampoTexto('Código do fabricante', 'Opcional', draft.codigo_fabricante, v => draft.codigo_fabricante = v));
    gf.appendChild(supCampoTexto('EAN / GTIN', 'Opcional', draft.ean_gtin, v => draft.ean_gtin = v));
    editor.appendChild(supCampoTexto('Registro Anvisa', 'Opcional, quando aplicável', draft.registro_anvisa, v => draft.registro_anvisa = v));
    editor.appendChild(supCampoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));
    editor.appendChild(supActions(box, async salvar => {
      if (!draft.apresentacao_id) { toast('Selecione a apresentação.', 'error'); return; }
      if (!draft.fabricante.trim()) { toast('Informe o fabricante/marca.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarProdutoFab(draft); else await catCadastrarProdutoFab(draft);
        toast(editando ? 'Fabricante atualizado.' : 'Fabricante cadastrado.', 'info');
        clear(box); renderProdutoFabricantes();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    }));
    box.appendChild(editor);
  }

  async function excluirProdutoFab(p) {
    if (!(await confirmar('Excluir o fabricante "' + (p.fabricante || 'sem fabricante') + '"?', { titulo: 'Excluir fabricante', okLabel: 'Excluir', perigo: true }))) return;
    try { await catExcluirProdutoFab(p.id); toast('Fabricante excluído.', 'info'); clear(document.getElementById('prod-editor')); renderProdutoFabricantes(); }
    catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // Tira o produto da visualização (state.produtos) e salva. Usado tanto para
  // limpar itens já removidos do estoque ("fantasmas") quanto após excluir de vez.
  function removerProdutoDaLista(p, msgOk) {
    state.produtos = state.produtos.filter(x => String(x.id) !== String(p.id)); excluirProdutoItem(p.id);
    // Grava JÁ, driblando o guard de "alterações pendentes" — remover um item de
    // teste é uma ação deliberada e precisa sumir de vez (não pode voltar no reload).
    _salvandoConfig = true; persistDireto(); _salvandoConfig = false;
    configDirty = false; atualizarBarraSalvar();   // tudo salvo → some a barra de pendências
    toast(msgOk || 'Removido da precificação.', 'info');
    clear(document.getElementById('prod-editor')); pintarSubNav(); pintarNivelNav(); pintarAcoes(); renderLista();
  }

  async function excluirPrincipio(p) {
    // Item já removido do estoque (fantasma) → só tira da visualização, sem ir ao banco.
    if (p.removidoDoEstoque) {
      if (!(await confirmar('Remover "' + (p.nome || 'este item') + '" da precificação? Ele já foi removido do estoque.', { titulo: 'Remover da precificação', okLabel: 'Remover', perigo: true }))) return;
      removerProdutoDaLista(p); return;
    }
    const nome = p.nome || 'este princípio ativo';
    let nLotes = 0;
    try { nLotes = await catContarEstoquePrincipio(p.id); } catch (e) { console.error(e); }
    const msg = nLotes > 0
      ? '⚠️ "' + nome + '" tem ' + nLotes + ' lote(s) de estoque cadastrados. Excluir vai apagar TAMBÉM todo esse estoque e o histórico de saídas no painel de Estoque. Deseja continuar?'
      : 'Excluir "' + nome + '" do catálogo? Isso remove o cadastro em toda a operação.';
    if (!(await confirmar(msg, { titulo: 'Excluir princípio ativo', okLabel: nLotes > 0 ? 'Excluir tudo' : 'Excluir', perigo: true }))) return;
    try {
      await catExcluirPrincipio(p.id);
      state.produtos = state.produtos.filter(x => String(x.id) !== String(p.id)); excluirProdutoItem(p.id);   // some de vez (não vira fantasma)
      await sincronizarProdutosComEstoque();
      toast('Princípio ativo excluído.', 'info');
      clear(document.getElementById('prod-editor')); pintarSubNav(); pintarNivelNav(); pintarAcoes(); renderLista();
    } catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  // ── Cadastro simples de Suplemento / Insumo ─────────────────────────────────
  async function abrirCadastroGeral(prod, categoria) {
    const editando = !!prod;
    let draft = { id:'', nome:'', categoria: editando ? normalizarSubarea(prod.categoria) : categoria, unidade_medida:'un', estoque_minimo:'', status:'Ativo' };
    const box = document.getElementById('prod-editor'); clear(box);
    if (editando) {
      box.appendChild(el('p', 'sub', 'Carregando cadastro…'));
      try {
        const row = await catBuscarProdutoGeral(prod.id);
        if (row) draft = { id: row.id, nome: row.nome || '', categoria: normalizarSubarea(row.categoria), unidade_medida: row.unidade_medida || 'un', estoque_minimo: (row.estoque_minimo == null ? '' : row.estoque_minimo), status: row.status || 'Ativo' };
      } catch (e) { console.error(e); toast('Erro ao carregar: ' + (e.message || e), 'error'); clear(box); return; }
      clear(box);
    }
    const singular = draft.categoria === 'Suplementos' ? 'suplemento' : 'insumo';
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, (editando ? 'Editar ' : 'Cadastrar ') + singular));
    editor.appendChild(el('p', 'sub', 'Vai para o catálogo compartilhado — o estoque usa os mesmos dados.'));

    const fNome = el('div', 'field'); fNome.appendChild(el('label', 'field-label', 'Nome *'));
    const iNome = el('input', 'input'); iNome.type = 'text'; iNome.placeholder = draft.categoria === 'Suplementos' ? 'Ex.: Creatina' : 'Ex.: Seringa 3 mL'; iNome.value = draft.nome;
    iNome.addEventListener('input', () => draft.nome = iNome.value); fNome.appendChild(iNome); editor.appendChild(fNome);

    const g = el('div', 'grid-2'); editor.appendChild(g);
    const fUn = el('div', 'field'); fUn.appendChild(el('label', 'field-label', 'Unidade'));
    const selUn = el('select', 'input'); UNIDADES_MEDIDA.forEach(u => { const o = el('option', null, u); o.value = u; if (u === draft.unidade_medida) o.selected = true; selUn.appendChild(o); });
    selUn.addEventListener('change', () => draft.unidade_medida = selUn.value); fUn.appendChild(selUn); g.appendChild(fUn);
    const fMin = el('div', 'field'); fMin.appendChild(el('label', 'field-label', 'Estoque mínimo'));
    const iMin = el('input', 'input'); iMin.type = 'number'; iMin.min = '0'; iMin.step = 'any'; iMin.value = draft.estoque_minimo; iMin.placeholder = '0';
    iMin.addEventListener('input', () => draft.estoque_minimo = iMin.value); fMin.appendChild(iMin); g.appendChild(fMin);

    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', async () => {
      if (!draft.nome.trim()) { toast('Informe o nome.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarProdutoGeral(draft); else await catCadastrarProdutoGeral(draft);
        await sincronizarProdutosComEstoque();
        toast(editando ? 'Item atualizado.' : 'Item cadastrado.', 'info');
        clear(box); pintarSubNav(); pintarNivelNav(); pintarAcoes(); renderLista();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    box.appendChild(editor);
  }

  async function excluirGeral(p) {
    // Item já removido do estoque (fantasma) → só tira da visualização, sem ir ao banco.
    if (p.removidoDoEstoque) {
      if (!(await confirmar('Remover "' + (p.nome || 'este item') + '" da precificação? Ele já foi removido do estoque.', { titulo: 'Remover da precificação', okLabel: 'Remover', perigo: true }))) return;
      removerProdutoDaLista(p); return;
    }
    if (!(await confirmar('Excluir "' + (p.nome || 'este item') + '" do catálogo? Isso remove também do estoque.', { titulo: 'Excluir item', okLabel: 'Excluir', perigo: true }))) return;
    try {
      await catExcluirPrincipio(p.id);   // mesma tabela (operacao_mounjaro_produtos)
      state.produtos = state.produtos.filter(x => String(x.id) !== String(p.id)); excluirProdutoItem(p.id);   // some de vez (não vira fantasma)
      await sincronizarProdutosComEstoque();
      toast('Item excluído.', 'info');
      clear(document.getElementById('prod-editor')); pintarSubNav(); pintarNivelNav(); pintarAcoes(); renderLista();
    } catch (e) { console.error(e); toast('Erro ao excluir: ' + (e.message || e), 'error'); }
  }

  async function abrirCadastroPrincipio(prod) {
    const editando = !!prod;
    let draft = { id:'', principio_ativo:'', classe_terapeutica:'', subclasse:'', mecanismo_acao:'', controle_regulatorio:'', observacoes:'', status:'Ativo' };
    const box = document.getElementById('prod-editor'); clear(box);
    if (editando) {
      box.appendChild(el('p', 'sub', 'Carregando cadastro…'));
      try {
        const row = await catBuscarPrincipio(prod.id);
        if (row) draft = {
          id: row.id, principio_ativo: row.principio_ativo || row.nome || '',
          classe_terapeutica: row.classe_terapeutica || '', subclasse: row.subclasse || '',
          mecanismo_acao: row.mecanismo_acao || '', controle_regulatorio: row.controle_regulatorio || '',
          observacoes: row.observacoes || '', status: row.status || 'Ativo',
        };
      } catch (e) { console.error(e); toast('Erro ao carregar: ' + (e.message || e), 'error'); clear(box); return; }
      clear(box);
    }
    const editor = el('div', 'card'); editor.style.marginTop = '14px'; editor.style.background = '#fff';
    editor.appendChild(el('h2', null, editando ? 'Editar princípio ativo' : 'Cadastrar princípio ativo'));
    editor.appendChild(el('p', 'sub', 'Catálogo compartilhado — o estoque usa os mesmos dados.'));

    editor.appendChild(campoTexto('Nome do princípio ativo *', 'Ex.: Cloridrato de duloxetina', draft.principio_ativo, v => draft.principio_ativo = v));
    const g = el('div', 'grid-2'); editor.appendChild(g);
    let subSel;
    const classe = campoSelect('Classe terapêutica *', classesTerapeuticasAll(), draft.classe_terapeutica, v => {
      draft.classe_terapeutica = v; draft.subclasse = '';
      if (subSel) preencherSelect(subSel, subclassesDe(v), '');
    }, { permitirNovo: true, onNovo: v => _addExtra('classe', v) });
    g.appendChild(classe.wrap);
    const sub = campoSelect('Subclasse *', subclassesDe(draft.classe_terapeutica), draft.subclasse, v => draft.subclasse = v,
      { permitirNovo: true, onNovo: v => _addExtra('subclasse', v, draft.classe_terapeutica) });
    subSel = sub.sel; g.appendChild(sub.wrap);
    editor.appendChild(campoTexto('Mecanismo de ação', 'Opcional', draft.mecanismo_acao, v => draft.mecanismo_acao = v));
    const g2 = el('div', 'grid-2'); editor.appendChild(g2);
    g2.appendChild(campoSelect('Controle regulatório *', controlesRegulatoriosAll(), draft.controle_regulatorio, v => draft.controle_regulatorio = v,
      { permitirNovo: true, onNovo: v => _addExtra('controle', v) }).wrap);
    editor.appendChild(campoTexto('Observações', 'Opcional', draft.observacoes, v => draft.observacoes = v));

    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', async () => {
      if (!draft.principio_ativo.trim()) { toast('Informe o nome do princípio ativo.', 'error'); return; }
      if (!draft.classe_terapeutica || !draft.subclasse || !draft.controle_regulatorio) { toast('Preencha classe, subclasse e controle regulatório.', 'error'); return; }
      salvar.disabled = true; salvar.textContent = 'Salvando…';
      try {
        if (editando) await catAtualizarPrincipio(draft); else await catCadastrarPrincipio(draft);
        await sincronizarProdutosComEstoque();
        toast(editando ? 'Princípio ativo atualizado.' : 'Princípio ativo cadastrado.', 'info');
        clear(box); pintarSubNav(); pintarNivelNav(); pintarAcoes(); renderLista();
      } catch (e) { console.error(e); toast('Erro: ' + (e.message || e), 'error'); salvar.disabled = false; salvar.textContent = 'Salvar'; }
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    box.appendChild(editor);

    function campoTexto(label, ph, valor, onInput) {
      const f = el('div', 'field'); f.appendChild(el('label', 'field-label', label));
      const i = el('input', 'input'); i.type = 'text'; i.placeholder = ph || ''; i.value = valor || '';
      i.addEventListener('input', () => onInput(i.value)); f.appendChild(i); return f;
    }
    function campoSelect(label, opcoes, valor, onChange, extraOpts) {
      const wrap = el('div', 'field'); wrap.appendChild(el('label', 'field-label', label));
      const sel = comboBusca(opcoes, valor, onChange, Object.assign({ mostrarVazio: true }, extraOpts || {}));   // combo com busca; injeta valor fora-da-lista sozinho
      wrap.appendChild(sel);
      return { wrap, sel };
    }
    function preencherSelect(sel, opcoes, valor) { if (sel && sel._setOpcoes) sel._setOpcoes(opcoes, valor); }   // repopula (ex.: subclasse ao trocar a classe)
  }

  // Mostra o que já está persistido de imediato e sincroniza com o estoque em
  // silêncio (sem o texto "Sincronizando…" que piscava acima de "O que cadastrar").
  pintarSubNav(); pintarHeader(); pintarNivelNav(); pintarAcoes(); renderLista();
  sincronizarProdutosComEstoque()
    .then(() => { clear(statusBox); pintarSubNav(); pintarNivelNav(); pintarAcoes(); renderLista(); })
    .catch(err => {
      console.error(err);
      clear(statusBox);
      const aviso = el('div', 'avisos');
      aviso.appendChild(el('div', 'avisos-titulo', 'Sem conexão com o estoque'));
      aviso.appendChild(el('div', 'avisos-item', 'Mostrando a última sincronização. Os produtos aparecem assim que o estoque voltar.'));
      statusBox.appendChild(aviso);
      pintarSubNav(); pintarNivelNav(); pintarAcoes(); renderLista();
    });
}

function renderCustosVariaveis(root) {
  const cv = state.custosVariaveis;

  // Bloco 2 — Maquinetas / Taxa do cartão (lista)
  const c2 = el('div', 'card');
  cardHeaderAcao(c2, 'Maquinetas / Taxa do cartão', 'Cadastre cada operadora com seus percentuais de débito, crédito à vista e parcelado.', '+ Nova maquineta', () => abrirEditorMaquineta(null));
  const maqBox = el('div'); c2.appendChild(maqBox);
  root.appendChild(c2);

  function resumoMaq(m) {
    const p = [];
    if (m.debito !== '' && m.debito != null) p.push('déb ' + m.debito + '%');
    if (m.creditoVista !== '' && m.creditoVista != null) p.push('créd ' + m.creditoVista + '%');
    return p.join(' · ') || '—';
  }
  function renderMaquinetas() {
    clear(maqBox);
    renderCrudList(maqBox, {
      items: cv.maquinetas,
      emptyMsg: 'Nenhuma maquineta cadastrada. Clique em "+ Nova maquineta".',
      columns: [
        { label:'Operadora', get:m => m.nome || '(sem nome)' },
        { label:'Débito / Crédito', get:resumoMaq },
        { label:'Faixas parceladas', get:m => String((m.parcelas || []).length) },
      ],
      onEdit: m => abrirEditorMaquineta(m),   // lápis → editar (o Excluir fica dentro)
    });
  }
  renderMaquinetas();

  // Editor da maquineta num POP-UP. Salva só ao clicar "Salvar" (fica salva na hora).
  function abrirEditorMaquineta(maq) {
    const isNew = !maq;
    const draft = isNew ? { id: Store.uid(), nome:'', debito:'', creditoVista:'', parcelas:[] } : JSON.parse(JSON.stringify(maq));
    const box = montarEditorModal('maq-editor'); clear(box);
    const editor = el('div', 'card');
    editor.appendChild(el('h2', null, isNew ? 'Nova maquineta' : 'Editar maquineta'));
    editor.appendChild(el('p', 'sub', 'Percentuais de débito, crédito à vista e parcelado.'));
    renderForm(editor, [
      { key:'nome', label:'Nome da operadora', type:'text' },
      { key:'debito', label:'Débito', type:'percent' },
      { key:'creditoVista', label:'Crédito à vista', type:'percent' },
    ], draft, null, 'grid-3');
    editor.appendChild(el('label', 'field-label', 'Crédito parcelado'));
    const parcBox = el('div'); editor.appendChild(parcBox);
    const addParc = el('button', 'btn btn-ghost', '＋ Adicionar faixa'); addParc.style.marginTop = '6px';
    addParc.addEventListener('click', () => { draft.parcelas.push({ id: Store.uid(), de:'', ate:'', taxa:'' }); renderParcelas(); });
    editor.appendChild(addParc);
    function renderParcelas() {
      clear(parcBox);
      if (!draft.parcelas.length) { parcBox.appendChild(el('p', 'sub', 'Nenhuma faixa cadastrada.')); return; }
      draft.parcelas.forEach(parc => {
        const row = el('div', 'grid-3'); row.style.marginBottom = '8px'; row.style.alignItems = 'center';
        const de = el('input', 'input'); de.type = 'number'; de.min = '0'; de.step = 'any'; de.placeholder = 'De'; de.value = parc.de != null ? parc.de : '';
        de.addEventListener('input', () => { parc.de = de.value; });
        const ate = el('input', 'input'); ate.type = 'number'; ate.min = '0'; ate.step = 'any'; ate.placeholder = 'Até'; ate.value = parc.ate != null ? parc.ate : '';
        ate.addEventListener('input', () => { parc.ate = ate.value; });
        const wrap = el('div', 'input-wrap');
        const taxa = el('input', 'input has-right'); taxa.type = 'number'; taxa.min = '0'; taxa.step = 'any'; taxa.placeholder = 'Taxa'; taxa.value = parc.taxa != null ? parc.taxa : '';
        taxa.addEventListener('input', () => { parc.taxa = taxa.value; });
        wrap.appendChild(taxa); wrap.appendChild(el('span', 'affix right', '%'));
        const rm = el('button', 'btn btn-danger', '×');
        rm.addEventListener('click', () => { draft.parcelas = draft.parcelas.filter(x => x.id !== parc.id); renderParcelas(); });
        const actionsWrap = el('div'); actionsWrap.style.display = 'flex'; actionsWrap.style.gap = '6px';
        actionsWrap.appendChild(wrap); actionsWrap.appendChild(rm);
        row.appendChild(de); row.appendChild(ate); row.appendChild(actionsWrap);
        parcBox.appendChild(row);
      });
    }
    renderParcelas();
    const acoes = el('div', 'modal-actions');
    if (!isNew) {
      const excluir = el('button', 'btn btn-danger', 'Excluir'); excluir.style.marginRight = 'auto';
      excluir.addEventListener('click', () => { cv.maquinetas = cv.maquinetas.filter(x => x.id !== draft.id); _deleteRow(TAB_MAQ, draft.id); clear(box); renderMaquinetas(); toast('Maquineta excluída.', 'info'); });
      acoes.appendChild(excluir);
    }
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', () => {
      if (!String(draft.nome || '').trim()) { toast('Dê um nome à maquineta.', 'error'); return; }
      if (isNew) cv.maquinetas.push(draft);
      else { const i = cv.maquinetas.findIndex(x => x.id === draft.id); if (i >= 0) cv.maquinetas[i] = draft; }
      salvarMaqItem(draft);   // grava só este item na tabela (item por item)
      clear(box); renderMaquinetas(); toast('Maquineta salva.', 'info');
    });
    acoes.appendChild(cancelar); acoes.appendChild(salvar);
    editor.appendChild(acoes);
    box.appendChild(editor);
  }

  // Bloco 3 — Impostos (lista + pop-up)
  const c3 = el('div', 'card');
  cardHeaderAcao(c3, 'Impostos', 'Quando aplicável (ex.: Simples Nacional).', '+ Novo imposto', () => abrirEditorImposto(null));
  const impBox = el('div'); c3.appendChild(impBox);
  root.appendChild(c3);

  function renderImpostos() {
    clear(impBox);
    renderCrudList(impBox, {
      items: cv.impostos,
      emptyMsg: 'Nenhum imposto cadastrado. Clique em "+ Novo imposto".',
      columns: [
        { label:'Nome', get:i => i.nome || '(sem nome)' },
        { label:'Área', get:i => i.area || '-' },
        { label:'Percentual', get:i => (i.percentual !== '' && i.percentual != null) ? i.percentual + '%' : '-' },
      ],
      onEdit: i => abrirEditorImposto(i),
    });
  }
  renderImpostos();

  function abrirEditorImposto(imp) {
    const isNew = !imp;
    const draft = isNew ? { id: Store.uid(), nome:'', area:'', percentual:'' } : JSON.parse(JSON.stringify(imp));
    const box = montarEditorModal('imp-editor'); clear(box);
    const editor = el('div', 'card');
    editor.appendChild(el('h2', null, isNew ? 'Novo imposto' : 'Editar imposto'));
    renderForm(editor, [
      { key:'nome', label:'Nome', type:'text' },
      { key:'area', label:'Área', type:'select', options: [''].concat(AREAS_COMISSAO) },
      { key:'percentual', label:'Percentual', type:'percent' },
    ], draft, null, 'grid-2');
    const acoes = el('div', 'modal-actions');
    if (!isNew) { const excluir = el('button', 'btn btn-danger', 'Excluir'); excluir.style.marginRight = 'auto'; excluir.addEventListener('click', () => { cv.impostos = cv.impostos.filter(x => x.id !== draft.id); _deleteRow(TAB_IMP, draft.id); clear(box); renderImpostos(); toast('Imposto excluído.', 'info'); }); acoes.appendChild(excluir); }
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', () => {
      if (!String(draft.nome || '').trim()) { toast('Dê um nome ao imposto.', 'error'); return; }
      if (isNew) cv.impostos.push(draft); else { const i = cv.impostos.findIndex(x => x.id === draft.id); if (i >= 0) cv.impostos[i] = draft; }
      salvarImpItem(draft); clear(box); renderImpostos(); toast('Imposto salvo.', 'info');
    });
    acoes.appendChild(cancelar); acoes.appendChild(salvar);
    editor.appendChild(acoes); box.appendChild(editor);
  }

  // Bloco 3b (Comissões por área): regra global, marcada no serviço (comissoesAreaIds).
  // Substitui o caminho por profissional. impostoComissao faz gross-up (o preço cobre a
  // comissão + o imposto dela). Config-backed (sem tabela própria), como pessoas_indiretas.
  const AREAS_COMISSAO = ['Consulta', 'Cirurgia', 'Procedimento', 'Protocolo', 'Acompanhamento', 'Farmácia', 'Produtos'];
  const FORMAS_COMISSAO = [{ value: 'percentualVenda', label: '% da venda' }, { value: 'fixo', label: 'R$ fixo' }];
  if (!Array.isArray(cv.comissoes)) cv.comissoes = [];
  const c5 = el('div', 'card');
  cardHeaderAcao(c5, 'Comissões (por área)', 'Regra única aplicada a todos os serviços da área marcados com ela (substitui a comissão por profissional).', '+ Nova comissão', () => abrirEditorComissaoArea(null));
  const comBox = el('div'); c5.appendChild(comBox);
  root.appendChild(c5);

  function valorRegraArea(r) {
    if (r.valor === '' || r.valor == null) return '(sem valor)';
    return r.forma === 'fixo' ? money(r.valor) : (num(r.valor) + '% da venda');
  }
  function renderComissoesArea() {
    clear(comBox);
    renderCrudList(comBox, {
      items: cv.comissoes,
      emptyMsg: 'Nenhuma comissão por área cadastrada. Clique em "+ Nova comissão".',
      columns: [
        { label: 'Regra', get: r => (r.area || '(sem área)') + ': ' + valorRegraArea(r) },
        { label: 'Considera na precificação?', get: r => r.considerarPrecificacao === 'nao' ? 'Não' : 'Sim' },
      ],
      onEdit: r => abrirEditorComissaoArea(r),
    });
  }
  renderComissoesArea();

  function abrirEditorComissaoArea(regra) {
    const isNew = !regra;
    const draft = isNew
      ? { id: Store.uid(), area: '', forma: 'percentualVenda', valor: '', impostoComissao: 0, considerarPrecificacao: 'sim' }
      : JSON.parse(JSON.stringify(regra));
    const box = montarEditorModal('com-area-editor');
    function render() {
      clear(box);
      const editor = el('div', 'card');
      editor.appendChild(el('h2', null, isNew ? 'Nova comissão por área' : 'Editar comissão por área'));
      renderForm(editor, [
        { key: 'area', label: 'Área', type: 'select', options: AREAS_COMISSAO },
        { key: 'forma', label: 'Forma', type: 'select', options: FORMAS_COMISSAO, mostrarVazio: false },
      ], draft, (function () { const antes = draft.forma; return () => { if (draft.forma !== antes) render(); }; })(), 'grid-2');
      renderForm(editor, [
        { key: 'valor', label: 'Valor', type: draft.forma === 'fixo' ? 'money' : 'percent' },
        { key: 'impostoComissao', label: 'Imposto sobre a comissão', type: 'percent' },
        { key: 'considerarPrecificacao', label: 'Considera na precificação?', options: [{ value: 'sim', label: 'Sim' }, { value: 'nao', label: 'Não' }], type: 'select', mostrarVazio: false },
      ], draft, null, 'grid-3');
      const acoes = el('div', 'modal-actions');
      if (!isNew) {
        const excluir = el('button', 'btn btn-danger', 'Excluir'); excluir.style.marginRight = 'auto';
        excluir.addEventListener('click', () => { cv.comissoes = cv.comissoes.filter(x => x.id !== draft.id); salvarComissoesArea(); clear(box); renderComissoesArea(); toast('Comissão excluída.', 'info'); });
        acoes.appendChild(excluir);
      }
      const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
      const salvar = el('button', 'btn btn-primary', 'Salvar');
      salvar.addEventListener('click', () => {
        if (!String(draft.area || '').trim()) { toast('Escolha uma área.', 'error'); return; }
        if (isNew) cv.comissoes.push(draft); else { const i = cv.comissoes.findIndex(x => x.id === draft.id); if (i >= 0) cv.comissoes[i] = draft; }
        salvarComissoesArea(); clear(box); renderComissoesArea(); toast('Comissão salva.', 'info');
      });
      acoes.appendChild(cancelar); acoes.appendChild(salvar);
      editor.appendChild(acoes); box.appendChild(editor);
    }
    render();
  }

  // Bloco 3c (Gratificações por área): igual à comissão, porém SEM imposto (sem gross-up).
  if (!Array.isArray(cv.gratificacoes)) cv.gratificacoes = [];
  const c6 = el('div', 'card');
  cardHeaderAcao(c6, 'Gratificações (por área)', 'Regra única aplicada a todos os serviços da área marcados com ela (sem gross-up de imposto).', '+ Nova gratificação', () => abrirEditorGratificacaoArea(null));
  const gratBox = el('div'); c6.appendChild(gratBox);
  root.appendChild(c6);

  function renderGratificacoesArea() {
    clear(gratBox);
    renderCrudList(gratBox, {
      items: cv.gratificacoes,
      emptyMsg: 'Nenhuma gratificação por área cadastrada. Clique em "+ Nova gratificação".',
      columns: [
        { label: 'Regra', get: r => (r.area || '(sem área)') + ': ' + valorRegraArea(r) },
        { label: 'Considera na precificação?', get: r => r.considerarPrecificacao === 'nao' ? 'Não' : 'Sim' },
      ],
      onEdit: r => abrirEditorGratificacaoArea(r),
    });
  }
  renderGratificacoesArea();

  function abrirEditorGratificacaoArea(regra) {
    const isNew = !regra;
    const draft = isNew
      ? { id: Store.uid(), area: '', forma: 'percentualVenda', valor: '', considerarPrecificacao: 'sim' }
      : JSON.parse(JSON.stringify(regra));
    const box = montarEditorModal('grat-area-editor');
    function render() {
      clear(box);
      const editor = el('div', 'card');
      editor.appendChild(el('h2', null, isNew ? 'Nova gratificação por área' : 'Editar gratificação por área'));
      renderForm(editor, [
        { key: 'area', label: 'Área', type: 'select', options: AREAS_COMISSAO },
        { key: 'forma', label: 'Forma', type: 'select', options: FORMAS_COMISSAO, mostrarVazio: false },
      ], draft, (function () { const antes = draft.forma; return () => { if (draft.forma !== antes) render(); }; })(), 'grid-2');
      renderForm(editor, [
        { key: 'valor', label: 'Valor', type: draft.forma === 'fixo' ? 'money' : 'percent' },
        { key: 'considerarPrecificacao', label: 'Considera na precificação?', options: [{ value: 'sim', label: 'Sim' }, { value: 'nao', label: 'Não' }], type: 'select', mostrarVazio: false },
      ], draft, null, 'grid-2');
      const acoes = el('div', 'modal-actions');
      if (!isNew) {
        const excluir = el('button', 'btn btn-danger', 'Excluir'); excluir.style.marginRight = 'auto';
        excluir.addEventListener('click', () => { cv.gratificacoes = cv.gratificacoes.filter(x => x.id !== draft.id); salvarGratificacoesArea(); clear(box); renderGratificacoesArea(); toast('Gratificação excluída.', 'info'); });
        acoes.appendChild(excluir);
      }
      const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
      const salvar = el('button', 'btn btn-primary', 'Salvar');
      salvar.addEventListener('click', () => {
        if (!String(draft.area || '').trim()) { toast('Escolha uma área.', 'error'); return; }
        if (isNew) cv.gratificacoes.push(draft); else { const i = cv.gratificacoes.findIndex(x => x.id === draft.id); if (i >= 0) cv.gratificacoes[i] = draft; }
        salvarGratificacoesArea(); clear(box); renderGratificacoesArea(); toast('Gratificação salva.', 'info');
      });
      acoes.appendChild(cancelar); acoes.appendChild(salvar);
      editor.appendChild(acoes); box.appendChild(editor);
    }
    render();
  }

  // Bloco 4 — Outros custos variáveis (lista + pop-up)
  if (!Array.isArray(cv.outros)) cv.outros = [];
  const c4 = el('div', 'card');
  cardHeaderAcao(c4, 'Outros custos variáveis', 'Cashback, comissão de indicação, royalties, bonificações. Marque no serviço quais se aplicam.', '+ Novo custo', () => abrirEditorOutro(null));
  const outBox = el('div'); c4.appendChild(outBox);
  root.appendChild(c4);

  function valorOutro(o) {
    if (o.valor === '' || o.valor == null) return '—';
    return o.tipo === 'fixo' ? money(o.valor) : (o.valor + '%');
  }
  function renderOutros() {
    clear(outBox);
    renderCrudList(outBox, {
      items: cv.outros,
      emptyMsg: 'Nada cadastrado. Clique em "+ Novo custo".',
      columns: [
        { label:'Nome', get:o => o.nome || '(sem nome)' },
        { label:'Tipo', get:o => o.tipo === 'fixo' ? 'Valor fixo' : 'Percentual' },
        { label:'Valor', get:valorOutro },
      ],
      onEdit: o => abrirEditorOutro(o),
    });
  }
  renderOutros();

  function abrirEditorOutro(o) {
    const isNew = !o;
    const draft = isNew ? { id: Store.uid(), nome:'', tipo:'percentual', valor:'' } : JSON.parse(JSON.stringify(o));
    const box = montarEditorModal('outro-editor');
    function render() {
      clear(box);
      const editor = el('div', 'card');
      editor.appendChild(el('h2', null, isNew ? 'Novo custo variável' : 'Editar custo variável'));
      renderForm(editor, [
        { key:'nome', label:'Nome', type:'text' },
        { key:'tipo', label:'Tipo', type:'select', options:[{ value:'percentual', label:'Percentual (%)' }, { value:'fixo', label:'Valor fixo (R$)' }] },
        { key:'valor', label:'Valor', type: draft.tipo === 'fixo' ? 'money' : 'percent' },
      ], draft, (function () { const antes = draft.tipo; return () => { if (draft.tipo !== antes) render(); }; })(), 'grid-3');
      const acoes = el('div', 'modal-actions');
      if (!isNew) { const excluir = el('button', 'btn btn-danger', 'Excluir'); excluir.style.marginRight = 'auto'; excluir.addEventListener('click', () => { cv.outros = cv.outros.filter(x => x.id !== draft.id); _deleteRow(TAB_OUTROS, draft.id); clear(box); renderOutros(); toast('Custo excluído.', 'info'); }); acoes.appendChild(excluir); }
      const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
      const salvar = el('button', 'btn btn-primary', 'Salvar');
      salvar.addEventListener('click', () => {
        if (!String(draft.nome || '').trim()) { toast('Dê um nome ao custo.', 'error'); return; }
        if (isNew) cv.outros.push(draft); else { const i = cv.outros.findIndex(x => x.id === draft.id); if (i >= 0) cv.outros[i] = draft; }
        salvarOutroItem(draft); clear(box); renderOutros(); toast('Custo salvo.', 'info');
      });
      acoes.appendChild(cancelar); acoes.appendChild(salvar);
      editor.appendChild(acoes); box.appendChild(editor);
    }
    render();
  }
}

// Transforma um "editor box" (por id) num POP-UP: o formulário aparece num modal
// central em vez de descer no fim da página. Os editores continuam usando
// getElementById(id) + append/clear normalmente — um MutationObserver mostra/
// esconde o modal sozinho (vazio = escondido; com conteúdo = aberto).
function montarEditorModal(id) {
  const antigo = document.getElementById(id);
  if (antigo) {
    const m = antigo.closest('.modal-editor');
    if (m) { if (m._obs) m._obs.disconnect(); if (m._onEsc) document.removeEventListener('keydown', m._onEsc); m.remove(); }
    else antigo.remove();
  }
  const modal = el('div', 'modal modal-editor'); modal.hidden = true;
  const backdrop = el('div', 'modal-backdrop');
  const card = el('div', 'modal-card'); card.id = id;
  card.style.cssText = 'width:min(94vw,620px); max-height:88vh; overflow-y:auto; text-align:left;';
  modal.appendChild(backdrop); modal.appendChild(card);
  document.body.appendChild(modal);
  const fechar = () => clear(card);
  backdrop.addEventListener('click', fechar);
  const onEsc = e => { if (e.key === 'Escape' && !modal.hidden) fechar(); };
  document.addEventListener('keydown', onEsc);
  const obs = new MutationObserver(() => { modal.hidden = card.childElementCount === 0; });
  obs.observe(card, { childList: true });
  modal._obs = obs; modal._onEsc = onEsc;
  return card;
}

// Cabeçalho de card com o botão de ação à DIREITA, na mesma linha do título.
function cardHeaderAcao(card, titulo, descricao, btnLabel, onAdd) {
  const head = el('div', 'card-head');
  const txt = el('div'); txt.style.minWidth = '0';
  txt.appendChild(el('h2', null, titulo));
  if (descricao) txt.appendChild(el('p', 'sub', descricao));
  head.appendChild(txt);
  if (btnLabel) {
    const b = el('button', 'btn btn-primary', btnLabel); b.style.flex = 'none';
    b.addEventListener('click', onAdd);
    head.appendChild(b);
  }
  card.appendChild(head);
}

function renderServicos(root, filtro) {
  // filtro: 'Consulta' → só consultas; 'Procedimento' → todo o resto (lossless,
  // nenhum serviço fica escondido); undefined → todos.
  const ehConsulta = filtro === 'Consulta';
  const ehCirurgia = filtro === 'Cirurgia';
  const ehFem = ehConsulta || ehCirurgia;   // "Nova" (fem.) vs "Novo" (masc.)
  const tituloBloco = ehConsulta ? 'Consultas' : ehCirurgia ? 'Cirurgias' : filtro === 'Procedimento' ? 'Procedimentos' : 'Serviços';
  const singular = ehConsulta ? 'consulta' : ehCirurgia ? 'cirurgia' : filtro === 'Procedimento' ? 'procedimento' : 'serviço';
  const descricao = ehConsulta
    ? 'Atendimentos de consulta e retorno.'
    : ehCirurgia
      ? 'Honorários + insumos + consultas incluídas + impostos. O hospital é cobrado à parte (não entra aqui).'
      : filtro === 'Procedimento'
        ? 'Procedimentos, aplicações e avaliações (tudo que não é consulta).'
        : 'Padroniza a montagem dos protocolos. Ex.: Consulta, Retorno, Aplicação, Bioimpedância.';
  // A categoria é o próprio tipo da aba (Consulta/Procedimento) — gravada automática;
  // o item é identificado só pelo NOME. Consultas = categoria 'Consulta';
  // Procedimentos = todo o resto (lossless, nada some).
  const matchFiltro = s => ehConsulta ? (s.categoria || '') === 'Consulta'
    : ehCirurgia ? (s.categoria || '') === 'Cirurgia'
    : filtro === 'Procedimento' ? ((s.categoria || '') !== 'Consulta' && (s.categoria || '') !== 'Cirurgia')
    : true;

  const card = el('div', 'card');
  // Categorias são fixas por aba; botão "+ Novo" à direita, na linha do título.
  cardHeaderAcao(card, tituloBloco, descricao, (ehFem ? '+ Nova ' : '+ Novo ') + singular, () => abrirEditor(null));
  const listBox = el('div'); card.appendChild(listBox);
  const editorBox = montarEditorModal('serv-editor');   // editor abre em pop-up
  root.appendChild(card);
  renderLista();

  // Valor final = a "Precificação final" gravada no item; Margem final = a margem
  // real nesse preço (0 se não houver preço). Mostra na lista, sem abrir cada um.
  function _valorFinal(s) { const p = Calc.num(s.precoTabela); return p > 0 ? money(p) : '—'; }
  function _margemFinal(s) {
    const preco = Calc.num(s.precoTabela); if (!(preco > 0)) return '—';
    const cat = s.categoria || filtro || 'Procedimento';
    const CD = Calc.custoBreakdown(s, state, cat).total;
    const pd = Calc.planoDeItem(s, state); pd.plano.categoriaComissao = cat;
    const v = Calc.percentuaisVariaveis(pd.plano, pd.state, null);
    const r = Calc.precificar({ modo: 'preco', meta: preco, CD, v });
    return r.ok ? pct(r.margem * 100) : '—';
  }
  function renderLista() {
    clear(listBox);
    const colFinal = [
      { label: 'Valor final', get: _valorFinal },
      { label: 'Margem final', get: _margemFinal },
    ];
    renderCrudList(listBox, {
      items: state.servicos.filter(matchFiltro),
      emptyMsg: ehConsulta ? 'Nenhuma consulta cadastrada.' : ehCirurgia ? 'Nenhuma cirurgia cadastrada.' : filtro === 'Procedimento' ? 'Nenhum procedimento cadastrado.' : 'Nenhum serviço cadastrado.',
      columns: (ehCirurgia ? [
        { label:'Nome', get:s => s.nome || '—' },
        { label:'Profissionais', get:s => String(Calc.profissionaisDoServico(s).length) },
        { label:'Consultas incl.', get:s => { const q = s.consultasQtd || {}; return String((s.consultasIds || []).reduce((a, id) => a + (Calc.num(q[id]) > 0 ? Calc.num(q[id]) : 1), 0)); } },
        { label:'Insumos/Prod.', get:s => String((s.produtos || []).length) },
      ] : [
        { label:'Nome', get:s => s.nome || '—' },
        { label:'Profissionais', get:s => String(Calc.profissionaisDoServico(s).length) },
        { label:'Produtos', get:s => String((s.produtos || []).length) },
      ]).concat(colFinal),
      onEdit: s => abrirEditor(s),
      onRemove: s => { state.servicos = state.servicos.filter(x => x.id !== s.id); _deleteRow(TAB_SERVICOS, s.id); renderLista(); },
    });
  }

  // Helper: grupo de checkboxes ligado a um array de ids
  function mkCheckGroup(titulo, itens, idsArr, emptyMsg, labelFn, onChange) {
    const wrap = el('div'); wrap.style.marginTop = '10px';
    wrap.appendChild(el('label', 'field-label', titulo));
    if (!itens.length) { wrap.appendChild(el('p', 'sub', emptyMsg)); return wrap; }
    itens.forEach(it => {
      const lab = el('label'); lab.style.display = 'block'; lab.style.margin = '4px 0'; lab.style.fontSize = '13px';
      const chk = el('input'); chk.type = 'checkbox'; chk.checked = idsArr.includes(it.id); chk.style.marginRight = '8px';
      chk.addEventListener('change', () => {
        if (chk.checked) idsArr.push(it.id);
        else { const k = idsArr.indexOf(it.id); if (k >= 0) idsArr.splice(k, 1); }
        if (typeof onChange === 'function') onChange();
      });
      lab.appendChild(chk); lab.appendChild(document.createTextNode((labelFn ? labelFn(it) : it.nome) || '(sem nome)'));
      wrap.appendChild(lab);
    });
    return wrap;
  }

  // Profissionais que executam, cada um com o SEU tempo (min).
  function mkProfTempo(draft, onChange) {
    const _fire = () => { if (typeof onChange === 'function') onChange(); };
    const wrap = el('div'); wrap.style.marginTop = '10px';
    wrap.appendChild(el('label', 'field-label', 'Profissionais que executam (e o tempo de cada um)'));
    if (ehCirurgia) {
      const nota = el('p', 'sub'); nota.style.margin = '2px 0 6px';
      nota.appendChild(el('strong', null, 'Aqui só quem participa do ato cirúrgico.'));
      nota.appendChild(document.createTextNode(' Consultas e retornos vão na seção "Consultas incluídas" lá embaixo (cada consulta já traz a pessoa, a remuneração e a estrutura dela).'));
      wrap.appendChild(nota);
      wrap.appendChild(el('p', 'sub', 'Tempo = trabalho (só pesa no custo para quem é assalariado). Estrutura = ocupação da clínica (rateia o custo fixo para qualquer um, inclusive produção). Os tempos de estrutura de todos somam.'));
    }
    if (!state.profissionais.length) { wrap.appendChild(el('p', 'sub', 'Cadastre profissionais primeiro.')); return wrap; }
    state.profissionais.forEach(prof => {
      const cont = el('div'); cont.style.cssText = 'margin:6px 0; padding-top:6px; border-top:1px solid var(--card-border);';
      wrap.appendChild(cont);

      const getPp = () => draft.profissionais.find(x => x.profissionalId === prof.id);
      function ensurePp() {
        let pp = getPp();
        if (!pp) { pp = { profissionalId: prof.id, tempo: '' }; draft.profissionais.push(pp); }
        return pp;
      }

      function render() {
        clear(cont);
        const pp = getPp();
        const marcado = !!pp;
        const row = el('div'); row.style.cssText = 'display:flex; align-items:center; gap:8px; flex-wrap:wrap;';
        const chk = el('input'); chk.type = 'checkbox'; chk.checked = marcado; chk.style.width = 'auto';
        chk.addEventListener('change', () => {
          if (chk.checked) ensurePp();
          else { const k = draft.profissionais.findIndex(x => x.profissionalId === prof.id); if (k >= 0) draft.profissionais.splice(k, 1); }
          render(); _fire();
        });
        const nome = el('span', null, prof.nome || '(sem nome)'); nome.style.cssText = 'font-size:13px; flex:1;';
        const tempo = el('input', 'input'); tempo.type = 'number'; tempo.min = '0'; tempo.step = 'any'; tempo.placeholder = 'min'; tempo.style.maxWidth = '90px';
        tempo.value = pp ? (pp.tempo == null ? '' : pp.tempo) : ''; tempo.disabled = !marcado;
        tempo.addEventListener('input', () => { const p = ensurePp(); p.tempo = tempo.value; _fire(); });
        // Agrupa input+"min" para que, ao quebrar linha no mobile, fiquem sempre juntos.
        const gTempo = el('div'); gTempo.style.cssText = 'display:inline-flex; align-items:center; gap:4px;';
        gTempo.appendChild(tempo); gTempo.appendChild(el('span', 'sub', 'min'));
        row.appendChild(chk); row.appendChild(nome); row.appendChild(gTempo);
        if (ehCirurgia) {
          // Tempo de estrutura (ocupação da clínica) por pessoa: rateia o custo fixo
          // mesmo para quem é por produção. Somado no motor (planoDeItem).
          const est = el('input', 'input'); est.type = 'number'; est.min = '0'; est.step = 'any'; est.placeholder = 'min'; est.style.maxWidth = '90px';
          est.value = pp ? (pp.tempoEstrutura == null ? '' : pp.tempoEstrutura) : ''; est.disabled = !marcado;
          est.addEventListener('input', () => { const p = ensurePp(); p.tempoEstrutura = est.value; _fire(); });
          const gEst = el('div'); gEst.style.cssText = 'display:inline-flex; align-items:center; gap:4px;';
          gEst.appendChild(el('span', 'sub', 'estrutura')); gEst.appendChild(est); gEst.appendChild(el('span', 'sub', 'min'));
          row.appendChild(gEst);
        }
        cont.appendChild(row);
        // Remuneração por produção: profissional de produção marcada mostra as
        // regras dela para a área deste serviço (você escolhe quais valem).
        if (marcado && prof.tipoContratacao === 'Produção') {
          const pp2 = getPp(); pp2.producaoRuleIds = pp2.producaoRuleIds || [];
          const regras = (prof.regrasProducao || []).filter(r => (r.area || '') === (filtro || ''));
          const cx = el('div'); cx.style.cssText = 'margin:4px 0 6px 26px;';
          if (!regras.length) {
            const av = el('p', 'sub', 'Sem regra de produção para ' + (filtro || 'esta área') + '. Cadastre em Operacional.'); av.style.margin = '2px 0'; cx.appendChild(av);
          } else {
            cx.appendChild(el('div', 'field-label', 'Remuneração por produção'));
            regras.forEach(r => {
              const lab = (r.forma === 'fixo' ? money(Calc.num(r.valor)) : (Calc.num(r.valor) + '% da venda'));
              const rrow = el('label'); rrow.style.cssText = 'display:flex; align-items:center; gap:8px; font-size:13px; padding:2px 0;';
              const c = el('input'); c.type = 'checkbox'; c.style.width = 'auto'; c.checked = pp2.producaoRuleIds.indexOf(r.id) >= 0;
              c.addEventListener('change', () => {
                const k = pp2.producaoRuleIds.indexOf(r.id);
                if (c.checked && k < 0) pp2.producaoRuleIds.push(r.id);
                else if (!c.checked && k >= 0) pp2.producaoRuleIds.splice(k, 1);
                _fire();
              });
              rrow.appendChild(c); rrow.appendChild(el('span', null, lab));
              cx.appendChild(rrow);
            });
          }
          cont.appendChild(cx);
        }
      }
      render();
    });
    return wrap;
  }

  function abrirEditor(serv) {
    const isNew = !serv;
    const draft = isNew
      ? { id: Store.uid(), nome:'', categoria: (filtro || ''), profissionais:[], produtos:[], impostosIds:[], outrosIds:[], comissoesAreaIds:[], gratificacoesAreaIds:[] }
      : JSON.parse(JSON.stringify(serv));
    if (!Array.isArray(draft.profissionais)) draft.profissionais = (draft.profissionaisIds || []).map(id => ({ profissionalId: id, tempo: draft.tempoMedio }));
    draft.produtos = draft.produtos || [];
    draft.impostosIds = draft.impostosIds || [];
    draft.outrosIds = draft.outrosIds || [];
    draft.comissoesAreaIds = draft.comissoesAreaIds || [];
    draft.gratificacoesAreaIds = draft.gratificacoesAreaIds || [];
    draft.consultasIds = draft.consultasIds || [];   // Cirurgia: consultas incluídas (pré-op/retornos)

    // Recalcula o preview de Preço-base quando QUALQUER insumo do custo/venda muda
    // (profissional, tempo, produto, imposto, outro custo). blocoPrecoBase preenche
    // preco.refresh com o seu recomputar; até lá é no-op.
    const preco = { refresh: () => {} };
    const refreshPreco = () => preco.refresh();

    const box = document.getElementById('serv-editor'); clear(box);
    const editor = el('div', 'card'); editor.style.marginTop = '14px';
    editor.appendChild(el('h2', null, (isNew ? (ehFem ? 'Nova ' : 'Novo ') : 'Editar ') + singular));

    renderForm(editor, [
      { key:'nome', label:'Nome', type:'text' },
    ], draft, null, 'grid-1');   // Nome de ponta a ponta (largura total)

    // Profissionais que executam — cada um com o SEU tempo (mão de obra).
    editor.appendChild(mkProfTempo(draft, refreshPreco));

    if (!ehCirurgia) {
      // Tempo de estrutura / ocupação da sala — separado da mão de obra.
      const fEst = el('div', 'field'); fEst.style.marginTop = '12px';
      fEst.appendChild(el('label', 'field-label', 'Tempo de estrutura / ocupação da sala (min)'));
      const estInput = el('input', 'input'); estInput.type = 'number'; estInput.min = '0'; estInput.step = 'any';
      estInput.value = (draft.tempoEstrutura == null ? '' : draft.tempoEstrutura);
      estInput.placeholder = 'em branco = maior tempo dos profissionais';
      estInput.addEventListener('input', () => { draft.tempoEstrutura = estInput.value; refreshPreco(); });
      fEst.appendChild(estInput);
      fEst.appendChild(el('p', 'sub', 'Quanto tempo a sala/poltrona fica ocupada (rateio do custo fixo). Ex.: infusão de 3h = 180. Deixe em branco para usar o maior tempo entre os profissionais.'));
      editor.appendChild(fEst);
    } else {
      // Cirurgia: consultas incluídas (pré-op + retornos). O custo de cada consulta
      // (inclusive a estrutura da clínica dela) entra no pacote. O ato cirúrgico
      // em si NÃO rateia estrutura da clínica (é feito no hospital, cobrado à parte).
      const consultas = state.servicos.filter(s => (s.categoria || '') === 'Consulta');
      draft.consultasQtd = draft.consultasQtd || {};   // { servicoId: quantas }
      const secC = el('div'); secC.style.marginTop = '12px';
      secC.appendChild(el('label', 'field-label', 'Consultas incluídas (pré-operatória e retornos)'));
      if (!consultas.length) {
        secC.appendChild(el('p', 'sub', 'Cadastre as Consultas primeiro (na aba Consultas) para incluí-las aqui.'));
      } else {
        consultas.forEach(c => {
          const rowc = el('div'); rowc.style.cssText = 'display:flex; align-items:center; gap:8px; margin:4px 0;';
          const chk = el('input'); chk.type = 'checkbox'; chk.style.width = 'auto'; chk.checked = draft.consultasIds.indexOf(c.id) >= 0;
          const nm = el('span', null, c.nome || '(sem nome)'); nm.style.cssText = 'font-size:13px; flex:1;';
          const qt = el('input', 'input'); qt.type = 'number'; qt.min = '1'; qt.step = '1'; qt.style.maxWidth = '80px'; qt.placeholder = 'qtd';
          qt.value = (draft.consultasQtd[c.id] != null && draft.consultasQtd[c.id] !== '') ? draft.consultasQtd[c.id] : (chk.checked ? '1' : '');
          qt.disabled = !chk.checked;
          chk.addEventListener('change', () => {
            if (chk.checked) {
              if (draft.consultasIds.indexOf(c.id) < 0) draft.consultasIds.push(c.id);
              if (!draft.consultasQtd[c.id]) draft.consultasQtd[c.id] = 1;
              qt.disabled = false; qt.value = draft.consultasQtd[c.id];
            } else {
              draft.consultasIds = draft.consultasIds.filter(x => x !== c.id);
              delete draft.consultasQtd[c.id]; qt.disabled = true; qt.value = '';
            }
            refreshPreco();
          });
          qt.addEventListener('input', () => { draft.consultasQtd[c.id] = qt.value; refreshPreco(); });
          rowc.appendChild(chk); rowc.appendChild(nm); rowc.appendChild(el('span', 'sub', '×')); rowc.appendChild(qt);
          secC.appendChild(rowc);
        });
      }
      editor.appendChild(secC);
      editor.appendChild(el('p', 'sub', 'Cada consulta marcada entra no custo do pacote (com a estrutura da clínica embutida no valor dela), multiplicada pela quantidade. O hospital não entra, é cobrado à parte.'));
    }

    // Duas seções filtradas pela categoria do produto (vinda do estoque).
    function secaoProduto(titulo, sub, filtro) {
      // Cabeçalho: título à esquerda, "＋ Adicionar" à direita, na mesma linha (mais clean).
      const head = el('div');
      head.style.cssText = 'display:flex; align-items:center; justify-content:space-between; gap:12px; margin-top:16px;';
      const h = el('h2', null, titulo); h.style.fontSize = '16px'; h.style.margin = '0';
      head.appendChild(h);
      const add = el('button', 'btn btn-ghost', '＋ Adicionar'); add.style.flex = 'none';
      add.addEventListener('click', () => {
        const p0 = state.produtos.filter(filtro)[0];
        draft.produtos.push({ produtoId: (p0||{}).id || '', variacaoId: (p0 && p0.variacoes && p0.variacoes[0]) ? p0.variacoes[0].id : undefined, quantidade: 1 });
        render(); refreshPreco();
      });
      head.appendChild(add);
      editor.appendChild(head);
      editor.appendChild(el('p', 'sub', sub));
      const box = el('div'); editor.appendChild(box);
      function render() {
        clear(box);
        if (!state.produtos.filter(filtro).length) { box.appendChild(el('p', 'sub', 'Nenhum item nesta categoria (cadastre no estoque).')); return; }
        draft.produtos.forEach((linha, idx) => {
          const prod = state.produtos.find(p => p.id === linha.produtoId);
          if (prod && !filtro(prod)) return;   // pertence à outra seção
          box.appendChild(linhaProdutoPicker(linha, () => { draft.produtos.splice(idx, 1); render(); refreshPreco(); }, filtro, refreshPreco));
        });
      }
      render();
    }
    secaoProduto('Produtos necessários', 'Medicamentos e suplementos usados na execução.', p => p.origem === 'catalogo' && normalizarSubarea(p.categoria) !== 'Insumos');
    secaoProduto('Insumos necessários', 'Seringas, agulhas, soro, equipos etc.', p => p.origem === 'catalogo' && normalizarSubarea(p.categoria) === 'Insumos');

    // Impostos (checkboxes)
    editor.appendChild(mkCheckGroup('Impostos', state.custosVariaveis.impostos, draft.impostosIds, 'Nenhum imposto cadastrado.', i => i.nome, refreshPreco));
    editor.appendChild(mkCheckGroup('Comissões (por área)', (state.custosVariaveis.comissoes || []), draft.comissoesAreaIds, 'Nenhuma comissão por área cadastrada (cadastre em Configurações > Variáveis).', c => (c.area || 'Área') + ': ' + (c.forma === 'fixo' ? money(c.valor) : (num(c.valor) + '% da venda')), refreshPreco));
    editor.appendChild(mkCheckGroup('Gratificações (por área)', (state.custosVariaveis.gratificacoes || []), draft.gratificacoesAreaIds, 'Nenhuma gratificação por área cadastrada.', g => (g.area || 'Área') + ': ' + (g.forma === 'fixo' ? money(g.valor) : (num(g.valor) + '% da venda')), refreshPreco));
    editor.appendChild(mkCheckGroup('Outros custos variáveis', (state.custosVariaveis.outros || []), draft.outrosIds, 'Nenhum outro custo cadastrado.', o => o.nome, refreshPreco));

    preco.refresh = blocoPrecoBase(editor, draft, state, ehConsulta ? 'Consulta' : ehCirurgia ? 'Cirurgia' : 'Procedimento');

    const actions = el('div'); actions.style.marginTop = '10px'; actions.style.display='flex'; actions.style.gap='8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', () => {
      const i = state.servicos.findIndex(x => x.id === draft.id);
      if (i >= 0) state.servicos[i] = draft; else state.servicos.push(draft);
      salvarServicoItem(draft); clear(box); renderLista();
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    box.appendChild(editor);
  }
}

function protocoloVazio() {
  return { id: Store.uid(), nome:'', duracao:'', servicos:[], produtos:[] };
}

// Ícone de engrenagem (SVG montado via createElementNS — injeção segura).
// Preço recomendado a partir de uma margem (%). Reusa o cálculo do simulador:
// custos variáveis incluem as comissões; SEM cartão (cartão é negociação, não base).
function precoRecomendado(item, state, margemPct, categoria, custoExtra) {
  const CD = Calc.custoBreakdown(item, state, categoria).total + (Calc.num(custoExtra) || 0);
  const pd = Calc.planoDeItem(item, state);
  pd.plano.categoriaComissao = categoria;
  const v = Calc.percentuaisVariaveis(pd.plano, pd.state, null);
  return Calc.precificar({ modo: 'margem', meta: margemPct, CD, v });
}

// Margem REAL na "Precificação final" (precoTabela) de um item. Retorna texto pronto
// para a coluna da lista ("—" se não houver preço). Usa o `state` global.
function _margemFinalItem(item, categoria) {
  const preco = Calc.num(item.precoTabela); if (!(preco > 0)) return '—';
  const CD = Calc.custoBreakdown(item, state, categoria).total;
  const pd = Calc.planoDeItem(item, state); pd.plano.categoriaComissao = categoria;
  const v = Calc.percentuaisVariaveis(pd.plano, pd.state, null);
  const r = Calc.precificar({ modo: 'preco', meta: preco, CD, v });
  return r.ok ? pct(r.margem * 100) : '—';
}

// Bloco "Preço-base" (Fase B1) — reutilizável nos editores de Protocolo/Programa:
// quebra do custo por categoria (visão interna) + margem desejada/mínima + preço de
// tabela, com preview ao vivo do custo total e do preço recomendado. Grava no item.
function blocoPrecoBase(editor, draft, state, categoria) {
  const h = el('h2', null, 'Preço-base'); h.style.fontSize = '16px'; h.style.marginTop = '18px'; editor.appendChild(h);
  editor.appendChild(el('p', 'sub', 'Custo interno, margem e preço de tabela deste item — a base que o simulador de vendas usa.'));

  draft.precoAtual = draft.precoAtual != null ? draft.precoAtual : '';
  draft.margemDesejada = draft.margemDesejada != null ? draft.margemDesejada : '';
  draft.margemMinima = draft.margemMinima != null ? draft.margemMinima : '';
  draft.precoTabela = draft.precoTabela != null ? draft.precoTabela : '';

  // 1) Custo interno (execução)
  const custoBox = el('div', 'card'); custoBox.style.cssText = 'padding:14px; margin-top:10px; background:#fff;';
  editor.appendChild(custoBox);

  // 2) Campos que a clínica preenche (entre os dois blocos)
  const camposBox = el('div'); camposBox.style.marginTop = '14px'; editor.appendChild(camposBox);
  renderForm(camposBox, [
    { key: 'precoAtual',     label: 'Precificação atual', type: 'money' },
    { key: 'margemDesejada', label: 'Margem desejada',    type: 'percent' },
    { key: 'margemMinima',   label: 'Margem mínima',      type: 'percent' },
  ], draft, recomputar, 'grid-3');

  // 3) Custo variável (impostos/comissão) + custo com variáveis em cada cenário
  const varBox = el('div', 'card'); varBox.style.cssText = 'padding:14px; margin-top:10px; background:#fff;';
  editor.appendChild(varBox);

  // 4) Sugestões de preço
  const precosBox = el('div'); precosBox.style.marginTop = '8px'; editor.appendChild(precosBox);

  // 5) Precificação final (o preço que a clínica decide praticar)
  const precoFinalBox = el('div'); precoFinalBox.style.marginTop = '10px'; editor.appendChild(precoFinalBox);
  renderForm(precoFinalBox, [
    { key: 'precoTabela', label: 'Precificação final', type: 'money' },
  ], draft, recomputar, 'grid-1');
  editor.appendChild(el('p', 'sub', 'Quanto vocês decidem vender, depois de ver o mínimo e o ideal.'));

  function recomputar() {
    const b = Calc.custoBreakdown(draft, state, categoria);
    clear(custoBox);
    custoBox.appendChild(el('div', 'field-label', 'Custo interno'));
    const _cbRow = (lab, val) => { const row = el('div'); row.style.cssText = 'display:flex; justify-content:space-between; padding:3px 0; font-size:13px;'; row.appendChild(el('span', null, lab)); row.appendChild(el('span', null, money(val))); custoBox.appendChild(row); };
    const _cbSub = (lab, valTxt) => { const row = el('div'); row.style.cssText = 'display:flex; justify-content:space-between; padding:1px 0 1px 16px; font-size:12px; color:var(--muted);'; row.appendChild(el('span', null, lab)); row.appendChild(el('span', null, valTxt)); custoBox.appendChild(row); };
    [['Estrutura', b.estrutura], ['Custo indireto', b.indiretos], ['Pessoas', b.pessoas], ['Medicamentos/Injetáveis', b.medicamentos], ['Suplementos', b.suplementos], ['Insumos', b.insumos], ['Produtos', b.produtos]]
      .forEach(([lab, val]) => {
        if (!val) return;
        _cbRow(lab, val);
        // Pessoas: detalha o valor por profissional (folha), em vez de só o total.
        if (lab === 'Pessoas') {
          Calc.maoObraDetalhado(draft, state).forEach(d => {
            _cbSub('• ' + (d.nome || '(sem nome)') + (d.multi ? ' · ' + (d.servicoNome || 'serviço') : ''), money(d.custo));
          });
        }
      });
    // Remuneração por produção (operacional): fixo entra no custo; % incide sobre a
    // venda (o R$ do % aparece no preço). Mostra ao vivo ao marcar a regra no serviço.
    const prodDet = Calc.remuneracaoProducaoDetalhe(draft, state);
    if (prodDet.length) {
      const prow = el('div'); prow.style.cssText = 'display:flex; justify-content:space-between; padding:3px 0; font-size:13px;';
      prow.appendChild(el('span', null, 'Remuneração por produção')); prow.appendChild(el('span', null, b.producao > 0 ? money(b.producao) : ''));
      custoBox.appendChild(prow);
      prodDet.forEach(d => { _cbSub('• ' + (d.nome || '(sem nome)'), d.forma === 'fixo' ? money(d.valor) : (d.valor + '% da venda')); });
    }
    // Comissão/gratificação NÃO aparecem aqui — são repasses e vão no bloco "Custo
    // variável" (detalhados por profissional). Custo de execução = só a execução real.
    const tot = el('div'); tot.style.cssText = 'display:flex; justify-content:space-between; padding:8px 0 0; margin-top:4px; border-top:1px solid var(--card-border); font-weight:700;';
    tot.appendChild(el('span', null, 'Custo de execução')); tot.appendChild(el('span', null, money(b.total - b.outros)));
    custoBox.appendChild(tot);

    // Variáveis SOBRE A VENDA (impostos + comissão): não são custo de execução — por isso
    // não entram no "Custo interno" acima. Entram no "Preço ideal". Mostradas aqui só para
    // transparência (você vê que o imposto selecionado está sendo aplicado).
    const pdv = Calc.planoDeItem(draft, state); pdv.plano.categoriaComissao = categoria;
    let impPct = 0; const _seenImp = new Set();
    (pdv.plano.servicos || []).forEach(l => {
      const s = (pdv.state.servicos || []).find(x => x.id === l.servicoId); if (!s) return;   // pdv.state inclui o rascunho em edição (state.servicos só tem o salvo)
      (s.impostosIds || []).forEach(id => {
        if (_seenImp.has(id)) return; _seenImp.add(id);
        const imp = ((state.custosVariaveis || {}).impostos || []).find(x => x.id === id);
        if (imp) impPct += Calc.num(imp.percentual);
      });
    });
    // Bloco "Custo variável": mostra a natureza de cada variável (imposto em %, comissão
    // por profissional com a sua regra) e o custo TOTAL (com variáveis) em cada cenário.
    clear(varBox);
    varBox.appendChild(el('div', 'field-label', 'Custo variável'));
    const _vbRow = (lab, valTxt, forte) => { const r = el('div'); r.style.cssText = 'display:flex; justify-content:space-between; padding:3px 0; font-size:13px;' + (forte ? ' font-weight:700;' : ''); r.appendChild(el('span', null, lab)); r.appendChild(el('span', null, valTxt)); varBox.appendChild(r); return r; };
    const _vbSub = (lab, valTxt) => { const r = el('div'); r.style.cssText = 'display:flex; justify-content:space-between; padding:1px 0 1px 16px; font-size:12px; color:var(--muted);'; r.appendChild(el('span', null, lab)); r.appendChild(el('span', null, valTxt)); varBox.appendChild(r); };
    // Imposto: a alíquota (%).
    _vbRow('Imposto', impPct > 0 ? pct(impPct) : '0%');
    // Comissões e Gratificações em grupos separados (só aparece o grupo que tiver regra).
    const _det = Calc.payoutsAreaDetalhe(draft, state);
    const _comLista = _det.filter(x => x.tipo === 'comissao');
    const _gratLista = _det.filter(x => x.tipo === 'gratificacao');
    if (_comLista.length) {
      _vbRow('Comissões', '');
      _comLista.forEach(c => _vbSub('• ' + (c.area || 'Área'), c.forma === 'fixo' ? money(c.valor) : pct(c.valor) + ' da venda'));
    }
    if (_gratLista.length) {
      _vbRow('Gratificações', '');
      _gratLista.forEach(c => _vbSub('• ' + (c.area || 'Área'), c.forma === 'fixo' ? money(c.valor) : pct(c.valor) + ' da venda'));
    }
    // Custo TOTAL (execução + variáveis) em cada cenário de preço. Sem preço = zerado.
    const _v = Calc.percentuaisVariaveis(pdv.plano, pdv.state, null);   // fração das variáveis sobre a venda
    const _mdV = Calc.num(draft.margemDesejada), _mmV = Calc.num(draft.margemMinima);
    const _recId = _mdV > 0 ? precoRecomendado(draft, state, _mdV, categoria) : null;
    const _recMin = _mmV > 0 ? precoRecomendado(draft, state, _mmV, categoria) : null;
    const _cv = (P) => P > 0 ? (b.total + P * _v) : 0;
    const _sep = el('div'); _sep.style.cssText = 'margin-top:8px; padding-top:6px; border-top:1px dashed var(--card-border);'; varBox.appendChild(_sep);
    _vbRow('Com precificação atual', money(_cv(Calc.num(draft.precoAtual))));
    _vbRow('Com margem desejada', money(_cv((_recId && _recId.ok) ? _recId.preco : 0)));
    _vbRow('Com margem mínima', money(_cv((_recMin && _recMin.ok) ? _recMin.preco : 0)));

    clear(precosBox);
    const md = Calc.num(draft.margemDesejada), mm = Calc.num(draft.margemMinima);
    function linhaPreco(lab, margem, cor) {
      if (!(margem > 0)) return;
      const rec = precoRecomendado(draft, state, margem, categoria);
      const row = el('div'); row.style.cssText = 'display:flex; justify-content:space-between; align-items:baseline; padding:4px 0; font-size:14px;';
      row.appendChild(el('span', null, lab));
      const v = el('span'); v.style.cssText = 'font-family:var(--serif); font-weight:700; font-size:17px; color:' + cor + ';'; v.textContent = rec.ok ? money(rec.preco) : '—';
      row.appendChild(v); precosBox.appendChild(row);
    }
    linhaPreco('Preço mínimo saudável', mm, 'var(--amber)');
    linhaPreco('Preço ideal', md, 'var(--green)');
    if (md <= 0 && mm <= 0) precosBox.appendChild(el('p', 'sub', 'Informe a margem desejada e a margem mínima para ver os preços.'));
  }
  recomputar();
  return recomputar;   // permite ao editor re-recalcular quando outros campos mudam (impostos, profissionais, produtos…)
}

// Aba Protocolos. A criação aqui espelha para operacao_protocolos (fonte do Operacional).
function renderProtocolos(root) {
  const card = el('div', 'card');
  cardHeaderAcao(card, 'Protocolos', 'Tratamento pontual = produtos + insumos + serviços. O custo é calculado automaticamente (nada digitado à mão). Depois é só precificar no Início.', '+ Novo protocolo', () => abrirEditor(null));
  const listBox = el('div'); card.appendChild(listBox);
  const editorBox = montarEditorModal('proto-editor');   // editor abre em pop-up
  root.appendChild(card);
  renderLista();

  function renderLista() {
    clear(listBox);
    renderCrudList(listBox, {
      items: state.protocolos,
      emptyMsg: 'Nenhum protocolo cadastrado. Clique em "+ Novo protocolo".',
      columns: [
        { label:'Nome', get:p => p.nome || '—' },
        { label:'Serviços', get:p => String((p.servicos || []).length) },
        { label:'Produtos', get:p => String((p.produtos || []).length) },
        { label:'Custo direto', get:p => money(Calc.custoDiretoProtocolo(p, state).CD) },
        { label:'Valor final', get:p => { const v = Calc.num(p.precoTabela); return v > 0 ? money(v) : '—'; } },
        { label:'Margem final', get:p => _margemFinalItem(p, 'Protocolo') },
      ],
      onEdit: p => abrirEditor(p),
      onRemove: p => { state.protocolos = state.protocolos.filter(x => x.id !== p.id); _deleteRow(TAB_PROTOCOLOS, p.id); renderLista(); },
    });
  }

  function abrirEditor(proto) {
    const isNew = !proto;
    const draft = isNew ? protocoloVazio() : JSON.parse(JSON.stringify(proto));
    draft.servicos = draft.servicos || [];
    draft.produtos = draft.produtos || [];

    const box = document.getElementById('proto-editor'); clear(box);
    const editor = el('div', 'card'); editor.style.marginTop = '14px';
    editor.appendChild(el('h2', null, isNew ? 'Novo protocolo' : 'Editar protocolo'));
    renderForm(editor, [
      { key:'nome', label:'Nome', type:'text' },
      { key:'duracao', label:'Duração (opcional)', type:'text' },
    ], draft, null, 'grid-2');

    const preco = { refresh: () => {} };
    const refreshPreco = () => preco.refresh();
    blocoComposto(editor, 'Serviços', 'Execução: aplicação, monitorização, etc. (× vezes).',
      draft.servicos, () => ({ servicoId: '', vezes: 1 }),
      (l, rm) => linhaServicoPicker(l, rm, refreshPreco), 'Nenhum serviço. Cadastre serviços primeiro.', refreshPreco);
    blocoComposto(editor, 'Produtos e insumos', 'Medicamentos, suplementos, seringas, agulhas… (× quantidade).',
      draft.produtos, () => { const p0 = state.produtos.filter(p => p.origem === 'catalogo')[0]; return { produtoId: (p0||{}).id || '', variacaoId: (p0 && p0.variacoes && p0.variacoes[0]) ? p0.variacoes[0].id : undefined, quantidade: 1 }; },
      (l, rm) => linhaProdutoPicker(l, rm, p => p.origem === 'catalogo', refreshPreco), 'Nenhum produto. Cadastre em Cadastros → Produtos e Insumos.', refreshPreco);

    preco.refresh = blocoPrecoBase(editor, draft, state, 'Protocolo');

    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', async () => {
      if (!(draft.nome || '').trim()) { toast('Informe o nome do protocolo.', 'error'); return; }
      const i = state.protocolos.findIndex(x => x.id === draft.id);
      if (i >= 0) state.protocolos[i] = draft; else state.protocolos.push(draft);
      salvarProtocoloItem(draft);   // grava só este protocolo na tabela (com o opId dentro)
      clear(box); renderLista(); toast('Protocolo salvo.', 'info');
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    box.appendChild(editor);
  }
}

function programaVazio() {
  return { id: Store.uid(), nome:'', duracao:'', servicos:[], protocolos:[], produtos:[] };
}

function renderProgramas(root) {
  const card = el('div', 'card');
  cardHeaderAcao(card, 'Programas de acompanhamento', 'Jornada ao longo do tempo = serviços + protocolos + produtos. O custo soma tudo automaticamente. Depois é só precificar no Início.', '+ Novo programa', () => abrirEditor(null));
  const listBox = el('div'); card.appendChild(listBox);
  const editorBox = montarEditorModal('prog-editor');   // editor abre em pop-up
  root.appendChild(card);
  renderLista();

  function renderLista() {
    clear(listBox);
    renderCrudList(listBox, {
      items: state.programas,
      emptyMsg: 'Nenhum programa cadastrado. Clique em "+ Novo programa".',
      columns: [
        { label:'Nome', get:p => p.nome || '—' },
        { label:'Serviços', get:p => String((p.servicos || []).length) },
        { label:'Protocolos', get:p => String((p.protocolos || []).length) },
        { label:'Custo direto', get:p => money(Calc.custoDiretoPrograma(p, state).CD) },
        { label:'Valor final', get:p => { const v = Calc.num(p.precoTabela); return v > 0 ? money(v) : '—'; } },
        { label:'Margem final', get:p => _margemFinalItem(p, 'Acompanhamento') },
      ],
      onEdit: p => abrirEditor(p),
      onRemove: p => { state.programas = state.programas.filter(x => x.id !== p.id); _deleteRow(TAB_PROGRAMAS, p.id); renderLista(); },
    });
  }

  function abrirEditor(prog) {
    const isNew = !prog;
    const draft = isNew ? programaVazio() : JSON.parse(JSON.stringify(prog));
    draft.servicos = draft.servicos || [];
    draft.protocolos = draft.protocolos || [];
    draft.produtos = draft.produtos || [];

    const box = document.getElementById('prog-editor'); clear(box);
    const editor = el('div', 'card'); editor.style.marginTop = '14px';
    editor.appendChild(el('h2', null, isNew ? 'Novo programa' : 'Editar programa'));
    renderForm(editor, [
      { key:'nome', label:'Nome', type:'text' },
      { key:'duracao', label:'Duração (ex.: 3 meses)', type:'text' },
    ], draft, null, 'grid-2');

    const preco = { refresh: () => {} };
    const refreshPreco = () => preco.refresh();
    blocoComposto(editor, 'Serviços', 'Consultas, retornos, avaliações… (× vezes).',
      draft.servicos, () => ({ servicoId: '', vezes: 1 }),
      (l, rm) => linhaServicoPicker(l, rm, refreshPreco), 'Nenhum serviço. Cadastre serviços primeiro.', refreshPreco);
    blocoComposto(editor, 'Protocolos', 'Protocolos aplicados ao longo do programa (× vezes).',
      draft.protocolos, () => ({ protocoloId: '', vezes: 1 }),
      (l, rm) => linhaProtocoloPicker(l, rm, refreshPreco), 'Nenhum protocolo. Cadastre protocolos primeiro.', refreshPreco);
    blocoComposto(editor, 'Produtos avulsos', 'Produtos entregues direto no programa (× quantidade).',
      draft.produtos, () => { const p0 = state.produtos.filter(p => p.origem === 'catalogo')[0]; return { produtoId: (p0||{}).id || '', variacaoId: (p0 && p0.variacoes && p0.variacoes[0]) ? p0.variacoes[0].id : undefined, quantidade: 1 }; },
      (l, rm) => linhaProdutoPicker(l, rm, p => p.origem === 'catalogo', refreshPreco), 'Nenhum produto.', refreshPreco);

    preco.refresh = blocoPrecoBase(editor, draft, state, 'Acompanhamento');

    const actions = el('div'); actions.style.marginTop = '14px'; actions.style.display = 'flex'; actions.style.gap = '8px';
    const salvar = el('button', 'btn btn-primary', 'Salvar');
    salvar.addEventListener('click', async () => {
      if (!(draft.nome || '').trim()) { toast('Informe o nome do programa.', 'error'); return; }
      const i = state.programas.findIndex(x => x.id === draft.id);
      if (i >= 0) state.programas[i] = draft; else state.programas.push(draft);
      salvarProgramaItem(draft);   // grava só este programa na tabela (com o opId dentro)
      clear(box); renderLista(); toast('Programa salvo.', 'info');
    });
    const cancelar = el('button', 'btn btn-ghost', 'Cancelar'); cancelar.addEventListener('click', () => clear(box));
    actions.appendChild(salvar); actions.appendChild(cancelar); editor.appendChild(actions);
    box.appendChild(editor);
  }
}

// Trava anti-prejuízo: detecta custos que ficam zerados silenciosamente
// (cadastro incompleto). Retorna lista de avisos (sem repetição).
function avisosProtocolo(proto, state, CD) {
  const avisos = [];
  const servicos = proto.servicos || [];
  if (!servicos.length) avisos.push('Este protocolo não tem serviços — o custo está praticamente vazio.');
  let minutosTotais = 0;
  servicos.forEach(linha => {
    const serv = (state.servicos || []).find(s => s.id === linha.servicoId);
    if (!serv) { avisos.push('Um serviço deste protocolo foi excluído do cadastro — reveja os serviços inclusos.'); return; }
    const nome = serv.nome || 'sem nome';
    const vezes = Calc.num(linha.vezes) > 0 ? Calc.num(linha.vezes) : 1;
    const profs = Calc.profissionaisDoServico(serv);
    const t = Calc.tempoEstruturaServico(serv);
    minutosTotais += t * vezes;
    if (t <= 0) avisos.push('O serviço "' + nome + '" está sem tempo — estrutura e mão de obra dele ficam zeradas.');
    if (!profs.length) avisos.push('O serviço "' + nome + '" não tem profissional — a mão de obra dele fica zerada.');
    profs.forEach(pp => {
      if (Calc.num(pp.tempo) <= 0) return;
      const prof = (state.profissionais || []).find(p => p.id === pp.profissionalId);
      if (prof && Calc.num(prof.horasMes) <= 0) avisos.push('O profissional "' + (prof.nome || 'sem nome') + '" está sem horas/mês — o custo por minuto dele fica zerado.');
    });
    (serv.produtos || []).forEach(l => {
      if (l.produtoId && !(state.produtos || []).find(x => x.id === l.produtoId)) avisos.push('Um produto usado no serviço "' + nome + '" foi excluído — o custo dele fica zerado.');
    });
  });
  (proto.produtos || []).forEach(l => {
    if (l.produtoId && !(state.produtos || []).find(x => x.id === l.produtoId)) avisos.push('Um produto usado direto no protocolo foi excluído — o custo dele fica zerado.');
  });
  if (minutosTotais > 0 && CD.custoEstrutura <= 0) {
    avisos.push('A estrutura não está entrando no custo. Preencha a Capacidade da clínica (salas, dias, horas) em Custos Fixos.');
  }
  return Array.from(new Set(avisos));
}

function renderPrecificacao(root, onSaved) {
  const card = el('div', 'card');
  card.appendChild(el('h2', null, 'Precificação'));
  card.appendChild(el('p', 'sub', 'Escolha o que precificar, defina como quer e veja o resultado. Depois salve.'));

  // Tipos precificáveis. Cada um: sua coleção, a categoria de comissão e como
  // "achatar" o item num plano {servicos, produtos} para o motor de custo.
  const TIPOS_PREC = [
    { tipo:'protocolo', label:'Protocolo', categoria:'Protocolo',
      colecao:() => state.protocolos, plano:(it) => Calc.expandir(it, state) },
    { tipo:'programa', label:'Programa de acompanhamento', categoria:'Acompanhamento',
      colecao:() => state.programas, plano:(it) => Calc.expandir(it, state) },
    { tipo:'consulta', label:'Consulta / serviço avulso', categoria:'Consulta',
      colecao:() => state.servicos, plano:(it) => ({ servicos:[{ servicoId: it.id, vezes: 1 }], produtos: [] }) },
    { tipo:'suplemento', label:'Suplemento (venda avulsa)', categoria:'Suplementos',
      colecao:() => state.produtos.filter(p => normalizarSubarea(p.categoria) === 'Suplementos'),
      plano:(it) => ({ servicos: [], produtos:[{ produtoId: it.id, variacaoId: (it.variacoes && it.variacoes[0]) ? it.variacoes[0].id : undefined, quantidade: 1 }] }) },
  ];
  const tiposDisponiveis = TIPOS_PREC.filter(t => t.colecao().length);
  if (!tiposDisponiveis.length) {
    card.appendChild(el('p', 'empty', 'Cadastre um protocolo, programa, serviço ou suplemento primeiro.'));
    root.appendChild(card); return;
  }

  const ui = { tipo: tiposDisponiveis[0].tipo, refId: (tiposDisponiveis[0].colecao()[0] || {}).id, modo: 'margem', meta: '', cartao: { maquinetaId:'', forma:'', parcelaId:'' } };
  function cfgTipo() { return TIPOS_PREC.find(t => t.tipo === ui.tipo) || tiposDisponiveis[0]; }
  function colecaoDoTipo() { return cfgTipo().colecao(); }
  function itemAtual() { return colecaoDoTipo().find(x => x.id === ui.refId); }
  function planoAtual() {
    const it = itemAtual();
    const plano = it ? cfgTipo().plano(it) : { servicos: [], produtos: [] };
    plano.categoriaComissao = cfgTipo().categoria;   // comissão pela categoria do item
    return plano;
  }

  // Seletor de tipo (Protocolo | Programa | Consulta | Suplemento)
  const fTipo = el('div', 'field'); fTipo.appendChild(el('label', 'field-label', 'O que precificar'));
  const selTipo = el('select', 'input');
  tiposDisponiveis.forEach(t => { const o = el('option', null, t.label); o.value = t.tipo; if (t.tipo === ui.tipo) o.selected = true; selTipo.appendChild(o); });
  selTipo.addEventListener('change', () => { ui.tipo = selTipo.value; ui.refId = (colecaoDoTipo()[0] || {}).id; popItens(); atualizar(); });
  fTipo.appendChild(selTipo); card.appendChild(fTipo);

  // Seletor do item
  const fItem = el('div', 'field'); fItem.appendChild(el('label', 'field-label', 'Item'));
  const selItem = el('select', 'input');
  function popItens() {
    clear(selItem);
    colecaoDoTipo().forEach(p => { const o = el('option', null, p.nome || '(sem nome)'); o.value = p.id; if (p.id === ui.refId) o.selected = true; selItem.appendChild(o); });
  }
  popItens();
  selItem.addEventListener('change', () => { ui.refId = selItem.value; atualizar(); });
  fItem.appendChild(selItem); card.appendChild(fItem);

  // Modo
  const fModo = el('div', 'field'); fModo.appendChild(el('label', 'field-label', 'Como precificar'));
  const selModo = el('select', 'input');
  [['margem','Definir margem de lucro (%)'],['lucro','Definir lucro desejado (R$)'],['preco','Definir preço de venda (R$)']].forEach(([v,l]) => { const o = el('option', null, l); o.value = v; if (v==='margem') o.selected = true; selModo.appendChild(o); });
  selModo.addEventListener('change', () => { ui.modo = selModo.value; renderMetaField(); atualizar(); });
  fModo.appendChild(selModo); card.appendChild(fModo);

  // Campo da meta (muda conforme o modo)
  const metaHolder = el('div'); card.appendChild(metaHolder);
  function renderMetaField() {
    clear(metaHolder);
    const spec = ui.modo === 'margem'
      ? { key:'meta', label:'Margem desejada', type:'percent' }
      : ui.modo === 'lucro'
        ? { key:'meta', label:'Lucro desejado', type:'money' }
        : { key:'meta', label:'Preço de venda desejado', type:'money' };
    metaHolder.appendChild(inputField(spec, ui, atualizar));
  }
  renderMetaField();

  // Pagamento: maquineta + forma
  const maquinetas = (state.custosVariaveis && state.custosVariaveis.maquinetas) || [];
  const fMaq = el('div', 'field'); fMaq.appendChild(el('label', 'field-label', 'Maquineta'));
  const selMaq = el('select', 'input');
  const oNenhuma = el('option', null, 'Nenhuma'); oNenhuma.value = ''; selMaq.appendChild(oNenhuma);
  maquinetas.forEach(m => { const o = el('option', null, m.nome || '(sem nome)'); o.value = m.id; selMaq.appendChild(o); });
  selMaq.addEventListener('change', () => {
    ui.cartao.maquinetaId = selMaq.value;
    ui.cartao.forma = '';
    ui.cartao.parcelaId = '';
    renderFormaField();
    atualizar();
  });
  fMaq.appendChild(selMaq); card.appendChild(fMaq);

  const formaHolder = el('div'); card.appendChild(formaHolder);
  function renderFormaField() {
    clear(formaHolder);
    if (!ui.cartao.maquinetaId) return;
    const maq = maquinetas.find(m => m.id === ui.cartao.maquinetaId);
    const fForma = el('div', 'field'); fForma.appendChild(el('label', 'field-label', 'Forma'));
    const selForma = el('select', 'input');
    const valorAtual = ui.cartao.forma === 'parcela' ? ('parcela:' + ui.cartao.parcelaId) : ui.cartao.forma;
    const mk = (val, label) => { const o = el('option', null, label); o.value = val; if (valorAtual === val) o.selected = true; selForma.appendChild(o); };
    mk('debito', 'Débito');
    mk('creditoVista', 'Crédito à vista');
    (maq ? (maq.parcelas || []) : []).forEach(p => {
      mk('parcela:' + p.id, `De ${p.de} a ${p.ate} parcelas — ${Calc.num(p.taxa).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`);
    });
    selForma.addEventListener('change', () => {
      const v = selForma.value;
      if (v.indexOf('parcela:') === 0) { ui.cartao.forma = 'parcela'; ui.cartao.parcelaId = v.slice('parcela:'.length); }
      else { ui.cartao.forma = v; ui.cartao.parcelaId = ''; }
      atualizar();
    });
    if (!valorAtual) { ui.cartao.forma = 'debito'; selForma.value = 'debito'; }
    fForma.appendChild(selForma); formaHolder.appendChild(fForma);
  }
  renderFormaField();

  const resultBox = el('div'); resultBox.id = 'prec-result'; card.appendChild(resultBox);

  const salvar = el('button', 'btn btn-primary', 'Salvar precificação'); salvar.style.marginTop = '14px';
  salvar.addEventListener('click', () => {
    const item = itemAtual(); if (!item) return;
    const plano = planoAtual();
    const CD = Calc.custoDiretoProtocolo(plano, state);
    const v = Calc.percentuaisVariaveis(plano, state, ui.cartao);
    const r = Calc.precificar({ modo: ui.modo, meta: ui.meta, CD: CD.CD, v });
    if (!r.ok) return;
    state.precificacoes.push({
      id: Store.uid(), tipo: ui.tipo, refId: ui.refId, refNome: item.nome,
      modo: ui.modo, metaValor: ui.meta, cartao: { ...ui.cartao }, resultado: { ...CD, ...r, v }, salvoEm: new Date().toISOString()
    });
    salvarPrecificacaoSalvaItem(state.precificacoes[state.precificacoes.length - 1]);   // grava só esta precificação
    if (onSaved) onSaved();
  });
  card.appendChild(salvar);
  root.appendChild(card);

  function atualizar() {
    const box = document.getElementById('prec-result'); clear(box);
    const plano = planoAtual();
    const CD = Calc.custoDiretoProtocolo(plano, state);
    const v = Calc.percentuaisVariaveis(plano, state, ui.cartao);
    const r = Calc.precificar({ modo: ui.modo, meta: ui.meta, CD: CD.CD, v });

    // Trava 1 — avisos de cadastro incompleto (custo zerado sem avisar)
    const avisos = ui.tipo === 'suplemento' ? [] : avisosProtocolo(plano, state, CD);
    if (avisos.length) {
      const ab = el('div', 'avisos');
      ab.appendChild(el('p', 'avisos-titulo', 'Confira antes de precificar'));
      avisos.forEach(a => ab.appendChild(el('p', 'avisos-item', a)));
      box.appendChild(ab);
    }

    if (!r.ok) {
      const errBox = el('div', 'result error');
      errBox.appendChild(el('p', 'msg', 'Não dá para formar o preço'));
      errBox.appendChild(el('p', 'msg-sub', r.motivo));
      box.appendChild(errBox); return;
    }

    // Trava 2 — alerta de prejuízo (preço abaixo do custo)
    const prejuizo = r.lucro < 0;
    const rb = el('div', 'result' + (prejuizo ? ' error' : ''));
    if (prejuizo) {
      rb.appendChild(el('p', 'msg', 'PREJUÍZO — preço abaixo do custo'));
      rb.appendChild(el('p', 'msg-sub', 'Você perde ' + money(Math.abs(r.lucro)) + ' a cada venda. Aumente o preço ou reduza os custos.'));
    }
    const linha = (k, val, cls) => { const row = el('div', 'result-row' + (cls ? ' ' + cls : '')); row.appendChild(el('span', 'k', k)); row.appendChild(el('span', 'v', val)); rb.appendChild(row); };
    const custoVariaveisDisplay = CD.variaveisFixos + r.custoVariaveis;
    linha('Preço de venda', money(r.preco), 'hero');
    linha('Custo dos produtos', money(CD.custoProdutos), 'sub');
    linha('Custo da estrutura', money(CD.custoEstrutura), 'sub');
    linha('Custo da mão de obra', money(CD.custoMaoObra), 'sub');
    linha('Custos variáveis', money(custoVariaveisDisplay), 'sub');
    // Trava 3 — piso: custo direto (não depende do preço) sempre visível
    linha('Custo direto (piso, sem impostos/cartão)', money(CD.CD), 'sub');
    linha('Custo total', money(r.custoTotal));
    linha('Lucro', money(r.lucro), prejuizo ? 'danger' : null);
    linha('Margem de lucro', pct(r.margem * 100), prejuizo ? 'danger' : null);
    linha('Markup (indicador)', (r.markup).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '×');
    const com = Calc.comissoesPorCategoria(plano.categoriaComissao, state);
    if (com.fixo || com.percVenda) {
      rb.appendChild(el('p', 'sub', 'Inclui comissão automática dos profissionais.'));
    }
    box.appendChild(rb);
  }

  atualizar();
}

// ══════════════════════════════════════════════════════════════
// ESTADO NO SERVIDOR — uma linha com as configurações leves
// ══════════════════════════════════════════════════════════════

// Lê o estado do servidor (linha mais recente). null = ainda não existe.
// Guarda o id da linha para gravar na mesma.
let estadoId = null;
async function carregarEstadoRemoto() {
  const { data, error } = await sb.from(TABELA_ESTADO)
    .select('id,dados').order('atualizado_em', { ascending: false }).limit(1);
  if (error) throw error;
  if (data.length > 0) {
    estadoId = data[0].id;
    if (data[0].dados && typeof data[0].dados === 'object' && Object.keys(data[0].dados).length) {
      return Object.assign(Store.defaultState(), data[0].dados);
    }
  }
  return null;
}

// Chaves "pesadas" do estado: vivem em tabelas próprias (não no blob). Usadas tanto
// para enxugar o blob (_flushEstado) quanto para, no boot, aplicar o blob só nas
// chaves leves sem sobrescrever o que as tabelas carregam.
const HEAVY_KEYS = ['produtos', 'servicos', 'protocolos', 'programas', 'propostas', 'precificacoes', 'custosFixos', 'custosVariaveis', 'profissionais', 'revisoes'];

// Grava no servidor com um pequeno atraso, para juntar as mudanças seguidas.
let salvarTimer = null;
let _savePendente = false;
async function _flushEstado() {
  if (configDirty && !_salvandoConfig) return;   // não descarrega pendências não salvas
  if (!_savePendente) return;
  _savePendente = false;
  clearTimeout(salvarTimer);
  if (!estadoId) estadoId = crypto.randomUUID();
  // Blob remoto ENXUTO: não guarda as fatias que já vivem em tabelas próprias
  // (catálogo, serviços, custos, propostas...). Isso deixava o blob enorme e o F5
  // lento.
  const slim = {}; Object.keys(state).forEach(k => { if (HEAVY_KEYS.indexOf(k) < 0) slim[k] = state[k]; });
  const { error } = await sb.from(TABELA_ESTADO).upsert({ id: estadoId, dados: slim }, { onConflict: 'id' });
  if (error) { _savePendente = true; console.error(error); toast('Não foi possível salvar: ' + error.message + '.', 'error');  }
}
function salvarRemoto() {
  _savePendente = true;
  clearTimeout(salvarTimer);
  salvarTimer = setTimeout(_flushEstado, 250);
}
// Descarrega o save pendente ao trocar de aba / recarregar / fechar — evita perder
// a última alteração (ex.: excluir um custo fixo e recarregar logo em seguida).
if (typeof window !== 'undefined') {
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') { descarregarDebounced(); _flushEstado(); } });
  window.addEventListener('pagehide', () => { descarregarDebounced(); _flushEstado(); });
  // Aviso do navegador ao fechar/recarregar com alterações não salvas em Configurações.
  window.addEventListener('beforeunload', (e) => { if (configDirty) { e.preventDefault(); e.returnValue = ''; } });
  // (Removido o handler global de mousedown/Esc que fechava os editores: agora
  // todos os editores são pop-up e fecham pelo próprio backdrop/Esc/Cancelar —
  // o handler antigo fechava o modal ao clicar na borda e descartava o rascunho.)
}

function toast(msg, tipo) {
  let wrap = document.querySelector('.toast-wrap');
  if (!wrap) { wrap = el('div', 'toast-wrap'); document.body.appendChild(wrap); }
  const t = el('div', 'toast' + (tipo ? ' ' + tipo : ''), msg);
  wrap.appendChild(t);
  setTimeout(() => t.remove(), 3500);
}

// Confirmação customizada (substitui o confirm() nativo do navegador).
// Devolve uma Promise<boolean>: resolve true no OK, false no Cancelar/Esc/clique-fora.
// Reaproveita as classes .modal/.modal-card já usadas no login.
function confirmar(mensagem, opts) {
  const o = opts || {};
  const titulo = o.titulo || 'Confirmar';
  const okLabel = o.okLabel || 'Confirmar';
  const cancelLabel = o.cancelLabel || 'Cancelar';
  const perigo = !!o.perigo;
  return new Promise(resolve => {
    const modal = el('div', 'modal');
    const backdrop = el('div', 'modal-backdrop');
    const card = el('div', 'modal-card');
    card.appendChild(el('h3', null, titulo));
    card.appendChild(el('p', null, mensagem));
    const actions = el('div', 'modal-actions');
    const btnCancel = el('button', 'btn btn-ghost', cancelLabel);
    const btnOk = el('button', 'btn ' + (perigo ? 'btn-danger' : 'btn-primary'), okLabel);
    actions.appendChild(btnCancel); actions.appendChild(btnOk);
    card.appendChild(actions);
    modal.appendChild(backdrop); modal.appendChild(card);
    document.body.appendChild(modal);
    let done = false;
    const fechar = (v) => {
      if (done) return; done = true;
      document.removeEventListener('keydown', onKey);
      modal.remove(); resolve(v);
    };
    const onKey = (e) => {
      if (e.key === 'Escape') { e.preventDefault(); fechar(false); }
      else if (e.key === 'Enter') { e.preventDefault(); fechar(true); }
    };
    btnOk.addEventListener('click', () => fechar(true));
    btnCancel.addEventListener('click', () => fechar(false));
    backdrop.addEventListener('click', () => fechar(false));
    document.addEventListener('keydown', onKey);
    btnOk.focus();
  });
}

// Migra produtos do modelo antigo (custoAquisicao) para o novo (variações/dosagens).
// Idempotente: só toca no que ainda não tem `variacoes`. Também garante variacaoId
// nos vínculos de serviços/protocolos.
function migrarModeloProdutos(state) {
  let mudou = false;
  (state.produtos || []).forEach(p => {
    if (!Array.isArray(p.variacoes)) {
      p.variacoes = [{ id: Store.uid(), dosagem: '', quantidadeEmbalagem: 1, custoEmbalagem: (p.custoAquisicao != null ? p.custoAquisicao : '') }];
      if (p.subcategoria == null) p.subcategoria = '';
      if (p.controlado == null) p.controlado = false;
      delete p.custoAquisicao;
      mudou = true;
    }
  });
  const primeiraVar = (pid) => { const p = (state.produtos || []).find(x => x.id === pid); return (p && p.variacoes && p.variacoes[0]) ? p.variacoes[0].id : undefined; };
  const fix = (l) => { if (l.variacaoId == null) { l.variacaoId = primeiraVar(l.produtoId); mudou = true; } };
  (state.servicos || []).forEach(s => (s.produtos || []).forEach(fix));
  (state.protocolos || []).forEach(pr => (pr.produtos || []).forEach(fix));
  return mudou;
}

// Carrega tudo do servidor e mostra a tela. Se a leitura falhar, para aqui: seguir com a tela vazia faria a
// pessoa gravar por cima do que já existe.
async function iniciar() {
  state = Store.defaultState();
  const remoto = await carregarEstadoRemoto();
  if (remoto) Object.keys(remoto).forEach(k => { if (HEAVY_KEYS.indexOf(k) < 0) state[k] = remoto[k]; });
  if (!state._tabelasMigradasV1) {
    // Primeira abertura da clínica: grava a lista padrão de custos de estrutura.
    await migrarCustosParaTabelas();
    await migrarPrecificacaoParaTabelas();
    await migrarPropostasParaTabelas();
    await migrarProdutosParaTabelas();
    await migrarRevisoesParaTabelas();
  }
  await Promise.all([
    carregarCustosDasTabelas(), carregarPrecificacaoDasTabelas(), carregarPropostasDasTabelas(),
    carregarProdutosDasTabelas(), carregarRevisoesDasTabelas(),
  ]);
  const primeira = !state._tabelasMigradasV1;
  state._tabelasMigradasV1 = true;

  // Migrações one-time AGORA (com o estado completo já vindo das tabelas).
  const migrou = migrarModeloProdutos(state);
  const migrou2 = migrarEstado();   // serviços tempo→profissionais; garante programas
  guardarCopia();
  if (primeira || migrou || migrou2) persistDireto();
  restaurarNav();   // volta pra "página" onde o usuário estava (F5 não joga pro início)
  renderAll();
  document.getElementById('carregando').remove();
  document.getElementById('app').hidden = false;   // agora sim: layout já montado, sem flash

  const _areaInicial = currentArea;
  (async () => {
    try { await sincronizarCatalogoParaProdutos(); await salvarTodosProdutos(); } catch (e) { console.error(e); }
    // Re-renderiza com o catálogo ligado — só se o usuário ainda está na mesma
    // área e não foi pro Estoque (pra não recarregar o iframe à toa).
    if (_areaInicial !== 'estoque') redesenharSemAtrapalhar(_areaInicial);
  })();
}

iniciar().catch(e => {
  console.error(e);
  const aviso = el('div', 'carregando-app');
  aviso.setAttribute('role', 'alert');
  aviso.appendChild(el('p', null, 'Não foi possível abrir a Precificação: ' + (e.message || 'erro desconhecido') + '.'));
  const tentar = el('button', 'btn btn-primary', 'Tentar de novo'); tentar.type = 'button';
  tentar.addEventListener('click', () => location.reload());
  aviso.appendChild(tentar);
  document.getElementById('carregando').replaceWith(aviso);
});
