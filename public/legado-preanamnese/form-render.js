// ══════════════════════════════════════════════════════════════════
// PRÉ-CONSULTA v2: renderização dinâmica das perguntas via DOM API
// Cópia do legado (ADR 0014). As perguntas vêm na página (window.PA_CONTEXTO.dados);
// anexos e envio vão para o sistema, que confere tudo de novo. Antes: Supabase direto.
// A clínica edita as perguntas na tela Respostas Pré-anamnese.
// Usa document.createElement em vez de string HTML, zero risco de XSS.
// ══════════════════════════════════════════════════════════════════
(function(){
  'use strict';

  var CTX = window.PA_CONTEXTO || {};
  var SVG_NS = 'http://www.w3.org/2000/svg';

  // Envio de arquivos: o arquivo sobe para o sistema na hora em que a
  // paciente escolhe, antes do envio do formulário. O servidor confere
  // tamanho e tipo e guarda no disco privado da clínica, no envio assinado
  // desta página (CTX.envio).
  var LIMITE_MB = 50;
  var ARQUIVOS = [];     // tudo que a paciente escolheu nesta sessão
  var CATEGORIAS = {};   // id da categoria -> rótulo, para a revisão

  var $  = function(s,e){ return (e||document).querySelector(s); };
  var $$ = function(s,e){ return Array.prototype.slice.call((e||document).querySelectorAll(s)); };

  // Builder DOM. Nenhum atributo aceita HTML string.
  function el(tag, attrs, kids){
    var e = document.createElement(tag);
    if(attrs) for(var k in attrs){
      if(!Object.prototype.hasOwnProperty.call(attrs,k)) continue;
      var v = attrs[k];
      if(v == null) continue;
      if(k === 'text') e.textContent = v;
      else if(k === 'cls') e.className = v;
      else if(k === 'style' && typeof v === 'object') for(var s in v) e.style[s] = v[s];
      else if(k === 'onclick' || k === 'oninput' || k === 'onchange') e['on'+k.slice(2)] = v;
      else e.setAttribute(k, v);
    }
    if(kids){
      (kids.length !== undefined ? kids : [kids]).forEach(function(c){
        if(c == null || c === false) return;
        e.appendChild(c.nodeType ? c : document.createTextNode(String(c)));
      });
    }
    return e;
  }

  var CFG = null, ETAPAS = [], TOTAL = 0, atual = 1;
  var ICO_SEGUE  = 'M5 12h14M12 5l7 7-7 7';
  var ICO_ENVIAR = 'M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z';

  function boot(){
    Promise.resolve(CTX.dados)
    .then(function(dados){
      if(!dados || !dados.etapas || !dados.etapas.length){
        throw new Error('config vazia');
      }
      CFG = dados;
      ETAPAS = CFG.etapas;
      TOTAL = ETAPAS.length;
      renderizarEtapas();
      inicializar();
    })
    .catch(function(e){
      console.error('[pre-consulta] falha ao carregar perguntas:', e);
      var c = $('#etapas-container');
      if(c) c.appendChild(
        el('div', {cls:'cartao'}, [
          el('div', {cls:'cartao-corpo', style:{textAlign:'center', padding:'32px'}}, [
            el('p', {style:{color:'#a4675d', fontSize:'15px', marginBottom:'8px', fontWeight:'600'}, text: 'Não conseguimos carregar o formulário agora.'}),
            el('p', {style:{color:'#6a6a6a', fontSize:'13px'}, text: 'Tente atualizar a página em alguns instantes.'})
          ])
        ])
      );
    });
  }

  function svgEl(tagName, attrs){
    var e = document.createElementNS(SVG_NS, tagName);
    if(attrs) for(var k in attrs) if(Object.prototype.hasOwnProperty.call(attrs,k)) e.setAttribute(k, attrs[k]);
    return e;
  }
  function svgTick(){
    var span = el('span', {cls:'tick'});
    var svg = svgEl('svg', {viewBox:'0 0 24 24'});
    var poly = svgEl('polyline', {points:'20 6 9 17 4 12'});
    svg.appendChild(poly); span.appendChild(svg);
    return span;
  }

  // Ícone de traço simples, no mesmo molde do svgTick.
  function svgIco(paths){
    var s = document.createElementNS('http://www.w3.org/2000/svg','svg');
    s.setAttribute('viewBox','0 0 24 24'); s.setAttribute('fill','none');
    s.setAttribute('stroke','currentColor'); s.setAttribute('stroke-width','1.8');
    s.setAttribute('stroke-linecap','round'); s.setAttribute('stroke-linejoin','round');
    paths.forEach(function(d){
      var pa = document.createElementNS('http://www.w3.org/2000/svg','path');
      pa.setAttribute('d', d); s.appendChild(pa);
    });
    return s;
  }

  var MESES = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho',
               'Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];

  // Tipos de resposta que a paciente digita num campo de texto simples.
  function ehTexto(t){
    return t === 'text' || t === 'cpf' || t === 'textarea' || t === 'tel' || t === 'select' || t === 'data';
  }

  // ══════════ ENVIO DE ARQUIVOS ══════════
  // O arquivo sobe assim que é escolhido, com barra de progresso, e não
  // no "Enviar formulário". Assim a paciente vê o que já foi e o envio
  // final não trava esperando megabytes.
  function renderArquivos(c){
    var box = el('div', {cls:'arquivos', 'data-arquivos':c.id});
    (c.categorias||[]).forEach(function(cat){
      CATEGORIAS[cat.id] = cat.label;
      var input = el('input', {type:'file', multiple:''});
      input.setAttribute('data-categoria', cat.id);
      if(cat.aceita) input.setAttribute('accept', cat.aceita);
      var btn = el('label', {cls:'arq-btn'}, [
        svgIco(['M12 16V4','M7 9l5-5 5 5','M4 20h16']),
        document.createTextNode('Adicionar'),
        input
      ]);
      var lista = el('ul', {cls:'arq-lista'});
      lista.setAttribute('data-lista', cat.id);
      box.appendChild(el('div', {cls:'arq-cat'}, [
        el('div', {cls:'arq-topo'}, [el('span', {cls:'arq-nome', text:cat.label}), btn]),
        lista
      ]));
      input.addEventListener('change', function(){
        Array.prototype.slice.call(input.files || []).forEach(function(f){ adicionarArquivo(cat.id, f); });
        input.value = '';
      });
    });
    box.appendChild(el('p', {cls:'arq-dica', text:'Fotos, PDF ou vídeo, até ' + LIMITE_MB + ' MB cada. Se um arquivo for maior, pode enviar pelo WhatsApp da clínica.'}));
    return box;
  }

  function adicionarArquivo(categoria, f){
    var a = { categoria:categoria, nome:f.name, tamanho:f.size, tipo:f.type || '', estado:'enviando', progresso:0 };
    ARQUIVOS.push(a);

    if(f.size > LIMITE_MB * 1048576){
      a.estado = 'erro';
      a.erro = 'Maior que ' + LIMITE_MB + ' MB. Envie pelo WhatsApp.';
      desenharItemArquivo(a);
      return;
    }
    desenharItemArquivo(a);

    var xhr = new XMLHttpRequest();
    a.xhr = xhr;
    xhr.open('POST', CTX.arquivoUrl);
    xhr.setRequestHeader('X-CSRF-TOKEN', CTX.csrf || '');
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.upload.onprogress = function(ev){
      if(!ev.lengthComputable) return;
      a.progresso = Math.min(99, Math.round(ev.loaded / ev.total * 100));
      desenharItemArquivo(a);
    };
    xhr.onload = function(){
      var resp = null;
      try{ resp = JSON.parse(xhr.responseText); }catch(e){}
      if(xhr.status >= 200 && xhr.status < 300 && resp && resp.path){
        a.path = resp.path;
        a.estado = 'ok'; a.progresso = 100;
        guardarRascunho();
      } else {
        a.estado = 'erro';
        a.erro = (xhr.status === 413) ? 'Arquivo grande demais. Envie pelo WhatsApp.'
               : (xhr.status === 415 || /mime/i.test(xhr.responseText)) ? 'Tipo de arquivo não aceito.'
               : (resp && resp.erro) ? resp.erro
               : 'Não foi possível enviar. Tente de novo.';
        console.error('[pre-consulta] upload', xhr.status, xhr.responseText);
      }
      desenharItemArquivo(a);
    };
    xhr.onerror = function(){ a.estado = 'erro'; a.erro = 'Sem conexão. Tente de novo.'; desenharItemArquivo(a); };
    var fd = new FormData();
    fd.append('arquivo', f);
    fd.append('categoria', categoria);
    fd.append('envio', CTX.envio || '');
    xhr.send(fd);
  }

  function desenharItemArquivo(a){
    var lista = $('[data-lista="' + a.categoria + '"]');
    if(!lista) return;
    if(!a._li){ a._li = el('li', {cls:'arq-item'}); lista.appendChild(a._li); }
    var li = a._li;
    while(li.firstChild) li.removeChild(li.firstChild);
    li.className = 'arq-item ' + a.estado;

    var meio = el('div', {cls:'arq-info'}, [
      el('span', {cls:'arq-arquivo', text:a.nome}),
      el('span', {cls:'arq-meta', text: a.estado === 'erro' ? a.erro
                 : a.estado === 'enviando' ? ('enviando ' + a.progresso + '%')
                 : tamanhoBR(a.tamanho) })
    ]);
    li.appendChild(meio);

    if(a.estado === 'enviando'){
      var barra = el('span', {cls:'arq-barra'});
      barra.appendChild(el('i', {style:{width:a.progresso + '%'}}));
      li.appendChild(barra);
    }

    var x = el('button', {type:'button', cls:'arq-x', 'aria-label':'Remover ' + a.nome}, [svgIco(['M6 6l12 12','M18 6L6 18'])]);
    x.addEventListener('click', function(){
      if(a.xhr && a.estado === 'enviando') try{ a.xhr.abort(); }catch(e){}
      var i = ARQUIVOS.indexOf(a);
      if(i >= 0) ARQUIVOS.splice(i, 1);
      if(li.parentNode) li.parentNode.removeChild(li);
      guardarRascunho();
    });
    li.appendChild(x);
  }

  function arquivosProntos(){
    return ARQUIVOS.filter(function(a){ return a.estado === 'ok'; }).map(function(a){
      return { categoria:a.categoria, nome:a.nome, path:a.path, tamanho:a.tamanho, tipo:a.tipo };
    });
  }
  function arquivosSubindo(){
    return ARQUIVOS.some(function(a){ return a.estado === 'enviando'; });
  }

  // Dentro de uma pergunta, o título do bloco já é o texto da pergunta.
  // Então o rótulo da linha só ajuda quando o campo tem nome próprio, ou
  // quando são vários campos numerados (os 3 motivos), onde o texto de
  // exemplo é o que diferencia um do outro. Fora isso, "Resposta" lê
  // melhor do que o id interno do campo.
  function rotuloRevisao(c){
    if(c.label) return c.label;
    if(c.tipo === 'text_numerado' && c.placeholder) return c.placeholder;
    return 'Resposta';
  }

  function dataBRdeIso(iso){
    if(!iso) return '';
    var p = iso.split('-');
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : iso;
  }

  function tamanhoBR(b){
    if(b >= 1048576) return (b/1048576).toFixed(1).replace('.',',') + ' MB';
    return Math.max(1, Math.round(b/1024)) + ' KB';
  }

  // Tira acento e caractere estranho: o Storage recusa alguns, e nome de
  // arquivo de celular costuma vir com espaço e parêntese.
  function renderCampo(c){
    if(c.tipo === 'text' || c.tipo === 'cpf' || c.tipo === 'textarea' || c.tipo === 'tel' || c.tipo === 'data'){
      var div = el('div', {cls:'campo'});
      if(c.label) div.appendChild(el('label', {'for':'f-'+c.id, text:c.label}));
      var inp;
      if(c.tipo === 'textarea'){
        inp = el('textarea', {id:'f-'+c.id, name:c.id, rows:'4'});
      } else {
        var htmlTipo = c.tipo === 'data' ? 'date' : (c.tipo === 'tel' ? 'tel' : 'text');
        inp = el('input', {type:htmlTipo, id:'f-'+c.id, name:c.id});
        if(c.tipo === 'cpf'){ inp.setAttribute('inputmode','numeric'); inp.setAttribute('maxlength','14'); }
        if(c.tipo === 'tel'){ inp.setAttribute('inputmode','tel'); inp.setAttribute('maxlength','15'); }
        // Data de nascimento não pode ser no futuro.
        if(c.tipo === 'data') inp.setAttribute('max', new Date().toISOString().slice(0,10));
      }
      if(c.placeholder) inp.setAttribute('placeholder', c.placeholder);
      if(c.autocomplete) inp.setAttribute('autocomplete', c.autocomplete);
      if(c.required) inp.setAttribute('required', '');
      div.appendChild(inp);
      div.appendChild(el('span', {cls:'msg'}, [el('b')]));
      return div;
    }

    if(c.tipo === 'select'){
      var dv = el('div', {cls:'campo'});
      if(c.label) dv.appendChild(el('label', {'for':'f-'+c.id, text:c.label}));
      var sel = el('select', {id:'f-'+c.id, name:c.id});
      // primeira opção vazia: o <select> nativo não tem placeholder
      var vazia = el('option', {value:'', text:c.placeholder || 'Selecione'});
      vazia.disabled = true; vazia.selected = true;
      sel.appendChild(vazia);
      (c.opcoes||[]).forEach(function(op){
        var o = el('option', {value:op.valor, text:op.valor});
        if(op.condicional) o.setAttribute('data-condicional', op.condicional);
        sel.appendChild(o);
      });
      if(c.required) sel.setAttribute('required','');
      dv.appendChild(sel);
      dv.appendChild(el('span', {cls:'msg'}, [el('b')]));
      return dv;
    }

    if(c.tipo === 'arquivos') return renderArquivos(c);

    if(c.tipo === 'text_numerado'){
      var frag = document.createDocumentFragment();
      var mot = el('div', {cls:'motivo'}, [el('b', {text: String(c.n||'')})]);
      var inp = el('input', {type:'text', id:'f-'+c.id, name:c.id});
      if(c.placeholder) inp.setAttribute('placeholder', c.placeholder);
      if(c.required) inp.setAttribute('required', '');
      mot.appendChild(inp);
      frag.appendChild(mot);
      if(c.erro_faltando){
        var wrap = el('div', {cls:'campo erro', id:'wrap-'+c.id, style:{display:'none'}}, [
          el('span', {cls:'msg'}, [el('b', {text: c.erro_faltando})])
        ]);
        frag.appendChild(wrap);
      }
      return frag;
    }
    if(c.tipo === 'checkbox'){
      var frag = document.createDocumentFragment();
      if(c.label) frag.appendChild(el('p', {cls:'sub-t', text: c.label}));
      var cls = 'opcoes' + (c.colunas === 2 ? ' duas' : '');
      var grupo = el('div', {cls: cls, 'data-grupo': c.id});
      (c.opcoes||[]).forEach(function(op){
        var inp = el('input', {type:'checkbox', name: c.id, value: op.valor});
        if(op.exclusivo) inp.setAttribute('data-exclusivo', '1');
        if(op.condicional) inp.setAttribute('data-condicional', op.condicional);
        grupo.appendChild(el('label', {cls:'opt'}, [inp, svgTick(), el('span', {text: op.valor})]));
      });
      frag.appendChild(grupo);
      frag.appendChild(el('span', {cls:'contador', 'data-contador': c.id}));
      if(c.required) frag.appendChild(avisoFaltando(c));
      return frag;
    }
    if(c.tipo === 'radio'){
      var box = el('div', {cls:'escolha'});
      (c.opcoes||[]).forEach(function(op){
        var inp = el('input', {type:'radio', name: c.id, value: op.valor});
        if(op.condicional) inp.setAttribute('data-condicional', op.condicional);
        box.appendChild(el('label', {cls:'esc'}, [inp, document.createTextNode(op.valor)]));
      });
      if(!c.required) return box;
      var fr = document.createDocumentFragment();
      fr.appendChild(box);
      fr.appendChild(avisoFaltando(c));
      return fr;
    }
    return document.createDocumentFragment();
  }

  // Escolha obrigatória: o legado não conferia (o primeiro botão sempre tem valor).
  function avisoFaltando(c){
    return el('div', {cls:'campo erro', id:'wrap-'+c.id, style:{display:'none'}}, [
      el('span', {cls:'msg'}, [el('b', {text: c.erro_faltando || 'Preenche esse campo, por favor.'})])
    ]);
  }

  function renderCondicional(chave, c){
    var innerNode;
    if(c.tipo === 'text'){
      innerNode = el('div', {cls:'campo'});
      if(c.label) innerNode.appendChild(el('label', {'for':'f-'+c.id, text: c.label}));
      var inp = el('input', {type:'text', id:'f-'+c.id, name:c.id});
      if(c.placeholder) inp.setAttribute('placeholder', c.placeholder);
      innerNode.appendChild(inp);
    } else {
      innerNode = renderCampo(c);
    }
    return el('div', {cls:'cond', id:'cond-'+chave}, [
      el('div', {}, [el('div', {cls:'cond-i'}, [innerNode])])
    ]);
  }

  function renderEtapa(e, idx){
    var num = idx + 1;
    var sec = el('section', {cls: 'etapa' + (idx === 0 ? ' ativa' : ''), 'data-etapa': String(num)});
    if(e.tipo === 'dados_pessoais'){
      var card = el('div', {cls:'cartao'}, [
        el('h2', {cls:'cartao-titulo', text: e.titulo || 'Seus dados'})
      ]);
      var body = el('div', {cls:'cartao-corpo'});
      (e.campos||[]).forEach(function(c){ body.appendChild(renderCampo(c)); });
      card.appendChild(body);
      sec.appendChild(card);
      return sec;
    }
    if(e.tipo === 'pergunta'){
      var card = el('div', {cls:'cartao'});
      var body = el('div', {cls:'cartao-corpo', style:{marginTop:'0'}});
      var q = el('div', {cls:'q'});
      if(e.num) q.appendChild(el('span', {cls:'q-num', text: e.num}));
      if(e.label) q.appendChild(el('label', {cls:'q-label', text: e.label}));
      if(e.help) q.appendChild(el('p', {cls:'q-help', text: e.help}));
      if(e.diagrama){
        var fig = el('figure', {cls:'anat'});
        var svg = svgEl('svg', {viewBox:'0 0 860 640', role:'img', 'aria-label':'Diagrama anatômico'});
        var use = svgEl('use'); use.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', '#diagrama-' + e.diagrama);
        use.setAttribute('href', '#diagrama-' + e.diagrama);
        svg.appendChild(use); fig.appendChild(svg);
        q.appendChild(fig);
      }
      (e.campos||[]).forEach(function(c){ q.appendChild(renderCampo(c)); });
      if(e.condicionais){
        Object.keys(e.condicionais).forEach(function(k){ q.appendChild(renderCondicional(k, e.condicionais[k])); });
      }
      body.appendChild(q); card.appendChild(body); sec.appendChild(card);
      return sec;
    }
    if(e.tipo === 'revisao'){
      var card = el('div', {cls:'cartao'}, [el('h2', {cls:'cartao-titulo', text: e.titulo || 'Confira suas respostas'})]);
      if(e.subtitulo) card.appendChild(el('p', {cls:'cartao-sub', text: e.subtitulo}));
      card.appendChild(el('div', {cls:'cartao-corpo'}, [el('div', {id:'revisao'})]));
      sec.appendChild(card);
      if(e.sigilo){
        var sig = el('div', {cls:'sigilo'});
        var svg = svgEl('svg', {viewBox:'0 0 24 24', 'stroke-linecap':'round', 'stroke-linejoin':'round'});
        svg.appendChild(svgEl('rect', {x:'4', y:'10', width:'16', height:'10', rx:'2'}));
        svg.appendChild(svgEl('path', {d:'M8 10V7a4 4 0 0 1 8 0v3'}));
        sig.appendChild(svg);
        sig.appendChild(el('p', {text: e.sigilo}));
        sec.appendChild(sig);
      }
      return sec;
    }
    return sec;
  }

  function renderizarEtapas(){
    var c = $('#etapas-container');
    while(c.firstChild) c.removeChild(c.firstChild);
    ETAPAS.forEach(function(e, i){ c.appendChild(renderEtapa(e, i)); });
  }

  function irPara(n, semRolar){
    var alvo = $('.etapa[data-etapa="'+n+'"]');
    if(!alvo) return;
    $$('.etapa').forEach(function(s){ s.classList.remove('ativa'); });
    alvo.classList.add('ativa');
    atual = n;
    pintar();
    if(!semRolar) window.scrollTo({top:0, behavior:'smooth'});
  }

  function pintar(){
    var e = ETAPAS[atual-1] || {};
    $('#barra').style.width = ((atual / TOTAL) * 100) + '%';
    $('#btnVolta').hidden = (atual === 1);
    var acao = e.acao || (atual === TOTAL ? 'Enviar formulário' : 'Continuar');
    $('#btnTxt').textContent = acao;
    // Ícone: substitui o <path> do svg preservando o container
    var ico = $('#btnIco');
    while(ico.firstChild) ico.removeChild(ico.firstChild);
    ico.appendChild(svgEl('path', {d: (atual === TOTAL) ? ICO_ENVIAR : ICO_SEGUE}));
  }

  function cpfValido(c){
    if(c.length !== 11 || /^(\d)\1{10}$/.test(c)) return false;
    var soma = 0, resto, i;
    for(i=1; i<=9; i++) soma += parseInt(c.charAt(i-1),10) * (11-i);
    resto = (soma*10)%11; if(resto===10||resto===11) resto=0;
    if(resto !== parseInt(c.charAt(9),10)) return false;
    soma=0;
    for(i=1; i<=10; i++) soma += parseInt(c.charAt(i-1),10) * (12-i);
    resto = (soma*10)%11; if(resto===10||resto===11) resto=0;
    return resto === parseInt(c.charAt(10),10);
  }

  function erroCampo(input, texto){
    var campo = input.closest('.campo');
    if(!campo) return;
    campo.classList.add('erro');
    var msg = $('.msg b', campo); if(msg) msg.textContent = texto;
    input.focus({preventScroll:true});
    campo.scrollIntoView({behavior:'smooth', block:'center'});
  }

  function validar(numEtapa){
    var etapa = ETAPAS[numEtapa - 1];
    if(!etapa) return true;
    if(etapa.tipo === 'dados_pessoais'){
      var nomeI = $('input[name="nome"]');
      if(nomeI){
        var partes = nomeI.value.trim().split(/\s+/).filter(function(t){ return t.length >= 2; });
        if(partes.length < 2){ erroCampo(nomeI, 'Digite seu nome completo, nome e sobrenome.'); return false; }
      }
      var cpfI = $('input[name="cpf"]');
      if(cpfI){
        var d = cpfI.value.replace(/\D/g,'');
        if(d.length < 11){ erroCampo(cpfI, 'CPF incompleto, faltam números.'); return false; }
        if(!cpfValido(d)){ erroCampo(cpfI, 'Confira o CPF: parece ter algum número trocado.'); return false; }
      }
      return true;
    }
    if(etapa.tipo === 'pergunta' && etapa.campos){
      // Não deixa avançar com arquivo ainda subindo: o envio final só
      // guarda os que terminaram, e a paciente perderia o anexo sem aviso.
      if(arquivosSubindo() && etapa.campos.some(function(c){ return c.tipo === 'arquivos'; })){
        alert('Espere os arquivos terminarem de enviar.');
        return false;
      }
      for(var i=0; i<etapa.campos.length; i++){
        var c = etapa.campos[i];
        if(!c.required) continue;
        if(c.tipo === 'radio' || c.tipo === 'checkbox'){
          if(marcados(c.id).length) continue;
          var wf = $('#wrap-'+c.id);
          if(wf){ wf.style.display = 'block'; wf.scrollIntoView({behavior:'smooth', block:'center'}); }
          return false;
        }
        // select e textarea não são <input>; busca por qualquer um deles
        var input = $('[name="'+c.id+'"]');
        if(!input) continue;
        if(!input.value.trim()){
          if(c.erro_faltando){
            var w = $('#wrap-'+c.id);
            if(w) w.style.display = 'block';
            input.focus({preventScroll:true});
            input.scrollIntoView({behavior:'smooth', block:'center'});
          } else {
            erroCampo(input, 'Preenche esse campo, por favor.');
          }
          return false;
        }
      }
    }
    return true;
  }

  function marcados(nome){ return $$('input[name="'+nome+'"]:checked').map(function(c){ return c.value; }); }
  function sincronizar(input){ var opt = input.closest('.opt'); if(opt) opt.classList.toggle('on', input.checked); }
  function atualizarContador(nome){
    var alvo = $('[data-contador="'+nome+'"]');
    if(!alvo) return;
    var n = marcados(nome).length;
    alvo.textContent = n + (n === 1 ? ' item marcado' : ' itens marcados');
    alvo.classList.toggle('on', n > 0);
  }
  function val(n){ var e = $('#form [name="'+n+'"]'); return e ? e.value.trim() : ''; }

  function ligarEventos(){
    $('#btnFrente').addEventListener('click', function(){
      if(atual === TOTAL){ enviar(); return; }
      if(!validar(atual)) return;
      var prox = atual + 1;
      if(prox === TOTAL) montarRevisao();
      irPara(prox);
    });
    $('#btnVolta').addEventListener('click', function(){ if(atual > 1) irPara(atual - 1); });

    $$('.opcoes input[type="checkbox"]').forEach(function(input){
      input.addEventListener('change', function(){
        var grupo = input.closest('.opcoes');
        var nome  = grupo.dataset.grupo;
        var exclusivo = $('input[data-exclusivo]', grupo);
        if(exclusivo){
          if(input.dataset.exclusivo && input.checked){
            $$('input[type="checkbox"]', grupo).forEach(function(o){
              if(o !== input){ o.checked = false; sincronizar(o); }
            });
          } else if(input.checked && exclusivo.checked){
            exclusivo.checked = false; sincronizar(exclusivo);
          }
        }
        sincronizar(input);
        atualizarContador(nome);
        var wfc = $('#wrap-'+nome); if(wfc) wfc.style.display = 'none';
        var cond = input.dataset.condicional;
        if(cond){
          var caixa = $('#cond-'+cond);
          if(caixa) caixa.classList.toggle('on', input.checked);
        }
        guardarRascunho();
      });
    });

    $$('.escolha input[type="radio"]').forEach(function(r){
      r.addEventListener('change', function(){
        var escBox = r.closest('.escolha');
        $$('.esc', escBox).forEach(function(s){ s.classList.toggle('on', $('input',s).checked); });
        var nome = r.name;
        var wfr = $('#wrap-'+nome); if(wfr) wfr.style.display = 'none';
        ETAPAS.forEach(function(e){
          if(!e.campos) return;
          e.campos.forEach(function(c){
            if(c.id === nome && c.tipo === 'radio'){
              (c.opcoes||[]).forEach(function(op){
                if(!op.condicional) return;
                var caixa = $('#cond-'+op.condicional);
                if(caixa){
                  var ativa = r.value === op.valor && r.checked;
                  caixa.classList.toggle('on', ativa);
                  if(!ativa){
                    $$('input[type="checkbox"]', caixa).forEach(function(cb){ cb.checked = false; sincronizar(cb); });
                  }
                }
              });
            }
          });
        });
        guardarRascunho();
      });
    });

    // Menu suspenso: precisa abrir a pergunta extra igual aos botoes lado a lado.
    // O <select> dispara "change" nele mesmo, nunca na opcao, entao a dica de
    // qual pergunta extra abrir viaja no proprio <option> (data-condicional).
    $$('#form select').forEach(function(menu){
      menu.addEventListener('change', function(){
        var campo = menu.closest('.campo');
        if(campo) campo.classList.remove('erro');
        $$('option', menu).forEach(function(op){
          var chave = op.getAttribute('data-condicional');
          if(!chave) return;
          var caixa = $('#cond-'+chave);
          if(!caixa) return;
          var ativa = op.selected;
          caixa.classList.toggle('on', ativa);
          if(!ativa){
            $$('input[type="checkbox"]', caixa).forEach(function(cb){ cb.checked = false; sincronizar(cb); });
          }
        });
        guardarRascunho();
      });
    });

    $$('.campo input').forEach(function(i){
      i.addEventListener('input', function(){
        var c = i.closest('.campo');
        if(c) c.classList.remove('erro');
      });
    });

    var m1 = $('input[name="motivo1"]');
    if(m1) m1.addEventListener('input', function(){
      var w = $('#wrap-motivo1'); if(w) w.style.display = 'none';
    });

    var cpfI = $('input[name="cpf"]');
    if(cpfI){
      cpfI.addEventListener('input', function(e){
        var v = e.target.value.replace(/\D/g,'').slice(0,11);
        if(v.length > 9)      v = v.slice(0,3)+'.'+v.slice(3,6)+'.'+v.slice(6,9)+'-'+v.slice(9);
        else if(v.length > 6) v = v.slice(0,3)+'.'+v.slice(3,6)+'.'+v.slice(6);
        else if(v.length > 3) v = v.slice(0,3)+'.'+v.slice(3);
        e.target.value = v;
      });
    }

    // Telefone: vale para qualquer campo do tipo "tel" que a Dra. criar,
    // não só um id fixo, porque as perguntas são montadas pela config.
    $$('#form input[type="tel"]').forEach(function(t){
      t.addEventListener('input', function(e){
        var v = e.target.value.replace(/\D/g,'').slice(0,11);
        if(v.length > 6)      v = '('+v.slice(0,2)+') '+v.slice(2,7)+'-'+v.slice(7);
        else if(v.length > 2) v = '('+v.slice(0,2)+') '+v.slice(2);
        else if(v.length > 0) v = '('+v;
        e.target.value = v;
      });
    });

    $$('.anat').forEach(function(f){
      f.addEventListener('click', function(){
        var lupa = $('#lupa');
        lupa.classList.add('on');
        document.body.style.overflow = 'hidden';
      });
    });

    $$('#form input').forEach(function(i){ i.addEventListener('input', guardarRascunho); });
  }

  function coletar(){
    var respostas = {};
    ETAPAS.forEach(function(e){
      if(e.campos){
        e.campos.forEach(function(c){
          if(c.id === 'nome' || c.id === 'cpf') return;
          if(c.tipo === 'checkbox'){
            var m = marcados(c.id);
            if(m.length) respostas[c.id] = m;
          } else if(c.tipo === 'radio'){
            var r = $('input[name="'+c.id+'"]:checked');
            if(r) respostas[c.id] = r.value;
          } else if(c.tipo === 'arquivos'){
            var arq = arquivosProntos();
            if(arq.length) respostas[c.id] = arq;
          } else {
            // text, cpf, text_numerado, textarea, tel, data e select
            var v = val(c.id);
            if(v) respostas[c.id] = v;
          }
        });
      }
      if(e.condicionais){
        Object.keys(e.condicionais).forEach(function(k){
          var c = e.condicionais[k];
          if(c.tipo === 'text'){
            var v = val(c.id); if(v) respostas[c.id] = v;
          } else if(c.tipo === 'checkbox'){
            var m = marcados(c.id); if(m.length) respostas[c.id] = m;
          }
        });
      }
    });
    return { nome: val('nome'), cpf: val('cpf'), respostas: respostas };
  }

  function bloco(titulo, etapaNum){
    var s = el('div', {cls:'rev'});
    var topo = el('div', {cls:'rev-topo'});
    topo.appendChild(el('h3', {cls:'rev-titulo', text: titulo}));
    var b = el('button', {type:'button', cls:'link', text:'Editar'});
    b.addEventListener('click', function(){ irPara(etapaNum); });
    topo.appendChild(b);
    s.appendChild(topo);
    var dl = el('dl'); s.appendChild(dl); s._dl = dl;
    return s;
  }
  function item(sec, rotulo, valor){
    if(!valor) return;
    sec._dl.appendChild(el('div', {cls:'rev-item'}, [
      el('dt', {text: rotulo}),
      el('dd', {text: valor})
    ]));
  }
  function montarRevisao(){
    var alvo = $('#revisao'); if(!alvo) return;
    while(alvo.firstChild) alvo.removeChild(alvo.firstChild);
    ETAPAS.forEach(function(e, idx){
      var num = idx + 1;
      if(e.tipo === 'dados_pessoais'){
        var s = bloco(e.titulo || 'Seus dados', num);
        (e.campos||[]).forEach(function(c){ item(s, c.label || c.id, val(c.id)); });
        if(s._dl.children.length) alvo.appendChild(s);
      } else if(e.tipo === 'pergunta'){
        var titulo = (e.num ? e.num + ' · ' : '') + (e.label || '');
        var s = bloco(titulo, num);
        (e.campos||[]).forEach(function(c){
          if(c.tipo === 'checkbox'){
            var m = marcados(c.id);
            if(m.length) item(s, c.label || 'Marcados', m.join(' · '));
          } else if(c.tipo === 'radio'){
            var r = $('input[name="'+c.id+'"]:checked');
            if(r) item(s, c.label || 'Resposta', r.value);
          } else if(c.tipo === 'arquivos'){
            // agrupa por categoria, com o rótulo que a Dra. deu
            var porCat = {};
            arquivosProntos().forEach(function(a){ (porCat[a.categoria] = porCat[a.categoria] || []).push(a.nome); });
            Object.keys(porCat).forEach(function(k){ item(s, CATEGORIAS[k] || k, porCat[k].join('\n')); });
          } else if(c.tipo === 'data'){
            item(s, rotuloRevisao(c), dataBRdeIso(val(c.id)));
          } else {
            item(s, rotuloRevisao(c), val(c.id));
          }
        });
        if(e.condicionais){
          Object.keys(e.condicionais).forEach(function(k){
            var c = e.condicionais[k];
            if(c.tipo === 'text'){ item(s, c.label || k, val(c.id)); }
            else if(c.tipo === 'checkbox'){
              var m = marcados(c.id);
              if(m.length) item(s, c.label || k, m.join(' · '));
            }
          });
        }
        if(s._dl.children.length) alvo.appendChild(s);
      }
    });
  }

  function enviar(){
    var btn = $('#btnFrente'), txt = $('#btnTxt');
    btn.disabled = true; btn.classList.add('enviando'); txt.textContent = 'Enviando...';
    var payload = coletar();
    if(!payload.nome || !payload.cpf){
      alert('Falta preencher nome ou CPF. Volte à primeira etapa.');
      btn.disabled = false; btn.classList.remove('enviando'); txt.textContent = 'Enviar formulário';
      return;
    }
    payload.envio = CTX.envio || '';
    fetch(CTX.enviarUrl, {
      method:'POST',
      headers:{
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': CTX.csrf || ''
      },
      body: JSON.stringify(payload)
    })
    .then(function(res){
      if(res.ok){
        apagarRascunho();
        mostrarSucesso();
        return;
      }
      return res.json().catch(function(){ return {}; }).then(function(j){
        var e = new Error('HTTP ' + res.status);
        if(res.status === 422 && j && j.erro) e.aviso = j.erro;
        throw e;
      });
    })
    .catch(function(e){
      btn.disabled = false; btn.classList.remove('enviando'); txt.textContent = 'Enviar formulário';
      alert((e && e.aviso) || 'Não conseguimos enviar agora. Confira sua conexão e tente novamente em instantes. Suas respostas continuam guardadas aqui.');
    });
  }

  function mostrarSucesso(){
    $$('.etapa').forEach(function(s){ s.classList.remove('ativa'); });
    $('#nav').style.display = 'none';
    var r = $('#rascunho'); if(r) r.classList.remove('on');
    $('#barra').style.width = '100%';
    var suc = (CFG && CFG.sucesso) || {};
    var e = $('#sucesso');
    if(suc.titulo){ var h2 = e.querySelector('h2'); if(h2) h2.textContent = suc.titulo; }
    if(suc.texto){
      var p = e.querySelector('p');
      if(p){
        while(p.firstChild) p.removeChild(p.firstChild);
        String(suc.texto).split(/\n/).forEach(function(t, i){
          if(i > 0) p.appendChild(document.createElement('br'));
          p.appendChild(document.createTextNode(t));
        });
      }
    }
    if(suc.assinatura){ var a = e.querySelector('.assinatura'); if(a) a.textContent = suc.assinatura; }
    e.classList.add('on');
    window.scrollTo({top:0, behavior:'smooth'});
  }

  var CHAVE = 'preconsulta_rascunho_v4', VALIDADE_DIAS = 7, timerSalvar = null;
  function rascunhoAindaVale(r){ if(!r || !r.ts) return false; return ((Date.now() - r.ts) / 86400000) <= VALIDADE_DIAS; }
  function estadoAtual(){
    var d = { campos: {}, listas: {}, radios: {}, etapa: atual };
    $$('#form input[type="text"], #form input[type="tel"], #form input[type="date"], #form textarea, #form select')
      .forEach(function(i){ if(i.value && i.name) d.campos[i.name] = i.value; });
    ETAPAS.forEach(function(e){
      if(e.campos) e.campos.forEach(function(c){
        if(c.tipo === 'checkbox'){ var m = marcados(c.id); if(m.length) d.listas[c.id] = m; }
        else if(c.tipo === 'radio'){ var r = $('input[name="'+c.id+'"]:checked'); if(r) d.radios[c.id] = r.value; }
      });
      if(e.condicionais) Object.keys(e.condicionais).forEach(function(k){
        var c = e.condicionais[k];
        if(c.tipo === 'checkbox'){ var m = marcados(c.id); if(m.length) d.listas[c.id] = m; }
      });
    });
    return d;
  }
  function temAlgo(d){
    return Object.keys(d.campos || {}).length > 0
        || Object.keys(d.listas || {}).length > 0
        || Object.keys(d.radios || {}).length > 0;
  }
  function guardarRascunho(){
    clearTimeout(timerSalvar);
    timerSalvar = setTimeout(function(){
      try{
        var d = estadoAtual();
        if(!temAlgo(d)) return;
        d.ts = Date.now();
        localStorage.setItem(CHAVE, JSON.stringify(d));
        avisarSalvo();
      }catch(e){}
    }, 700);
  }
  var timerAviso = null;
  function avisarSalvo(){
    var e = $('#salvo'); if(!e) return;
    e.classList.add('on');
    clearTimeout(timerAviso);
    timerAviso = setTimeout(function(){ e.classList.remove('on'); }, 1800);
  }
  function apagarRascunho(){ try{ localStorage.removeItem(CHAVE); }catch(e){} }
  function restaurar(d){
    Object.keys(d.campos || {}).forEach(function(n){
      var i = $('#form [name="'+n+'"]');
      if(!i) return;
      i.value = d.campos[n];
      // menu suspenso: o change e quem reabre a pergunta extra
      if(i.tagName === 'SELECT') i.dispatchEvent(new Event('change'));
    });
    Object.keys(d.listas || {}).forEach(function(n){
      d.listas[n].forEach(function(v){
        var c = $$('input[name="'+n+'"]').filter(function(x){ return x.value === v; })[0];
        if(c){
          c.checked = true;
          sincronizar(c);
          var cond = c.dataset.condicional;
          if(cond){ var cx = $('#cond-'+cond); if(cx) cx.classList.add('on'); }
        }
      });
      atualizarContador(n);
    });
    Object.keys(d.radios || {}).forEach(function(n){
      var r = $$('input[name="'+n+'"]').filter(function(x){ return x.value === d.radios[n]; })[0];
      if(r){ r.checked = true; r.dispatchEvent(new Event('change')); }
    });
    if(d.etapa && d.etapa > 1 && d.etapa <= TOTAL){
      if(d.etapa === TOTAL) montarRevisao();
      irPara(d.etapa, true);
    }
  }
  function verificarRascunho(){
    var bruto;
    try{ bruto = localStorage.getItem(CHAVE); }catch(e){ return; }
    if(!bruto) return;
    var d;
    try{ d = JSON.parse(bruto); }catch(e){ apagarRascunho(); return; }
    if(!rascunhoAindaVale(d) || !temAlgo(d)){ apagarRascunho(); return; }
    $('#rascunho').classList.add('on');
    $('#btnRetomar').addEventListener('click', function(){
      restaurar(d);
      $('#rascunho').classList.remove('on');
    });
    $('#btnDescartar').addEventListener('click', function(){
      apagarRascunho();
      $('#rascunho').classList.remove('on');
    });
  }

  var lupa = $('#lupa');
  function fecharLupa(){ if(!lupa) return; lupa.classList.remove('on'); document.body.style.overflow = ''; }
  if(lupa) lupa.addEventListener('click', fecharLupa);
  document.addEventListener('keydown', function(e){
    if(e.key === 'Escape' && lupa && lupa.classList.contains('on')) fecharLupa();
  });

  function inicializar(){
    pintar();
    ligarEventos();
    verificarRascunho();
  }

  boot();
})();
