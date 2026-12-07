# Mapeamento Vercel — grupo **pinhabel** (Clínica Pinhabel / Dr. Rodrigo Pinhabel)

Time Vercel: `team_ZN3AXBTYQYh8bxRNqcl744Hd`. Leitura feita em 2026-12-01, somente leitura (get_project, list_deployments, list_deployment_files, get_deployment_file_contents).

**Limitação importante:** o `get_deployment_file_contents` devolve só os primeiros ~2 KB de cada arquivo (o resto vem truncado). Então as funcionalidades abaixo saem de: árvore completa de arquivos, nomes das telas/rotas, cabeçalhos/comentários dos módulos, trechos iniciais de SQL e código. Regras que ficam no meio de arquivos grandes (index.html de 100 KB ou mais) não foram lidas por inteiro.

**Complemento (2ª passada):** as telas estáticas foram baixadas inteiras via GET nos domínios de produção (sem cookies, sem /api, sem login, sem arquivos de dados) e extraídas por grep. Cada projeto traz uma marca de leitura:
- **lida inteira:** HTML/JS completo baixado.
- **parcial:** só os ~2 KB do deploy, porque o app Next.js redireciona para `/login` (307).

Resultado: painel-operacao, painel-controle, painel-medico, calculadora, poperotinas, scripts, precificacao e simulador foram **lidos inteiros**. painel-pinhabel, comercial-pinhabel e contratos ficaram **parciais**. vercel-deploy-avaliacoes não foi baixado e foi só reclassificado.

**Backends:** Supabase **xgyv** (`xgyvsyohhdnekgpoeuxu`, "instância central/dedicada Pinhabel", single-tenant) é o banco de quase todos os projetos. Um *cutover* em 2026-06-25 migrou Google Sheets/Apps Script para o Supabase. O `painel-operacao-deploy` é a "ponte" (API serverless) que substituiu o Apps Script.

Proteção Vercel: em todos, exceto `painel-operacao-deploy`, `ssoProtection = all_except_custom_domains`. Ou seja, os **domínios próprios são públicos** e a autenticação depende do próprio app. `painel-operacao-deploy` não tem proteção nenhuma.

---

## 1. painel-pinhabel — Painel Comercial / Metas e Comissões
- **Cliente:** Pinhabel. **Domínios:** gestao.clinicapinhabel.com.br, painelcomercial.clinicapinhabel.com.br, painel-pinhabel.vercel.app
- **Último deploy prod:** 2026-11-30 (dpl_4VJSyFpgkCpYTh2S1Dyr3Vzi975s). **Git:** GitHub `brunaamgr/clinica-pinhabel`; o deploy de produção saiu da branch `melhorias-financeiro-saidas` (não da main).
- **Tipo:** Next.js (App Router, TS, Tailwind, PWA com manifest/ícones).
- **Backend:** Supabase xgyv (service key no servidor; lê `fechamento_cirurgia`, `consultas`, `vendas_produtos`, `vendas_servicos`, `aplicacoes_mounjaro`, `simulador_bonificacao_estado`). Antes lia 5 abas do Google Sheets por CSV (gviz). Config de metas, objetivos, fotos e PDI ficam no **Vercel Blob** (prefixo `painel-pinhabel/`).
- **Propósito:** painel de metas, comissão e bonificação da equipe comercial (consultoras/vendedoras). **Área:** Metas/BI + Comercial (remuneração variável).
- **Telas/rotas:**
  - `/` (gestão): seletor de mês, progresso por níveis (Consolo/Mínima/Ideal/Superada), categorias (Cirurgia, Consulta, Produto, Protocolo de emagrecimento, Aplicações Mounjaro), breakdown da comissão, ranking das vendedoras, simulador.
  - `/configuracoes` (form-metas + precos-consulta-config): metas do mês por nível (faturamento e ticket médio de cirurgia), percentuais (cirurgia por nível; consulta, produto e venda Mounjaro fixos; bônus fixo em R$ por protocolo Mounjaro), dados GMB (total de pacientes × quantos responderam = % avaliações Google), tabela de preços de consulta (consulta, hospitalar, laudo PCD, laudo INSS, domiciliar, online, acompanhamento) com valores padrão.
  - `/previsibilidade` (tabela-previsao): projeção por mês de consultas e cirurgias futuras (quantidade e faturamento), cirurgias sem data, comissão projetada total e por vendedora, detalhe por paciente.
  - `/v/[token]` (painel-vendedora + login-vendedora): painel individual da vendedora por link com token próprio + login; mostra nível atual, barra de marcos, gráfico, **mural de objetivos** (metas pessoais com foto, depósitos/poupança rumo ao objetivo, máx. N objetivos) e **PDI** (pontos e tarefas definidos pela gestão; a vendedora marca como feito e escreve o resultado).
  - `/preview-bonificacao` e `/preview-bonificacao/v/[token]`: prévia da bonificação no modelo do simulador (pool por fonte × % × peso da pessoa; % de atingimento ponderado por metas; faixa → multiplicador). Metas objetivas vêm do Supabase; metas subjetivas (tempo de resposta, no-show, Amplimed, GMB) vêm do valor gravado no simulador.
  - `/login`, `/login-auto`; APIs `login`, `v-login`, `metas`, `meta-geral-status`, `objetivos`, `objetivos/foto` (upload de imagem), `pdi`, `precos-consulta`, `recarregar` (revalida o cache).
  - `scripts/*.mjs`: análises de impacto de regras (corte de aplicações, regra de nível).
- **Regras-chave (lib/comissoes.ts):** comissão de **cirurgia** progressiva por nível: Superada/Ideal/Mínima se faturamento de cirurgias do time ≥ meta **e** ticket médio ≥ meta; Consolo exige % GMB ≥ mínimo; senão 0%. Consulta, produto, protocolo de emagrecimento e aplicações são **sempre pagos**, independentemente da meta. Agregação por vendedora com nome normalizado.
- **Perfis:** gestão (código longo na URL `?acesso=` ou senha → cookie de 30 dias, via `proxy.ts`/middleware) e vendedora (token próprio em `/v/...`).
- **Cópia/variação:** comentários citam o padrão "painel-metas". O `preview-bonificacao` reproduz o `simulador-bonificacao-pinhabel`.
- **Riscos:** rotas `/v/*`, `/api/objetivos` e `/api/pdi` ficam fora do gate de gestão (protegidas só pelo token na URL). Produção publicada a partir de uma branch de feature.

