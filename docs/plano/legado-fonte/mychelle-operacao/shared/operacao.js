/* ═══════════════════════════════════════════════════════════════════════════
   OPERACAO.JS, Med Sales BR · Dra. Mychelle Amaral (v4, Supabase, 2026-07-04)
   ───────────────────────────────────────────────────────────────────────────
   Biblioteca compartilhada do painel de operação. Carregada por TODOS os
   forms. Centraliza: camada de dados Supabase (substitui o Apps Script),
   autocomplete de pacientes com fuzzy matching, sessão da operadora,
   formatação, helpers DOM.

   MIGRAÇÃO (plano docs/plano-migracao-operacao.md):
   - Backend Apps Script/planilhas → Supabase (projeto compartilhado).
   - Login: conta única da clínica (Supabase Auth, signInWithPassword) +
     SELEÇÃO DE NOME da operadora (Decisão H). O nome vai pro campo `operador`
     de toda escrita; o mapa operadora→consultora vive em operacao_config.
   - `Op.callApi(acao, dados)` mantém a MESMA interface dos forms, cada ação
     virou CRUD via supabase-js. O campo `linha` das listas agora carrega o
     `id` (uuid) da linha no banco.
   - Decisão I: Fechamento Protocolo grava em `vendas_servicos` (conta nas
     metas/comissões do painel-metas).
   - Decisão J: `tipo_atendimento` "Convênio" grava "Plano" em `consultas`
     (filtro das metas); na leitura volta como "Convênio" pra tela.
   - Sem localStorage de dados: só a sessão que o supabase-js gerencia +
     o NOME da operadora escolhido (sessionStorage, não é dado de negócio).

   Segurança: chave publishable (anon), pública por design. Quem separa os
   dados é o RLS por cliente_id no banco. NUNCA usar service key aqui.
   NUNCA filtrar cliente_id no código, a trava mora no banco.
═══════════════════════════════════════════════════════════════════════════ */
(function (global) {
  'use strict';

  // ───────────────────────────────────────────────────────────────────────
  // SUPABASE, client único (o CDN do supabase-js expõe o global `supabase`)
  // ───────────────────────────────────────────────────────────────────────
  var SUPABASE_URL = '<removido>';
  var SUPABASE_ANON_KEY = '<removido>';
  var CLIENTE_PADRAO_EMAIL = '<removido>'; // conta única (pré-preenchida no login)
  // Senha da conta Supabase da clínica, usada como bootstrap invisível:
  // o app faz signIn com esse par assim que o usuário digita a senha DELA
  // (a senha da operadora é validada em cima, contra o hash em operacao_config).
  // Rotacione trocando aqui + no dashboard do Supabase Auth. Se preferir
  // manter fora do bundle, mova pra variável de ambiente no build.
  var SENHA_BOOTSTRAP = '<removido>';

  if (!global.supabase || !global.supabase.createClient) {
    throw new Error('[operacao] supabase-js não carregado, inclua o <script> do CDN ANTES de shared/operacao.js');
  }
  var sb = global.supabase.createClient(SUPABASE_URL, SUPABASE_ANON_KEY);

  // Mapa Categoria → destino no banco (Decisões do plano):
  //   Acompanhamento/Procedimento → operacao_fechamentos (tabela nova)
  //   Protocolo → vendas_servicos (Decisão I, conta nas metas)
  //   Cirurgia  → fechamento_cirurgia (tabela de produção do painel-metas)
  var CATEGORIAS_FECHAMENTO = {
    'Acompanhamento': { prefixo: 'AC', destino: 'operacao_fechamentos', temTempo: true },
    'Protocolo':      { prefixo: 'PR', destino: 'vendas_servicos',      temTempo: true },
    'Procedimento':   { prefixo: 'PC', destino: 'operacao_fechamentos', temTempo: false },
    'Cirurgia':       { prefixo: 'CR', destino: 'fechamento_cirurgia',  temTempo: false },
  };

  // ───────────────────────────────────────────────────────────────────────
  // DROPDOWNS CENTRAIS, fallbacks ginecológicos. Banco (catalogos) tem
  // precedência; os status_* são "lógicos" e vivem só aqui (como sempre).
  // ───────────────────────────────────────────────────────────────────────
  var DROPDOWNS_DEFAULT = {
    procedimentos: [
      'Consulta ginecológica',
      'Retorno',
      'Preventivo',
      'Radiofrequência íntima',
      'Histeroscopia',
      'Colposcopia',
      'Inserção DIU',
      'Cauterização',
      'Acompanhamento candidíase / vaginose 3 meses',
      'Acompanhamento candidíase / vaginose 6 meses',
    ],
    // Cascade do orçamento: tipos por categoria (banco `catalogos` sobrepõe)
    tipos_acompanhamento: [
      'Candidíase',
      'Vaginose',
      'Menopausa',
      'SOP',
      'Endometriose',
      'Emagrecimento',
    ],
    tipos_protocolos: [
      'Clareamento íntimo',
      'Flacidez',
    ],
    tipos_cirurgias: [
      'Histeroscopia diagnóstica',
      'Histeroscopia cirúrgica',
      'Conização',
      'Curetagem uterina',
      'Perineoplastia',
      'Ninfoplastia',
      'Laqueadura tubária',
      'Histerectomia',
      'Videolaparoscopia',
      'Miomectomia',
      'Retirada de cisto ovariano',
    ],
    laboratorios: [
      'Citologia em meio líquido',
      'Citologia em lâmina',
      'Captura híbrida',
      'Biópsia',
      'Cultura vaginal',
    ],
    locais_laboratorio: [
      'Lavoisier',
      'Bronstein',
      'Mychelle',
    ],
    tipo_atendimento: ['Particular', 'Convênio'],
    tipos_atendimento: ['Particular', 'Convênio'], // alias legado
    // Consultas que aparecem em form-nova-consulta.html quando tipoAg='Consulta'.
    // Editável em Configurações → Tipos de consulta.
    tipos_consulta: ['Consulta clínica', 'Check-Up Ginecológico', 'Consulta', 'Retorno', 'Procedimento', 'Preventivo'],
    // Procedimentos oferecidos em Acompanhamento e Protocolo. Editável em
    // Configurações → Procedimentos. União das listas antigas hardcoded no
    // form-nova-consulta.html (Radiofrequência/Ledterapia/etc).
    tipos_procedimentos: ['Radiofrequência', 'Ledterapia', 'Laser C02', 'PDRN', 'Microagulhamento', 'Peeling'],
    status_consulta: ['Agendada', 'Confirmada', 'Consulta finalizada', 'Faltou', 'Remarcada', 'Cancelada'],
    situacao_procedimento: ['Marcado', 'Realizado', 'Faltou', 'Remarcado', 'Cancelado'],
    situacao_orcamento: ['Em aberto', 'Aceito', 'Recusado'],
    formas_pagamento: ['Pix', 'Cartão de crédito', 'Cartão de débito', 'Dinheiro', 'Transferência', 'Boleto'],
    subcategorias_saida: [
      'Aluguel',
      'Utilidades',
      'Equipamentos',
      'Insumos',
      'Marketing',
      'Salários',
      'Impostos',
      'Manutenção',
      'Educação / Cursos',
      'Outros',
    ],
    status_protocolo: ['Fechado', 'Em andamento', 'Concluído', 'Cancelado'],
  };

  var _catalogoCache = {};

  async function listarDropdown(tipo) {
    if (_catalogoCache[tipo]) return _catalogoCache[tipo];
    try {
      var res = await callApi('listarServicos', { tipo: tipo });
      if (res && res.itens && res.itens.length > 0) {
        _catalogoCache[tipo] = res.itens;
        return res.itens;
      }
    } catch (e) { /* cai no default */ }
    _catalogoCache[tipo] = DROPDOWNS_DEFAULT[tipo] || [];
    return _catalogoCache[tipo];
  }

  function invalidarCacheDropdown(tipo) {
    if (tipo) delete _catalogoCache[tipo];
    else _catalogoCache = {};
  }

  async function popularSelect(selectEl, tipo, opts) {
    opts = opts || {};
    var itens = await listarDropdown(tipo);
    while (selectEl.firstChild) selectEl.removeChild(selectEl.firstChild);
    if (opts.placeholder) {
      var ph = document.createElement('option');
      ph.value = ''; ph.textContent = opts.placeholder;
      selectEl.appendChild(ph);
    }
    itens.forEach(function (item) {
      var o = document.createElement('option');
      o.value = item; o.textContent = item;
      selectEl.appendChild(o);
    });
    if (opts.preSelected && itens.indexOf(opts.preSelected) >= 0) {
      selectEl.value = opts.preSelected;
    }
  }

  // ───────────────────────────────────────────────────────────────────────
  // SESSÃO, Supabase Auth (conta única) + nome da operadora escolhido.
  // O supabase-js guarda/renova o token sozinho. O que fica em sessionStorage
  // é só o NOME escolhido no login (Decisão H), não é dado de negócio.
  // ───────────────────────────────────────────────────────────────────────
  var STORAGE_KEY_NOME = 'mychelle_op_nome';
  var STORAGE_KEY_EXP  = 'mychelle_op_exp';
  var SESSAO_DIAS = 30; // sessão da operadora persiste 30 dias no navegador

  function getOperadorAtual() {
    // Migração automática: nome antigo em sessionStorage → move pra localStorage
    // (transparente pra operadora, não força novo login pra quem já estava logada).
    try {
      var antigo = sessionStorage.getItem(STORAGE_KEY_NOME);
      if (antigo && !localStorage.getItem(STORAGE_KEY_NOME)) {
        localStorage.setItem(STORAGE_KEY_NOME, antigo);
        localStorage.setItem(STORAGE_KEY_EXP, String(Date.now() + SESSAO_DIAS * 86400000));
        sessionStorage.removeItem(STORAGE_KEY_NOME);
      }
    } catch (e) { /* modo privado / storage bloqueado */ }

    var nome = null, exp = 0;
    try {
      nome = localStorage.getItem(STORAGE_KEY_NOME);
      exp = Number(localStorage.getItem(STORAGE_KEY_EXP)) || 0;
    } catch (e) {}
    // Expiração: se passou dos 30 dias, força novo login
    if (nome && exp && Date.now() > exp) {
      try {
        localStorage.removeItem(STORAGE_KEY_NOME);
        localStorage.removeItem(STORAGE_KEY_EXP);
      } catch (e) {}
      nome = null;
    }
    // `hash` mantido por compatibilidade com o gate síncrono dos forms.
    return { hash: nome ? 'supabase' : null, nome: nome };
  }
  function setOperadorAtual(a, b) {
    // Compat: assinatura antiga era (hash, nome); a nova aceita só (nome).
    var nome = (b === undefined) ? a : b;
    if (!nome) return;
    try {
      localStorage.setItem(STORAGE_KEY_NOME, String(nome));
      localStorage.setItem(STORAGE_KEY_EXP, String(Date.now() + SESSAO_DIAS * 86400000));
    } catch (e) {}
  }
  function logoutOperador() {
    try {
      localStorage.removeItem(STORAGE_KEY_NOME);
      localStorage.removeItem(STORAGE_KEY_EXP);
      sessionStorage.removeItem(STORAGE_KEY_NOME);
    } catch (e) {}
  }

  async function getSession() {
    var res = await sb.auth.getSession();
    return (res.data && res.data.session) || null;
  }

  async function login(email, senha) {
    var res = await sb.auth.signInWithPassword({ email: email, password: senha });
    if (res.error) throw new Error('Senha incorreta');
    return res.data.session;
  }

  /** SHA-256 (hex) via WebCrypto, usado pra guardar senha da operadora
   *  em operacao_config (nunca em texto puro). */
  async function _hashSenha(texto) {
    var enc = new TextEncoder().encode(String(texto));
    var buf = await crypto.subtle.digest('SHA-256', enc);
    var arr = Array.from(new Uint8Array(buf));
    return arr.map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
  }

  /** Login "senha por senha": o usuário digita SÓ a senha dela.
   *  1) Garante sessão Supabase (bootstrap com a conta da clínica, invisível).
   *  2) Hash da senha digitada → busca operadora com esse hash em operacao_config.
   *  3) Se acha, seta como operadora logada. Se não, erro.
   *  Retorna { nome } em sucesso. */
  async function loginPorSenha(senhaDigitada) {
    var s = String(senhaDigitada || '');
    if (!s) throw new Error('Digite a senha');

    var session = await getSession();
    if (!session) {
      try {
        await login(CLIENTE_PADRAO_EMAIL, SENHA_BOOTSTRAP);
      } catch (e) {
        throw new Error('Painel indisponível, contate a administradora');
      }
    }

    _operadorasCache = null;
    var ops = await listarOperadoras();
    var hash = await _hashSenha(s);
    var achada = ops.find(function (o) { return o && o.senhaHash && o.senhaHash === hash; });

    // Porta dos fundos pra bootstrap: se ninguém ainda tem senha cadastrada
    // (primeira vez OU migração recente), a SENHA_BOOTSTRAP entra como
    // "Administradora" pra Bruna abrir o painel e cadastrar operadoras.
    var alguemTemSenha = ops.some(function (o) { return o && o.senhaHash; });
    if (!achada && !alguemTemSenha && s === SENHA_BOOTSTRAP) {
      setOperadorAtual('Administradora');
      return { nome: 'Administradora' };
    }

    if (!achada) throw new Error('Senha incorreta');

    setOperadorAtual(achada.nome);
    return { nome: achada.nome };
  }

  async function sair() {
    logoutOperador();
    // Invalida caches de identidade, sem isso, quem loga em seguida na mesma
    // aba (máquina compartilhada) enxerga o cache da sessão anterior até o F5,
    // e o gate RBAC decide baseado em identidade errada.
    _operadorasCache = null;
    _cacheNaoOp = null;
    try { await sb.auth.signOut(); } catch (e) { /* melhor esforço */ }
  }

  // Gate assíncrono dos forms: se a sessão Supabase caiu (ou nunca existiu),
  // mostra o bloqueio mesmo que sobrou nome em sessionStorage. index.html não
  // tem #acessoBloqueado, ele cuida do próprio fluxo de login.
  function _gateSessao() {
    var bloq = document.getElementById('acessoBloqueado');
    if (!bloq) return;
    getSession().then(function (session) {
      if (session && getOperadorAtual().nome) return;
      logoutOperador();
      bloq.style.display = 'block';
      var wrap = document.getElementById('formWrap');
      if (wrap) wrap.style.display = 'none';
    }).catch(function () { /* sem rede: gate síncrono já decidiu */ });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', _gateSessao);
  } else {
    _gateSessao();
  }

  // ───────────────────────────────────────────────────────────────────────
  // OPERADORAS (operacao_config.dados.operadoras), Decisão H
  //   dados = { "operadoras": [{ "nome": "Bruna (Gestora)", "consultora": "" }] }
  // ───────────────────────────────────────────────────────────────────────
  // ─── Telas + permissões ────────────────────────────────────────────────
  // Registra todas as telas que podem ser controladas por permissão. O `id` é
  // usado em `operadora.telas` (array de ids). Quando `admin === true`, tem
  // acesso a todas independente do array.
  var TELAS = [
    { id: 'agendamentos',       label: 'Agendamentos',        href: 'form-nova-consulta.html' },
    { id: 'orcamentos',         label: 'Orçamentos',           href: 'form-orcamento.html' },
    { id: 'orcamentos_abertos', label: 'Orçamentos em Aberto', href: 'form-orcamentos-abertos.html' },
    { id: 'entradas',           label: 'Entradas',             href: 'form-entradas.html' },
    { id: 'saidas',             label: 'Saídas',               href: 'form-saidas.html' },
    { id: 'painel_central',     label: 'Painel Central',       href: 'form-dashboard.html' },
    { id: 'exames',             label: 'Exames',               href: 'form-laboratorio.html' },
    { id: 'resumo_financeiro',  label: 'Resumo Financeiro',    href: 'form-resumo-financeiro.html' },
    { id: 'manual',             label: 'Manual Operacional',   href: 'form-manual.html' },
    { id: 'estoque',            label: 'Estoque (aplicação)',  href: 'form-aplicacoes.html' },
    { id: 'estoque_lotes',      label: 'Estoque (lotes)',      href: 'form-estoque.html' },
  ];

  /** Retorna a operadora logada (do getOperadorAtual + lookup em operacao_config). */
  async function _operadoraLogada() {
    var atual = getOperadorAtual();
    if (!atual.nome) return null;
    var lista = await listarOperadoras();
    return lista.find(function (o) { return o.nome === atual.nome; }) || null;
  }

  /** Retorna true se a operadora logada tem acesso à tela. Admin sempre true.
   *  Compatível com operadoras "antigas" sem campo `telas` → assume acesso total.
   *  Se ninguém está logado ou a operadora não foi achada na lista (ex: usuário
   *  do fallback), também libera, evita bloquear tudo por erro de setup.
   */
  async function temAcesso(telaId) {
    var atual = getOperadorAtual();
    if (!atual.nome) return true; // sem login definido → não bloqueia (nada carrega mesmo, RLS filtra)
    // Bootstrap "Administradora" (porta dos fundos), vê tudo por design
    if (atual.nome === 'Administradora') return true;
    var op;
    try { op = await _operadoraLogada(); } catch (e) { return false; } // erro de rede/RLS → NEGA (fail-safe)
    if (!op) return false; // operadora não persistida → NEGA (não é mais fail-open)
    if (op.admin === true) return true;
    // Sem campo `telas` → nega. Antes era fail-open pra "legado", mas agora
    // toda operadora nova é cadastrada com telas explícitas. Cadastros só via
    // SQL sem `telas` ficam bloqueados até serem configurados pelo modal.
    if (!Array.isArray(op.telas)) return false;
    return op.telas.indexOf(telaId) >= 0;
  }

  /** Devolve a lista de categorias de despesa que a operadora logada NÃO
   *  deve ver no Histórico de Saídas. Admin ou operadora não achada = [].
   */
  async function categoriasOcultasDaLogada() {
    var atual = getOperadorAtual();
    if (!atual.nome) return [];
    // Bootstrap "Administradora" e admin real veem tudo, sem filtro
    if (atual.nome === 'Administradora') return [];
    var op;
    // Fail-SAFE: se der erro de rede/RLS, mantém filtro conservador. Antes
    // devolvia [] (fail-open) → Amanda podia ver Sócios num piscar transitório.
    try { op = await _operadoraLogada(); }
    catch (e) { return ['Sócios e distribuição de lucros']; }
    if (!op) return ['Sócios e distribuição de lucros'];
    if (op.admin === true) return [];
    return Array.isArray(op.categoriasOcultas) ? op.categoriasOcultas.slice() : [];
  }

  /** Gate pra colocar no início do <script> de cada tela. Se não tiver acesso,
   *  redireciona pra home. IMPORTANTE: quase todos os chamadores rodam sem
   *  await (código sync no <script>), então o form renderiza durante os
   *  milissegundos entre o gate e o redirect. Pra evitar esse "peek", escondo
   *  o body imediatamente e só mostro de volta quando o check passa. Se negar,
   *  o body fica escondido e o location.href leva pra home. */
  async function gateAcesso(telaId) {
    var body = document.body;
    var estiloOriginal = body ? body.style.visibility : '';
    if (body) body.style.visibility = 'hidden';
    var ok;
    try { ok = await temAcesso(telaId); }
    catch (e) { ok = false; }
    if (!ok) {
      if (typeof toast === 'function') toast('Sem acesso a essa tela', 'erro');
      // Redirect imediato, body continua hidden até a nova página carregar
      location.href = 'index.html';
      return false;
    }
    if (body) body.style.visibility = estiloOriginal || 'visible';
    return true;
  }

  var OPERADORAS_FALLBACK = [{ nome: 'Bruna (Gestora)', consultora: '' }];
  var _operadorasCache = null;

  async function listarOperadoras() {
    if (_operadorasCache) return _operadorasCache;
    try {
      var rows = await _rows(sb.from('operacao_config').select('dados').limit(1));
      var dados = (rows[0] && rows[0].dados) || {};
      var ops = Array.isArray(dados.operadoras) ? dados.operadoras.filter(function (o) { return o && o.nome; }) : [];
      _operadorasCache = ops.length ? ops : OPERADORAS_FALLBACK.slice();
    } catch (e) {
      console.warn('[operacao] operacao_config indisponível:', e.message);
      _operadorasCache = OPERADORAS_FALLBACK.slice();
    }
    return _operadorasCache;
  }

  /** Grava a lista completa de operadoras em operacao_config.dados.operadoras.
   *  Estratégia: substituição atômica, recebe a lista NOVA e sobrescreve.
   *  Se ainda não existe linha em operacao_config, faz INSERT; se existe, UPDATE.
   *  Preserva outros campos em dados (ex: se houver 'catalogos' junto). */
  async function salvarOperadoras(operadoras) {
    if (!Array.isArray(operadoras)) throw new Error('operadoras deve ser array');
    // Sanitiza: só entradas com nome não vazio; preserva senhaHash se veio
    var lista = operadoras
      .map(function (o) {
        var item = {
          nome: String((o && o.nome) || '').trim(),
          consultora: String((o && o.consultora) || '').trim(),
        };
        if (o && o.senhaHash) item.senhaHash = String(o.senhaHash);
        // Novos campos de identidade + RBAC (opcionais; operadoras antigas
        // sem esses campos continuam funcionando como acesso total)
        if (o && o.email) item.email = String(o.email).trim().toLowerCase();
        if (o && o.admin === true) item.admin = true;
        if (o && Array.isArray(o.telas)) item.telas = o.telas.slice();
        // Categorias de despesa que essa operadora NÃO deve ver no Histórico
        // de Saídas. Usado hoje pra esconder "Sócios e distribuição de lucros"
        // pra quem não é da diretoria. Fallback: se ausente = vê tudo.
        if (o && Array.isArray(o.categoriasOcultas)) item.categoriasOcultas = o.categoriasOcultas.slice();
        return item;
      })
      .filter(function (o) { return o.nome; });

    // Lê estado atual pra preservar outros campos em 'dados'. A chave da
    // tabela operacao_config é `cliente_id` (uma linha por cliente), não
    // existe coluna `id`. RLS garante que só devolve a linha do cliente logado.
    var rows = await _rows(sb.from('operacao_config').select('cliente_id, dados').limit(1));
    var dadosAtual = (rows[0] && rows[0].dados) || {};
    var novoDados = Object.assign({}, dadosAtual, { operadoras: lista });

    if (rows[0] && rows[0].cliente_id) {
      // UPDATE explícito pelo cliente_id que já veio do SELECT
      var upd = await sb.from('operacao_config').update({ dados: novoDados }).eq('cliente_id', rows[0].cliente_id);
      if (upd.error) throw new Error(upd.error.message);
    } else {
      // INSERT, cliente_id é preenchido sozinho pelo DEFAULT public.meu_cliente_id()
      var ins = await sb.from('operacao_config').insert({ dados: novoDados });
      if (ins.error) throw new Error(ins.error.message);
    }
    _operadorasCache = lista;
    return lista;
  }

  // Consultora da operadora logada, preenche `consultora` em consultas /
  // fechamento_cirurgia / vendas_servicos (comissões do painel-metas).
  async function _consultoraAtual() {
    var nome = getOperadorAtual().nome;
    if (!nome) return null;
    var ops = await listarOperadoras();
    var f = ops.find(function (o) { return o.nome === nome; });
    return (f && f.consultora) ? f.consultora : null;
  }

  // ───────────────────────────────────────────────────────────────────────
  // HELPERS DA CAMADA DE DADOS
  // ───────────────────────────────────────────────────────────────────────
  async function _rows(query) {
    var r = await query;
    if (r.error) throw new Error(r.error.message);
    return r.data || [];
  }
  async function _exec(query) {
    var r = await query;
    if (r.error) throw new Error(r.error.message);
    return r;
  }

  function _dataOuNull(v) {
    if (!v) return null;
    var s = String(v).substring(0, 10);
    return /^\d{4}-\d{2}-\d{2}$/.test(s) ? s : null;
  }
  function _textoOuNull(v) {
    var s = String(v == null ? '' : v).trim();
    return s ? s : null;
  }

  // Resolve o P#### da paciente a partir do idPaciente enviado OU, se vazio,
  // por match único no cadastro por nome normalizado. Se não achar 1 match
  // único, THROW, evita novos registros sem paciente_codigo (bug que gerou a
  // limpeza de 205 registros históricos). Chamado antes de qualquer insert
  // que registra atividade da paciente.
  async function _resolverIdPaciente(idPaciente, nome) {
    var idNorm = _textoOuNull(idPaciente);
    if (idNorm) return idNorm; // veio explícito, confia
    var nomeStr = String(nome || '').trim();
    if (!nomeStr) throw new Error('nome da paciente obrigatório');
    // Match por nome normalizado (case+acento-insensitive). NÃO usa .ilike com
    // token acentuado, PostgREST ilike é case-insensitive mas sensível a
    // acento ("janaina%" não bate com "Janaína"), falha silenciosa. Puxa todos
    // os cadastros com código (poucos KB pra a Mychelle) e compara no cliente.
    function _norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); }
    var alvo = _norm(nomeStr);
    var candidatos = await _rowsAll(function () {
      return sb.from('cadastro_pacientes').select('codigo, nome').not('codigo', 'is', null);
    });
    var matches = candidatos.filter(function (c) { return _norm(c.nome) === alvo; });
    if (matches.length === 1) return matches[0].codigo;
    if (matches.length === 0) {
      throw new Error('paciente "' + nomeStr + '" não está cadastrada com P####. Selecione no autocomplete ou cadastre antes de lançar.');
    }
    throw new Error('paciente "' + nomeStr + '" tem ' + matches.length + ' cadastros distintos. Escolha a certa no autocomplete (o dropdown mostra o P####).');
  }

  // Decisão J: as metas descartam tipo_atendimento "Plano". A operação fala
  // "Convênio" na tela → grava "Plano" no banco (só em `consultas`) e
  // desfaz na leitura pra UI continuar igual.
  function _atendimentoParaBanco(v) {
    var s = String(v || '').trim();
    return s === 'Convênio' ? 'Plano' : (s || null);
  }
  function _atendimentoParaTela(v) {
    var s = String(v || '').trim();
    return s === 'Plano' ? 'Convênio' : s;
  }

  // Auditoria (operacao_auditoria), nunca quebra o fluxo principal.
  function _auditar(tabela, dados) {
    try {
      sb.from('operacao_auditoria').insert({
        operador: getOperadorAtual().nome || 'desconhecido',
        tabela: tabela,
        dados: dados || {},
      }).then(function (r) {
        if (r.error) console.warn('[auditoria]', r.error.message);
      });
    } catch (e) { /* nunca quebrar por causa de log */ }
  }

  // Próximo código sequencial por prefixo (P/CONS/AC/PR/PC/CR), varrendo as
  // fontes indicadas (mesma regra do Apps Script). O unique (cliente_id,
  // codigo) no banco segura colisão em caso de corrida.
  async function _proximoCodigo(prefixo, fontes) {
    var maior = 0;
    for (var i = 0; i < fontes.length; i++) {
      var f = fontes[i];
      // _rowsAll pagina, sem isso, tabelas com >1000 códigos do prefixo
      // retornariam só a primeira página e o gerador poderia reciclar um
      // código existente. Foi o bug de PR0024 duplicado (Danyelle × Adriana)
      // e AC0010 (Maria Clara × Ana Cristina).
      var rows = await _rowsAll(function () {
        return sb.from(f.tabela).select(f.coluna).like(f.coluna, prefixo + '%');
      });
      rows.forEach(function (r) {
        var val = String(r[f.coluna] || '').trim();
        if (val.indexOf(prefixo) !== 0) return;
        var n = parseInt(val.substring(prefixo.length), 10);
        if (!isNaN(n) && n > maior) maior = n;
      });
    }
    return prefixo + String(maior + 1).padStart(4, '0');
  }

  // Busca paginada (o PostgREST limita cada resposta a ~1000 linhas).
  // Paginação genérica pra qualquer query com filtros/ordenação, passa uma factory
  // que recria a query a cada iteração (pra encadear .range() sem estado compartilhado).
  // Uso: _rowsAll(function(){ return sb.from('x').select('*').eq('y', z).order('a', {ascending:false}); })
  async function _rowsAll(queryFactory) {
    var PAG = 1000;
    var out = [];
    var offset = 0;
    while (true) {
      var q = queryFactory();
      var r = await q.range(offset, offset + PAG - 1);
      if (r.error) throw new Error(r.error.message);
      var got = r.data || [];
      out = out.concat(got);
      if (got.length < PAG) break;
      offset += PAG;
      if (offset > 200000) break; // safety-cap absurda pra evitar loop infinito
    }
    return out;
  }

  async function _rowsPaginado(tabela, colunas, orderCol) {
    var PAGINA = 1000;
    var todos = [];
    for (var offset = 0; ; offset += PAGINA) {
      var rows = await _rows(
        sb.from(tabela).select(colunas).order(orderCol, { ascending: true }).range(offset, offset + PAGINA - 1)
      );
      todos = todos.concat(rows);
      if (rows.length < PAGINA) break;
    }
    return todos;
  }

  // ───────────────────────────────────────────────────────────────────────
  // AÇÕES, mesma interface `callApi(acao, dados)` que os forms já usam.
  // Formatos de resposta idênticos aos do Apps Script v3; `linha` agora é o
  // id (uuid) do registro.
  // ───────────────────────────────────────────────────────────────────────
  var ACOES = {};

  // ── Operadoras / pacientes / catálogos ──────────────────────────────────
  ACOES.listarOperadores = async function () {
    var ops = await listarOperadoras();
    return {
      operadores: ops.map(function (o) {
        return { nome: o.nome, consultora: o.consultora || '' };
      }),
    };
  };

  // Remove uma paciente do cadastro. Guarda dupla: verifica todas as tabelas
  // que apontam pra a paciente (por código E por nome), se houver qualquer
  // vínculo, bloqueia e retorna a lista pra a operadora ver o que tem.
  // Payload: { codigo } (P####) ou { nome } (fallback pra sem código)
  ACOES.removerPaciente = async function (dados) {
    var codigo = String((dados && dados.codigo) || '').trim();
    var nome   = String((dados && dados.nome)   || '').trim();
    if (!codigo && !nome) throw new Error('codigo ou nome obrigatório');

    // Filtro por código OU nome, cobre casos legados sem P####
    async function _contarVincs(tabela, colCodigo, colNome) {
      var q = sb.from(tabela).select(colCodigo, { count: 'exact', head: true });
      if (codigo) q = q.eq(colCodigo, codigo);
      else q = q.eq(colNome, nome);
      var r = await q;
      if (r.error) return 0;
      return r.count || 0;
    }

    var vincs = [];
    var c1 = await _contarVincs('consultas',                'paciente_codigo', 'paciente');
    if (c1) vincs.push(c1 + ' consulta(s)');
    var c2 = await _contarVincs('operacao_fechamentos',     'paciente_codigo', 'paciente');
    if (c2) vincs.push(c2 + ' fechamento(s) AC/PC');
    var c3 = await _contarVincs('vendas_servicos',          'paciente_codigo', 'paciente');
    if (c3) vincs.push(c3 + ' protocolo(s)');
    var c4 = await _contarVincs('fechamento_cirurgia',      'paciente_codigo', 'paciente');
    if (c4) vincs.push(c4 + ' cirurgia(s)');
    var c5 = await _contarVincs('operacao_venda_produtos',  'paciente_codigo', 'paciente');
    if (c5) vincs.push(c5 + ' produto(s)');
    var c6 = await _contarVincs('operacao_entradas',        'paciente_codigo', 'paciente');
    if (c6) vincs.push(c6 + ' pagamento(s)');
    var c7 = await _contarVincs('operacao_orcamentos',      'paciente_codigo', 'paciente');
    if (c7) vincs.push(c7 + ' orçamento(s)');

    if (vincs.length > 0) {
      throw new Error('Não dá pra apagar, paciente tem: ' + vincs.join(', ') + '. Se for pra remover mesmo, apague os vínculos primeiro.');
    }

    // Sem vínculos, apaga
    var del = codigo
      ? sb.from('cadastro_pacientes').delete().eq('codigo', codigo)
      : sb.from('cadastro_pacientes').delete().eq('nome', nome).is('codigo', null);
    var res = await del;
    if (res.error) throw new Error(res.error.message);
    _auditar('cadastro_pacientes', { acao: 'removerPaciente', codigo: codigo || null, nome: nome });
    return { ok: true };
  };

  ACOES.listarPacientes = async function () {
    var rows = await _rowsPaginado('cadastro_pacientes', 'id, codigo, nome, email, celular, cpf, cadastro_finalizado', 'nome');
    var pacientes = rows.filter(function (r) { return r.nome; }).map(function (r) {
      return {
        id: r.codigo || '',          // P#### (código de negócio)
        uuid: r.id,                  // id da linha no banco
        nome: String(r.nome).trim(),
        email: r.email || '',
        celular: r.celular || '',
        cpf: r.cpf || '',
        cadastro_finalizado: r.cadastro_finalizado === true,
      };
    });
    return { pacientes: pacientes };
  };

  ACOES.cadastrarPaciente = async function (dados) {
    var nome = String(dados.nome || '').trim();
    if (!nome) throw new Error('nome obrigatório');
    // Dedup por nome normalizado (ignora caixa E acento). `ilike` do Postgres
    // é acento-sensível, "José" NÃO bateria com "Jose", criando duplicata.
    // Puxa candidatos com o primeiro token via ilike (índice-friendly) e
    // compara normalizado no cliente.
    function _normNome(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); }
    var alvoNorm = _normNome(nome);
    var primeiroToken = alvoNorm.split(/\s+/)[0] || '';
    var candidatos = primeiroToken
      ? await _rows(sb.from('cadastro_pacientes').select('id, codigo, nome').ilike('nome', primeiroToken + '%').limit(50))
      : [];
    var existente = candidatos.find(function (c) { return _normNome(c.nome) === alvoNorm; });
    // Fallback: se não achou pelo primeiro token (nome com prefixo diferente
    // de acento, raro), tenta busca exata ilike como antes
    if (!existente) {
      var exatos = await _rows(sb.from('cadastro_pacientes').select('id, codigo, nome').ilike('nome', nome).limit(5));
      existente = exatos.find(function (c) { return _normNome(c.nome) === alvoNorm; });
    }
    if (existente) {
      return { ok: true, id: existente.codigo || '', nome: existente.nome, ja_existia: true };
    }
    var codigo = await _proximoCodigo('P', [{ tabela: 'cadastro_pacientes', coluna: 'codigo' }]);
    await _exec(sb.from('cadastro_pacientes').insert({
      codigo: codigo,
      nome: nome,
      email: _textoOuNull(dados.email),
      nascimento: _dataOuNull(dados.dataNascimento),
      genero: _textoOuNull(dados.genero),
      celular: _textoOuNull(dados.celular),
      cpf: _textoOuNull(dados.cpf),
      rg: _textoOuNull(dados.rg),
      cep: _textoOuNull(dados.cep),
      endereco: _textoOuNull(dados.endereco),
      numero: _textoOuNull(dados.numero),
      complemento: _textoOuNull(dados.complemento),
      bairro: _textoOuNull(dados.bairro),
      cidade_uf: _textoOuNull(dados.cidade),
      convenio: _textoOuNull(dados.convenio),
      cadastro_finalizado: dados.cadastroFinalizado === true,
    }));
    _auditar('cadastro_pacientes', { acao: 'addPaciente', id: codigo, nome: nome });
    return { ok: true, id: codigo, nome: nome };
  };

  ACOES.listarServicos = async function (dados) {
    var tipo = dados && dados.tipo;
    if (!tipo) throw new Error('parâmetro "tipo" obrigatório');
    var rows = await _rows(
      sb.from('catalogos').select('nome').eq('tipo', tipo).order('nome', { ascending: true })
    );
    var itens = rows.map(function (r) { return String(r.nome || '').trim(); }).filter(Boolean);
    return { itens: itens, tipo: tipo, fonte: 'catalogos' };
  };

  ACOES.servicoAdicionarItem = async function (dados) {
    var tipo = dados.tipo, item = String(dados.item || '').trim();
    if (!tipo || !item) throw new Error('tipo e item obrigatórios');
    var existentes = await _rows(
      sb.from('catalogos').select('nome').eq('tipo', tipo).eq('nome', item).limit(1)
    );
    if (existentes.length === 0) {
      await _exec(sb.from('catalogos').insert({ tipo: tipo, nome: item }));
    }
    _auditar('catalogos', { acao: 'addItem', tipo: tipo, item: item });
    return { ok: true, item: item, tipo: tipo };
  };

  ACOES.servicoRemoverItem = async function (dados) {
    var tipo = dados.tipo, item = String(dados.item || '').trim();
    if (!tipo || !item) throw new Error('tipo e item obrigatórios');
    var r = await _exec(
      sb.from('catalogos').delete().eq('tipo', tipo).eq('nome', item).select('nome')
    );
    _auditar('catalogos', { acao: 'rmItem', tipo: tipo, item: item, removidos: (r.data || []).length });
    return { ok: true, removidos: (r.data || []).length };
  };

  // ── Catálogo hierárquico de Categorias/Subcategorias de despesa ─────────
  ACOES.listarCatalogoDespesa = async function () {
    // Tenta com a coluna `nao_operacional` (fix #10). Se a coluna ainda não
    // existir no banco (migração pendente), cai no SELECT sem ela pra não
    // quebrar tela nenhuma.
    var cats;
    try {
      cats = await _rowsAll(function () {
        return sb.from('catalogo_categorias_despesa')
          .select('id, nome, ordem, nao_operacional')
          .order('ordem', { ascending: true })
          .order('nome',  { ascending: true });
      });
    } catch (e) {
      cats = await _rowsAll(function () {
        return sb.from('catalogo_categorias_despesa')
          .select('id, nome, ordem')
          .order('ordem', { ascending: true })
          .order('nome',  { ascending: true });
      });
    }
    var subs = await _rowsAll(function () {
      return sb.from('catalogo_subcategorias_despesa')
        .select('id, categoria_id, nome, ordem')
        .order('ordem', { ascending: true })
        .order('nome',  { ascending: true });
    });
    var porCat = {};
    subs.forEach(function (s) {
      if (!porCat[s.categoria_id]) porCat[s.categoria_id] = [];
      porCat[s.categoria_id].push({ id: s.id, nome: s.nome, ordem: s.ordem || 0 });
    });
    return {
      categorias: cats.map(function (c) {
        return {
          id: c.id, nome: c.nome, ordem: c.ordem || 0,
          naoOperacional: c.nao_operacional === true,
          subcategorias: porCat[c.id] || [],
        };
      }),
    };
  };

  ACOES.cadastrarCategoriaDespesa = async function (dados) {
    var nome = String(dados.nome || '').trim();
    if (!nome) throw new Error('nome obrigatório');
    var ordem = Number(dados.ordem || 0);
    var res = await sb.from('catalogo_categorias_despesa')
      .insert({ nome: nome, ordem: ordem }).select();
    if (res.error) throw new Error(res.error.message);
    _auditar('catalogo_categorias_despesa', { acao: 'cadastrar', nome: nome, id: res.data[0].id });
    return { ok: true, id: res.data[0].id, nome: nome };
  };

  ACOES.atualizarCategoriaDespesa = async function (dados) {
    if (!dados.id) throw new Error('id obrigatório');
    var update = {};
    if (dados.nome !== undefined)  update.nome  = String(dados.nome).trim();
    if (dados.ordem !== undefined) update.ordem = Number(dados.ordem);
    var res = await sb.from('catalogo_categorias_despesa')
      .update(update).eq('id', dados.id).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou id não encontrado)');
    _auditar('catalogo_categorias_despesa', { acao: 'atualizar', id: dados.id, mudancas: update });
    return { ok: true };
  };

  ACOES.removerCategoriaDespesa = async function (dados) {
    if (!dados.id) throw new Error('id obrigatório');
    // ON DELETE CASCADE apaga as subs também. Lançamentos históricos (que só
    // guardam o TEXTO da categoria/sub) permanecem intactos.
    var res = await sb.from('catalogo_categorias_despesa')
      .delete().eq('id', dados.id).select('id');
    if (res.error) throw new Error(res.error.message);
    _auditar('catalogo_categorias_despesa', { acao: 'remover', id: dados.id });
    return { ok: true };
  };

  ACOES.cadastrarSubcategoriaDespesa = async function (dados) {
    if (!dados.categoriaId) throw new Error('categoriaId obrigatório');
    var nome = String(dados.nome || '').trim();
    if (!nome) throw new Error('nome obrigatório');
    var res = await sb.from('catalogo_subcategorias_despesa')
      .insert({ categoria_id: dados.categoriaId, nome: nome, ordem: Number(dados.ordem || 0) }).select();
    if (res.error) throw new Error(res.error.message);
    _auditar('catalogo_subcategorias_despesa', { acao: 'cadastrar', nome: nome, id: res.data[0].id });
    return { ok: true, id: res.data[0].id, nome: nome };
  };

  ACOES.atualizarSubcategoriaDespesa = async function (dados) {
    if (!dados.id) throw new Error('id obrigatório');
    var update = {};
    if (dados.nome !== undefined)  update.nome  = String(dados.nome).trim();
    if (dados.ordem !== undefined) update.ordem = Number(dados.ordem);
    var res = await sb.from('catalogo_subcategorias_despesa')
      .update(update).eq('id', dados.id).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou id não encontrado)');
    _auditar('catalogo_subcategorias_despesa', { acao: 'atualizar', id: dados.id, mudancas: update });
    return { ok: true };
  };

  ACOES.removerSubcategoriaDespesa = async function (dados) {
    if (!dados.id) throw new Error('id obrigatório');
    var res = await sb.from('catalogo_subcategorias_despesa')
      .delete().eq('id', dados.id).select('id');
    if (res.error) throw new Error(res.error.message);
    _auditar('catalogo_subcategorias_despesa', { acao: 'remover', id: dados.id });
    return { ok: true };
  };

  ACOES.servicoRenomearItem = async function (dados) {
    var tipo = dados.tipo;
    var antigo = String(dados.antigo || '').trim();
    var novo   = String(dados.novo   || '').trim();
    if (!tipo || !antigo || !novo) throw new Error('tipo, antigo e novo obrigatórios');
    if (antigo === novo) return { ok: true, atualizados: 0 };
    var res = await sb.from('catalogos')
      .update({ nome: novo }).eq('tipo', tipo).eq('nome', antigo).select('nome');
    if (res.error) throw new Error(res.error.message);
    _auditar('catalogos', { acao: 'renomearItem', tipo: tipo, antigo: antigo, novo: novo });
    return { ok: true, atualizados: (res.data || []).length };
  };

  // ── Agendamentos (tabela consultas, produção do painel-metas) ─────────
  ACOES.novaConsulta = async function (dados) {
    var nome = String(dados.nome || '').trim();
    if (!nome) throw new Error('nome obrigatório');
    // Prefixo do código varia por tipo de consulta, deixa claro na leitura o que é a linha:
    //   CONS####  → Consulta clínica / Check-Up / Retorno
    //   SA####    → Sessão de Acompanhamento (Ledterapia, Radiofrequência...)
    //   SP####    → Sessão de Protocolo (Peeling, Microagulhamento...)
    //   SC####    → Sessão de Cirurgia
    var _tc = String(dados.tipoConsulta || '').trim();
    var prefixo = _tc === 'Acompanhamento' ? 'SA' :
                  _tc === 'Protocolo'      ? 'SP' :
                  _tc === 'Cirurgia'       ? 'SC' : 'CONS';
    var codigo = await _proximoCodigo(prefixo, [{ tabela: 'consultas', coluna: 'codigo' }]);
    var consultora = await _consultoraAtual();
    var pacCodigo = await _resolverIdPaciente(dados.idPaciente, nome);
    var novaCons = await sb.from('consultas').insert({
      codigo: codigo,
      paciente: nome,
      paciente_codigo: pacCodigo,
      data_agendamento: _dataOuNull(dados.dataAgendamento) || hoje(),
      data_consulta: _dataOuNull(dados.dataConsulta),
      // Horário é opcional. Front envia como 'HH:MM' (string vazia = NULL).
      horario: _textoOuNull(dados.horario),
      horario_fim: _textoOuNull(dados.horarioFim),
      status: _textoOuNull(dados.status) || 'Agendada',
      tipo_atendimento: _atendimentoParaBanco(dados.tipoAtendimento),
      tipo_consulta: _textoOuNull(dados.tipoConsulta),
      valor_consulta: (dados.valorConsulta != null && dados.valorConsulta !== '') ? Number(dados.valorConsulta) : null,
      reserva: _textoOuNull(dados.reserva),
      nota_fiscal: _textoOuNull(dados.notaFiscal),
      codigo_servico_pai: _textoOuNull(dados.codigoServicoPai),
      observacao: _textoOuNull(dados.observacao),
      profissional: _textoOuNull(dados.profissional),
      consultora: consultora,
      operador: getOperadorAtual().nome || null,
    });
    if (novaCons.error) throw new Error(novaCons.error.message);
    _auditar('consultas', { acao: 'novaConsulta', id: codigo, nome: nome });
    return { ok: true, id: codigo };
  };

  ACOES.listarAgendamentos = async function (dados) {
    // Paginação total, não pode barrar consultas antigas quando o volume passa de 1000
    // Inclui `consultora` no SELECT (fix #21), sem isso o filtro por consultora
    // no Painel Central ficava sempre vazio (parecia funcionar, mas não filtrava nada).
    var rows = await _rowsPaginado('consultas',
      'id, codigo, paciente, paciente_codigo, data_agendamento, data_consulta, horario, horario_fim, status, tipo_atendimento, tipo_consulta, valor_consulta, reserva, nota_fiscal, codigo_servico_pai, consultora, observacao, profissional',
      'data_consulta');
    // Ordena desc pra manter compatibilidade com quem espera "mais recente primeiro"
    rows.sort(function (a, b) { return String(b.data_consulta || '').localeCompare(String(a.data_consulta || '')); });
    var ags = rows.map(function (r) {
      return {
        linha: r.id, // uuid, usado por atualizarAgendamento
        idConsulta: r.codigo || '',
        idPaciente: r.paciente_codigo || '',
        nome: r.paciente || '',
        dataAgendamento: r.data_agendamento || '',
        data: r.data_consulta || '',
        dataConsulta: r.data_consulta || '',
        // Postgres `time` volta com segundos ("15:30:00"). O front espera HH:MM,
        // então corta aqui pra o time picker, o parser da agenda e o grid de
        // slots lerem igual ao que a operadora salvou.
        horario: String(r.horario || '').substring(0,5),
        horarioFim: String(r.horario_fim || '').substring(0,5),
        status: r.status || '',
        tipoAtendimento: _atendimentoParaTela(r.tipo_atendimento),
        tipoConsulta: r.tipo_consulta || '',
        valorConsulta: Number(r.valor_consulta) || 0,
        reserva: r.reserva || '',
        notaFiscal: r.nota_fiscal || '',
        codigoServicoPai: r.codigo_servico_pai || '',
        consultora: r.consultora || '',
        observacao: r.observacao || '',
        profissional: r.profissional || '',
      };
    });
    return { agendamentos: ags, total: ags.length };
  };

  ACOES.atualizarAgendamento = async function (dados) {
    if (!dados.linha) throw new Error('campo "linha" obrigatório');
    var update = {};
    if (dados.nome !== undefined)            update.paciente = dados.nome;
    if (dados.dataAgendamento !== undefined) update.data_agendamento = _dataOuNull(dados.dataAgendamento);
    if (dados.data !== undefined)            update.data_consulta = _dataOuNull(dados.data);
    if (dados.dataConsulta !== undefined)    update.data_consulta = _dataOuNull(dados.dataConsulta);
    if (dados.horario !== undefined)         update.horario = _textoOuNull(dados.horario);
    if (dados.horarioFim !== undefined)      update.horario_fim = _textoOuNull(dados.horarioFim);
    if (dados.status !== undefined)          update.status = dados.status;
    if (dados.tipoAtendimento !== undefined) update.tipo_atendimento = _atendimentoParaBanco(dados.tipoAtendimento);
    if (dados.tipoConsulta !== undefined)    update.tipo_consulta = dados.tipoConsulta;
    if (dados.valorConsulta !== undefined)   update.valor_consulta = (dados.valorConsulta === '' || dados.valorConsulta === null) ? null : Number(dados.valorConsulta);
    if (dados.reserva !== undefined)         update.reserva = dados.reserva;
    if (dados.notaFiscal !== undefined)      update.nota_fiscal = dados.notaFiscal;
    if (dados.codigoServicoPai !== undefined) update.codigo_servico_pai = _textoOuNull(dados.codigoServicoPai);
    if (dados.observacao !== undefined)      update.observacao = _textoOuNull(dados.observacao);
    if (dados.profissional !== undefined)    update.profissional = _textoOuNull(dados.profissional);
    // Se o status virou Cancelado/Faltou/Remarcado, zera o valor, assim a
    // consulta continua no histórico mas para de aparecer como "em aberto".
    // Se depois voltar pra Realizado, a operadora edita e recoloca o valor.
    if (dados.status !== undefined && /^(cancel|faltou|remarc)/i.test(String(dados.status))) {
      update.valor_consulta = 0;
    }
    if (Object.keys(update).length === 0) throw new Error('nenhum campo pra atualizar');
    var res = await sb.from('consultas').update(update).eq('id', dados.linha).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou id não encontrado)');
    _auditar('consultas', { acao: 'atualizarAgendamento', id: dados.linha, mudancas: update });
    return { ok: true, linha: dados.linha };
  };

  // Helper: cascata, apaga todos os RCs vinculados a um serviço antes de removê-lo
  async function _cascadeRemoverRcsDoServico(codigo) {
    if (!codigo) return 0;
    var del = await sb.from('operacao_entradas').delete().eq('codigo_servico', codigo).select();
    if (del.error) throw new Error('falha ao apagar RCs vinculados: ' + del.error.message);
    return (del.data || []).length;
  }

  // Helper: bloqueia delete quando existem RCs vinculados. Retorna quantos.
  // Usado antes de apagar consulta/fechamento/venda: se tem pagamento, força
  // a operadora a passar `forcarRemocaoRCs: true` no payload (double-opt-in)
  //, evita perder dinheiro histórico por engano.
  async function _bloquearSeTemRcs(codigo, forcar) {
    if (!codigo) return 0;
    var rcs = await _rows(sb.from('operacao_entradas').select('id, valor').eq('codigo_servico', codigo));
    if (rcs.length === 0) return 0;
    if (forcar === true) return rcs.length;
    var totalPago = rcs.reduce(function (s, r) { return s + (Number(r.valor) || 0); }, 0);
    throw new Error(
      'Esse serviço tem ' + rcs.length + ' pagamento(s) vinculado(s) somando R$ ' +
      totalPago.toFixed(2).replace('.', ',') + '. Apague os recebimentos primeiro em Histórico de Entradas, ou marque "remover pagamentos junto" pra apagar tudo de uma vez.'
    );
  }

  ACOES.removerAgendamento = async function (dados) {
    var linha = dados && dados.linha;
    if (!linha) throw new Error('linha (uuid) obrigatório');
    // Busca código antes de deletar pra cascatear os RCs vinculados
    var atual = await sb.from('consultas').select('codigo').eq('id', linha).limit(1);
    var codigo = atual && atual.data && atual.data[0] && atual.data[0].codigo;
    // Bloqueia se tem pagamento, dinheiro só some com opt-in explícito
    await _bloquearSeTemRcs(codigo, dados && dados.forcarRemocaoRCs === true);
    var rcsDel = await _cascadeRemoverRcsDoServico(codigo);
    var res = await sb.from('consultas').delete().eq('id', linha).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha removida (RLS ou id não encontrado)');
    _auditar('consultas', { acao: 'removerAgendamento', id: linha, codigo: res.data[0].codigo, rcsCascade: rcsDel });
    return { ok: true, codigo: res.data[0].codigo, rcsRemovidos: rcsDel };
  };

  // ── Agenda de procedimentos (operacao_agenda_procedimentos) ────────────
  ACOES.listarAgenda = async function (dados) {
    var rows = await _rowsPaginado('operacao_agenda_procedimentos',
      'id, paciente, paciente_codigo, procedimento, data_marcada, situacao, local',
      'data_marcada');
    rows.sort(function (a, b) { return String(b.data_marcada || '').localeCompare(String(a.data_marcada || '')); });
    var agenda = rows.map(function (r) {
      return {
        linha: r.id,
        id: '',
        idPaciente: r.paciente_codigo || '',
        nome: r.paciente || '',
        data: r.data_marcada || '',
        procedimento: r.procedimento || '',
        local: r.local || '',
        status: r.situacao || '',
      };
    });
    return { agenda: agenda, total: agenda.length };
  };

  ACOES.atualizarAgenda = async function (dados) {
    if (!dados.linha) throw new Error('campo "linha" obrigatório');
    var update = {};
    if (dados.nome !== undefined)         update.paciente = dados.nome;
    if (dados.procedimento !== undefined) update.procedimento = dados.procedimento;
    if (dados.data !== undefined)         update.data_marcada = _dataOuNull(dados.data);
    if (dados.status !== undefined)       update.situacao = dados.status;
    if (dados.local !== undefined)        update.local = dados.local;
    if (Object.keys(update).length === 0) throw new Error('nenhum campo pra atualizar');
    await _exec(sb.from('operacao_agenda_procedimentos').update(update).eq('id', dados.linha));
    _auditar('operacao_agenda_procedimentos', { acao: 'atualizarAgenda', id: dados.linha, mudancas: update });
    return { ok: true, linha: dados.linha };
  };

  // ── Fechamentos (4 categorias, destinos conforme Decisões) ─────────────
  // Monta o registro no formato da tabela-destino de cada categoria.
  function _registroFechamento(categoria, c) {
    var base = {
      codigo: c.codigo,
      paciente: c.paciente,
      paciente_codigo: c.pacienteCodigo || null,
      valor: Number(c.valor || 0),
      status: c.status || 'Fechado',
      operador: getOperadorAtual().nome || null,
    };
    // Observação é opcional em todas as tabelas de fechamento (mesma coluna
    // nas 3: operacao_fechamentos, vendas_servicos, fechamento_cirurgia).
    var obs = _textoOuNull(c.observacao);
    if (obs) base.observacao = obs;
    if (categoria === 'Cirurgia') {
      base.tipo = _textoOuNull(c.tipo);
      base.data_fechamento = _dataOuNull(c.dataFechamento) || hoje();
      base.consultora = c.consultora || null;
      // data_cirurgia fica em branco, é preenchida depois, quando marcar.
      return base;
    }
    if (categoria === 'Protocolo') {
      // vendas_servicos (Decisão I): servico = subtipo; conta nas metas.
      base.servico = _textoOuNull(c.tipo);
      base.data = _dataOuNull(c.dataFechamento) || hoje();
      base.tempo_meses = (c.tempoMeses != null && c.tempoMeses !== '') ? Number(c.tempoMeses) : null;
      base.consultora = c.consultora || null;
      return base;
    }
    // Acompanhamento / Procedimento → operacao_fechamentos
    base.categoria = categoria;
    base.tipo = _textoOuNull(c.tipo);
    base.data_fechamento = _dataOuNull(c.dataFechamento) || hoje();
    base.tempo_meses = (c.tempoMeses != null && c.tempoMeses !== '') ? Number(c.tempoMeses) : null;
    // NÃO gravar `consultora` aqui, a coluna não existe em operacao_fechamentos
    // (só em vendas_servicos e fechamento_cirurgia). O insert falhava com
    // "Could not find the 'consultora' column of 'operacao_fechamentos'".
    // A comissão de AC/PC é derivada por outros meios (não bloqueia o fluxo).
    return base;
  }

  async function _criarFechamento(categoria, dados) {
    var def = CATEGORIAS_FECHAMENTO[categoria];
    if (!def) throw new Error('categoria desconhecida: ' + categoria);
    var codigo = await _proximoCodigo(def.prefixo, [
      { tabela: def.destino, coluna: 'codigo' },
      { tabela: 'operacao_orcamentos', coluna: 'codigo_servico' },
    ]);
    var consultora = await _consultoraAtual();
    var registro = _registroFechamento(categoria, {
      codigo: codigo,
      tipo: dados.tipo,
      paciente: String(dados.nome || '').trim(),
      pacienteCodigo: dados.idPaciente || null,
      tempoMeses: def.temTempo ? (dados.tempoPrevisto || dados.tempo || null) : null,
      dataFechamento: dados.dataFechamento,
      valor: dados.valor,
      status: dados.status || 'Fechado',
      consultora: consultora,
    });
    if (!registro.paciente) throw new Error('nome obrigatório');
    await _exec(sb.from(def.destino).insert(registro));
    _auditar(def.destino, { acao: 'fechar' + categoria, id: codigo, nome: registro.paciente });
    return { ok: true, id: codigo };
  }

  // Criação direta de fechamento (sem passar por orçamento) DESATIVADA. Foi a
  // porta que gerou fechamentos-fantasma (AC0067/AC0068 da Dalvanira sem
  // orçamento correspondente e sem pagamento). Fluxo único agora é criar
  // orçamento em form-orcamento.html e fechar via `atualizarStatusOrcamento`.
  function _bloquear(categoria) {
    return function () {
      throw new Error('Criação direta de fechamento (' + categoria + ') desativada. Registre como orçamento e clique "Fechar" em Orçamentos em Aberto.');
    };
  }
  ACOES.fecharAcompanhamento = _bloquear('Acompanhamento');
  ACOES.fecharProtocolo      = _bloquear('Protocolo');
  ACOES.fecharProcedimento   = _bloquear('Procedimento');
  ACOES.fecharCirurgia       = _bloquear('Cirurgia');

  /** Lista fechamentos de uma categoria (Acompanhamento/Protocolo/Procedimento/Cirurgia).
   *  Retorna { fechamentos: [...] } com registros da tabela destino de cada categoria.
   *  Cada item tem: { codigo, paciente, data_fechamento, valor, status, tipo, categoria }. */
  ACOES.listarFechamentos = async function (dados) {
    var categoria = String((dados && dados.categoria) || '').trim();
    if (!categoria || !CATEGORIAS_FECHAMENTO[categoria]) {
      throw new Error('categoria obrigatória: Acompanhamento, Protocolo, Procedimento ou Cirurgia');
    }
    var def = CATEGORIAS_FECHAMENTO[categoria];
    // Cada tabela tem colunas diferentes, mapeamos de acordo com o destino:
    //   operacao_fechamentos → data_fechamento, tempo_meses, tipo
    //   vendas_servicos      → data (não data_fechamento), tempo_meses, servico
    //   fechamento_cirurgia  → data_fechamento, sem tempo, tipo
    var isVendasServicos = (def.destino === 'vendas_servicos');
    var colData = isVendasServicos ? 'data' : 'data_fechamento';
    var colServico = isVendasServicos ? 'servico' : 'tipo';
    var temTempo = (def.destino !== 'fechamento_cirurgia');
    // Só operacao_fechamentos tem `criado_em`; vendas_servicos e fechamento_cirurgia não têm coluna de timestamp
    var temCriadoEm = (def.destino === 'operacao_fechamentos');
    // operacao_fechamentos hospeda Acompanhamento E Procedimento, sem filtro
    // por categoria os dois tipos se misturam no dropdown. As outras tabelas
    // (vendas_servicos/fechamento_cirurgia) já são exclusivas de uma categoria.
    var precisaFiltrar = (def.destino === 'operacao_fechamentos');
    var temCategoria = precisaFiltrar; // só operacao_fechamentos tem essa coluna
    // `consultora` NÃO existe em `operacao_fechamentos`, só em vendas_servicos
    // e fechamento_cirurgia. Incluir aqui quebrava o SELECT silenciosamente
    // (o .catch das chamadas engolia o erro e o Painel Central ficava sem
    // fechamentos AC/PC pra a paciente).
    var temConsultora = (def.destino !== 'operacao_fechamentos');
    var selectCols = 'id, codigo, paciente, ' + colData + ', valor, status, ' + colServico + ', observacao' +
      (temConsultora ? ', consultora' : '') +
      (temCategoria ? ', categoria' : '') +
      (temCriadoEm ? ', criado_em' : '') +
      (temTempo ? ', tempo_meses' : '');
    var rows = await _rowsAll(function () {
      var q = sb.from(def.destino).select(selectCols);
      if (precisaFiltrar) q = q.eq('categoria', categoria);
      return q.order(colData, { ascending: false, nullsFirst: false });
    });
    var fechamentos = rows.map(function (r) {
      return {
        id: r.id,
        codigo: r.codigo,
        paciente: r.paciente,
        dataFechamento: r[colData],
        dataLancamento: r.criado_em ? String(r.criado_em).substring(0, 10) : (r[colData] || null),
        valor: Number(r.valor) || 0,
        status: r.status,
        tipo: r[colServico],
        observacao: r.observacao || '',
        consultora: r.consultora || '',
        tempoPrevisto: temTempo ? r.tempo_meses : null,
        categoria: categoria,
      };
    });
    return { fechamentos: fechamentos, total: fechamentos.length, categoria: categoria };
  };

  /** Atualiza campos editáveis de um fechamento existente.
   *  Payload: { categoria, id, valor?, status?, dataFechamento?, tipo? } */
  ACOES.atualizarFechamento = async function (dados) {
    var categoria = String((dados && dados.categoria) || '').trim();
    var id = dados && dados.id;
    if (!categoria || !CATEGORIAS_FECHAMENTO[categoria]) throw new Error('categoria inválida');
    if (id == null || id === '') throw new Error('id obrigatório');
    var def = CATEGORIAS_FECHAMENTO[categoria];
    // Nomes de coluna variam por tabela, como no listar
    var isVendasServicos = (def.destino === 'vendas_servicos');
    var colData = isVendasServicos ? 'data' : 'data_fechamento';
    var colServico = isVendasServicos ? 'servico' : 'tipo';
    var patch = {};
    if (dados.valor != null && dados.valor !== '') patch.valor = Number(dados.valor);
    if (dados.status != null && dados.status !== '') patch.status = String(dados.status).trim();
    if (dados.dataFechamento) patch[colData] = _dataOuNull(dados.dataFechamento);
    if (dados.tipo != null) patch[colServico] = _textoOuNull(dados.tipo);
    // Observação, se veio undefined, não mexe; string vazia zera; texto grava.
    if (dados.observacao !== undefined) patch.observacao = _textoOuNull(dados.observacao);
    // Tempo previsto em meses: só aceita pra categorias que têm tempo
    // (Acompanhamento e Protocolo). Em Procedimento/Cirurgia ignora silencioso
    // pra não quebrar quem mandar o campo por engano.
    if (def.temTempo && dados.tempoMeses !== undefined) {
      patch.tempo_meses = (dados.tempoMeses === null || dados.tempoMeses === '') ? null : Number(dados.tempoMeses);
    }
    if (Object.keys(patch).length === 0) throw new Error('nada pra atualizar');
    // .select() força retorno das linhas atualizadas, se RLS bloqueia, vem array vazio SEM erro
    var updateRes = await sb.from(def.destino).update(patch).eq('id', id).select();
    if (updateRes.error) throw new Error(updateRes.error.message);
    if (!updateRes.data || updateRes.data.length === 0) {
      throw new Error('nenhuma linha atualizada (RLS ou id não encontrado): ' + def.destino + ' id=' + id);
    }
    _auditar(def.destino, { acao: 'atualizarFechamento', id: id, campos: Object.keys(patch) });
    return { ok: true, linha: updateRes.data[0] };
  };

  /** Move um fechamento pra outra categoria: cria na tabela destino com novo código,
   *  atualiza operacao_entradas.codigo_servico dos RCs vinculados, e deleta o antigo.
   *  Payload: { idAntigo, categoriaOrigem, categoriaDestino, valor, status, dataFechamento, tipo, paciente, pacienteCodigo?, tempoMeses? } */
  ACOES.moverFechamento = async function (dados) {
    var catO = String(dados.categoriaOrigem || '').trim();
    var catD = String(dados.categoriaDestino || '').trim();
    if (!catO || !CATEGORIAS_FECHAMENTO[catO]) throw new Error('categoria origem inválida');
    if (!catD || !CATEGORIAS_FECHAMENTO[catD]) throw new Error('categoria destino inválida');
    if (catO === catD) throw new Error('mesma categoria, use atualizarFechamento');
    if (!dados.idAntigo) throw new Error('idAntigo obrigatório');
    var defO = CATEGORIAS_FECHAMENTO[catO];
    var defD = CATEGORIAS_FECHAMENTO[catD];

    // Pega registro origem pra copiar código antigo (auditoria) + observação
    var origem = await sb.from(defO.destino).select('codigo,paciente_codigo,tempo_meses,observacao').eq('id', dados.idAntigo).single();
    if (origem.error) throw new Error('registro origem não encontrado: ' + origem.error.message);
    var codigoAntigo = origem.data.codigo;

    // Gera novo código, scaneia destino E orçamentos pra evitar colisão
    // com códigos ainda "em aberto" no fluxo de orçamento (fix #11).
    var codigoNovo = await _proximoCodigo(defD.prefixo, [
      { tabela: defD.destino, coluna: 'codigo' },
      { tabela: 'operacao_orcamentos', coluna: 'codigo_servico' },
    ]);
    var isVendasServicos = (defD.destino === 'vendas_servicos');
    var colData = isVendasServicos ? 'data' : 'data_fechamento';
    var colServico = isVendasServicos ? 'servico' : 'tipo';
    var registro = {
      codigo: codigoNovo,
      paciente: dados.paciente || '',
      paciente_codigo: dados.pacienteCodigo || origem.data.paciente_codigo || null,
      valor: Number(dados.valor) || 0,
      status: String(dados.status || 'Fechado').trim(),
    };
    registro[colData] = _dataOuNull(dados.dataFechamento);
    registro[colServico] = _textoOuNull(dados.tipo);
    // categoria só existe em operacao_fechamentos (que atende Acomp E Procedimento)
    if (defD.destino === 'operacao_fechamentos') registro.categoria = catD;
    // tempo_meses só nas tabelas que têm
    if (defD.destino !== 'fechamento_cirurgia' && (dados.tempoMeses != null || origem.data.tempo_meses != null)) {
      registro.tempo_meses = Number(dados.tempoMeses != null ? dados.tempoMeses : origem.data.tempo_meses) || null;
    }
    // Observação, preserva a da origem (ou usa a nova, se veio no payload)
    var obsMov = dados.observacao !== undefined ? _textoOuNull(dados.observacao) : _textoOuNull(origem.data.observacao);
    if (obsMov) registro.observacao = obsMov;
    var ins = await sb.from(defD.destino).insert(registro).select();
    if (ins.error) throw new Error('falha ao criar destino: ' + ins.error.message);
    if (!ins.data || !ins.data.length) throw new Error('falha ao criar destino (RLS?)');

    // Re-vincula RCs, se falhar, DESFAZ o insert do destino pra não ficar
    // fechamento duplicado (antigo + novo) com RCs no antigo.
    var rcUp = await sb.from('operacao_entradas').update({ codigo_servico: codigoNovo }).eq('codigo_servico', codigoAntigo).select();
    if (rcUp.error) {
      // Rollback do destino recém criado
      await sb.from(defD.destino).delete().eq('id', ins.data[0].id);
      throw new Error('falha ao mover pagamentos vinculados (rollback aplicado): ' + rcUp.error.message);
    }
    var rcMovidos = (rcUp.data || []).length;

    // Re-vincula CONSULTAS FILHAS (codigo_servico_pai), sessões vinculadas
    // ao fechamento antigo (AC/PR/CR) precisam apontar pro código novo,
    // senão viram órfãs. Se falhar, também rollback do destino + volta RCs.
    var filhasUp = await sb.from('consultas').update({ codigo_servico_pai: codigoNovo }).eq('codigo_servico_pai', codigoAntigo).select();
    if (filhasUp.error) {
      await sb.from('operacao_entradas').update({ codigo_servico: codigoAntigo }).eq('codigo_servico', codigoNovo);
      await sb.from(defD.destino).delete().eq('id', ins.data[0].id);
      throw new Error('falha ao reapontar consultas filhas (rollback aplicado): ' + filhasUp.error.message);
    }
    var filhasMovidas = (filhasUp.data || []).length;

    // Deleta origem, se falhar aqui, temos 2 fechamentos mas os RCs+filhas
    // já estão no NOVO. Melhor cenário desses erros: reportar e a operadora
    // deleta a origem manualmente. Não faz rollback porque isso desfaria
    // o movimento correto das dependências.
    var del = await sb.from(defO.destino).delete().eq('id', dados.idAntigo).select();
    if (del.error) throw new Error('destino criado e pagamentos movidos, mas falha ao deletar origem (duplicado): ' + del.error.message);

    _auditar(defD.destino, { acao: 'moverFechamento', de: catO, para: catD, codigoAntigo: codigoAntigo, codigoNovo: codigoNovo, rcs: rcMovidos, filhas: filhasMovidas });
    return { ok: true, codigoNovo: codigoNovo, rcsMovidos: rcMovidos, filhasMovidas: filhasMovidas };
  };

  /** Remove um fechamento existente. */
  ACOES.removerFechamento = async function (dados) {
    var categoria = String((dados && dados.categoria) || '').trim();
    var id = dados && dados.id;
    if (!categoria || !CATEGORIAS_FECHAMENTO[categoria]) throw new Error('categoria inválida');
    if (id == null || id === '') throw new Error('id obrigatório');
    var def = CATEGORIAS_FECHAMENTO[categoria];
    // Cascata: apaga RCs vinculados ao código do fechamento
    var atual = await sb.from(def.destino).select('codigo').eq('id', id).limit(1);
    var codigo = atual && atual.data && atual.data[0] && atual.data[0].codigo;
    // Bloqueia se tem pagamento, dinheiro só some com opt-in explícito
    await _bloquearSeTemRcs(codigo, dados && dados.forcarRemocaoRCs === true);
    var rcsDel = await _cascadeRemoverRcsDoServico(codigo);
    // Cascata: filhas (consultas com codigo_servico_pai apontando pra este
    // fechamento) ficam órfãs se não zerarmos. Ex.: apagar AC0001 deixaria
    // todas as sessões vinculadas apontando pra código inexistente. Zeramos
    // o vínculo (as consultas continuam existindo, só perdem o pai).
    if (codigo) {
      var updFilhas = await sb.from('consultas').update({ codigo_servico_pai: null }).eq('codigo_servico_pai', codigo).select();
      if (updFilhas.error) throw new Error('falha ao desvincular consultas filhas: ' + updFilhas.error.message);
    }
    var deleteRes = await sb.from(def.destino).delete().eq('id', id).select();
    if (deleteRes.error) throw new Error(deleteRes.error.message);
    _auditar(def.destino, { acao: 'removerFechamento', id: id, codigo: codigo, rcsCascade: rcsDel });
    return { ok: true, rcsRemovidos: rcsDel };
  };

  // ── Orçamentos (operacao_orcamentos) ───────────────────────────────────
  ACOES.orcamento = async function (dados) {
    var categoria = String(dados.categoria || '').trim();
    var def = CATEGORIAS_FECHAMENTO[categoria];
    if (!def) throw new Error('categoria desconhecida: "' + categoria + '"');
    var codigo = await _proximoCodigo(def.prefixo, [
      { tabela: 'operacao_orcamentos', coluna: 'codigo_servico' },
      { tabela: def.destino, coluna: 'codigo' },
    ]);
    var tempo = dados.tempo != null ? dados.tempo : dados.tempoPrevisto;
    var pacCodigoOrc = await _resolverIdPaciente(dados.idPaciente, dados.nome);
    var payloadOrc = {
      codigo_servico: codigo,
      paciente_codigo: pacCodigoOrc,
      paciente: String(dados.nome || '').trim(),
      categoria: categoria,
      tipo: _textoOuNull(dados.tipo),
      tempo_meses: (def.temTempo && tempo != null && tempo !== '') ? Number(tempo) : null,
      data: _dataOuNull(dados.data) || hoje(),
      valor: Number(dados.valor || 0),
      status: _textoOuNull(dados.status) || 'Negociação em aberto',
      operador: getOperadorAtual().nome || null,
    };
    // Observação, só inclui se preenchida. Assim o insert não quebra caso a
    // coluna ainda não exista no banco (migração pendente).
    var obs = _textoOuNull(dados.observacao);
    if (obs) payloadOrc.observacao = obs;
    // Sessões, só informativo (Procedimento avulso). Inclui só se veio > 0.
    // Guarda: se a coluna `sessoes` não existir no banco, o insert quebra.
    // Fica documentado como migração pendente em docs/.
    if (dados.sessoes != null && Number(dados.sessoes) > 0) {
      payloadOrc.sessoes = Number(dados.sessoes);
    }
    await _exec(sb.from('operacao_orcamentos').insert(payloadOrc));
    _auditar('operacao_orcamentos', { acao: 'orcamentoAvulso', id: codigo, categoria: categoria, subtipo: dados.tipo });
    return { ok: true, id: codigo };
  };

  ACOES.listarOrcamentosAbertos = async function (dados) {
    var statusFiltro = (dados && dados.status) ? String(dados.status).trim() : 'Negociação em aberto';
    var rows = await _rowsAll(function () {
      var q = sb.from('operacao_orcamentos')
        .select('id, codigo_servico, paciente_codigo, paciente, categoria, tipo, tempo_meses, data, valor, status')
        .order('data', { ascending: false, nullsFirst: false });
      if (statusFiltro !== 'all') q = q.eq('status', statusFiltro);
      return q;
    });
    // Puxa celular dos pacientes (indexado por código P####) pra mostrar o
    // botão de WhatsApp na tabela. Uma query só, cliente-side merge.
    var pacRows = await _rowsAll(function () {
      return sb.from('cadastro_pacientes').select('codigo, celular');
    });
    var celPorCod = {};
    pacRows.forEach(function (p) { if (p && p.codigo) celPorCod[p.codigo] = p.celular || ''; });
    var orcamentos = rows.map(function (r) {
      return {
        linha: r.id,
        idPaciente: r.paciente_codigo || '',
        idServico: r.codigo_servico || '',
        nome: r.paciente || '',
        categoria: r.categoria || '',
        tipo: r.tipo || '',
        tempo: r.tempo_meses != null ? r.tempo_meses : '',
        data: r.data || '',
        valor: Number(r.valor) || 0,
        status: r.status || '',
        celular: r.paciente_codigo ? (celPorCod[r.paciente_codigo] || '') : '',
      };
    });
    return { orcamentos: orcamentos, total: orcamentos.length, statusFiltro: statusFiltro };
  };

  ACOES.atualizarStatusOrcamento = async function (dados) {
    var idServico = String(dados.idServico || '').trim();
    var novoStatus = String(dados.status || '').trim();
    if (!idServico || !novoStatus) throw new Error('idServico e status obrigatórios');

    var orcs = await _rows(
      sb.from('operacao_orcamentos').select('*').eq('codigo_servico', idServico).limit(1)
    );
    // Se o orçamento não existe MAS o fechamento existe (foi criado direto,
    // sem passar por orçamento), cria orçamento retroativo a partir dos dados
    // do fechamento pra o fluxo de "voltar pra em aberto" funcionar.
    if (orcs.length === 0) {
      var recuperado = null;
      for (var _k in CATEGORIAS_FECHAMENTO) {
        var _def = CATEGORIAS_FECHAMENTO[_k];
        var _f = await _rows(sb.from(_def.destino).select('*').eq('codigo', idServico).limit(1));
        if (_f.length > 0) {
          var _r = _f[0];
          var _colData = (_def.destino === 'vendas_servicos') ? 'data' : 'data_fechamento';
          var _colTipo = (_def.destino === 'vendas_servicos') ? 'servico' : 'tipo';
          recuperado = {
            categoria: _k, tipo: _r[_colTipo], paciente: _r.paciente,
            paciente_codigo: _r.paciente_codigo, data: _r[_colData], valor: _r.valor,
            tempo_meses: _r.tempo_meses || null, observacao: _r.observacao || null,
          };
          break;
        }
      }
      if (!recuperado) throw new Error('orçamento não encontrado: ' + idServico);
      var orcInsert = {
        codigo_servico: idServico,
        paciente_codigo: recuperado.paciente_codigo,
        paciente: recuperado.paciente,
        categoria: recuperado.categoria,
        tipo: recuperado.tipo,
        tempo_meses: recuperado.tempo_meses,
        data: recuperado.data,
        valor: recuperado.valor,
        status: 'Fechado', // provisório, o fluxo abaixo ajusta pro novoStatus
        operador: getOperadorAtual().nome || null,
      };
      if (recuperado.observacao) orcInsert.observacao = recuperado.observacao;
      await _exec(sb.from('operacao_orcamentos').insert(orcInsert));
      orcs = await _rows(sb.from('operacao_orcamentos').select('*').eq('codigo_servico', idServico).limit(1));
      if (orcs.length === 0) throw new Error('falha ao criar orçamento retroativo pra ' + idServico);
    }
    var orc = orcs[0];

    // REABERTURA (Perdido / Recusado / Aberto), NÃO grava status ainda.
    // Antes: gravava status primeiro, depois tentava apagar o fechamento.
    // Se o delete falhasse, orçamento ficava reaberto sem fechamento zumbi
    // ser removido (ou vice-versa). Agora só grava o novo status DEPOIS que
    // a limpeza do fechamento passar.
    if (novoStatus !== 'Fechado') {
      // Se um fechamento zumbi existir na tabela destino (o orçamento foi
      // fechado antes e agora está sendo reaberto pra Perdido/Recusado/Aberto),
      // apaga pra não continuar inflando metas/painéis. RESTRIÇÃO: se já
      // existe pagamento (RC), BLOQUEIA, dinheiro recebido não pode sumir
      // sem decisão explícita da operadora.
      var catReabrir = String(orc.categoria || '').trim();
      var defReabrir = CATEGORIAS_FECHAMENTO[catReabrir];
      if (defReabrir) {
        // Só bloqueia por RC vinculado se JÁ EXISTE fechamento zumbi. Sem
        // fechamento não há o que "apagar", deixa a operadora marcar Perdido
        // mesmo tendo RC (reserva paga, por ex.), o dinheiro fica preservado
        // e apontando pra o código do serviço. Antes bloqueava sempre.
        var fechamentoExistente = await _rows(sb.from(defReabrir.destino).select('id').eq('codigo', idServico).limit(1));
        if (fechamentoExistente.length > 0) {
          var rcs = await _rows(sb.from('operacao_entradas').select('id').eq('codigo_servico', idServico).limit(1));
          if (rcs.length > 0) {
            throw new Error('Não dá pra reabrir: esse orçamento já foi fechado e tem pagamento vinculado. Apague os recebimentos primeiro em Histórico de Entradas.');
          }
          await _exec(sb.from(defReabrir.destino).delete().eq('id', fechamentoExistente[0].id));
          _auditar(defReabrir.destino, { acao: 'fechamentoRemovidoPorReabertura', id: idServico, novoStatus: novoStatus });
        }
      }
      // Só agora grava o status no orçamento, se o delete acima falhou, a
      // exception subiu e o orçamento continua com o status anterior (consistente).
      await _exec(sb.from('operacao_orcamentos').update({ status: novoStatus }).eq('id', orc.id));
      _auditar('operacao_orcamentos', { acao: 'statusAlterado', id: idServico, status: novoStatus });
      return { ok: true, criadoFechamento: false, fechamentoRemovido: true };
    }

    // ─── FECHAMENTO ──────────────────────────────────────────────────────
    // Ordem: INSERT do fechamento PRIMEIRO, UPDATE do status no orçamento
    // DEPOIS. Se o insert falhar, orçamento continua "em aberto" (consistente).
    // Antes era inverso, fechamento zumbi ficava se o insert falhasse.
    var categoria = String(orc.categoria || '').trim();
    var def = CATEGORIAS_FECHAMENTO[categoria];
    if (!def) {
      // Categoria não classificada, throw pra o caller saber que o fechamento
      // NÃO foi criado (antes retornava ok:true e o orçamento sumia da lista
      // de "em aberto" sem que Painel Central/Resumo enxergassem o serviço).
      throw new Error('Categoria "' + categoria + '" não é fechável (esperado: Acompanhamento, Protocolo, Cirurgia ou Procedimento). Ajuste a categoria do orçamento antes de fechar.');
    }

    // Idempotência: se o código já existe no destino, só garante status Fechado
    // no fechamento E no orçamento (evita fechamento duplicado em duplo-clique).
    var existentes = await _rows(sb.from(def.destino).select('id').eq('codigo', idServico).limit(1));
    if (existentes.length > 0) {
      await _exec(sb.from(def.destino).update({ status: 'Fechado' }).eq('id', existentes[0].id));
      await _exec(sb.from('operacao_orcamentos').update({ status: novoStatus }).eq('id', orc.id));
      _auditar(def.destino, { acao: 'fechamentoJaExistia_statusAtualizado', id: idServico });
      return { ok: true, criadoFechamento: false, jaExistia: true };
    }

    var consultora = await _consultoraAtual();
    var registro = _registroFechamento(categoria, {
      codigo: idServico,
      tipo: orc.tipo,
      paciente: orc.paciente || '',
      pacienteCodigo: orc.paciente_codigo || null,
      tempoMeses: orc.tempo_meses,
      // `dataFechamento` = quando o fechamento REALMENTE aconteceu.
      // Aceita a data explícita passada pelo caller (modal em Orçamentos-abertos
      // permite editar) e cai em hoje() como default. Antes usava `orc.data`
      // (data do orçamento), fechamento retroativo sumia do filtro atual.
      dataFechamento: _dataOuNull(dados.dataFechamento) || hoje(),
      valor: orc.valor,
      status: 'Fechado',
      consultora: consultora,
      observacao: orc.observacao || '',
    });
    // Insert do fechamento PRIMEIRO, se falhar, sobe erro e o orçamento
    // continua no status anterior (consistente, sem fechamento zumbi).
    await _exec(sb.from(def.destino).insert(registro));
    // Só depois marca o orçamento como Fechado. Se ISSO falhar, o fechamento
    // já foi criado, na próxima chamada, o guard de idempotência acima
    // acerta o status do orçamento sem duplicar fechamento.
    await _exec(sb.from('operacao_orcamentos').update({ status: novoStatus }).eq('id', orc.id));
    _auditar(def.destino, { acao: 'fechamentoCriadoViaOrcamento', id: idServico, categoria: categoria });
    return { ok: true, criadoFechamento: true, fechamento: def.destino, categoria: categoria };
  };

  // ── Saldo em aberto por serviço (view + consultas + venda-produto) ────
  //   A view `operacao_saldo_servicos` cobre fechamentos (Acomp/Prot/Cir/Proc).
  //   Complementamos com Consultas e Vendas de Produto, que também podem
  //   ter saldo em aberto e precisam aparecer pra menina lançar recebimento.
  ACOES.listarServicosPaciente = async function (dados) {
    var idPaciente = String((dados && dados.idPaciente) || '').trim();
    var nomeBusca = String((dados && dados.nome) || '').trim();
    if (!idPaciente && !nomeBusca) throw new Error('idPaciente ou nome obrigatório');

    // Nome é filtrado no CLIENTE (não no PostgREST). Motivo: o `ilike` do
    // Postgres é case-insensitive mas SENSÍVEL a acento, `%aclecia%` não bate
    // com "Aclécia", perdendo pacientes com acento. Aqui normalizamos ambos
    // os lados e conferimos AND rigoroso: cada palavra significativa da busca
    // precisa aparecer no nome (ignora conectivos da/de/do/etc).
    var CONECTIVOS = { da:1, de:1, do:1, das:1, dos:1, e:1 };
    function _norm(s) {
      return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }
    function _tokensNome(s) {
      return _norm(s).split(/\s+/).filter(function (t) { return t && !CONECTIVOS[t]; });
    }
    var tokensBusca = _tokensNome(nomeBusca);

    // Filtro no servidor: quando tem idPaciente + tokens de nome, pega match
    // exato POR CÓDIGO OU registros sem código (o nome desempata no cliente).
    // Se tem idPaciente mas SEM tokens (nome vazio ou só conectivos), NÃO
    // podemos incluir NULL, devolveria todos os órfãos de todas as pacientes.
    // Nesse caso, filtra só por paciente_codigo estrito.
    function filtrar(q) {
      if (idPaciente && tokensBusca.length > 0) return q.or('paciente_codigo.eq.' + idPaciente + ',paciente_codigo.is.null');
      if (idPaciente) return q.eq('paciente_codigo', idPaciente);
      return q;
    }
    function nomeBate(nome) {
      if (tokensBusca.length === 0) return true;
      var n = _norm(nome);
      return tokensBusca.every(function (t) { return n.indexOf(t) >= 0; });
    }

    // 1) Fechamentos com saldo em aberto (view existente), precisa cruzar com
    //    as 3 tabelas destino pra pegar status. Sem isso, um AC legado com
    //    status "Em aberto" (fechamento não concluído) aparecia no dropdown
    //    de "Serviços a quitar", Bruna reportou. Só serviço Fechado deve
    //    aparecer como cobrável.
    var fechRowsRaw = await _rows(filtrar(sb.from('operacao_saldo_servicos').select('*').gt('em_aberto', 0.01)));
    var codigosFech = fechRowsRaw.map(function (r) { return r.codigo; }).filter(function (c) { return c; });
    var statusPorCodigo = {};
    if (codigosFech.length) {
      var srcs = await Promise.all([
        _rows(sb.from('operacao_fechamentos').select('codigo, status').in('codigo', codigosFech)),
        _rows(sb.from('vendas_servicos').select('codigo, status').in('codigo', codigosFech)),
        _rows(sb.from('fechamento_cirurgia').select('codigo, status').in('codigo', codigosFech)),
      ]);
      srcs.forEach(function (arr) { arr.forEach(function (r) { if (r.codigo) statusPorCodigo[r.codigo] = String(r.status || '').trim().toLowerCase(); }); });
    }
    var fechRows = fechRowsRaw.filter(function (r) {
      var st = statusPorCodigo[r.codigo] || '';
      // Só passa Fechado (ou status ausente pra tolerância). "Em aberto",
      // "Perdido", "Cancelado" ficam de fora.
      return !st || st === 'fechado';
    });

    // 2) Consultas com valor > 0 (não canceladas)
    var consRows = await _rows(filtrar(
      sb.from('consultas').select('codigo, paciente, paciente_codigo, tipo_consulta, tipo_atendimento, data_consulta, valor_consulta, status').gt('valor_consulta', 0)
    ));

    // 3) Vendas de produto (sempre "em aberto" até vincular pagamento)
    var vpRows = await _rows(filtrar(
      sb.from('operacao_venda_produtos').select('codigo, paciente, paciente_codigo, produto, data_venda, valor, status')
    ));

    // 4) Total pago, buscado pelos codigo_servico dos serviços encontrados
    //    (NÃO por paciente): assim recebimentos lançados sem paciente_codigo
    //    ainda são contabilizados corretamente. Só faz a query se tem algum
    //    código pra procurar (evita SELECT sem filtro que puxa tudo).
    var codigosParaBuscar = []
      .concat(fechRows.map(function (r) { return r.codigo; }))
      .concat(consRows.map(function (r) { return r.codigo; }))
      .concat(vpRows.map(function (r) { return r.codigo; }))
      .filter(function (c) { return c; });
    var pagoPorCodigo = {};
    if (codigosParaBuscar.length > 0) {
      var recRows = await _rows(
        sb.from('operacao_entradas').select('codigo_servico, valor').in('codigo_servico', codigosParaBuscar)
      );
      recRows.forEach(function (r) {
        if (!r.codigo_servico) return;
        pagoPorCodigo[r.codigo_servico] = (pagoPorCodigo[r.codigo_servico] || 0) + (Number(r.valor) || 0);
      });
    }

    var servicos = [];
    fechRows.forEach(function (r) {
      if (!nomeBate(r.paciente)) return;
      servicos.push({
        idServico: r.codigo || '',
        categoria: r.categoria || '',
        tipo: r.tipo || '',
        nome: r.paciente || '',
        dataFechamento: r.data_fechamento || '',
        valor: Number(r.valor) || 0,
        valorPago: Number(r.valor_pago) || 0,
        totalEmAberto: Number(r.em_aberto) || 0,
      });
    });
    consRows.forEach(function (r) {
      if (!nomeBate(r.paciente)) return;
      var st = String(r.status || '').toLowerCase();
      if (/cancel|faltou|remarc/.test(st)) return;
      var valor = Number(r.valor_consulta) || 0;
      if (valor <= 0) return;
      var pago = pagoPorCodigo[r.codigo] || 0;
      var aberto = valor - pago;
      if (aberto <= 0.01) return;
      servicos.push({
        idServico: r.codigo || '',
        categoria: 'Consulta',
        // Passa por _atendimentoParaTela pra "Plano" (banco) virar "Convênio"
        // (tela), consistente com Painel Central e Agenda. Antes vinha "Plano" cru.
        tipo: _atendimentoParaTela(r.tipo_atendimento) || r.tipo_consulta || 'Consulta',
        nome: r.paciente || '',
        dataFechamento: r.data_consulta || '',
        valor: valor, valorPago: pago, totalEmAberto: aberto,
      });
    });
    vpRows.forEach(function (r) {
      if (!nomeBate(r.paciente)) return;
      var st = String(r.status || '').toLowerCase();
      if (/cancel/.test(st)) return;
      var valor = Number(r.valor) || 0;
      if (valor <= 0) return;
      var pago = pagoPorCodigo[r.codigo] || 0;
      var aberto = valor - pago;
      if (aberto <= 0.01) return;
      servicos.push({
        idServico: r.codigo || '',
        categoria: 'Produto',
        tipo: r.produto || 'Produto',
        nome: r.paciente || '',
        dataFechamento: r.data_venda || '',
        valor: valor, valorPago: pago, totalEmAberto: aberto,
      });
    });

    servicos.sort(function (a, b) { return (a.dataFechamento || '').localeCompare(b.dataFechamento || ''); });
    return { servicos: servicos, total: servicos.length };
  };

  // Índice global de serviços (código → categoria/tipo/valor). NÃO filtra por
  // categoria, usado pelo Histórico de Entradas pra não rotular RC como
  // "Serviço não achado" quando o fechamento existe mas a coluna `categoria`
  // no banco está vazia/errada (caso Sebastiana AC0109). Categoria vem do
  // campo do registro OU, se vazio, do prefixo do código (AC→Acompanhamento,
  // PC→Procedimento, PR→Protocolo, CR→Cirurgia, VP→Produto, CONS→Consulta).
  ACOES.listarServicosIndex = async function () {
    function catPorPrefixo(cod) {
      var c = String(cod || '').toUpperCase();
      if (c.indexOf('AC') === 0) return 'Acompanhamento';
      if (c.indexOf('PR') === 0) return 'Protocolo';
      if (c.indexOf('PC') === 0) return 'Procedimento';
      if (c.indexOf('CR') === 0) return 'Cirurgia';
      if (c.indexOf('VP') === 0) return 'Produto';
      if (c.indexOf('CONS') === 0) return 'Consulta';
      return '';
    }
    var acRows = await _rowsAll(function () {
      return sb.from('operacao_fechamentos').select('codigo, categoria, tipo, valor');
    });
    var prRows = await _rowsAll(function () {
      return sb.from('vendas_servicos').select('codigo, servico, valor').not('codigo', 'is', null);
    });
    var crRows = await _rowsAll(function () {
      return sb.from('fechamento_cirurgia').select('codigo, tipo, valor').not('codigo', 'is', null);
    });
    var vpRows = await _rowsAll(function () {
      return sb.from('operacao_venda_produtos').select('codigo, produto, valor');
    });
    var consRows = await _rowsAll(function () {
      // Inclui TODAS as consultas (mesmo sem valor), pra o índice reconhecer
      // vínculo. Uma consulta agendada com valor 0 mas que já tem RC vinculado
      // (reserva antecipada) precisa aparecer no índice pra não virar
      // "Serviço não achado" no Histórico de Entradas.
      return sb.from('consultas').select('codigo, tipo_consulta, tipo_atendimento, valor_consulta');
    });
    var indice = [];
    acRows.forEach(function (r) {
      if (!r.codigo) return;
      indice.push({ codigo: r.codigo, categoria: r.categoria || catPorPrefixo(r.codigo), tipo: r.tipo || '', valor: Number(r.valor) || 0 });
    });
    prRows.forEach(function (r) {
      indice.push({ codigo: r.codigo, categoria: 'Protocolo', tipo: r.servico || '', valor: Number(r.valor) || 0 });
    });
    crRows.forEach(function (r) {
      indice.push({ codigo: r.codigo, categoria: 'Cirurgia', tipo: r.tipo || '', valor: Number(r.valor) || 0 });
    });
    vpRows.forEach(function (r) {
      if (!r.codigo) return;
      indice.push({ codigo: r.codigo, categoria: 'Produto', tipo: r.produto || '', valor: Number(r.valor) || 0 });
    });
    consRows.forEach(function (r) {
      if (!r.codigo) return;
      indice.push({ codigo: r.codigo, categoria: 'Consulta', tipo: r.tipo_atendimento || r.tipo_consulta || '', valor: Number(r.valor_consulta) || 0 });
    });
    return { indice: indice, total: indice.length };
  };

  // Detecta orçamentos marcados "Fechado" que não têm fechamento correspondente
  // na tabela destino. Buraco vinha do bug antigo em atualizarStatusOrcamento
  // (gravava orçamento primeiro, criava fechamento depois, se o insert
  // falhasse, sobrava um "meio-fechado" tipo o CR0019 da Dalvanira). O bug
  // já foi corrigido, mas registros antigos permanecem, este endpoint acha
  // pra reconciliação pela UI.
  ACOES.listarOrcamentosFechadosSemFechamento = async function () {
    var orcs = await _rowsAll(function () {
      return sb.from('operacao_orcamentos')
        .select('id, codigo_servico, paciente, paciente_codigo, categoria, tipo, tempo_meses, data, valor')
        .eq('status', 'Fechado');
    });
    if (orcs.length === 0) return { orfaos: [], total: 0 };

    // Puxa códigos existentes de cada tabela destino (com filtro de categoria
    // pra reduzir payload) e cruza. Órfão = orçamento Fechado sem par.
    var codigosAC = new Set(), codigosPR = new Set(), codigosCR = new Set(), codigosPC = new Set();
    var acRows = await _rowsAll(function () { return sb.from('operacao_fechamentos').select('codigo, categoria'); });
    acRows.forEach(function (r) {
      if (!r.codigo) return;
      if (r.categoria === 'Procedimento') codigosPC.add(r.codigo);
      else codigosAC.add(r.codigo);
    });
    var prRows = await _rowsAll(function () { return sb.from('vendas_servicos').select('codigo'); });
    prRows.forEach(function (r) { if (r.codigo) codigosPR.add(r.codigo); });
    var crRows = await _rowsAll(function () { return sb.from('fechamento_cirurgia').select('codigo'); });
    crRows.forEach(function (r) { if (r.codigo) codigosCR.add(r.codigo); });

    var orfaos = [];
    orcs.forEach(function (o) {
      var cat = String(o.categoria || '').trim();
      var cod = o.codigo_servico;
      var achou = false;
      if (cat === 'Acompanhamento') achou = codigosAC.has(cod);
      else if (cat === 'Protocolo') achou = codigosPR.has(cod);
      else if (cat === 'Cirurgia') achou = codigosCR.has(cod);
      else if (cat === 'Procedimento') achou = codigosPC.has(cod);
      else return; // categoria vazia, pula, não dá pra checar destino
      if (!achou) {
        orfaos.push({
          linha: o.id, codigo: cod, paciente: o.paciente || '',
          pacienteCodigo: o.paciente_codigo || '', categoria: cat, tipo: o.tipo || '',
          tempoMeses: o.tempo_meses, data: o.data || '', valor: Number(o.valor) || 0,
        });
      }
    });
    return { orfaos: orfaos, total: orfaos.length };
  };

  // Converte uma consulta (CONS####) em fechamento AC/PR/CR/PC. Cria o
  // fechamento com novo código, migra RCs vinculados (codigo_servico), e
  // deleta a consulta original. Rollback best-effort se falhar no meio.
  // Payload: { codigo, categoriaDestino, valor?, dataFechamento?, tipoNovo?, tempoMeses? }
  ACOES.moverConsultaParaFechamento = async function (dados) {
    var codigoOriginal = String(dados.codigo || '').trim();
    var categoria = String(dados.categoriaDestino || '').trim();
    if (!codigoOriginal) throw new Error('codigo obrigatório');
    var def = CATEGORIAS_FECHAMENTO[categoria];
    if (!def) throw new Error('categoria destino inválida: ' + categoria);

    var cons = await _rows(sb.from('consultas').select('*').eq('codigo', codigoOriginal).limit(1));
    if (cons.length === 0) throw new Error('consulta não encontrada: ' + codigoOriginal);
    var c = cons[0];

    var novoCod = await _proximoCodigo(def.prefixo, [
      { tabela: def.destino, coluna: 'codigo' },
      { tabela: 'operacao_orcamentos', coluna: 'codigo_servico' },
    ]);

    var registro = _registroFechamento(categoria, {
      codigo: novoCod,
      tipo: dados.tipoNovo || c.tipo_atendimento || c.tipo_consulta,
      paciente: c.paciente,
      pacienteCodigo: c.paciente_codigo || null,
      tempoMeses: dados.tempoMeses,
      dataFechamento: _dataOuNull(dados.dataFechamento) || c.data_consulta || hoje(),
      valor: dados.valor != null ? Number(dados.valor) : Number(c.valor_consulta || 0),
      status: 'Fechado',
    });

    var novoFechCriado = false, rcsMigrados = false;
    try {
      var ins = await sb.from(def.destino).insert(registro).select();
      if (ins.error) throw new Error(ins.error.message);
      novoFechCriado = true;

      var upd = await sb.from('operacao_entradas')
        .update({ codigo_servico: novoCod })
        .eq('codigo_servico', codigoOriginal);
      if (upd.error) throw new Error('falha ao migrar RCs: ' + upd.error.message);
      rcsMigrados = true;

      var del = await sb.from('consultas').delete().eq('id', c.id);
      if (del.error) throw new Error('falha ao deletar consulta original: ' + del.error.message);
    } catch (err) {
      // Reverte na ordem inversa (best-effort)
      if (rcsMigrados) {
        try { await sb.from('operacao_entradas').update({ codigo_servico: codigoOriginal }).eq('codigo_servico', novoCod); } catch (e) {}
      }
      if (novoFechCriado) {
        try { await sb.from(def.destino).delete().eq('codigo', novoCod); } catch (e) {}
      }
      throw new Error((err.message || err) + ', nenhuma mudança foi salva');
    }

    _auditar('mover', {
      acao: 'moverConsultaParaFechamento',
      origem: codigoOriginal, destino: novoCod, categoria: categoria,
    });
    return { ok: true, codigoNovo: novoCod, categoria: categoria };
  };

  // Cancela fechamento COM reembolso: marca status = "Reembolsado" (sai do
  // faturamento) + cria saída em `operacao_saidas` categoria "Reembolso"
  // no valor pago pela paciente. Os RCs originais ficam preservados (histórico
  // do dinheiro que entrou); a saída representa o retorno.
  // Payload: { categoria, id, valorReembolso, paciente, codigo? }
  ACOES.cancelarFechamentoComReembolso = async function (dados) {
    var categoria = String(dados.categoria || '').trim();
    var id = dados.id;
    var valorRe = Number(dados.valorReembolso);
    var paciente = String(dados.paciente || '').trim();
    var codigo = String(dados.codigo || '').trim();
    if (!categoria || !CATEGORIAS_FECHAMENTO[categoria]) throw new Error('categoria inválida');
    if (id == null || id === '') throw new Error('id obrigatório');
    if (!(valorRe > 0)) throw new Error('valorReembolso > 0 obrigatório');
    if (!paciente) throw new Error('paciente obrigatório');
    var def = CATEGORIAS_FECHAMENTO[categoria];

    // 1) Marca fechamento como Reembolsado, sai do faturamento pelo filtro
    var updRes = await sb.from(def.destino).update({ status: 'Reembolsado' }).eq('id', id).select();
    if (updRes.error) throw new Error(updRes.error.message);
    if (!updRes.data || updRes.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou id não encontrado)');

    // 2) Cria a saída de reembolso
    try {
      var descricao = 'Reembolso, ' + paciente + (codigo ? ' (' + codigo + ')' : '');
      await ACOES.despesa({
        data: hoje(), descricao: descricao,
        categoria: 'Reembolso a paciente', subcategoria: null,
        valor: valorRe, formaPagamento: null, parcelas: 1,
        observacao: 'Reembolso gerado automaticamente ao cancelar ' + (codigo || 'fechamento'),
      });
    } catch (err) {
      // Se a saída falhou, reverte o status do fechamento pra ficar consistente
      try { await sb.from(def.destino).update({ status: 'Fechado' }).eq('id', id); } catch (e) {}
      throw new Error('falha ao lançar reembolso: ' + err.message + ', status revertido');
    }

    _auditar('cancelamento', {
      acao: 'cancelarFechamentoComReembolso',
      categoria: categoria, id: id, codigo: codigo, valorReembolso: valorRe,
    });
    return { ok: true };
  };

  // Converte uma venda de produto (VP####) em consulta ou fechamento AC/PR/CR/PC.
  // Cria o serviço destino com novo código, migra RCs vinculados, deleta o
  // produto original. Rollback best-effort se falhar no meio.
  // Payload: { codigo, categoriaDestino ('Consulta'|'Acompanhamento'|'Protocolo'|'Cirurgia'|'Procedimento'),
  //            tipoNovo?, valor?, dataFechamento? }
  ACOES.moverProdutoPara = async function (dados) {
    var codigoOriginal = String(dados.codigo || '').trim();
    var categoria = String(dados.categoriaDestino || '').trim();
    if (!codigoOriginal) throw new Error('codigo obrigatório');

    var vps = await _rows(sb.from('operacao_venda_produtos').select('*').eq('codigo', codigoOriginal).limit(1));
    if (vps.length === 0) throw new Error('produto não encontrado: ' + codigoOriginal);
    var vp = vps[0];
    var tipoUsar = dados.tipoNovo || vp.produto || 'Serviço';
    var dataUsar = _dataOuNull(dados.dataFechamento) || vp.data_venda || hoje();
    var valorUsar = dados.valor != null ? Number(dados.valor) : Number(vp.valor || 0);

    var novoCod = null, criouAlgo = false;
    async function _reverter() {
      if (!criouAlgo || !novoCod) return;
      try {
        if (categoria === 'Consulta') {
          await sb.from('consultas').delete().eq('codigo', novoCod);
        } else {
          var def = CATEGORIAS_FECHAMENTO[categoria];
          if (def) await sb.from(def.destino).delete().eq('codigo', novoCod);
          await sb.from('operacao_orcamentos').delete().eq('codigo_servico', novoCod);
        }
      } catch (e) {}
    }

    try {
      if (categoria === 'Consulta') {
        novoCod = await _proximoCodigo('CONS', [{ tabela: 'consultas', coluna: 'codigo' }]);
        var insCons = await sb.from('consultas').insert({
          codigo: novoCod, paciente: vp.paciente, paciente_codigo: vp.paciente_codigo,
          data_agendamento: dataUsar, data_consulta: dataUsar,
          tipo_consulta: 'Consulta', tipo_atendimento: tipoUsar,
          valor_consulta: valorUsar, status: 'Realizado',
        }).select();
        if (insCons.error) throw new Error(insCons.error.message);
        criouAlgo = true;
      } else {
        var def = CATEGORIAS_FECHAMENTO[categoria];
        if (!def) throw new Error('categoria destino inválida: ' + categoria);
        var res1 = await ACOES.orcamento({
          categoria: categoria, tipo: tipoUsar, nome: vp.paciente, idPaciente: vp.paciente_codigo,
          data: dataUsar, valor: valorUsar, status: 'Negociação em aberto',
        });
        if (!res1 || !res1.ok) throw new Error('falha ao criar orçamento');
        novoCod = res1.id;
        criouAlgo = true;
        var res2 = await ACOES.atualizarStatusOrcamento({ idServico: novoCod, status: 'Fechado', dataFechamento: dataUsar });
        if (!res2 || !res2.ok) throw new Error('falha ao fechar orçamento');
      }

      // Migra RCs
      var upd = await sb.from('operacao_entradas')
        .update({ codigo_servico: novoCod })
        .eq('codigo_servico', codigoOriginal);
      if (upd.error) throw new Error('falha ao migrar RCs: ' + upd.error.message);

      // Deleta produto original
      var del = await sb.from('operacao_venda_produtos').delete().eq('id', vp.id);
      if (del.error) throw new Error('falha ao deletar produto: ' + del.error.message);
    } catch (err) {
      // best-effort rollback: reverte RCs pro código antigo e deleta o serviço novo
      try { await sb.from('operacao_entradas').update({ codigo_servico: codigoOriginal }).eq('codigo_servico', novoCod); } catch (e) {}
      await _reverter();
      throw new Error((err.message || err) + ', nenhuma mudança foi salva');
    }

    _auditar('mover', {
      acao: 'moverProdutoPara',
      origem: codigoOriginal, destino: novoCod, categoria: categoria,
    });
    return { ok: true, codigoNovo: novoCod, categoria: categoria };
  };

  // Lista serviços onde a soma dos pagamentos vinculados é maior que o valor
  // cadastrado. Sinal de RC vinculado ao serviço errado, valor de serviço
  // desatualizado, ou pagamento lançado no código errado. Usado no banner
  // "excesso de pagamento" do Painel Central pra reconciliar em bloco.
  ACOES.listarServicosComExcesso = async function () {
    var results = await Promise.all([
      _rowsAll(function () { return sb.from('consultas').select('codigo, paciente, valor_consulta').gt('valor_consulta', 0); }),
      _rowsAll(function () { return sb.from('operacao_fechamentos').select('codigo, paciente, valor, categoria'); }),
      _rowsAll(function () { return sb.from('vendas_servicos').select('codigo, paciente, valor').not('codigo', 'is', null); }),
      _rowsAll(function () { return sb.from('fechamento_cirurgia').select('codigo, paciente, valor').not('codigo', 'is', null); }),
      _rowsAll(function () { return sb.from('operacao_entradas').select('codigo_servico, valor').not('codigo_servico', 'is', null); }),
    ]);
    var consultas = results[0], acPc = results[1], pr = results[2], cr = results[3], recs = results[4];
    var pagoPorCodigo = {};
    recs.forEach(function (r) {
      if (!r.codigo_servico) return;
      pagoPorCodigo[r.codigo_servico] = (pagoPorCodigo[r.codigo_servico] || 0) + (Number(r.valor) || 0);
    });
    var excessos = [];
    function _check(tipo, codigo, paciente, valor) {
      if (!codigo) return;
      var pago = pagoPorCodigo[codigo] || 0;
      var v = Number(valor) || 0;
      if (pago > v + 0.01) {
        excessos.push({ tipo: tipo, codigo: codigo, paciente: paciente || '', valor: v, pago: pago, excesso: pago - v });
      }
    }
    consultas.forEach(function (c) { _check('Consulta', c.codigo, c.paciente, c.valor_consulta); });
    acPc.forEach(function (f) { _check(f.categoria === 'Procedimento' ? 'Procedimento' : 'Acompanhamento', f.codigo, f.paciente, f.valor); });
    pr.forEach(function (f) { _check('Protocolo', f.codigo, f.paciente, f.valor); });
    cr.forEach(function (f) { _check('Cirurgia', f.codigo, f.paciente, f.valor); });
    excessos.sort(function (a, b) { return b.excesso - a.excesso; });
    return { excessos: excessos, total: excessos.length, somaExcesso: excessos.reduce(function (s, x) { return s + x.excesso; }, 0) };
  };

  // Ajusta valor de um serviço pra bater com o total pago (usado no fix rápido
  // de "excesso de pagamento", quando a operadora confirma que o valor certo
  // é o que a paciente pagou). Aceita tipo ∈ Consulta/Acompanhamento/Protocolo/Cirurgia/Procedimento.
  ACOES.ajustarValorServico = async function (dados) {
    var tipo = String(dados.tipo || '').trim();
    var codigo = String(dados.codigo || '').trim();
    var novoValor = Number(dados.valor);
    if (!codigo) throw new Error('codigo obrigatório');
    if (!(novoValor > 0)) throw new Error('valor obrigatório');
    var tabela, campoValor;
    if (tipo === 'Consulta')      { tabela = 'consultas';              campoValor = 'valor_consulta'; }
    else if (tipo === 'Protocolo'){ tabela = 'vendas_servicos';        campoValor = 'valor'; }
    else if (tipo === 'Cirurgia') { tabela = 'fechamento_cirurgia';    campoValor = 'valor'; }
    else if (tipo === 'Acompanhamento' || tipo === 'Procedimento')
                                  { tabela = 'operacao_fechamentos';   campoValor = 'valor'; }
    else throw new Error('tipo inválido: ' + tipo);
    var patch = {};
    patch[campoValor] = novoValor;
    var res = await sb.from(tabela).update(patch).eq('codigo', codigo).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou codigo não encontrado)');
    _auditar(tabela, { acao: 'ajustarValorServico', codigo: codigo, novoValor: novoValor });
    return { ok: true };
  };

  // Separa parte do "excesso" de pagamento de um serviço em um NOVO serviço
  // (consulta ou fechamento AC/PR/CR/PC). Divide um dos RCs vinculados ao
  // serviço original, reduz o RC em `valorNovo` e cria RC novo vinculado ao
  // serviço recém-criado. Usado no fluxo "Padrão B/C" (RC mistura serviço +
  // consulta/procedimento avulso paga junto).
  //
  // Payload: {
  //   codigoOriginal, categoriaNova ('Consulta'|'Acompanhamento'|'Protocolo'|'Cirurgia'|'Procedimento'),
  //   tipoNovo (texto), dataNova (ISO), valorNovo (numérico)
  // }
  ACOES.separarExcessoEmNovoServico = async function (dados) {
    var codigoOriginal = String(dados.codigoOriginal || '').trim();
    var categoria = String(dados.categoriaNova || '').trim();
    var tipoNovo = String(dados.tipoNovo || '').trim();
    var dataNova = _dataOuNull(dados.dataNova) || hoje();
    var valorNovo = Number(dados.valorNovo);
    if (!codigoOriginal) throw new Error('codigoOriginal obrigatório');
    if (!categoria) throw new Error('categoriaNova obrigatória');
    if (!tipoNovo) throw new Error('tipoNovo obrigatório');
    if (!(valorNovo > 0)) throw new Error('valorNovo > 0 obrigatório');

    // ─── PRÉ-VALIDAÇÃO, se falhar aqui NADA foi tocado ────────────────────
    var rcs = await _rows(
      sb.from('operacao_entradas')
        .select('id, codigo, paciente, paciente_codigo, valor, data, forma_pagamento, parcelas, tipo_entrada')
        .eq('codigo_servico', codigoOriginal)
        .order('valor', { ascending: false })
    );
    if (rcs.length === 0) throw new Error('nenhum RC vinculado a ' + codigoOriginal);
    var rcDividir = rcs.find(function (r) { return Number(r.valor) >= valorNovo - 0.01; });
    if (!rcDividir) throw new Error('nenhum RC de valor >= ' + valorNovo.toFixed(2) + ' pra dividir. Divida manualmente pela ficha da paciente.');

    // Resolve paciente_codigo ANTES de qualquer mutação. Throw imediato se
    // paciente não achado, evita ficar meio-caminho com serviço criado.
    var paciente = rcDividir.paciente || '';
    var pacCodigo = rcDividir.paciente_codigo;
    if (!pacCodigo) pacCodigo = await _resolverIdPaciente(null, paciente);

    // ─── MUTAÇÕES, rollback best-effort se falhar no meio ─────────────────
    var novoCodigoServico = null;
    var novoRcCodigo = null;
    async function _reverter() {
      if (novoRcCodigo) {
        try { await sb.from('operacao_entradas').delete().eq('codigo', novoRcCodigo); } catch (e) {}
      }
      if (novoCodigoServico) {
        try {
          if (categoria === 'Consulta') {
            await sb.from('consultas').delete().eq('codigo', novoCodigoServico);
          } else if (categoria === 'Produto') {
            await sb.from('operacao_venda_produtos').delete().eq('codigo', novoCodigoServico);
          } else {
            var def = CATEGORIAS_FECHAMENTO[categoria];
            if (def) await sb.from(def.destino).delete().eq('codigo', novoCodigoServico);
            await sb.from('operacao_orcamentos').delete().eq('codigo_servico', novoCodigoServico);
          }
        } catch (e) {}
      }
    }

    try {
      // 1) Cria o novo serviço
      if (categoria === 'Consulta') {
        var novoCod = await _proximoCodigo('CONS', [{ tabela: 'consultas', coluna: 'codigo' }]);
        var insCons = await sb.from('consultas').insert({
          codigo: novoCod, paciente: paciente, paciente_codigo: pacCodigo,
          data_agendamento: dataNova, data_consulta: dataNova,
          tipo_consulta: 'Consulta', tipo_atendimento: tipoNovo,
          valor_consulta: valorNovo, status: 'Realizado',
        }).select();
        if (insCons.error) throw new Error(insCons.error.message);
        novoCodigoServico = novoCod;
      } else if (categoria === 'Produto') {
        var vp = await ACOES.vendaProduto({
          nome: paciente, idPaciente: pacCodigo,
          produto: tipoNovo, valor: valorNovo, data: dataNova, status: 'Vendido',
        });
        if (!vp || !vp.id) throw new Error('falha ao criar venda de produto');
        novoCodigoServico = vp.id;
      } else {
        var res1 = await ACOES.orcamento({
          categoria: categoria, tipo: tipoNovo, nome: paciente, idPaciente: pacCodigo,
          data: dataNova, valor: valorNovo, status: 'Negociação em aberto',
        });
        if (!res1 || !res1.ok) throw new Error('falha ao criar orçamento');
        novoCodigoServico = res1.id;
        var res2 = await ACOES.atualizarStatusOrcamento({ idServico: novoCodigoServico, status: 'Fechado', dataFechamento: dataNova });
        if (!res2 || !res2.ok) throw new Error('falha ao fechar orçamento');
      }

      // 2) Cria RC novo ANTES de reduzir o original, se falhar, original
      //    permanece intocado
      novoRcCodigo = await _proximoCodigo('RC', [{ tabela: 'operacao_entradas', coluna: 'codigo' }]);
      var insRc = await sb.from('operacao_entradas').insert({
        codigo: novoRcCodigo, paciente: paciente, paciente_codigo: pacCodigo,
        codigo_servico: novoCodigoServico, data: rcDividir.data, valor: valorNovo,
        forma_pagamento: rcDividir.forma_pagamento, parcelas: rcDividir.parcelas,
        tipo_entrada: rcDividir.tipo_entrada,
      }).select();
      if (insRc.error) throw new Error(insRc.error.message);

      // 3) Reduz o RC original, última operação
      var novoValorRcOriginal = Number(rcDividir.valor) - valorNovo;
      var updRc = await sb.from('operacao_entradas').update({ valor: novoValorRcOriginal }).eq('id', rcDividir.id);
      if (updRc.error) throw new Error(updRc.error.message);
    } catch (err) {
      // Reverte tudo que já foi criado, não deixa lixo no banco
      await _reverter();
      throw new Error((err.message || err) + ', nenhuma mudança foi salva');
    }

    _auditar('excessos', {
      acao: 'separarExcessoEmNovoServico',
      original: codigoOriginal, novoServico: novoCodigoServico,
      rcDividido: rcDividir.codigo, novoRc: novoRcCodigo, valor: valorNovo,
    });
    return { ok: true, novoServico: novoCodigoServico, novoRc: novoRcCodigo, rcDividido: rcDividir.codigo };
  };

  // Exclui um orçamento permanentemente, só pra duplicata / lançamento por
  // engano. Guarda dupla: não permite excluir se já tem fechamento OU RC
  // vinculado (esses casos vão pra Perdido/Cancelado, não pra delete).
  ACOES.removerOrcamento = async function (dados) {
    var idServico = String(dados.idServico || '').trim();
    if (!idServico) throw new Error('idServico obrigatório');
    var orc = await _rows(sb.from('operacao_orcamentos').select('id, categoria, paciente').eq('codigo_servico', idServico).limit(1));
    if (orc.length === 0) throw new Error('orçamento não encontrado: ' + idServico);
    var cat = String(orc[0].categoria || '').trim();
    var def = CATEGORIAS_FECHAMENTO[cat];
    if (def) {
      var fech = await _rows(sb.from(def.destino).select('id').eq('codigo', idServico).limit(1));
      if (fech.length > 0) throw new Error('não dá pra excluir: ' + idServico + ' já virou fechamento. Cancele o fechamento primeiro se foi engano.');
    }
    var recs = await _rows(sb.from('operacao_entradas').select('id').eq('codigo_servico', idServico).limit(1));
    if (recs.length > 0) throw new Error('não dá pra excluir: ' + idServico + ' tem recebimento vinculado. Apague os pagamentos primeiro em Histórico de Entradas.');
    await _exec(sb.from('operacao_orcamentos').delete().eq('id', orc[0].id));
    _auditar('operacao_orcamentos', { acao: 'removerOrcamento', id: idServico, paciente: orc[0].paciente });
    return { ok: true };
  };

  // Reabre um orçamento (Fechado → Negociação em aberto), usado quando
  // a operadora percebe que "Fechado" foi engano e não é venda real.
  ACOES.reabrirOrcamento = async function (dados) {
    var idServico = String(dados.idServico || '').trim();
    if (!idServico) throw new Error('idServico obrigatório');
    // Segurança: só reabre se NÃO tem fechamento correspondente E não tem RC
    // vinculado, senão vira um distrato mascarado.
    var orc = await _rows(sb.from('operacao_orcamentos').select('id, categoria').eq('codigo_servico', idServico).limit(1));
    if (orc.length === 0) throw new Error('orçamento não encontrado: ' + idServico);
    var cat = String(orc[0].categoria || '').trim();
    var def = CATEGORIAS_FECHAMENTO[cat];
    if (def) {
      var fech = await _rows(sb.from(def.destino).select('id').eq('codigo', idServico).limit(1));
      if (fech.length > 0) throw new Error('não dá pra reabrir: já existe fechamento ' + idServico);
    }
    var recs = await _rows(sb.from('operacao_entradas').select('id').eq('codigo_servico', idServico).limit(1));
    if (recs.length > 0) throw new Error('não dá pra reabrir: ' + idServico + ' tem recebimento vinculado');
    await _exec(sb.from('operacao_orcamentos').update({ status: 'Negociação em aberto' }).eq('id', orc[0].id));
    _auditar('operacao_orcamentos', { acao: 'reabrirOrcamentoOrfao', id: idServico });
    return { ok: true };
  };

  // Ficha completa da paciente, puxa TUDO das 3 tabelas de fechamento (sem
  // filtro de status/aberto), orçamentos (todos status), consultas com valor,
  // vendas de produto e recebimentos (vinculados + soltos). Usado pra auditar
  // discrepância entre "Serviços a quitar" (view) e Painel Central (listar*).
  ACOES.fichaPaciente = async function (dados) {
    var idPaciente = String((dados && dados.idPaciente) || '').trim();
    var nomeBusca  = String((dados && dados.nome) || '').trim();
    if (!idPaciente && !nomeBusca) throw new Error('idPaciente ou nome obrigatório');

    function _norm(s) {
      return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }
    var CONECTIVOS = { da:1, de:1, do:1, das:1, dos:1, e:1 };
    var tokensBusca = _norm(nomeBusca).split(/\s+/).filter(function (t) { return t && !CONECTIVOS[t]; });
    function nomeBate(nome) {
      if (tokensBusca.length === 0) return true;
      var n = _norm(nome);
      return tokensBusca.every(function (t) { return n.indexOf(t) >= 0; });
    }
    function filtrar(q) {
      if (idPaciente && tokensBusca.length > 0) return q.or('paciente_codigo.eq.' + idPaciente + ',paciente_codigo.is.null');
      if (idPaciente) return q.eq('paciente_codigo', idPaciente);
      return q;
    }

    // Fechamentos das 3 tabelas, TODOS os status, sem filtro em_aberto
    var acRows = await _rows(filtrar(sb.from('operacao_fechamentos')
      .select('id, codigo, paciente, paciente_codigo, categoria, tipo, data_fechamento, valor, status')));
    var prRows = await _rows(filtrar(sb.from('vendas_servicos')
      .select('id, codigo, paciente, paciente_codigo, servico, data, valor, status')));
    var crRows = await _rows(filtrar(sb.from('fechamento_cirurgia')
      .select('id, codigo, paciente, paciente_codigo, tipo, data_fechamento, valor, status')));

    var fechamentos = [];
    acRows.filter(function (r) { return nomeBate(r.paciente); }).forEach(function (r) {
      fechamentos.push({
        linha: r.id, codigo: r.codigo, tabela: 'operacao_fechamentos',
        categoria: r.categoria || ',', tipo: r.tipo || '',
        paciente: r.paciente || '', pacienteCodigo: r.paciente_codigo || '',
        data: r.data_fechamento || '', valor: Number(r.valor) || 0,
        status: r.status || '',
      });
    });
    prRows.filter(function (r) { return nomeBate(r.paciente); }).forEach(function (r) {
      fechamentos.push({
        linha: r.id, codigo: r.codigo, tabela: 'vendas_servicos',
        categoria: 'Protocolo', tipo: r.servico || '',
        paciente: r.paciente || '', pacienteCodigo: r.paciente_codigo || '',
        data: r.data || '', valor: Number(r.valor) || 0,
        status: r.status || '',
      });
    });
    crRows.filter(function (r) { return nomeBate(r.paciente); }).forEach(function (r) {
      fechamentos.push({
        linha: r.id, codigo: r.codigo, tabela: 'fechamento_cirurgia',
        categoria: 'Cirurgia', tipo: r.tipo || '',
        paciente: r.paciente || '', pacienteCodigo: r.paciente_codigo || '',
        data: r.data_fechamento || '', valor: Number(r.valor) || 0,
        status: r.status || '',
      });
    });

    // Orçamentos, todos status + observação (fica na Ficha pra a operadora
    // registrar o que foi alinhado com a paciente no orçamento em negociação)
    var orcRows = await _rows(filtrar(sb.from('operacao_orcamentos')
      .select('id, codigo_servico, paciente, paciente_codigo, categoria, tipo, data, valor, status, observacao')));
    var orcamentos = orcRows.filter(function (r) { return nomeBate(r.paciente); }).map(function (r) {
      return {
        linha: r.id, codigo: r.codigo_servico, categoria: r.categoria || '',
        tipo: r.tipo || '', paciente: r.paciente || '',
        pacienteCodigo: r.paciente_codigo || '',
        data: r.data || '', valor: Number(r.valor) || 0, status: r.status || '',
        observacao: r.observacao || '',
      };
    });

    // Consultas, todas com valor > 0 (inclui canceladas/faltou pra a operadora
    // ver por que uma "aparece devendo"; a UI usa o status pra decidir).
    var consRows = await _rows(filtrar(sb.from('consultas')
      .select('id, codigo, paciente, paciente_codigo, tipo_consulta, tipo_atendimento, data_consulta, data_agendamento, valor_consulta, status')));
    var consultas = consRows.filter(function (r) { return nomeBate(r.paciente); }).map(function (r) {
      return {
        linha: r.id, codigo: r.codigo, paciente: r.paciente || '',
        pacienteCodigo: r.paciente_codigo || '',
        tipoConsulta: r.tipo_consulta || '', tipoAtendimento: r.tipo_atendimento || '',
        data: r.data_consulta || '', dataAgendamento: r.data_agendamento || '',
        valor: Number(r.valor_consulta) || 0, status: r.status || '',
      };
    });

    // Vendas de produto
    var vpRows = await _rows(filtrar(sb.from('operacao_venda_produtos')
      .select('id, codigo, paciente, paciente_codigo, produto, data_venda, valor, status')));
    var produtos = vpRows.filter(function (r) { return nomeBate(r.paciente); }).map(function (r) {
      return {
        linha: r.id, codigo: r.codigo, paciente: r.paciente || '',
        pacienteCodigo: r.paciente_codigo || '', produto: r.produto || '',
        data: r.data_venda || '', valor: Number(r.valor) || 0, status: r.status || '',
      };
    });

    // Recebimentos, todos os RCs da paciente (inclui os soltos, sem codigo_servico)
    var recRows = await _rows(filtrar(sb.from('operacao_entradas')
      .select('id, codigo, paciente, paciente_codigo, codigo_servico, data, valor, forma_pagamento, parcelas, tipo_entrada')));
    var recebimentos = recRows.filter(function (r) { return nomeBate(r.paciente); }).map(function (r) {
      return {
        linha: r.id, codigo: r.codigo, paciente: r.paciente || '',
        pacienteCodigo: r.paciente_codigo || '',
        codigoServico: r.codigo_servico || '', data: r.data || '',
        valor: Number(r.valor) || 0, formaPagamento: r.forma_pagamento || '',
        parcelas: Number(r.parcelas) || 1, tipoEntrada: r.tipo_entrada || '',
      };
    });

    return { fechamentos: fechamentos, orcamentos: orcamentos, consultas: consultas, produtos: produtos, recebimentos: recebimentos };
  };

  // ── Venda de Produtos (operacao_venda_produtos) ──────────────────────
  //  Produtos avulsos vendidos (Avozon, cosméticos, etc). Gera VP####.
  ACOES.vendaProduto = async function (dados) {
    var nome = String(dados.nome || '').trim();
    var produto = String(dados.produto || '').trim();
    if (!nome) throw new Error('nome do paciente obrigatório');
    if (!produto) throw new Error('produto obrigatório');
    var codigo = await _proximoCodigo('VP', [
      { tabela: 'operacao_venda_produtos', coluna: 'codigo' },
    ]);
    var pacCodigoVP = await _resolverIdPaciente(dados.idPaciente, nome);
    var vpInsert = await sb.from('operacao_venda_produtos').insert({
      codigo: codigo,
      paciente: nome,
      paciente_codigo: pacCodigoVP,
      produto: produto,
      data_venda: _dataOuNull(dados.data) || hoje(),
      valor: Number(dados.valor || 0),
      status: _textoOuNull(dados.status) || 'Vendido',
      forma_pagamento: _textoOuNull(dados.formaPagamento),
      parcelas: Number(dados.parcelas || 1),
      operador: getOperadorAtual().nome || null,
    }).select();
    if (vpInsert.error) throw new Error(vpInsert.error.message);
    _auditar('operacao_venda_produtos', { acao: 'vendaProduto', codigo: codigo, produto: produto, nome: nome, valor: dados.valor });
    // Retorna `linha` (uuid), usado pra rollback em fluxos multi-step
    return { ok: true, id: codigo, linha: (vpInsert.data && vpInsert.data[0] && vpInsert.data[0].id) || null };
  };

  ACOES.listarVendaProdutos = async function (dados) {
    var rows = await _rowsAll(function () {
      return sb.from('operacao_venda_produtos')
        .select('id, codigo, paciente_codigo, paciente, produto, data_venda, valor, status, forma_pagamento, parcelas')
        .order('data_venda', { ascending: false, nullsFirst: false });
    });
    var produtos = rows.map(function (r) {
      return {
        linha: r.id,
        idProduto: r.codigo || '',
        idPaciente: r.paciente_codigo || '',
        nome: r.paciente || '',
        produto: r.produto || '',
        data: r.data_venda || '',
        valor: Number(r.valor) || 0,
        status: r.status || '',
        formaPagamento: r.forma_pagamento || '',
        parcelas: Number(r.parcelas) || 1,
      };
    });
    return { produtos: produtos, total: produtos.length };
  };

  ACOES.atualizarVendaProduto = async function (dados) {
    var linha = dados && dados.linha;
    if (!linha) throw new Error('linha (id) obrigatório');
    var patch = {};
    if (dados.produto != null) patch.produto = _textoOuNull(dados.produto);
    if (dados.data)            patch.data_venda = _dataOuNull(dados.data);
    if (dados.valor != null)   patch.valor = Number(dados.valor);
    if (dados.status)          patch.status = _textoOuNull(dados.status);
    if (dados.formaPagamento != null) patch.forma_pagamento = _textoOuNull(dados.formaPagamento);
    if (dados.parcelas != null) patch.parcelas = Number(dados.parcelas);
    if (Object.keys(patch).length === 0) throw new Error('nada pra atualizar');
    var upd = await sb.from('operacao_venda_produtos').update(patch).eq('id', linha).select();
    if (upd.error) throw new Error(upd.error.message);
    if (!upd.data || upd.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou id não encontrado)');
    _auditar('operacao_venda_produtos', { acao: 'atualizarVendaProduto', linha: linha, campos: Object.keys(patch) });
    return { ok: true };
  };

  ACOES.removerVendaProduto = async function (dados) {
    var linha = dados && dados.linha;
    if (!linha) throw new Error('linha (id) obrigatório');
    // Cascata: apaga RCs vinculados a esse VP
    var atual = await sb.from('operacao_venda_produtos').select('codigo').eq('id', linha).limit(1);
    var codigo = atual && atual.data && atual.data[0] && atual.data[0].codigo;
    // Bloqueia se tem pagamento, dinheiro só some com opt-in explícito
    await _bloquearSeTemRcs(codigo, dados && dados.forcarRemocaoRCs === true);
    var rcsDel = await _cascadeRemoverRcsDoServico(codigo);
    var del = await sb.from('operacao_venda_produtos').delete().eq('id', linha).select();
    if (del.error) throw new Error(del.error.message);
    if (!del.data || del.data.length === 0) throw new Error('nenhuma linha removida (RLS ou id não encontrado)');
    _auditar('operacao_venda_produtos', { acao: 'removerVendaProduto', linha: linha, codigo: codigo, rcsCascade: rcsDel });
    return { ok: true, rcsRemovidos: rcsDel };
  };

  // ── Estoque (operacao_estoque_catalogo + operacao_estoque_movimentos) ──
  // Padrão livro-razão: entradas e saídas ficam em movimentos, o saldo vem da
  // view operacao_estoque_saldo (sum entrada, sum saida por produto+lote).

  // Cadastra um produto no catálogo (nome, categoria, unidade, estoque mínimo).
  // Nome é único por cliente+categoria (via unique index parcial em ativos).
  ACOES.cadastrarProdutoEstoque = async function (dados) {
    var nome = String(dados && dados.nome || '').trim();
    var categoria = String(dados && dados.categoria || '').trim().toLowerCase();
    if (!nome) throw new Error('nome obrigatório');
    if (['produto','insumo','injetavel'].indexOf(categoria) < 0) {
      throw new Error('categoria deve ser produto, insumo ou injetavel');
    }
    var ins = await sb.from('operacao_estoque_catalogo').insert({
      nome: nome,
      categoria: categoria,
      unidade_medida: _textoOuNull(dados.unidadeMedida) || 'un',
      estoque_minimo: Number(dados.estoqueMinimo) || 0,
      ativo: true,
      observacao: _textoOuNull(dados.observacao),
      operador: getOperadorAtual().nome || null,
    }).select();
    if (ins.error) {
      // Mensagem amigável pro erro de duplicata
      if (/duplicate|unique/i.test(ins.error.message)) {
        throw new Error('já existe um produto "' + nome + '" ativo nessa categoria');
      }
      throw new Error(ins.error.message);
    }
    _auditar('operacao_estoque_catalogo', { acao: 'cadastrarProdutoEstoque', nome: nome, categoria: categoria });
    return { ok: true, linha: ins.data[0].id };
  };

  ACOES.atualizarProdutoEstoque = async function (dados) {
    if (!dados || !dados.linha) throw new Error('linha (id) obrigatório');
    var patch = {};
    if (dados.nome != null)          patch.nome = String(dados.nome).trim();
    if (dados.categoria != null)     patch.categoria = String(dados.categoria).trim().toLowerCase();
    if (dados.unidadeMedida != null) patch.unidade_medida = _textoOuNull(dados.unidadeMedida);
    if (dados.estoqueMinimo != null) patch.estoque_minimo = Number(dados.estoqueMinimo) || 0;
    if (dados.ativo != null)         patch.ativo = !!dados.ativo;
    if (dados.observacao != null)    patch.observacao = _textoOuNull(dados.observacao);
    if (!Object.keys(patch).length) throw new Error('nada pra atualizar');
    var res = await sb.from('operacao_estoque_catalogo').update(patch).eq('id', dados.linha).select();
    if (res.error) throw new Error(res.error.message);
    _auditar('operacao_estoque_catalogo', { acao: 'atualizarProdutoEstoque', linha: dados.linha, patch: patch });
    return { ok: true };
  };

  // Soft delete: marca como inativo em vez de deletar (preserva histórico de movimentos)
  ACOES.removerProdutoEstoque = async function (dados) {
    if (!dados || !dados.linha) throw new Error('linha (id) obrigatório');
    var res = await sb.from('operacao_estoque_catalogo').update({ ativo: false }).eq('id', dados.linha).select();
    if (res.error) throw new Error(res.error.message);
    _auditar('operacao_estoque_catalogo', { acao: 'removerProdutoEstoque', linha: dados.linha });
    return { ok: true };
  };

  ACOES.listarCatalogoEstoque = async function (dados) {
    var categoria = dados && dados.categoria ? String(dados.categoria).toLowerCase() : null;
    var q = sb.from('operacao_estoque_catalogo')
      .select('id, nome, categoria, unidade_medida, estoque_minimo, ativo, observacao, atualizado_em')
      .eq('ativo', true)
      .order('nome', { ascending: true });
    if (categoria) q = q.eq('categoria', categoria);
    var rows = await _rowsAll(function () { return q; });
    var itens = rows.map(function (r) {
      return {
        linha: r.id,
        nome: r.nome || '',
        categoria: r.categoria || '',
        unidadeMedida: r.unidade_medida || 'un',
        estoqueMinimo: Number(r.estoque_minimo) || 0,
        ativo: !!r.ativo,
        observacao: r.observacao || '',
      };
    });
    return { itens: itens, total: itens.length };
  };

  // Lança uma movimentação. tipo = 'Entrada' | 'Saida'. produto pode vir como
  // nome livre (text, igual ao schema do Rômulo); o front costuma mandar o
  // nome vindo do catálogo pra manter consistência.
  async function _lancarMovimento(dados, tipo) {
    var produto = String(dados && dados.produto || '').trim();
    var qtd = Number(dados && dados.quantidade);
    if (!produto) throw new Error('produto obrigatório');
    if (!(qtd > 0)) throw new Error('quantidade deve ser maior que zero');
    var ins = await sb.from('operacao_estoque_movimentos').insert({
      tipo: tipo,
      produto: produto,
      categoria: _textoOuNull(dados.categoria) || null,
      quantidade: qtd,
      lote: _textoOuNull(dados.lote),
      validade: _dataOuNull(dados.validade),
      custo_unitario: dados.custoUnitario != null ? Number(dados.custoUnitario) : null,
      origem: _textoOuNull(dados.origem) || (tipo === 'Entrada' ? 'compra' : 'ajuste'),
      ref_id: _textoOuNull(dados.refId),
      data: _dataOuNull(dados.data) || hoje(),
      observacao: _textoOuNull(dados.observacao),
      operador: getOperadorAtual().nome || null,
    }).select();
    if (ins.error) throw new Error(ins.error.message);
    _auditar('operacao_estoque_movimentos', { acao: tipo === 'Entrada' ? 'entrarEstoque' : 'saidaEstoque', produto: produto, qtd: qtd, origem: dados && dados.origem });
    return { ok: true, linha: ins.data[0].id };
  }

  ACOES.entrarEstoque = function (dados) { return _lancarMovimento(dados, 'Entrada'); };
  ACOES.saidaEstoque  = function (dados) { return _lancarMovimento(dados, 'Saida'); };

  ACOES.removerMovimentoEstoque = async function (dados) {
    if (!dados || !dados.linha) throw new Error('linha (id) obrigatório');
    var res = await sb.from('operacao_estoque_movimentos').delete().eq('id', dados.linha).select();
    if (res.error) throw new Error(res.error.message);
    _auditar('operacao_estoque_movimentos', { acao: 'removerMovimentoEstoque', linha: dados.linha });
    return { ok: true };
  };

  ACOES.listarMovimentosEstoque = async function (dados) {
    var categoria = dados && dados.categoria ? String(dados.categoria).toLowerCase() : null;
    var produto = dados && dados.produto ? String(dados.produto).trim() : null;
    var q = sb.from('operacao_estoque_movimentos')
      .select('id, tipo, produto, categoria, quantidade, lote, validade, custo_unitario, origem, ref_id, data, observacao, operador, criado_em')
      .order('data', { ascending: false })
      .order('criado_em', { ascending: false });
    if (categoria) q = q.eq('categoria', categoria);
    if (produto) q = q.ilike('produto', produto);
    var rows = await _rowsAll(function () { return q; });
    var itens = rows.map(function (r) {
      return {
        linha: r.id,
        tipo: r.tipo || '',
        produto: r.produto || '',
        categoria: r.categoria || '',
        quantidade: Number(r.quantidade) || 0,
        lote: r.lote || '',
        validade: r.validade || '',
        custoUnitario: r.custo_unitario != null ? Number(r.custo_unitario) : null,
        origem: r.origem || '',
        refId: r.ref_id || '',
        data: r.data || '',
        observacao: r.observacao || '',
        operador: r.operador || '',
        criadoEm: r.criado_em || '',
      };
    });
    return { itens: itens, total: itens.length };
  };

  ACOES.listarSaldoEstoque = async function (dados) {
    var categoria = dados && dados.categoria ? String(dados.categoria).toLowerCase() : null;
    var q = sb.from('operacao_estoque_saldo')
      .select('produto, categoria, unidade, estoque_minimo, catalogo_id, lote, validade, qtd_atual, ultima_movimentacao, custo_unitario_min, custo_unitario_max')
      .order('produto', { ascending: true });
    if (categoria) q = q.eq('categoria', categoria);
    var rows = await _rowsAll(function () { return q; });
    var itens = rows.map(function (r) {
      return {
        produto: r.produto || '',
        categoria: r.categoria || '',
        unidade: r.unidade || 'un',
        estoqueMinimo: Number(r.estoque_minimo) || 0,
        catalogoId: r.catalogo_id || null,
        lote: r.lote || '',
        validade: r.validade || '',
        qtdAtual: Number(r.qtd_atual) || 0,
        ultimaMovimentacao: r.ultima_movimentacao || '',
        custoMin: r.custo_unitario_min != null ? Number(r.custo_unitario_min) : null,
        custoMax: r.custo_unitario_max != null ? Number(r.custo_unitario_max) : null,
      };
    });
    return { itens: itens, total: itens.length };
  };

  // Aplicação de injetável em paciente. Baixa FIFO automática: consome do(s)
  // lote(s) que vencem primeiro até zerar a quantidade pedida. Cada lote
  // consumido vira um movimento de Saída. Paciente é opcional: quando vem,
  // o nome é registrado na observação; sem paciente, é baixa simples (ex:
  // insumo consumido em procedimento, perda, uso interno).
  // Payload: { produto, categoria?, quantidade, idPaciente?, nomePaciente?, origem?, data?, observacao? }
  ACOES.aplicarInjetavel = async function (dados) {
    var produto = String(dados && dados.produto || '').trim();
    var qtdPedida = Number(dados && dados.quantidade);
    var idPaciente = String(dados && dados.idPaciente || '').trim();
    var nomePaciente = String(dados && dados.nomePaciente || '').trim();
    if (!produto) throw new Error('produto obrigatório');
    if (!(qtdPedida > 0)) throw new Error('quantidade deve ser maior que zero');
    // Paciente opcional: baixa por produto (sem vínculo) é cenário normal.
    // Puxa saldo por lote (view já agrupa por produto+lote) e filtra os desse produto
    var saldos = (await ACOES.listarSaldoEstoque({ categoria: dados && dados.categoria || null })).itens || [];
    var lotes = saldos.filter(function (s) {
      return String(s.produto || '').toLowerCase() === produto.toLowerCase() && s.qtdAtual > 0;
    });
    if (!lotes.length) throw new Error('nenhum lote disponível de ' + produto);
    // Ordena FIFO: lote com validade mais próxima primeiro, lotes sem validade
    // vão por último (não dá pra priorizar sem data).
    lotes.sort(function (a, b) {
      if (!a.validade && !b.validade) return 0;
      if (!a.validade) return 1;
      if (!b.validade) return -1;
      return String(a.validade).localeCompare(String(b.validade));
    });
    var totalDisponivel = lotes.reduce(function (s, l) { return s + l.qtdAtual; }, 0);
    if (totalDisponivel < qtdPedida) {
      throw new Error('estoque insuficiente de ' + produto + ' (disponível ' + totalDisponivel + ', pedido ' + qtdPedida + ')');
    }
    // Distribui a quantidade pelos lotes mais próximos de vencer
    var baixados = [];
    var falta = qtdPedida;
    var dataAp = _dataOuNull(dados && dados.data) || hoje();
    var obsBase = String(dados && dados.observacao || '').trim();
    var origemBase = String(dados && dados.origem || '').trim()
      || (nomePaciente || idPaciente ? 'aplicacao' : 'baixa');
    var refPaciente = (idPaciente || nomePaciente)
      ? (idPaciente || await _resolverIdPaciente(idPaciente, nomePaciente) || null)
      : null;
    for (var i = 0; i < lotes.length && falta > 0; i++) {
      var l = lotes[i];
      var consumir = Math.min(l.qtdAtual, falta);
      var obs = '';
      if (nomePaciente || idPaciente) {
        obs = 'Aplicação em ' + (nomePaciente || idPaciente);
      }
      if (obsBase) obs += (obs ? ' - ' : '') + obsBase;
      var ins = await sb.from('operacao_estoque_movimentos').insert({
        tipo: 'Saida',
        produto: produto,
        categoria: (dados && dados.categoria) || 'injetavel',
        quantidade: consumir,
        lote: l.lote || null,
        validade: l.validade || null,
        origem: origemBase,
        ref_id: null,
        data: dataAp,
        observacao: obs + (refPaciente ? ' (' + refPaciente + ')' : '') || null,
        operador: getOperadorAtual().nome || null,
      }).select();
      if (ins.error) throw new Error('falha ao baixar lote ' + (l.lote || '[sem lote]') + ': ' + ins.error.message);
      baixados.push({ lote: l.lote || '', validade: l.validade || '', quantidade: consumir, movimentoId: ins.data[0].id });
      falta -= consumir;
    }
    _auditar('operacao_estoque_movimentos', { acao: 'aplicarInjetavel', produto: produto, paciente: nomePaciente || null, quantidade: qtdPedida, lotes: baixados });
    return { ok: true, baixados: baixados, totalBaixado: qtdPedida };
  };

  // Resumo de alertas pro badge do card no hub. Classifica cada linha do saldo
  // como vermelho (zerado / vencido) ou amarelo (abaixo do mínimo / vencendo
  // em até 60 dias). Devolve totais e a lista limitada pra renderização rápida.
  ACOES.alertasEstoque = async function () {
    var saldo = (await ACOES.listarSaldoEstoque()).itens || [];
    var hojeStr = hoje();
    var _addDias = function (iso, dias) {
      var d = new Date(iso + 'T00:00:00');
      d.setDate(d.getDate() + dias);
      return d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
    };
    var limiteVencendo = _addDias(hojeStr, 60);
    var vermelho = [], amarelo = [];
    saldo.forEach(function (s) {
      var zerado = s.qtdAtual <= 0;
      var vencido = s.validade && s.validade <= hojeStr && s.qtdAtual > 0;
      var vencendo = s.validade && s.validade > hojeStr && s.validade <= limiteVencendo && s.qtdAtual > 0;
      var baixo = s.estoqueMinimo > 0 && s.qtdAtual > 0 && s.qtdAtual < s.estoqueMinimo;
      if (zerado || vencido) vermelho.push(Object.assign({}, s, { motivo: zerado ? 'zerado' : 'vencido' }));
      else if (vencendo || baixo) amarelo.push(Object.assign({}, s, { motivo: vencendo ? 'vencendo' : 'abaixo_minimo' }));
    });
    return {
      ok: true,
      totalProdutos: saldo.length,
      vermelho: vermelho.length,
      amarelo: amarelo.length,
      itensVermelho: vermelho,
      itensAmarelo: amarelo,
    };
  };

  // ── Financeiro: entradas (operacao_entradas) ───────────────────────────
  ACOES.recebimento = async function (dados) {
    // Decisão B1 (mantida): ID SERVIÇO obrigatório em escrita nova.
    var idServico = String(dados.idServico || '').trim();
    if (!idServico) throw new Error('idServico obrigatório, selecione qual serviço está sendo pago');
    var codigoRec = await _proximoCodigo('RC', [
      { tabela: 'operacao_entradas', coluna: 'codigo' },
    ]);
    var pacCodigoRec = await _resolverIdPaciente(dados.idPaciente, dados.nome);
    var dataRC = _dataOuNull(dados.data) || hoje();
    var formaRC = _textoOuNull(dados.formaPagamento || dados.forma_pagamento) || '';
    // Status automático: cartão de crédito sempre entra como "confirmado" (Sicredi
    // credita conforme cronograma). Outras formas com data futura entram como
    // "aguardando" e precisam de confirmação manual quando a data chegar.
    var ehCartaoCred = /crédito|credito/i.test(formaRC) && !/débito|debito/i.test(formaRC);
    var statusInicial = (dataRC > hoje() && !ehCartaoCred) ? 'aguardando' : 'confirmado';
    var recInsert = await sb.from('operacao_entradas').insert({
      codigo: codigoRec,
      paciente_codigo: pacCodigoRec,
      paciente: _textoOuNull(dados.nome),
      codigo_servico: idServico,
      tipo_entrada_id: _textoOuNull(dados.idTipoEntrada),
      data: dataRC,
      forma_pagamento: formaRC || null,
      parcelas: Number(dados.numParcelas || dados.parcelas || 1),
      valor: Number(dados.valor || 0),
      chave: _textoOuNull(dados.chave),
      tipo_entrada: _textoOuNull(dados.tipoEntrada),
      status_pagamento: statusInicial,
      operador: getOperadorAtual().nome || null,
    }).select();
    if (recInsert.error) throw new Error(recInsert.error.message);
    if (!recInsert.data || recInsert.data.length === 0) throw new Error('recebimento não inserido (RLS bloqueou)');
    _auditar('operacao_entradas', { acao: 'recebimento', codigo: codigoRec, nome: dados.nome, idServico: idServico, valor: dados.valor, status: statusInicial });
    return { ok: true, id: codigoRec, linha: recInsert.data[0].id, statusPagamento: statusInicial };
  };

  // Confirma ou marca como "não entrou" um RC em status "aguardando".
  // Usado pela caixa de pendentes no Painel Central e pelo Histórico de Entradas.
  // Payload: { linha, confirmado: true | false }
  ACOES.confirmarRecebimento = async function (dados) {
    if (!dados || !dados.linha) throw new Error('campo "linha" obrigatório');
    var novoStatus = (dados.confirmado === false) ? 'nao_entrou' : 'confirmado';
    var res = await sb.from('operacao_entradas')
      .update({ status_pagamento: novoStatus })
      .eq('id', dados.linha)
      .select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou id não encontrado)');
    _auditar('operacao_entradas', { acao: 'confirmarRecebimento', id: dados.linha, status: novoStatus });
    return { ok: true, linha: dados.linha, status: novoStatus };
  };

  // Antecipação de recebíveis (Sicredi/Cielo). Antecipa parcelas futuras do
  // cartão trazendo dinheiro pro caixa hoje, com um custo (taxa cobrada pela
  // operadora). Lança 2 registros atomicamente:
  //   1) Entrada no valor BRUTO antecipado, forma "Antecipação Sicredi".
  //      Esse marcador é usado pelo Resumo Financeiro pra abater do "A receber".
  //   2) Saída no valor do CUSTO (opcional), categoria "Despesas financeiras
  //      e bancárias" / "Taxas de antecipação". Vira despesa no faturamento.
  // Payload: { data?, valor, custo?, observacao? }
  ACOES.antecipacao = async function (dados) {
    var valorAnt = Number(dados && dados.valor);
    if (!(valorAnt > 0)) throw new Error('valor antecipado deve ser maior que zero');
    var custoAnt = Number(dados && dados.custo) || 0;
    var dataAnt = _dataOuNull(dados && dados.data) || hoje();
    var obs = String((dados && dados.observacao) || '').trim();

    var codigoRC = await _proximoCodigo('RC', [{ tabela: 'operacao_entradas', coluna: 'codigo' }]);
    var ins = await sb.from('operacao_entradas').insert({
      codigo: codigoRC,
      paciente: 'Antecipação Sicredi',
      data: dataAnt,
      forma_pagamento: 'Antecipação Sicredi',
      parcelas: 1,
      valor: valorAnt,
      tipo_entrada: 'antecipacao',
      operador: getOperadorAtual().nome || null,
    }).select();
    if (ins.error) throw new Error('falha ao lançar antecipação: ' + ins.error.message);
    if (!ins.data || ins.data.length === 0) throw new Error('antecipação não inserida (RLS bloqueou)');

    var saidaOk = false;
    if (custoAnt > 0) {
      try {
        await ACOES.despesa({
          descricao: 'Sicredi (taxa antecipação)',
          observacao: obs ? ('Taxa de antecipação de recebíveis - ' + obs) : 'Taxa de antecipação de recebíveis',
          data: dataAnt,
          dataVencimento: dataAnt,
          mesCompetencia: dataAnt.substring(0, 7),
          categoria: 'Despesas financeiras e bancárias',
          subcategoria: 'Taxas de antecipação',
          valor: custoAnt,
          forma_pagamento: 'Débito automático',
          parcelas: 1,
        });
        saidaOk = true;
      } catch (err) {
        // Rollback: apaga a entrada se o custo falhou. Mantém atomicidade.
        try { await sb.from('operacao_entradas').delete().eq('id', ins.data[0].id); } catch (e) {}
        throw new Error('falha ao lançar custo da antecipação: ' + err.message + ' (entrada revertida)');
      }
    }
    _auditar('operacao_entradas', { acao: 'antecipacao', codigo: codigoRC, valor: valorAnt, custo: custoAnt, custoLancado: saidaOk });
    return { ok: true, codigoRC: codigoRC, valorLiquido: valorAnt - custoAnt };
  };

  ACOES.listarRecebimentos = async function (dados) {
    var rows = await _rowsAll(function () {
      return sb.from('operacao_entradas')
        .select('id, codigo, paciente_codigo, paciente, codigo_servico, tipo_entrada_id, data, forma_pagamento, parcelas, valor, chave, tipo_entrada, status_pagamento')
        .order('data', { ascending: false, nullsFirst: false })
        .order('criado_em', { ascending: false });
    });
    var recebimentos = rows.map(function (r) {
      return {
        linha: r.id,
        idPagamento: r.codigo || '',
        idPaciente: r.paciente_codigo || '',
        idTipoEntrada: r.tipo_entrada_id || '',
        idServico: r.codigo_servico || '',
        data: r.data || '',
        nome: r.paciente || '',
        formaPagamento: r.forma_pagamento || '',
        parcelas: Number(r.parcelas) || 1,
        valor: Number(r.valor) || 0,
        chave: r.chave || '',
        notaFiscal: r.tipo_entrada || '',
        statusPagamento: r.status_pagamento || 'confirmado',
      };
    });
    return { recebimentos: recebimentos, total: recebimentos.length };
  };

  ACOES.atualizarRecebimento = async function (dados) {
    if (!dados.linha) throw new Error('campo "linha" obrigatório');
    var update = {};
    if (dados.valor !== undefined)          update.valor = Number(dados.valor) || 0;
    if (dados.data !== undefined)           update.data = _dataOuNull(dados.data);
    if (dados.nome !== undefined) {
      update.paciente = dados.nome;
      // Se o nome mudou mas o `idPaciente` não veio no payload, tenta achar o
      // P#### correspondente. Ignora acento: puxa candidatos pelo 1º token
      // via ilike (indexável) e compara normalizado (NFD), "Aclecia" bate
      // com "Aclécia" e vice-versa. Sem isso o ilike falhava e o vínculo
      // antigo (potencialmente errado) permanecia.
      if (dados.idPaciente === undefined && dados.nome) {
        try {
          function _normNome(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); }
          var alvoN = _normNome(dados.nome);
          // Não usa .ilike com token, case-insensitive mas sensível a acento
          // no PostgREST. Puxa todos os cadastros com código e compara no cliente.
          var candidatos = await _rowsAll(function () {
            return sb.from('cadastro_pacientes').select('codigo, nome').not('codigo', 'is', null);
          });
          var achado = candidatos.find(function (c) { return _normNome(c.nome) === alvoN; });
          if (achado && achado.codigo) update.paciente_codigo = achado.codigo;
        } catch (e) { /* silencioso, se falhar, mantém o código antigo */ }
      }
    }
    // idPaciente explícito no payload sobrepõe qualquer autodescoberta
    if (dados.idPaciente !== undefined) update.paciente_codigo = _textoOuNull(dados.idPaciente);
    if (dados.formaPagamento !== undefined) update.forma_pagamento = dados.formaPagamento;
    if (dados.parcelas !== undefined)       update.parcelas = Number(dados.parcelas) || 1;
    if (dados.notaFiscal !== undefined)     update.tipo_entrada = dados.notaFiscal;
    if (dados.idServico !== undefined)      update.codigo_servico = _textoOuNull(dados.idServico);
    if (Object.keys(update).length === 0) throw new Error('nenhum campo pra atualizar');
    var res = await sb.from('operacao_entradas').update(update).eq('id', dados.linha).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou id não encontrado)');
    _auditar('operacao_entradas', { acao: 'atualizarRecebimento', id: dados.linha, mudancas: update });
    return { ok: true, linha: dados.linha };
  };

  ACOES.removerRecebimento = async function (dados) {
    if (!dados.linha) throw new Error('campo "linha" obrigatório');
    var res = await sb.from('operacao_entradas').delete().eq('id', dados.linha).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha removida (RLS ou id não encontrado)');
    _auditar('operacao_entradas', { acao: 'removerRecebimento', id: dados.linha });
    return { ok: true, linha: dados.linha };
  };

  // ── Financeiro: saídas (operacao_saidas) ───────────────────────────────
  ACOES.despesa = async function (dados) {
    var descricao = String(dados.descricao || '').trim();
    if (!descricao) throw new Error('descrição obrigatória');
    var mesComp = null;
    if (dados.mesCompetencia) {
      var m = String(dados.mesCompetencia).substring(0, 7);
      if (/^\d{4}-\d{2}$/.test(m)) mesComp = m + '-01';
    }
    var payload = {
      data: _dataOuNull(dados.data) || hoje(),
      descricao: descricao,
      observacao: _textoOuNull(dados.observacao),
      categoria: _textoOuNull(dados.categoria),
      subcategoria: _textoOuNull(dados.subcategoria),
      mes_competencia: mesComp,
      data_vencimento: _dataOuNull(dados.dataVencimento),
      valor: Number(dados.valor || 0),
      forma_pagamento: _textoOuNull(dados.formaPagamento || dados.forma_pagamento),
      parcelas: Number(dados.parcelas || 1),
      // Flag do cartão de crédito: se true, a parcela 1 cai NA fatura desse mês
      // (usa a data original). Se false, a parcela 1 cai no mês seguinte
      // (data + 1 mês). Default false = comportamento padrão do cartão.
      parcela1_este_mes: dados.parcela1EsteMes === true,
      operador: getOperadorAtual().nome || null,
      despesa_fixa_id: dados.despesaFixaId || null,
      pendente_confirmacao: dados.pendenteConfirmacao === true,
    };
    await _exec(sb.from('operacao_saidas').insert(payload));
    _auditar('operacao_saidas', { acao: 'despesa', descricao: descricao });
    return { ok: true };
  };

  ACOES.listarDespesas = async function (dados) {
    var rows = await _rowsAll(function () {
      return sb.from('operacao_saidas')
        .select('id, codigo, data, descricao, observacao, categoria, subcategoria, mes_competencia, data_vencimento, valor, forma_pagamento, parcelas, parcela1_este_mes, despesa_fixa_id, pendente_confirmacao')
        .order('data', { ascending: false, nullsFirst: false })
        .order('criado_em', { ascending: false });
    });
    var despesas = rows
      // Esconde as pendentes de fixa que a operadora descartou (soft-delete)
      .filter(function (r) { return !/^\[descartada pela operadora\]/.test(String(r.observacao || '')); })
      .map(function (r) {
        var mc = r.mes_competencia ? String(r.mes_competencia).substring(0, 7) : '';
        return {
          linha: r.id,
          codigo: r.codigo || '',
          data: r.data || '',
          descricao: r.descricao || '',
          observacao: r.observacao || '',
          categoria: r.categoria || '',
          subcategoria: r.subcategoria || '',
          mesCompetencia: mc,
          dataVencimento: r.data_vencimento || '',
          valor: Number(r.valor) || 0,
          formaPagamento: r.forma_pagamento || '',
          parcelas: Number(r.parcelas) || 1,
          parcela1EsteMes: r.parcela1_este_mes === true,
          despesaFixaId: r.despesa_fixa_id || null,
          pendenteConfirmacao: r.pendente_confirmacao === true,
        };
      });
    return { despesas: despesas, total: despesas.length };
  };

  ACOES.atualizarDespesa = async function (dados) {
    if (!dados.linha) throw new Error('campo "linha" obrigatório');
    var update = {};
    if (dados.valor !== undefined)               update.valor = Number(dados.valor) || 0;
    if (dados.data !== undefined)                update.data = _dataOuNull(dados.data);
    if (dados.descricao !== undefined)           update.descricao = dados.descricao;
    if (dados.observacao !== undefined)          update.observacao = _textoOuNull(dados.observacao);
    if (dados.categoria !== undefined)           update.categoria = _textoOuNull(dados.categoria);
    if (dados.subcategoria !== undefined)        update.subcategoria = dados.subcategoria;
    if (dados.mesCompetencia !== undefined) {
      var mm = String(dados.mesCompetencia || '').substring(0, 7);
      update.mes_competencia = /^\d{4}-\d{2}$/.test(mm) ? (mm + '-01') : null;
    }
    if (dados.dataVencimento !== undefined)      update.data_vencimento = _dataOuNull(dados.dataVencimento);
    if (dados.formaPagamento !== undefined)      update.forma_pagamento = dados.formaPagamento;
    if (dados.parcelas !== undefined)            update.parcelas = Number(dados.parcelas) || 1;
    if (dados.parcela1EsteMes !== undefined)     update.parcela1_este_mes = dados.parcela1EsteMes === true;
    if (dados.pendenteConfirmacao !== undefined) update.pendente_confirmacao = dados.pendenteConfirmacao === true;
    if (Object.keys(update).length === 0) throw new Error('nenhum campo pra atualizar');
    await _exec(sb.from('operacao_saidas').update(update).eq('id', dados.linha));
    _auditar('operacao_saidas', { acao: 'atualizarDespesa', id: dados.linha, mudancas: update });
    return { ok: true, linha: dados.linha };
  };

  ACOES.removerDespesa = async function (dados) {
    if (!dados.linha) throw new Error('campo "linha" obrigatório');
    // Se for uma pendente gerada por despesa fixa, NÃO deleta, marca como
    // "descartada" (valor=0, pendente_confirmacao=false, observacao com marker).
    // Motivo: se deletasse, o `gerarPendentesDespesasFixas` re-cria na próxima
    // abertura (não sabe que foi descartada). Marcada, a chave (fixa+data)
    // continua no índice `jaGerado` e não re-gera.
    var atual = await _rows(sb.from('operacao_saidas').select('id, despesa_fixa_id, pendente_confirmacao, observacao').eq('id', dados.linha).limit(1));
    var reg = atual[0];
    if (reg && reg.despesa_fixa_id && reg.pendente_confirmacao === true) {
      var obsNova = '[descartada pela operadora]' + (reg.observacao ? ' · ' + reg.observacao : '');
      await _exec(sb.from('operacao_saidas').update({
        valor: 0,
        pendente_confirmacao: false,
        observacao: obsNova,
      }).eq('id', dados.linha));
      _auditar('operacao_saidas', { acao: 'removerDespesa_softDelete_pendenteFixa', id: dados.linha });
      return { ok: true, linha: dados.linha, softDelete: true };
    }
    // Não é pendente de fixa, delete normal
    await _exec(sb.from('operacao_saidas').delete().eq('id', dados.linha));
    _auditar('operacao_saidas', { acao: 'removerDespesa', id: dados.linha });
    return { ok: true, linha: dados.linha };
  };

  // ── Beneficiários (beneficiarios), combobox padronizado ───────────────
  ACOES.listarBeneficiarios = async function () {
    var rows = await _rowsAll(function () {
      return sb.from('beneficiarios')
        .select('id, nome, categoria_padrao, subcategoria_padrao, sem_padrao')
        .order('nome', { ascending: true });
    });
    return {
      beneficiarios: rows.map(function (r) {
        return {
          id: r.id,
          nome: r.nome || '',
          categoriaPadrao: r.categoria_padrao || '',
          subcategoriaPadrao: r.subcategoria_padrao || '',
          semPadrao: r.sem_padrao === true,
        };
      }),
    };
  };

  ACOES.cadastrarBeneficiario = async function (dados) {
    var nome = String(dados.nome || '').trim();
    if (!nome) throw new Error('nome obrigatório');
    var jaExiste = await sb.from('beneficiarios')
      .select('id, nome, categoria_padrao, subcategoria_padrao, sem_padrao').ilike('nome', nome).limit(1);
    if (jaExiste.error) throw new Error(jaExiste.error.message);
    if (jaExiste.data && jaExiste.data.length) {
      var b = jaExiste.data[0];
      return {
        ok: true, id: b.id, nome: b.nome,
        categoriaPadrao: b.categoria_padrao || '',
        subcategoriaPadrao: b.subcategoria_padrao || '',
        semPadrao: b.sem_padrao === true,
        existente: true,
      };
    }
    var payload = { nome: nome };
    var semPadrao = dados.semPadrao === true;
    payload.sem_padrao = semPadrao;
    // Se marcado como multi-categoria, não guarda padrão mesmo que venha no dados
    if (!semPadrao) {
      if (dados.categoriaPadrao)    payload.categoria_padrao = _textoOuNull(dados.categoriaPadrao);
      if (dados.subcategoriaPadrao) payload.subcategoria_padrao = _textoOuNull(dados.subcategoriaPadrao);
    }
    var res = await sb.from('beneficiarios').insert(payload).select();
    if (res.error) throw new Error(res.error.message);
    _auditar('beneficiarios', { acao: 'cadastrar', nome: nome, id: res.data[0].id, semPadrao: semPadrao });
    return {
      ok: true, id: res.data[0].id, nome: nome,
      categoriaPadrao: payload.categoria_padrao || '',
      subcategoriaPadrao: payload.subcategoria_padrao || '',
      semPadrao: semPadrao,
    };
  };

  ACOES.removerBeneficiario = async function (dados) {
    if (!dados.id) throw new Error('id obrigatório');
    // Só remove da lista de beneficiários. NÃO toca em operacao_saidas nem
    // despesas_fixas, os lançamentos históricos que usaram esse nome ficam
    // intactos (o vínculo é por texto, não por FK).
    var res = await sb.from('beneficiarios').delete().eq('id', dados.id).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha removida (RLS ou id não encontrado)');
    _auditar('beneficiarios', { acao: 'remover', id: dados.id });
    return { ok: true };
  };

  ACOES.atualizarBeneficiario = async function (dados) {
    if (!dados.id) throw new Error('id obrigatório');
    var update = {};
    if (dados.nome !== undefined)                update.nome = String(dados.nome).trim();
    if (dados.categoriaPadrao !== undefined)     update.categoria_padrao = _textoOuNull(dados.categoriaPadrao);
    if (dados.subcategoriaPadrao !== undefined)  update.subcategoria_padrao = _textoOuNull(dados.subcategoriaPadrao);
    if (dados.semPadrao !== undefined)           update.sem_padrao = dados.semPadrao === true;
    if (Object.keys(update).length === 0) throw new Error('nenhum campo pra atualizar');
    var res = await sb.from('beneficiarios').update(update).eq('id', dados.id).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou id não encontrado)');
    _auditar('beneficiarios', { acao: 'atualizar', id: dados.id, mudancas: update });
    return { ok: true };
  };

  // ── Despesas fixas (despesas_fixas), cadastro recorrente ──────────────
  // Ao cadastrar, define nome/valor/recorrência. Ao carregar o histórico de
  // saídas, gerarPendentesDespesasFixas cria automaticamente os lançamentos
  // pendentes de cada fixa cujo vencimento do período já chegou.
  ACOES.listarDespesasFixas = async function (dados) {
    var q = sb.from('despesas_fixas')
      .select('id, nome, valor_padrao, observacao, categoria, subcategoria, forma_pagamento, recorrencia, dia_vencimento, ativo, criado_em')
      .order('ativo', { ascending: false })
      .order('nome', { ascending: true });
    if (dados && dados.somenteAtivas) q = q.eq('ativo', true);
    var rows = await _rowsAll(function () { return q; });
    return {
      despesasFixas: rows.map(function (r) {
        return {
          id: r.id, nome: r.nome,
          valor: Number(r.valor_padrao) || 0,
          observacao: r.observacao || '',
          categoria: r.categoria || '',
          subcategoria: r.subcategoria || '',
          formaPagamento: r.forma_pagamento || '',
          recorrencia: r.recorrencia || 'mensal',
          diaVencimento: Number(r.dia_vencimento) || 0,
          ativo: r.ativo === true,
          criadoEm: r.criado_em,
        };
      }),
    };
  };

  ACOES.cadastrarDespesaFixa = async function (dados) {
    var nome = String(dados.nome || '').trim();
    if (!nome) throw new Error('nome obrigatório');
    var recorrencia = String(dados.recorrencia || 'mensal').trim();
    if (['semanal','mensal','semestral','anual'].indexOf(recorrencia) < 0) throw new Error('recorrência inválida');
    var res = await sb.from('despesas_fixas').insert({
      nome: nome,
      valor_padrao: dados.valor != null ? Number(dados.valor) : null,
      observacao: _textoOuNull(dados.observacao),
      categoria: _textoOuNull(dados.categoria),
      subcategoria: _textoOuNull(dados.subcategoria),
      forma_pagamento: _textoOuNull(dados.formaPagamento),
      recorrencia: recorrencia,
      dia_vencimento: dados.diaVencimento != null ? Number(dados.diaVencimento) : null,
      ativo: dados.ativo === false ? false : true,
    }).select();
    if (res.error) throw new Error(res.error.message);
    _auditar('despesas_fixas', { acao: 'cadastrar', nome: nome, id: res.data[0].id });
    return { ok: true, id: res.data[0].id };
  };

  ACOES.atualizarDespesaFixa = async function (dados) {
    if (!dados.id) throw new Error('id obrigatório');
    var update = { atualizado_em: new Date().toISOString() };
    if (dados.nome !== undefined)           update.nome = String(dados.nome).trim();
    if (dados.valor !== undefined)          update.valor_padrao = dados.valor != null ? Number(dados.valor) : null;
    if (dados.observacao !== undefined)     update.observacao = _textoOuNull(dados.observacao);
    if (dados.categoria !== undefined)      update.categoria = _textoOuNull(dados.categoria);
    if (dados.subcategoria !== undefined)   update.subcategoria = _textoOuNull(dados.subcategoria);
    if (dados.formaPagamento !== undefined) update.forma_pagamento = _textoOuNull(dados.formaPagamento);
    if (dados.recorrencia !== undefined)    update.recorrencia = dados.recorrencia;
    if (dados.diaVencimento !== undefined)  update.dia_vencimento = dados.diaVencimento != null ? Number(dados.diaVencimento) : null;
    if (dados.ativo !== undefined)          update.ativo = dados.ativo === true;
    var res = await sb.from('despesas_fixas').update(update).eq('id', dados.id).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha atualizada (RLS ou id não encontrado)');
    // Propaga valor novo pras PENDENTES já geradas (ainda não confirmadas).
    // Reajuste do aluguel: as pendentes desse mês passam a refletir o valor
    // atual. Confirmadas continuam com o valor antigo (histórico preservado).
    var pendUp = 0;
    if (dados.valor !== undefined) {
      var upPend = await sb.from('operacao_saidas')
        .update({ valor: Number(dados.valor) || 0 })
        .eq('despesa_fixa_id', dados.id)
        .eq('pendente_confirmacao', true)
        .select();
      if (upPend.error) throw new Error('valor atualizado na despesa fixa mas falhou nas pendentes: ' + upPend.error.message);
      pendUp = (upPend.data || []).length;
    }
    _auditar('despesas_fixas', { acao: 'atualizar', id: dados.id, mudancas: update, pendentesAtualizadas: pendUp });
    return { ok: true, pendentesAtualizadas: pendUp };
  };

  ACOES.removerDespesaFixa = async function (dados) {
    if (!dados.id) throw new Error('id obrigatório');
    // Desvincula pendentes/lançamentos antes de deletar, senão o delete
    // pode quebrar por FK ou deixar `despesa_fixa_id` apontando pra id que
    // não existe mais. A UI promete "solta o vínculo, não apaga o lançamento".
    var upDesv = await sb.from('operacao_saidas')
      .update({ despesa_fixa_id: null })
      .eq('despesa_fixa_id', dados.id)
      .select();
    if (upDesv.error) throw new Error('falha ao desvincular saídas antes de remover a despesa fixa: ' + upDesv.error.message);
    var desvinc = (upDesv.data || []).length;
    var res = await sb.from('despesas_fixas').delete().eq('id', dados.id).select();
    if (res.error) throw new Error(res.error.message);
    if (!res.data || res.data.length === 0) throw new Error('nenhuma linha removida (RLS ou id não encontrado)');
    _auditar('despesas_fixas', { acao: 'remover', id: dados.id, saidasDesvinculadas: desvinc });
    return { ok: true, saidasDesvinculadas: desvinc };
  };

  // Gera lançamentos pendentes de despesas fixas ativas cujo vencimento do
  // período já chegou (hoje ou antes) e ainda não têm registro correspondente.
  ACOES.gerarPendentesDespesasFixas = async function () {
    var fixas = (await ACOES.listarDespesasFixas({ somenteAtivas: true })).despesasFixas || [];
    if (!fixas.length) return { criadas: 0 };
    // Puxa saídas já ligadas a fixas pra evitar duplicar
    var saidasFixas = await _rowsAll(function () {
      return sb.from('operacao_saidas')
        .select('data, despesa_fixa_id')
        .not('despesa_fixa_id', 'is', null);
    });
    // Índice: fixa_id → { 'YYYY-MM-DD': true }
    var jaGerado = {};
    saidasFixas.forEach(function (s) {
      if (!s.despesa_fixa_id) return;
      if (!jaGerado[s.despesa_fixa_id]) jaGerado[s.despesa_fixa_id] = {};
      jaGerado[s.despesa_fixa_id][String(s.data || '').substring(0, 10)] = true;
    });
    var hojeStr = hoje();
    var hojeDt = new Date(hojeStr + 'T12:00:00');
    var inicioJanela = new Date(hojeDt.getTime());
    inicioJanela.setDate(inicioJanela.getDate() - 60);
    var criadas = [];
    fixas.forEach(function (f) {
      var datas = _vencimentosDespesaFixa(f, inicioJanela, hojeDt);
      datas.forEach(function (dt) {
        var chave = _ymd(dt);
        if (jaGerado[f.id] && jaGerado[f.id][chave]) return;
        criadas.push({
          data: chave,
          data_vencimento: chave,
          mes_competencia: chave.substring(0, 7) + '-01',
          descricao: f.nome,
          observacao: _textoOuNull(f.observacao),
          categoria: _textoOuNull(f.categoria),
          subcategoria: _textoOuNull(f.subcategoria),
          valor: Number(f.valor) || 0,
          forma_pagamento: _textoOuNull(f.formaPagamento),
          parcelas: 1,
          despesa_fixa_id: f.id,
          pendente_confirmacao: true,
          operador: null,
        });
      });
    });
    if (criadas.length) {
      var ins = await sb.from('operacao_saidas').insert(criadas).select();
      if (ins.error) throw new Error(ins.error.message);
      _auditar('operacao_saidas', { acao: 'gerarPendentesFixas', criadas: ins.data.length });
    }
    return { criadas: criadas.length };
  };

  // Retorna todas as datas de vencimento de uma despesa fixa dentro da janela.
  // recorrencia: semanal(dia 0-6), mensal(dia 1-31), semestral(ancorada na criação),
  // anual(dia+mês da criação).
  function _vencimentosDespesaFixa(f, inicio, fim) {
    var out = [];
    var rec = f.recorrencia;
    var d = Number(f.diaVencimento) || 1;
    if (rec === 'semanal') {
      var cur = new Date(inicio.getTime());
      while (cur <= fim) {
        if (cur.getDay() === (d % 7)) out.push(new Date(cur.getTime()));
        cur.setDate(cur.getDate() + 1);
      }
    } else if (rec === 'mensal') {
      var y = inicio.getFullYear(), m = inicio.getMonth();
      while (true) {
        var dt = _diaDoMes(y, m, d);
        if (dt > fim) break;
        if (dt >= inicio) out.push(dt);
        m++; if (m > 11) { m = 0; y++; }
      }
    } else if (rec === 'semestral') {
      var criado = f.criadoEm ? new Date(f.criadoEm) : inicio;
      var yy = criado.getFullYear(), mm = criado.getMonth(), dd = criado.getDate();
      while (_diaDoMes(yy, mm, dd) > inicio) { mm -= 6; if (mm < 0) { mm += 12; yy--; } }
      while (true) {
        var dt2 = _diaDoMes(yy, mm, dd);
        if (dt2 > fim) break;
        if (dt2 >= inicio) out.push(dt2);
        mm += 6; if (mm > 11) { mm -= 12; yy++; }
      }
    } else if (rec === 'anual') {
      var criadoA = f.criadoEm ? new Date(f.criadoEm) : inicio;
      var mesAlvo = criadoA.getMonth();
      var yA = inicio.getFullYear() - 1;
      while (yA <= fim.getFullYear() + 1) {
        var dtA = _diaDoMes(yA, mesAlvo, d);
        if (dtA >= inicio && dtA <= fim) out.push(dtA);
        yA++;
      }
    }
    return out;
  }
  function _diaDoMes(y, m, d) {
    var ultimo = new Date(y, m + 1, 0).getDate();
    return new Date(y, m, Math.min(d, ultimo), 12, 0, 0);
  }
  function _ymd(dt) {
    return dt.getFullYear() + '-' + String(dt.getMonth() + 1).padStart(2, '0') + '-' + String(dt.getDate()).padStart(2, '0');
  }

  // ── Laboratório: log de envios (operacao_laboratorio) ──────────────────
  ACOES.laboratorio = async function (dados) {
    var pacCodigoLab = await _resolverIdPaciente(dados.idPaciente, dados.nome);
    await _exec(sb.from('operacao_laboratorio').insert({
      data_entrega: _dataOuNull(dados.dataEntrega) || hoje(),
      data_retirada: _dataOuNull(dados.dataRetirada),
      local: _textoOuNull(dados.local),
      paciente: String(dados.nome || '').trim(),
      // P#### da paciente, mantém vínculo com cadastro pra homônimas/renomeações
      paciente_codigo: pacCodigoLab,
      exame: _textoOuNull(dados.exame),
      tipo_atendimento: _textoOuNull(dados.tipoAtendimento),
      situacao: _textoOuNull(dados.situacao) || 'Enviado',
      operador: getOperadorAtual().nome || null,
    }));
    _auditar('operacao_laboratorio', { acao: 'laboratorio', nome: dados.nome });
    return { ok: true };
  };

  ACOES.listarLaboratorios = async function (dados) {
    var rows = await _rowsAll(function () {
      return sb.from('operacao_laboratorio')
        .select('id, data_entrega, data_retirada, local, paciente, exame, tipo_atendimento, situacao')
        .order('data_entrega', { ascending: false, nullsFirst: false })
        .order('criado_em', { ascending: false });
    });
    var laboratorios = rows.map(function (r) {
      return {
        linha: r.id,
        dataEntrega: r.data_entrega || '',
        dataRetirada: r.data_retirada || '',
        local: r.local || '',
        nome: r.paciente || '',
        exame: r.exame || '',
        tipoAtendimento: r.tipo_atendimento || '',
        situacao: r.situacao || '',
      };
    });
    return { laboratorios: laboratorios, total: laboratorios.length };
  };

  ACOES.atualizarLaboratorio = async function (dados) {
    if (!dados.linha) throw new Error('campo "linha" obrigatório');
    var update = {};
    if (dados.dataEntrega !== undefined)     update.data_entrega = _dataOuNull(dados.dataEntrega);
    if (dados.dataRetirada !== undefined)    update.data_retirada = _dataOuNull(dados.dataRetirada);
    if (dados.local !== undefined)           update.local = dados.local;
    if (dados.nome !== undefined)            update.paciente = dados.nome;
    if (dados.exame !== undefined)           update.exame = dados.exame;
    if (dados.tipoAtendimento !== undefined) update.tipo_atendimento = dados.tipoAtendimento;
    if (dados.situacao !== undefined)        update.situacao = dados.situacao;
    if (Object.keys(update).length === 0) throw new Error('nenhum campo pra atualizar');
    await _exec(sb.from('operacao_laboratorio').update(update).eq('id', dados.linha));
    _auditar('operacao_laboratorio', { acao: 'atualizarLaboratorio', id: dados.linha, mudancas: update });
    return { ok: true, linha: dados.linha };
  };

  ACOES.removerLaboratorio = async function (dados) {
    if (!dados.linha) throw new Error('campo "linha" obrigatório');
    await _exec(sb.from('operacao_laboratorio').delete().eq('id', dados.linha));
    _auditar('operacao_laboratorio', { acao: 'removerLaboratorio', id: dados.linha });
    return { ok: true, linha: dados.linha };
  };

  // Configurações da clínica (chave/valor)
  var _CONFIG_DEFAULTS = { dia_corte_cartao: '8' };
  ACOES.getConfig = async function () {
    var rows = await _rowsAll(function () {
      return sb.from('operacao_configuracoes').select('chave, valor');
    });
    var out = {};
    Object.keys(_CONFIG_DEFAULTS).forEach(function (k) { out[k] = _CONFIG_DEFAULTS[k]; });
    rows.forEach(function (r) { if (r.chave) out[r.chave] = r.valor; });
    return out;
  };
  ACOES.setConfig = async function (dados) {
    var chave = String(dados.chave || '').trim();
    if (!chave) throw new Error('chave obrigatória');
    var valor = dados.valor == null ? null : String(dados.valor);
    var res = await sb.from('operacao_configuracoes')
      .upsert({ chave: chave, valor: valor, updated_at: new Date().toISOString() },
              { onConflict: 'cliente_id,chave' })
      .select();
    if (res.error) throw new Error(res.error.message);
    _auditar('operacao_configuracoes', { acao: 'setConfig', chave: chave });
    return { ok: true, chave: chave, valor: valor };
  };

  // ───────────────────────────────────────────────────────────────────────
  // callApi, mesma porta de entrada de sempre. Sem mocks, sem token:
  // quem autentica é a sessão do Supabase Auth (e o RLS barra o resto).
  // ───────────────────────────────────────────────────────────────────────
  // Broadcast entre abas, quando uma aba faz uma mutação, outras abas abertas
  // recarregam automaticamente ao voltar ao foco. Alinha estado sem F5 manual.
  var _bc = null;
  try { _bc = ('BroadcastChannel' in window) ? new BroadcastChannel('mychelle-op-mutacoes') : null; }
  catch (e) { _bc = null; }
  function _emitirMutacao(acao) {
    if (!_bc) return;
    try { _bc.postMessage({ acao: acao, at: Date.now() }); } catch (e) { /* silencioso */ }
  }
  // Lista de ações que MUDAM dados, só essas disparam broadcast.
  var _acoesMutantes = /^(cadastrar|atualizar|remover|salvar|despesa|recebimento|novaConsulta|orcamento|vendaProduto|fechar|mover|forcar|gerarPendentes)/;

  async function callApi(acao, dados) {
    var fn = ACOES[acao];
    if (!fn) throw new Error('ação desconhecida: ' + acao);
    var res = await fn(dados || {});
    if (_acoesMutantes.test(acao)) _emitirMutacao(acao);
    return res;
  }

  /** Escuta mutações vindas de outras abas. Callback recebe {acao, at}.
   *  Debounce interno de 400ms, se uma cascata de mutações chega (operadora
   *  clica 5 status seguidos), o listener dispara UMA vez só depois da última.
   *  Sem isso, aba espectadora fazia carregarTudo (9 chamadas paralelas) 5x. */
  function onMutacaoExterna(cb) {
    if (!_bc || typeof cb !== 'function') return function () {};
    var timer = null;
    var ultimaMsg = null;
    var handler = function (ev) {
      ultimaMsg = ev.data || {};
      if (timer) clearTimeout(timer);
      timer = setTimeout(function () { timer = null; try { cb(ultimaMsg); } catch (e) {} }, 400);
    };
    _bc.addEventListener('message', handler);
    return function () {
      try { _bc.removeEventListener('message', handler); } catch (e) {}
      if (timer) clearTimeout(timer);
    };
  }

  // ───────────────────────────────────────────────────────────────────────
  // FUZZY MATCHING, Levenshtein + score 0..1
  // ───────────────────────────────────────────────────────────────────────
  function normalizar(s) {
    return String(s || '')
      .toLowerCase()
      .normalize('NFD').replace(/[̀-ͯ]/g, '')
      .replace(/[^a-z0-9\s]/g, '')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function levenshtein(a, b) {
    if (a === b) return 0;
    if (!a.length) return b.length;
    if (!b.length) return a.length;
    var prev = new Array(b.length + 1);
    var curr = new Array(b.length + 1);
    for (var j = 0; j <= b.length; j++) prev[j] = j;
    for (var i = 1; i <= a.length; i++) {
      curr[0] = i;
      for (var k = 1; k <= b.length; k++) {
        var cost = a[i - 1] === b[k - 1] ? 0 : 1;
        curr[k] = Math.min(curr[k - 1] + 1, prev[k] + 1, prev[k - 1] + cost);
      }
      var tmp = prev; prev = curr; curr = tmp;
    }
    return prev[b.length];
  }

  function similaridade(a, b) {
    var na = normalizar(a), nb = normalizar(b);
    if (!na || !nb) return 0;
    var dist = levenshtein(na, nb);
    var max = Math.max(na.length, nb.length);
    return 1 - (dist / max);
  }

  function buscarFuzzy(query, lista, opts) {
    opts = opts || {};
    var key = opts.key || 'nome';
    var threshold = opts.threshold || 0.55;
    var limit = opts.limit || 8;

    var q = normalizar(query);
    if (!q) return [];
    // Se a query tem espaço, divide em tokens, cada token precisa aparecer no nome
    var tokensQ = q.split(/\s+/).filter(Boolean);

    var resultados = lista.map(function (item) {
      var nome = typeof item === 'string' ? item : item[key];
      var nn = normalizar(nome);
      var score;
      // Match exato/prefixo/substring do nome inteiro tem prioridade
      if (nn === q) score = 1.0;
      else if (nn.indexOf(q) === 0) score = 0.95;
      else if (nn.indexOf(q) >= 0) score = 0.9;
      else if (tokensQ.length > 1 && tokensQ.every(function (t) { return nn.indexOf(t) >= 0; })) {
        // Todos os tokens presentes em qualquer ordem, "davila fabricia" pega "fabricia davila"
        score = 0.85;
      } else {
        // Fuzzy por palavra: pega o melhor score entre a query e cada palavra do nome
        // Assim typo no primeiro nome ("Nme") ainda casa com "Nome Sobrenome..."
        var palavras = nn.split(/\s+/).filter(Boolean);
        var melhor = similaridade(q, nn); // baseline: nome inteiro
        palavras.forEach(function (p) {
          var s = similaridade(q, p);
          if (s > melhor) melhor = s;
        });
        score = melhor;
      }
      return { item: item, nome: nome, score: score };
    }).filter(function (r) { return r.score >= threshold; });

    resultados.sort(function (a, b) { return b.score - a.score; });
    return resultados.slice(0, limit);
  }

  // ───────────────────────────────────────────────────────────────────────
  // AUTOCOMPLETE DE PACIENTE, tema CLARO terracota
  // ───────────────────────────────────────────────────────────────────────
  // Confirma remoção de paciente do cadastro (chamado do X do autocomplete).
  // Se o backend recusa (paciente tem vínculos), mostra a mensagem detalhada.
  function _confirmarRemocaoPaciente(nome, codigo, onOk) {
    var confirmar = function () {
      window.Op.callApi('removerPaciente', { codigo: codigo || null, nome: nome })
        .then(function () {
          window.Op.toast('Paciente removida', 'sucesso');
          if (onOk) onOk();
        })
        .catch(function (err) {
          // Guard-erro (vinculada) mostra popup próprio; outros erros toast normal
          if (/apagar|vínculo|paciente tem/i.test(err.message)) {
            window.Op.confirmModal.open({
              titulo: 'Não é possível remover',
              subtitulo: window.Op.titleCase(nome),
              mensagem: err.message.replace('Não dá pra apagar, ', ''),
              confirmLabel: 'OK',
            });
          } else {
            window.Op.toast('Erro: ' + err.message, 'erro');
          }
        });
    };
    if (window.Op && window.Op.confirmModal) {
      window.Op.confirmModal.open({
        titulo: 'Remover ' + (window.Op.titleCase ? window.Op.titleCase(nome) : nome) + '?',
        mensagem: 'A paciente será apagada do cadastro. Só é permitido se ela não tem nada vinculado (consultas, orçamentos, pagamentos etc). Ação irreversível.',
        confirmLabel: 'Remover',
        perigo: true,
        onConfirm: confirmar,
      });
    } else {
      // Fallback quando edit-modal.js não está na página, usa confirm nativo
      if (window.confirm('Remover "' + nome + '" do cadastro? (Só permite se não tem vínculos)')) {
        confirmar();
      }
    }
  }

  function setupPacienteAutocomplete(args) {
    var input = args.input;
    var hidden = args.hidden;
    var onPick = args.onPick || function () {};
    var onNotFound = args.onNotFound || null;

    var wrap = document.createElement('div');
    wrap.style.position = 'relative';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    var box = document.createElement('div');
    box.className = 'ac-box';
    box.style.cssText = 'position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #e6e6e6;border-radius:8px;margin-top:4px;max-height:280px;overflow-y:auto;z-index:50;display:none;box-shadow:0 8px 24px rgba(0,0,0,.12)';
    wrap.appendChild(box);

    var cachePacientes = [];
    var lastQuery = '';

    async function ensureCache() {
      if (cachePacientes.length === 0) {
        try {
          var res = await callApi('listarPacientes', {});
          cachePacientes = res.pacientes || [];
        } catch (e) {
          console.error('Falha ao carregar pacientes:', e);
          cachePacientes = [];
        }
      }
      return cachePacientes;
    }

    function clearHidden() {
      if (hidden) { hidden.value = ''; hidden.dataset.id = ''; }
    }

    function renderResultados(matches, query) {
      while (box.firstChild) box.removeChild(box.firstChild);
      // Verifica se algum match é exato (nome completo digitado bate 100% com base).
      // Se não bate exato, SEMPRE oferece cadastrar, homônimos parciais (ex: "Aclécia
      // Pereira de Araújo" tendo "Fulana Pereira de Araújo" na base) não devem bloquear
      // o cadastro de paciente nova.
      var temExato = matches.some(function (m) { return m.score >= 0.99; });
      if (matches.length === 0) {
        var empty = document.createElement('div');
        empty.style.cssText = 'padding:14px 16px;color:#9a9a9a;font-size:13px;font-style:italic';
        empty.textContent = 'Nenhuma paciente encontrada para "' + query + '"';
        box.appendChild(empty);
      }
      matches.forEach(function (m) {
        var item = document.createElement('div');
        var pct = Math.round(m.score * 100);
        var warn = m.score >= 0.55 && m.score < 0.85;
        item.style.cssText = 'padding:10px 16px;cursor:pointer;border-bottom:1px solid #f4f1ee;display:flex;align-items:center;justify-content:space-between;gap:10px;color:#2c2c2c;font-size:14px';
        var nameSpan = document.createElement('span');
        nameSpan.style.cssText = 'flex:1;min-width:0';
        // Display em title case, mas o value persistido é o nome ORIGINAL do banco
        nameSpan.textContent = titleCase(m.nome);
        var right = document.createElement('span');
        right.style.cssText = 'display:flex;align-items:center;gap:8px;flex-shrink:0';
        var pctSpan = document.createElement('span');
        pctSpan.style.cssText = 'font-size:11px;font-weight:600;color:' + (warn ? '#f39c12' : '#9a9a9a');
        pctSpan.textContent = warn ? '~' + pct + '% similar' : pct + '%';
        right.appendChild(pctSpan);
        // Botão X, remove a paciente do cadastro (com guard de vínculos no
        // backend). Útil pra apagar pacientes vindas do sync do Quark que a
        // clínica nunca vai atender ou foram criadas por engano.
        var btnDel = document.createElement('button');
        btnDel.type = 'button';
        btnDel.title = 'Remover do cadastro';
        btnDel.setAttribute('aria-label', 'Remover paciente');
        btnDel.textContent = '×';
        btnDel.style.cssText = 'background:transparent;border:1px solid #e6e6e6;color:#9a9a9a;width:22px;height:22px;border-radius:50%;font-size:14px;line-height:1;cursor:pointer;padding:0;display:inline-flex;align-items:center;justify-content:center;transition:all .12s';
        btnDel.addEventListener('mouseover', function () { btnDel.style.borderColor = '#e74c3c'; btnDel.style.color = '#e74c3c'; });
        btnDel.addEventListener('mouseout', function () { btnDel.style.borderColor = '#e6e6e6'; btnDel.style.color = '#9a9a9a'; });
        btnDel.addEventListener('mousedown', function (e) { e.preventDefault(); e.stopPropagation(); });
        btnDel.addEventListener('click', function (e) {
          e.preventDefault(); e.stopPropagation();
          var pacCodigo = (m.item && typeof m.item === 'object' && m.item.id) ? m.item.id : '';
          _confirmarRemocaoPaciente(m.nome, pacCodigo, function () {
            item.remove();
          });
        });
        right.appendChild(btnDel);
        item.appendChild(nameSpan);
        item.appendChild(right);
        item.addEventListener('mouseover', function () { item.style.background = 'rgba(155,81,76,.06)'; });
        item.addEventListener('mouseout', function () { item.style.background = ''; });
        item.addEventListener('mousedown', function (e) {
          if (e.target === btnDel) return; // clique no X não seleciona
          e.preventDefault();
          input.value = titleCase(m.nome);  // display
          if (hidden) {
            hidden.value = m.nome; // persiste valor ORIGINAL
            hidden.dataset.id = (m.item && typeof m.item === 'object' && m.item.id) ? m.item.id : '';
          }
          box.style.display = 'none';
          onPick(m.item);
        });
        box.appendChild(item);
      });
      // Sempre oferece cadastrar quando não tem match exato, mesmo com homônimos
      // parciais na lista (ex: outras "Aclécia" ou outras "Pereira de Araújo").
      if (!temExato && onNotFound) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.style.cssText = 'display:block;width:100%;padding:12px 16px;background:rgba(155,81,76,.06);border:0;border-top:1px solid #e6e6e6;color:#9b514c;font-family:inherit;font-size:13px;font-weight:600;text-align:left;cursor:pointer;letter-spacing:.04em';
        btn.textContent = '+ Cadastrar "' + query + '" como nova paciente';
        btn.addEventListener('mouseover', function () { btn.style.background = 'rgba(155,81,76,.12)'; });
        btn.addEventListener('mouseout', function () { btn.style.background = 'rgba(155,81,76,.06)'; });
        btn.addEventListener('mousedown', function (e) { e.preventDefault(); onNotFound(query); });
        box.appendChild(btn);
      }
      box.style.display = 'block';
    }

    var debounceTimer = null;
    input.addEventListener('input', function () {
      clearHidden();
      var q = input.value.trim();
      lastQuery = q;
      clearTimeout(debounceTimer);
      if (!q || q.length < 2) { box.style.display = 'none'; return; }
      debounceTimer = setTimeout(async function () {
        var pacientes = await ensureCache();
        if (lastQuery !== q) return;
        // Threshold amplo (0.55) pra mostrar sugestões parciais úteis, ajuda a
        // encontrar a paciente com grafia variada. O botão "Cadastrar como nova"
        // aparece SEMPRE junto (a menos que haja match 100%), então sugestões
        // parciais não bloqueiam o cadastro de paciente nova.
        var matches = buscarFuzzy(q, pacientes, { threshold: 0.55, limit: 8 });
        renderResultados(matches, q);
      }, 180);
    });

    input.addEventListener('blur', function () {
      setTimeout(function () { box.style.display = 'none'; }, 200);
    });

    input.addEventListener('focus', function () {
      if (input.value.trim().length >= 2) {
        var event = new Event('input');
        input.dispatchEvent(event);
      }
    });

    return {
      refresh: function () { cachePacientes = []; },
      getCache: function () { return cachePacientes; },
    };
  }

  // ───────────────────────────────────────────────────────────────────────
  // CHECAGEM DE DUPLICATA antes de cadastrar paciente nova
  // ───────────────────────────────────────────────────────────────────────
  async function checarDuplicata(nome) {
    try {
      var res = await callApi('listarPacientes', {});
      var lista = res.pacientes || [];
      var similares = buscarFuzzy(nome, lista, { threshold: 0.75, limit: 3 });
      similares = similares.filter(function (r) { return r.score < 1.0; });
      return similares;
    } catch (e) { return []; }
  }

  // ───────────────────────────────────────────────────────────────────────
  // FORMATAÇÃO
  // ───────────────────────────────────────────────────────────────────────
  function fmtMoeda(n) {
    return 'R$ ' + new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(n || 0));
  }
  function fmtData(iso) {
    if (!iso) return ',';
    var p = String(iso).substring(0, 10).split('-');
    return (p[0] && p[1] && p[2]) ? p[2] + '/' + p[1] + '/' + p[0] : ',';
  }
  function hoje() {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }

  // ───────────────────────────────────────────────────────────────────────
  // TITLE CASE pra nomes brasileiros
  // Converte "BRUNA LAIS SOUSA ARAUJO" → "Bruna Lais Sousa Araujo"
  // Mantém minúsculas em partículas: de, da, do, das, dos, e
  // Respeita iniciais com ponto (J.) e ignora valores vazios/null.
  // Use SEMPRE no DISPLAY, nunca toque o que vai pro banco.
  // ───────────────────────────────────────────────────────────────────────
  var _PARTICULAS_MINUSCULAS = { 'de': 1, 'da': 1, 'do': 1, 'das': 1, 'dos': 1, 'e': 1, 'di': 1, 'du': 1, 'del': 1, 'la': 1, 'le': 1, 'van': 1, 'von': 1 };
  function titleCase(nome) {
    if (!nome) return '';
    var s = String(nome).trim();
    if (!s) return '';
    return s.toLowerCase().split(/\s+/).map(function (w, i) {
      if (!w) return w;
      // Primeira palavra sempre capitaliza (mesmo se for partícula)
      if (i > 0 && _PARTICULAS_MINUSCULAS[w]) return w;
      // Inicial com ponto: J. → J.
      if (w.length === 2 && w[1] === '.') return w[0].toUpperCase() + '.';
      // Capitaliza primeira letra de cada palavra (suporta acentos)
      return w.charAt(0).toLocaleUpperCase('pt-BR') + w.slice(1);
    }).join(' ');
  }

  // ───────────────────────────────────────────────────────────────────────
  // SVG INLINE, ícones vazados/clean (sem emoji, sem dependência externa)
  // ───────────────────────────────────────────────────────────────────────
  var SVG_NS = 'http://www.w3.org/2000/svg';
  var ICONES = {
    clock: { paths: [['circle', { cx: '12', cy: '12', r: '9' }], ['polyline', { points: '12 7 12 12 15 14' }]] },
    pencil: { paths: [['path', { d: 'M12 20h9' }], ['path', { d: 'M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z' }]] },
    trash:  { paths: [['polyline', { points: '3 6 5 6 21 6' }], ['path', { d: 'M19 6l-2 14a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2L5 6' }], ['line', { x1: '10', y1: '11', x2: '10', y2: '17' }], ['line', { x1: '14', y1: '11', x2: '14', y2: '17' }]] },
    check:  { paths: [['polyline', { points: '20 6 9 17 4 12' }]] },
    x:      { paths: [['line', { x1: '18', y1: '6', x2: '6', y2: '18' }], ['line', { x1: '6', y1: '6', x2: '18', y2: '18' }]] },
    history:{ paths: [['path', { d: 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8' }], ['polyline', { points: '3 3 3 8 8 8' }], ['polyline', { points: '12 7 12 12 15 14' }]] },
  };
  function makeIcon(nome, opts) {
    opts = opts || {};
    var def = ICONES[nome] || ICONES.clock;
    var svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('width', String(opts.size || 18));
    svg.setAttribute('height', String(opts.size || 18));
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', String(opts.strokeWidth || 1.6));
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    def.paths.forEach(function (p) {
      var tag = p[0], attrs = p[1];
      var el = document.createElementNS(SVG_NS, tag);
      Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
      svg.appendChild(el);
    });
    return svg;
  }

  // ───────────────────────────────────────────────────────────────────────
  // TOAST de feedback, tema claro
  // ───────────────────────────────────────────────────────────────────────
  function toast(msg, tipo) {
    var existing = document.getElementById('op-toast');
    if (existing) existing.remove();
    var el = document.createElement('div');
    el.id = 'op-toast';
    var cor = tipo === 'erro' ? '#e74c3c' : tipo === 'aviso' ? '#f39c12' : '#2ecc71';
    el.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:#fff;border:1.5px solid ' + cor + ';color:' + cor + ';padding:14px 22px;border-radius:10px;font-weight:600;font-size:14px;z-index:9999;box-shadow:0 6px 20px rgba(0,0,0,.18);max-width:90vw';
    el.textContent = msg;
    document.body.appendChild(el);
    setTimeout(function () { el.style.opacity = '0'; el.style.transition = 'opacity .4s'; }, 3000);
    setTimeout(function () { el.remove(); }, 3500);
  }

  // ───────────────────────────────────────────────────────────────────────
  // EXPORTAÇÃO
  // ───────────────────────────────────────────────────────────────────────
  // Fallback: nomes hardcoded pra quando o banco não tiver a flag `nao_operacional`
  // preenchida (primeira execução após migração). Uma vez que a flag está no
  // banco, o helper abaixo passa a ler dele, permite renomear a categoria
  // sem quebrar o Resumo Financeiro.
  var CATEGORIAS_NAO_OPERACIONAIS = ['Sócios e distribuição de lucros'];

  // Cache leve, evita refetch a cada renderização de KPI
  var _cacheNaoOp = null;

  /** Retorna os nomes atuais das categorias marcadas como "não-operacional"
   *  no banco (via listarCatalogoDespesa). Se falhar ou nenhuma marcada,
   *  cai no fallback hardcoded pra não deixar Sócios contar como despesa. */
  async function getCategoriasNaoOperacionais() {
    if (_cacheNaoOp) return _cacheNaoOp.slice();
    try {
      var res = await ACOES.listarCatalogoDespesa();
      var doBanco = ((res && res.categorias) || [])
        .filter(function (c) { return c.naoOperacional === true; })
        .map(function (c) { return c.nome; });
      _cacheNaoOp = doBanco.length ? doBanco : CATEGORIAS_NAO_OPERACIONAIS.slice();
    } catch (e) {
      _cacheNaoOp = CATEGORIAS_NAO_OPERACIONAIS.slice();
    }
    return _cacheNaoOp.slice();
  }

  // ── Cache de configurações ─────────────────────────────────────────────
  // Uma leitura por sessão do painel; expansão de parcelas e outras telas
  // pedem via Op.getConfig(). setConfig invalida.
  var _configCache = null;
  var _configFetching = null;
  async function getConfig(force) {
    if (_configCache && !force) return _configCache;
    if (_configFetching) return _configFetching;
    _configFetching = (async function () {
      try {
        var r = await callApi('getConfig', {});
        _configCache = r || {};
        return _configCache;
      } catch (e) {
        _configCache = { dia_corte_cartao: '8' };
        return _configCache;
      } finally { _configFetching = null; }
    })();
    return _configFetching;
  }
  async function setConfig(chave, valor) {
    await callApi('setConfig', { chave: chave, valor: valor });
    _configCache = null;
    return await getConfig(true);
  }
  function getConfigSync() { return _configCache; }

  global.Op = Object.assign(global.Op || {}, {
    sb: sb,                          // client Supabase (pra usos avançados)
    getConfig: getConfig,
    setConfig: setConfig,
    getConfigSync: getConfigSync,
    CLIENTE_PADRAO_EMAIL: CLIENTE_PADRAO_EMAIL,
    DROPDOWNS_DEFAULT: DROPDOWNS_DEFAULT,
    CATEGORIAS_NAO_OPERACIONAIS: CATEGORIAS_NAO_OPERACIONAIS,
    getCategoriasNaoOperacionais: getCategoriasNaoOperacionais,
    callApi: callApi,
    // Auth / sessão
    login: login,
    loginPorSenha: loginPorSenha,
    hashSenha: _hashSenha,
    // Retorna o hash SHA-256 da senha bootstrap, usado pra validar que uma
    // operadora não cadastre com senha igual (senão o loginPorSenha loga como
    // ela e sequestra a porta dos fundos silenciosamente).
    hashSenhaBootstrap: function () { return _hashSenha(SENHA_BOOTSTRAP); },
    // Broadcast entre abas: onMutacaoExterna(cb) escuta mudanças feitas em
    // outra aba do painel, cb() é chamado com {acao, at}. Use pra recarregar.
    onMutacaoExterna: onMutacaoExterna,
    sair: sair,
    getSession: getSession,
    listarOperadoras: listarOperadoras,
    salvarOperadoras: salvarOperadoras,
    TELAS: TELAS,
    temAcesso: temAcesso,
    gateAcesso: gateAcesso,
    categoriasOcultasDaLogada: categoriasOcultasDaLogada,
    invalidarCacheOperadoras: function () { _operadorasCache = null; },
    getOperadorAtual: getOperadorAtual,
    setOperadorAtual: setOperadorAtual,
    logoutOperador: logoutOperador,
    // Catálogos / UI
    listarDropdown: listarDropdown,
    invalidarCacheDropdown: invalidarCacheDropdown,
    popularSelect: popularSelect,
    normalizar: normalizar,
    levenshtein: levenshtein,
    similaridade: similaridade,
    buscarFuzzy: buscarFuzzy,
    setupPacienteAutocomplete: setupPacienteAutocomplete,
    checarDuplicata: checarDuplicata,
    fmtMoeda: fmtMoeda,
    fmtData: fmtData,
    hoje: hoje,
    titleCase: titleCase,
    makeIcon: makeIcon,
    toast: toast,
  });
})(window);
