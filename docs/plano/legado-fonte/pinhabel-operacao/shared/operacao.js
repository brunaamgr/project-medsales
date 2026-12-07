/* ═══════════════════════════════════════════════════════════════════════════
   OPERACAO.JS — Med Sales BR · Dr. Rodrigo Pinhabel
   ───────────────────────────────────────────────────────────────────────────
   Biblioteca compartilhada do painel de operação. Carregada por TODOS os
   forms. Centraliza: cliente HTTP do Apps Script, autocomplete de pacientes
   com fuzzy matching, sessão do operador, formatação, helpers DOM.
═══════════════════════════════════════════════════════════════════════════ */
(function (global) {
  'use strict';

  // ───────────────────────────────────────────────────────────────────────
  // CONFIG — preencher com URL real do Apps Script após deploy
  // ───────────────────────────────────────────────────────────────────────
  var CONFIG = {
    // CUTOVER 2026-06-25: backend migrado de Google Sheets/Apps Script → Supabase.
    // A ponte (painel-operacao-deploy) fala o MESMO contrato. ROLLBACK: trocar
    // SCRIPT_URL de volta pela URL antiga do Apps Script comentada abaixo + deploy.
    // SCRIPT_URL antiga (Apps Script/Sheets): '<removido>'
    SCRIPT_URL: '<removido>',
    SCRIPT_KEY: '<removido>',
    USE_MOCK: false,  // true = simula offline quando API falha · false = mostra erro real
  };

  // ───────────────────────────────────────────────────────────────────────
  // DROPDOWNS CENTRAIS — defaults hardcoded, mas API tem precedência
  // (gestor edita pela engrenagem; lê da planilha Cadastros → abas correspondentes)
  // ───────────────────────────────────────────────────────────────────────
  var DROPDOWNS_DEFAULT = {
    medicos: ['Dr. Rodrigo Pinhabel', 'Dra. Livia'],
    hospitais: ['Benê', 'São Domingos', 'Padre Albino', 'Unimed Catanduva', 'Hospital de Base'],
    locais: ['Rio Preto', 'Catanduva', 'Bonifácio'],
    consultoras: ['Luana', 'Patricia', 'Rodrigo'],
    tipos_atendimento: ['Particular', 'Plano'],
    formas_pagamento: ['Pix Maquineta', 'Pix PJ', 'Crédito', 'Débito', 'Dinheiro', 'Transferência', 'Boleto'],
  };

  // Cache de catálogos pra evitar chamadas repetidas
  var _catalogoCache = {};

  // Cache persistente de catálogos (médicos, hospitais, etc.) em localStorage.
  // Motivo: sem isso, cada nova tela paga ~5s POR DROPDOWN no Apps Script.
  // Stale-while-revalidate: se o cache tem <5min, devolve na hora; se está
  // velho, devolve mesmo assim e dispara refresh em segundo plano.
  // 5 min = alterações de catálogo (procedimentos etc.) aparecem rápido ao reabrir.
  var CAT_TTL_MS = 5 * 60 * 1000;    // 5 min
  var CAT_KEY = 'pinhabel_cat_';     // prefixo no localStorage

  async function _refrescarCatalogo(tipo) {
    try {
      var res = await callApi('listarCatalogo', { tipo: tipo });
      if (res && res.itens && res.itens.length > 0) {
        _catalogoCache[tipo] = res.itens;
        try {
          var entry = { itens: res.itens, ts: Date.now() };
          // 'produtos' traz tb mapa de valores (col B da planilha) — persistimos
          // junto pra venda-produto preencher o R$ automaticamente.
          if (res.valores) entry.valores = res.valores;
          localStorage.setItem(CAT_KEY + tipo, JSON.stringify(entry));
        } catch (e) {}
        return res.itens;
      }
    } catch (e) {}
    // Fallback: persiste TAMBÉM no localStorage (com flag fb:true) pra a próxima
    // visita ser instantânea sem pagar o erro do Apps Script (~5s) quando a aba
    // do catálogo não existe na planilha. Se a aba for criada depois, a
    // revalidação em background (após TTL) substitui pelo real.
    var fb = DROPDOWNS_DEFAULT[tipo] || [];
    _catalogoCache[tipo] = fb;
    if (fb.length > 0) {
      try { localStorage.setItem(CAT_KEY + tipo, JSON.stringify({ itens: fb, ts: Date.now(), fb: true })); } catch (e) {}
    }
    return fb;
  }

  async function listarDropdown(tipo) {
    // 1. Cache em memória da aba — instantâneo
    if (_catalogoCache[tipo]) return _catalogoCache[tipo];
    // 2. localStorage — stale-while-revalidate
    try {
      var raw = localStorage.getItem(CAT_KEY + tipo);
      if (raw) {
        var obj = JSON.parse(raw);
        if (obj && Array.isArray(obj.itens) && obj.itens.length > 0) {
          _catalogoCache[tipo] = obj.itens;
          var idade = Date.now() - (obj.ts || 0);
          if (idade >= CAT_TTL_MS) {
            // Velho → devolve agora, atualiza em background (fire-and-forget)
            _refrescarCatalogo(tipo).catch(function () {});
          }
          return obj.itens;
        }
      }
    } catch (e) {}
    // 3. Cold: fetch real
    return await _refrescarCatalogo(tipo);
  }

  // Versão "com valor" — usada pelo Venda de Produto pra auto-preencher o R$
  // ao escolher o produto. Reusa o MESMO localStorage do listarDropdown.
  async function listarProdutosComValor() {
    // localStorage primeiro (sincrono, instantâneo)
    try {
      var raw = localStorage.getItem(CAT_KEY + 'produtos');
      if (raw) {
        var obj = JSON.parse(raw);
        if (obj && Array.isArray(obj.itens) && obj.valores) {
          var idade = Date.now() - (obj.ts || 0);
          if (idade >= CAT_TTL_MS) _refrescarCatalogo('produtos').catch(function () {});
          return { nomes: obj.itens, valores: obj.valores };
        }
      }
    } catch (e) {}
    // Cold: força refresh (já persiste itens + valores)
    await _refrescarCatalogo('produtos');
    try {
      var raw2 = localStorage.getItem(CAT_KEY + 'produtos');
      if (raw2) {
        var obj2 = JSON.parse(raw2);
        return { nomes: obj2.itens || [], valores: obj2.valores || {} };
      }
    } catch (e) {}
    return { nomes: _catalogoCache.produtos || [], valores: {} };
  }

  function invalidarCacheDropdown(tipo) {
    if (tipo) {
      delete _catalogoCache[tipo];
      try { localStorage.removeItem(CAT_KEY + tipo); } catch (e) {}
    } else {
      _catalogoCache = {};
      // Limpa todos os pinhabel_cat_* do localStorage
      try {
        for (var i = localStorage.length - 1; i >= 0; i--) {
          var k = localStorage.key(i);
          if (k && k.indexOf(CAT_KEY) === 0) localStorage.removeItem(k);
        }
      } catch (e) {}
    }
  }

  // Helper: popula um <select> com opções, opcionalmente pré-seleciona valor
  async function popularSelect(selectEl, tipo, opts) {
    opts = opts || {};
    var itens = await listarDropdown(tipo);
    // Limpa opções antigas (exceto placeholder se opts.preservarPlaceholder)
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
  // SESSÃO DO OPERADOR — quem está logado AGORA
  // ───────────────────────────────────────────────────────────────────────
  var STORAGE_KEY_HASH    = 'pinhabel_op_hash';
  var STORAGE_KEY_NOME    = 'pinhabel_op_nome';
  var STORAGE_KEY_CONS    = 'pinhabel_op_consultora';
  var STORAGE_KEY_ADMIN   = 'pinhabel_op_admin';
  var STORAGE_KEY_URLGES  = 'pinhabel_op_url_gestao';
  var STORAGE_KEY_PERMS   = 'pinhabel_op_permissoes';
  var STORAGE_KEY_EXP     = 'pinhabel_op_exp';

  // Chaves dos cards (mantido em sincronia com CHAVES_PERMISSOES no index).
  var CHAVES_PRINCIPAIS_PERMISSOES = [
    'agendamento', 'cirurgica', 'agenda-cirurgica', 'venda-produto', 'venda-protocolo',
    'injetaveis', 'entradas', 'saidas', 'pagamentos', 'guia', 'comercial',
    'poperotinas', 'scripts', 'painel-cirurgico', 'configuracoes',
  ];
  // Sub-permissões (reloginho) que ficam embaixo de um card.
  var CHAVES_SUB_PERMISSOES = ['estoque-injetaveis', 'historico-entradas', 'historico-saidas'];
  // Todas as chaves (cards + sub).
  var TODAS_CHAVES_PERMISSOES = CHAVES_PRINCIPAIS_PERMISSOES.concat(CHAVES_SUB_PERMISSOES);

  // Regra ÚNICA pra decidir se uma operadora é admin.
  // Com `permissoes` explicitas: admin iff TODOS os cards estão marcados.
  // Sem `permissoes` (linha legada): fallback = flag `admin` ou consultora vazia.
  // Nunca deixa "consultora vazia" escalar pra admin quando há permissoes limitadas.
  function _temPermissoesExplicitas(op) {
    if (!op) return false;
    if (Array.isArray(op.permissoes) && op.permissoes.length > 0) return true;
    if (typeof op.permissoes === 'string' && op.permissoes.trim().length > 0) return true;
    return false;
  }
  function _listaPermissoes(op) {
    if (!op) return [];
    if (Array.isArray(op.permissoes)) return op.permissoes.slice();
    if (typeof op.permissoes === 'string' && op.permissoes.trim()) {
      return op.permissoes.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    }
    return [];
  }
  function ehAdminSeguro(op) {
    if (!op) return false;
    if (_temPermissoesExplicitas(op)) {
      var lista = _listaPermissoes(op);
      return CHAVES_PRINCIPAIS_PERMISSOES.every(function (k) { return lista.indexOf(k) !== -1; });
    }
    // Legado: SÓ aplicado quando a linha da planilha ainda não tem a coluna
    // `permissoes` preenchida. Com a coluna presente, essa regra NUNCA entra.
    return op.admin === true || !op.consultora || String(op.consultora).trim() === '';
  }
  // Diz se a operadora tem UMA chave específica (card ou reloginho).
  // Com permissoes explícitas: olha a lista. Sem (linha legada): segue a
  // regra antiga de admin, então reloginho só aparece pra gestão legada.
  function temPermissao(op, chave) {
    if (!op) return false;
    if (_temPermissoesExplicitas(op)) {
      return _listaPermissoes(op).indexOf(chave) !== -1;
    }
    return ehAdminSeguro(op);
  }
  var SESSION_TTL_MS      = 15 * 24 * 60 * 60 * 1000; // 15 dias

  function _sessionExpirou() {
    var exp = parseInt(localStorage.getItem(STORAGE_KEY_EXP) || '0', 10);
    return !exp || Date.now() > exp;
  }

  function getOperadorAtual() {
    if (_sessionExpirou()) {
      // Expirou: limpa e retorna vazio
      localStorage.removeItem(STORAGE_KEY_HASH);
      localStorage.removeItem(STORAGE_KEY_NOME);
      localStorage.removeItem(STORAGE_KEY_CONS);
      localStorage.removeItem(STORAGE_KEY_ADMIN);
      localStorage.removeItem(STORAGE_KEY_URLGES);
      localStorage.removeItem(STORAGE_KEY_PERMS);
      localStorage.removeItem(STORAGE_KEY_EXP);
      return { hash: null, nome: null, consultora: '', admin: false, urlGestao: '' };
    }
    return {
      hash: localStorage.getItem(STORAGE_KEY_HASH),
      nome: localStorage.getItem(STORAGE_KEY_NOME),
      consultora: localStorage.getItem(STORAGE_KEY_CONS) || '',
      admin: localStorage.getItem(STORAGE_KEY_ADMIN) === '1',
      urlGestao: localStorage.getItem(STORAGE_KEY_URLGES) || '',
      // null = linha legada (sem coluna permissoes). String não vazia = oficial.
      permissoes: (function () {
        var raw = localStorage.getItem(STORAGE_KEY_PERMS);
        return (raw == null || raw === '') ? null : raw;
      })(),
    };
  }
  function setOperadorAtual(hash, nome, consultora, admin, urlGestao, permissoes) {
    localStorage.setItem(STORAGE_KEY_HASH, hash);
    localStorage.setItem(STORAGE_KEY_NOME, nome);
    localStorage.setItem(STORAGE_KEY_EXP, String(Date.now() + SESSION_TTL_MS));
    if (consultora) localStorage.setItem(STORAGE_KEY_CONS, consultora);
    else localStorage.removeItem(STORAGE_KEY_CONS);
    if (admin === true) localStorage.setItem(STORAGE_KEY_ADMIN, '1');
    else localStorage.removeItem(STORAGE_KEY_ADMIN);
    if (urlGestao) localStorage.setItem(STORAGE_KEY_URLGES, urlGestao);
    else localStorage.removeItem(STORAGE_KEY_URLGES);
    // Só persiste quando o backend trouxe uma string não vazia (linha oficial).
    // Null ou vazio = linha legada, não sobrescreve pra não forjar "explícita".
    var permsTexto = null;
    if (Array.isArray(permissoes)) permsTexto = permissoes.join(',');
    else if (typeof permissoes === 'string') permsTexto = permissoes.trim();
    if (permsTexto) localStorage.setItem(STORAGE_KEY_PERMS, permsTexto);
    else localStorage.removeItem(STORAGE_KEY_PERMS);
  }
  function logoutOperador() {
    localStorage.removeItem(STORAGE_KEY_HASH);
    localStorage.removeItem(STORAGE_KEY_NOME);
    localStorage.removeItem(STORAGE_KEY_CONS);
    localStorage.removeItem(STORAGE_KEY_ADMIN);
    localStorage.removeItem(STORAGE_KEY_URLGES);
    localStorage.removeItem(STORAGE_KEY_PERMS);
    localStorage.removeItem(STORAGE_KEY_EXP);
    // Limpa também o sessionStorage antigo (migração)
    sessionStorage.removeItem(STORAGE_KEY_HASH);
    sessionStorage.removeItem(STORAGE_KEY_NOME);
    sessionStorage.removeItem(STORAGE_KEY_CONS);
  }

  // ───────────────────────────────────────────────────────────────────────
  // HASH SHA-256 (mesma função do painel de controle)
  // ───────────────────────────────────────────────────────────────────────
  async function sha256(text) {
    var enc = new TextEncoder().encode(text);
    var buf = await crypto.subtle.digest('SHA-256', enc);
    return Array.from(new Uint8Array(buf)).map(function (b) {
      return b.toString(16).padStart(2, '0');
    }).join('');
  }

  // ───────────────────────────────────────────────────────────────────────
  // CLIENTE DO APPS SCRIPT — fetch wrapper com token e fallback mock
  // ───────────────────────────────────────────────────────────────────────
  async function callApi(acao, dados) {
    var op = getOperadorAtual();
    var payload = {
      acao: acao,
      dados: dados || {},
      operador: op.nome || 'anônimo',
      token: CONFIG.SCRIPT_KEY,
    };

    // Tenta API real
    if (CONFIG.SCRIPT_URL.indexOf('COLE_AQUI') < 0) {
      try {
        // text/plain evita CORS preflight do Apps Script (peculiaridade da plataforma).
        // O body continua sendo JSON — o backend faz JSON.parse em e.postData.contents.
        var r = await fetch(CONFIG.SCRIPT_URL, {
          method: 'POST',
          headers: { 'Content-Type': 'text/plain;charset=utf-8' },
          body: JSON.stringify(payload),
          redirect: 'follow',
        });
        if (r.ok) {
          var data = await r.json();
          // Aviso de duplicata por TELEFONE (só no cadastro): backend sinaliza
          // sem campo `erro` pra não cair no throw abaixo. Pergunta à operadora.
          if (acao === 'cadastrarPaciente' && data && data.duplicata_telefone
              && !(dados && dados.confirmar_telefone)) {
            var nomeExist = data.paciente_existente || 'outro paciente';
            var msg = 'Já existe um paciente com esse telefone: ' + nomeExist
              + '.\n\nPode ser a MESMA pessoa cadastrada com nome diferente (ex.: trocaram um sobrenome). Cadastrar mesmo assim?';
            if (await confirmar({ titulo: 'Telefone já cadastrado', mensagem: msg, textoConfirmar: 'É outra pessoa, cadastrar', textoCancelar: 'É a mesma, cancelar' })) {
              var dadosForce = Object.assign({}, dados || {}, { confirmar_telefone: true });
              return await callApi('cadastrarPaciente', dadosForce);
            }
            throw new Error('Cadastro cancelado — esse telefone já é de ' + nomeExist);
          }
          if (data && data.erro) throw new Error(data.erro);
          // Cadastrou paciente => zera o cache pra próxima busca já incluí-lo
          if (acao === 'cadastrarPaciente' && data && data.ok) {
            invalidarCachePacientes();
          }
          return data;
        }
        // Resposta de erro (ex.: 502 com {erro:"campos obrigatórios faltando: valor"}).
        // Lê a mensagem REAL do corpo p/ a operadora saber o que faltou,
        // em vez de mostrar só "HTTP 502".
        var msgErro = 'HTTP ' + r.status;
        try { var errData = await r.json(); if (errData && errData.erro) msgErro = errData.erro; } catch (e) { /* corpo não-JSON */ }
        throw new Error(msgErro);
      } catch (e) {
        console.warn('[operacao] API falhou:', e.message);
        if (!CONFIG.USE_MOCK) throw e;  // sem mock = mostra erro real
      }
    }

    // Fallback: mock local (pra testar UI antes do deploy)
    if (CONFIG.USE_MOCK && global.__MOCK_HANDLERS__ && global.__MOCK_HANDLERS__[acao]) {
      return await global.__MOCK_HANDLERS__[acao](dados);
    }

    throw new Error('Apps Script não configurado e sem mock para "' + acao + '"');
  }

  // ───────────────────────────────────────────────────────────────────────
  // FUZZY MATCHING — Levenshtein distance + score 0-1
  // ───────────────────────────────────────────────────────────────────────
  function normalizar(s) {
    return String(s || '')
      .toLowerCase()
      .normalize('NFD').replace(/[̀-ͯ]/g, '')  // remove acentos
      .replace(/[^a-z0-9\s]/g, '')                       // só letras/num/espaço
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

  // Busca em lista de pacientes: combina "starts with", "contains" e similaridade
  function buscarFuzzy(query, lista, opts) {
    opts = opts || {};
    var key = opts.key || 'nome';
    var threshold = opts.threshold || 0.55;
    var limit = opts.limit || 8;

    var q = normalizar(query);
    if (!q) return [];

    // 1ª passada: matches rápidos (exato / começa / contém) — sem Levenshtein.
    // Com 9k+ nomes na base, Levenshtein em todos custa ~1s; aqui evitamos
    // quando os matches "literais" já são suficientes.
    var rapidos = [];
    for (var i = 0; i < lista.length; i++) {
      var item = lista[i];
      var nome = typeof item === 'string' ? item : item[key];
      var nn = normalizar(nome);
      var score = 0;
      if (nn === q) score = 1.0;
      else if (nn.indexOf(q) === 0) score = 0.95;
      else if (nn.indexOf(q) >= 0) score = 0.85;
      if (score > 0) rapidos.push({ item: item, nome: nome, nn: nn, score: score });
    }

    // Se já temos matches literais suficientes, retorna sem rodar fuzzy caro.
    if (rapidos.length >= limit) {
      rapidos.sort(function (a, b) { return b.score - a.score; });
      return rapidos.slice(0, limit);
    }

    // 2ª passada: Levenshtein só pra completar (skipping os já avaliados).
    var fuzzy = [];
    for (var j = 0; j < lista.length; j++) {
      var it2 = lista[j];
      var nm2 = typeof it2 === 'string' ? it2 : it2[key];
      var nn2 = normalizar(nm2);
      if (nn2 === q || nn2.indexOf(q) >= 0) continue; // já contado em "rapidos"
      var s = similaridade(q, nn2);
      if (s >= threshold) fuzzy.push({ item: it2, nome: nm2, score: s });
    }

    var todos = rapidos.concat(fuzzy);
    todos.sort(function (a, b) { return b.score - a.score; });
    return todos.slice(0, limit);
  }

  // ───────────────────────────────────────────────────────────────────────
  // AUTOCOMPLETE DE PACIENTE — componente plug-and-play
  // ───────────────────────────────────────────────────────────────────────
  // Uso: setupPacienteAutocomplete({ input, hidden, onPick, onNotFound })
  //   input    : <input> visível onde o operador digita
  //   hidden   : <input type="hidden"> que recebe o ID/nome selecionado
  //   onPick   : callback(paciente) chamado ao selecionar
  //   onNotFound: callback(query) chamado ao clicar em "cadastrar novo"
  // ───────────────────────────────────────────────────────────────────────
  function setupPacienteAutocomplete(args) {
    var input = args.input;
    var hidden = args.hidden;
    var onPick = args.onPick || function () {};
    var onNotFound = args.onNotFound || null;

    // Pré-carrega a lista em segundo plano assim que o form abre. Quando o
    // usuário começa a digitar (debounce 180ms), a lista já está pronta.
    listarPacientesCacheado().then(function (lista) {
      // Atualiza spans .qtd-pacientes com o total real (substitui o "511" fixo).
      var n = (lista || []).length;
      var nodes = document.querySelectorAll('.qtd-pacientes');
      for (var i = 0; i < nodes.length; i++) {
        nodes[i].textContent = n.toLocaleString('pt-BR');
      }
    }).catch(function () {});

    // Cria container do dropdown
    var wrap = document.createElement('div');
    wrap.style.position = 'relative';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    var box = document.createElement('div');
    box.className = 'ac-box';
    box.style.cssText = 'position:absolute;top:100%;left:0;right:0;background:#181818;border:1px solid rgba(37,99,235,.2);border-radius:8px;margin-top:4px;max-height:280px;overflow-y:auto;z-index:50;display:none;box-shadow:0 8px 24px rgba(0,0,0,.5)';
    wrap.appendChild(box);

    var cachePacientes = [];
    var lastQuery = '';

    async function ensureCache() {
      // Usa o cache compartilhado — mesmo fetch que o checarDuplicata reaproveita
      try {
        cachePacientes = await listarPacientesCacheado();
      } catch (e) {
        console.error('Falha ao carregar pacientes:', e);
        cachePacientes = [];
      }
      return cachePacientes;
    }

    function clearHidden() { if (hidden) hidden.value = ''; }

    function renderResultados(matches, query) {
      while (box.firstChild) box.removeChild(box.firstChild);
      // Helper: cria o botão "+ Cadastrar X" — usado em AMBAS as ramificações
      // (sem match e com matches) pra a opção de cadastrar nunca sumir.
      function mkCadastrarBtn() {
        if (!onNotFound) return null;
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.style.cssText = 'display:block;width:100%;padding:12px 16px;background:rgba(37,99,235,.08);border:0;border-top:1px solid rgba(37,99,235,.15);color:#ffffff;font-family:inherit;font-size:13px;font-weight:600;text-align:left;cursor:pointer;letter-spacing:.04em';
        btn.textContent = '+ Cadastrar "' + query + '" como novo paciente';
        btn.addEventListener('mousedown', function (e) {
          e.preventDefault();
          // UX 1-clique: abre direto o modal padrão de cadastro
          // (ids iguais em todos os forms: modalCadastro/novoPacienteNome).
          var modal = document.getElementById('modalCadastro');
          var nomeInput = document.getElementById('novoPacienteNome');
          if (modal && nomeInput) {
            nomeInput.value = query;
            modal.classList.add('show');
          }
          box.style.display = 'none';
          onNotFound(query);
        });
        return btn;
      }
      if (matches.length === 0) {
        var empty = document.createElement('div');
        empty.style.cssText = 'padding:14px 16px;color:#78756e;font-size:13px;font-style:italic';
        empty.textContent = 'Nenhum paciente encontrado para "' + query + '"';
        box.appendChild(empty);
        var bSem = mkCadastrarBtn();
        if (bSem) {
          box.appendChild(bSem);
          // Descoberta: revela o botão fixo "Cadastrar novo paciente" do form
          // só quando NÃO há match (com matches, o link no dropdown basta).
          onNotFound(query);
        }
        box.style.display = 'block';
        return;
      }
      // Há resultados: esconde o botão fixo de cadastro (id igual em todos os
      // forms) pra ele não ficar junto da lista. Simétrico ao onNotFound acima.
      var _btnNovo = document.getElementById('btnNovoPaciente');
      if (_btnNovo) _btnNovo.classList.remove('show');
      matches.forEach(function (m) {
        var item = document.createElement('div');
        var pct = Math.round(m.score * 100);
        var warn = m.score >= 0.55 && m.score < 0.85;
        item.style.cssText = 'padding:10px 16px;cursor:pointer;border-bottom:1px solid rgba(37,99,235,.06);display:flex;align-items:center;justify-content:space-between;gap:10px;color:#f5f4f0;font-size:14px';
        var nameSpan = document.createElement('span');
        nameSpan.textContent = m.nome;
        var pctSpan = document.createElement('span');
        pctSpan.style.cssText = 'font-size:11px;font-weight:600;color:' + (warn ? '#f39c12' : '#78756e');
        pctSpan.textContent = warn ? '~' + pct + '% similar' : pct + '%';
        item.appendChild(nameSpan);
        item.appendChild(pctSpan);
        item.addEventListener('mouseover', function () { item.style.background = 'rgba(37,99,235,.08)'; });
        item.addEventListener('mouseout', function () { item.style.background = ''; });
        item.addEventListener('mousedown', function (e) {
          e.preventDefault();
          input.value = m.nome;
          if (hidden) hidden.value = m.nome;
          box.style.display = 'none';
          onPick(m.item);
        });
        box.appendChild(item);
      });
      // Sempre oferece "+ Cadastrar X" mesmo quando há matches (pode ser
      // pessoa diferente com nome parecido — usuária decide).
      var bCom = mkCadastrarBtn();
      if (bCom) box.appendChild(bCom);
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

    // expor método pra invalidar cache (após cadastrar paciente novo)
    return {
      refresh: function () { invalidarCachePacientes(); cachePacientes = []; },
      getCache: function () { return cachePacientes; },
    };
  }

  // ───────────────────────────────────────────────────────────────────────
  // LISTA DE CONSULTORAS — derivada do cadastro de operadores (sem .gs novo)
  // ───────────────────────────────────────────────────────────────────────
  // Usada quando um operador SEM consultora precisa escolher a responsável
  // (ex.: fechar cirurgia / nova consulta). Pega os valores distintos da
  // coluna Consultora dos operadores; cai no DROPDOWNS_DEFAULT se falhar.
  var _consultorasCache = null;
  async function listarConsultoras() {
    if (_consultorasCache) return _consultorasCache;
    var lista = [];
    try {
      var res = await callApi('listarOperadores', {});
      var ops = (res && res.operadores) || [];
      var vistos = {};
      ops.forEach(function (o) {
        var c = o && o.consultora ? String(o.consultora).trim() : '';
        if (c && !vistos[c.toLowerCase()]) { vistos[c.toLowerCase()] = 1; lista.push(c); }
      });
    } catch (e) { lista = []; }
    if (!lista.length) lista = (DROPDOWNS_DEFAULT.consultoras || []).slice();
    lista.sort(function (a, b) { return a.localeCompare(b); });
    _consultorasCache = lista;
    return lista;
  }

  // ───────────────────────────────────────────────────────────────────────
  // CHECAGEM DE DUPLICATA — antes de cadastrar paciente novo
  // ───────────────────────────────────────────────────────────────────────
  // ───────────────────────────────────────────────────────────────────────
  // CACHE COMPARTILHADO DA LISTA DE PACIENTES
  // ───────────────────────────────────────────────────────────────────────
  // Motivo: cada listarPacientes no Apps Script custa ~5s. checarDuplicata e o
  // autocomplete chamavam isso repetidamente (a cada tecla digitada + de novo
  // no submit), somando 15-30s por cadastro. Aqui: TTL de 3 min + dedupe de
  // chamadas concorrentes + invalidação ao cadastrar => ~5s (um único fetch
  // reaproveitado). Duplicata de nome IDÊNTICO continua barrada no servidor.
  // TTL maior agora porque persistimos em localStorage com stale-while-revalidate.
  // Cache na memória da aba (instantâneo) + localStorage (vale entre navegações)
  // + dedupe de chamadas concorrentes + invalidação ao cadastrar.
  var PACIENTES_TTL_MS   = 30 * 60 * 1000; // 30 min
  var PAC_LS_KEY         = 'pinhabel_pacientes_v1';
  var _pacientesCache    = null;          // array de nomes (string)
  var _pacientesCacheTs  = 0;             // timestamp do último fetch ok
  var _pacientesInFlight = null;          // Promise em andamento (dedupe)

  function _carregarPacientesDoLocalStorage() {
    try {
      var raw = localStorage.getItem(PAC_LS_KEY);
      if (!raw) return null;
      var obj = JSON.parse(raw);
      if (obj && Array.isArray(obj.pacientes)) {
        return { pacientes: obj.pacientes, ts: obj.ts || 0 };
      }
    } catch (e) {}
    return null;
  }

  function _salvarPacientesNoLocalStorage(lista) {
    try { localStorage.setItem(PAC_LS_KEY, JSON.stringify({ pacientes: lista, ts: Date.now() })); } catch (e) {}
  }

  async function _refrescarPacientes() {
    if (_pacientesInFlight) return _pacientesInFlight;
    _pacientesInFlight = (async function () {
      try {
        var res = await callApi('listarPacientes', {});
        _pacientesCache = (res && res.pacientes) ? res.pacientes : [];
        _pacientesCacheTs = Date.now();
        if (_pacientesCache.length > 0) _salvarPacientesNoLocalStorage(_pacientesCache);
        return _pacientesCache;
      } finally {
        _pacientesInFlight = null;
      }
    })();
    return _pacientesInFlight;
  }

  async function listarPacientesCacheado(forcar) {
    if (forcar) return await _refrescarPacientes();
    // 1) memória — instantâneo
    if (_pacientesCache && (Date.now() - _pacientesCacheTs) < PACIENTES_TTL_MS) {
      return _pacientesCache;
    }
    // 2) localStorage — stale-while-revalidate
    var fromLs = _carregarPacientesDoLocalStorage();
    if (fromLs && fromLs.pacientes.length > 0) {
      _pacientesCache = fromLs.pacientes;
      _pacientesCacheTs = fromLs.ts;
      var idade = Date.now() - fromLs.ts;
      if (idade >= PACIENTES_TTL_MS) {
        _refrescarPacientes().catch(function () {}); // background
      }
      return fromLs.pacientes;
    }
    // 3) cold — fetch real
    return await _refrescarPacientes();
  }

  function invalidarCachePacientes() {
    _pacientesCache = null;
    _pacientesCacheTs = 0;
    try { localStorage.removeItem(PAC_LS_KEY); } catch (e) {}
  }

  async function checarDuplicata(nome) {
    try {
      var lista = await listarPacientesCacheado();
      var similares = buscarFuzzy(nome, lista, { threshold: 0.75, limit: 3 });
      // Filtra match exato — esse não é "possível duplicata", é exato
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
    if (!iso) return '—';
    var p = String(iso).substring(0, 10).split('-');
    return (p[0] && p[1] && p[2]) ? p[2] + '/' + p[1] + '/' + p[0] : '—';
  }
  function hoje() {
    var d = new Date();
    return d.toISOString().substring(0, 10);
  }

  // ───────────────────────────────────────────────────────────────────────
  // TOAST de feedback
  // ───────────────────────────────────────────────────────────────────────
  function toast(msg, tipo) {
    var existing = document.getElementById('op-toast');
    if (existing) existing.remove();
    var el = document.createElement('div');
    el.id = 'op-toast';
    var cor = tipo === 'erro' ? '#e74c3c' : tipo === 'aviso' ? '#f39c12' : '#2ecc71';
    el.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:#181818;border:1px solid ' + cor + ';color:' + cor + ';padding:14px 22px;border-radius:10px;font-weight:600;font-size:14px;z-index:9999;box-shadow:0 6px 20px rgba(0,0,0,.5);max-width:90vw';
    el.textContent = msg;
    document.body.appendChild(el);
    setTimeout(function () { el.style.opacity = '0'; el.style.transition = 'opacity .4s'; }, 3000);
    setTimeout(function () { el.remove(); }, 3500);
  }

  // ───────────────────────────────────────────────────────────────────────
  // WIDGET DE PAGAMENTO — forma única OU 2 formas, com parcelas quando Crédito.
  // O HTML fica no próprio form (elementos com data-pg=...); aqui só conectamos
  // a lógica (sem innerHTML, por segurança). opts.getTotal() = valor esperado.
  // Retorna { getPagamentos(), reset() }. getPagamentos() → [{forma,valor,parcelas}] ou null.
  // ───────────────────────────────────────────────────────────────────────
  function setupPagamentoSplit(containerEl, opts) {
    opts = opts || {};
    var getTotal = opts.getTotal || function () { return 0; };
    function ehCredito(f) { return /cr[eé]dito|cart[aã]o/i.test(f || ''); }
    function q(s) { return containerEl.querySelector('[data-pg="' + s + '"]'); }
    var modo = 'unico';

    function syncParcVis() {
      if (q('parcUWrap')) q('parcUWrap').style.display = ehCredito(q('formaU').value) ? '' : 'none';
      if (q('parc1Wrap')) q('parc1Wrap').style.display = ehCredito(q('forma1').value) ? '' : 'none';
      if (q('parc2Wrap')) q('parc2Wrap').style.display = ehCredito(q('forma2').value) ? '' : 'none';
    }
    function syncSoma() {
      var total = Number(getTotal()) || 0;
      var soma = (Number(q('valor1').value) || 0) + (Number(q('valor2').value) || 0);
      var h = q('somaHint');
      if (!h) return;
      h.textContent = 'Soma: R$ ' + soma.toFixed(2) + '  /  Total: R$ ' + total.toFixed(2);
      h.style.color = (Math.abs(soma - total) < 0.01) ? '#2ecc71' : '#e74c3c';
    }
    q('formaU').addEventListener('change', syncParcVis);
    q('forma1').addEventListener('change', syncParcVis);
    q('forma2').addEventListener('change', syncParcVis);
    q('valor1').addEventListener('input', syncSoma);
    q('valor2').addEventListener('input', syncSoma);
    q('dividir').addEventListener('click', function (e) { e.preventDefault(); modo = 'dividido'; q('unico').style.display = 'none'; q('dividido').style.display = ''; syncSoma(); });
    q('unir').addEventListener('click', function (e) { e.preventDefault(); modo = 'unico'; q('dividido').style.display = 'none'; q('unico').style.display = ''; });
    syncParcVis();

    return {
      getPagamentos: function () {
        var total = Number(getTotal()) || 0;
        if (modo === 'unico') {
          var f = q('formaU').value;
          if (!f) { toast('Escolha a forma de pagamento', 'erro'); return null; }
          return [{ forma: f, valor: total, parcelas: ehCredito(f) ? (Number(q('parcU').value) || 1) : 1 }];
        }
        var f1 = q('forma1').value, f2 = q('forma2').value;
        var v1 = Number(q('valor1').value) || 0, v2 = Number(q('valor2').value) || 0;
        if (!f1 || !f2 || v1 <= 0 || v2 <= 0) { toast('Preencha as 2 formas e valores', 'erro'); return null; }
        if (Math.abs((v1 + v2) - total) > 0.01) { toast('Soma (R$' + (v1 + v2).toFixed(2) + ') diferente do total (R$' + total.toFixed(2) + ')', 'erro'); return null; }
        return [
          { forma: f1, valor: v1, parcelas: ehCredito(f1) ? (Number(q('parc1').value) || 1) : 1 },
          { forma: f2, valor: v2, parcelas: ehCredito(f2) ? (Number(q('parc2').value) || 1) : 1 },
        ];
      },
      reset: function () {
        modo = 'unico';
        if (q('dividido')) q('dividido').style.display = 'none';
        if (q('unico')) q('unico').style.display = '';
        ['valor1', 'valor2'].forEach(function (k) { if (q(k)) q(k).value = ''; });
        ['parcU', 'parc1', 'parc2'].forEach(function (k) { if (q(k)) q(k).value = '1'; });
        syncParcVis();
      },
    };
  }

  // ───────────────────────────────────────────────────────────────────────
  // setupPagamentos — widget de N formas de pagamento (clean, com "+")
  // ───────────────────────────────────────────────────────────────────────
  // Monta dentro de containerEl (que deve estar vazio) uma lista de formas de
  // pagamento. Começa com 1 forma (sem campo de valor — usa o total inteiro).
  // Ao clicar em "+ Adicionar forma", vira split: aparece o Valor por linha e o
  // × pra remover. Devolve getPagamentos() → [{forma, valor, parcelas}] | null,
  // no MESMO formato que o backend já espera (pagamentos_reserva / pagamentos).
  //   opts.getTotal(): number  — o valor total a dividir
  //   opts.formas:    string[] — lista de formas (default abaixo)
  // Formas de pagamento: default (fallback) + catálogo editável em Configurações.
  // O warm-up abaixo troca pela lista do catálogo (cacheada); as formas críticas
  // ("Crédito" etc.) são protegidas no backend, então a lógica de parcelas segue.
  var _FORMAS_PAGAMENTO = ['Pix Maquineta', 'Pix PJ', 'Crédito', 'Débito', 'Dinheiro', 'Transferência', 'Boleto'];
  (async function _warmFormas() {
    try { var l = await listarDropdown('formas_pagamento'); if (l && l.length) _FORMAS_PAGAMENTO = l; } catch (e) {}
  })();

  function setupPagamentos(containerEl, opts) {
    opts = opts || {};
    var getTotal = opts.getTotal || function () { return 0; };
    var FORMAS = opts.formas || _FORMAS_PAGAMENTO;
    function ehCredito(f) { return /cr[eé]dito|cart[aã]o/i.test(f || ''); }
    var rows = [];

    while (containerEl.firstChild) containerEl.removeChild(containerEl.firstChild);
    var linhasWrap = document.createElement('div');
    containerEl.appendChild(linhasWrap);
    var somaHint = document.createElement('div');
    somaHint.className = 'hint';
    somaHint.style.cssText = 'margin:2px 0 6px;display:none';
    containerEl.appendChild(somaHint);
    var addLink = document.createElement('a');
    addLink.href = '#';
    addLink.style.cssText = 'color:#2563eb;text-decoration:none;font-weight:600;font-size:13px;display:inline-block;margin-top:2px';
    addLink.textContent = '+ Adicionar forma de pagamento';
    containerEl.appendChild(addLink);

    function multi() { return rows.length > 1; }
    function syncSoma() {
      if (!multi()) { somaHint.style.display = 'none'; return; }
      var total = Number(getTotal()) || 0;
      var soma = rows.reduce(function (s, r) { return s + (Number(r.valor.value) || 0); }, 0);
      somaHint.style.display = '';
      somaHint.textContent = 'Soma: R$ ' + soma.toFixed(2) + '  /  Total: R$ ' + total.toFixed(2);
      somaHint.style.color = (Math.abs(soma - total) < 0.01) ? '#2ecc71' : '#e74c3c';
    }
    function syncUI() {
      var m = multi();
      rows.forEach(function (r) {
        r.valorWrap.style.display = m ? '' : 'none';
        r.removeBtn.style.display = m ? '' : 'none';
        r.parcWrap.style.display = ehCredito(r.forma.value) ? '' : 'none';
      });
      syncSoma();
    }
    function criarLinha() {
      var wrap = document.createElement('div');
      wrap.style.cssText = 'margin-bottom:8px';
      var linha = document.createElement('div');
      linha.style.cssText = 'display:flex;gap:8px;align-items:flex-end';
      var fField = document.createElement('div'); fField.className = 'field'; fField.style.cssText = 'flex:1;margin:0';
      // Sem label interna: a label externa "Forma de pagamento *" do form já cobre.
      // Ao adicionar mais formas, também não repete título — só os selects empilham.
      var forma = document.createElement('select');
      FORMAS.forEach(function (f) { var o = document.createElement('option'); o.value = f; o.textContent = f; forma.appendChild(o); });
      fField.appendChild(forma);
      var vField = document.createElement('div'); vField.className = 'field'; vField.style.cssText = 'width:130px;margin:0;display:none';
      var vLabel = document.createElement('label'); vLabel.textContent = 'Valor (R$) *'; vField.appendChild(vLabel);
      var valor = document.createElement('input'); valor.type = 'number'; valor.min = '0'; valor.step = '0.01'; vField.appendChild(valor);
      var removeBtn = document.createElement('button'); removeBtn.type = 'button'; removeBtn.textContent = '×'; removeBtn.title = 'Remover esta forma';
      removeBtn.style.cssText = 'width:38px;height:40px;border:1px solid rgba(37,99,235,.18);background:#fff;color:#e74c3c;border-radius:8px;font-size:20px;line-height:1;cursor:pointer;flex-shrink:0;display:none';
      linha.appendChild(fField); linha.appendChild(vField); linha.appendChild(removeBtn);
      var parcWrap = document.createElement('div'); parcWrap.className = 'field'; parcWrap.style.cssText = 'margin:6px 0 0;display:none;max-width:180px';
      var parcLabel = document.createElement('label'); parcLabel.textContent = 'Nº de parcelas'; parcWrap.appendChild(parcLabel);
      var parc = document.createElement('input'); parc.type = 'number'; parc.min = '1'; parc.step = '1'; parc.value = '1'; parcWrap.appendChild(parc);
      wrap.appendChild(linha); wrap.appendChild(parcWrap);
      var rowObj = { wrap: wrap, forma: forma, valor: valor, parc: parc, valorWrap: vField, parcWrap: parcWrap, removeBtn: removeBtn };
      forma.addEventListener('change', syncUI);
      valor.addEventListener('input', syncSoma);
      removeBtn.addEventListener('click', function () {
        if (rows.length <= 1) return;
        linhasWrap.removeChild(wrap);
        rows = rows.filter(function (x) { return x !== rowObj; });
        syncUI();
      });
      rows.push(rowObj);
      linhasWrap.appendChild(wrap);
      return rowObj;
    }
    addLink.addEventListener('click', function (e) { e.preventDefault(); criarLinha(); syncUI(); });
    criarLinha();
    syncUI();

    return {
      getPagamentos: function () {
        var total = Number(getTotal()) || 0;
        if (!multi()) {
          var f = rows[0].forma.value;
          if (!f) { toast('Escolha a forma de pagamento', 'erro'); return null; }
          return [{ forma: f, valor: total, parcelas: ehCredito(f) ? (Number(rows[0].parc.value) || 1) : 1 }];
        }
        var out = [], soma = 0;
        for (var i = 0; i < rows.length; i++) {
          var r = rows[i], ff = r.forma.value, vv = Number(r.valor.value) || 0;
          if (!ff || vv <= 0) { toast('Preencha forma e valor de todas as ' + rows.length + ' formas', 'erro'); return null; }
          soma += vv;
          out.push({ forma: ff, valor: vv, parcelas: ehCredito(ff) ? (Number(r.parc.value) || 1) : 1 });
        }
        if (Math.abs(soma - total) > 0.01) { toast('Soma (R$' + soma.toFixed(2) + ') diferente do total (R$' + total.toFixed(2) + ')', 'erro'); return null; }
        return out;
      },
      reset: function () {
        while (rows.length > 1) { var r = rows.pop(); if (r.wrap.parentNode) r.wrap.parentNode.removeChild(r.wrap); }
        rows[0].forma.selectedIndex = 0; rows[0].valor.value = ''; rows[0].parc.value = '1';
        syncUI();
      },
    };
  }

  // ───────────────────────────────────────────────────────────────────────
  // EXPORTAÇÃO
  // ───────────────────────────────────────────────────────────────────────
  // ───────────────────────────────────────────────────────────────────────
  // NF block — utilitário compartilhado pra cascata "NF solicitada → Status →
  // Valor → Data envio" usado em Nova Consulta, Fechamento Cirurgia, Venda
  // Produto, Venda Protocolo e Entradas.
  //
  // Uso (no form):
  //   1) HTML — coloque os 4 inputs com IDs distintos e os 3 wrappers:
  //        <select id="nf_solic">…</select>
  //        <div id="nf_status_wrap">  <select id="nf_status">…</select> </div>
  //        <div id="nf_valor_wrap">   <input  id="nf_valor"  type="number"> </div>
  //        <div id="nf_data_wrap">    <input  id="nf_data"   type="date">   </div>
  //   2) JS: var ids = {solicitada:'nf_solic', status:'nf_status', valor:'nf_valor',
  //                     data:'nf_data', statusWrap:'nf_status_wrap',
  //                     valorWrap:'nf_valor_wrap', dataWrap:'nf_data_wrap'};
  //      Op.bindNFCascata(ids);            // registra listeners
  //      Op.preencherNF(ids, dadosVindos); // (opcional) ao abrir modal
  //      var nfPayload = Op.coletarNF(ids); // ao submeter
  // ───────────────────────────────────────────────────────────────────────
  function _getNF(ids) {
    return {
      solic:      document.getElementById(ids.solicitada),
      status:     document.getElementById(ids.status),
      valor:      document.getElementById(ids.valor),
      data:       document.getElementById(ids.data),
      wStatus:    document.getElementById(ids.statusWrap),
      wValor:     document.getElementById(ids.valorWrap),
      wData:      document.getElementById(ids.dataWrap),
    };
  }
  function aplicarCascataNF(ids) {
    var el = _getNF(ids);
    if (!el.solic || !el.status) return;
    var sim = el.solic.value === 'Sim';
    if (el.wStatus) el.wStatus.style.display = sim ? '' : 'none';
    if (el.wValor)  el.wValor.style.display  = sim ? '' : 'none';
    if (!sim) {
      if (el.status) el.status.value = '';
      if (el.valor)  el.valor.value  = '';
      if (el.data)   el.data.value   = '';
      if (el.wData)  el.wData.style.display = 'none';
      return;
    }
    if (!el.status.value || el.status.value === 'Não solicitada') el.status.value = 'Pendente';
    var enviada = el.status.value === 'Enviada';
    if (el.wData) el.wData.style.display = enviada ? '' : 'none';
    if (!enviada && el.data) el.data.value = '';
  }
  function bindNFCascata(ids) {
    var el = _getNF(ids);
    if (el.solic)  el.solic.addEventListener('change',  function () { aplicarCascataNF(ids); });
    if (el.status) el.status.addEventListener('change', function () { aplicarCascataNF(ids); });
    aplicarCascataNF(ids);  // estado inicial
  }
  function preencherNF(ids, dados) {
    var el = _getNF(ids);
    if (!dados) return;
    if (el.solic) el.solic.value = dados.nota_fiscal === 'Sim' ? 'Sim'
                                  : dados.nota_fiscal === 'Não' || dados.nota_fiscal === 'Nao' ? 'Não'
                                  : (el.solic.value || 'Não');
    if (el.status) el.status.value = dados.status_nf || '';
    if (el.valor)  el.valor.value  = (dados.valor_nf != null && dados.valor_nf !== 0) ? dados.valor_nf : '';
    if (el.data)   el.data.value   = dados.data_envio_nf || '';
    aplicarCascataNF(ids);
  }
  function coletarNF(ids) {
    var el = _getNF(ids);
    var solic = el.solic ? el.solic.value : '';
    if (solic !== 'Sim') return { nota_fiscal: solic || 'Não', status_nf: '', valor_nf: '', data_envio_nf: '' };
    return {
      nota_fiscal:   'Sim',
      status_nf:     el.status ? el.status.value : '',
      valor_nf:      el.valor && el.valor.value !== '' ? Number(el.valor.value) || 0 : '',
      data_envio_nf: el.data ? el.data.value : '',
    };
  }
  // Cria o bloco NF (DOM-safe — sem innerHTML) e injeta num container.
  // `container` é um elemento ou ID. `prefix` precisa ser único por modal
  // (ex: 'nfCons', 'nfCir'). Retorna o objeto `ids` pronto pra usar nas
  // outras funções (bindNFCascata, preencherNF, coletarNF).
  function _campo(idLabelFor, labelText, idWrap, hidden) {
    var div = document.createElement('div');
    div.className = 'field';
    if (idWrap) div.id = idWrap;
    if (hidden) div.style.display = 'none';
    var label = document.createElement('label');
    label.setAttribute('for', idLabelFor);
    label.textContent = labelText;
    div.appendChild(label);
    return div;
  }
  function _opt(value, text) {
    var o = document.createElement('option');
    o.value = value; o.textContent = text;
    return o;
  }
  function injetarBlocoNF(container, prefix, opts) {
    opts = opts || {};
    var rotuloSolic = opts.rotuloSolicitada || 'NF solicitada?';
    var el = (typeof container === 'string') ? document.getElementById(container) : container;
    if (!el) return null;
    while (el.firstChild) el.removeChild(el.firstChild);

    // Campo 1: NF Solicitada
    var f1 = _campo(prefix + '_solic', rotuloSolic, null, false);
    var sel1 = document.createElement('select');
    sel1.id = prefix + '_solic';
    var o1a = _opt('Não', 'Não'); o1a.selected = true;
    sel1.appendChild(o1a);
    sel1.appendChild(_opt('Sim', 'Sim'));
    f1.appendChild(sel1);
    el.appendChild(f1);

    // Campo 2: Status NF (escondido por default)
    var f2 = _campo(prefix + '_status', 'Status da NF', prefix + '_status_wrap', true);
    var sel2 = document.createElement('select');
    sel2.id = prefix + '_status';
    sel2.appendChild(_opt('Pendente', 'Pendente'));
    sel2.appendChild(_opt('Emitida', 'Emitida'));
    sel2.appendChild(_opt('Enviada', 'Enviada'));
    f2.appendChild(sel2);
    el.appendChild(f2);

    // Campo 3: Valor NF (escondido)
    var f3 = _campo(prefix + '_valor', 'Valor da nota (R$)', prefix + '_valor_wrap', true);
    var inp3 = document.createElement('input');
    inp3.type = 'number'; inp3.id = prefix + '_valor'; inp3.min = '0'; inp3.step = '0.01';
    f3.appendChild(inp3);
    el.appendChild(f3);

    // Campo 4: Data envio (escondido)
    var f4 = _campo(prefix + '_data', '', prefix + '_data_wrap', true);
    // O label do f4 precisa ser refeito pra ter o span "opcional"
    var lbl4 = f4.querySelector('label');
    while (lbl4.firstChild) lbl4.removeChild(lbl4.firstChild);
    lbl4.appendChild(document.createTextNode('Data de envio da NF '));
    var span = document.createElement('span');
    span.style.fontWeight = '400';
    span.style.color = 'var(--muted)';
    span.textContent = '(opcional)';
    lbl4.appendChild(span);
    var inp4 = document.createElement('input');
    inp4.type = 'date'; inp4.id = prefix + '_data';
    f4.appendChild(inp4);
    el.appendChild(f4);

    return idsNF(prefix);
  }
  // Atalho: passa um prefix e retorna o objeto `ids` completo, pareando
  // com o HTML gerado por htmlBlocoNF(prefix). Reduz boilerplate.
  function idsNF(prefix) {
    return {
      solicitada: prefix + '_solic',
      status:     prefix + '_status',
      valor:      prefix + '_valor',
      data:       prefix + '_data',
      statusWrap: prefix + '_status_wrap',
      valorWrap:  prefix + '_valor_wrap',
      dataWrap:   prefix + '_data_wrap',
    };
  }

  // Ícones SVG (Feather Icons — mesmo estilo do reloginho do topbar).
  // DOM-safe: monta via createElementNS, sem innerHTML.
  function _svgIcon(paths) {
    var NS = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('width', '14');
    svg.setAttribute('height', '14');
    paths.forEach(function (p) {
      var el = document.createElementNS(NS, p.tag);
      Object.keys(p.attrs).forEach(function (k) { el.setAttribute(k, p.attrs[k]); });
      svg.appendChild(el);
    });
    return svg;
  }
  function iconEditar() {
    return _svgIcon([
      { tag: 'path', attrs: { d: 'M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7' } },
      { tag: 'path', attrs: { d: 'M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z' } },
    ]);
  }
  function iconLixo() {
    return _svgIcon([
      { tag: 'polyline', attrs: { points: '3 6 5 6 21 6' } },
      { tag: 'path', attrs: { d: 'M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2' } },
      { tag: 'line', attrs: { x1: '10', y1: '11', x2: '10', y2: '17' } },
      { tag: 'line', attrs: { x1: '14', y1: '11', x2: '14', y2: '17' } },
    ]);
  }

  // ─── Title Case ────────────────────────────────────────────────────────
  // Converte "CARLOS JOSÉ ZAPAROLI" → "Carlos José Zaparoli".
  // Conectivos ficam em minúscula quando NÃO forem a primeira palavra.
  // Ex: "MARIA DE LOURDES" → "Maria de Lourdes".
  var _CONECTIVOS = { de:1, da:1, do:1, dos:1, das:1, e:1, du:1 };
  function toTitleCase(s) {
    return String(s || '').toLowerCase().split(/\s+/).map(function (w, i) {
      if (!w) return '';
      if (i > 0 && _CONECTIVOS[w]) return w;
      return w.charAt(0).toUpperCase() + w.slice(1);
    }).join(' ').trim();
  }
  // Anexa listener num <input> que converte em tempo real enquanto a
  // operadora digita. Preserva a posição do cursor pra UX ficar fluida.
  function aplicarTitleCaseInput(input) {
    if (!input || input._titleCaseBound) return;
    input._titleCaseBound = true;
    input.addEventListener('input', function () {
      var pos = input.selectionStart;
      var val = input.value;
      // toTitleCase dá trim() no fim. Enquanto a pessoa DIGITA isso comia o espaço
      // a cada tecla — era impossível separar nome e sobrenome ("Maria Silva"
      // virava "Mariasilva"). Aqui devolvemos o espaço final enquanto digita;
      // o trim definitivo continua valendo no envio/formatação.
      var temEspacoNoFim = /\s$/.test(val);
      var novo = toTitleCase(val) + (temEspacoNoFim ? ' ' : '');
      if (novo === val) return;
      input.value = novo;
      try { input.setSelectionRange(pos, pos); } catch (e) { /* alguns tipos não suportam */ }
    });
  }
  // Boot helper: acha todos [data-titlecase] na página e aplica.
  function aplicarTitleCaseNaPagina() {
    document.querySelectorAll('input[data-titlecase],textarea[data-titlecase]').forEach(aplicarTitleCaseInput);
  }

  // ───────────────────────────────────────────────────────────────────────
  // CONFIRMAÇÃO PERSONALIZADA — substitui o confirm() do navegador em todo o
  // painel. Cria o modal na hora (injeta DOM + CSS uma vez só) e usa as cores
  // do tema quando existem. Retorna Promise<boolean>.
  //   Op.confirmar({ titulo, mensagem, textoConfirmar, textoCancelar, perigo })
  // ───────────────────────────────────────────────────────────────────────
  var _confModal = null;
  function _garantirModalConfirm() {
    if (_confModal) return _confModal;
    if (!document.getElementById('op-conf-css')) {
      var st = document.createElement('style');
      st.id = 'op-conf-css';
      st.textContent =
        '.op-conf-ov{position:fixed;inset:0;background:rgba(30,58,138,.5);display:none;align-items:center;justify-content:center;z-index:10000;padding:20px}' +
        '.op-conf-ov.show{display:flex}' +
        '.op-conf-card{background:#fff;border:1px solid var(--gold-dark,#1e3a8a);border-radius:14px;padding:24px;max-width:440px;width:100%;box-shadow:0 12px 40px rgba(0,0,0,.25);font-family:inherit}' +
        '.op-conf-card h3{font-size:18px;color:#1e293b;font-weight:600;margin:0 0 8px}' +
        '.op-conf-card p{color:#64748b;font-size:14px;line-height:1.55;margin:0 0 18px;white-space:pre-line}' +
        '.op-conf-acoes{display:flex;justify-content:flex-end;gap:10px}' +
        '.op-conf-btn{border-radius:8px;padding:9px 16px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;border:1px solid transparent}' +
        '.op-conf-cancel{background:transparent;border-color:var(--card-border,#e2e8f0);color:#475569}' +
        '.op-conf-cancel:hover{border-color:var(--gold,#2563eb);color:var(--gold,#2563eb)}' +
        '.op-conf-ok{background:var(--gold,#2563eb);color:#fff}' +
        '.op-conf-ok:hover{filter:brightness(.94)}' +
        '.op-conf-ok.perigo{background:var(--danger,#e74c3c)}';
      document.head.appendChild(st);
    }
    var ov = document.createElement('div'); ov.className = 'op-conf-ov';
    var card = document.createElement('div'); card.className = 'op-conf-card';
    var h = document.createElement('h3'); h.className = 'op-conf-titulo';
    var p = document.createElement('p'); p.className = 'op-conf-msg';
    var acoes = document.createElement('div'); acoes.className = 'op-conf-acoes';
    var bC = document.createElement('button'); bC.type = 'button'; bC.className = 'op-conf-btn op-conf-cancel'; bC.textContent = 'Cancelar';
    var bO = document.createElement('button'); bO.type = 'button'; bO.className = 'op-conf-btn op-conf-ok'; bO.textContent = 'Confirmar';
    acoes.appendChild(bC); acoes.appendChild(bO);
    card.appendChild(h); card.appendChild(p); card.appendChild(acoes);
    ov.appendChild(card);
    document.body.appendChild(ov);
    _confModal = ov;
    return ov;
  }
  function confirmar(opts) {
    opts = opts || {};
    var ov = _garantirModalConfirm();
    ov.querySelector('.op-conf-titulo').textContent = opts.titulo || 'Confirmar';
    ov.querySelector('.op-conf-msg').textContent = opts.mensagem || opts.texto || 'Tem certeza?';
    var bO = ov.querySelector('.op-conf-ok');
    var bC = ov.querySelector('.op-conf-cancel');
    bO.textContent = opts.textoConfirmar || 'Confirmar';
    bC.textContent = opts.textoCancelar || 'Cancelar';
    bO.classList.toggle('perigo', opts.perigo === true);
    return new Promise(function (resolve) {
      function cleanup() {
        bO.removeEventListener('click', onOk);
        bC.removeEventListener('click', onCancel);
        ov.removeEventListener('click', onBack);
        document.removeEventListener('keydown', onKey, true);
      }
      function fechar(v) { ov.classList.remove('show'); cleanup(); resolve(v); }
      function onOk() { fechar(true); }
      function onCancel() { fechar(false); }
      function onBack(e) { if (e.target === ov) fechar(false); }
      function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); fechar(false); }
        else if (e.key === 'Enter') { e.preventDefault(); fechar(true); }
      }
      bO.addEventListener('click', onOk);
      bC.addEventListener('click', onCancel);
      ov.addEventListener('click', onBack);
      document.addEventListener('keydown', onKey, true);
      ov.classList.add('show');
      setTimeout(function () { bO.focus(); }, 30);
    });
  }

  global.Op = {
    CONFIG: CONFIG,
    DROPDOWNS_DEFAULT: DROPDOWNS_DEFAULT,
    callApi: callApi,
    sha256: sha256,
    iconEditar: iconEditar,
    iconLixo: iconLixo,
    toTitleCase: toTitleCase,
    aplicarTitleCaseInput: aplicarTitleCaseInput,
    aplicarTitleCaseNaPagina: aplicarTitleCaseNaPagina,
    getOperadorAtual: getOperadorAtual,
    setOperadorAtual: setOperadorAtual,
    logoutOperador: logoutOperador,
    ehAdminSeguro: ehAdminSeguro,
    temPermissao: temPermissao,
    TODAS_CHAVES_PERMISSOES: TODAS_CHAVES_PERMISSOES,
    CHAVES_PRINCIPAIS_PERMISSOES: CHAVES_PRINCIPAIS_PERMISSOES,
    listarDropdown: listarDropdown,
    invalidarCacheDropdown: invalidarCacheDropdown,
    popularSelect: popularSelect,
    listarProdutosComValor: listarProdutosComValor,
    normalizar: normalizar,
    levenshtein: levenshtein,
    similaridade: similaridade,
    buscarFuzzy: buscarFuzzy,
    setupPacienteAutocomplete: setupPacienteAutocomplete,
    setupPagamentoSplit: setupPagamentoSplit,
    setupPagamentos: setupPagamentos,
    listarConsultoras: listarConsultoras,
    checarDuplicata: checarDuplicata,
    listarPacientesCacheado: listarPacientesCacheado,
    invalidarCachePacientes: invalidarCachePacientes,
    fmtMoeda: fmtMoeda,
    fmtData: fmtData,
    hoje: hoje,
    toast: toast,
    confirmar: confirmar,
    // NF utilities (cascata NF solicitada → Status → Valor → Data envio)
    injetarBlocoNF: injetarBlocoNF,
    idsNF: idsNF,
    bindNFCascata: bindNFCascata,
    aplicarCascataNF: aplicarCascataNF,
    preencherNF: preencherNF,
    coletarNF: coletarNF,
  };
})(window);