## 2. comercial-pinhabel — Acompanhamento do Comercial (Devolutivas)
- **Cliente:** Pinhabel. **Domínios:** devolutivascomercial.clinicapinhabel.com.br, acompanhamentocomercial.clinicapinhabel.com.br, comercial-pinhabel.vercel.app
- **Último deploy:** 2026-11-04. **Tipo:** Next.js (TS, Tailwind, PWA + service worker, testes vitest).
- **Backend:** Supabase via env (URL não aparece no código). Login com Supabase Auth (anon/publishable + JWT da sessão, RLS). O documento inteiro do painel fica numa linha jsonb (`comercial_painel`). O `schema.sql` diz "projeto dedicado à Pinhabel (single-tenant)", mas o `supabase.ts` cita o padrão multi-tenant `meu_cliente_id()` e o bot Kommo tem "perfil no Mentalize" → **projeto Supabase inconclusivo** (xgyv ou srby). **Integrações:** **Kommo** (webhook `/api/kommo` cria devolutiva automática a partir dos campos Pont 01..05 do lead; subdomínio "pinhabel"; o bot faz login por e-mail/senha no Supabase) e **Web Push** (assinatura/teste de push, notificação de devolutivas novas por e-mail da consultora). Tabelas extras: notificações, push, kommo-debug.
- **Propósito:** feedback ("devolutivas") da gestão sobre conversas de venda das vendedoras + plano de gargalos + scripts. **Área:** Comercial/CRM (qualidade de atendimento / coaching).
- **Telas:**
  - `/` PainelView com 3 abas: **Devolutivas** (por data de avaliação; cada conversa tem link, responsável vinda do Kommo, categorias de gargalo como Script ou Tom de voz, pontuações, observações da vendedora, "visto" da vendedora com data e nome, "revisado admin" com data e nome), **Gargalos** (plano por vendedora, com nova categoria e novo gargalo) e **Scripts**. Autosave com debounce (PUT do documento inteiro) e notificação idempotente.
  - `/devolutivas`: visão da vendedora.
  - `/reuniao` (modo reunião): filtro "desde" (padrão: segunda-feira da semana), relatório de devolutivas e planos agrupados por vendedora.
  - `/login`, `/login-auto`; APIs `comercial`, `comercial/notificar`, `kommo`, `push/assinar`, `push/testar`.
- **Perfis:** gestão/admin (pode excluir, marca "revisado admin") e vendedora (marca "visto").
- **Riscos:** webhook Kommo público (validação de origem não verificada no trecho lido). Ambiguidade sobre qual Supabase é usado.

## 3. painel-operacao-deploy — API "ponte" da Operação (backend)
- **Cliente:** Pinhabel. **Domínios:** só painel-operacao-deploy.vercel.app (sem domínio próprio, **sem SSO**).
- **Último deploy:** 2026-11-15. **Tipo:** Vercel Functions Node (`api/*.js`) + libs `.mjs` com testes, sem front.
- **Backend:** Supabase xgyv (SUPABASE_SECRET_KEY no servidor). Integrações: mini-script **Google Calendar** (OPERACAO_CALENDAR_URL/_TOKEN: cria evento de cirurgia e convida a lista `emails_agenda`), **Kommo** (sync de leads), Google Ads (schema).
- **Propósito:** porta do Apps Script `operacao-pinhabel.gs` (19 abas em 3 planilhas: Cadastros, Agendamentos, Financeiro) para Postgres. Um único dispatcher `POST {acao, dados, operador, token}` serve o painel-operacao e o painel-controle. **Área:** Operação/agenda + Financeiro + Estoque (backend).
- **Endpoints:** `api/operacao` (dispatcher, valida OPERACAO_TOKEN), `api/agenda-medicos` (view `vw_agenda_medicos`, só leitura, consumida pelo painel-medico), `api/calc` (estado da calculadora numa linha jsonb `calc_estado`, protegido por `CALC_TOKEN`), `api/crm` (**leitura pública** dos leads Kommo sincronizados, cache de 10 min), `api/sync-kommo`.
- **Módulos de domínio (lib):** pacientes, catálogos, admin, acessos (tabela `acessos`: nome, hash SHA-256, admin, abas permitidas; converte senha em texto puro herdada do Sheets), agendamentos (consultas, cirurgias, convites no Calendar), vendas, financeiro (recebimento, entradas e saídas com editar/cancelar por chave, orçamento, parcelas de cartão geradas automaticamente, parcelas previstas, controle de pagamentos, dashboard financeiro), despesas, estoque, **mounjaro** (estoque por lote com FIFO/PEPS, saída nunca maior que o disponível, movimentos imutáveis com correção por ajuste, auditoria antes/depois), auditoria, emails_agenda, kommo-sync, ids (IDs legados P/C/CS/CG/PR/PT).
- **SQL:** schema-operacao (soft delete por `status='Cancelada'`), estoque, mounjaro, auditoria, google-ads, leads-crm, **pedidos_cirurgia** (código PC, convênio, status Aguardando aprovação / Aguardando honorários / Autorizado parcialmente / Aprovado / Negado, consultora), **temperaturas** (cold chain da geladeira dos injetáveis, 2–8 °C, dentro/fora da faixa, operador), permissões de operadores, melhorias financeiro, histórico de pedidos de cirurgia.
- **Riscos:** `/api/crm` expõe leads do CRM sem autenticação. Sem SSO no domínio vercel.app. A autenticação depende de um token estático compartilhado, e esse token aparece no código de outros projetos (ver painel-controle e painel-medico).

