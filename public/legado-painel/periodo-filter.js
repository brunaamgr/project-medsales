// periodo-filter.js
//
// Datepicker custom reutilizavel entre os dashboards. Replica o layout do
// painel-operacao: botao com rotulo + popup com 4 presets a esquerda
// (Todos, Este mes, Mes passado, Trimestre) e DE/ATE + APLICAR a direita.
//
// Uso basico:
//
//   <head>
//     <link rel="stylesheet" href="shared/periodo-filter.css?v=1">
//     <script src="shared/periodo-filter.js?v=1" defer></script>
//   </head>
//   <body>
//     <div id="meuFiltro"></div>
//     <script>
//       document.addEventListener('DOMContentLoaded', () => {
//         PeriodoFilter.setup({
//           mount: '#meuFiltro',
//           default: 'mes_atual',
//           onChange: (ini, fim) => { renderAll(); }
//         });
//       });
//     </script>
//
// API publica (depois do setup):
//   PeriodoFilter.ini()          -> "YYYY-MM-DD" ou null
//   PeriodoFilter.fim()          -> "YYYY-MM-DD" ou null
//   PeriodoFilter.contains(iso)  -> boolean (true se dentro do range)
//   PeriodoFilter.monthKey()     -> "YYYY-MM" se o range cobre exatamente 1
//                                   mes inteiro, senao null
//   PeriodoFilter.label()        -> rotulo amigavel atual
(function (global) {
  'use strict';

  function iso(d) {
    return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`;
  }
  function fmtDiaBR(s) {
    if (!s) return '';
    const p = s.split('-');
    return `${p[2]}/${p[1]}/${p[0]}`;
  }

  const PRESETS = [
    { key: 'hoje',        label: 'Hoje' },
    { key: 'esta_semana', label: 'Esta semana' },
    { key: 'mes_atual',   label: 'Este mês' },
    { key: 'mes_passado', label: 'Mês passado' },
    { key: 'trimestre',   label: 'Este trimestre' },
    { key: 'todos',       label: 'Período total' },
  ];

  function rangeFromPreset(preset) {
    const h = new Date();
    const y = h.getFullYear(), m = h.getMonth();
    switch (preset) {
      case 'hoje': {
        const t = iso(h);
        return { ini: t, fim: t, label: 'Hoje' };
      }
      case 'esta_semana': {
        // Semana atual, de segunda a domingo (semana comercial).
        const dow = h.getDay(); // 0=domingo ... 6=sabado
        const diffSeg = (dow === 0 ? -6 : 1 - dow);
        const seg = new Date(y, m, h.getDate() + diffSeg);
        const dom = new Date(y, m, h.getDate() + diffSeg + 6);
        return { ini: iso(seg), fim: iso(dom), label: 'Esta semana' };
      }
      case 'mes_atual':
        return { ini: iso(new Date(y, m, 1)), fim: iso(new Date(y, m+1, 0)), label: 'Este mês' };
      case 'mes_passado':
        return { ini: iso(new Date(y, m-1, 1)), fim: iso(new Date(y, m, 0)), label: 'Mês passado' };
      case 'trimestre': {
        // ultimos 3 meses: mes atual + 2 anteriores (ex: out => ago, set, out)
        return { ini: iso(new Date(y, m-2, 1)), fim: iso(new Date(y, m+1, 0)), label: 'Este trimestre' };
      }
      case 'todos':
        return { ini: null, fim: null, label: 'Período total' };
      default:
        return { ini: null, fim: null, label: 'Período total' };
    }
  }

  // Instancia unica por pagina (nao faz sentido ter varias no mesmo dash).
  let _state = null;

  // Monta a arvore DOM do filtro sem usar innerHTML (templating 100% createElement).
  function _render(mount) {
    const el = typeof mount === 'string' ? document.querySelector(mount) : mount;
    if (!el) return null;
    while (el.firstChild) el.removeChild(el.firstChild);

    const wrap = document.createElement('div');
    wrap.className = 'pf-wrap';

    // Botao principal
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pf-btn';
    btn.setAttribute('data-pf', 'btn');
    const lblSpan = document.createElement('span');
    lblSpan.setAttribute('data-pf', 'label');
    lblSpan.textContent = 'Este mês';
    btn.appendChild(lblSpan);
    const caret = document.createElement('span');
    caret.className = 'pf-caret';
    caret.textContent = '▾';
    btn.appendChild(caret);
    wrap.appendChild(btn);

    // Popup
    const pop = document.createElement('div');
    pop.className = 'pf-pop';
    pop.setAttribute('data-pf', 'pop');
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-hidden', 'true');

    const presetsUl = document.createElement('ul');
    presetsUl.className = 'pf-presets';
    presetsUl.setAttribute('data-pf', 'presets');
    PRESETS.forEach(p => {
      const li = document.createElement('li');
      li.setAttribute('data-preset', p.key);
      li.textContent = p.label;
      presetsUl.appendChild(li);
    });
    pop.appendChild(presetsUl);

    const dates = document.createElement('div');
    dates.className = 'pf-dates';
    const mkField = (lblTxt, pfKey) => {
      const f = document.createElement('div');
      f.className = 'pf-field';
      const lb = document.createElement('label');
      lb.textContent = lblTxt;
      const inp = document.createElement('input');
      inp.type = 'date';
      inp.setAttribute('data-pf', pfKey);
      f.appendChild(lb);
      f.appendChild(inp);
      return f;
    };
    dates.appendChild(mkField('DE', 'de'));
    dates.appendChild(mkField('ATÉ', 'ate'));
    const aplicarBtn = document.createElement('button');
    aplicarBtn.type = 'button';
    aplicarBtn.className = 'pf-aplicar';
    aplicarBtn.setAttribute('data-pf', 'aplicar');
    aplicarBtn.textContent = 'APLICAR';
    dates.appendChild(aplicarBtn);
    pop.appendChild(dates);

    wrap.appendChild(pop);
    el.appendChild(wrap);
    return wrap;
  }

  function _apply(ini, fim, label, presetKey) {
    _state.ini = ini;
    _state.fim = fim;
    _state.label = label;
    _state.presetAtivo = presetKey || '';
    _state.wrap.querySelector('[data-pf="label"]').textContent = label;
    _state.wrap.querySelector('[data-pf="de"]').value = ini || '';
    _state.wrap.querySelector('[data-pf="ate"]').value = fim || '';
    _state.wrap.querySelectorAll('[data-pf="presets"] li').forEach(li => {
      li.classList.toggle('active', li.dataset.preset === presetKey);
    });
    if (typeof _state.onChange === 'function') {
      try { _state.onChange(ini, fim); } catch (e) { console.error('[PeriodoFilter] onChange falhou:', e); }
    }
  }

  function setup(opts) {
    opts = opts || {};
    const wrap = _render(opts.mount || '#periodo');
    if (!wrap) return;
    _state = { wrap, onChange: opts.onChange, ini: null, fim: null, label: 'Período total', presetAtivo: '' };

    const defKey = opts.default || 'mes_atual';
    const def = rangeFromPreset(defKey);
    _apply(def.ini, def.fim, def.label, defKey);

    const btn = wrap.querySelector('[data-pf="btn"]');
    const pop = wrap.querySelector('[data-pf="pop"]');
    btn.addEventListener('click', (e) => { e.stopPropagation(); pop.classList.toggle('open'); });
    document.addEventListener('click', (e) => { if (!wrap.contains(e.target)) pop.classList.remove('open'); });
    wrap.querySelectorAll('[data-pf="presets"] li').forEach(li => {
      li.addEventListener('click', () => {
        const r = rangeFromPreset(li.dataset.preset);
        _apply(r.ini, r.fim, r.label, li.dataset.preset);
        pop.classList.remove('open');
      });
    });
    wrap.querySelector('[data-pf="aplicar"]').addEventListener('click', () => {
      const de = wrap.querySelector('[data-pf="de"]').value || null;
      const ate = wrap.querySelector('[data-pf="ate"]').value || null;
      if (de && ate && de > ate) { alert('Data inicial maior que a final.'); return; }
      _apply(de, ate, (de && ate) ? `${fmtDiaBR(de)} : ${fmtDiaBR(ate)}` : 'Período total', '');
      pop.classList.remove('open');
    });
  }

  function contains(dataIso) {
    if (!_state || !_state.ini || !_state.fim) return true;
    if (!dataIso) return false;
    const d = String(dataIso).substring(0, 10);
    return d >= _state.ini && d <= _state.fim;
  }
  function ini()  { return _state ? _state.ini  : null; }
  function fim()  { return _state ? _state.fim  : null; }
  function label() { return _state ? _state.label : 'Período total'; }
  function monthKey() {
    if (!_state || !_state.ini || !_state.fim) return null;
    const a = _state.ini.substring(0, 7);
    const b = _state.fim.substring(0, 7);
    if (a !== b) return null;
    const [y, m] = a.split('-').map(Number);
    const diaIni = Number(_state.ini.substring(8, 10));
    const diaFim = Number(_state.fim.substring(8, 10));
    const ultDia = new Date(y, m, 0).getDate();
    return (diaIni === 1 && diaFim === ultDia) ? a : null;
  }

  global.PeriodoFilter = { setup, contains, ini, fim, label, monthKey };
})(window);
