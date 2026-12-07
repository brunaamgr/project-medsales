/* ═══════════════════════════════════════════════════════════════════════════
   DATE-FILTER.JS — filtro de período com presets + range custom
   ───────────────────────────────────────────────────────────────────────────
   Layout: dropdown que abre um popover com 2 colunas:
     esquerda  — presets clicáveis (Todos, Hoje, Ontem, Este mês, Mês passado,
                 Últimos 7 dias, Últimos 30 dias, Custom)
     direita   — inputs DE / ATÉ + botão APLICAR (só ativo pra preset "Custom")

   Uso:
     var df = Op.dateFilter.setup({
       container: document.getElementById('minhaCaixa'),
       label: 'Período',
       defaultPreset: 'este_mes',   // ou 'todos','hoje','ontem','mes_passado','ultimos_7','ultimos_30','custom'
       onChange: function (filtro) {
         // filtro = { preset:'este_mes', de:'2026-07-01', ate:'2026-07-09' }
         renderizar();
       },
     });

     df.getFiltro()   → { preset, de, ate }
     df.destroy()

   Filtro "todos" tem de=null, ate=null (nada barra).
═══════════════════════════════════════════════════════════════════════════ */
(function (global) {
  'use strict';
  if (!global.Op) global.Op = {};

  var PRESETS = [
    { id: 'todos',        label: 'Todos' },
    { id: 'hoje',         label: 'Hoje' },
    { id: 'ontem',        label: 'Ontem' },
    { id: 'este_mes',     label: 'Este mês' },
    { id: 'mes_passado',  label: 'Mês passado' },
    { id: 'custom',       label: 'Personalizado' },
  ];

  function injectStyleOnce() {
    if (document.getElementById('df-styles')) return;
    var st = document.createElement('style'); st.id = 'df-styles';
    st.textContent = [
      '.df-group{position:relative;display:flex;flex-direction:column}',
      '.df-label{font-size:10px;text-transform:uppercase;letter-spacing:.14em;color:var(--muted,#9a9a9a);font-weight:600;margin-bottom:6px}',
      '.df-trigger{padding:9px 14px;background:#fff;border:1px solid var(--card-border,#e6e6e6);border-radius:8px;font-family:inherit;font-size:13px;color:var(--white,#2c2c2c);outline:none;cursor:pointer;min-width:200px;text-align:left;display:flex;justify-content:space-between;align-items:center;gap:10px;transition:border-color .15s,box-shadow .15s;font-weight:500;line-height:1.35}',
      '.df-trigger:hover{border-color:var(--gold-light,#c47a73)}',
      '.df-trigger.open{border-color:var(--gold,#9b514c);box-shadow:0 0 0 3px rgba(155,81,76,.08)}',
      '.df-trigger .df-caret{color:var(--muted,#9a9a9a);font-size:9px;transition:transform .18s}',
      '.df-trigger.open .df-caret{transform:rotate(180deg);color:var(--gold,#9b514c)}',
      '.df-pop{position:absolute;top:calc(100% + 4px);left:0;z-index:900;background:#fff;border:1px solid var(--card-border,#e6e6e6);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.06);display:none;min-width:440px;overflow:hidden}',
      '.df-pop.show{display:grid;grid-template-columns:170px 1fr;animation:df-in .14s ease-out}',
      '@keyframes df-in{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:translateY(0)}}',
      '.df-presets{border-right:1px solid #f2f0ec;padding:6px 0;background:#fbfaf8;max-height:320px;overflow-y:auto}',
      '.df-preset{padding:9px 20px;font-size:13px;color:var(--text,#5a5a5a);cursor:pointer;transition:color .12s,background .12s;user-select:none;position:relative}',
      '.df-preset:hover{color:var(--gold-dark,#7a3f3b);background:#fff}',
      '.df-preset.active{color:var(--gold,#9b514c);font-weight:600;background:#fff}',
      '.df-preset.active::before{content:"";position:absolute;left:0;top:8px;bottom:8px;width:2px;background:var(--gold,#9b514c);border-radius:0 2px 2px 0}',
      '.df-range{padding:16px 20px;display:flex;flex-direction:column;gap:10px;min-width:220px}',
      '.df-range-lbl{font-size:10px;text-transform:uppercase;letter-spacing:.14em;color:var(--muted,#9a9a9a);font-weight:600;margin-bottom:4px;display:block}',
      '.df-range input[type="date"]{padding:9px 38px 9px 12px;border:1px solid var(--card-border,#e6e6e6);border-radius:8px;font-family:inherit;font-size:13px;color:var(--white,#2c2c2c);outline:none;width:100%;box-sizing:border-box;transition:border-color .15s,box-shadow .15s;background-color:#fff;background-image:url("data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'13\' height=\'13\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%239b514c\' stroke-width=\'1.8\' stroke-linecap=\'round\' stroke-linejoin=\'round\'><rect x=\'3\' y=\'4\' width=\'18\' height=\'18\' rx=\'2\' ry=\'2\'/><line x1=\'16\' y1=\'2\' x2=\'16\' y2=\'6\'/><line x1=\'8\' y1=\'2\' x2=\'8\' y2=\'6\'/><line x1=\'3\' y1=\'10\' x2=\'21\' y2=\'10\'/></svg>");background-repeat:no-repeat;background-position:right 12px center;background-size:13px 13px;accent-color:var(--gold,#9b514c);color-scheme:light;position:relative}',
      '.df-range input[type="date"]:focus{border-color:var(--gold,#9b514c);box-shadow:0 0 0 3px rgba(155,81,76,.10)}',
      '.df-range input[type="date"]:disabled{background:#f7f7f7;color:var(--muted,#9a9a9a);cursor:not-allowed;opacity:.7}',
      '.df-range input[type="date"]::-webkit-calendar-picker-indicator{opacity:0;position:absolute;left:0;top:0;right:0;bottom:0;width:100%;height:100%;cursor:pointer;background:transparent;margin:0}',
      '.df-range input[type="date"]::-webkit-inner-spin-button,.df-range input[type="date"]::-webkit-clear-button{display:none;-webkit-appearance:none;margin:0}',
      '.df-apply{margin-top:4px;padding:10px 18px;background:var(--gold,#9b514c);color:#fff;border:0;border-radius:8px;font-family:inherit;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;cursor:pointer;transition:background .15s}',
      '.df-apply:hover{background:var(--gold-dark,#7a3f3b)}',
      '.df-apply:disabled{background:#e6e6e6;color:var(--muted,#9a9a9a);cursor:not-allowed}',
      '@media(max-width:640px){.df-pop.show{grid-template-columns:1fr;min-width:280px}.df-presets{border-right:0;border-bottom:1px solid var(--card-border,#e6e6e6);max-height:180px}}',
    ].join('\n');
    document.head.appendChild(st);
  }

  // ─── Helpers de data ─────────────────────────────────────────────────
  function pad2(n) { return String(n).padStart(2, '0'); }
  function fmtISO(d) { return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()); }
  function hoje() { return new Date(); }
  function shift(d, dias) { var x = new Date(d); x.setDate(x.getDate() + dias); return x; }

  function rangeDoPreset(preset) {
    var h = hoje();
    var ano = h.getFullYear(), mes = h.getMonth();
    if (preset === 'todos')       return { de: null, ate: null };
    if (preset === 'hoje')        return { de: fmtISO(h), ate: fmtISO(h) };
    if (preset === 'ontem')       { var y = shift(h, -1); return { de: fmtISO(y), ate: fmtISO(y) }; }
    if (preset === 'este_mes')    return { de: fmtISO(new Date(ano, mes, 1)),     ate: fmtISO(new Date(ano, mes + 1, 0)) };
    if (preset === 'mes_passado') return { de: fmtISO(new Date(ano, mes - 1, 1)), ate: fmtISO(new Date(ano, mes, 0)) };
    if (preset === 'ultimos_7')   return { de: fmtISO(shift(h, -6)),  ate: fmtISO(h) };
    if (preset === 'ultimos_30')  return { de: fmtISO(shift(h, -29)), ate: fmtISO(h) };
    return { de: null, ate: null }; // custom controlado pelos inputs
  }

  function labelDoFiltro(filtro) {
    if (!filtro || filtro.preset === 'todos') return 'Todos';
    var preset = PRESETS.find(function (p) { return p.id === filtro.preset; });
    if (filtro.preset === 'custom') {
      if (filtro.de && filtro.ate) return fmtBR(filtro.de) + ' → ' + fmtBR(filtro.ate);
      return 'Personalizado';
    }
    return preset ? preset.label : 'Todos';
  }
  function fmtBR(iso) {
    if (!iso) return '';
    var p = iso.split('-');
    return p[2] + '/' + p[1] + '/' + p[0].slice(2);
  }

  // ─── Setup ──────────────────────────────────────────────────────────
  function setup(opts) {
    injectStyleOnce();
    var container = opts.container;
    if (!container) throw new Error('container obrigatório');
    var label = opts.label != null ? opts.label : 'Período';
    var onChange = opts.onChange || function () {};
    var preset = opts.defaultPreset || 'todos';

    // Presets desta instância. opts.presets = array de ids ('todos','este_mes'…)
    // ou de {id,label} pra renomear. Sem isso, mostra o conjunto completo.
    var listaPresets = PRESETS;
    if (Array.isArray(opts.presets)) {
      listaPresets = opts.presets.map(function (item) {
        var id = typeof item === 'string' ? item : item.id;
        var base = PRESETS.find(function (p) { return p.id === id; });
        if (!base) return null;
        var lbl = (item && item.label) ? item.label : base.label;
        return { id: base.id, label: lbl };
      }).filter(Boolean);
    }
    var labelPorId = {};
    listaPresets.forEach(function (p) { labelPorId[p.id] = p.label; });
    function rotular(filtro) {
      if (!filtro) return labelPorId.todos || 'Todos';
      if (filtro.preset === 'custom') {
        if (filtro.de && filtro.ate) return fmtBR(filtro.de) + ' → ' + fmtBR(filtro.ate);
        return labelPorId.custom || 'Personalizado';
      }
      return labelPorId[filtro.preset] || labelDoFiltro(filtro);
    }

    var filtro = Object.assign({ preset: preset }, rangeDoPreset(preset));

    while (container.firstChild) container.removeChild(container.firstChild);

    var group = document.createElement('div'); group.className = 'df-group';
    if (label) {
      var lbl = document.createElement('div'); lbl.className = 'df-label';
      lbl.textContent = label; group.appendChild(lbl);
    }

    var trigger = document.createElement('button');
    trigger.type = 'button'; trigger.className = 'df-trigger';
    var trgTxt = document.createElement('span'); trgTxt.textContent = labelDoFiltro(filtro);
    var trgCaret = document.createElement('span'); trgCaret.className = 'df-caret'; trgCaret.textContent = '▾';
    trigger.appendChild(trgTxt); trigger.appendChild(trgCaret);
    group.appendChild(trigger);

    var pop = document.createElement('div'); pop.className = 'df-pop';
    var col1 = document.createElement('div'); col1.className = 'df-presets';
    var col2 = document.createElement('div'); col2.className = 'df-range';

    // Coluna 1: presets
    var presetEls = {};
    listaPresets.forEach(function (p) {
      var el = document.createElement('div');
      el.className = 'df-preset' + (p.id === filtro.preset ? ' active' : '');
      el.textContent = p.label;
      el.addEventListener('click', function () {
        Object.keys(presetEls).forEach(function (k) { presetEls[k].classList.remove('active'); });
        el.classList.add('active');
        if (p.id !== 'custom') {
          filtro = Object.assign({ preset: p.id }, rangeDoPreset(p.id));
          inDe.value = filtro.de || ''; inAte.value = filtro.ate || '';
          inDe.disabled = true; inAte.disabled = true; btnApply.disabled = true;
          trgTxt.textContent = rotular(filtro);
          onChange(Object.assign({}, filtro));
          fecharPop();
        } else {
          filtro.preset = 'custom';
          inDe.disabled = false; inAte.disabled = false; btnApply.disabled = false;
          if (!inDe.value) inDe.value = fmtISO(hoje());
          if (!inAte.value) inAte.value = fmtISO(hoje());
          inDe.focus();
        }
      });
      presetEls[p.id] = el;
      col1.appendChild(el);
    });

    // Coluna 2: range custom
    var deLbl = document.createElement('label'); deLbl.className = 'df-range-lbl'; deLbl.textContent = 'De';
    var inDe = document.createElement('input'); inDe.type = 'date';
    var ateLbl = document.createElement('label'); ateLbl.className = 'df-range-lbl'; ateLbl.textContent = 'Até';
    var inAte = document.createElement('input'); inAte.type = 'date';
    var btnApply = document.createElement('button'); btnApply.type = 'button'; btnApply.className = 'df-apply';
    btnApply.textContent = 'Aplicar';
    inDe.value = filtro.de || ''; inAte.value = filtro.ate || '';
    var custom = (filtro.preset === 'custom');
    inDe.disabled = !custom; inAte.disabled = !custom; btnApply.disabled = !custom;

    btnApply.addEventListener('click', function () {
      var de = inDe.value || null, ate = inAte.value || null;
      if (de && ate && de > ate) { var tmp = de; de = ate; ate = tmp; inDe.value = de; inAte.value = ate; }
      filtro = { preset: 'custom', de: de, ate: ate };
      trgTxt.textContent = rotular(filtro);
      onChange(Object.assign({}, filtro));
      fecharPop();
    });

    col2.appendChild(deLbl);
    col2.appendChild(inDe);
    col2.appendChild(ateLbl);
    col2.appendChild(inAte);
    col2.appendChild(btnApply);

    pop.appendChild(col1); pop.appendChild(col2);
    group.appendChild(pop);
    container.appendChild(group);

    function abrirPop() { pop.classList.add('show'); trigger.classList.add('open'); }
    function fecharPop() { pop.classList.remove('show'); trigger.classList.remove('open'); }

    trigger.addEventListener('click', function (e) {
      e.stopPropagation();
      if (pop.classList.contains('show')) fecharPop(); else abrirPop();
    });
    // Click fora fecha — MAS ignora cliques do calendário nativo do browser.
    // Quando o usuário escolhe uma data no picker do sistema, alguns navegadores
    // disparam um click com target=body/html. Sem essas guardas, o popover
    // fechava assim que a Bruna clicava na data DE, e ela tinha que reabrir.
    document.addEventListener('click', function (e) {
      if (group.contains(e.target)) return;
      // Enquanto um input date do widget tiver o foco, o picker pode estar aberto
      if (document.activeElement === inDe || document.activeElement === inAte) return;
      // Cliques que vieram do picker nativo geralmente têm target = body/html
      if (e.target === document.body || e.target === document.documentElement) return;
      fecharPop();
    });
    // ESC fecha
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') fecharPop();
    });

    // Boot: dispara o filtro inicial pra tela já filtrar de cara
    setTimeout(function () { onChange(Object.assign({}, filtro)); }, 0);

    return {
      getFiltro: function () { return Object.assign({}, filtro); },
      destroy: function () { while (container.firstChild) container.removeChild(container.firstChild); },
    };
  }

  /** Helper de checagem: dado uma data ISO e { de, ate }, retorna se cai no range. */
  function dataNoIntervalo(dataIso, filtro) {
    if (!filtro) return true;
    var s = String(dataIso || '').substring(0, 10);
    if (!filtro.de && !filtro.ate) return true;
    if (filtro.de && s < filtro.de) return false;
    if (filtro.ate && s > filtro.ate) return false;
    return true;
  }

  global.Op.dateFilter = { setup: setup, dataNoIntervalo: dataNoIntervalo, PRESETS: PRESETS };
})(window);
