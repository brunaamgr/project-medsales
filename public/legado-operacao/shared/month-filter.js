/* ═══════════════════════════════════════════════════════════════════════════
   MONTH-FILTER.JS — filtro de mês simples (modelo Pinhabel)
   ───────────────────────────────────────────────────────────────────────────
   Dropdown único: "Todos os meses" + lista de meses derivada dos próprios
   dados (apenas meses onde existem registros).

   Mais ergonômico que o date-filter com presets pra contexto de gestão:
   a operadora pensa em "vou ver os fechamentos de Junho" e seleciona direto.

   Uso:
     var mf = Op.monthFilter.setup({
       container: document.getElementById('meuContainer'),
       label: 'Mês',
       onChange: function(filtro) {
         // filtro = { mes: '2026-06' } ou { mes: null } (Todos)
         filtrarPorMes(filtro);
       },
     });

     // Depois que dados carregarem, atualiza opções:
     mf.setDatas(['2026-06-15', '2026-05-20', '2026-03-10', ...]);

   API:
     setup(opts)        → cria UI no container
     mf.setDatas(arr)   → recebe array de datas ISO e gera meses únicos
     mf.getMes()        → 'YYYY-MM' | null
     mf.setMes(mes)     → seleciona programaticamente
     mf.destroy()
═══════════════════════════════════════════════════════════════════════════ */
(function (global) {
  'use strict';
  if (!global.Op) global.Op = {};

  var NOMES_LONGOS = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];

  function injectStyleOnce() {
    if (document.getElementById('mf-styles')) return;
    var st = document.createElement('style'); st.id = 'mf-styles';
    st.textContent = [
      '.mf-group{display:flex;flex-direction:column}',
      '.mf-label{font-size:10px;text-transform:uppercase;letter-spacing:.1em;color:var(--muted,#9a9a9a);font-weight:600;margin-bottom:4px}',
      '.mf-select{padding:9px 12px;background:#fff;border:1px solid var(--card-border,#e6e6e6);border-radius:8px;font-family:inherit;font-size:13px;color:var(--white,#2c2c2c);outline:none;transition:border-color .15s,box-shadow .15s;min-width:170px;cursor:pointer}',
      '.mf-select:focus{border-color:var(--gold,#9b514c);box-shadow:0 0 0 3px rgba(155,81,76,.12)}',
    ].join('\n');
    document.head.appendChild(st);
  }

  /** Extrai mês 'YYYY-MM' de uma string ISO. */
  function mesDeIso(iso) {
    if (!iso) return null;
    var s = String(iso).substring(0, 7); // YYYY-MM
    return /^\d{4}-\d{2}$/.test(s) ? s : null;
  }

  /** Coleta meses únicos de um array de datas, ordenado desc (mais recente primeiro). */
  function mesesDe(datas) {
    var set = {};
    (datas || []).forEach(function(d) {
      var m = mesDeIso(d);
      if (m) set[m] = true;
    });
    return Object.keys(set).sort().reverse();
  }

  /** Formato visual: '2026-06' → 'Junho/26'. */
  function fmtMes(mes) {
    if (!mes) return '';
    var parts = mes.split('-');
    var ano = parts[0], m = parts[1];
    var nome = NOMES_LONGOS[Number(m) - 1] || m;
    return nome + '/' + ano.slice(2);
  }

  function setup(opts) {
    injectStyleOnce();
    var container = opts.container;
    if (!container) throw new Error('container obrigatório');
    // label='' explícito → não renderiza label (caso o form já tenha o seu)
    var label = opts.label != null ? opts.label : 'Mês';
    var onChange = opts.onChange || function() {};
    var defaultMes = opts.defaultMes || null; // null = "Todos"

    while (container.firstChild) container.removeChild(container.firstChild);

    var group = document.createElement('div'); group.className = 'mf-group';
    if (label) {
      var lbl = document.createElement('label'); lbl.className = 'mf-label';
      lbl.textContent = label; group.appendChild(lbl);
    }
    var sel = document.createElement('select'); sel.className = 'mf-select';
    group.appendChild(sel);
    container.appendChild(group);

    function renderOpcoes(meses) {
      while (sel.firstChild) sel.removeChild(sel.firstChild);
      var optTodos = document.createElement('option');
      optTodos.value = ''; optTodos.textContent = 'Todos os meses';
      sel.appendChild(optTodos);
      meses.forEach(function (m) {
        var o = document.createElement('option');
        o.value = m; o.textContent = fmtMes(m);
        sel.appendChild(o);
      });
      if (defaultMes && meses.indexOf(defaultMes) >= 0) sel.value = defaultMes;
    }

    // Boot: começa vazio (apenas "Todos os meses") até setDatas ser chamado
    renderOpcoes([]);

    sel.addEventListener('change', function () {
      onChange({ mes: sel.value || null });
    });

    return {
      setDatas: function (datasArr) {
        var atual = sel.value;
        renderOpcoes(mesesDe(datasArr));
        // Tenta preservar a seleção atual se ainda existir
        if (atual && Array.from(sel.options).some(function(o) { return o.value === atual; })) {
          sel.value = atual;
        }
      },
      getMes: function () { return sel.value || null; },
      setMes: function (mes) {
        sel.value = mes || '';
        sel.dispatchEvent(new Event('change'));
      },
      destroy: function () { while (container.firstChild) container.removeChild(container.firstChild); },
    };
  }

  /** Helper: checa se uma data ISO cai no mês. */
  function dataNoMes(data, mes) {
    if (!mes) return true;
    if (!data) return false;
    return String(data).substring(0, 7) === mes;
  }

  global.Op.monthFilter = { setup: setup, dataNoMes: dataNoMes, fmtMes: fmtMes, mesDeIso: mesDeIso };
})(window);
