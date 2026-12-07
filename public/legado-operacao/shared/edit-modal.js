/* ═══════════════════════════════════════════════════════════════════════════
   EDIT-MODAL.JS — modal de edição genérico (substitui prompt/confirm nativos)
   ───────────────────────────────────────────────────────────────────────────
   Uso:
     Op.editModal.open({
       titulo: 'Editar lançamento',
       subtitulo: 'Maria · 12/06/2026',
       campos: [
         { id: 'valor', label: 'Valor (R$)', tipo: 'number', value: r.valor, step: '0.01', min: 0 },
         { id: 'formaPagamento', label: 'Forma de pagamento', tipo: 'select',
           options: ['Pix','Cartão de crédito','Dinheiro'], value: r.formaPagamento },
         { id: 'data', label: 'Data', tipo: 'date', value: r.data },
       ],
       onConfirm: async function(values) {
         // values = { valor: 1500, formaPagamento: 'Pix', data: '2026-06-12' }
         await Op.callApi('atualizarRecebimento', { linha: r.linha, ...values });
       },
     });

     Op.confirmModal.open({
       titulo: 'Excluir lançamento?',
       mensagem: 'Esta ação não pode ser desfeita.',
       confirmLabel: 'Excluir',
       perigo: true,  // bota botão vermelho
       onConfirm: async function() { await Op.callApi('removerRecebimento', { linha: r.linha }); },
     });

   Estilo segue tokens já existentes no form-style.css (paleta terracota).
═══════════════════════════════════════════════════════════════════════════ */
(function (global) {
  'use strict';
  if (!global.Op) global.Op = {};

  function injectStyleOnce() {
    if (document.getElementById('em-styles')) return;
    var st = document.createElement('style'); st.id = 'em-styles';
    st.textContent = [
      '.em-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:center;justify-content:center;z-index:9990;padding:20px;animation:em-fade .15s ease-out}',
      '.em-overlay.em-show{display:flex}',
      '@keyframes em-fade{from{opacity:0}to{opacity:1}}',
      '.em-modal{background:#fff;border:1px solid var(--gold-dark, #7a3f3b);border-radius:14px;padding:28px;max-width:560px;width:100%;max-height:88vh;overflow-y:auto;box-shadow:0 20px 40px rgba(0,0,0,.2);animation:em-slide .2s ease-out}',
      '@keyframes em-slide{from{transform:translateY(-12px);opacity:0}to{transform:translateY(0);opacity:1}}',
      '.em-modal h3{font-family:var(--serif, "Cormorant Garamond", serif);font-size:22px;color:var(--white, #2c2c2c);font-weight:600;margin:0 0 6px;letter-spacing:.005em}',
      '.em-modal .em-sub{font-size:13px;color:var(--muted, #9a9a9a);margin-bottom:22px}',
      '.em-msg{font-size:14px;color:var(--text, #5a5a5a);line-height:1.5;margin-bottom:24px}',
      '.em-field{margin-bottom:18px}',
      '.em-field label{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.14em;color:var(--gold, #9b514c);font-weight:600;margin-bottom:8px}',
      '.em-field input,.em-field select,.em-field textarea{width:100%;background:#fff;border:1px solid var(--card-border, #e6e6e6);border-radius:10px;padding:12px 14px;color:var(--white, #2c2c2c);font-family:inherit;font-size:14px;outline:none;transition:border-color .15s,box-shadow .15s;box-sizing:border-box}',
      '.em-field input:focus,.em-field select:focus,.em-field textarea:focus{border-color:var(--gold, #9b514c);box-shadow:0 0 0 3px rgba(155,81,76,.12)}',
      '.em-actions{display:flex;gap:12px;justify-content:flex-end;margin-top:26px;padding-top:18px;border-top:1px solid var(--card-border, #e6e6e6);align-items:center}',
      '.em-actions .em-btn-delete{margin-right:auto}',
      '.em-btn{padding:11px 22px;border-radius:10px;font-family:inherit;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;cursor:pointer;transition:all .15s;border:0;min-width:110px}',
      '.em-btn-secondary{background:transparent;color:var(--text, #5a5a5a);border:1px solid var(--card-border, #e6e6e6)}',
      '.em-btn-secondary:hover{border-color:var(--gold, #9b514c);color:var(--gold, #9b514c)}',
      '.em-btn-primary{background:linear-gradient(135deg, var(--gold-dark, #7a3f3b), var(--gold, #9b514c), var(--gold-light, #c47a73));color:#fff}',
      '.em-btn-primary:hover{opacity:.92}',
      '.em-btn-danger{background:#e74c3c;color:#fff}',
      '.em-btn-danger:hover{background:#c0392b}',
      '.em-btn:disabled{opacity:.5;cursor:wait}',
    ].join('\n');
    document.head.appendChild(st);
  }

  function makeOverlay() {
    var overlay = document.createElement('div');
    overlay.className = 'em-overlay';
    var modal = document.createElement('div');
    modal.className = 'em-modal';
    overlay.appendChild(modal);
    document.body.appendChild(overlay);
    // Click no overlay (fora do modal) fecha
    overlay.addEventListener('click', function (e) { if (e.target === overlay) close(overlay); });
    // ESC fecha
    var escListener = function (e) {
      if (e.key === 'Escape') { close(overlay); document.removeEventListener('keydown', escListener); }
    };
    document.addEventListener('keydown', escListener);
    return { overlay: overlay, modal: modal };
  }

  function close(overlay) {
    overlay.classList.remove('em-show');
    setTimeout(function () { if (overlay.parentNode) overlay.parentNode.removeChild(overlay); }, 150);
  }

  // ─── editModal.open(opts) ─────────────────────────────────────────────
  function editModalOpen(opts) {
    injectStyleOnce();
    var w = makeOverlay();
    var inputs = {};

    var h3 = document.createElement('h3');
    h3.textContent = opts.titulo || 'Editar';
    w.modal.appendChild(h3);

    if (opts.subtitulo) {
      var sub = document.createElement('p'); sub.className = 'em-sub';
      sub.textContent = opts.subtitulo;
      w.modal.appendChild(sub);
    }

    (opts.campos || []).forEach(function (c) {
      var field = document.createElement('div'); field.className = 'em-field';
      var label = document.createElement('label');
      label.setAttribute('for', 'em-' + c.id);
      label.textContent = c.label;
      field.appendChild(label);

      var el;
      if (c.tipo === 'select') {
        el = document.createElement('select');
        (c.options || []).forEach(function (opt) {
          var o = document.createElement('option');
          if (typeof opt === 'object') { o.value = opt.value; o.textContent = opt.label; }
          else { o.value = opt; o.textContent = opt; }
          el.appendChild(o);
        });
      } else if (c.tipo === 'textarea') {
        el = document.createElement('textarea'); el.rows = 3;
      } else {
        el = document.createElement('input'); el.type = c.tipo || 'text';
        if (c.step !== undefined) el.step = String(c.step);
        if (c.min !== undefined) el.min = String(c.min);
        if (c.max !== undefined) el.max = String(c.max);
        if (c.placeholder) el.placeholder = c.placeholder;
      }
      el.id = 'em-' + c.id;
      if (c.value !== undefined && c.value !== null) el.value = String(c.value);
      field.appendChild(el);
      inputs[c.id] = el;

      if (c.hint) {
        var hint = document.createElement('div');
        hint.style.cssText = 'font-size:11px;color:var(--muted, #9a9a9a);margin-top:6px';
        hint.textContent = c.hint;
        field.appendChild(hint);
      }
      w.modal.appendChild(field);
    });

    var actions = document.createElement('div'); actions.className = 'em-actions';
    var btnCancel = document.createElement('button'); btnCancel.className = 'em-btn em-btn-secondary';
    btnCancel.textContent = 'Cancelar'; btnCancel.type = 'button';
    btnCancel.addEventListener('click', function () { close(w.overlay); if (opts.onCancel) opts.onCancel(); });

    var btnOk = document.createElement('button'); btnOk.className = 'em-btn em-btn-primary';
    btnOk.textContent = opts.confirmLabel || 'Salvar'; btnOk.type = 'button';
    btnOk.addEventListener('click', async function () {
      var values = {};
      Object.keys(inputs).forEach(function (k) {
        var raw = inputs[k].value;
        var c = (opts.campos || []).find(function (x) { return x.id === k; }) || {};
        if (c.tipo === 'number') values[k] = raw === '' ? null : Number(raw);
        else values[k] = raw;
      });
      btnOk.disabled = true; btnCancel.disabled = true;
      var origText = btnOk.textContent; btnOk.textContent = 'Salvando…';
      try {
        if (opts.onConfirm) await opts.onConfirm(values);
        close(w.overlay);
      } catch (err) {
        if (global.Op && global.Op.toast) global.Op.toast('Erro: ' + (err && err.message || err), 'erro');
        btnOk.disabled = false; btnCancel.disabled = false;
        btnOk.textContent = origText;
      }
    });

    // Botão excluir opcional (fica à esquerda). Chama opts.onDelete() sem argumentos.
    if (typeof opts.onDelete === 'function') {
      var btnDel = document.createElement('button');
      btnDel.className = 'em-btn em-btn-danger em-btn-delete';
      btnDel.textContent = opts.deleteLabel || 'Excluir';
      btnDel.type = 'button';
      btnDel.addEventListener('click', async function () {
        btnDel.disabled = true; btnOk.disabled = true; btnCancel.disabled = true;
        var origDel = btnDel.textContent; btnDel.textContent = 'Excluindo…';
        try {
          var deveFechar = await opts.onDelete();
          if (deveFechar !== false) close(w.overlay);
          else {
            btnDel.disabled = false; btnOk.disabled = false; btnCancel.disabled = false;
            btnDel.textContent = origDel;
          }
        } catch (err) {
          if (global.Op && global.Op.toast) global.Op.toast('Erro: ' + (err && err.message || err), 'erro');
          btnDel.disabled = false; btnOk.disabled = false; btnCancel.disabled = false;
          btnDel.textContent = origDel;
        }
      });
      actions.appendChild(btnDel);
    }

    actions.appendChild(btnCancel); actions.appendChild(btnOk);
    w.modal.appendChild(actions);

    requestAnimationFrame(function () { w.overlay.classList.add('em-show'); });
    // Foca primeiro input
    setTimeout(function () {
      var first = w.modal.querySelector('input,select,textarea');
      if (first) first.focus();
      // Callback opcional pra quem quer wire-up após render (ex.: aplicar
      // searchable-select, encadear dependência entre campos)
      if (typeof opts.onOpen === 'function') opts.onOpen(inputs);
    }, 50);
  }

  // ─── confirmModal.open(opts) ──────────────────────────────────────────
  function confirmModalOpen(opts) {
    injectStyleOnce();
    var w = makeOverlay();

    var h3 = document.createElement('h3');
    h3.textContent = opts.titulo || 'Confirmar?';
    w.modal.appendChild(h3);

    if (opts.subtitulo) {
      var sub = document.createElement('p'); sub.className = 'em-sub';
      sub.textContent = opts.subtitulo;
      w.modal.appendChild(sub);
    }

    if (opts.mensagem) {
      var msg = document.createElement('p'); msg.className = 'em-msg';
      msg.textContent = opts.mensagem;
      w.modal.appendChild(msg);
    }

    var actions = document.createElement('div'); actions.className = 'em-actions';
    var btnCancel = document.createElement('button'); btnCancel.className = 'em-btn em-btn-secondary';
    btnCancel.textContent = opts.cancelLabel || 'Cancelar'; btnCancel.type = 'button';
    btnCancel.addEventListener('click', function () { close(w.overlay); if (opts.onCancel) opts.onCancel(); });

    var btnOk = document.createElement('button');
    btnOk.className = 'em-btn ' + (opts.perigo ? 'em-btn-danger' : 'em-btn-primary');
    btnOk.textContent = opts.confirmLabel || 'Confirmar'; btnOk.type = 'button';
    btnOk.addEventListener('click', async function () {
      btnOk.disabled = true; btnCancel.disabled = true;
      var origText = btnOk.textContent; btnOk.textContent = 'Processando…';
      try {
        if (opts.onConfirm) await opts.onConfirm();
        close(w.overlay);
      } catch (err) {
        if (global.Op && global.Op.toast) global.Op.toast('Erro: ' + (err && err.message || err), 'erro');
        btnOk.disabled = false; btnCancel.disabled = false;
        btnOk.textContent = origText;
      }
    });

    actions.appendChild(btnCancel); actions.appendChild(btnOk);
    w.modal.appendChild(actions);

    requestAnimationFrame(function () { w.overlay.classList.add('em-show'); });
  }

  global.Op.editModal    = { open: editModalOpen };
  global.Op.confirmModal = { open: confirmModalOpen };
})(window);