## 4. painel-operacao — Painel de Operação (front)
- **Cliente:** Pinhabel ("Med Sales BR · Dr. Rodrigo Pinhabel"). **Domínios:** operacaopinhabel.medsalesbr.com, painel-operacao-neon.vercel.app
- **Último deploy:** 2026-11-15. **Tipo:** HTML estático multi-página + JS compartilhado (`shared/operacao.js`: cliente HTTP, autocomplete de pacientes com busca aproximada, sessão do operador, formatação), PWA.
- **Backend:** API `painel-operacao-deploy/api/operacao` → Supabase xgyv (antes Apps Script/Sheets; ainda há `_atualizar-gs.txt`).
- **Propósito:** lançamentos do dia a dia da clínica. **Área:** Operação/agenda + Financeiro + Estoque + Comercial.
- **Telas:**
  - `index.html`: hub de cards filtrados pelas 12 permissões do operador.
  - `form-nova-consulta` (agendar consulta), `form-cadastrar-paciente`, `form-agendar-cirurgia`, `form-fechar-cirurgia` (fechamento/valor da cirurgia), `solicitar-cirurgia` (pedido cirúrgico da consultora → `pedidos_cirurgia`), `agenda-cirurgias` (painel cirúrgico).
  - `form-venda-produto`, `form-venda-servico` (protocolos), `form-aplicacao-mounjaro`, `form-estoque-mounjaro` (lotes), `form-estoque`.
  - `form-entradas`, `form-listar-entradas`, `form-saidas`, `form-listar-saidas` (com modal de edição/cancelamento), `form-despesas-fixas` (catálogo de despesas, beneficiário), `form-controle-pagamentos`, `form-resumo-financeiro`.
  - `form-auditoria` (log de ações), `form-guia` (guia do CRM Kommo com imagens: cartão do lead, calendário, salesbot, parar bot, nota/tarefa), `painel-consultora` (visão da consultora), `preview-estilos`.
  - `GUIA_PERMISSOES_OPERADORAS.md`: operadoras com nome, hash SHA-256, consultora, URL de gestão e CSV de permissões.
- **Leitura inteira (2ª passada): telas, campos e ações da API (`callApi`):**
  - **index (hub + Configurações + Operadoras):** login nome/senha; cards por permissão; links para termos.clinicapinhabel (novo documento), poperotinas, agendacirurgica, scripts, painelcomercial e painel-consultora.
    - **Configurações** com 16 catálogos editáveis (adicionar/renomear/remover): Médicos, Hospitais, Procedimentos, Produtos, Serviços, Tipos de consulta, Tipos de atendimento, Locais, Convênios, Tipos de lançamento, Categorias e Subcategorias de despesa/saída, Formas de pagamento, Status de solicitação, E-mails de Agenda, Operadoras.
    - **Operadoras:** nome, senha (mín. 4), flag "é consultora (aparece nos filtros)", 12 checkboxes de permissão (marcar tudo/limpar), links de gestão por operadora. Ações `adminUpsertOperador`, `adminRemoverOperador`, `catalogo*`, `cadastrar/removerCategoriaDespesa`, `salvar/removerEmailAgenda`.
  - **Nova Consulta:**
    - Campos: paciente (autocomplete + cadastro rápido com nome e telefone), data do agendamento, data da consulta, consultora, tipo de atendimento, tipo de consulta, médico, local, valor, reserva (em aberto/paga/pagamento total), valor pago da reserva, forma de pagamento, origem (quem transferiu).
    - Avisa consulta parecida já existente (`buscarConsultasPaciente`). Ação `novaConsulta`.
  - **Cadastrar Paciente:** só nome completo (`cadastrarPaciente`).
  - **Agenda Cirúrgica (agendar):**
    - Campos: paciente, data, horário, hospital, tipo de atendimento, procedimento (cadastro rápido), telefone (preenche sozinho), médico, descrição, observações, checkbox "Colocar no Google Calendar" (convida os `emailsAgenda`).
    - Confere cirurgia existente (`buscarCirurgiaDoPaciente`). Ação `agendarCirurgia`. Acesso alternativo por código.
  - **Fechamento Cirurgia:**
    - Campos: paciente, consultora (preenche sozinho), valor da cirurgia, valor da reserva, forma de pagamento da reserva, origem, data do fechamento, data prevista, status (Fechada/Aguardando reserva).
    - Botão **Emitir Contrato** abre o termos.clinicapinhabel. Ação `fecharCirurgia`.
  - **Solicitar Cirurgia:**
    - Campos: data do pedido, paciente, convênio (catálogo editável na tela), status (Aguardando aprovação / Aguardando honorários / Autorizado parcialmente / Aprovado / Agendado / Negado), observações.
    - Listas Pendentes, Concluídos e Todos com busca. Ações `criar/atualizar/listarPedidosCirurgia`.
  - **Agenda Cirúrgica (painel-cirúrgico, por código):** lista da consultora, edição (paciente, data, horário, convênio, hospital, procedimento, observações), cancelamento. Ações `listarAgendaConsultora`, `atualizarPelaAgenda`, `cancelarPelaAgenda`.
  - **Venda de Produto:** paciente, data, produto, numeração/tamanho (vem do estoque), valor, orçamento (Fechado/Em aberto), forma de pagamento com **até 2 formas** (forma 1/2 + valores) entre Pix Maquineta, Pix PJ, Crédito, Débito, Dinheiro, Transferência. Ação `vendaProduto`.
  - **Venda de Protocolos:** paciente, data, protocolo, valor, meses (1–6), forma de pagamento, nº de parcelas, até 2 formas com parcelas cada (inclui Boleto). Ação `vendaServico`.
  - **Registro de Aplicações (2 abas):**
    - Aplicação: paciente, produto, dose (2,5/5/7,5/10/15 mg), quantidade, lote (automático = vence primeiro), data, observações.
    - **Venda de Injetáveis:** lote, quantidade, valor total, forma de pagamento.
    - **Registrar temperatura** (°C, data, hora) e histórico.
    - Ações `aplicarMounjaro`, `vendaInjetavel`, `listarTemperaturas`.
  - **Estoque Injetáveis (3 abas: Produtos e Estoque / Lotes / Movimentações):**
    - Produto: nome, unidade (mg/un/ml), estoque mínimo (alerta), status.
    - Entrada: mg do frasco, nº de frascos, lote, fabricação, validade, valor por frasco, data, fornecedor, NF, observações. Calcula mg totais, mg disponíveis e **valor por mg**.
    - Movimentos: Entrada, Aplicação, Venda, Perda, Descarte, Ajuste (aceita negativo), Transferência. Situação do lote: Disponível/Esgotado/Vencido. Edição e exclusão de lote e movimento.
  - **Estoque de Produtos (3 abas: Estoque atual / Compras / Histórico):** compra com produto, várias numerações e quantidades, data, observação (NF/fornecedor); edição com log da compra. Ações `registrar/atualizar/excluirCompraEstoque`, `listarLogCompra`.
  - **Entradas:** paciente, data, **cirurgia ou consulta em aberto associada**, tipo de lançamento, valor pago, forma, origem. Ação `recebimento`.
  - **Histórico de Entradas:**
    - Filtros: período, mês fechado, diário, tipo (Cirurgia/Consulta/Produto/Protocolo), busca.
    - Visões Faturamento × Fluxo de caixa; editar (inclui nº de parcelas); cancelar com confirmação.
    - **Auditar inconsistências** (`auditarInconsistencias`).
  - **Saídas:**
    - Campos: usar despesa fixa (opcional), beneficiário, mês de competência, vencimento, data de pagamento, categoria, subcategoria, valor, forma, nº de parcelas, descrição. Ação `despesa`.
    - **Painel de Saídas:** cards (total operacional, nº de despesas, média por lançamento, **retiradas de sócios**), visão Fluxo de caixa × Competência, filtros período/categoria/forma/status (Pendentes/Confirmadas), editar/cancelar.
  - **Despesas Fixas:** beneficiário, valor previsto, categoria/subcategoria, forma, recorrência (Mensal/Semanal/Semestral/Anual), dia de vencimento ou dia da semana, descrição; **Gerar pendentes (60 dias)**.
  - **Painel Central (controle de pagamentos), 6 abas:**
    - Cirurgias: quanto cada paciente pagou e o saldo (Quitado/Proporcional/Reserva/Pendente/Parcial/Canceladas).
    - Consultas: status da reserva, Valor Pago × Em Aberto.
    - Vendas de Produto, Vendas de Protocolo, Aplicações Mounjaro, Solicitações de Cirurgia.
    - Cards: previsão total, total recebido, em aberto, comissão (R$). Filtros por consultora, médico (Dr. Rodrigo/Dra. Livia), período e status.
    - Editar ou cancelar cada lançamento; **financeiro do paciente** ao clicar na linha.
  - **Resumo Financeiro:** entradas × saídas por período/mês, tipo e categoria.
  - **Auditoria:** log por paciente/ID, tipo (Cirurgia, Consulta, Agendamento, Entrada, Saída, Venda Produto, Venda Protocolo, Aplicação, Pedido Cirurgia), ação (Criar/Editar/Cancelar/Remover) e período.
  - **Guia da Operação:** manual passo a passo de todas as telas, painéis, CRM Kommo, Contratos/Assinatura (inclusive contrato avulso e modelo por upload .docx).
  - **painel-consultora:** "Painel Cirúrgico" por código de acesso.
