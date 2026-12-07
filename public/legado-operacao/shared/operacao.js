/* ═══════════════════════════════════════════════════════════════════════════
   OPERACAO.JS, Med Sales BR · cópia da Operação no SaaS (ADR 0012)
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
/* SaaS MedSales (ADR 0012): cópia do código de produção. Mudou só a camada de
   dados (callApi chama o servidor do SaaS), a sessão (login do SaaS) e as
   permissões (perfis do SaaS). O resto é o mesmo código do legado. */
(function (global) {
  'use strict';

  // ───────────────────────────────────────────────────────────────────────
  // SUPABASE, client único (o CDN do supabase-js expõe o global `supabase`)
  // ───────────────────────────────────────────────────────────────────────
  // Contexto da pessoa logada, montado pelo servidor do SaaS em cada página.
  var CTX = global.OP_CONTEXTO || {};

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
      'Na clínica',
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
  // Quem está logada é a pessoa do login do SaaS; não há mais senha por operadora.
  function getOperadorAtual() {
    return { hash: CTX.nome ? 'saas' : null, nome: CTX.nome || null };
  }
  function setOperadorAtual() { /* a sessão é do SaaS */ }
  function logoutOperador() { /* a sessão é do SaaS */ }

  async function getSession() {
    return CTX.nome ? { saas: true } : null;
  }

  async function login() {
    throw new Error('Entre pelo login do sistema');
  }

  async function _hashSenha(texto) {
    var enc = new TextEncoder().encode(String(texto));
    var buf = await crypto.subtle.digest('SHA-256', enc);
    var arr = Array.from(new Uint8Array(buf));
    return arr.map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
  }

  async function loginPorSenha() {
    throw new Error('Entre pelo login do sistema');
  }

  // Sair = sair do SaaS (POST com o token do formulário).
  async function sair() {
    _operadorasCache = null;
    _cacheNaoOp = null;
    var form = document.createElement('form');
    form.method = 'POST';
    form.action = CTX.sairUrl || '/logout';
    var token = document.createElement('input');
    token.type = 'hidden';
    token.name = '_token';
    token.value = CTX.csrf || '';
    form.appendChild(token);
    document.body.appendChild(form);
    form.submit();
    await new Promise(function () {});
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

  /** Acesso à tela: perfis do SaaS (o servidor manda os ids liberados). */
  async function temAcesso(telaId) {
    return Array.isArray(CTX.telas) && CTX.telas.indexOf(telaId) >= 0;
  }

  /** Categorias de despesa escondidas no Histórico de Saídas para quem não pode vê-las. */
  async function categoriasOcultasDaLogada() {
    return Array.isArray(CTX.categoriasOcultas) ? CTX.categoriasOcultas.slice() : ['Sócios e distribuição de lucros'];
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

  var _operadorasCache = null;

  /** As operadoras agora são a Equipe do SaaS (só leitura aqui). */
  async function listarOperadoras() {
    if (_operadorasCache) return _operadorasCache;
    _operadorasCache = Array.isArray(CTX.equipe) ? CTX.equipe.slice() : [];
    return _operadorasCache;
  }

  async function salvarOperadoras() {
    throw new Error('Gerencie as pessoas em Equipe, no menu do sistema.');
  }

  // ───────────────────────────────────────────────────────────────────────
  // callApi, mesma porta de entrada de sempre. Agora chama o servidor do SaaS,
  // que autentica pela sessão e separa os dados por cliente.
  // ───────────────────────────────────────────────────────────────────────
  // Broadcast entre abas, quando uma aba faz uma mutação, outras abas abertas
  // recarregam automaticamente ao voltar ao foco. Alinha estado sem F5 manual.
  var _bc = null;
  try { _bc = ('BroadcastChannel' in window) ? new BroadcastChannel('op-mutacoes') : null; }
  catch (e) { _bc = null; }
  function _emitirMutacao(acao) {
    if (!_bc) return;
    try { _bc.postMessage({ acao: acao, at: Date.now() }); } catch (e) { /* silencioso */ }
  }
  // Lista de ações que MUDAM dados, só essas disparam broadcast.
  var _acoesMutantes = /^(cadastrar|atualizar|remover|salvar|despesa|recebimento|novaConsulta|orcamento|vendaProduto|fechar|mover|forcar|gerarPendentes)/;

  async function callApi(acao, dados) {
    var r = await fetch(CTX.apiUrl || 'api', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CTX.csrf || '', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ acao: acao, dados: dados || {} }),
    });
    var corpo = null;
    try { corpo = await r.json(); } catch (e) { corpo = null; }
    if (r.status === 401 || r.status === 419) { location.reload(); throw new Error('Sessão encerrada, entre de novo'); }
    if (!r.ok) throw new Error((corpo && corpo.erro) || 'Não foi possível concluir. Tente de novo.');
    if (_acoesMutantes.test(acao)) _emitirMutacao(acao);
    return corpo;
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
    return (p[0] && p[1] && p[2]) ? p[2] + '/' + p[1] + '/' + p[0] : '—';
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
      var res = await callApi('listarCatalogoDespesa', {});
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
    getConfig: getConfig,
    setConfig: setConfig,
    getConfigSync: getConfigSync,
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
    hashSenhaBootstrap: function () { return Promise.resolve(''); },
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
