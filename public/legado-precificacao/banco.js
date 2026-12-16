// Banco da Precificação (ADR 0021). Em produção a tela falava direto com o Supabase; aqui as mesmas chamadas
// (sb.from('tabela').select().eq()...) viram pedidos às rotas do sistema. Só existe o que a tela usa.
(function (global) {
  'use strict';

  var contexto = global.MS_CONTEXTO;

  async function pedir(tabela, corpo) {
    var opcoes = { headers: { 'Accept': 'application/json' }, cache: 'no-store' };
    if (corpo) {
      opcoes.method = 'POST';
      opcoes.headers['Content-Type'] = 'application/json';
      opcoes.headers['X-CSRF-TOKEN'] = contexto.csrf;
      opcoes.body = JSON.stringify(corpo);
      // Termina de gravar mesmo se a pessoa fechar a aba (o navegador limita a 64 KB).
      opcoes.keepalive = opcoes.body.length < 60000;
    }
    var r = await fetch(contexto.registrosUrl + tabela, opcoes);
    var j = await r.json().catch(function () { return null; });
    if (r.ok && j && j.ok) return j.linhas;
    if (r.status === 401 || r.status === 419) throw new Error('sua sessão terminou, entre de novo');
    if (r.status === 403) throw new Error('você não tem permissão para isso');
    throw new Error((j && j.erro) || 'não foi possível falar com o sistema (' + r.status + ')');
  }

  // Coluna que identifica a linha; nas outras tabelas é o id.
  var CHAVES = { precificacao_config: 'chave', precificacao_produtos: 'produto_id', precificacao_revisoes: 'chave' };

  function comparar(a, b) {
    if (typeof a === 'number' && typeof b === 'number') return a - b;
    return String(a).localeCompare(String(b), 'pt-BR');
  }

  function Consulta(tabela) {
    this.tabela = tabela;
    this.filtros = [];
    this.ordens = [];
    this.acao = null;
  }
  var p = Consulta.prototype;
  p.select = function (colunas, opcoes) {
    this.colunas = colunas && colunas !== '*' ? colunas.split(',').map(function (c) { return c.trim(); }) : null;
    this.contar = !!(opcoes && opcoes.count);
    this.soContar = !!(opcoes && opcoes.head);
    return this;
  };
  p.insert = function (linhas) { this.acao = { acao: 'inserir', linhas: [].concat(linhas) }; return this; };
  p.upsert = function (linhas, opcoes) { this.acao = { acao: 'gravar', linhas: [].concat(linhas), manter: !!(opcoes && opcoes.ignoreDuplicates) }; return this; };
  p.update = function (valores) { this.acao = { acao: 'alterar', valores: valores }; return this; };
  p.delete = function () { this.acao = { acao: 'excluir' }; return this; };
  p.eq = function (coluna, valor) { this.filtros.push(function (l) { return l[coluna] != null && String(l[coluna]) === String(valor); }); return this; };
  p.in = function (coluna, valores) {
    var alvo = new Set((valores || []).map(String));
    this.filtros.push(function (l) { return l[coluna] != null && alvo.has(String(l[coluna])); });
    return this;
  };
  p.not = function (coluna, operador, valor) {
    if (operador !== 'is' || valor !== null) throw new Error('Filtro não suportado.');
    this.filtros.push(function (l) { return l[coluna] != null; });
    return this;
  };
  p.order = function (coluna, opcoes) { this.ordens.push({ coluna: coluna, sinal: opcoes && opcoes.ascending === false ? -1 : 1 }); return this; };
  p.limit = function (n) { this.limite = n; return this; };

  p.ler = async function () {
    var filtros = this.filtros;
    return (await pedir(this.tabela)).filter(function (l) { return filtros.every(function (f) { return f(l); }); });
  };
  p.executar = async function () {
    var self = this, linhas;
    if (this.acao && (this.acao.acao === 'alterar' || this.acao.acao === 'excluir')) {
      if (!this.filtros.length) throw new Error('Falta dizer qual registro mudar.');
      var coluna = CHAVES[this.tabela] || 'id';
      var chaves = (await this.ler()).map(function (l) { return String(l[coluna]); });
      linhas = chaves.length ? await pedir(this.tabela, Object.assign({ chaves: chaves }, this.acao)) : [];
    } else {
      linhas = this.acao ? await pedir(this.tabela, this.acao) : await this.ler();
    }
    var total = linhas.length;
    if (this.ordens.length) {
      linhas = linhas.slice().sort(function (a, b) {
        for (var i = 0; i < self.ordens.length; i++) {
          var o = self.ordens[i], x = a[o.coluna], y = b[o.coluna];
          // Vazios por último na ordem crescente e primeiro na decrescente, como no banco de origem.
          var r = x == null ? (y == null ? 0 : 1) : (y == null ? -1 : comparar(x, y));
          if (r) return r * o.sinal;
        }
        return 0;
      });
    }
    if (this.limite != null) linhas = linhas.slice(0, this.limite);
    if (this.colunas) {
      linhas = linhas.map(function (l) {
        var so = {};
        self.colunas.forEach(function (c) { so[c] = l[c] === undefined ? null : l[c]; });
        return so;
      });
    }
    return { data: this.soContar ? null : linhas, count: this.contar ? total : null, error: null };
  };
  // Como no original, o erro volta no resultado em vez de estourar.
  p.then = function (certo, errado) {
    return this.executar().catch(function (e) { return { data: null, count: null, error: { message: e.message } }; }).then(certo, errado);
  };

  global.sb = { from: function (tabela) { return new Consulta(tabela); } };
})(window);
