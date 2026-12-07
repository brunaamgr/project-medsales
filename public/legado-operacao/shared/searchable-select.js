/* ═══════════════════════════════════════════════════════════════════════
   SEARCHABLE-SELECT.JS — combobox com busca sobre um <select> existente
   ─────────────────────────────────────────────────────────────────────
   Uso:
     Op.searchableSelect(document.getElementById('categoria'));

   Mantém o <select> nativo escondido (form submit e validação continuam
   funcionando). Escuta mutações nas <option> — se o código repopular o
   select, a lista de busca reflete automaticamente. Também escuta o
   evento 'change' — se seu código fizer `select.value = X` + dispatch,
   o rótulo atualiza sozinho.
═══════════════════════════════════════════════════════════════════════ */
(function (global) {
  'use strict';
  if (!global.Op) global.Op = {};

  function injectStyles() {
    if (document.getElementById('ss-styles')) return;
    var st = document.createElement('style'); st.id = 'ss-styles';
    st.textContent = [
      '.ss-wrap{position:relative;font-family:inherit;width:100%}',
      '.ss-toggle{width:100%;background:#fff;border:1px solid var(--card-border);border-radius:10px;padding:12px 38px 12px 14px;color:var(--white);font-size:14px;text-align:left;cursor:pointer;line-height:1.35;position:relative;font-family:inherit;transition:border-color .15s,box-shadow .15s;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
      '.ss-clear{position:absolute;right:34px;top:50%;transform:translateY(-50%);width:20px;height:20px;border-radius:50%;border:0;background:transparent;color:#c4a49f;font-size:14px;line-height:1;cursor:pointer;padding:0;display:none;align-items:center;justify-content:center;transition:background .12s,color .12s}',
      '.ss-clear:hover{background:#f6efec;color:#7a3f3b}',
      '.ss-wrap.ss-has-value .ss-clear{display:flex}',
      '.ss-toggle:hover{border-color:var(--gold-light,#c47a73)}',
      '.ss-toggle.ss-open{border-color:var(--gold);box-shadow:0 0 0 3px rgba(155,81,76,.10)}',
      '.ss-toggle.ss-placeholder{color:#c4c4c4}',
      '.ss-toggle::after{content:"";position:absolute;right:14px;top:50%;transform:translateY(-50%);width:10px;height:6px;background:url("data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'10\' height=\'6\' viewBox=\'0 0 10 6\'><path d=\'M1 1l4 4 4-4\' fill=\'none\' stroke=\'%239b514c\' stroke-width=\'1.4\' stroke-linecap=\'round\' stroke-linejoin=\'round\'/></svg>") no-repeat center;background-size:contain;transition:transform .18s}',
      '.ss-toggle.ss-open::after{transform:translateY(-50%) rotate(180deg)}',
      '.ss-toggle.ss-disabled{opacity:.55;cursor:not-allowed;background:#f7f5f2}',
      '.ss-drop{position:absolute;top:calc(100% + 6px);left:0;right:0;background:#fff;border:1px solid var(--card-border);border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.10);z-index:200;overflow:hidden;display:none}',
      '.ss-drop.ss-open{display:block}',
      '.ss-search-wrap{border-bottom:1px solid var(--card-border);background:#faf9f7}',
      '.ss-search{width:100%;border:0;padding:12px 14px;font-family:inherit;font-size:14px;color:var(--white);outline:none;box-sizing:border-box;background:transparent}',
      '.ss-search:focus{background:#fff}',
      '.ss-search::placeholder{color:#c4c4c4}',
      '.ss-list{max-height:280px;overflow-y:auto;padding:6px 0}',
      '.ss-item{padding:10px 14px;font-size:14px;color:var(--text);cursor:pointer;transition:background .1s,color .1s;line-height:1.3;display:flex;flex-direction:column;gap:2px}',
      '.ss-item:hover,.ss-item.ss-active{background:rgba(155,81,76,.08);color:var(--gold-dark,#7a3f3b)}',
      '.ss-item.ss-selected{color:var(--gold);font-weight:600}',
      '.ss-item.ss-selected .ss-item-main::before{content:"✓ ";margin-right:2px}',
      '.ss-item-hint{font-size:11px;color:var(--muted,#9a9a9a);font-weight:400;letter-spacing:.02em}',
      '.ss-empty{padding:16px;text-align:center;color:var(--muted);font-size:13px;font-style:italic}',
    ].join('\n');
    document.head.appendChild(st);
  }

  function attach(selectEl, opts) {
    opts = opts || {};
    if (!selectEl || selectEl._ss) return selectEl._ss;
    injectStyles();

    var wrap = document.createElement('div');
    wrap.className = 'ss-wrap';

    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'ss-toggle';

    // Botão "×" pra limpar seleção (aparece só quando clearable=true e há valor).
    // Fica antes da setinha; classe .ss-has-value no wrap controla visibilidade.
    var clearBtn = null;
    if (opts.clearable) {
      clearBtn = document.createElement('button');
      clearBtn.type = 'button';
      clearBtn.className = 'ss-clear';
      clearBtn.setAttribute('aria-label', 'Limpar seleção');
      clearBtn.textContent = '×';
    }

    var drop = document.createElement('div');
    drop.className = 'ss-drop';

    var searchWrap = document.createElement('div');
    searchWrap.className = 'ss-search-wrap';
    var search = document.createElement('input');
    search.type = 'text';
    search.className = 'ss-search';
    search.placeholder = opts.searchPlaceholder || 'Buscar';
    search.setAttribute('aria-label', 'Buscar');
    searchWrap.appendChild(search);

    var list = document.createElement('div');
    list.className = 'ss-list';

    drop.appendChild(searchWrap);
    drop.appendChild(list);
    wrap.appendChild(toggle);
    if (clearBtn) wrap.appendChild(clearBtn);
    wrap.appendChild(drop);

    // Esconde o <select> nativo mas mantém no DOM pro form submit funcionar
    selectEl.style.position = 'absolute';
    selectEl.style.opacity = '0';
    selectEl.style.pointerEvents = 'none';
    selectEl.style.height = '0';
    selectEl.style.width = '0';
    selectEl.style.overflow = 'hidden';
    selectEl.setAttribute('tabindex', '-1');
    selectEl.setAttribute('aria-hidden', 'true');

    selectEl.parentNode.insertBefore(wrap, selectEl);

    var currentQuery = '';
    var highlightIndex = -1;
    var isOpen = false;

    function updateToggleLabel() {
      var opt = selectEl.options[selectEl.selectedIndex];
      var text = opt ? opt.textContent : '';
      var val = opt ? opt.value : '';
      if (!val) {
        toggle.classList.add('ss-placeholder');
        toggle.textContent = text || (opts.placeholder || '— selecionar —');
        wrap.classList.remove('ss-has-value');
      } else {
        toggle.classList.remove('ss-placeholder');
        toggle.textContent = text;
        wrap.classList.add('ss-has-value');
      }
    }

    function refresh() {
      if (selectEl.disabled) toggle.classList.add('ss-disabled');
      else toggle.classList.remove('ss-disabled');
      updateToggleLabel();
      if (isOpen) renderList();
    }

    // Normaliza pra busca: minúsculas + sem acentos (café = cafe, Água = agua)
    function _norm(s) {
      return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }

    function renderList() {
      while (list.firstChild) list.removeChild(list.firstChild);
      var q = _norm(currentQuery.trim());
      var visible = [];
      Array.from(selectEl.options).forEach(function (o) {
        if (!o.value) return; // placeholder nunca aparece na lista
        if (q) {
          var hay = _norm(o.textContent + ' ' + (o.dataset.hint || ''));
          if (hay.indexOf(q) < 0) return;
        }
        visible.push(o);
      });
      if (!visible.length) {
        var em = document.createElement('div'); em.className = 'ss-empty';
        em.textContent = 'Nada encontrado';
        list.appendChild(em);
        highlightIndex = -1;
        return;
      }
      visible.forEach(function (o, idx) {
        var it = document.createElement('div');
        it.className = 'ss-item';
        if (o.value && o.value === selectEl.value) it.classList.add('ss-selected');
        if (idx === highlightIndex) it.classList.add('ss-active');
        var main = document.createElement('div');
        main.className = 'ss-item-main';
        main.textContent = o.textContent;
        it.appendChild(main);
        if (o.dataset.hint) {
          var hint = document.createElement('div');
          hint.className = 'ss-item-hint';
          hint.textContent = o.dataset.hint;
          it.appendChild(hint);
        }
        it.dataset.value = o.value;
        it.addEventListener('mousedown', function (e) {
          e.preventDefault();
          pick(o.value);
        });
        list.appendChild(it);
      });
    }

    function open() {
      if (selectEl.disabled) return;
      isOpen = true;
      drop.classList.add('ss-open');
      toggle.classList.add('ss-open');
      currentQuery = '';
      search.value = '';
      highlightIndex = -1;
      renderList();
      setTimeout(function () { search.focus(); }, 10);
    }

    function close() {
      if (!isOpen) return;
      isOpen = false;
      drop.classList.remove('ss-open');
      toggle.classList.remove('ss-open');
    }

    function pick(value) {
      selectEl.value = value;
      selectEl.dispatchEvent(new Event('change', { bubbles: true }));
      updateToggleLabel();
      close();
    }

    toggle.addEventListener('click', function (e) {
      e.preventDefault();
      if (isOpen) close(); else open();
    });

    if (clearBtn) {
      clearBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        pick('');
      });
    }

    search.addEventListener('input', function () {
      currentQuery = search.value;
      highlightIndex = currentQuery ? 0 : -1; // primeiro item já ativo ao buscar
      renderList();
    });

    search.addEventListener('keydown', function (e) {
      var items = list.querySelectorAll('.ss-item');
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        highlightIndex = Math.min(highlightIndex + 1, items.length - 1);
        if (highlightIndex < 0 && items.length) highlightIndex = 0;
        updateHighlight(items);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        highlightIndex = Math.max(highlightIndex - 1, 0);
        updateHighlight(items);
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (highlightIndex >= 0 && items[highlightIndex]) {
          pick(items[highlightIndex].dataset.value);
        } else if (items.length === 1) {
          pick(items[0].dataset.value);
        }
      } else if (e.key === 'Escape') {
        e.preventDefault();
        close();
        toggle.focus();
      }
    });

    function updateHighlight(items) {
      items.forEach(function (it, idx) {
        if (idx === highlightIndex) {
          it.classList.add('ss-active');
          it.scrollIntoView({ block: 'nearest' });
        } else {
          it.classList.remove('ss-active');
        }
      });
    }

    document.addEventListener('click', function (e) {
      if (!wrap.contains(e.target)) close();
    });

    // Reage a rebuilds do <select> (childList) e a mudanças de disabled
    var observer = new MutationObserver(refresh);
    observer.observe(selectEl, {
      childList: true,
      attributes: true,
      attributeFilter: ['disabled'],
    });
    // Reage a change (dispatch manual quando código faz select.value = X)
    selectEl.addEventListener('change', refresh);

    selectEl._ss = { refresh: refresh, open: open, close: close };
    refresh();
    return selectEl._ss;
  }

  global.Op.searchableSelect = attach;

  // ─── Auto-aplicação global ─────────────────────────────────────────────
  // Varre todos os <select> da página e aplica o searchableSelect automaticamente,
  // deixando o visual + busca consistentes em todo o sistema. Pula selects
  // marcados com data-ss-skip (ex: toggles customizados que já têm visual próprio).
  // Pra selects muito pequenos (≤ 3 opções) a busca é desnecessária mas o visual
  // vale a pena pra manter padrão, então aplica mesmo assim.
  function autoAttachAll(root) {
    var scope = root || document;
    var sels = scope.querySelectorAll('select:not([data-ss-skip])');
    sels.forEach(function (sel) {
      if (sel._ss) return;
      // Pega placeholder da primeira option sem value, se houver
      var ph = '— selecionar —';
      if (sel.options.length > 0 && !sel.options[0].value) ph = sel.options[0].textContent || ph;
      try { attach(sel, { placeholder: ph, searchPlaceholder: 'Buscar' }); } catch (e) {}
    });
  }

  function initAutoAttach() {
    autoAttachAll();
    // Observa novos selects adicionados ao DOM (ex: forms criados por JS)
    var mo = new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        m.addedNodes && m.addedNodes.forEach(function (n) {
          if (n.nodeType !== 1) return;
          if (n.tagName === 'SELECT' && !n._ss && !n.hasAttribute('data-ss-skip')) {
            try { attach(n, { placeholder: '— selecionar —', searchPlaceholder: 'Buscar' }); } catch (e) {}
          } else if (n.querySelectorAll) {
            autoAttachAll(n);
          }
        });
      });
    });
    mo.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAutoAttach);
  } else {
    initAutoAttach();
  }

  global.Op.autoSearchableSelects = autoAttachAll;
})(window);
