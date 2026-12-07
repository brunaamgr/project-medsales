/**
 * Custom Select — Med Sales BR · Painel de Operacao
 * Substitui visualmente os <select> por um dropdown limpo (branco + azul),
 * mantendo o <select> real escondido para nao quebrar o submit dos forms.
 * Tem MutationObserver porque operacao.js popula varias opcoes dinamicamente.
 *
 * Validacao: campos obrigatorios sem valor recebem borda vermelha e disparam
 * Op.toast no submit, focando o primeiro vazio (estrategia escolhida pela equipe).
 */
(function () {
  'use strict';

  if (!document.getElementById('cs-styles')) {
    var style = document.createElement('style');
    style.id = 'cs-styles';
    style.textContent = [
      '.cs{position:relative;width:100%;font-family:inherit}',
      '.cs-trigger{',
      '  width:100%;background:#ffffff;border:1px solid rgba(37,99,235,.20);',
      '  border-radius:10px;padding:14px 40px 14px 16px;color:#1e3a8a;',
      '  font-family:inherit;font-size:15px;font-weight:500;text-align:left;',
      '  cursor:pointer;display:flex;align-items:center;gap:10px;position:relative;',
      '  line-height:1.3;transition:border-color .15s ease,box-shadow .15s ease;',
      '}',
      '.cs-trigger:hover{border-color:rgba(37,99,235,.45)}',
      '.cs-trigger:focus{outline:none;border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.18)}',
      '.cs.open .cs-trigger{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.18)}',
      '.cs.invalid .cs-trigger{border-color:#e74c3c;box-shadow:0 0 0 3px rgba(231,76,60,.15)}',
      '.cs-trigger::after{',
      '  content:"";position:absolute;right:16px;top:50%;margin-top:-3px;',
      '  width:7px;height:7px;border-right:2px solid #2563eb;',
      '  border-bottom:2px solid #2563eb;transform:rotate(45deg);',
      '  transition:transform .2s ease,margin-top .2s ease;',
      '}',
      '.cs.open .cs-trigger::after{transform:rotate(225deg);margin-top:1px}',
      '.cs-label{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
      '.cs-label.placeholder{color:#94a3b8;font-weight:400}',
      '.cs-menu{',
      '  position:absolute;top:calc(100% + 6px);left:0;right:0;background:#ffffff;',
      '  border:1px solid rgba(37,99,235,.20);border-radius:10px;padding:6px;',
      '  box-shadow:0 12px 32px rgba(30,58,138,.16),0 0 0 1px rgba(37,99,235,.05);',
      '  display:none;z-index:120;max-height:300px;overflow-y:auto;',
      '}',
      '.cs.open .cs-menu{display:block;animation:csFadeIn .16s ease-out}',
      '@keyframes csFadeIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:translateY(0)}}',
      '.cs-option{',
      '  padding:11px 12px;border-radius:7px;cursor:pointer;color:#475569;',
      '  font-size:14px;display:flex;align-items:center;justify-content:space-between;',
      '  gap:8px;line-height:1.3;transition:background .12s ease,color .12s ease;',
      '}',
      '.cs-option:hover{background:rgba(37,99,235,.08);color:#1e3a8a}',
      '.cs-option.selected{background:rgba(37,99,235,.12);color:#1e3a8a;font-weight:600}',
      '.cs-option.selected::after{content:"\\2713";color:#2563eb;font-weight:700;flex-shrink:0}',
      '.cs-empty{padding:14px;text-align:center;color:#94a3b8;font-size:13px;font-style:italic}',
      '.cs-menu::-webkit-scrollbar{width:6px}',
      '.cs-menu::-webkit-scrollbar-track{background:transparent}',
      '.cs-menu::-webkit-scrollbar-thumb{background:rgba(37,99,235,.30);border-radius:3px}',
      '.cs-menu::-webkit-scrollbar-thumb:hover{background:#2563eb}',
      '@media(max-width:640px){.cs-trigger{font-size:15px}.cs-option{padding:13px 14px;font-size:15px}}'
    ].join('');
    document.head.appendChild(style);
  }

  function isPlaceholderOption(opt) {
    return !opt || opt.value === '';
  }

  function enhance(selectEl) {
    if (selectEl._csEnhanced) return;
    if (selectEl.multiple || selectEl.hasAttribute('data-no-cs')) return;
    selectEl._csEnhanced = true;

    // O <select> fica display:none. O Chrome bloqueia o submit (sem disparar
    // o evento) quando um required escondido esta vazio -> nossa validacao
    // custom nunca rodaria. Movemos o required para uma flag propria.
    if (selectEl.hasAttribute('required')) {
      selectEl.removeAttribute('required');
      selectEl.dataset.csRequired = '1';
    }

    var wrapper = document.createElement('div');
    wrapper.className = 'cs';
    selectEl.parentNode.insertBefore(wrapper, selectEl);
    selectEl.style.display = 'none';
    wrapper.appendChild(selectEl);

    var trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'cs-trigger';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');

    var labelSpan = document.createElement('span');
    labelSpan.className = 'cs-label';
    labelSpan.textContent = '—';
    trigger.appendChild(labelSpan);

    var menu = document.createElement('div');
    menu.className = 'cs-menu';
    menu.setAttribute('role', 'listbox');

    wrapper.appendChild(trigger);
    wrapper.appendChild(menu);
    selectEl._csWrapper = wrapper;

    function rebuildMenu() {
      while (menu.firstChild) menu.removeChild(menu.firstChild);
      var opts = Array.prototype.slice.call(selectEl.options);
      if (!opts.length) {
        var empty = document.createElement('div');
        empty.className = 'cs-empty';
        empty.textContent = 'Sem opcoes';
        menu.appendChild(empty);
        return;
      }
      opts.forEach(function (opt) {
        var div = document.createElement('div');
        div.className = 'cs-option' + (opt.selected ? ' selected' : '');
        div.setAttribute('role', 'option');
        div.textContent = opt.textContent;
        div.dataset.value = opt.value;
        div.addEventListener('click', function (e) {
          e.stopPropagation();
          selectEl.value = opt.value;
          selectEl.dispatchEvent(new Event('change', { bubbles: true }));
          updateLabel();
          markSelected();
          clearInvalid();
          close();
        });
        menu.appendChild(div);
      });
    }

    function updateLabel() {
      var sel = selectEl.options[selectEl.selectedIndex];
      labelSpan.textContent = sel ? sel.textContent : '—';
      if (isPlaceholderOption(sel)) labelSpan.classList.add('placeholder');
      else labelSpan.classList.remove('placeholder');
    }

    function markSelected() {
      var value = selectEl.value;
      var nodes = menu.querySelectorAll('.cs-option');
      for (var i = 0; i < nodes.length; i++) {
        if (nodes[i].dataset.value === value) nodes[i].classList.add('selected');
        else nodes[i].classList.remove('selected');
      }
    }

    function clearInvalid() { wrapper.classList.remove('invalid'); }

    function close() {
      wrapper.classList.remove('open');
      trigger.setAttribute('aria-expanded', 'false');
    }

    function toggle() {
      var willOpen = !wrapper.classList.contains('open');
      var others = document.querySelectorAll('.cs.open');
      for (var i = 0; i < others.length; i++) {
        if (others[i] !== wrapper) others[i].classList.remove('open');
      }
      wrapper.classList.toggle('open', willOpen);
      trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    }

    trigger.addEventListener('click', function (e) {
      e.stopPropagation();
      toggle();
    });
    trigger.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
        e.preventDefault();
        toggle();
      }
    });

    selectEl.addEventListener('change', function () {
      updateLabel();
      markSelected();
      clearInvalid();
    });

    var observer = new MutationObserver(function () {
      rebuildMenu();
      updateLabel();
    });
    observer.observe(selectEl, { childList: true, subtree: true });

    rebuildMenu();
    updateLabel();
  }

  document.addEventListener('click', function () {
    var open = document.querySelectorAll('.cs.open');
    for (var i = 0; i < open.length; i++) {
      open[i].classList.remove('open');
      var t = open[i].querySelector('.cs-trigger');
      if (t) t.setAttribute('aria-expanded', 'false');
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      var open = document.querySelectorAll('.cs.open');
      for (var i = 0; i < open.length; i++) open[i].classList.remove('open');
    }
  });

  // Validacao no submit: campos obrigatorios vazios -> borda vermelha + toast.
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || form.nodeName !== 'FORM') return;
    var selects = form.querySelectorAll('select[data-cs-required="1"]');
    var primeiroInvalido = null;
    for (var i = 0; i < selects.length; i++) {
      var s = selects[i];
      var wrap = s._csWrapper;
      if (!s.value) {
        if (wrap) wrap.classList.add('invalid');
        if (!primeiroInvalido) primeiroInvalido = wrap || s;
      } else if (wrap) {
        wrap.classList.remove('invalid');
      }
    }
    if (primeiroInvalido) {
      e.preventDefault();
      e.stopImmediatePropagation();
      var msg = 'Preencha os campos obrigatorios';
      if (window.Op && typeof window.Op.toast === 'function') window.Op.toast(msg, 'erro');
      else alert(msg);
      try {
        primeiroInvalido.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var trg = primeiroInvalido.querySelector
          ? primeiroInvalido.querySelector('.cs-trigger')
          : null;
        if (trg) trg.focus();
      } catch (err) {}
    }
  }, true);

  function enhanceAll() {
    var list = document.querySelectorAll('select');
    for (var i = 0; i < list.length; i++) enhance(list[i]);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', enhanceAll);
  } else {
    enhanceAll();
  }

  window.enhanceCustomSelects = enhanceAll;
})();
