/* shared/edit-modal.js — Modal de edição genérico (Op.editModal).
 * Para CONFIRMAÇÃO simples use o Op.confirmar que já existe no operacao.js.
 *
 * Uso:
 *   Op.editModal.open({
 *     titulo:'Editar despesa', subtitulo:'Fulano · R$ 100',
 *     campos:[
 *       {id:'valor', label:'Valor (R$)', tipo:'number', step:'0.01', value:100},
 *       {id:'mes',   label:'Competência', tipo:'month', value:'2026-08'},
 *       {id:'forma', label:'Forma', tipo:'select', options:[['Pix','Pix'],['Crédito','Crédito']], value:'Pix'},
 *       {id:'obs',   label:'Descrição', tipo:'textarea', full:true},
 *     ],
 *     onOpen:function(inputs){ ... wiring entre campos ... },
 *     onConfirm:async function(vals, inputs){ ...; return false; // p/ manter aberto },
 *     onDelete:async function(){ ...; return false; // p/ manter aberto },
 *   });
 */
(function (global) {
  var Op = global.Op = global.Op || {};
  var _cssInjetado = false, _ov = null;

  function _injetarCSS() {
    if (_cssInjetado) return; _cssInjetado = true;
    var css = [
      '.opem-ov{position:fixed;inset:0;background:rgba(30,58,138,.5);display:none;align-items:center;justify-content:center;z-index:300;padding:20px}',
      '.opem-ov.show{display:flex}',
      '.opem-card{background:#fff;border:1px solid var(--gold-dark);border-radius:14px;padding:24px;max-width:560px;width:100%;max-height:90vh;overflow-y:auto}',
      '.opem-card h3{font-size:18px;color:#1e293b;font-weight:600;margin:0 0 6px}',
      '.opem-sub{font-size:13px;color:var(--muted);margin:0 0 18px}',
      '.opem-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}',
      '.opem-f{display:flex;flex-direction:column}',
      '.opem-f.full{grid-column:1 / -1}',
      '.opem-f label{font-size:11px;text-transform:uppercase;letter-spacing:.12em;color:var(--gold);font-weight:600;margin-bottom:5px}',
      '.opem-f input,.opem-f select,.opem-f textarea{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid var(--card-border);border-radius:8px;font-family:inherit;font-size:14px;background:#fff;color:#1e293b;color-scheme:light}',
      '.opem-f textarea{min-height:70px;resize:vertical}',
      '.opem-hint{font-size:11px;color:var(--muted);margin-top:4px}',
      '.opem-actions{display:flex;gap:10px;margin-top:20px;justify-content:flex-end;align-items:center}',
      '.opem-actions button{padding:10px 16px;border-radius:8px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;border:0;letter-spacing:.04em;text-transform:uppercase}',
      '.opem-cancel{background:transparent;color:#1e293b;border:1px solid var(--card-border) !important}',
      '.opem-ok{background:#1e293b;color:#fff}',
      '.opem-del{background:var(--danger);color:#fff;margin-right:auto}'
    ].join('');
    var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
  }

  function _garantir() {
    if (_ov) return _ov;
    _injetarCSS();
    _ov = document.createElement('div'); _ov.className = 'opem-ov';
    var card = document.createElement('div'); card.className = 'opem-card'; _ov.appendChild(card);
    _ov.addEventListener('click', function (e) { if (e.target === _ov) fechar(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && _ov.classList.contains('show')) fechar(); });
    document.body.appendChild(_ov);
    return _ov;
  }
  function fechar() { if (_ov) _ov.classList.remove('show'); }

  function open(opts) {
    opts = opts || {};
    var ov = _garantir(); var card = ov.firstChild;
    while (card.firstChild) card.removeChild(card.firstChild);

    var h = document.createElement('h3'); h.textContent = opts.titulo || 'Editar'; card.appendChild(h);
    if (opts.subtitulo) { var s = document.createElement('p'); s.className = 'opem-sub'; s.textContent = opts.subtitulo; card.appendChild(s); }

    var grid = document.createElement('div'); grid.className = 'opem-grid'; card.appendChild(grid);
    var inputs = {};
    (opts.campos || []).forEach(function (c) {
      var f = document.createElement('div'); f.className = 'opem-f' + (c.full ? ' full' : '');
      var l = document.createElement('label'); l.textContent = c.label || ''; f.appendChild(l);
      var el;
      if (c.tipo === 'select') {
        el = document.createElement('select');
        (c.options || []).forEach(function (o) {
          var val, txt;
          if (Array.isArray(o)) { val = o[0]; txt = o[1]; }
          else if (o && typeof o === 'object') { val = o.value; txt = o.label; }
          else { val = o; txt = o; }
          el.appendChild(new Option(txt, val));
        });
      } else if (c.tipo === 'textarea') {
        el = document.createElement('textarea'); if (c.placeholder) el.placeholder = c.placeholder;
      } else {
        el = document.createElement('input');
        el.type = (c.tipo === 'month' ? 'month' : (c.tipo || 'text'));
        if (c.placeholder) el.placeholder = c.placeholder;
        if (c.step) el.step = c.step;
        if (c.min != null) el.min = c.min;
      }
      if (c.value != null) el.value = c.value;
      f.appendChild(el);
      if (c.hint) { var hh = document.createElement('div'); hh.className = 'opem-hint'; hh.textContent = c.hint; f.appendChild(hh); }
      grid.appendChild(f); inputs[c.id] = el;
    });

    var actions = document.createElement('div'); actions.className = 'opem-actions';
    if (opts.onDelete) {
      var bd = document.createElement('button'); bd.type = 'button'; bd.className = 'opem-del'; bd.textContent = opts.deleteLabel || 'Excluir';
      bd.addEventListener('click', async function () {
        bd.disabled = true;
        try { var r = await opts.onDelete(); if (r !== false) fechar(); }
        finally { bd.disabled = false; }
      });
      actions.appendChild(bd);
    }
    var bc = document.createElement('button'); bc.type = 'button'; bc.className = 'opem-cancel'; bc.textContent = opts.cancelLabel || 'Cancelar';
    bc.addEventListener('click', fechar); actions.appendChild(bc);
    var bo = document.createElement('button'); bo.type = 'button'; bo.className = 'opem-ok'; bo.textContent = opts.confirmLabel || 'Salvar';
    bo.addEventListener('click', async function () {
      var vals = {}; Object.keys(inputs).forEach(function (k) { vals[k] = inputs[k].value; });
      bo.disabled = true; var orig = bo.textContent; bo.textContent = 'Salvando…';
      try { var r = opts.onConfirm ? await opts.onConfirm(vals, inputs) : true; if (r !== false) fechar(); }
      catch (e) { if (Op.toast) Op.toast('Erro: ' + (e.message || e), 'erro'); }
      finally { bo.disabled = false; bo.textContent = orig; }
    });
    actions.appendChild(bo); card.appendChild(actions);

    if (opts.onOpen) opts.onOpen(inputs);
    ov.classList.add('show');
    return { inputs: inputs, close: fechar };
  }

  Op.editModal = { open: open, close: fechar };
})(typeof window !== 'undefined' ? window : this);
