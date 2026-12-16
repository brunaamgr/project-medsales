// Gráfico de barras do Painel de Controle (ADR 0021). Em produção as telas usam o Chart.js de um CDN; aqui elas
// chamam este arquivo, que atende só o que elas pedem: barras agrupadas, eixo, legenda clicável, balão e rótulos.
(function (global) {
  'use strict';

  var FONTE = 'Poppins, Arial, sans-serif';

  // Passo "redondo" do eixo (1, 2, 5 × 10ⁿ).
  function passo(amplitude, partes, inteiro) {
    var bruto = amplitude / Math.max(1, partes);
    var base = Math.pow(10, Math.floor(Math.log10(bruto || 1)));
    var fator = [1, 2, 2.5, 5, 10].find(function (f) { return f * base >= bruto; }) || 10;
    var p = fator * base;
    return inteiro ? Math.max(1, Math.ceil(p)) : p;
  }
  function ler(obj, caminho, padrao) {
    var v = caminho.split('.').reduce(function (o, k) { return o == null ? undefined : o[k]; }, obj);
    return v === undefined ? padrao : v;
  }
  function cor(valor, i) { return Array.isArray(valor) ? valor[i % valor.length] : valor; }

  function Chart(alvo, config) {
    this.canvas = alvo.canvas || alvo;
    this.ctx = this.canvas.getContext('2d');
    this.data = config.data;
    this.options = config.options || {};
    this.plugins = config.plugins || [];
    this.ocultas = {};
    this.metas = [];
    this.legenda = [];
    this.indice = null;
    var self = this;
    this.aoMover = function (e) { self.mover(e); };
    this.aoSair = function () { self.indice = null; self.desenhar(); };
    this.aoClicar = function (e) { self.clicar(e); };
    this.canvas.addEventListener('mousemove', this.aoMover);
    this.canvas.addEventListener('mouseleave', this.aoSair);
    this.canvas.addEventListener('click', this.aoClicar);
    this.canvas.setAttribute('role', 'img');
    this.canvas.setAttribute('aria-label', this.descricao());
    this.observador = new ResizeObserver(function () { self.desenhar(); });
    this.observador.observe(this.canvas.parentNode);
    this.desenhar();
  }

  Chart.prototype.destroy = function () {
    this.observador.disconnect();
    this.canvas.removeEventListener('mousemove', this.aoMover);
    this.canvas.removeEventListener('mouseleave', this.aoSair);
    this.canvas.removeEventListener('click', this.aoClicar);
    this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
  };
  Chart.prototype.isDatasetVisible = function (i) { return !this.ocultas[i]; };
  Chart.prototype.getDatasetMeta = function (i) { return this.metas[i]; };

  // Leitor de tela: o gráfico em uma frase por série.
  Chart.prototype.descricao = function () {
    var rotulos = this.data.labels;
    return this.data.datasets.map(function (ds) {
      return (ds.label ? ds.label + ': ' : '') + ds.data.map(function (v, i) { return rotulos[i] + ' ' + Math.round(v); }).join(', ');
    }).join('. ');
  };

  Chart.prototype.escala = function () {
    var y = ler(this.options, 'scales.y', {});
    var valores = [0];
    this.data.datasets.forEach(function (ds, i) { if (this.isDatasetVisible(i)) valores = valores.concat(ds.data); }, this);
    var max = Math.max.apply(null, valores.concat(y.suggestedMax || 0));
    var min = Math.min.apply(null, valores.concat(y.suggestedMin || 0));
    if (max === min) max = min + 1;
    var inteiro = ler(y, 'ticks.precision') === 0 || valores.every(function (v) { return Number.isInteger(v); });
    var p = passo(max - min, ler(y, 'ticks.maxTicksLimit', 7) - 1, inteiro);
    max = Math.ceil(max / p) * p;
    min = Math.floor(min / p) * p;
    var marcas = [];
    for (var v = min; v <= max + p / 2; v += p) marcas.push(Math.abs(v) < p / 1e6 ? 0 : +v.toFixed(6));
    return { min: min, max: max, marcas: marcas };
  };

  Chart.prototype.desenhar = function () {
    var caixa = this.canvas.parentNode;
    var estilo = getComputedStyle(caixa);
    var w = caixa.clientWidth - parseFloat(estilo.paddingLeft) - parseFloat(estilo.paddingRight);
    var h = caixa.clientHeight - parseFloat(estilo.paddingTop) - parseFloat(estilo.paddingBottom);
    if (w <= 0 || h <= 0) return;
    var dpr = global.devicePixelRatio || 1, c = this.ctx;
    this.canvas.style.display = 'block';
    this.canvas.style.width = w + 'px';
    this.canvas.style.height = h + 'px';
    this.canvas.width = Math.round(w * dpr);
    this.canvas.height = Math.round(h * dpr);
    c.setTransform(dpr, 0, 0, dpr, 0, 0);

    var opcoes = this.options, rotulos = this.data.labels, self = this;
    var corX = ler(opcoes, 'scales.x.ticks.color', '#64748b'), corY = ler(opcoes, 'scales.y.ticks.color', '#64748b');
    var fonteX = ler(opcoes, 'scales.x.ticks.font.size', 12), fonteY = ler(opcoes, 'scales.y.ticks.font.size', 12);
    var formato = ler(opcoes, 'scales.y.ticks.callback', function (v) { return Number(v).toLocaleString('pt-BR'); });
    var escala = this.escala();
    var temLegenda = ler(opcoes, 'plugins.legend.display', true) !== false;

    c.font = fonteY + 'px ' + FONTE;
    var textos = escala.marcas.map(function (v) { return String(formato(v)); });
    var esquerda = Math.ceil(Math.max.apply(null, textos.map(function (t) { return c.measureText(t).width; }))) + 10;
    var topo = ler(opcoes, 'layout.padding.top', 8) + (temLegenda ? 30 : 0);
    var rotulosDatalabels = ler(opcoes, 'plugins.datalabels');
    if (rotulosDatalabels) topo += 14;
    var base = h - fonteX - 14 - ler(opcoes, 'layout.padding.bottom', 0);
    var largura = w - esquerda - 4, altura = base - topo;
    var py = function (v) { return base - (v - escala.min) / (escala.max - escala.min) * altura; };
    this.area = { esquerda: esquerda, topo: topo, base: base, largura: largura, w: w, h: h };

    c.textBaseline = 'middle';
    c.textAlign = 'right';
    escala.marcas.forEach(function (v, i) {
      c.strokeStyle = v === 0 ? 'rgba(100,116,139,.35)' : ler(opcoes, 'scales.y.grid.color', 'rgba(0,0,0,.06)');
      c.lineWidth = 1;
      c.beginPath(); c.moveTo(esquerda, Math.round(py(v)) + .5); c.lineTo(w, Math.round(py(v)) + .5); c.stroke();
      c.fillStyle = corY;
      c.fillText(textos[i], esquerda - 8, py(v));
    });

    var visiveis = this.data.datasets.map(function (_, i) { return i; }).filter(function (i) { return self.isDatasetVisible(i); });
    var faixa = largura / Math.max(1, rotulos.length);
    c.font = fonteX + 'px ' + FONTE;
    var maiorRotulo = Math.max.apply(null, rotulos.map(function (r) { return c.measureText(r).width; }).concat(1)) + 8;
    var pular = Math.max(1, Math.ceil(maiorRotulo / faixa));
    c.textAlign = 'center';
    c.textBaseline = 'top';
    c.fillStyle = corX;
    rotulos.forEach(function (r, i) { if (i % pular === 0) c.fillText(r, esquerda + faixa * (i + .5), h - fonteX - 4); });

    this.metas = this.data.datasets.map(function (ds, d) {
      var lugar = visiveis.indexOf(d);
      var vao = faixa * .8 / Math.max(1, visiveis.length);
      return { data: ds.data.map(function (v, i) {
        var larguraBarra = Math.min(vao * .9, ds.maxBarThickness || Infinity);
        return { x: esquerda + faixa * i + faixa * .1 + vao * (lugar + .5), y: py(v), base: py(0), width: larguraBarra };
      }) };
    });
    visiveis.forEach(function (d) {
      var ds = self.data.datasets[d];
      self.metas[d].data.forEach(function (b, i) {
        if (!ds.data[i]) return;
        var alturaBarra = Math.abs(b.base - b.y), raio = Math.min(ds.borderRadius || 0, b.width / 2, alturaBarra), cima = ds.data[i] >= 0;
        c.beginPath();
        c.roundRect(b.x - b.width / 2, Math.min(b.y, b.base), b.width, alturaBarra, cima ? [raio, raio, 0, 0] : [0, 0, raio, raio]);
        c.fillStyle = cor(ds.backgroundColor, i);
        c.fill();
        if (ds.borderWidth) { c.strokeStyle = cor(ds.borderColor, i); c.lineWidth = ds.borderWidth; c.stroke(); }
      });
    });

    if (rotulosDatalabels) {
      c.font = (ler(rotulosDatalabels, 'font.weight') || 600) + ' ' + ler(rotulosDatalabels, 'font.size', 11) + 'px ' + FONTE;
      c.fillStyle = rotulosDatalabels.color;
      c.textBaseline = 'bottom';
      visiveis.forEach(function (d) {
        self.metas[d].data.forEach(function (b, i) { c.fillText(rotulosDatalabels.formatter(self.data.datasets[d].data[i]), b.x, b.y - 4); });
      });
    }
    this.plugins.forEach(function (p) { if (p.afterDatasetsDraw) p.afterDatasetsDraw(self); });
    if (temLegenda) this.desenharLegenda();
    if (this.indice !== null) this.balao();
  };

  Chart.prototype.desenharLegenda = function () {
    var c = this.ctx, self = this, fim = ler(this.options, 'plugins.legend.align') === 'end';
    c.font = '600 11px ' + FONTE;
    c.textAlign = 'left';
    c.textBaseline = 'middle';
    var larguras = this.data.datasets.map(function (ds) { return c.measureText(ds.label || '').width + 34; });
    var total = larguras.reduce(function (s, l) { return s + l; }, 0);
    var x = fim ? this.area.w - total : (this.area.w - total) / 2;
    this.legenda = this.data.datasets.map(function (ds, i) {
      var visivel = self.isDatasetVisible(i);
      c.globalAlpha = visivel ? 1 : .45;
      c.fillStyle = cor(ds.backgroundColor, 0);
      c.beginPath(); c.arc(x + 6, 12, 5, 0, Math.PI * 2); c.fill();
      c.fillStyle = ler(self.options, 'plugins.legend.labels.color', '#475569');
      c.fillText(ds.label || '', x + 17, 12.5);
      if (!visivel) c.fillRect(x + 16, 12, larguras[i] - 34, 1);
      c.globalAlpha = 1;
      var item = { x: x, largura: larguras[i] - 8, i: i };
      x += larguras[i];
      return item;
    });
  };

  Chart.prototype.balao = function () {
    var c = this.ctx, i = this.indice, self = this, a = this.area;
    var rotulo = ler(this.options, 'plugins.tooltip.callbacks.label', function (p) {
      return (p.dataset.label ? p.dataset.label + ': ' : '') + Number(p.raw).toLocaleString('pt-BR');
    });
    var linhas = [];
    this.data.datasets.forEach(function (ds, d) {
      if (self.isDatasetVisible(d)) linhas.push(String(rotulo({ dataset: ds, datasetIndex: d, dataIndex: i, raw: ds.data[i], parsed: { x: i, y: ds.data[i] } })));
    });
    if (!linhas.length) return;
    c.font = '600 12px ' + FONTE;
    var largura = Math.max.apply(null, linhas.concat(this.data.labels[i]).map(function (t) { return c.measureText(t).width; })) + 20;
    var altura = 26 + linhas.length * 17;
    var centro = a.esquerda + a.largura / this.data.labels.length * (i + .5);
    var x = Math.max(2, Math.min(a.w - largura - 2, centro + 12)), y = Math.max(2, a.topo);
    c.fillStyle = '#1e293b';
    c.beginPath(); c.roundRect(x, y, largura, altura, 6); c.fill();
    c.fillStyle = '#fff';
    c.textAlign = 'left';
    c.textBaseline = 'top';
    c.fillText(this.data.labels[i], x + 10, y + 7);
    c.font = '12px ' + FONTE;
    linhas.forEach(function (t, n) { c.fillText(t, x + 10, y + 24 + n * 17); });
  };

  Chart.prototype.ponto = function (e) {
    var r = this.canvas.getBoundingClientRect();
    return { x: e.clientX - r.left, y: e.clientY - r.top };
  };
  Chart.prototype.itemDaLegenda = function (p) {
    return p.y > 24 ? undefined : this.legenda.find(function (l) { return p.x >= l.x && p.x <= l.x + l.largura; });
  };
  Chart.prototype.mover = function (e) {
    if (!this.area) return;
    var p = this.ponto(e), a = this.area, n = this.data.labels.length;
    this.canvas.style.cursor = this.itemDaLegenda(p) ? 'pointer' : '';
    var dentro = p.x >= a.esquerda && p.y >= a.topo && p.y <= a.base && n > 0;
    var i = dentro ? Math.min(n - 1, Math.floor((p.x - a.esquerda) / (a.largura / n))) : null;
    if (i !== this.indice) { this.indice = i; this.desenhar(); }
  };
  Chart.prototype.clicar = function (e) {
    var item = this.itemDaLegenda(this.ponto(e));
    if (item) { this.ocultas[item.i] = !this.ocultas[item.i]; this.desenhar(); }
  };

  global.Chart = Chart;
})(window);
