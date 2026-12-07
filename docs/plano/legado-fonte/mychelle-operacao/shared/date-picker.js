/* Seletor de data/mês minimalista — substitui o calendário nativo do navegador
   por um popup próprio, clean, na identidade da marca. Mantém o <input> nativo
   (type=date/month) como fonte da verdade: o .value continua no formato ISO
   (YYYY-MM-DD / YYYY-MM) e a exibição continua no formato do Brasil. Só troca a
   forma de escolher. Não depende de nenhuma outra lib. */
(function () {
  "use strict";

  var MESES = ["Janeiro","Fevereiro","Março","Abril","Maio","Junho","Julho","Agosto","Setembro","Outubro","Novembro","Dezembro"];
  var MES_ABREV = ["jan","fev","mar","abr","mai","jun","jul","ago","set","out","nov","dez"];
  var DOW = ["D","S","T","Q","Q","S","S"];

  function pad(n) { return String(n).padStart(2, "0"); }
  function limpar(el) { while (el.firstChild) el.removeChild(el.firstChild); }

  var popAberto = null;
  function fechar() {
    if (popAberto) { popAberto.remove(); popAberto = null; }
  }

  document.addEventListener("click", function (e) {
    if (popAberto && !popAberto.contains(e.target) && !e.target.classList.contains("dp-field")) fechar();
  });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape") fechar(); });

  function hoje() { var d = new Date(); return { y: d.getFullYear(), m: d.getMonth(), d: d.getDate() }; }

  function lerData(input) {
    var mt = /^(\d{4})-(\d{2})-(\d{2})$/.exec(input.value);
    if (!mt) return null;
    return { y: +mt[1], m: +mt[2] - 1, d: +mt[3] };
  }
  function lerMes(input) {
    var mt = /^(\d{4})-(\d{2})$/.exec(input.value);
    if (!mt) return null;
    return { y: +mt[1], m: +mt[2] - 1 };
  }

  function definir(input, iso) {
    input.value = iso;
    input.dispatchEvent(new Event("input", { bubbles: true }));
    input.dispatchEvent(new Event("change", { bubbles: true }));
  }

  function posicionar(pop, input) {
    var r = input.getBoundingClientRect();
    var top = r.bottom + window.scrollY + 6;
    var left = r.left + window.scrollX;
    document.body.appendChild(pop);
    var ph = pop.offsetHeight, pw = pop.offsetWidth;
    if (r.bottom + ph + 8 > window.innerHeight && r.top - ph - 8 > 0) {
      top = r.top + window.scrollY - ph - 6;
    }
    var maxLeft = window.scrollX + document.documentElement.clientWidth - pw - 8;
    if (left > maxLeft) left = Math.max(window.scrollX + 8, maxLeft);
    pop.style.top = top + "px";
    pop.style.left = left + "px";
  }

  function el(tag, cls, texto) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (texto != null) e.textContent = texto;
    return e;
  }
  function botao(cls, texto, onClick) {
    var b = el("button", cls, texto);
    b.type = "button";
    // stopPropagation evita que o click bubble pro listener global — sem isso,
    // ao clicar nas setas ‹ › o pop era recriado e o click chegava no document
    // com target já fora do DOM, fazendo o popover fechar por engano.
    b.addEventListener("click", function (e) { e.stopPropagation(); onClick(e); });
    return b;
  }

  function abrirData(input) {
    fechar();
    var sel = lerData(input);
    var h = hoje();
    var vy = sel ? sel.y : h.y, vm = sel ? sel.m : h.m;

    var pop = el("div", "dp-pop");
    popAberto = pop;

    function render() {
      limpar(pop);
      var head = el("div", "dp-head");
      head.appendChild(botao("dp-nav", "‹", function () { vm--; if (vm < 0) { vm = 11; vy--; } render(); }));
      head.appendChild(el("div", "dp-title", MESES[vm] + " " + vy));
      head.appendChild(botao("dp-nav", "›", function () { vm++; if (vm > 11) { vm = 0; vy++; } render(); }));
      pop.appendChild(head);

      var grid = el("div", "dp-grid");
      DOW.forEach(function (d) { grid.appendChild(el("div", "dp-dow", d)); });

      var primeiro = new Date(vy, vm, 1).getDay();
      var diasNoMes = new Date(vy, vm + 1, 0).getDate();
      var diasMesAnt = new Date(vy, vm, 0).getDate();
      for (var i = 0; i < 42; i++) {
        var dnum, out = false, cy = vy, cm = vm;
        if (i < primeiro) { dnum = diasMesAnt - primeiro + 1 + i; out = true; cm = vm - 1; if (cm < 0) { cm = 11; cy--; } }
        else if (i >= primeiro + diasNoMes) { dnum = i - primeiro - diasNoMes + 1; out = true; cm = vm + 1; if (cm > 11) { cm = 0; cy++; } }
        else { dnum = i - primeiro + 1; }
        var cls = "dp-day" + (out ? " dp-out" : "");
        if (!out && sel && sel.y === cy && sel.m === cm && sel.d === dnum) cls += " dp-sel";
        if (!out && cy === h.y && cm === h.m && dnum === h.d) cls += " dp-today";
        (function (yy, mm, dd) {
          grid.appendChild(botao(cls, String(dnum), function () {
            definir(input, yy + "-" + pad(mm + 1) + "-" + pad(dd)); fechar();
          }));
        })(cy, cm, dnum);
      }
      pop.appendChild(grid);

      var foot = el("div", "dp-foot");
      foot.appendChild(botao("dp-link", "Limpar", function () { definir(input, ""); fechar(); }));
      foot.appendChild(botao("dp-link", "Hoje", function () { definir(input, h.y + "-" + pad(h.m + 1) + "-" + pad(h.d)); fechar(); }));
      pop.appendChild(foot);
    }
    render();
    posicionar(pop, input);
  }

  function abrirMes(input) {
    fechar();
    var sel = lerMes(input);
    var h = hoje();
    var vy = sel ? sel.y : h.y;

    var pop = el("div", "dp-pop");
    pop.style.width = "240px";
    popAberto = pop;

    function render() {
      limpar(pop);
      var head = el("div", "dp-head");
      head.appendChild(botao("dp-nav", "‹", function () { vy--; render(); }));
      head.appendChild(el("div", "dp-title", String(vy)));
      head.appendChild(botao("dp-nav", "›", function () { vy++; render(); }));
      pop.appendChild(head);

      var grid = el("div", "dp-months");
      for (var m = 0; m < 12; m++) {
        var cls = "dp-month" + (sel && sel.y === vy && sel.m === m ? " dp-sel" : "");
        (function (mm) {
          grid.appendChild(botao(cls, MES_ABREV[mm], function () {
            definir(input, vy + "-" + pad(mm + 1)); fechar();
          }));
        })(m);
      }
      pop.appendChild(grid);

      var foot = el("div", "dp-foot");
      foot.appendChild(botao("dp-link", "Limpar", function () { definir(input, ""); fechar(); }));
      foot.appendChild(botao("dp-link", "Este mês", function () { definir(input, h.y + "-" + pad(h.m + 1)); fechar(); }));
      pop.appendChild(foot);
    }
    render();
    posicionar(pop, input);
  }

  function enhance(input) {
    if (input.dataset.dpDone) return;
    input.dataset.dpDone = "1";
    var isMonth = input.type === "month";
    // NÃO seta readOnly — usuária tem que poder digitar a data direto no teclado
    // (input type=date/month já valida o formato nativamente por campo dia/mês/ano).
    input.classList.add("dp-field");
    input.setAttribute("autocomplete", "off");
    // Clique abre o picker (comportamento antigo). Digitação NÃO é bloqueada:
    // ao pressionar qualquer tecla que não seja Enter/Espaço, o picker fecha
    // e o teclado age direto no input (ver keydown abaixo).
    input.addEventListener("click", function () { isMonth ? abrirMes(input) : abrirData(input); });
    input.addEventListener("keydown", function (e) {
      // Enter/Espaço abrem o picker (útil pra acessibilidade via teclado).
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        isMonth ? abrirMes(input) : abrirData(input);
        return;
      }
      // Qualquer outra tecla → fecha o picker pra não competir com a digitação.
      // ESC também fecha (comportamento esperado de qualquer popover).
      fechar();
    });
    // Se o usuário digitou/colou algo, garante que o picker não está aberto.
    input.addEventListener("input", function () { fechar(); });
  }

  function scan(raiz) {
    (raiz || document).querySelectorAll('input[type="date"], input[type="month"]').forEach(enhance);
  }

  function init() {
    scan(document);
    var mo = new MutationObserver(function (muts) {
      muts.forEach(function (mut) {
        mut.addedNodes.forEach(function (n) {
          if (n.nodeType !== 1) return;
          if (n.matches && n.matches('input[type="date"], input[type="month"]')) enhance(n);
          else if (n.querySelectorAll) scan(n);
        });
      });
    });
    mo.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();