- **Achado extra:** `shared/operacao.js` ainda traz a URL do Apps Script antigo (legado) ao lado da URL da ponte.
- **Perfis/RBAC:** 12 chaves: agendamento, cirurgica, vendas, entradas, saidas, pagamentos, guia, comercial, poperotinas, scripts, painel-cirurgico, configuracoes ("marcar tudo" = admin). Exemplos de perfis: gestão completa, consultora padrão, operadora só de agenda + guia. Login com senha hasheada no navegador.
- **Riscos:** **`data/catalogo.js` público com centenas de nomes completos de pacientes** (~22 KB, "fallback offline" gerado da planilha Cadastros). O token da API (CONFIG.SCRIPT_KEY) vai no front.

## 5. painel-controle — Painel de Gestão (dashboards)
- **Cliente:** Pinhabel. **Domínios:** gestaopinhabel.medsalesbr.com, painelcentral.clinicapinhabel.com.br, painel-controle-ten.vercel.app
- **Último deploy:** 2026-10-29. **Tipo:** HTML estático (dashboards) + Vercel Functions proxy.
- **Backend:** proxies para `painel-operacao-deploy` (financeiro, agendamentos, CRM Kommo), Google Sheets via service account (planilha "Google Ads | Dr. Rodrigo Pinhabel"), mais JSONs estáticos antigos. Meta Ads e Instagram orgânico estão **neutralizados** (503 "ainda não configurado").
- **Propósito:** BI da clínica para a gestão. **Área:** Metas/BI (+ Marketing).
- **Telas:** `dashboard-visao-geral`, `dashboard-agendamentos`, `dashboard-calendario`, `dashboard-consultoras`, `dashboard-contratos`, `dashboard-crm` (leads Kommo), `dashboard-fechamentos` (cirurgias fechadas), `dashboard-financeiro` (entradas, saídas, parcelas, controle de pagamentos), `dashboard-produtos`, `dashboard-anuncios` (Google Ads), `dashboard-organico` (Instagram, desativado), `dashboard-pop`, `dashboard-rotinas` (cópia exata do poperotinas), `dashboard-MODELO`; filtro de período compartilhado; `index.html` com login (password-toggle). Gestão de acessos via API (`acessos`: nome, hash, abas, admin).
- **Leitura inteira (2ª passada):**
  - **index:** shell "Painel de Controle". Login nome/senha, menu de áreas (abas permitidas por usuário), troca de senha (senha atual/nova/confirmar), gestão de acessos (nome, senha, abas permitidas, e-mail), "Editar links de acesso", atalho para "E-mails de Agenda (Google Calendar)", "+ Nova área", Atualizar.
  - **Visão Geral:** KPIs de leads de entrada, consultas marcadas, cirurgias realizadas; gráfico mensal de Faturamento, Despesas e Lucro. Faturamento = entradas operacionais pela data. Também: margem de lucro, investido em Ads, CPL.
  - **Agendamentos:** consultas por mês, por local, lista paginada; filtros médico, tipo de consulta, local, período.
  - **Calendário Cirúrgico:** agenda de cirurgias por período.
  - **Performance Consultoras:** faturamento por consultora; detalhe de cirurgias e consultas por consultora.
  - **Contratos:** contratos por paciente; filtros status e tipo de contrato.
  - **BI CRM Kommo:** funil de conversão, evolução de consultas por mês, por funil; filtro por data de criação. KPIs: leads criados, oportunidades, ganhos, perdidos.
  - **Fechamentos:** agendamentos → fechamentos, faturamento por mês, **taxa de conversão por mês**, procedimentos por mês. Métricas: cirurgias fechadas, realizadas e previstas, fechamentos dentro do mês, receita gerada e prevista.
  - **Financeiro:** faturamento × despesas (regime de competência), receita por fonte, **valores destinados a bonificações**.
  - **Produtos & Serviços:** vendas de produtos (comprou/em aberto), vendas detalhadas, aplicações Mounjaro e histórico; filtro por consultora.
  - **Anúncios:** Google Ads com tráfego por tipo, termos de pesquisa, evolução, ranking e detalhamento de criativos. Métricas: impressões, alcance, cliques, leads, investimento, CPL. Comparação com período anterior.
  - **Orgânico Instagram** (desativado): crescimento da conta, top 5 e lista de Reels e Estáticos, ordenação por visualizações, alcance, curtidas, comentários, compartilhamentos, engajamento.
  - **POPs (dashboard-pop):** mesma UI do poperotinas (Rotinas, POPs, Jornada, Histórico).
  - **Rotinas:** pessoas (nome, cargo) com itens de rotina.
  - **MODELO:** template genérico com marcadores "TODO / Dr. Cliente", reforçando que é cópia de um modelo multi-cliente.
  - Cada dashboard tem tela própria de "Senha de acesso" e filtro de período compartilhado (`periodo-filter.js`).
