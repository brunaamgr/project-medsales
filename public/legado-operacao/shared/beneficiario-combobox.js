/* ═══════════════════════════════════════════════════════════════════════
   BENEFICIARIO-COMBOBOX.JS — input com autocomplete + "cadastrar novo"
   ─────────────────────────────────────────────────────────────────────
   Uso:
     Op.setupBeneficiarioCombobox(document.getElementById('descricao'));

   Comportamento:
   - Ao focar, abre um dropdown com todos os beneficiários já cadastrados.
   - Ao digitar, filtra a lista em tempo real.
   - Se nenhum item bate exatamente com o que foi digitado, aparece no fim
     uma opção "+ Cadastrar '<X>' como novo beneficiário" — ao clicar,
     salva no banco e preenche o input.
   - Clicar em qualquer item existente preenche o input e fecha o dropdown.
   - Enter em query sem match exato dispara cadastro.

   Cache local pra evitar refetch a cada foco. Ao cadastrar novo, injeta na
   lista em memória (não precisa refetch pra ver na próxima abertura).
═══════════════════════════════════════════════════════════════════════ */
(function (global) {
  'use strict';
  if (!global.Op) global.Op = {};

  // Cache compartilhado entre instâncias — guarda objetos completos pra
  // saber o categoria/subcategoria padrão de cada beneficiário.
  var _cache = null;
  var _fetching = null;

  function _fetchList() {
    if (_cache) return Promise.resolve(_cache);
    if (_fetching) return _fetching;
    _fetching = global.Op.callApi('listarBeneficiarios', {})
      .then(function (res) {
        _cache = ((res && res.beneficiarios) || []).map(function (b) {
          return {
            id: b.id || null,
            nome: b.nome || '',
            categoriaPadrao: b.categoriaPadrao || '',
            subcategoriaPadrao: b.subcategoriaPadrao || '',
            semPadrao: b.semPadrao === true,
          };
        });
        _fetching = null;
        return _cache;
      })
      .catch(function (err) {
        _fetching = null;
        _cache = [];
        return [];
      });
    return _fetching;
  }

  function _invalidarCache() { _cache = null; }
  function _adicionarNoCache(item) {
    if (!_cache) return;
    if (_cache.some(function (b) { return b.nome.toLowerCase() === item.nome.toLowerCase(); })) return;
    _cache.push(item);
    _cache.sort(function (a, b) { return a.nome.localeCompare(b.nome); });
  }
  function _acharNoCache(nome) {
    if (!_cache) return null;
    var lower = nome.toLowerCase();
    return _cache.find(function (b) { return b.nome.toLowerCase() === lower; }) || null;
  }
  function _removerDoCache(id) {
    if (!_cache) return;
    _cache = _cache.filter(function (b) { return b.id !== id; });
  }

  // Modal de confirmação de remoção — 2 botões (Cancelar / Remover)
  function _confirmarRemocao(nome) {
    injectStyles();
    return new Promise(function (resolve) {
      var overlay = document.createElement('div'); overlay.className = 'bc-modal-overlay';
      var modal = document.createElement('div'); modal.className = 'bc-modal';
      var h3 = document.createElement('h3'); h3.textContent = 'Remover "' + nome + '"?';
      var sub = document.createElement('p'); sub.className = 'bc-modal-sub';
      sub.textContent = 'Só apaga da lista de beneficiários. Os lançamentos já feitos no histórico continuam intactos.';
      var btns = document.createElement('div'); btns.className = 'bc-modal-btns';
      var cancel = document.createElement('button');
      cancel.type = 'button'; cancel.className = 'bc-modal-btn bc-modal-btn-secondary';
      cancel.textContent = 'Cancelar';
      var confirm = document.createElement('button');
      confirm.type = 'button'; confirm.className = 'bc-modal-btn bc-modal-btn-danger';
      confirm.textContent = 'Remover';
      btns.appendChild(cancel); btns.appendChild(confirm);
      modal.appendChild(h3); modal.appendChild(sub); modal.appendChild(btns);
      overlay.appendChild(modal);
      document.body.appendChild(overlay);
      function close(v) { if (overlay.parentNode) overlay.parentNode.removeChild(overlay); resolve(v); }
      cancel.addEventListener('click', function () { close(false); });
      confirm.addEventListener('click', function () { close(true); });
      overlay.addEventListener('click', function (e) { if (e.target === overlay) close(false); });
    });
  }

  function injectStyles() {
    if (document.getElementById('bc-styles')) return;
    var st = document.createElement('style'); st.id = 'bc-styles';
    st.textContent = [
      /* Modal de escolha "multi-categoria" */
      '.bc-modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;z-index:9995;padding:20px;animation:bc-fade .15s ease-out}',
      '@keyframes bc-fade{from{opacity:0}to{opacity:1}}',
      '.bc-modal{background:#fff;border:1px solid var(--gold-dark,#7a3f3b);border-radius:14px;padding:28px;max-width:460px;width:100%;box-shadow:0 20px 40px rgba(0,0,0,.2)}',
      '.bc-modal h3{font-family:var(--serif,"Cormorant Garamond",serif);font-size:22px;color:var(--white,#2c2c2c);font-weight:600;margin:0 0 6px}',
      '.bc-modal .bc-modal-sub{font-size:13px;color:var(--muted,#9a9a9a);margin-bottom:20px;line-height:1.4}',
      '.bc-modal-choices{display:flex;flex-direction:column;gap:10px;margin-top:12px}',
      '.bc-modal-choice{background:#fff;border:1px solid var(--card-border,#e6e6e6);border-radius:10px;padding:14px 18px;text-align:left;cursor:pointer;transition:all .15s;font-family:inherit}',
      '.bc-modal-choice:hover{border-color:var(--gold,#9b514c);background:#faf7f5}',
      '.bc-modal-choice strong{display:block;color:var(--gold-dark,#7a3f3b);font-size:14px;font-weight:600;margin-bottom:4px}',
      '.bc-modal-choice small{color:var(--muted,#9a9a9a);font-size:12px;line-height:1.4;display:block}',
      '.bc-modal-cancel{margin-top:10px;background:transparent;border:0;color:var(--muted,#9a9a9a);font-size:12px;cursor:pointer;padding:8px;font-family:inherit;text-decoration:underline}',
      '.bc-modal-cancel:hover{color:var(--gold,#9b514c)}',
      '.bc-wrap{position:relative;width:100%}',
      '.bc-drop{position:absolute;top:calc(100% + 6px);left:0;right:0;background:#fff;border:1px solid var(--card-border,#e6e6e6);border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.10);z-index:200;overflow:hidden;display:none;max-width:100%}',
      '.bc-drop.bc-open{display:block}',
      '.bc-list{max-height:260px;overflow-y:auto;padding:6px 0}',
      '.bc-item{padding:10px 32px 10px 14px;font-size:14px;color:var(--text,#5a5a5a);cursor:pointer;transition:background .1s,color .1s;line-height:1.3;position:relative}',
      '.bc-item:hover,.bc-item.bc-active{background:rgba(155,81,76,.08);color:var(--gold-dark,#7a3f3b)}',
      '.bc-item-x{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border-radius:50%;border:0;background:transparent;color:var(--muted,#9a9a9a);cursor:pointer;opacity:0;transition:all .12s;display:inline-flex;align-items:center;justify-content:center;padding:0}',
      '.bc-item:hover .bc-item-x{opacity:.5}',
      '.bc-item-x:hover{opacity:1 !important;background:rgba(231,76,60,.12);color:var(--danger,#e74c3c)}',
      '.bc-item-x svg{display:block}',
      '.bc-modal-btns{display:flex;gap:10px;justify-content:flex-end;margin-top:22px;padding-top:16px;border-top:1px solid var(--card-border,#e6e6e6)}',
      '.bc-modal-btn{padding:10px 18px;border-radius:8px;font-family:inherit;font-size:12px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;cursor:pointer;border:0;transition:all .15s}',
      '.bc-modal-btn-secondary{background:transparent;color:var(--text,#5a5a5a);border:1px solid var(--card-border,#e6e6e6)}',
      '.bc-modal-btn-secondary:hover{border-color:var(--gold,#9b514c);color:var(--gold,#9b514c)}',
      '.bc-modal-btn-danger{background:#e74c3c;color:#fff}',
      '.bc-modal-btn-danger:hover{background:#c0392b}',
      '.bc-empty{padding:14px 16px;text-align:center;color:var(--muted,#9a9a9a);font-size:12px;font-style:italic}',
      '.bc-create{padding:12px 14px;font-size:13px;color:var(--gold,#9b514c);cursor:pointer;font-weight:600;border-top:1px solid var(--card-border,#e6e6e6);background:#faf7f5;display:flex;align-items:center;gap:8px}',
      '.bc-create:hover{background:rgba(155,81,76,.08)}',
      '.bc-create-plus{display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:50%;border:1.5px solid var(--gold,#9b514c);color:var(--gold,#9b514c);font-weight:700;font-size:14px;line-height:1}',
      '.bc-create-nome{font-style:italic;color:var(--gold-dark,#7a3f3b)}',
    ].join('\n');
    document.head.appendChild(st);
  }

  // Pergunta ao cadastrar novo beneficiário: multi-categoria ou não?
  // Retorna Promise resolvida com true (multi-categoria) / false (categoria fixa)
  // ou null (cancelado).
  function _perguntarMultiCategoria(nome) {
    injectStyles();
    return new Promise(function (resolve) {
      var overlay = document.createElement('div'); overlay.className = 'bc-modal-overlay';
      var modal = document.createElement('div'); modal.className = 'bc-modal';
      var h3 = document.createElement('h3'); h3.textContent = 'Cadastrar "' + nome + '"';
      var sub = document.createElement('p'); sub.className = 'bc-modal-sub';
      sub.textContent = 'Como esse beneficiário costuma ser usado? Isso ajuda o sistema a pré-preencher categoria e subcategoria nas próximas vezes.';
      var choices = document.createElement('div'); choices.className = 'bc-modal-choices';

      var c1 = document.createElement('button'); c1.type = 'button'; c1.className = 'bc-modal-choice';
      var c1s = document.createElement('strong'); c1s.textContent = 'Sempre a mesma categoria';
      var c1d = document.createElement('small'); c1d.textContent = 'Ex.: Cosern, Unimed, aluguel — usa quase sempre pra mesma coisa. O sistema vai lembrar a categoria/subcategoria da 1ª vez.';
      c1.appendChild(c1s); c1.appendChild(c1d);

      var c2 = document.createElement('button'); c2.type = 'button'; c2.className = 'bc-modal-choice';
      var c2s = document.createElement('strong'); c2s.textContent = 'Multi-categoria';
      var c2d = document.createElement('small'); c2d.textContent = 'Ex.: Mercado Livre, Amazon, atacadão — vende coisas variadas. Você escolhe categoria/subcategoria toda vez.';
      c2.appendChild(c2s); c2.appendChild(c2d);

      var cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'bc-modal-cancel';
      cancel.textContent = 'Cancelar';

      choices.appendChild(c1); choices.appendChild(c2);
      modal.appendChild(h3); modal.appendChild(sub); modal.appendChild(choices); modal.appendChild(cancel);
      overlay.appendChild(modal);
      document.body.appendChild(overlay);

      function close(valor) {
        if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
        resolve(valor);
      }
      c1.addEventListener('click', function () { close(false); });
      c2.addEventListener('click', function () { close(true); });
      cancel.addEventListener('click', function () { close(null); });
      overlay.addEventListener('click', function (e) { if (e.target === overlay) close(null); });
    });
  }

  // ─── Helpers de busca tolerante ─────────────────────────────────────────
  // Normaliza: minúsculas + sem acentos (Café/CAFÉ = cafe)
  function _norm(s) {
    return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  }
  // Levenshtein: quantas edições (troca, remoção, inserção de 1 letra)
  // separam duas strings. 0 = idênticas. Usado pra pescar erros de digitação.
  function _levenshtein(a, b) {
    if (a === b) return 0;
    if (!a.length) return b.length;
    if (!b.length) return a.length;
    var v0 = new Array(b.length + 1), v1 = new Array(b.length + 1);
    for (var i = 0; i <= b.length; i++) v0[i] = i;
    for (var i = 0; i < a.length; i++) {
      v1[0] = i + 1;
      for (var j = 0; j < b.length; j++) {
        var cost = a.charAt(i) === b.charAt(j) ? 0 : 1;
        v1[j + 1] = Math.min(v1[j] + 1, v0[j + 1] + 1, v0[j] + cost);
      }
      for (var k = 0; k <= b.length; k++) v0[k] = v1[k];
    }
    return v0[b.length];
  }
  // Casa nome contra query, retornando score. 0 = não casa; maior = melhor.
  function _pontuar(q, nome) {
    var nq = _norm(q); var nn = _norm(nome);
    if (!nq) return 1;
    // Substring — melhor match
    var idx = nn.indexOf(nq);
    if (idx >= 0) return 1000 - idx; // começo é mais forte
    // Todas as palavras da query aparecem no nome (ordem livre)
    var palavras = nq.split(/\s+/).filter(Boolean);
    if (palavras.length > 1 && palavras.every(function (w) { return nn.indexOf(w) >= 0; })) return 500;
    // Distância de edição — pega erros tipo "Mercdo Livr" ≈ "Mercado Livre"
    var dist = _levenshtein(nq, nn);
    var limiar = Math.max(2, Math.floor(nq.length * 0.4));
    if (dist <= limiar) return 300 - dist * 20;
    // Uma palavra da query casa fuzzy com alguma janela do nome
    for (var i = 0; i < palavras.length; i++) {
      var p = palavras[i];
      if (p.length < 3) continue;
      for (var s = 0; s <= nn.length - p.length + 1; s++) {
        if (_levenshtein(p, nn.substring(s, s + p.length)) <= 1) return 200;
      }
    }
    return 0;
  }

  function setup(inputEl, opts) {
    opts = opts || {};
    if (!inputEl || inputEl._bc) return;
    injectStyles();

    var wrap = document.createElement('div');
    wrap.className = 'bc-wrap';
    // Move o input pra dentro do wrap sem perder listeners nem posição
    inputEl.parentNode.insertBefore(wrap, inputEl);
    wrap.appendChild(inputEl);
    inputEl.setAttribute('autocomplete', 'off');

    var drop = document.createElement('div'); drop.className = 'bc-drop';
    var list = document.createElement('div'); list.className = 'bc-list';
    drop.appendChild(list);
    wrap.appendChild(drop);

    var isOpen = false;
    var activeIdx = -1;
    var lista = [];
    var visible = [];

    function _open() {
      if (isOpen) return;
      isOpen = true;
      drop.classList.add('bc-open');
      _fetchList().then(function (items) { lista = items; renderList(); });
    }

    function _close() {
      if (!isOpen) return;
      isOpen = false;
      drop.classList.remove('bc-open');
      activeIdx = -1;
    }

    function renderList() {
      while (list.firstChild) list.removeChild(list.firstChild);
      var oldCreates = drop.querySelectorAll('.bc-create');
      oldCreates.forEach(function (el) { el.parentNode.removeChild(el); });
      var qRaw = String(inputEl.value || '').trim();
      // Sem query: mostra todos. Com query: pontua e ordena por relevância.
      if (!qRaw) {
        visible = lista.slice();
      } else {
        var scored = lista.map(function (b) { return { b: b, s: _pontuar(qRaw, b.nome) }; })
                          .filter(function (x) { return x.s > 0; })
                          .sort(function (a, b) { return b.s - a.s; });
        visible = scored.map(function (x) { return x.b; });
      }

      if (!visible.length && !qRaw) {
        var empty = document.createElement('div'); empty.className = 'bc-empty';
        empty.textContent = 'Nenhum beneficiário cadastrado ainda';
        list.appendChild(empty);
      } else {
        visible.forEach(function (b, idx) {
          var it = document.createElement('div');
          it.className = 'bc-item' + (idx === activeIdx ? ' bc-active' : '');
          var nomeSpan = document.createElement('span'); nomeSpan.textContent = b.nome;
          it.appendChild(nomeSpan);
          it.addEventListener('mousedown', function (e) {
            e.preventDefault();
            _pick(b);
          });
          if (b.id) {
            var x = document.createElement('button');
            x.type = 'button'; x.className = 'bc-item-x';
            x.title = 'Remover da lista'; x.setAttribute('aria-label', 'Remover ' + b.nome);
            var svgNS = 'http://www.w3.org/2000/svg';
            var svg = document.createElementNS(svgNS, 'svg');
            svg.setAttribute('width', '10'); svg.setAttribute('height', '10');
            svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('fill', 'none');
            svg.setAttribute('stroke', 'currentColor'); svg.setAttribute('stroke-width', '2.5');
            svg.setAttribute('stroke-linecap', 'round');
            var l1 = document.createElementNS(svgNS, 'line');
            l1.setAttribute('x1', '18'); l1.setAttribute('y1', '6');
            l1.setAttribute('x2', '6');  l1.setAttribute('y2', '18');
            var l2 = document.createElementNS(svgNS, 'line');
            l2.setAttribute('x1', '6');  l2.setAttribute('y1', '6');
            l2.setAttribute('x2', '18'); l2.setAttribute('y2', '18');
            svg.appendChild(l1); svg.appendChild(l2);
            x.appendChild(svg);
            x.addEventListener('mousedown', function (e) {
              e.preventDefault(); e.stopPropagation();
              _removerBeneficiario(b);
            });
            it.appendChild(x);
          }
          list.appendChild(it);
        });
      }

      // Match exato ignora acento e caixa (Unimed = UNIMED = únimed)
      var nq = _norm(qRaw);
      var matchExato = nq && lista.some(function (b) { return _norm(b.nome) === nq; });
      if (qRaw && !matchExato) {
        var create = document.createElement('div');
        create.className = 'bc-create';
        var plus = document.createElement('span'); plus.className = 'bc-create-plus'; plus.textContent = '+';
        var txt = document.createElement('span');
        txt.appendChild(document.createTextNode('Cadastrar '));
        var nomeSpan = document.createElement('span'); nomeSpan.className = 'bc-create-nome'; nomeSpan.textContent = '"' + inputEl.value.trim() + '"';
        txt.appendChild(nomeSpan);
        txt.appendChild(document.createTextNode(' como novo beneficiário'));
        create.appendChild(plus); create.appendChild(txt);
        create.addEventListener('mousedown', function (e) {
          e.preventDefault();
          _cadastrarNovo(inputEl.value.trim());
        });
        drop.appendChild(create);
      }
    }

    function _pick(beneficiario) {
      var nome = typeof beneficiario === 'string' ? beneficiario : beneficiario.nome;
      inputEl.value = nome;
      inputEl.dispatchEvent(new Event('input', { bubbles: true }));
      inputEl.dispatchEvent(new Event('change', { bubbles: true }));
      // Callback pra form pré-preencher categoria/sub. Se multi-categoria, o
      // form vê semPadrao=true e não preenche nada.
      if (typeof opts.onPick === 'function' && typeof beneficiario === 'object') {
        opts.onPick({
          nome: beneficiario.nome,
          categoriaPadrao: beneficiario.categoriaPadrao || '',
          subcategoriaPadrao: beneficiario.subcategoriaPadrao || '',
          semPadrao: beneficiario.semPadrao === true,
        });
      }
      _close();
    }

    async function _removerBeneficiario(b) {
      if (!b || !b.id) return;
      var querApagar = await _confirmarRemocao(b.nome);
      if (!querApagar) return;
      try {
        var res = await global.Op.callApi('removerBeneficiario', { id: b.id });
        if (res && res.ok) {
          _removerDoCache(b.id);
          if (global.Op.toast) global.Op.toast('Beneficiário removido', 'sucesso');
          // Re-carrega a lista local do combobox pra refletir o cache atualizado
          lista = _cache || [];
          renderList();
        } else {
          throw new Error((res && res.erro) || 'falha');
        }
      } catch (err) {
        if (global.Op.toast) global.Op.toast('Erro ao remover: ' + (err.message || err), 'erro');
      }
    }

    async function _cadastrarNovo(nome) {
      if (!nome) return;
      // Pergunta se é multi-categoria — só nos casos NOVOS (se já existe, salta)
      var lista = await _fetchList();
      var jaExiste = _acharNoCache(nome);
      var semPadrao = false;
      if (!jaExiste) {
        var escolha = await _perguntarMultiCategoria(nome);
        if (escolha === null) return; // cancelou
        semPadrao = escolha === true;
      }

      var contexto = (typeof opts.getContexto === 'function') ? (opts.getContexto() || {}) : {};
      try {
        var res = await global.Op.callApi('cadastrarBeneficiario', {
          nome: nome,
          semPadrao: semPadrao,
          categoriaPadrao: semPadrao ? '' : (contexto.categoria || ''),
          subcategoriaPadrao: semPadrao ? '' : (contexto.subcategoria || ''),
        });
        if (res && res.ok) {
          _adicionarNoCache({
            id: res.id || null,
            nome: res.nome || nome,
            categoriaPadrao: res.categoriaPadrao || '',
            subcategoriaPadrao: res.subcategoriaPadrao || '',
            semPadrao: res.semPadrao === true,
          });
          if (!res.existente && global.Op.toast) global.Op.toast('Beneficiário cadastrado', 'sucesso');
          _pick({
            nome: res.nome || nome,
            categoriaPadrao: res.categoriaPadrao || '',
            subcategoriaPadrao: res.subcategoriaPadrao || '',
            semPadrao: res.semPadrao === true,
          });
        } else {
          throw new Error((res && res.erro) || 'falha');
        }
      } catch (err) {
        if (global.Op.toast) global.Op.toast('Erro ao cadastrar: ' + (err.message || err), 'erro');
      }
    }

    inputEl.addEventListener('focus', _open);
    inputEl.addEventListener('input', function () {
      if (!isOpen) _open();
      else renderList();
    });
    inputEl.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') {
        e.preventDefault(); if (!isOpen) _open();
        activeIdx = Math.min(activeIdx + 1, visible.length - 1);
        renderList();
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIdx = Math.max(activeIdx - 1, 0);
        renderList();
      } else if (e.key === 'Enter') {
        var q = inputEl.value.trim();
        if (!q || !isOpen) return;
        var nq = _norm(q);
        var matchExato = lista.some(function (b) { return _norm(b.nome) === nq; });
        if (activeIdx >= 0 && visible[activeIdx]) {
          e.preventDefault(); _pick(visible[activeIdx]);
        } else if (!matchExato) {
          e.preventDefault(); _cadastrarNovo(q);
        }
      } else if (e.key === 'Escape') {
        _close();
      }
    });

    document.addEventListener('click', function (e) {
      if (!wrap.contains(e.target)) _close();
    });

    inputEl._bc = { open: _open, close: _close, invalidar: _invalidarCache };
    return inputEl._bc;
  }

  // Chamar no submit de qualquer form: se o beneficiário já existe mas nunca
  // teve padrão de categoria/subcategoria (registros antigos), guarda os que
  // acabaram de ser usados como padrão. Da próxima vez, vem pré-preenchido.
  async function finalizarBeneficiario(nome, categoria, subcategoria) {
    if (!nome || !categoria || !subcategoria) return;
    var lista = await _fetchList();
    var b = _acharNoCache(nome);
    if (!b || !b.id) return;
    // Multi-categoria não guarda padrão nunca
    if (b.semPadrao) return;
    // Já tem padrão? Não sobrescreve
    if (b.categoriaPadrao && b.subcategoriaPadrao) return;
    try {
      await global.Op.callApi('atualizarBeneficiario', {
        id: b.id,
        categoriaPadrao: categoria,
        subcategoriaPadrao: subcategoria,
      });
      b.categoriaPadrao = categoria;
      b.subcategoriaPadrao = subcategoria;
    } catch (err) {
      /* silencioso */
    }
  }

  global.Op.setupBeneficiarioCombobox = setup;
  global.Op.invalidarBeneficiarios = _invalidarCache;
  global.Op.finalizarBeneficiario = finalizarBeneficiario;
})(window);
