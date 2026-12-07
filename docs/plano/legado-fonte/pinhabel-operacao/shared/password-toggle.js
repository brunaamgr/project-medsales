/* ═══════════════════════════════════════════════════════════════════════════
   PASSWORD TOGGLE — Med Sales BR
   ───────────────────────────────────────────────────────────────────────────
   Detecta todos os <input type="password"> da página e injeta um botão de
   olhozinho ao lado pra alternar visibilidade. Roda sozinho — não precisa
   chamar nada.

   Como usar: <script defer src="password-toggle.js?v=1"></script>
═══════════════════════════════════════════════════════════════════════════ */
(function () {
  var SVG_NS = 'http://www.w3.org/2000/svg';

  function makeSvg(paths) {
    var svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('width', '20');
    svg.setAttribute('height', '20');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    paths.forEach(function (p) {
      var el = document.createElementNS(SVG_NS, p.tag);
      Object.keys(p.attrs).forEach(function (k) { el.setAttribute(k, p.attrs[k]); });
      svg.appendChild(el);
    });
    return svg;
  }

  var EYE_PATHS = [
    { tag: 'path', attrs: { d: 'M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z' } },
    { tag: 'circle', attrs: { cx: '12', cy: '12', r: '3' } }
  ];
  var EYE_OFF_PATHS = [
    { tag: 'path', attrs: { d: 'M9.88 9.88a3 3 0 1 0 4.24 4.24' } },
    { tag: 'path', attrs: { d: 'M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68' } },
    { tag: 'path', attrs: { d: 'M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61' } },
    { tag: 'line', attrs: { x1: '2', y1: '2', x2: '22', y2: '22' } }
  ];

  var CSS = '\
    .pw-toggle-wrapper { position: relative; display: block; width: 100%; }\
    .pw-toggle-wrapper input[type="password"],\
    .pw-toggle-wrapper input[type="text"].pw-toggled { padding-right: 46px !important; }\
    .pw-toggle-btn {\
      position: absolute !important; right: 6px !important; top: 50% !important; transform: translateY(-50%) !important;\
      width: 34px !important; height: 34px !important; padding: 0 !important; margin: 0 !important;\
      background: transparent !important; border: 0 !important; cursor: pointer !important; border-radius: 6px !important;\
      display: inline-flex !important; align-items: center !important; justify-content: center !important;\
      color: rgba(37,99,235,0.55) !important;\
      box-shadow: none !important; letter-spacing: 0 !important; font-weight: normal !important;\
      transition: color .15s, background .15s;\
      z-index: 2;\
    }\
    .pw-toggle-btn:hover { color: #60a5fa !important; background: rgba(37,99,235,0.10) !important; }\
    .pw-toggle-btn:focus-visible { outline: 2px solid #2563eb; outline-offset: 1px; }\
    .pw-toggle-btn svg { display: block; }\
  ';

  function injectStyle() {
    if (document.getElementById('pw-toggle-style')) return;
    var st = document.createElement('style');
    st.id = 'pw-toggle-style';
    st.textContent = CSS;
    document.head.appendChild(st);
  }

  function setIcon(btn, visible) {
    while (btn.firstChild) btn.removeChild(btn.firstChild);
    btn.appendChild(makeSvg(visible ? EYE_OFF_PATHS : EYE_PATHS));
  }

  function enhance(input) {
    if (input.dataset.pwToggleInit === '1') return;
    input.dataset.pwToggleInit = '1';

    var wrapper = document.createElement('div');
    wrapper.className = 'pw-toggle-wrapper';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pw-toggle-btn';
    btn.setAttribute('aria-label', 'Mostrar senha');
    btn.setAttribute('tabindex', '-1');
    setIcon(btn, false);

    btn.addEventListener('click', function (e) {
      e.preventDefault();
      var hidden = input.type === 'password';
      input.type = hidden ? 'text' : 'password';
      if (hidden) input.classList.add('pw-toggled'); else input.classList.remove('pw-toggled');
      setIcon(btn, hidden);
      btn.setAttribute('aria-label', hidden ? 'Ocultar senha' : 'Mostrar senha');
      input.focus();
    });

    wrapper.appendChild(btn);
  }

  function run() {
    injectStyle();
    document.querySelectorAll('input[type="password"]').forEach(enhance);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', run);
  } else {
    run();
  }

  if (typeof MutationObserver !== 'undefined') {
    var mo = new MutationObserver(function () {
      document.querySelectorAll('input[type="password"]').forEach(enhance);
    });
    function startObs() { if (document.body) mo.observe(document.body, { childList: true, subtree: true }); }
    if (document.body) startObs(); else document.addEventListener('DOMContentLoaded', startObs);
  }
})();