- **APIs:** agendamentos, calendario, consulta-detalhe, consultas-pagamentos, crm, fechamentos, google-ads, produtos; `acessos`, `users`, `trafego` e `organico` são legados desativados (410/503).
- **Cópia/variação:** comentários dizem que os endpoints "antes apontavam pro Apps Script de **outro cliente**". É uma cópia do painel de gestão de outro cliente, adaptada.
- **Riscos:** **token da API de operação escrito no código-fonte** (`api/fechamentos.js`), e `/api/fechamentos` devolve o **dashboard financeiro consolidado sem autenticação** (cache público de 1 h). **`data/agendamentos.json` público com 518 agendamentos** (nome do paciente, data, consultora, médico), ~195 KB. `data/crm.json` e `data/agendamentos.js` provavelmente também têm dados pessoais.

## 6. painel-medico — Agenda Cirúrgica dos Médicos
- **Cliente:** Pinhabel. **Domínios:** agendacirurgica.clinicapinhabel.com.br, painel-medico.vercel.app
- **Último deploy:** 2026-06-25. **Tipo:** HTML estático (index.html + `shared/medico.js`).
- **Backend:** `painel-operacao-deploy/api/agenda-medicos` (view `vw_agenda_medicos` no Supabase xgyv). Antes era um Apps Script read-only com IMPORTRANGE.
- **Propósito:** agenda cirúrgica **somente leitura** para médicos/equipe. **Área:** Operação/agenda.
- **Leitura:** lida inteira (index.html + medico.js).
- **Telas:** página única "Agenda cirúrgica" com busca por paciente, filtro De/Até, atalhos (Próximas, Hoje, Próximos 7 dias, Próximos 30 dias, Tudo), limpar filtros e Atualizar. Exige `?c=<código secreto>` na URL; sem o código a página não carrega.
- **Riscos:** **chave da API e código de acesso escritos no JS público** (`medico.js`), então qualquer um que leia o JS consegue a agenda (nomes de pacientes/cirurgias).

## 7. calculadora — Calculadora de Procedimentos (neurocirurgia)
- **Cliente:** Pinhabel. **Domínios:** calculadora.clinicapinhabel.com.br, calculadora-flax-chi.vercel.app
- **Último deploy:** 2026-06-25. **Tipo:** HTML estático single-file app (servido numa pasta com nome de hash, `bf693c…/`), `app.js` com ~120 KB.
- **Backend:** `painel-operacao-deploy/api/calc` (estado jsonb `calc_estado`, CALC_TOKEN); localStorage como cache offline. `apps-script-backend.gs` (legado: abas Config, Procedimentos, Combinações, Simulações) continua publicado.
- **Propósito:** montar orçamento ou simulação de procedimentos cirúrgicos (config, catálogo de procedimentos, combinações, simulações por paciente). **Área:** Precificação/Calculadora (orçamento cirúrgico).
- **Leitura:** lida inteira (index.html + app.js, servidos em `/<hash>/`; a raiz do domínio dá 404). O `pacientes.js` não foi baixado.
- **Abas e funcionalidades:**
  - **Simulador de Propostas:** paciente, procedimento principal + procedimentos adicionais, regras de combinação com tempo adicional e economia externa, honorários cheios e médicos, investimentos externos (hospital/anestesia) e internos, desconto concedido com motivo e desconto máx. saudável, forma de pagamento com taxa de cartão, comissão comercial e operacional. Saídas: custo previsto, lucro previsto, margem final, **preço mínimo saudável**, sugerido combinado. Status da simulação, observações médicas.
  - **Procedimentos:** preço e tempo por nível de complexidade (Baixa/Média/Alta), duplicar/editar/excluir.
  - **Combinações.**
  - **Histórico** de simulações.
  - **Configurações da clínica:** custo fixo mensal total, horas de consulta e de procedimento por mês, duração média da consulta, capacidade de consultas/mês, balde consulta × procedimento → custo fixo/h. Também: lucro mínimo por hora, margem mínima, desconto máximo padrão, ponto de equilíbrio, receita e lucro potencial/mês. Exportar JSON e resetar dados.
- **Telas/arquivos:** `index.html`, `app.js` (config, procedimentos, combinações, simulações, escapeHtml contra XSS), `pacientes.js` (seed de autocomplete), `styles.css`.
- **Riscos:** **`pacientes.js` público com centenas de nomes completos de pacientes** (~19 KB). A proteção é só por obscuridade da URL. O `.gs` legado também está publicado.

