/* shared/time-picker.js, seletor de hora customizado (Op.timePicker).
 * Mesmo visual navy do date-picker: troca o dropdown nativo do <input type="time">
 * por um popover de duas colunas (hora / minuto). O <input> nativo fica escondido,
 * guarda "HH:MM", o form continua lendo input.value, e dispara 'change' ao escolher.
 * Enhance OPT-IN: só pega <input type="time" data-tp>, pra não mexer nas outras telas.
 * Não usa innerHTML.
 */
(function (global) {
  var Op = global.Op = global.Op || {};
  var _css = false, _abertos = [];

  function pad(n) { return String(n).padStart(2, '0'); }
  function parseHM(s) {
    var m = String(s || '').match(/^(\d{1,2}):(\d{2})/);
    if (!m) return null;
    var h = +m[1], mi = +m[2];
    if (h > 23 || mi > 59) return null;
    return { h: h, m: mi };
  }

  var _clockSvg = "data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%231e293b' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='12' cy='12' r='9'/%3E%3Cpolyline points='12 7 12 12 15 14'/%3E%3C/svg%3E";

  function injCSS() {
    if (_css) return; _css = true;
    var css = [
      '.optp{position:relative;width:100%}',
      '.optp-trigger{width:100%;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:8px;background:#fff;border:1px solid rgba(37,99,235,.20);border-radius:10px;padding:11px 14px;font-family:inherit;font-size:15px;color:#1e293b;cursor:pointer;text-align:left;transition:border-color .12s,box-shadow .12s}',
      '.optp-trigger:hover{border-color:var(--gold)}',
      '.optp-trigger.aberto{border-color:var(--gold);box-shadow:0 0 0 3px rgba(37,99,235,.12)}',
      '.optp-trigger.vazio{color:#94a3b8}',
      '.optp-ico{width:16px;height:16px;flex-shrink:0}',
      '.optp-pop{position:fixed;background:#fff;border:1px solid var(--card-border);border-radius:16px;box-shadow:0 14px 40px rgba(30,41,59,.16);z-index:400;padding:12px;width:200px;display:none}',
      '.optp-pop.open{display:block}',
      '.optp-cols{display:grid;grid-template-columns:1fr 1fr;gap:8px}',
      '.optp-col{display:flex;flex-direction:column;min-width:0}',
      '.optp-ch{text-align:center;font-size:11px;font-weight:600;color:#94a3b8;padding:0 0 6px}',
      '.optp-list{max-height:208px;overflow-y:auto;display:flex;flex-direction:column;gap:2px;scrollbar-width:thin}',
      '.optp-opt{padding:9px 0;font-size:14px;color:#334155;border:0;background:rgba(37,99,235,.045);border-radius:9px;cursor:pointer;font-family:inherit;text-align:center;transition:background .1s}',
      '.optp-opt:hover{background:rgba(37,99,235,.11)}',
      '.optp-opt.sel{background:var(--gold-dark);color:#fff;font-weight:600}',
      '.optp-opt.sel:hover{background:var(--gold-dark)}',
      '.optp-foot{display:flex;justify-content:space-between;margin-top:10px;padding-top:10px;border-top:1px solid var(--card-border)}',
      '.optp-link{border:0;background:transparent;color:var(--gold-dark);font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;padding:4px 6px;border-radius:6px}',
      '.optp-link:hover{background:rgba(37,99,235,.06)}'
    ].join('');
    var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
  }

  function fecharTodos() { _abertos.forEach(function (f) { f(); }); _abertos = []; }

  function enhance(input) {
    if (!input || input.dataset.tpOn || input.type !== 'time') return;
    injCSS();
    input.dataset.tpOn = '1';
    input.style.display = 'none';
    input.removeAttribute('required'); // valida no form; evita erro de foco em campo oculto

    var wrap = document.createElement('div'); wrap.className = 'optp';
    var trig = document.createElement('button'); trig.type = 'button'; trig.className = 'optp-trigger';
    var lbl = document.createElement('span'); lbl.className = 'optp-lbl';
    var ico = document.createElement('img'); ico.className = 'optp-ico'; ico.src = _clockSvg; ico.alt = '';
    trig.appendChild(lbl); trig.appendChild(ico);
    var pop = document.createElement('div'); pop.className = 'optp-pop';

    input.parentNode.insertBefore(wrap, input.nextSibling);
    wrap.appendChild(input); wrap.appendChild(trig);
    document.body.appendChild(pop); // fixo no body, nunca cortado por modal/popover

    var listaH = null, listaM = null; // refs das colunas (pra marcar/rolar)

    function atualizarTrigger() {
      var v = input.value;
      lbl.textContent = v ? v : 'hh:mm';
      trig.classList.toggle('vazio', !v);
    }
    function commit(h, m) {
      input.value = pad(h) + ':' + pad(m);
      input.dispatchEvent(new Event('change', { bubbles: true }));
      atualizarTrigger(); marcarSel();
    }
    function marcarSel() {
      var cur = parseHM(input.value);
      [[listaH, 'h'], [listaM, 'm']].forEach(function (c) {
        if (!c[0]) return;
        Array.prototype.forEach.call(c[0].children, function (b) {
          var val = +b.dataset.val;
          var on = cur && ((c[1] === 'h' && val === cur.h) || (c[1] === 'm' && val === cur.m));
          b.classList.toggle('sel', !!on);
        });
      });
    }
    function scrollSel() {
      [listaH, listaM].forEach(function (l) {
        if (!l) return;
        var sel = l.querySelector('.optp-opt.sel'); if (!sel) return;
        l.scrollTop += sel.getBoundingClientRect().top - l.getBoundingClientRect().top - l.clientHeight / 2 + sel.offsetHeight / 2;
      });
    }
    function coluna(titulo, n, tipo) {
      var cur = parseHM(input.value);
      var col = document.createElement('div'); col.className = 'optp-col';
      var ch = document.createElement('div'); ch.className = 'optp-ch'; ch.textContent = titulo; col.appendChild(ch);
      var list = document.createElement('div'); list.className = 'optp-list';
      for (var i = 0; i < n; i++) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'optp-opt'; b.textContent = pad(i); b.dataset.val = i;
        if (cur && ((tipo === 'h' && i === cur.h) || (tipo === 'm' && i === cur.m))) b.classList.add('sel');
        (function (val) {
          b.addEventListener('click', function (e) {
            e.stopPropagation();
            var c = parseHM(input.value) || { h: 0, m: 0 };
            if (tipo === 'h') commit(val, c.m); else commit(c.h, val);
          });
        })(i);
        list.appendChild(b);
      }
      col.appendChild(list);
      return { col: col, list: list };
    }
    function montar() {
      while (pop.firstChild) pop.removeChild(pop.firstChild);
      var cols = document.createElement('div'); cols.className = 'optp-cols';
      var ch = coluna('Hora', 24, 'h'); var cm = coluna('Min', 60, 'm');
      listaH = ch.list; listaM = cm.list;
      cols.appendChild(ch.col); cols.appendChild(cm.col); pop.appendChild(cols);
      var foot = document.createElement('div'); foot.className = 'optp-foot';
      var limpar = document.createElement('button'); limpar.type = 'button'; limpar.className = 'optp-link'; limpar.textContent = 'Limpar';
      var agora = document.createElement('button'); agora.type = 'button'; agora.className = 'optp-link'; agora.textContent = 'Agora';
      limpar.addEventListener('click', function (e) {
        e.stopPropagation();
        input.value = ''; input.dispatchEvent(new Event('change', { bubbles: true }));
        atualizarTrigger(); marcarSel();
      });
      agora.addEventListener('click', function (e) {
        e.stopPropagation();
        var d = new Date(); commit(d.getHours(), d.getMinutes()); scrollSel();
      });
      foot.appendChild(limpar); foot.appendChild(agora); pop.appendChild(foot);
    }
    function posicionar() {
      var r = trig.getBoundingClientRect();
      var w = 200, vw = window.innerWidth, vh = window.innerHeight;
      var left = Math.min(r.left, vw - w - 10); if (left < 8) left = 8;
      pop.style.left = left + 'px';
      pop.style.maxHeight = ''; pop.style.overflowY = '';
      var h = pop.offsetHeight || 300;
      var abaixo = vh - r.bottom - 8, acima = r.top - 8, top;
      if (h <= abaixo) top = r.bottom + 6;
      else if (h <= acima) top = r.top - h - 6;
      else if (abaixo >= acima) { top = r.bottom + 6; pop.style.maxHeight = abaixo + 'px'; pop.style.overflowY = 'auto'; }
      else { top = 8; pop.style.maxHeight = acima + 'px'; pop.style.overflowY = 'auto'; }
      if (top < 8) top = 8;
      pop.style.top = top + 'px';
    }
    function abrir() {
      fecharTodos(); montar();
      pop.classList.add('open'); trig.classList.add('aberto');
      posicionar(); scrollSel();
      _abertos.push(fechar);
    }
    function fechar() { pop.classList.remove('open'); trig.classList.remove('aberto'); }

    trig.addEventListener('click', function (e) { e.stopPropagation(); if (pop.classList.contains('open')) fechar(); else abrir(); });
    document.addEventListener('click', function (e) { if (!pop.contains(e.target) && !wrap.contains(e.target)) fechar(); });
    // Fecha ao rolar a PÁGINA, mas não quando a rolagem é dentro do próprio popover
    // (as colunas rolam por dentro). Sem o guard, o scroll das listas fecharia tudo.
    window.addEventListener('scroll', function (e) { if (pop.classList.contains('open') && !pop.contains(e.target)) fechar(); }, true);
    window.addEventListener('resize', function () { if (pop.classList.contains('open')) posicionar(); });
    input.addEventListener('change', atualizarTrigger); // reflete valor setado por código
    input._tpRefresh = atualizarTrigger;

    atualizarTrigger();
  }

  function initAll(root) {
    var els = (root || document).querySelectorAll('input[type="time"][data-tp]');
    Array.prototype.forEach.call(els, enhance);
  }
  function auto() {
    initAll(document);
    if (window.MutationObserver) {
      var obs = new MutationObserver(function (muts) {
        muts.forEach(function (m) {
          Array.prototype.forEach.call(m.addedNodes || [], function (n) {
            if (n.nodeType !== 1) return;
            if (n.tagName === 'INPUT' && n.type === 'time' && n.hasAttribute('data-tp')) enhance(n);
            else if (n.querySelectorAll) initAll(n);
          });
        });
      });
      obs.observe(document.body, { childList: true, subtree: true });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', auto);
  else auto();

  Op.timePicker = { enhance: enhance, initAll: initAll };
})(typeof window !== 'undefined' ? window : this);
