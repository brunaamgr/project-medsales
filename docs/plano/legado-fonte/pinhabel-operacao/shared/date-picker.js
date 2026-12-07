/* shared/date-picker.js, calendário customizado minimalista (Op.datePicker).
 * Substitui o seletor nativo do navegador por um popover na identidade navy
 * Pinhabel (cabeçalho ‹ Mês Ano ›, grade de dias, Limpar / Hoje).
 *
 * Enhance automático de todo <input type="date"> (menos os com data-no-dp).
 * O <input> nativo fica escondido, mas guarda o valor ISO, o código do form
 * continua lendo input.value normalmente, e o 'change' é disparado ao escolher.
 * Não usa innerHTML.
 */
(function (global) {
  var Op = global.Op = global.Op || {};
  var _css = false, _abertos = [];
  var MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
  var MESES_AB = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
  var WD = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S'];

  function pad(n) { return String(n).padStart(2, '0'); }
  function iso(y, m0, d) { return y + '-' + pad(m0 + 1) + '-' + pad(d); }
  function parseIso(s) { var m = String(s || '').match(/^(\d{4})-(\d{2})-(\d{2})/); return m ? { y: +m[1], m0: +m[2] - 1, d: +m[3] } : null; }
  function fmtBR(s) { var p = parseIso(s); return p ? (pad(p.d) + '/' + pad(p.m0 + 1) + '/' + p.y) : ''; }
  // Modo MÊS (input type="month" → valor 'YYYY-MM')
  function parseMes(s) { var m = String(s || '').match(/^(\d{4})-(\d{2})/); return m ? { y: +m[1], m0: +m[2] - 1 } : null; }
  function fmtMesBR(s) { var p = parseMes(s); return p ? (MESES[p.m0].toLowerCase() + ' de ' + p.y) : ''; }
  function isoMes(y, m0) { return y + '-' + pad(m0 + 1); }

  var _calSvg = "data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%231e293b' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='3' y='4' width='18' height='18' rx='2.2'/%3E%3Cline x1='16' y1='2' x2='16' y2='6'/%3E%3Cline x1='8' y1='2' x2='8' y2='6'/%3E%3Cline x1='3' y1='10' x2='21' y2='10'/%3E%3C/svg%3E";

  function injCSS() {
    if (_css) return; _css = true;
    var css = [
      '.opdp{position:relative;width:100%}',
      '.opdp-trigger{width:100%;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:8px;background:#fff;border:1px solid rgba(37,99,235,.20);border-radius:10px;padding:11px 14px;font-family:inherit;font-size:15px;color:#1e293b;cursor:pointer;text-align:left;transition:border-color .12s,box-shadow .12s}',
      '.opdp-trigger:hover{border-color:var(--gold)}',
      '.opdp-trigger.aberto{border-color:var(--gold);box-shadow:0 0 0 3px rgba(37,99,235,.12)}',
      '.opdp-trigger.vazio{color:#94a3b8}',
      '.opdp-ico{width:16px;height:16px;flex-shrink:0}',
      '.opdp-pop{position:fixed;background:#fff;border:1px solid var(--card-border);border-radius:16px;box-shadow:0 14px 40px rgba(30,41,59,.16);z-index:400;padding:14px;width:300px;display:none}',
      '.opdp-pop.open{display:block}',
      '.opdp-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}',
      '.opdp-mes{font-weight:700;font-size:16px;color:#1e293b;font-family:inherit}',
      '.opdp-nav{width:32px;height:32px;border:0;background:transparent;color:var(--gold-dark);border-radius:8px;cursor:pointer;font-size:18px;line-height:1;display:flex;align-items:center;justify-content:center;transition:background .1s}',
      '.opdp-nav:hover{background:rgba(37,99,235,.08)}',
      '.opdp-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:2px}',
      '.opdp-wd{text-align:center;font-size:11px;font-weight:600;color:#94a3b8;padding:6px 0}',
      '.opdp-dia{aspect-ratio:1;display:flex;align-items:center;justify-content:center;font-size:13.5px;color:#1e293b;border:0;background:transparent;border-radius:10px;cursor:pointer;font-family:inherit;transition:background .1s}',
      '.opdp-dia:hover{background:rgba(37,99,235,.08)}',
      '.opdp-dia.fora{color:#cbd5e1}',
      '.opdp-dia.hoje{font-weight:700;color:var(--gold);box-shadow:inset 0 0 0 1.5px var(--gold)}',
      '.opdp-dia.sel{background:var(--gold-dark);color:#fff;font-weight:600;box-shadow:none}',
      '.opdp-dia.sel:hover{background:var(--gold-dark)}',
      '.opdp-mgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}',
      '.opdp-mbtn{padding:15px 0;font-size:14px;color:#334155;border:0;background:rgba(37,99,235,.045);border-radius:12px;cursor:pointer;font-family:inherit;transition:background .1s}',
      '.opdp-mbtn:hover{background:rgba(37,99,235,.11)}',
      '.opdp-mbtn.sel{background:var(--gold-dark);color:#fff;font-weight:600}',
      '.opdp-mbtn.sel:hover{background:var(--gold-dark)}',
      '.opdp-foot{display:flex;justify-content:space-between;margin-top:10px;padding-top:10px;border-top:1px solid var(--card-border)}',
      '.opdp-link{border:0;background:transparent;color:var(--gold-dark);font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;padding:4px 6px;border-radius:6px}',
      '.opdp-link:hover{background:rgba(37,99,235,.06)}'
    ].join('');
    var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
  }

  function fecharTodos() { _abertos.forEach(function (f) { f(); }); _abertos = []; }

  function enhance(input) {
    if (!input || input.dataset.dpOn || (input.type !== 'date' && input.type !== 'month')) return;
    if (input.hasAttribute('data-no-dp')) return;
    var isMonth = input.type === 'month';
    injCSS();
    input.dataset.dpOn = '1';
    input.style.display = 'none';
    input.removeAttribute('required'); // valida manualmente no form; evita erro de foco em campo oculto

    var wrap = document.createElement('div'); wrap.className = 'opdp';
    var trig = document.createElement('button'); trig.type = 'button'; trig.className = 'opdp-trigger';
    var lbl = document.createElement('span'); lbl.className = 'opdp-lbl';
    var ico = document.createElement('img'); ico.className = 'opdp-ico'; ico.src = _calSvg; ico.alt = '';
    trig.appendChild(lbl); trig.appendChild(ico);
    var pop = document.createElement('div'); pop.className = 'opdp-pop';

    input.parentNode.insertBefore(wrap, input.nextSibling);
    wrap.appendChild(input); wrap.appendChild(trig);
    document.body.appendChild(pop); // fixo no body → nunca é cortado por modal/popover

    var hoje = new Date(); var hojeIso = iso(hoje.getFullYear(), hoje.getMonth(), hoje.getDate());
    var view; // {y, m0} do mês exibido

    function atualizarTrigger() {
      var v = input.value;
      lbl.textContent = v ? (isMonth ? fmtMesBR(v) : fmtBR(v)) : (isMonth ? 'mm/aaaa' : 'dd/mm/aaaa');
      trig.classList.toggle('vazio', !v);
    }

    function montar() { if (isMonth) montarMes(); else montarDia(); }

    // ── Grade de MESES (input type="month") ──
    function montarMes() {
      while (pop.firstChild) pop.removeChild(pop.firstChild);
      var head = document.createElement('div'); head.className = 'opdp-head';
      var bp = document.createElement('button'); bp.type = 'button'; bp.className = 'opdp-nav'; bp.textContent = '‹'; bp.setAttribute('aria-label', 'Ano anterior');
      var ano = document.createElement('div'); ano.className = 'opdp-mes'; ano.textContent = view.y;
      var bn = document.createElement('button'); bn.type = 'button'; bn.className = 'opdp-nav'; bn.textContent = '›'; bn.setAttribute('aria-label', 'Próximo ano');
      bp.addEventListener('click', function (e) { e.stopPropagation(); view.y--; montarMes(); });
      bn.addEventListener('click', function (e) { e.stopPropagation(); view.y++; montarMes(); });
      head.appendChild(bp); head.appendChild(ano); head.appendChild(bn); pop.appendChild(head);
      var grid = document.createElement('div'); grid.className = 'opdp-mgrid';
      var sel = parseMes(input.value);
      for (var m = 0; m < 12; m++) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'opdp-mbtn'; b.textContent = MESES_AB[m];
        if (sel && sel.y === view.y && sel.m0 === m) b.classList.add('sel');
        (function (mm) { b.addEventListener('click', function (e) { e.stopPropagation(); escolher(isoMes(view.y, mm)); }); })(m);
        grid.appendChild(b);
      }
      pop.appendChild(grid);
      var foot = document.createElement('div'); foot.className = 'opdp-foot';
      var limpar = document.createElement('button'); limpar.type = 'button'; limpar.className = 'opdp-link'; limpar.textContent = 'Limpar';
      var esteB = document.createElement('button'); esteB.type = 'button'; esteB.className = 'opdp-link'; esteB.textContent = 'Este mês';
      limpar.addEventListener('click', function (e) { e.stopPropagation(); escolher(''); });
      esteB.addEventListener('click', function (e) { e.stopPropagation(); escolher(isoMes(hoje.getFullYear(), hoje.getMonth())); });
      foot.appendChild(limpar); foot.appendChild(esteB); pop.appendChild(foot);
    }

    function montarDia() {
      while (pop.firstChild) pop.removeChild(pop.firstChild);
      // Cabeçalho
      var head = document.createElement('div'); head.className = 'opdp-head';
      var bp = document.createElement('button'); bp.type = 'button'; bp.className = 'opdp-nav'; bp.textContent = '‹'; bp.setAttribute('aria-label', 'Mês anterior');
      var mes = document.createElement('div'); mes.className = 'opdp-mes'; mes.textContent = MESES[view.m0] + ' ' + view.y;
      var bn = document.createElement('button'); bn.type = 'button'; bn.className = 'opdp-nav'; bn.textContent = '›'; bn.setAttribute('aria-label', 'Próximo mês');
      bp.addEventListener('click', function (e) { e.stopPropagation(); view.m0--; if (view.m0 < 0) { view.m0 = 11; view.y--; } montar(); });
      bn.addEventListener('click', function (e) { e.stopPropagation(); view.m0++; if (view.m0 > 11) { view.m0 = 0; view.y++; } montar(); });
      head.appendChild(bp); head.appendChild(mes); head.appendChild(bn); pop.appendChild(head);
      // Grade
      var grid = document.createElement('div'); grid.className = 'opdp-grid';
      WD.forEach(function (w) { var c = document.createElement('div'); c.className = 'opdp-wd'; c.textContent = w; grid.appendChild(c); });
      var primeiro = new Date(view.y, view.m0, 1).getDay();
      var diasMes = new Date(view.y, view.m0 + 1, 0).getDate();
      var total = Math.ceil((primeiro + diasMes) / 7) * 7;
      var sel = input.value;
      for (var i = 0; i < total; i++) {
        var dia = i - primeiro + 1;
        var data = new Date(view.y, view.m0, dia); // normaliza mês anterior/próximo
        var dIso = iso(data.getFullYear(), data.getMonth(), data.getDate());
        var b = document.createElement('button'); b.type = 'button'; b.className = 'opdp-dia';
        b.textContent = data.getDate();
        if (data.getMonth() !== view.m0) b.classList.add('fora');
        if (dIso === hojeIso) b.classList.add('hoje');
        if (sel && dIso === sel) b.classList.add('sel');
        (function (isoDia) { b.addEventListener('click', function (e) { e.stopPropagation(); escolher(isoDia); }); })(dIso);
        grid.appendChild(b);
      }
      pop.appendChild(grid);
      // Rodapé
      var foot = document.createElement('div'); foot.className = 'opdp-foot';
      var limpar = document.createElement('button'); limpar.type = 'button'; limpar.className = 'opdp-link'; limpar.textContent = 'Limpar';
      var hojeB = document.createElement('button'); hojeB.type = 'button'; hojeB.className = 'opdp-link'; hojeB.textContent = 'Hoje';
      limpar.addEventListener('click', function (e) { e.stopPropagation(); escolher(''); });
      hojeB.addEventListener('click', function (e) { e.stopPropagation(); escolher(hojeIso); });
      foot.appendChild(limpar); foot.appendChild(hojeB); pop.appendChild(foot);
    }

    function posicionar() {
      var r = trig.getBoundingClientRect();
      var w = 300, vw = window.innerWidth, vh = window.innerHeight;
      var left = Math.min(r.left, vw - w - 10); if (left < 8) left = 8;
      pop.style.left = left + 'px';
      // reseta limites antes de medir
      pop.style.maxHeight = ''; pop.style.overflowY = '';
      var h = pop.offsetHeight || 380;
      var espacoAbaixo = vh - r.bottom - 8;
      var espacoAcima = r.top - 8;
      var top;
      if (h <= espacoAbaixo) {
        top = r.bottom + 6;              // cabe embaixo (padrão)
      } else if (h <= espacoAcima) {
        top = r.top - h - 6;             // não cabe embaixo, vira pra cima
      } else if (espacoAbaixo >= espacoAcima) {
        top = r.bottom + 6;              // não cabe em lugar nenhum: usa embaixo com rolagem
        pop.style.maxHeight = espacoAbaixo + 'px'; pop.style.overflowY = 'auto';
      } else {
        top = 8;                         // ...ou em cima com rolagem
        pop.style.maxHeight = espacoAcima + 'px'; pop.style.overflowY = 'auto';
      }
      if (top < 8) top = 8;
      pop.style.top = top + 'px';
    }
    function abrir() {
      fecharTodos();
      if (isMonth) { var pm = parseMes(input.value); view = { y: pm ? pm.y : hoje.getFullYear(), m0: 0 }; }
      else { var p = parseIso(input.value); view = p ? { y: p.y, m0: p.m0 } : { y: hoje.getFullYear(), m0: hoje.getMonth() }; }
      montar(); pop.classList.add('open'); trig.classList.add('aberto'); posicionar();
      _abertos.push(fechar);
    }
    function fechar() { pop.classList.remove('open'); trig.classList.remove('aberto'); }
    function escolher(dIso) {
      input.value = dIso;
      input.dispatchEvent(new Event('change', { bubbles: true }));
      atualizarTrigger(); fechar();
    }

    trig.addEventListener('click', function (e) { e.stopPropagation(); if (pop.classList.contains('open')) fechar(); else abrir(); });
    document.addEventListener('click', function (e) { if (!pop.contains(e.target) && !wrap.contains(e.target)) fechar(); });
    window.addEventListener('scroll', function () { if (pop.classList.contains('open')) fechar(); }, true);
    window.addEventListener('resize', function () { if (pop.classList.contains('open')) posicionar(); });
    // Se o form setar o valor por código (default, autofill), reflete no trigger.
    input.addEventListener('change', atualizarTrigger);
    // Refresh manual do rótulo SEM disparar 'change' (evita loop entre campos
    // ligados, ex: "Mês fechado" preenche De/Até). Chamado pelo form após setar .value.
    input._dpRefresh = atualizarTrigger;

    atualizarTrigger();
  }

  function initAll(root) {
    var els = (root || document).querySelectorAll('input[type="date"], input[type="month"]');
    Array.prototype.forEach.call(els, enhance);
  }

  // Auto-enhance: agora + quando novos inputs de data entrarem no DOM (modais).
  function auto() {
    initAll(document);
    if (window.MutationObserver) {
      var obs = new MutationObserver(function (muts) {
        muts.forEach(function (m) {
          Array.prototype.forEach.call(m.addedNodes || [], function (n) {
            if (n.nodeType !== 1) return;
            if (n.tagName === 'INPUT' && (n.type === 'date' || n.type === 'month')) enhance(n);
            else if (n.querySelectorAll) initAll(n);
          });
        });
      });
      obs.observe(document.body, { childList: true, subtree: true });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', auto);
  else auto();

  Op.datePicker = { enhance: enhance, initAll: initAll };
})(typeof window !== 'undefined' ? window : this);
