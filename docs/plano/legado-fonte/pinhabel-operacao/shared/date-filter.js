/* shared/date-filter.js — Seletor de período reutilizável (Op.dateFilter).
 * Popover com presets (Todos/Hoje/Ontem/Este mês/Mês passado/Personalizado)
 * + De/Até. Injeta o próprio CSS (navy Pinhabel). Não usa innerHTML.
 *
 * Uso:
 *   var df = Op.dateFilter.setup({
 *     container: elOuId, defaultPreset: 'este_mes',
 *     onChange: function (f) {  //  f = {de:'YYYY-MM-DD'|'', ate, preset}
 *       render();  // filtra sua lista usando Op.dateFilter.dataNoIntervalo(iso, df.getFiltro())
 *     }
 *   });
 */
(function (global) {
  var Op = global.Op = global.Op || {};
  var _cssInjetado = false;

  function _iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function _fmtBR(iso) { var m = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})/); return m ? (m[3] + '/' + m[2] + '/' + m[1]) : ''; }

  function _rangePreset(p) {
    var h = new Date();
    if (p === 'todos') return { de: '', ate: '' };
    if (p === 'hoje') { var i = _iso(h); return { de: i, ate: i }; }
    if (p === 'ontem') { var o = new Date(h); o.setDate(o.getDate() - 1); var j = _iso(o); return { de: j, ate: j }; }
    if (p === 'este_mes') return { de: _iso(new Date(h.getFullYear(), h.getMonth(), 1)), ate: _iso(new Date(h.getFullYear(), h.getMonth() + 1, 0)) };
    if (p === 'mes_passado') return { de: _iso(new Date(h.getFullYear(), h.getMonth() - 1, 1)), ate: _iso(new Date(h.getFullYear(), h.getMonth(), 0)) };
    return null; // personalizado
  }

  function _labelDoFiltro(f) {
    if (!f.de && !f.ate) return 'Todo o período';
    if (f.preset === 'este_mes') return 'Este mês';
    if (f.preset === 'mes_passado') return 'Mês passado';
    if (f.de && f.ate && f.de === f.ate) return _fmtBR(f.de);
    if (f.de && f.ate) return _fmtBR(f.de) + ' – ' + _fmtBR(f.ate);
    if (f.de) return 'A partir de ' + _fmtBR(f.de);
    return 'Até ' + _fmtBR(f.ate);
  }

  var _calSvg = "data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='15' height='15' viewBox='0 0 24 24' fill='none' stroke='%232563eb' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'><rect x='3' y='4' width='18' height='18' rx='2'/><line x1='16' y1='2' x2='16' y2='6'/><line x1='8' y1='2' x2='8' y2='6'/><line x1='3' y1='10' x2='21' y2='10'/></svg>";

  function _injetarCSS() {
    if (_cssInjetado) return; _cssInjetado = true;
    var css = [
      '.opdf{position:relative;display:inline-block}',
      '.opdf-btn{display:inline-flex;align-items:center;gap:8px;background:#fff;border:1px solid var(--card-border);border-radius:10px;padding:9px 14px;font-family:inherit;font-size:13px;color:#1e293b;cursor:pointer;transition:border-color .12s}',
      '.opdf-btn:hover{border-color:var(--gold)}',
      '.opdf-cal{width:15px;height:15px;flex-shrink:0}',
      '.opdf-seta{color:var(--muted);font-size:9px}',
      '.opdf-pop{display:none;position:absolute;top:calc(100% + 6px);left:0;background:#fff;border:1px solid var(--card-border);border-radius:12px;box-shadow:0 8px 24px rgba(30,41,59,.10);z-index:60;overflow:hidden}',
      '.opdf-pop.open{display:flex}',
      '.opdf-presets{display:flex;flex-direction:column;padding:8px;gap:2px;border-right:1px solid var(--card-border);min-width:150px}',
      '.opdf-presets button{position:relative;text-align:left;background:transparent;border:0;padding:10px 14px 10px 18px;border-radius:8px;font-family:inherit;font-size:14px;color:#334155;cursor:pointer;white-space:nowrap;transition:background .1s}',
      '.opdf-presets button:hover{background:rgba(37,99,235,.06)}',
      '.opdf-presets button.ativo{color:var(--gold-dark);font-weight:600}',
      '.opdf-presets button.ativo::before{content:"";position:absolute;left:6px;top:9px;bottom:9px;width:3px;border-radius:2px;background:var(--gold)}',
      '.opdf-custom{padding:14px;display:flex;flex-direction:column;gap:10px;min-width:190px}',
      '.opdf-custom label{font-size:10px;text-transform:uppercase;letter-spacing:.12em;color:var(--gold);font-weight:600;display:block;margin-bottom:4px}',
      '.opdf-custom input[type=date]{width:100%;box-sizing:border-box;padding:9px 12px;border:1px solid var(--card-border);border-radius:8px;font-family:inherit;font-size:13px;color:#1e293b;color-scheme:light;accent-color:var(--gold)}',
      '.opdf-aplicar{margin-top:2px;background:var(--gold);color:#fff;border:0;border-radius:8px;padding:10px;font-family:inherit;font-size:12px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;cursor:pointer}',
      '.opdf-aplicar:hover{background:var(--gold-dark)}'
    ].join('');
    var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
  }

  function setup(opts) {
    opts = opts || {};
    _injetarCSS();
    var container = typeof opts.container === 'string' ? document.getElementById(opts.container) : opts.container;
    var onChange = opts.onChange || function () {};
    var preset = opts.defaultPreset || 'todos';

    var filtro = { de: '', ate: '', preset: preset };
    var r0 = _rangePreset(preset); if (r0) { filtro.de = r0.de; filtro.ate = r0.ate; }

    var wrap = document.createElement('div'); wrap.className = 'opdf';
    var btn = document.createElement('button'); btn.type = 'button'; btn.className = 'opdf-btn';
    var img = document.createElement('img'); img.className = 'opdf-cal'; img.src = _calSvg; img.alt = '';
    var lbl = document.createElement('span'); lbl.className = 'opdf-lbl';
    var seta = document.createElement('span'); seta.className = 'opdf-seta'; seta.textContent = '▼';
    btn.appendChild(img); btn.appendChild(lbl); btn.appendChild(seta);

    var pop = document.createElement('div'); pop.className = 'opdf-pop';
    var presetsBox = document.createElement('div'); presetsBox.className = 'opdf-presets';
    var PRESETS = [['todos', 'Todo o período'], ['hoje', 'Hoje'], ['ontem', 'Ontem'], ['este_mes', 'Este mês'], ['mes_passado', 'Mês passado'], ['personalizado', 'Personalizado']];
    var presetBtns = {};
    PRESETS.forEach(function (p) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = p[1];
      b.addEventListener('click', function () { aplicaPreset(p[0]); });
      presetsBox.appendChild(b); presetBtns[p[0]] = b;
    });

    var custom = document.createElement('div'); custom.className = 'opdf-custom';
    function campoData(txt) {
      var w = document.createElement('div');
      var l = document.createElement('label'); l.textContent = txt;
      var inp = document.createElement('input'); inp.type = 'date';
      w.appendChild(l); w.appendChild(inp); return { w: w, inp: inp };
    }
    var cDe = campoData('De'), cAte = campoData('Até');
    var aplicar = document.createElement('button'); aplicar.type = 'button'; aplicar.className = 'opdf-aplicar'; aplicar.textContent = 'Aplicar';
    custom.appendChild(cDe.w); custom.appendChild(cAte.w); custom.appendChild(aplicar);

    pop.appendChild(presetsBox); pop.appendChild(custom);
    wrap.appendChild(btn); wrap.appendChild(pop);
    container.appendChild(wrap);

    function marcarPresetAtivo() { Object.keys(presetBtns).forEach(function (k) { presetBtns[k].classList.toggle('ativo', k === filtro.preset); }); }
    function atualizarLabel() { lbl.textContent = _labelDoFiltro(filtro); marcarPresetAtivo(); }
    function abrir() { pop.classList.add('open'); cDe.inp.value = filtro.de; cAte.inp.value = filtro.ate; }
    function fechar() { pop.classList.remove('open'); }
    function emitir() { atualizarLabel(); onChange({ de: filtro.de, ate: filtro.ate, preset: filtro.preset }); }

    function aplicaPreset(p) {
      if (p === 'personalizado') { filtro.preset = 'personalizado'; marcarPresetAtivo(); return; }
      var rr = _rangePreset(p); filtro.preset = p; filtro.de = rr.de; filtro.ate = rr.ate;
      emitir(); fechar();
    }
    aplicar.addEventListener('click', function () {
      filtro.preset = 'personalizado'; filtro.de = cDe.inp.value; filtro.ate = cAte.inp.value; emitir(); fechar();
    });
    btn.addEventListener('click', function (e) { e.stopPropagation(); if (pop.classList.contains('open')) fechar(); else abrir(); });

    // Fecha ao clicar fora — MAS nunca quando o foco está num input de data (senão
    // o calendário nativo fecha o popover ao clicar num dia). Bug conhecido.
    document.addEventListener('click', function (e) {
      if (wrap.contains(e.target)) return;
      if (document.activeElement === cDe.inp || document.activeElement === cAte.inp) return;
      if (e.target === document.body || e.target === document.documentElement) return;
      fechar();
    });

    atualizarLabel();
    return {
      getFiltro: function () { return { de: filtro.de, ate: filtro.ate, preset: filtro.preset }; },
      setPreset: function (p) { aplicaPreset(p); },
      el: wrap
    };
  }

  function dataNoIntervalo(dataIso, f) {
    if (!f) return true;
    if (f.de && (!dataIso || dataIso < f.de)) return false;
    if (f.ate && (!dataIso || dataIso > f.ate)) return false;
    return true;
  }

  Op.dateFilter = { setup: setup, dataNoIntervalo: dataNoIntervalo };
})(typeof window !== 'undefined' ? window : this);