## 8. poperotinas-pinhabel — POPs, Rotinas e Jornada
- **Cliente:** Pinhabel. **Domínios:** poperotinas.clinicapinhabel.com.br
- **Último deploy:** 2026-07-31. **Tipo:** HTML estático + 1 função (`api/store.js`).
- **Backend:** Supabase xgyv (service key no servidor). Leitura pública; escrita exige a senha do gestor (POPEROTINAS_SENHA).
- **Propósito:** manual de POPs, checklist diário de rotinas por pessoa/cargo e jornada do paciente. **Área:** POPs/rotinas.
- **Leitura:** lida inteira.
  - **Abas:** Rotinas, POPs, Jornada do paciente, Histórico.
  - **POP:** título, categoria, setor, responsáveis (tags), resumo, passos em ordem, observações. "+ Sugerir POP" fica aberto para a equipe; "+ Novo POP", editar e excluir exigem a senha do gestor.
  - **Jornada:** etapa com título, fase, quando acontece, ações, observações do gestor.
  - **Filtros:** setor, responsável, busca, histórico (Hoje / 7 / 30 dias).
- **Telas:** `index.html` (abas POP, Rotina, Jornada; modo gestor para criar/editar/excluir/salvar tudo), `dashboard-rotinas.html` (acompanhamento das tarefas marcadas).
- **Dados:** `pops` (título, categoria, resumo, passos[], observações, responsáveis[], status, criado por), `rotinas` (pessoa, cargo, itens jsonb), `jornada` (ordem, fase, …), `rotinas_checks` (histórico diário de tarefas concluídas; desmarcar só no mesmo dia; nunca apaga o histórico). `ROLLBACK.md`, hotfix da jornada.
- **Cópia:** `dashboard-rotinas.html` e `custom-select.js` são idênticos aos do painel-controle.
- **Riscos:** leitura pública de POPs/rotinas/nomes de funcionários. A senha de gestor é única e compartilhada.

## 9. precificacao — Precificação + Estoque de injetáveis
- **Cliente:** Pinhabel. **Domínios:** precificacao.clinicapinhabel.com.br, precificacao-ebon.vercel.app
- **Último deploy:** 2026-09-21. **Tipo:** HTML estático (index + `app.js`, `calc.js` como motor puro testado, `store.js`), subapp `/estoque`.
- **Backend:** Fase 1 em localStorage (`precificacao.v4`). SQL para Supabase xgyv single-tenant (Fase 3a): custos, insumos, suplementos, produtos de revenda, estoque Pinhabel, leitura do estoque pela precificação, imposto por área.
- **Propósito:** formar o preço de serviços, protocolos e programas a partir de custos. **Área:** Precificação (+ Estoque).
- **Leitura:** lida inteira (index, app.js de ~490 KB, calc.js, 3 telas de /estoque).
- **Achados da 2ª passada:**
  - Além do localStorage, o app.js lê do Supabase `operacao_protocolos`, `operacao_medicamento_lotes`, `operacao_suplemento_lotes` e `operacao_insumo_lotes`. O `/estoque` lê `mounjaro_produtos`, `mounjaro_lotes`, `mounjaro_movimentos` e `vw_mounjaro_estoque_produto`.
  - **Cadastros:** princípios ativos (classe terapêutica, subclasse, mecanismo, controle regulatório), medicamentos (nome comercial, apresentação, fabricante, registro Anvisa, EAN, forma farmacêutica, via, dosagem, embalagem), fórmulas compostas, componentes e pools de suplementos, insumos descartáveis (agulha, cateter, equipo, eletrodo…).
  - **Pessoas:** encargos CLT (INSS patronal + RAT + terceiros, FGTS, férias + 1/3, 13º), benefícios, horas trabalhadas/mês, custo por hora e por minuto.
  - **Preço:** custo direto + indireto, markup, margem desejada/mínima/final, lucro desejado, preço de venda desejado, faixas parceladas por operadora (débito, crédito à vista, antecipado ~30 dias), imposto sobre a comissão.
  - **Tipos precificados:** consulta, acompanhamento, cirurgia, procedimento, protocolo (consultas incluídas, duração).
  - **/estoque:** painel de estoque (tipo, princípio ativo, estoque atual, valor em estoque, consumo no mês e por paciente, alertas). Form de estoque com abas Medicamentos/Suplementos/Insumos × Estoque atual/Lotes/Movimentações e entradas por tipo. Tela "Estoque injetáveis real" só de leitura.
- **Telas/funcionalidades:**
  - Index/configurações: **custos fixos** (aluguel, condomínio, IPTU, energia, … editáveis) + capacidade (salas × dias/mês × horas/dia × ocupação) → **custo por minuto de estrutura**; **profissionais** e remuneração (por hora ou por produção), **perfis de encargos** (soma de %); categorias de serviço (Consulta, Protocolo, Procedimento, Cirurgia, Exame, Retorno, Pacote); **produtos/medicamentos** com variações de dosagem (valor por unidade = custo da embalagem / quantidade) e itens controlados; **custos variáveis** (maquininhas com taxas débito/crédito/parcelas, impostos, outros fixos ou %); comissão por área e por profissional no serviço; gratificação e imposto sobre comissão; custos indiretos de pessoas; simulador de medicamentos por dose.
  - `/estoque`: `dashboard-estoque`, `estoque-injetaveis-real`, `form-estoque-injetaveis` (cadeia suplemento → insumo).
- **Cópia/variação:** o schema single-tenant foi "gerado dos schemas do **Rômulo**" (multi-cliente, `cliente_id` + RLS). Há `limpar-seed-mentalize.sql` → derivado do projeto Rômulo/Mentalize. Contém docs de specs/plans (`docs/superpowers`).
- **Riscos:** dados em localStorage (sem backup nem compartilhamento). Docs internos publicados.

