/* shared/searchable-select.js — select com BUSCA (Op.searchableSelect).
 * OPT-IN: use só nos dropdowns grandes (ex.: subcategorias). Os selects normais
 * continuam com o custom-select.js. Mantém o <select> nativo escondido (preserva
 * submit/validação). Busca ignora acento/caixa (usa Op.normalizar).
 * Suporta option.dataset.hint (texto secundário cinza). Não usa innerHTML.
 *
 * Uso: Op.searchableSelect(selectEl, {placeholder:'Selecionar…', searchPlaceholder:'Buscar…'});
 */
(function (global) {
  var Op = global.Op = global.Op || {};
  var _css = false;

  function norm(s) { return (Op && Op.normalizar) ? Op.normalizar(s) : String(s || '').toLowerCase(); }

  function _injetar() {
    if (_css) return; _css = true;
    var css = [
      '.opss{position:relative;width:100%}',
      '.opss-trigger{width:100%;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:8px;background:#fff;border:1px solid var(--card-border);border-radius:10px;padding:11px 14px;font-family:inherit;font-size:14px;color:#1e293b;cursor:pointer;text-align:left;transition:border-color .12s,box-shadow .12s}',
      '.opss-trigger:hover{border-color:var(--gold)}',
      '.opss:focus-within .opss-trigger,.opss-trigger.aberto{border-color:var(--gold);box-shadow:0 0 0 3px rgba(37,99,235,.10)}',
      '.opss-trigger.placeholder{color:#94a3b8}',
      /* rótulo numa linha só — nome longo vira reticências, nunca quebra */
      '.opss-lbl{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
      '.opss-seta{width:10px;height:6px;flex-shrink:0;border-left:5px solid transparent;border-right:5px solid transparent;border-top:6px solid #9aa8c0;transition:transform .15s}',
      '.opss-trigger.aberto .opss-seta{transform:rotate(180deg)}',
      '.opss-pop{display:none;position:absolute;top:calc(100% + 5px);left:0;right:0;background:#fff;border:1px solid var(--card-border);border-radius:11px;box-shadow:0 10px 28px rgba(30,41,59,.10);z-index:80;overflow:hidden}',
      '.opss-pop.open{display:block}',
      '.opss-search{width:100%;box-sizing:border-box;border:0;border-bottom:1px solid var(--card-border);padding:11px 14px;font-family:inherit;font-size:13px;color:#1e293b;outline:none}',
      '.opss-search::placeholder{color:#c4c4c4}',
      '.opss-list{max-height:260px;overflow-y:auto;padding:5px}',
      '.opss-item{padding:9px 11px;border-radius:7px;cursor:pointer;font-size:13px;color:#334155;display:flex;flex-direction:column;gap:1px}',
      '.opss-item:hover{background:rgba(37,99,235,.06)}',
      '.opss-item.selected{background:rgba(37,99,235,.10);color:var(--gold-dark);font-weight:600}',
      '.opss-ihint{font-size:11px;color:var(--muted);font-weight:400}',
      '.opss-vazio{padding:14px;text-align:center;color:var(--muted);font-size:12px}'
    ].join('');
    var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
  }

  function enhance(sel, opts) {
    opts = opts || {};
    _injetar();
    if (sel.dataset.opssOn) return; sel.dataset.opssOn = '1';
    sel.style.display = 'none';

    var wrap = document.createElement('div'); wrap.className = 'opss';
    var trig = document.createElement('button'); trig.type = 'button'; trig.className = 'opss-trigger';
    var lbl = document.createElement('span'); lbl.className = 'opss-lbl';
    var seta = document.createElement('span'); seta.className = 'opss-seta';
    trig.appendChild(lbl); trig.appendChild(seta);

    var pop = document.createElement('div'); pop.className = 'opss-pop';
    var search = document.createElement('input'); search.className = 'opss-search'; search.type = 'text'; search.placeholder = opts.searchPlaceholder || 'Buscar…';
    var list = document.createElement('div'); list.className = 'opss-list';
    pop.appendChild(search); pop.appendChild(list);

    wrap.appendChild(trig); wrap.appendChild(pop);
    sel.parentNode.insertBefore(wrap, sel.nextSibling);

    function opcoes() { return Array.prototype.slice.call(sel.options); }
    function hintDe(o) { return (o.dataset && o.dataset.hint) ? o.dataset.hint : ''; }

    function atualizarLabel() {
      var o = sel.options[sel.selectedIndex];
      var vazio = (!o || o.value === '');
      lbl.textContent = (o && o.textContent) ? o.textContent : (opts.placeholder || 'Selecionar…');
      trig.classList.toggle('placeholder', vazio);
    }

    function render(filtro) {
      while (list.firstChild) list.removeChild(list.firstChild);
      var f = norm(filtro); var algum = false;
      opcoes().forEach(function (o) {
        if (o.value === '' && o.disabled) return;
        var hint = hintDe(o);
        if (f && norm(o.textContent + ' ' + hint).indexOf(f) < 0) return;
        algum = true;
        var it = document.createElement('div'); it.className = 'opss-item' + (o.selected ? ' selected' : '');
        var t = document.createElement('span'); t.textContent = o.textContent; it.appendChild(t);
        if (hint) { var hh = document.createElement('span'); hh.className = 'opss-ihint'; hh.textContent = hint; it.appendChild(hh); }
        it.addEventListener('click', function () {
          sel.value = o.value;
          sel.dispatchEvent(new Event('change', { bubbles: true }));
          atualizarLabel(); fechar();
        });
        list.appendChild(it);
      });
      if (!algum) { var v = document.createElement('div'); v.className = 'opss-vazio'; v.textContent = 'Nada encontrado'; list.appendChild(v); }
    }

    function abrir() { pop.classList.add('open'); trig.classList.add('aberto'); search.value = ''; render(''); setTimeout(function () { search.focus(); }, 20); }
    function fechar() { pop.classList.remove('open'); trig.classList.remove('aberto'); }

    trig.addEventListener('click', function (e) { e.stopPropagation(); if (pop.classList.contains('open')) fechar(); else abrir(); });
    search.addEventListener('input', function () { render(search.value); });
    document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) fechar(); });
    sel.addEventListener('change', atualizarLabel);

    // options são populadas dinamicamente às vezes — reflete quando mudarem
    var obs = new MutationObserver(function () { atualizarLabel(); if (pop.classList.contains('open')) render(search.value); });
    obs.observe(sel, { childList: true });

    atualizarLabel();
    return { refresh: atualizarLabel };
  }

  Op.searchableSelect = enhance;
})(typeof window !== 'undefined' ? window : this);
