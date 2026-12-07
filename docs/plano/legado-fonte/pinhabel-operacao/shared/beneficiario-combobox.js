/* shared/beneficiario-combobox.js — autocomplete de Beneficiário (Op).
 *   Op.setupBeneficiarioCombobox(input, { onPick, hidden })
 *     - busca fuzzy (usa Op.buscarFuzzy) na lista de beneficiários (cache).
 *     - "+ Cadastrar novo": pergunta "sempre a mesma categoria" × "multi-categoria"
 *       (Op.confirmar). Multi → sem_padrao=true (nunca pré-preenche categoria).
 *     - onPick({nome, categoriaPadrao, subcategoriaPadrao, semPadrao}).
 *     - × em cada item exclui (com confirmação).
 *   Op.finalizarBeneficiario(nome, cat, sub) → grava padrão retroativo (chamar no submit).
 *   Não usa innerHTML.
 */
(function (global) {
  var Op = global.Op = global.Op || {};
  var _cache = null;      // lista de beneficiários
  var _cssInjetado = false;

  function norm(s) { return (Op && Op.normalizar) ? Op.normalizar(s) : String(s || '').toLowerCase(); }

  async function carregar(force) {
    if (_cache && !force) return _cache;
    var res = await Op.callApi('listarBeneficiarios', {});
    _cache = (res && res.itens) || [];
    return _cache;
  }
  function invalidar() { _cache = null; }

  function _injetarCSS() {
    if (_cssInjetado) return; _cssInjetado = true;
    var css = [
      '.opbc{position:relative}',
      '.opbc-box{display:none;position:absolute;top:calc(100% + 4px);left:0;right:0;background:#fff;border:1px solid var(--card-border);border-radius:10px;box-shadow:0 8px 24px rgba(30,41,59,.14);z-index:90;max-height:280px;overflow-y:auto}',
      '.opbc-box.open{display:block}',
      '.opbc-item{display:flex;align-items:center;gap:8px;padding:9px 12px;cursor:pointer;font-size:13px;color:#1e293b}',
      '.opbc-item:hover{background:rgba(37,99,235,.06)}',
      '.opbc-item .opbc-nome{flex:1;display:flex;flex-direction:column;gap:1px}',
      '.opbc-item .opbc-cat{font-size:11px;color:var(--muted)}',
      '.opbc-x{border:0;background:transparent;color:var(--muted);cursor:pointer;font-size:15px;line-height:1;padding:2px 6px;border-radius:5px;flex-shrink:0}',
      '.opbc-x:hover{background:rgba(231,76,60,.12);color:var(--danger)}',
      '.opbc-add{padding:10px 12px;cursor:pointer;font-size:13px;color:var(--gold-dark);font-weight:600;border-top:1px solid var(--card-border);background:rgba(37,99,235,.04)}',
      '.opbc-add:hover{background:rgba(37,99,235,.10)}',
      '.opbc-vazio{padding:12px;text-align:center;color:var(--muted);font-size:12px}'
    ].join('');
    var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
  }

  function setup(input, opts) {
    opts = opts || {};
    _injetarCSS();
    var onPick = opts.onPick || function () {};
    var hidden = opts.hidden || null;

    var wrap = document.createElement('div'); wrap.className = 'opbc';
    input.parentNode.insertBefore(wrap, input); wrap.appendChild(input);
    var box = document.createElement('div'); box.className = 'opbc-box'; wrap.appendChild(box);

    function fechar() { box.classList.remove('open'); }
    function abrir() { box.classList.add('open'); }

    function selecionar(b) {
      input.value = b.nome;
      if (hidden) hidden.value = b.nome;
      fechar();
      onPick(b);
    }

    async function cadastrarNovo(nome) {
      fechar();
      var mesma = await Op.confirmar({
        titulo: 'Novo beneficiário: ' + nome,
        mensagem: 'Esse beneficiário cai SEMPRE na mesma categoria, ou varia (multi-categoria)?',
        textoConfirmar: 'Sempre a mesma', textoCancelar: 'Varia (multi)',
      });
      var semPadrao = !mesma;
      try {
        var r = await Op.callApi('cadastrarBeneficiario', { nome: nome, semPadrao: semPadrao });
        var b = (r && r.beneficiario) || { nome: nome, categoriaPadrao: '', subcategoriaPadrao: '', semPadrao: semPadrao };
        invalidar();
        selecionar(b);
        if (Op.toast) Op.toast('Beneficiário "' + b.nome + '" cadastrado', 'sucesso');
      } catch (e) { if (Op.toast) Op.toast('Erro: ' + (e.message || e), 'erro'); }
    }

    async function excluir(b, ev) {
      ev.stopPropagation();
      var ok = await Op.confirmar({ titulo: 'Excluir beneficiário', mensagem: 'Remover "' + b.nome + '" da lista? Os lançamentos antigos não são afetados.', textoConfirmar: 'Excluir', textoCancelar: 'Cancelar', perigo: true });
      if (!ok) return;
      try { await Op.callApi('removerBeneficiario', { id: b.id }); invalidar(); await render(); if (Op.toast) Op.toast('Removido', 'sucesso'); }
      catch (e) { if (Op.toast) Op.toast('Erro: ' + (e.message || e), 'erro'); }
    }

    async function render() {
      var lista = await carregar();
      var q = input.value.trim();
      while (box.firstChild) box.removeChild(box.firstChild);
      // Op.buscarFuzzy devolve {item, nome, score} — desembrulha p/ o beneficiário puro.
      var achados = q ? Op.buscarFuzzy(q, lista, { key: 'nome', threshold: 0.5, limit: 8 }).map(function (m) { return m.item || m; }) : lista.slice(0, 8);
      achados.forEach(function (b) {
        var it = document.createElement('div'); it.className = 'opbc-item';
        var nomeWrap = document.createElement('div'); nomeWrap.className = 'opbc-nome';
        var n = document.createElement('span'); n.textContent = b.nome; nomeWrap.appendChild(n);
        if (b.categoriaPadrao && !b.semPadrao) { var c = document.createElement('span'); c.className = 'opbc-cat'; c.textContent = b.categoriaPadrao + (b.subcategoriaPadrao ? (' · ' + b.subcategoriaPadrao) : ''); nomeWrap.appendChild(c); }
        else if (b.semPadrao) { var m = document.createElement('span'); m.className = 'opbc-cat'; m.textContent = 'multi-categoria'; nomeWrap.appendChild(m); }
        it.appendChild(nomeWrap);
        it.addEventListener('click', function () { selecionar(b); });
        var x = document.createElement('button'); x.type = 'button'; x.className = 'opbc-x'; x.textContent = '×'; x.title = 'Excluir';
        x.addEventListener('click', function (ev) { excluir(b, ev); });
        it.appendChild(x);
        box.appendChild(it);
      });
      // "+ Cadastrar" quando há texto e não bate exatamente com um existente
      var existe = q && lista.some(function (b) { return norm(b.nome) === norm(q); });
      if (q && !existe) {
        var add = document.createElement('div'); add.className = 'opbc-add'; add.textContent = '+ Cadastrar "' + q + '"';
        add.addEventListener('click', function () { cadastrarNovo(q); });
        box.appendChild(add);
      } else if (!achados.length) {
        var v = document.createElement('div'); v.className = 'opbc-vazio'; v.textContent = 'Digite para buscar ou cadastrar';
        box.appendChild(v);
      }
      abrir();
    }

    input.addEventListener('focus', render);
    input.addEventListener('input', render);
    document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) fechar(); });

    // pré-carrega o cache
    carregar().catch(function () {});
    return { refresh: function () { invalidar(); return render(); }, invalidar: invalidar };
  }

  Op.setupBeneficiarioCombobox = setup;
  Op.finalizarBeneficiario = function (nome, cat, sub) {
    return Op.callApi('finalizarBeneficiario', { nome: nome, categoria: cat, subcategoria: sub });
  };
})(typeof window !== 'undefined' ? window : this);
