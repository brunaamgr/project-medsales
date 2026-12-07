/* shared/catalogo-despesas.js — Catálogo hierárquico de despesas no front.
 *   Op.getCatalogoDespesas(force)  → carrega do banco (cache). Faz seed se vazio.
 *   Op.forcarSeedCatalogo()        → completa seed interrompido.
 *   Op.invalidarCatalogoDespesas() → limpa cache (após editar em Configurações).
 *   Op.setupCategoriaSubcategoria(selCat, selSub, {initialCategoria, initialSubcategoria})
 *       Categoria = <select> nativo (marque data-no-cs). Subcategoria = searchable.
 *       Sub sem categoria: mostra todas com o nome da categoria como hint.
 *       Escolher categoria filtra as subs; escolher sub preenche a categoria.
 *       Retorna { getCategoria(), getSubcategoria() }.
 */
(function (global) {
  var Op = global.Op = global.Op || {};
  var SEP = '|||';
  var _cache = null;

  async function getCatalogoDespesas(force) {
    if (_cache && !force) return _cache.categorias;
    var res = await Op.callApi('listarCatalogoDespesa', {});
    // Se veio vazio, tenta semear uma vez (idempotente no backend).
    if (res && res.ok && (!res.categorias || res.categorias.length === 0)) {
      try { await Op.callApi('seedCatalogoDespesa', {}); res = await Op.callApi('listarCatalogoDespesa', {}); }
      catch (e) { /* segue com o que tiver */ }
    }
    _cache = res || { categorias: [] };
    return _cache.categorias || [];
  }
  function getCatalogoMeta() { return _cache ? { completo: _cache.completo, total_esperado: _cache.total_esperado, nao_operacionais: _cache.nao_operacionais || [] } : null; }
  function invalidar() { _cache = null; }
  async function forcarSeed() { var r = await Op.callApi('seedCatalogoDespesa', {}); invalidar(); return r; }

  async function setupCategoriaSubcategoria(selCat, selSub, opts) {
    opts = opts || {};
    var cats = await getCatalogoDespesas();

    function limpar(sel) { while (sel.options.length) sel.remove(0); }

    limpar(selCat);
    selCat.appendChild(new Option(opts.placeholderCat || '— categoria —', ''));
    cats.forEach(function (c) { selCat.appendChild(new Option(c.nome, c.nome)); });

    // (re)popula subs conforme filtro de categoria ('' = todas, com hint)
    function popularSubs(catFiltro) {
      limpar(selSub);
      selSub.appendChild(new Option('— subcategoria —', ''));
      cats.forEach(function (c) {
        if (catFiltro && c.nome !== catFiltro) return;
        (c.subs || []).forEach(function (sub) {
          var o = new Option(sub.nome, c.nome + SEP + sub.nome);
          if (!catFiltro) o.dataset.hint = c.nome; // mostra a categoria quando não filtrado
          selSub.appendChild(o);
        });
      });
    }

    function acharCatDaSub(subNome) {
      for (var i = 0; i < cats.length; i++) {
        if ((cats[i].subs || []).some(function (x) { return x.nome === subNome; })) return cats[i].nome;
      }
      return '';
    }

    popularSubs(opts.initialCategoria || '');
    if (opts.initialCategoria) selCat.value = opts.initialCategoria;
    if (opts.initialSubcategoria) {
      var catIni = opts.initialCategoria || acharCatDaSub(opts.initialSubcategoria);
      selSub.value = catIni + SEP + opts.initialSubcategoria;
      if (catIni && !selCat.value) selCat.value = catIni;
    }

    // Busca tanto na categoria (22) quanto na subcategoria (~317).
    var ssCat = Op.searchableSelect ? Op.searchableSelect(selCat, { placeholder: '— categoria —', searchPlaceholder: 'Buscar categoria…' }) : null;
    var ssSub = Op.searchableSelect ? Op.searchableSelect(selSub, { placeholder: '— subcategoria —', searchPlaceholder: 'Buscar subcategoria…' }) : null;

    selCat.addEventListener('change', function () {
      popularSubs(selCat.value);
      selSub.value = '';
      if (ssSub && ssSub.refresh) ssSub.refresh();
    });
    selSub.addEventListener('change', function () {
      var parts = (selSub.value || '').split(SEP);
      if (parts.length === 2 && parts[0] && selCat.value !== parts[0]) {
        selCat.value = parts[0];              // reflete a categoria da sub escolhida
        if (ssCat && ssCat.refresh) ssCat.refresh(); // sem disparar change (não limpa o sub)
      }
    });

    return {
      getCategoria: function () { return selCat.value || ''; },
      getSubcategoria: function () { var p = (selSub.value || '').split(SEP); return p.length === 2 ? p[1] : (selSub.value || ''); },
      // Preenche programaticamente (usado por beneficiário padrão / despesa fixa).
      setValor: function (cat, sub) {
        selCat.value = cat || '';
        if (ssCat && ssCat.refresh) ssCat.refresh();
        popularSubs(cat || '');
        selSub.value = sub ? ((cat || acharCatDaSub(sub)) + SEP + sub) : '';
        if (ssSub && ssSub.refresh) ssSub.refresh();
      },
    };
  }

  Op.getCatalogoDespesas = getCatalogoDespesas;
  Op.getCatalogoMeta = getCatalogoMeta;
  Op.invalidarCatalogoDespesas = invalidar;
  Op.forcarSeedCatalogo = forcarSeed;
  Op.setupCategoriaSubcategoria = setupCategoriaSubcategoria;
})(typeof window !== 'undefined' ? window : this);