## 10. scripts-pinhabel — Scripts do Comercial
- **Cliente:** Pinhabel. **Domínios:** scripts.clinicapinhabel.com.br
- **Último deploy:** 2026-10-23. **Tipo:** HTML estático + supabase-js (CDN) + 1 função (`api/entrar`).
- **Backend:** Supabase xgyv (chave **publishable** no front, RLS "só quem está logado"). Antes era a planilha "Scripts Comercial" via Apps Script.
- **Propósito:** biblioteca de scripts de venda e vídeos por profissional e categoria, jornada do paciente e tipos de atendimento. **Área:** Scripts de venda.
- **Leitura:** lida inteira.
  - **Abas:** Jornada do paciente, Scripts, Vídeos para Cadência.
  - **Categoria de scripts:** nome, objetivo.
  - **Mensagem:** texto, "quando dar preferência", pré-visualização, **personalizar antes de copiar** e botão Copiar.
  - **Profissional:** cada um com seus scripts; gerenciar profissionais.
  - **Jornada:** etapas com explicação.
  - **Tipos de atendimento:** lista única.
  - **Vídeo:** assunto, link, sugestão de uso, categorias.
  - **Filtros:** profissional, tipo de atendimento, busca. Login só por senha; botão sair.
- **Telas/dados:** `index.html` + `app.js` (~100 KB): tabelas `scripts_profissionais`, `scripts_categorias`, `scripts_videos`, `scripts_jornadas` (etapas por jornada), `scripts_tipos_atendimento` (lista única). Login "só senha" (`api/entrar`): faz o SHA-256 da senha, procura em `operadores` (mesma senha do painel de operação) e gera uma sessão por magic link da conta única da clínica no servidor.
- **Riscos:** uma conta Supabase compartilhada por todos os usuários (sem rastreabilidade individual). A chave publishable no front é esperada.

## 11. simulador-bonificacao-pinhabel — Simulador de Bonificação
- **Cliente:** Pinhabel. **Domínios:** calculodebonificacoes.clinicapinhabel.com.br
- **Último deploy:** 2026-10-19. **Tipo:** HTML estático (index.html de ~7.000 linhas) + funções `api/simulador`, `api/simulador-backup`.
- **Backend:** Supabase (SUPABASE_URL via env; pela referência do painel-pinhabel é xgyv), tabela singleton `simulador_bonificacao_estado` (estado jsonb + versão). Substituiu o localStorage.
- **Propósito:** desenhar e simular o modelo de bonificação da equipe. **Área:** Metas/BI (remuneração variável).
- **Leitura:** lida inteira (index.html de ~455 KB).
  - **Cadastro:** pessoas (nome, cargo, responsabilidades), fontes de receita ("de onde tira", % destinado à bonificação), participação de cada pessoa.
  - **Mês:** "+ Novo mês" com dados do mês, faturamento ideal, níveis de desempenho por pontos ("a partir de"), metas gerais, metas por pessoa, metas extras, **meta de esforço**, critérios com pontos e "vale (%) da meta", mínimo obrigatório (%), "paga do potencial (%)".
  - **Saídas:** valor de bonificação projetado (pool) e valores finais.
  - **Extras:** guia embutido "Como funciona" (Parte 1 cadastro, Parte 2 o mês, Parte 3 cálculo), **Gerar PDF**, backup com cópias automáticas, baixar cópia, restaurar de cópia, começar do zero.
- **Funcionalidades (pelo modelo replicado no painel-pinhabel):** cadastro de pessoas e pesos por fonte de receita; % de pool por fonte (consultas, cirurgias, produtos, protocolos, acompanhamentos); metas pessoais com peso, objetivas e subjetivas (tempo de resposta, no-show, Amplimed, GMB); faixas de atingimento → multiplicador; teto de pontos por meta; prêmios extras; backup do estado.
- **Riscos:** **`/api/simulador` aceita GET/PUT sem autenticação**: qualquer pessoa com a URL lê e **sobrescreve** o estado do modelo de remuneração.

## 12. contratos-rodrigo-pinhabel — Termos/Contratos com assinatura
- **Cliente:** Pinhabel. **Domínios:** termos.clinicapinhabel.com.br
- **Último deploy:** 2026-07-23. **Tipo:** Next.js (App Router, TS).
- **Backend:** Supabase xgyv (o schema da operação diz "a mesma do sistema-contratos"), auth próprio (`/api/auth/*`, senha com hash), **ZapSign** (criação do documento + signatários, entrega por e-mail/WhatsApp, modos de autenticação tela/token e-mail/SMS, webhook de status), geração/preenchimento de **DOCX** com placeholders.
- **Propósito:** emitir contratos e termos (contrato de prestação de serviços médicos/cirúrgicos) e coletar a assinatura do paciente. **Área:** Contratos/assinatura.
- **Telas:**
  - `/dashboard` (indicadores de documentos).
  - `/pacientes` e `/pacientes/[id]` (cadastro e busca de paciente, histórico de documentos).
  - `/novo-documento` (escolhe o modelo, preenche os placeholders da instância: tipo de contrato, procedimento, hospital, data da cirurgia, honorários, reserva, restante, formas de pagamento → envia).
  - `/configuracoes` (abas Clínica: razão social, CNPJ, endereço, médico, CRM, contato DPO, cidade; Documentos: modelos com editor de cláusulas e editor de placeholders, `/configuracoes/documentos/novo`, `/upload` de modelo DOCX com análise de placeholders, `/[id]`, `/[id]/versoes` com histórico e restauração de versão).
  - APIs: contratos/criar, documentos (enviar, enviar-avulso, arquivo), templates (docx, modelo-docx, analisar-docx, versões), usuários (CRUD), clínica, admin/seed-templates, webhooks/zapsign.
- **Perfis:** usuários do sistema (gestão de usuários em `/api/usuarios`); middleware de sessão.
- **Cópia/variação:** o `schema.sql` é o "Sistema de Termos da Clínica **Dra. Mychelle Amaral**" (projeto `mychelle-termos`), reaproveitado. A minuta-base foi trocada para a do Dr. Rodrigo.
- **Riscos:** guarda CPF e dados de pacientes (esperado, mas a tabela `pacientes` é compartilhada com a operação no xgyv). A minuta foi gerada automaticamente e precisa de revisão jurídica (o próprio código avisa).

