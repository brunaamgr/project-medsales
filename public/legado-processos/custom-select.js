/**
 * Custom Select — Med Sales BR
 * Substitui visualmente <select class="filter-select"> por um dropdown
 * estilizado escuro/dourado, sem perder a funcionalidade do <select> original.
 */
(function () {
  'use strict';

  // Injeta CSS uma vez
  if (!document.getElementById('cs-styles')) {
    const style = document.createElement('style');
    style.id = 'cs-styles';
    style.textContent = `
      .cs{position:relative;min-width:220px;font-family:inherit;font-size:13px}
      .cs-trigger{
        width:100%;
        background:#ffffff;
        border:1px solid rgba(37,99,235,.20);
        border-radius:10px;
        padding:11px 38px 11px 14px;
        color:#1e293b;
        font-family:inherit;
        font-size:13px;
        font-weight:500;
        text-align:left;
        cursor:pointer;
        display:flex;
        align-items:center;
        gap:10px;
        transition:border-color .15s ease, background .15s ease, box-shadow .15s ease;
        position:relative;
        line-height:1.3;
      }
      .cs-trigger:hover{border-color:#1e293b;background:#ffffff}
      .cs-trigger:focus{outline:none;border-color:#1e293b;box-shadow:0 0 0 3px rgba(30,41,59,.10)}
      .cs.open .cs-trigger{border-color:#1e293b;background:#ffffff;box-shadow:0 0 0 3px rgba(30,41,59,.10)}
      .cs-trigger::after{
        content:"";
        position:absolute;
        right:14px;
        top:50%;
        margin-top:-3px;
        width:7px;
        height:7px;
        border-right:2px solid #1e293b;
        border-bottom:2px solid #1e293b;
        transform:rotate(45deg);
        transition:transform .2s ease, margin-top .2s ease;
      }
      .cs.open .cs-trigger::after{transform:rotate(225deg);margin-top:0}
      .cs-label{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#1e293b;font-weight:600;letter-spacing:.01em}
      .cs-menu{
        position:absolute;
        top:calc(100% + 6px);
        left:0;
        right:0;
        background:#ffffff;
        border:1px solid rgba(37,99,235,.20);
        border-radius:10px;
        padding:6px;
        box-shadow:0 12px 32px rgba(30,41,59,.18), 0 0 0 1px rgba(37,99,235,.05);
        display:none;
        z-index:100;
        max-height:320px;
        overflow-y:auto;
      }
      .cs.open .cs-menu{display:block;animation:csFadeIn .18s ease-out}
      @keyframes csFadeIn{
        from{opacity:0;transform:translateY(-6px)}
        to{opacity:1;transform:translateY(0)}
      }
      .cs-option{
        padding:9px 12px;
        border-radius:6px;
        cursor:pointer;
        color:#475569;
        transition:background .12s ease, color .12s ease;
        font-size:13px;
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:8px;
        line-height:1.3;
      }
      .cs-option:hover{background:rgba(37,99,235,.08);color:#1e293b}
      .cs-option.selected{background:rgba(37,99,235,.12);color:#1e293b;font-weight:600}
      .cs-option.selected::after{content:"✓";color:#2563eb;font-weight:700;flex-shrink:0}
      .cs-empty{padding:14px;text-align:center;color:#94a3b8;font-size:12px;font-style:italic}
      .cs-menu::-webkit-scrollbar{width:6px}
      .cs-menu::-webkit-scrollbar-track{background:transparent}
      .cs-menu::-webkit-scrollbar-thumb{background:rgba(37,99,235,.30);border-radius:3px}
      .cs-menu::-webkit-scrollbar-thumb:hover{background:#2563eb}
      @media(max-width:640px){
        .cs{min-width:0;width:100%}
        .cs-trigger{padding:13px 38px 13px 14px;font-size:14px}
        .cs-option{padding:12px 14px;font-size:14px}
      }
    `;
    document.head.appendChild(style);
  }

  function enhance(selectEl) {
    if (selectEl._csEnhanced) return;
    selectEl._csEnhanced = true;

    const wrapper = document.createElement('div');
    wrapper.className = 'cs';
    selectEl.parentNode.insertBefore(wrapper, selectEl);
    selectEl.style.display = 'none';
    wrapper.appendChild(selectEl);

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'cs-trigger';

    const labelSpan = document.createElement('span');
    labelSpan.className = 'cs-label';
    labelSpan.textContent = '—';
    trigger.appendChild(labelSpan);

    const menu = document.createElement('div');
    menu.className = 'cs-menu';

    wrapper.appendChild(trigger);
    wrapper.appendChild(menu);

    function rebuildMenu() {
      while (menu.firstChild) menu.removeChild(menu.firstChild);
      const opts = Array.from(selectEl.options);
      if (!opts.length) {
        const empty = document.createElement('div');
        empty.className = 'cs-empty';
        empty.textContent = 'Sem opções';
        menu.appendChild(empty);
        return;
      }
      opts.forEach(opt => {
        const div = document.createElement('div');
        div.className = 'cs-option' + (opt.selected ? ' selected' : '');
        div.textContent = opt.textContent;
        div.dataset.value = opt.value;
        div.addEventListener('click', (e) => {
          e.stopPropagation();
          selectEl.value = opt.value;
          selectEl.dispatchEvent(new Event('change', { bubbles: true }));
          updateLabel();
          markSelected();
          wrapper.classList.remove('open');
        });
        menu.appendChild(div);
      });
    }

    function updateLabel() {
      const sel = selectEl.options[selectEl.selectedIndex];
      labelSpan.textContent = sel ? sel.textContent : '—';
    }

    function markSelected() {
      const value = selectEl.value;
      menu.querySelectorAll('.cs-option').forEach(opt => {
        if (opt.dataset.value === value) opt.classList.add('selected');
        else opt.classList.remove('selected');
      });
    }

    trigger.addEventListener('click', (e) => {
      e.stopPropagation();
      document.querySelectorAll('.cs.open').forEach(o => {
        if (o !== wrapper) o.classList.remove('open');
      });
      wrapper.classList.toggle('open');
    });

    selectEl.addEventListener('change', () => {
      updateLabel();
      markSelected();
    });

    const observer = new MutationObserver(() => {
      rebuildMenu();
      updateLabel();
    });
    observer.observe(selectEl, { childList: true, subtree: true });

    rebuildMenu();
    updateLabel();
  }

  document.addEventListener('click', () => {
    document.querySelectorAll('.cs.open').forEach(o => o.classList.remove('open'));
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      document.querySelectorAll('.cs.open').forEach(o => o.classList.remove('open'));
    }
  });

  function enhanceAll() {
    document.querySelectorAll('select.filter-select').forEach(enhance);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', enhanceAll);
  } else {
    enhanceAll();
  }

  window.enhanceFilterSelects = enhanceAll;
})();
