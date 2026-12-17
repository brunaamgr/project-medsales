'use strict';
/* Painel Comercial (GE3 e GE4): o que as telas usam em comum. */
var CM = (function () {
  var MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
  var ctx = window.MS_CONTEXTO;
  var moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function brl(v) { return moeda.format(v || 0); }
  function compacto(v) {
    if (v < 1000) return brl(v);
    var n = v / 1000;
    return 'R$ ' + (Number.isInteger(n) || v >= 100000 ? Math.round(n) : n.toFixed(1).replace('.', ',')) + 'k';
  }
  function pct(v) { return Number(v || 0).toLocaleString('pt-BR', { maximumFractionDigits: 2 }); }
  function dia(iso) { return iso ? iso.slice(8, 10) + '/' + iso.slice(5, 7) + '/' + iso.slice(0, 4) : '—'; }
  function mesTexto(m) { return MESES[Number(m.slice(5)) - 1] + ' ' + m.slice(0, 4); }
  function mesCurto(m) { return MESES[Number(m.slice(5)) - 1].slice(0, 3) + '/' + m.slice(2, 4); }
  function mesDoEndereco() { var m = new URLSearchParams(location.search).get('mes'); return /^20\d\d-(0[1-9]|1[0-2])$/.test(m || '') ? m : ''; }
  function pedir(mes) {
    return fetch(ctx.dadosUrl + (mes ? '?mes=' + mes : ''), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) throw new Error(String(r.status));
      return r.json();
    });
  }
  function falhou(alvo, tentar) {
    alvo.innerHTML = '<div class="falha"><h2>Não foi possível carregar os dados</h2><p>Confira a internet e tente de novo. Se a sessão terminou, entre outra vez no sistema.</p><button type="button" class="botao">Tentar de novo</button></div>';
    alvo.querySelector('button').addEventListener('click', tentar);
  }
  /* Seletores de mês e ano; aoTrocar recebe AAAA-MM. */
  function seletor(alvo, mes, anos, aoTrocar) {
    var ano = Number(mes.slice(0, 4));
    if (anos.indexOf(ano) < 0) anos = anos.concat(ano).sort();
    alvo.innerHTML = '<select aria-label="Mês">' + MESES.map(function (n, i) { var v = String(i + 1).padStart(2, '0'); return '<option value="' + v + '"' + (v === mes.slice(5) ? ' selected' : '') + '>' + n + '</option>'; }).join('') +
      '</select><select aria-label="Ano">' + anos.map(function (a) { return '<option' + (a === ano ? ' selected' : '') + '>' + a + '</option>'; }).join('') + '</select>';
    var s = alvo.querySelectorAll('select');
    alvo.onchange = function () { aoTrocar(s[1].value + '-' + s[0].value); };
  }
  /* dados: [{rotulo, valor, texto, legenda}] */
  function colunas(dados, altura, vazio) {
    if (!dados.some(function (d) { return d.valor > 0; })) return '<p class="vazio">' + esc(vazio) + '</p>';
    var max = Math.max.apply(null, dados.map(function (d) { return d.valor; }));
    return '<div class="colunas" style="height:' + altura + 'px">' + dados.map(function (d) {
      return '<div class="coluna"><div class="area"><b>' + esc(d.texto) + '</b><i' + (d.valor > 0 ? '' : ' class="zero"') + ' style="height:' + Math.round(d.valor / max * (altura - 80)) + 'px"></i></div><span class="mesn">' + esc(d.rotulo) + '</span><span class="nota">' + esc(d.legenda) + '</span></div>';
    }).join('') + '</div>';
  }
  function grupo(opcoes, atual, nome) {
    return '<div class="grupo" data-grupo="' + nome + '">' + opcoes.map(function (o) { return '<button type="button" data-valor="' + esc(o[0]) + '" aria-pressed="' + (o[0] === atual) + '">' + esc(o[1]) + '</button>'; }).join('') + '</div>';
  }
  /* linhas: [[chave, rótulo, valor, itens, nota]]; a categoria com itens abre a lista do que entrou. */
  function parcelas(linhas, aberta) {
    return '<ul>' + linhas.map(function (l) {
      var abre = aberta === l[0] && l[3].length > 0;
      var meio = '<span>' + esc(l[1]) + (l[3].length ? '<span class="seta" aria-hidden="true">▾</span>' : '') + (l[4] ? '<br><span class="nota">' + esc(l[4]) + '</span>' : '') + '</span><span class="num">' + brl(l[2]) + '</span>';
      return '<li class="parcela">' + (l[3].length ? '<button type="button" data-parcela="' + l[0] + '" aria-expanded="' + abre + '">' + meio + '</button>' : '<div class="fixa">' + meio + '</div>') +
        (abre ? '<ul class="itens">' + l[3].map(function (i) { return '<li><span class="dia num">' + dia(i.data) + '</span><span class="txt">' + esc(i.descricao || '—') + '</span>' + (i.produto ? '<span class="txt nota">' + esc(i.produto) + '</span>' : '') + '<span class="ouro num">' + brl(i.valor) + '</span></li>'; }).join('') + '</ul>' : '') + '</li>';
    }).join('') + '</ul>';
  }
  function card(titulo, sub, corpo) { return '<section class="card"><header><h2>' + titulo + '</h2>' + (sub ? '<p class="rotulo">' + sub + '</p>' : '') + '</header>' + corpo + '</section>'; }
  /* Envia JSON e devolve a resposta; o erro traz a frase do servidor. */
  function enviar(url, corpo) {
    return fetch(url, { method: 'PUT', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': ctx.csrf }, body: JSON.stringify(corpo) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok || !j.ok) throw new Error(j.erro || 'Não foi possível salvar. Atualize a página e tente de novo.'); return j; }); })
      .catch(function (e) { throw e instanceof TypeError ? new Error('Sem conexão. Nada foi salvo.') : e; });
  }
  var relogio = 0;
  function recado(texto, ruim) {
    var r = document.getElementById('recado');
    r.className = 'recado' + (ruim ? ' ruim' : ''); r.textContent = texto;
    clearTimeout(relogio);
    relogio = setTimeout(function () { r.className = ''; r.textContent = ''; }, ruim ? 9000 : 4000);
  }
  /* Dentro da aba Bonificações do Painel de Controle não há para onde voltar. */
  if (window.self !== window.top) document.querySelectorAll('[data-fora]').forEach(function (e) { e.remove(); });
  document.querySelectorAll('[data-link]').forEach(function (a) {
    var url = ctx[a.dataset.link];
    if (url) a.href = url; else a.remove();
  });
  return { ctx: ctx, esc: esc, brl: brl, compacto: compacto, pct: pct, dia: dia, mesTexto: mesTexto, mesCurto: mesCurto, mesDoEndereco: mesDoEndereco, pedir: pedir, falhou: falhou, seletor: seletor, colunas: colunas, grupo: grupo, parcelas: parcelas, card: card, enviar: enviar, recado: recado };
})();