> **Leitura parcial (apps Next.js atrás de login):** painel-pinhabel (`gestao.` → 307 `/login`), comercial-pinhabel (`acompanhamentocomercial.` → 307 `/login`) e contratos (`termos.` → 307 `/login`). Ficam com o mapeamento da 1ª passada.

## 13. vercel-deploy-avaliacoes — **RECLASSIFICADO para o cliente Espaço Ferraz** (fora do grupo Pinhabel; mantido aqui só como registro)
- **Cliente identificado:** **Espaço Ferraz / Dr. Danilo Ferraz** (título "Avaliação de Atendimentos — Dr. Danilo Ferraz"; Apps Script "Avaliacao de Consultas (Espaco Ferraz)").
- **Domínios:** analiseconsultas.espacoferraz.com.br, vercel-deploy-avaliacoes.vercel.app
- **Último deploy:** 2026-06-22. **Tipo:** HTML estático (em pasta com nome de hash) + `apps-script-avaliacoes.js` + `atualizar.sh` (deploy via CLI).
- **Backend:** Google Apps Script → Google Sheets (cada avaliação vira uma linha; o áudio fica num link externo: Drive/Meet/OneDrive).
- **Propósito:** avaliar a qualidade de consultas/atendimentos (formulário de avaliação com link da gravação). **Área:** Comercial/CRM (qualidade de atendimento).
- **Riscos:** proteção só por obscuridade da URL. O Apps Script está publicado como "Qualquer pessoa".
- **Ação sugerida:** mover para o grupo do cliente Espaço Ferraz.

---

## Funcionalidades por área (grupo pinhabel)

| Área | Projetos | Principais funcionalidades |
|---|---|---|
| Operação/agenda | painel-operacao, painel-operacao-deploy, painel-medico | Cadastro de paciente; agendar consulta; agendar/fechar/solicitar cirurgia (pedido com status de convênio); agenda cirúrgica read-only para médicos; convite automático no Google Calendar; auditoria; cold chain (temperatura da geladeira 2–8 °C) |
| Financeiro | painel-operacao (+ deploy), painel-controle | Entradas/saídas com edição e cancelamento; despesas fixas; orçamento; parcelas de cartão automáticas; parcelas previstas; controle de pagamentos; resumo financeiro; dashboard financeiro |
| Estoque | painel-operacao (Mounjaro, estoque geral), precificacao/estoque | Lotes com FIFO/PEPS, bloqueio de saída acima do saldo, movimentos imutáveis + ajuste, auditoria; estoque de injetáveis; cadeia suplemento → insumo |
| Comercial/CRM | comercial-pinhabel, painel-operacao (vendas, guia Kommo, painel-consultora), painel-operacao-deploy (sync Kommo) — *vercel-deploy-avaliacoes saiu deste grupo (Espaço Ferraz)* | Vendas de produto/serviço/protocolo; devolutivas de conversas (Kommo webhook, pontuações, visto/revisado), plano de gargalos, modo reunião; push; sync de leads Kommo; guia do CRM |
| Metas/BI | painel-pinhabel, simulador-bonificacao-pinhabel, painel-controle | Comissão por nível (Consolo/Mínima/Ideal/Superada) com faturamento + ticket médio + % GMB; ranking; previsibilidade de comissão; mural de objetivos e PDI da vendedora; simulador de bonificação (pool por fonte, pesos, metas, faixas/multiplicador); dashboards de agendamentos, consultoras, CRM, fechamentos, produtos, Google Ads |
| Precificação/Calculadora | precificacao, calculadora | Custo por minuto de estrutura; profissionais/encargos/remuneração por produção; produtos com dosagens; maquininhas/impostos; comissão por área; orçamento/simulação de procedimentos cirúrgicos (combinações) |
| Contratos/assinatura | contratos-rodrigo-pinhabel | Modelos com cláusulas e placeholders, upload/análise de DOCX, versões, emissão por paciente, envio ZapSign (e-mail/WhatsApp/SMS), webhook de status |
| POPs/rotinas | poperotinas-pinhabel (+ dashboard-rotinas no painel-controle) | POPs com passos e responsáveis; rotinas por pessoa/cargo com check diário e histórico; jornada do paciente |
| Scripts de venda | scripts-pinhabel (+ aba Scripts no comercial-pinhabel) | Scripts e vídeos por profissional/categoria, jornadas, tipos de atendimento |
| Social/Marketing | painel-controle (dashboard-anuncios/organico) | Google Ads via planilha (ativo); Meta Ads e Instagram desativados |

## Riscos consolidados
1. **Nomes de pacientes em arquivos públicos:** painel-operacao `data/catalogo.js` (centenas), painel-controle `data/agendamentos.json` (518 agendamentos com paciente/data/consultora; também `agendamentos.js` e `crm.json`), calculadora `pacientes.js` (centenas).
2. **Tokens e chaves no código/front:** token da API de operação escrito no código (painel-controle `api/fechamentos.js`); chave da API e código de acesso no JS público do painel-medico; token da API no front do painel-operacao.
3. **Endpoints sem autenticação:** painel-controle `/api/fechamentos` (financeiro consolidado), painel-operacao-deploy `/api/crm` (leads Kommo), simulador `/api/simulador` (leitura **e escrita**).
4. Os domínios próprios ficam fora do SSO da Vercel. `painel-operacao-deploy` não tem nenhuma proteção.
5. Autenticação fraca e compartilhada: senha única de gestor (poperotinas), conta Supabase única (scripts), links com token/código na URL (painel-pinhabel, painel-medico).
6. Produção do painel-pinhabel publicada a partir de uma branch de feature.

## Cópias/variações identificadas
- painel-controle ← painel de gestão de **outro cliente** (endpoints neutralizados).
- precificacao ← schemas do **Rômulo** (multi-cliente) / seed **Mentalize**.
- contratos-rodrigo-pinhabel ← sistema de termos da **Dra. Mychelle Amaral**.
- `dashboard-rotinas.html` idêntico entre poperotinas e painel-controle. O `preview-bonificacao` do painel-pinhabel reproduz o simulador-bonificacao.
