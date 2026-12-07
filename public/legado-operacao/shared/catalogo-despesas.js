/* ═══════════════════════════════════════════════════════════════════════
   CATALOGO-DESPESAS.JS — categorias e subcategorias de saída
   ─────────────────────────────────────────────────────────────────────
   Fonte única. Usado por form-saidas.html e form-despesas-fixas.html.
   Se precisar acrescentar/editar categoria, faça AQUI (não duplique).
═══════════════════════════════════════════════════════════════════════ */
(function (global) {
  'use strict';

  var CATALOGO = {
    'Pessoas, folha e benefícios': ['Salários','Pró-labore','Comissões','Premiações','Bonificações','Horas extras','Adicional noturno','Adicional de insalubridade','Férias','13º salário','Rescisões','Vale-transporte','Vale-alimentação','Plano de saúde','Seguro de vida da equipe','Uniformes','Encargos trabalhistas','FGTS','INSS patronal','Outros benefícios aos colaboradores'],
    'Impostos e obrigações tributárias': ['Simples Nacional','ISS','IRPJ','CSLL','PIS','COFINS','Impostos retidos','IPTU','Outros impostos federais','Outros impostos estaduais','Outros impostos municipais','Parcelamentos tributários','Multas tributárias','Juros tributários'],
    'Estrutura e ocupação': ['Aluguel','Condomínio','Energia elétrica','Água e esgoto','Gás','Limpeza e conservação','Jardinagem','Dedetização','Manutenção predial','Reparos prediais','Segurança patrimonial','Monitoramento e alarmes','Estacionamento','Locação de espaço','Pequenas adequações estruturais'],
    'Materiais médicos e assistenciais': ['Medicamentos para uso clínico','Injetáveis','Materiais descartáveis','Luvas','Seringas','Agulhas','Gazes','Curativos','Anestésicos','Fios cirúrgicos','Materiais de sutura','Materiais para procedimentos','Kits assistenciais','Materiais para exames','Materiais para coleta','Materiais para aplicação','Implantes, próteses e dispositivos','Outros materiais assistenciais'],
    'Produtos para revenda': ['Medicamentos para revenda','Suplementos','Cosméticos','Produtos pós-procedimento','Kits de tratamento','Produtos manipulados','Outros produtos para revenda'],
    'Equipamentos médicos': ['Locação de equipamentos médicos','Manutenção preventiva','Manutenção corretiva','Calibração','Peças e acessórios','Instalação','Treinamento técnico de operação','Atualização de equipamentos','Assistência técnica'],
    'Materiais administrativos e de escritório': ['Papelaria','Impressões','Cartuchos e toners','Pastas e arquivos','Materiais de escritório','Materiais de copa','Água e café','Utensílios administrativos','Brindes internos para colaboradores','Outros materiais administrativos'],
    'Tecnologia, sistemas e conectividade': ['Sistema de prontuário','Sistema de gestão clínica','CRM','Sistema financeiro','Sistema de estoque','Agenda on-line','WhatsApp API','Telefonia','Internet','Armazenamento em nuvem','E-mail corporativo','Domínio','Hospedagem de site','Licenças de software','Assinaturas digitais','Certificado digital','Suporte de TI','Manutenção de computadores','Manutenção de impressoras','Manutenção de rede','Desenvolvimento de sistema','Ferramentas de atendimento digital','Ferramentas de automação'],
    'Marketing e comunicação': ['Tráfego pago','Meta Ads','Google Ads','Assessoria de marketing','Gestão de redes sociais','Design','Fotografia','Filmagem','Edição de vídeos','Desenvolvimento de site','Desenvolvimento de landing pages','Identidade visual','Rebranding','Impressos promocionais','Fachada e comunicação visual','Brindes promocionais','Eventos de divulgação','Influenciadores','Relações públicas','Assessoria de imprensa','Produção de conteúdo','Ferramentas de marketing','Mídia e publicidade','Patrocínios'],
    'Relacionamento e experiência do paciente': ['Brindes para pacientes','Kits de boas-vindas','Kits pós-procedimento','Presentes de relacionamento','Presentes para parceiros','Pesquisa de satisfação','Ações de pós-venda','Recuperação de pacientes','Ações de fidelização','Eventos para pacientes','Eventos de relacionamento','Programas de indicação','Atendimento de reclamações','Outros custos de experiência do paciente'],
    'Serviços profissionais e terceirizados': ['Contabilidade','Assessoria jurídica','Consultoria empresarial','Consultoria financeira','Consultoria de marketing','Consultoria comercial','Consultoria de recursos humanos','Recrutamento e seleção terceirizado','Medicina do trabalho','Segurança do trabalho','Engenharia clínica','Arquitetura','Responsável técnico','Enfermagem terceirizada','Serviços médicos terceirizados','Limpeza terceirizada','Segurança terceirizada','Serviços administrativos terceirizados','Outros serviços profissionais'],
    'Despesas financeiras e bancárias': ['Tarifas bancárias','Taxas de cartão','Taxas de antecipação','Taxas de boleto','Taxas de PIX','Juros bancários','IOF','Juros de empréstimos','Juros de financiamentos','Encargos financeiros','Taxas administrativas de consórcios','Descontos financeiros concedidos','Chargebacks','Perdas por inadimplência','Perdas financeiras','Multas financeiras'],
    'Custos de procedimentos e cirurgias': ['Hospital','Centro cirúrgico','Anestesiologista','Instrumentador cirúrgico','Honorários de equipe cirúrgica','Materiais cirúrgicos vinculados ao procedimento','Medicamentos vinculados ao procedimento','Implantes vinculados ao procedimento','Próteses vinculadas ao procedimento','Exames pré-operatórios','Anatomia patológica vinculada ao procedimento','Laboratório vinculado ao procedimento','Sala de recuperação','Transporte de materiais','Fotografia médica','Malha ou cinta pós-operatória','Kit pós-operatório','Outros custos diretos do procedimento'],
    'Laboratório, exames e diagnósticos': ['Laboratório terceirizado','Exames de imagem','Anatomia patológica','Biópsias','Coletas terceirizadas','Materiais laboratoriais','Laudos terceirizados','Serviços diagnósticos','Outros exames terceirizados'],
    'Higiene, esterilização, biossegurança e resíduos': ['Produtos de limpeza','Produtos hospitalares para higienização','Produtos para esterilização','Manutenção de autoclave','Indicadores biológicos','Indicadores químicos','Embalagens para esterilização','Coleta de resíduos infectantes','Coleta de perfurocortantes','Descarte de resíduos químicos','Lavanderia','Controle de pragas','Equipamentos de proteção individual','Materiais de biossegurança','Outros serviços de descarte'],
    'Regulatório, qualidade e licenças': ['Taxa de alvará','Licença de funcionamento','Vigilância Sanitária','AVCB','PGR','PCMSO','LTCAT','Laudos técnicos','Manual de boas práticas','Elaboração de POPs','Treinamentos obrigatórios','Certificações','Conselho profissional','Taxas de conselhos profissionais','Responsabilidade técnica','Auditorias','Adequação à LGPD','Consultoria regulatória','Renovação de licenças'],
    'Educação e desenvolvimento': ['Cursos','Congressos','Treinamentos','Certificações profissionais','Livros','Assinaturas científicas','Mentorias','Inscrições em eventos','Educação continuada','Workshops','Palestras','Capacitações internas'],
    'Viagens, transporte e logística': ['Combustível','Aplicativos de transporte','Táxi','Passagens aéreas','Passagens rodoviárias','Hospedagem','Alimentação em viagens','Pedágio','Estacionamento','Fretes','Correios','Motoboy','Transporte de materiais','Manutenção de veículo','IPVA','Locação de veículo','Outras despesas de viagem'],
    'Seguros': ['Seguro empresarial','Seguro do imóvel','Seguro de equipamentos','Seguro de responsabilidade civil','Seguro profissional','Seguro de veículos','Outros seguros'],
    'Investimentos e melhorias': ['Reforma','Ampliação','Móveis','Decoração permanente','Equipamentos médicos','Computadores','Notebooks','Impressoras','Equipamentos de rede','Fachada','Projeto arquitetônico','Implantação de sistema','Nova unidade','Rebranding','Benfeitorias','Aquisição de veículo','Outros investimentos'],
    'Outras despesas': ['Doações','Presentes institucionais','Confraternizações','Despesas não recorrentes','Perdas e avarias','Ajustes financeiros','Despesas extraordinárias','Outras despesas'],
    // Categorias não-operacionais (não contam no "Total gasto").
    'Sócios e distribuição de lucros': ['Distribuição de lucros','Adiantamento de lucros','Devolução de capital','Pagamento de empréstimo ao sócio','Empréstimo da empresa para o sócio','Reembolso de despesas ao sócio'],
  };

  // Catálogo estático — usado como SEED inicial no banco quando a tabela está
  // vazia. Depois que o banco tem dados, ele vira a fonte da verdade e a
  // Bruna pode editar/adicionar/remover pela tela de configurações.
  var CATALOGO_STATIC = CATALOGO;
  global.CATALOGO_DESPESAS = CATALOGO; // fallback imediato pra código legacy

  // Cache do catálogo carregado do banco. `null` = ainda não carregou.
  var _catCache = null;
  var _catFetching = null;

  // Carrega o catálogo do banco. Se banco vazio, faz seed com o estático.
  async function getCatalogoDespesas(forceReload) {
    if (_catCache && !forceReload) return _catCache;
    if (_catFetching) return _catFetching;
    _catFetching = (async function () {
      try {
        var res = await global.Op.callApi('listarCatalogoDespesa', {});
        var cats = (res && res.categorias) || [];
        if (!cats.length) {
          // Banco vazio — semeia com o STATIC (uma vez só, na 1ª execução)
          await seedCatalogoStatic();
          res = await global.Op.callApi('listarCatalogoDespesa', {});
          cats = (res && res.categorias) || [];
        }
        var obj = {};
        cats.forEach(function (c) {
          obj[c.nome] = (c.subcategorias || []).map(function (s) { return s.nome; });
        });
        _catCache = obj;
        global.CATALOGO_DESPESAS = obj;
        return obj;
      } catch (err) {
        // Falha (offline, RLS, sem sessão) → cai no estático como fallback
        _catCache = CATALOGO_STATIC;
        global.CATALOGO_DESPESAS = CATALOGO_STATIC;
        return CATALOGO_STATIC;
      } finally {
        _catFetching = null;
      }
    })();
    return _catFetching;
  }

  // Insere as categorias e subcategorias do catálogo estático no banco. Só é
  // chamado uma vez, na primeira execução, quando o banco está vazio.
  async function seedCatalogoStatic() {
    var nomes = Object.keys(CATALOGO_STATIC);
    // Categorias em paralelo — cada uma cria suas subs em paralelo também.
    // De ~315 requests seriais pra ~21 batches concorrentes → muito mais rápido.
    await Promise.all(nomes.map(async function (nomeCat, i) {
      try {
        var cat = await global.Op.callApi('cadastrarCategoriaDespesa', { nome: nomeCat, ordem: i });
        if (!cat || !cat.id) return;
        var subs = CATALOGO_STATIC[nomeCat] || [];
        await Promise.all(subs.map(function (nomeSub, j) {
          return global.Op.callApi('cadastrarSubcategoriaDespesa', { categoriaId: cat.id, nome: nomeSub, ordem: j })
            .catch(function () { /* já existe, ignora */ });
        }));
      } catch (e) { /* já existe, ignora */ }
    }));
  }

  function invalidarCacheCatalogo() { _catCache = null; }

  global.Op = global.Op || {};
  // Expõe pra tela de configurações poder disparar seed manual se necessário
  // (útil quando o seed automático foi interrompido no meio e o banco ficou
  // com só parte do catálogo).
  async function forcarSeedCatalogo() {
    await seedCatalogoStatic();
    invalidarCacheCatalogo();
    return await getCatalogoDespesas(true);
  }

  global.Op.getCatalogoDespesas = getCatalogoDespesas;
  global.Op.invalidarCacheCatalogo = invalidarCacheCatalogo;
  global.Op.forcarSeedCatalogo = forcarSeedCatalogo;
  global.Op.CATALOGO_STATIC = CATALOGO_STATIC;

  // ─── Helper compartilhado: Categoria + Subcategoria com busca cruzada ─────
  // Popula os dois <select> a partir de CATALOGO. A subcategoria mostra TODAS
  // as opções (com a categoria como texto secundário/hint) — a Bruna pode
  // buscar direto por palavra-chave da subcategoria ou da categoria. Ao
  // escolher uma subcategoria, a categoria correspondente é preenchida sozinha.
  // Depende de Op.searchableSelect estar carregado.
  //
  // Uso:
  //   Op.setupCategoriaSubcategoria(selCat, selSub, {
  //     initialCategoria: 'Estrutura e ocupação',
  //     initialSubcategoria: 'Aluguel',
  //   });
  //
  // O value da subcategoria é composto "categoria|||sub" pra desambiguar
  // subcategorias com mesmo nome em categorias diferentes (ex.: IPTU). Um
  // método `getSubcategoriaValor()` no retorno devolve só o nome puro da sub.
  global.Op = global.Op || {};
  var SEP = '|||';

  function _mkOpt(v, t, hint) {
    var o = document.createElement('option');
    o.value = v; o.textContent = t;
    if (hint) o.dataset.hint = hint;
    return o;
  }
  function _clear(el) { while (el.firstChild) el.removeChild(el.firstChild); }

  function setupCategoriaSubcategoria(selCat, selSub, opts) {
    opts = opts || {};
    // Popula CATEGORIA
    _clear(selCat);
    selCat.appendChild(_mkOpt('', '— selecionar —'));
    Object.keys(global.CATALOGO_DESPESAS || CATALOGO).forEach(function (cat) { selCat.appendChild(_mkOpt(cat, cat)); });

    // Repopula SUBCATEGORIA: se categoria vazia, mostra TODAS com hint;
    // se categoria escolhida, mostra só as dela (sem hint, redundante).
    function repopularSubs(categoria, preservar) {
      _clear(selSub);
      selSub.appendChild(_mkOpt('', '— selecionar (busque por palavra-chave) —'));
      if (categoria && (global.CATALOGO_DESPESAS || CATALOGO)[categoria]) {
        (global.CATALOGO_DESPESAS || CATALOGO)[categoria].forEach(function (sub) {
          selSub.appendChild(_mkOpt(categoria + SEP + sub, sub));
        });
      } else {
        Object.keys(global.CATALOGO_DESPESAS || CATALOGO).forEach(function (cat) {
          (global.CATALOGO_DESPESAS || CATALOGO)[cat].forEach(function (sub) {
            selSub.appendChild(_mkOpt(cat + SEP + sub, sub, cat));
          });
        });
      }
      // Tenta preservar valor se ainda existe na nova lista
      if (preservar) {
        var achou = Array.from(selSub.options).some(function (o) { return o.value === preservar; });
        if (achou) selSub.value = preservar;
      }
    }
    repopularSubs('');
    selSub.disabled = false;

    // Aplica busca nos dois
    if (global.Op.searchableSelect) {
      // clearable=true na categoria pra Bruna conseguir "limpar" a categoria
      // pré-preenchida (do beneficiário padrão) e voltar a ver TODAS as
      // subcategorias — senão fica presa nas subs da categoria já escolhida.
      global.Op.searchableSelect(selCat, { placeholder: '— selecionar —', searchPlaceholder: opts.searchPlaceholderCat || 'Buscar categoria', clearable: true });
      global.Op.searchableSelect(selSub, { placeholder: '— selecionar (busque por palavra-chave) —', searchPlaceholder: opts.searchPlaceholderSub || 'Buscar subcategoria ou palavra-chave' });
    }

    // Ao escolher SUBCATEGORIA → seta CATEGORIA sozinho (sem repopular a sub,
    // senão sumiria a opção que a Bruna acabou de escolher).
    var _programatico = false;
    selSub.addEventListener('change', function () {
      var v = selSub.value;
      if (!v || v.indexOf(SEP) < 0) return;
      var cat = v.split(SEP)[0];
      if (selCat.value !== cat) {
        _programatico = true;
        selCat.value = cat;
        selCat.dispatchEvent(new Event('change', { bubbles: false }));
        _programatico = false;
      }
    });

    // Ao escolher CATEGORIA manualmente → subcategoria filtra pras dela.
    // Se veio da autopopulação (subcategoria → categoria), não repopula.
    selCat.addEventListener('change', function () {
      if (_programatico) return;
      var atual = selSub.value;
      repopularSubs(selCat.value, atual);
      // Se o valor atual não pertence à nova categoria, limpa
      if (atual && (!selSub.value || selSub.value !== atual)) {
        selSub.value = '';
      }
      selSub.dispatchEvent(new Event('change'));
    });

    // Valores iniciais (usado no editar modal)
    if (opts.initialCategoria) {
      selCat.value = opts.initialCategoria;
      selCat.dispatchEvent(new Event('change'));
    }
    if (opts.initialSubcategoria) {
      // Precisa encontrar o composto — se initialCategoria conhecida, usa direto;
      // senão procura a primeira ocorrência no catálogo.
      var cat = opts.initialCategoria;
      if (!cat) {
        Object.keys(global.CATALOGO_DESPESAS || CATALOGO).some(function (c) {
          if ((global.CATALOGO_DESPESAS || CATALOGO)[c].indexOf(opts.initialSubcategoria) >= 0) { cat = c; return true; }
          return false;
        });
      }
      if (cat) {
        selSub.value = cat + SEP + opts.initialSubcategoria;
        selSub.dispatchEvent(new Event('change'));
      }
    }

    // Retorno: acessores pra pegar valores puros (categoria e sub sem sufixo)
    return {
      getCategoria: function () { return selCat.value || ''; },
      getSubcategoria: function () {
        var v = selSub.value;
        if (!v) return '';
        return v.indexOf(SEP) >= 0 ? v.split(SEP)[1] : v;
      },
    };
  }

  global.Op.setupCategoriaSubcategoria = setupCategoriaSubcategoria;
})(window);
