# Mapeamento Vercel — grupo mychelle (Dra. Mychelle Amaral)

Somente leitura (team_ZN3AXBTYQYh8bxRNqcl744Hd). 24 projetos; todos com deploy de produção READY e árvore de arquivos (deploys via CLI, não Git). Nenhum usa Supabase xgyv; os que têm backend usam srby (compartilhado, RLS por cliente_id).
Cobertura de leitura (detalhe por tela em cada seção, "Cobertura"/"Nível de leitura"):
- Telas baixadas INTEIRAS por GET público (sem cookies, sem /api, sem login, sem arquivos de dados): mychelleamaral (todas; só api/ig-upload.js parcial), mychelle-operacao (baixadas inteiras, analisadas por extração), os 11 estáticos de 06 (simulador, precificacao, manual, orgconsultas, calculadora, scripts, pops, pre-consulta, respostas-preanamnese, cadastro, indicar-amiga), lpacompanhamentos, respostas-questionario, painel-gestao-deploy, vercel-deploy.
- PARCIAIS (só ~2 KB de cada arquivo via get_deployment_file_contents + login público): acompanhamento-mychelle e os 4 Next (rotas internas redirecionam para /login), ebook-suplementos (casca + textos de JS).
- PARCIAL sem complemento: painel-acompanhamento — o GET público foi negado pelo controle de permissões deste ambiente (e o sub-agente recusou por escopo); faltam schema.sql, programa.html, form-novo-programa.html, p.html.
- Não abertos de propósito: supabase/.env (operacao), import-pacientes-quark.sql (cadastro), snapshots/rollbacks/import SQL com dados de pacientes, dados-*.json (Ferraz) — só registrada a exposição.

Projetos de OUTROS clientes listados neste grupo: ebook-suplementos (Dra. Larissa Bianca), lpacompanhamentos (Espaço Ferraz / Dra. Giovana Ferraz), respostas-questionario (Espaço Ferraz / Dr. Danilo Ferraz), vercel-deploy (Espaço Ferraz / Dr. Danilo Ferraz — painel BI/comercial), painel-gestao-deploy (MedSales interno).

## RISCOS CRÍTICOS (ação imediata do dono)
- mychelle-operacao: `supabase/.env` publicado (HTTP 200 no domínio público) com e-mail+senha da conta Supabase da clínica; mesma senha hardcoded em `shared/operacao.js` → leitura/escrita total dos dados da clínica no srby. Snapshots .jsonl, rollbacks .json, import-*.sql e ~32 scripts .py com dados/nomes de pacientes publicados.
- cadastro: `supabase/import-pacientes-quark.sql` com ~323 pacientes (nome, e-mail, celular, convênio) no deploy; acessibilidade pública NÃO verificada (checagem bloqueada); possível segredo Quark em JS legado publicado.
- vercel-deploy (Ferraz): keys de Apps Script e chave de sync em código/vercel.json; senhas em texto puro em 6 HTMLs públicos; /api/users entrega hashes publicamente (login comparado no navegador); dados-*.json públicos (~1,2 MB).
- Logins só com senha e e-mail fixo embutido no JS público (vários com conta @medsalesbr.com da agência); POPs: qualquer logado aprova/exclui.
- Padrão geral: conta Supabase única por clínica, perfis só no front, chave publishable no JS, supabase-js via CDN sem SRI, pastas supabase/ e scripts publicados junto com o front.

## mychelleamaral

- **Nome Vercel:** mychelleamaral (prj_CWjH3wErivFTgqPvx6YT3AaqunEH); package.json `mychelleamaral-painel`
- **Cliente:** Dra. Mychelle Amaral (clínica médica, perfil gineco/cirúrgico), agência MedSales
- **Domínios:** mychelleamaral.vercel.app, gestaodramychelle.medsalesbr.com, acessosgeral.mychelleamaral.com.br, pops.mychelleamaral.com.br (redirect `/` → `/dashboard-pop.html`), popconsultas.mychelleamaral.com.br (redirect `/` → outro projeto `orgconsultas-mychelle.vercel.app`)
- **Último deploy prod:** dpl_9iFLqXnzqBdJXXw7QrUDvfCU34j4 (READY, ~2026-11-19)
- **Tipo:** HTML estático (shell + dashboards em iframe) + 1 função serverless Node (`api/ig-upload.js`); Chart.js 4.4.7 e supabase-js@2 via CDN jsDelivr (supabase-js sem versão fixa)
- **Backend/integrações:**
  - Supabase **srby** (compartilhado) direto do navegador: chave publishable no JS (`bi-adapter.js`, `api-client.js`) + Supabase Auth; separação por cliente só via RLS (o código diz explicitamente que não há filtro de cliente_id).
  - Tabelas lidas: `consultas`, `operacao_fechamentos`, `vendas_servicos`, `fechamento_cirurgia`, `operacao_entradas`, `operacao_saidas`, view `operacao_saldo_servicos`, `gestao_crm_leads`, `gestao_trafego_ads`, `gestao_ig_posts`, `gestao_ig_conta`, `gestao_config` (jsonb: links da aba Acessos, pipelines CRM, posts ocultos). Escritas: `gestao_config`, `gestao_rotinas`, `gestao_jornadas`, `gestao_checklists`, `gestao_cadencias`.
  - Kommo (CRM) sincronizado para `gestao_crm_leads` por job externo "gestao-kommo-sync" a cada 30 min (fora deste projeto).
  - Meta Ads (`gestao_trafego_ads`) e Instagram Graph (posts/conta) ingeridos por Apps Script → Edge Function `gestao-ingest` (fora deste projeto).
  - Vercel Blob (`@vercel/blob`): `api/ig-upload.js` recebe POST do Apps Script com URL da mídia IG + postId, baixa do CDN da Meta e grava em `ig-mychelle/` (URL permanente, idempotente); auth por header `X-Upload-Key` = env `IG_UPLOAD_KEY`.
  - Legado aposentado citado nos comentários: Apps Script/planilhas (`painel-bi-leitor.gs`, `pops.js v3`), senha única SHA-256, `/api/users`, permissões por aba, "Mapa de Acessos".
  - Links externos: apps irmãos `pops-mychelle.vercel.app` e `scripts-mychelle.vercel.app`; Biblioteca de Anúncios do Facebook.
- **Propósito:** Painel de controle/BI da clínica (marketing → CRM → agenda → fechamentos → financeiro) mais um hub de processos da equipe (rotinas, jornada, checklists, cadências de vídeos).
- **Áreas de negócio:** Metas/BI, Financeiro, Comercial/CRM, Operação/agenda, Social/conteúdo, POPs/rotinas, Acompanhamento de paciente (jornada/cadências), Outro (central de links "Acessos").

### Telas / arquivos

- **index.html — Shell "Painel de Controle"**
  - Login Supabase Auth email+senha, **conta única compartilhada** (todos veem todas as abas; gestão de usuários/permissões por aba removida — "Decisão L"); Sair; mostrar/ocultar senha.
  - Menu: Visão Geral, Análise de Tráfego, Análise Instagram, Funil CRM, Agendamentos, Fechamentos, Financeiro, Acessos. Cada aba é um iframe lazy com auto-resize.
  - Botão Atualizar (recarrega iframe), auto-refresh ao voltar à aba após >60 s, carimbo "Atualizado às".
  - Aba **Acessos**: central de links por áreas (cards); modal "Configurações de Links" para criar áreas/itens (nome + URL), remover, "Salvar tudo" → `gestao_config.dados.links`.
- **dashboard-visao-geral.html — Visão Geral**
  - KPIs: Leads gerados, Consultas marcadas (total agendado, com canal direto), Fechamentos/Contratos no período, Cirurgias realizadas × previstas, Faturamento (recebido, controle de entrada), Despesas (controle de saída), Lucro/Prejuízo (faturamento − despesas).
  - Filtros: mês e canal (inclui "Não rastreado").
- **dashboard-anuncios.html — Análise de Tráfego (Meta Ads)**
  - KPIs: Investimento, Alcance, Impressões, Cliques no link, Leads/Conversas, CPL, CPC, CPM, CTR, CPR, visitas ao perfil.
  - Período com atalhos (7/14/30/90 dias, este mês, mês passado, este ano, máximo) e **comparação com período anterior**; filtro de criativos (multi-seleção, Top 10).
  - Evolução temporal com escolha de métrica e período independente; ranking de criativos (Top 10 por investimento); detalhamento por criativo; link para a Biblioteca de Anúncios.
- **dashboard-organico.html — Análise Instagram (orgânico)**
  - Conta: seguidores atuais, alcance, visitas ao perfil, visualizações de conteúdo (últimos 30 dias fixos).
  - Posts: total publicado, médias de alcance/curtidas/visualizações/engajamento; Reels × Estáticos (foto/carrossel); Top 5/Top 10 e Piores por alcance, curtidas, comentários, compartilhamentos, visualizações; tabela com thumbnail (Blob), legenda, data, tipo.
  - Ação **ocultar post da análise** / restaurar (persistido em `gestao_config`).
- **dashboard-crm.html — Funil CRM (Kommo)**
  - Seleção de funil (6 pipelines do Kommo, etapas dinâmicas); KPIs Total de leads, Consultas agendadas, Tempo médio de interação (1ª→última mensagem).
  - Gráficos: leads por etapa, tempo médio por etapa; filtro por período (data da 1ª mensagem); filtro "estado" previsto sem dados.
- **dashboard-agendamentos.html — Agendamentos**
  - KPIs: total de agendamentos, consultas finalizadas, agendadas para o futuro.
  - Gráficos: agendamentos por mês (chips de meses; 1 mês → visão semanal), consultas realizadas por mês, consultas futuras por mês; filtros por status e mês.
  - Regras: corte 2024-01, auto-finalização de consulta passada, canal = tipo_consulta.
- **dashboard-fechamentos.html — Fechamentos**
  - KPIs: Fechamentos/contratos, Receita prevista (soma dos fechamentos), Ticket médio, Taxa de conversão real (consultas finalizadas → fechamentos no mesmo mês).
  - Tipos: Cirurgia, Protocolo, Acompanhamento/Procedimento; distribuição por tipo; faturamento por mês; procedimentos por mês (procedimento + meses, Top 5 automático); comparativo consultas finalizadas × fechamentos.
- **dashboard-financeiro.html — Financeiro**
  - KPIs: Faturamento (recebido), Despesas, totais por forma/tipo de pagamento.
  - Gráfico Receita × Custos mensal (seleção de meses; valor cheio no mês de lançamento).
  - **Controle de pagamentos** por serviço/paciente: data de fechamento, valor, pago, em aberto, status Quitado/Parcial/Em aberto, ordenado por maior em aberto, alerta "Sem ID — preencher" (view `operacao_saldo_servicos`). Exibe nomes de pacientes.
- **dashboard-pop.html — Hub "Processos da equipe"** (domínio pops.*)
  - Atalhos para apps próprios: POPs (criação, aprovação de sugestões, consulta) e Scripts de atendimento/vendas (por categoria e profissional).
  - Abas em iframe: Rotinas, Jornada do paciente, Checklists, Cadências. Botão ⚙ "modo edição" **sem senha** (separação só visual), propagado aos iframes via postMessage. `pops-funcionarios.html` só redireciona para `dashboard-pop.html?modo=funcionarios`.
- **dashboard-rotinas.html — Rotinas da equipe**
  - Pessoa (nome, cargo) com itens e subitens de rotina; frequência diária/semanal/mensal/permanente; checklist do dia com progresso, Reiniciar, busca. Seeds com tarefas reais (confirmar pacientes, QuarkClinic, NPS, esterilização, planilhas de pagamentos/preventivos, laboratório).
- **dashboard-jornada.html — Jornada do paciente**
  - CRUD de jornadas (primeira consulta, retorno, cirurgia…) com etapas ordenáveis: nome, o que acontece, canal (WhatsApp, presencial, hospital, laboratório…), responsável.
- **dashboard-checklists.html — Checklists por setor**
  - CRUD (título, setor, descrição, itens) com marcação/progresso e reinício; setores Recepção, Atendimento clínico, Enfermagem, Limpeza e Biossegurança, Financeiro, Administrativo, Marketing, Emergências; filtro e busca.
- **dashboard-cadencias.html — Cadências de vídeos**
  - Categorias (nome, objetivo, quando usar) com vídeos (título, URL YouTube/Drive/Vimeo/WhatsApp, descrição); copiar/abrir link; busca. Ex.: pré-consulta, pré-cirurgia, pós-consulta/fidelização, aniversário.
- **bi-adapter.js** — camada de dados única dos dashboards (Supabase srby; paginação, memoização; regras de conversão, competência, saldo de serviços; CRUD de links e posts ocultos em `gestao_config`).
- **api-client.js** — CRUD genérico `window.api` (list/save/delete/ping/indicator) para rotinas/jornadas/checklists/cadências, com cache offline em localStorage.
- **custom-select.js** — dropdown estilizado que substitui `<select>`.
- **api/ig-upload.js** — serverless de espelhamento de mídia IG para Vercel Blob.
- **vercel.json** — redirects por host, headers básicos (X-Frame-Options SAMEORIGIN, nosniff, Referrer-Policy), no-cache nos dashboards.

### Cobertura de leitura (por tela/arquivo)
- **Lida inteira** (arquivo completo baixado; analisado por extração de textos/labels/chamadas via grep, sem despejar o arquivo): index.html, dashboard-visao-geral, dashboard-anuncios, dashboard-organico, dashboard-crm, dashboard-agendamentos, dashboard-fechamentos, dashboard-financeiro, dashboard-pop, dashboard-rotinas, dashboard-jornada, dashboard-checklists, dashboard-cadencias, pops-funcionarios.html, bi-adapter.js, api-client.js, custom-select.js, vercel.json, package.json.
- **Parcial:** api/ig-upload.js — função serverless (GET público devolve 405); lido só pelo MCP, truncado (~932 caracteres finais omitidos). Auth, validação e checagem de idempotência foram lidos; o trecho de download/`put()` no Blob foi inferido dos comentários.

### Cópia/variação
- Derivado do **template "Dr. Danilo"** (comentários citam migração de paleta e regras financeiras herdadas). Padrão "Painel Geral MedSales" (shell + iframes + bi-adapter) provavelmente repetido em outros clientes. POPs, Scripts e "orgconsultas" foram desmembrados para projetos Vercel próprios (pops-mychelle, scripts-mychelle, orgconsultas-mychelle).

### Riscos vistos
- Chave publishable do Supabase **srby** (compartilhado entre clientes) hardcoded no JS; isolamento entre clientes depende 100% de RLS.
- **Conta única compartilhada** para toda a equipe: sem perfis, sem auditoria individual, todos veem financeiro e nomes de pacientes.
- Hub de processos com "modo edição" sem senha; no domínio pops.* a sessão Supabase não é compartilhada (localStorage por origem), então leitura/escrita depende de policy RLS para anônimos ou cai em cache/dados-semente — verificar se existe policy anon de escrita.
- Dados de pacientes (nomes, valores pagos/em aberto) renderizados no navegador; cache em localStorage.
- supabase-js de CDN sem versão fixa e sem SRI.
- `/api/ig-upload` público protegido só por chave estática em header; baixa URL arbitrária do corpo (SSRF/abuso de Blob se a chave vazar).
- Dependência de jobs externos (Apps Script, Edge Function `gestao-ingest`, `gestao-kommo-sync`) não versionados aqui.
- Nomes de funcionárias embutidos nos dados-semente das rotinas.

_Nota de método:_ `get_deployment_file_contents` devolvia o conteúdo truncado (~2 KB iniciais); o restante dos arquivos estáticos foi lido por GET público somente-leitura em mychelleamaral.vercel.app (mesmo deploy de produção). Nada foi alterado na Vercel e o Supabase não foi acessado.
## mychelle-operacao

- **Nome:** mychelle-operacao (prj_PzQUTyJUUrLESKSQNGbSXDu7gdub). Internamente: "mychelle-painel-operacao", "Operação · Dra. Mychelle Amaral" (Med Sales BR).
- **Cliente:** Dra. Mychelle Amaral (clínica médica, ginecologia/estética; agência MedSales).
- **Domínios:** operacao.mychelleamaral.com.br (custom, **público**), mychelle-operacao.vercel.app (SSO Vercel).
- **Último deploy prod:** dpl_CbagVDDTdvag8RBNrKHqWHA7hiY7 (READY, ~2026-11-13). 139 arquivos, raiz publicada = `src/` (cleanUrls).
- **Tipo:** HTML estático multipágina + JS vanilla compartilhado (`shared/operacao.js`, ~3.900 linhas, v4 de 2026-07-04). supabase-js@2 via CDN jsDelivr (sem versão fixa). Sem build, sem API própria.
- **Backend/integrações:**
  - Supabase **srby** (projeto compartilhado com outras clínicas da agência; isolamento por `cliente_id` = `meu_cliente_id()` + RLS). Acesso **direto do navegador** com chave publishable. Substituiu o backend antigo Apps Script + planilhas ("arquivo morto").
  - Google Agenda: trigger em `consultas` → `pg_net` → Edge Function `agenda-google` (srby) → Apps Script `calendar.gs` (`doPost` com ops criar/mover/excluir evento, convidados = "Emails do time" da config). Token compartilhado (placeholder no arquivo publicado).
  - Tabelas compartilhadas com o **painel-metas** (Metas/BI/comissões): `consultas`, `fechamento_cirurgia`, `vendas_servicos`, `catalogos`, `cadastro_pacientes` (mesma tabela do app de cadastro).
  - Embutido via iframe no app de Acompanhamento (CSP `frame-ancestors` libera acompanhamentos.mychelleamaral.com.br e acompanhamento-mychelle.vercel.app; `?embed=1` + `postMessage`).
  - Links externos: respostaspreanamnese.mychelleamaral.com.br (respostas de pré-anamnese), termos.mychelleamaral.com.br (termos, no orçamento), wa.me (WhatsApp da paciente em orçamentos abertos).
  - Menciona Sicredi/Cielo (antecipação de recebíveis), sem integração de API.
- **Propósito:** painel de lançamentos do dia a dia da clínica (agenda, orçamentos/fechamentos, recebimentos, despesas, exames, estoque) que alimenta o painel de metas.
- **Áreas:** Operação/agenda, Comercial (orçamentos → fechamentos), Financeiro (entradas, saídas, despesas fixas, fluxo de caixa x competência, DRE simples), Estoque (lotes/validade/FIFO), Laboratório, Cadastro de pacientes; alimenta Metas/BI.

### Login e perfis (RBAC)
- **Conta Supabase única da clínica** (`signInWithPassword`) feita como "bootstrap invisível": o e-mail e a **senha da conta estão hardcoded no `shared/operacao.js` público** (`CLIENTE_PADRAO_EMAIL`, `SENHA_BOOTSTRAP`).
- Cada operadora digita só a própria senha; o app compara SHA-256 (sem sal) com `operacao_config.dados.operadoras[].senhaHash`. Nome da operadora vai em `sessionStorage` e é gravado no campo `operador` de toda escrita (Decisão H). Cada operadora tem `consultora` (comissão no painel-metas), `admin`, `telas[]` e `categoriasOcultas[]` (ex.: esconder "Sócios e distribuição de lucros" no histórico de saídas).
- "Porta dos fundos": se nenhuma operadora tem senha, a senha bootstrap entra como admin.
- Telas controláveis (`Op.TELAS`): agendamentos, orçamentos, orçamentos em aberto, entradas, saídas, painel central, exames, resumo financeiro, manual, estoque (aplicação), estoque (lotes). **Gate é só no cliente** (esconde body e redireciona); o banco só separa por clínica, não por operadora.
- Telas sem `gateAcesso`: form-estoque, form-aplicacoes, form-venda-produto, form-painel-teste (dependem só da sessão).
- Sincronização entre abas via `BroadcastChannel` (ações mutantes disparam recarga).

### Telas / arquivos
- **index.html — Hub "Gestão Operacional"** + login por senha. Cards: Agendamentos, Orçamentos, Exames, Entradas, Saídas, Painel Central, Respostas Pré-anamnese (link externo), Resumo Financeiro, Estoque (badge vermelho/amarelo via `alertasEstoque`). Modal **Configurações** (engrenagem): Operadoras (nome, consultora, senha, admin, telas, categorias ocultas), Categorias/Subcategorias de despesa, **Regras financeiras** (dia de corte do cartão), **Agenda** (e-mails do time → convidados do Google Agenda), listas suspensas (Acompanhamentos, Protocolos, Procedimentos, Cirurgias, Produtos, Profissionais, Tipos de atendimento, Formas de pagamento, Exames Lab, Locais Lab) com adicionar/renomear/remover.
- **form-nova-consulta.html — Agendamentos** (maior form, ~93 KB): novo agendamento (paciente com autocomplete fuzzy + cadastro rápido, tipo de agendamento Clínica/Check-Up/Procedimento/Acompanhamento, acompanhamento vinculado, procedimento, profissional, tipo de atendimento Particular/Convênio→grava "Plano", data agendamento/consulta, início/término, valor da consulta, reserva de pagamento, valor total pago + formas de pagamento → gera recebimento, nota fiscal + status NF, observações "1 vez/já é paciente"). Visão de agenda com navegação de dias (Hoje/←/→), editar/remover. Gera código CONS####. Modo embutido no app de acompanhamento.
- **form-orcamento.html — Orçamentos:** registrar orçamento (paciente, tipo de orçamento = Acompanhamento/Protocolo/Procedimento/Cirurgia, tipo de atendimento, tempo previsto em meses, quantas sessões, valor, data, status Em aberto/Fechado/Perdido, observações). Fechar cria o fechamento com o mesmo código (AC/PR/PC/CR####). Link para termos.
- **form-orcamentos-abertos.html — Orçamentos em Aberto:** abas Em aberto/Fechados/Perdidos/Cancelados, busca, mudar status (fechar/perder/cancelar), remover, botão WhatsApp da paciente.
- **form-dashboard.html — Painel Central** (~231 KB): visão por tipo de serviço (abas Consultas, Acompanhamentos, Protocolos, Cirurgias, Produtos, Avulsos), filtro por status/tipo, busca paciente ou ID; KPIs Total Faturado / Já Recebido / Saldo em Aberto (% recebido); **Ficha completa da paciente** (`fichaPaciente`); alertas "Excesso de pagamento" (ajustar valor ou separar excedente em novo serviço) e "Reconciliar fechamentos" (orçamentos fechados sem fechamento); ações: editar/mover/remover fechamento, mover consulta para fechamento, mover produto, cancelar fechamento com reembolso, reabrir orçamento, registrar recebimento/venda inline.
- **form-painel-teste.html — Painel Central (teste):** versão experimental somente leitura (abas Agenda/Fechamentos/Financeiro, busca). Sem gate.
- **form-entradas.html — Entradas:** registrar recebimento vinculado a serviço(s) a quitar da paciente (lista com saldo vindo da view `operacao_saldo_servicos` + consultas + vendas), data, múltiplas formas de pagamento com parcelas, nota fiscal. Gera RC####. Status automático: crédito = confirmado; outras formas com data futura = "aguardando" (confirmar depois).
- **form-historico-entradas.html — Painel de Entradas:** modos Fechamentos x **Fluxo de caixa**; filtros (busca, tipo, forma de pagamento, status de pagamento, período); KPIs Total recebido, Entrou no caixa, lançamentos; confirmar recebimento, editar/remover RCs, editar fechamentos/vendas/agendamentos.
- **form-saidas.html — Saídas:** registrar despesa (descrição, beneficiário com combobox, categoria/subcategoria hierárquica, valor, forma de pagamento, parcelas, flag "cai na fatura deste mês" ligada ao dia de corte do cartão, data de pagamento/vencimento, **mês de competência**, vínculo a despesa fixa, observação). Sub-fluxo **Antecipação de recebíveis** (valor antecipado, custo → entrada bruta + despesa "Taxas de antecipação").
- **form-despesas-fixas.html — Despesas Fixas:** CRUD de despesas recorrentes (beneficiário, categoria/subcategoria, valor previsto, dia do mês, recorrência, forma de pagamento).
- **form-historico-saidas.html — Histórico de Saídas:** modos **Competência** x **Fluxo de caixa**; busca, forma de pagamento, status; KPIs Total gasto, Média por lançamento, Retiradas de sócios; gera automaticamente pendentes das despesas fixas vencidas (`gerarPendentesDespesasFixas`); editar/remover. Oculta categorias por operadora.
- **form-resumo-financeiro.html — Resumo Financeiro:** toggles Faturamento x Fluxo de caixa; KPIs Faturamento (total vendido), Total de Entradas, Total de Saídas, Lucro do período (Faturamento − Saídas), margem, Saldo no caixa (acumulado), A receber (parcelas de cartão ainda não caídas); listas de entradas e saídas com busca.
- **form-laboratorio.html — Exames:** registrar envio de exame (paciente, exame ex. citologia/captura híbrida, local, tipo de atendimento, data da coleta/emissão, situação Enviado/…).
- **form-historico-laboratorio.html — Histórico Laboratório:** busca, editar/remover, recarregar.
- **form-venda-produto.html — Venda de Produto:** paciente, produto (com saldo do estoque), quantidade, valor total, data, formas de pagamento → gera VP####, baixa de estoque (`saidaEstoque`) e recebimento.
- **form-estoque.html — Estoque (lotes):** abas Produtos/Insumos/Injetáveis; catálogo (nome, categoria, unidade, estoque mínimo); saldo por produto+lote+validade da view; alertas vermelho (zerado/vencido) e amarelo (abaixo do mínimo ou vence em ≤60 dias); entradas com lote/validade/custo unitário.
- **form-aplicacoes.html — Baixa de estoque (aplicação):** registrar aplicação de injetável/produto em paciente com baixa **FIFO** automática por lote (produto, quantidade, data, observação).
- **form-manual.html — Manual Operacional:** guia estático (login e sessão, cadastrar paciente, agendar, quando a paciente fecha na hora/vai pensar/decide depois, lançar recebimento, lançar despesa, registrar exame, editar listas na engrenagem, históricos, FAQ).
- **preview-despesas-fixas.html / preview-nova-despesa.html:** protótipos estáticos de UI (gestão de fixas; nova despesa com valor previsto x pago, diferença/motivo, status, **contas bancárias cadastradas**) — funcionalidade de contas bancárias ainda não implementada.
- **shared/operacao.js:** camada de dados (`Op.callApi(acao, dados)` com ~80 ações CRUD), sessão/RBAC, autocomplete de pacientes (Levenshtein + normalização de acentos), geração de códigos sequenciais por prefixo (P, CONS, AC, PR, PC, CR, RC, VP), auditoria (`operacao_auditoria`), remoção de paciente bloqueada se houver vínculos, cache de config, formatação.
- **shared/catalogo-despesas.js** (árvore categoria/subcategoria de despesa), **edit-modal.js** (modal genérico de edição dos históricos), **date-filter.js / month-filter.js** (filtros de período/mês), **beneficiario-combobox.js** (combobox com cadastro de beneficiário), **searchable-select.js**, **date-picker.js/.css**, **password-toggle.js**, **form-style.css**, fontes woff2 locais.
- **apps-script-calendar/calendar.gs:** Web App do Google Apps Script (doPost criar/mover/excluir evento "Paciente | Tipo", convidados, dia inteiro sem horário; doGet status). Token = placeholder no arquivo.
- **deploy.sh:** deploy com nome de projeto hardcoded e checagem de `.vercel/project.json` — criado após um `vercel --prod` desta pasta ter **sobrescrito o site do Dr. Rodrigo Pinhabel** (2026-06-14).
- **supabase/*.sql:** `schema.sql` (fundação), `estoque.sql`, `agenda-google.sql` (trigger + pg_net, segredo como placeholder), `agenda-emails-time.sql`, `migration-ids-vendas.sql`, `import-agendamentos-v2.sql` (~20 KB), `import-financeiro.sql` (~76 KB), `import-operacao.sql` (~109 KB) — os import-*.sql provavelmente contêm dados reais (não lidos).
- **supabase/DEPLOY.md, README-import-vendas.md:** roteiro de migração (Decisões H/I/J/K, E2E) e do import da planilha operacional (com snapshot antes de DELETE).
- **supabase/*.py (32 scripts, lote de migração/saneamento jul/2026):** import de planilhas (vendas, entradas de julho, sync completo julho), auditorias planilha x banco (financeiro, julho v1–v3/split/totais, duplicatas de RC, pacientes duplicados), backfills (códigos CONS/P, prefixos, valor de consulta), vinculação/reconciliação de recebimentos órfãos com serviços, normalização de notas e grafias de nomes, limpezas/deleções pontuais de RCs (passo1/2/3a/3b) e 3 scripts `fix-<nome de paciente>.py` + 2 `*-mc-<nome>.py` (nomes de pacientes no nome do arquivo e dados embutidos). Autenticam com a conta da clínica via `.env`.
- **supabase/snapshot-*/ (38 .jsonl, 22 não vazios, ~1,34 MB)** e **rollback-*.json (9 arquivos, ~118 KB):** dumps de `consultas`, `fechamento_cirurgia`, `operacao_entradas`, `operacao_fechamentos`, `operacao_laboratorio`, `operacao_saidas`, `operacao_venda_produtos`, `vendas_servicos` — **dados de pacientes e financeiros** (conteúdo não lido).
- **supabase/.env:** variáveis `SUPABASE_URL`, `SUPABASE_ANON_KEY` (publishable), `SUPABASE_LOGIN_EMAIL`, `SUPABASE_LOGIN_PWD` (**senha em texto puro**), `PLANILHA` (caminho local).

### Cobertura da leitura
Todos os HTML/JS/SQL foram baixados inteiros (GET público), mas a análise foi por extração (títulos, labels, botões, `callApi`, gates, KPIs), não por leitura linha a linha.
- **Parcial (extração):** index.html, todos os 17 form-*.html, preview-despesas-fixas.html, preview-nova-despesa.html, shared/*.js auxiliares (só nome/uso), shared/operacao.js (cabeçalho, auth/RBAC, lista de ações e comentários de seção).
- **Quase inteira:** schema.sql, estoque.sql, agenda-google.sql, agenda-emails-time.sql, migration-ids-vendas.sql, DEPLOY.md (início), calendar.gs (estrutura).
- **Não lidos (só nome/tamanho):** import-*.sql, .py (só cabeçalho), .jsonl, rollback .json, .env (só nomes de variáveis).

### Tabelas (srby)
Criadas/declaradas no deploy (todas com `cliente_id` default `meu_cliente_id()`, RLS **sim**, política `for all to authenticated` por cliente, grants só `authenticated`):
- `operacao_fechamentos` — fechamentos de Acompanhamento/Procedimento (e Protocolo legado): código AC/PC, paciente, tempo, valor, status.
- `operacao_orcamentos` — orçamentos (código de serviço, categoria, tipo, tempo, valor, status "Negociação em aberto"/Fechado/Perdido/Cancelado).
- `operacao_entradas` — recebimentos RC#### (serviço, forma, parcelas, valor, NF/tipo de entrada, status confirmado/aguardando).
- `operacao_saidas` — despesas (descrição, categoria/subcategoria, competência, vencimento, forma, parcelas, flag fatura). Colunas `categoria`, `mes_competencia` etc. não estão no schema.sql publicado (drift).
- `operacao_laboratorio` — envios de exames.
- `operacao_agenda_procedimentos` — agenda de procedimentos (pouco usada).
- `operacao_auditoria` — log append-only (select/insert) por operadora.
- `operacao_config` — 1 linha jsonb por cliente (operadoras, senhas-hash, telas, consultora).
- `operacao_configuracoes` — chave/valor (agenda_emails, dia de corte do cartão etc.).
- `operacao_venda_produtos` — vendas de produto VP####.
- `operacao_estoque_catalogo` — catálogo de produtos/insumos/injetáveis com estoque mínimo.
- Views `operacao_saldo_servicos` (valor fechado − pago por serviço, `security_invoker`) e `operacao_estoque_saldo` (saldo por produto+lote+validade).
Pré-existentes no srby e usadas (só ALTER/uso): `consultas` (+ convidados, google_event_id, codigo…), `fechamento_cirurgia`, `vendas_servicos`, `vendas_produtos`, `aplicacoes_mounjaro`, `catalogos`, `cadastro_pacientes`, `clientes`, `operacao_estoque_movimentos` (criada pelo painel de outro cliente, "Rômulo"; RLS segundo o SQL). Usadas sem DDL no deploy: `beneficiarios`, `despesas_fixas`, `catalogo_categorias_despesa`, `catalogo_subcategorias_despesa`.
Triggers: `consulta_agenda_google` (insert/delete → Edge Function, `security definer`), `consulta_preencher_convidados`.

### Cópia/variação
É um **fork do "painel-operacao" do Dr. Rodrigo Pinhabel** (mesma arquitetura de HTML multipágina + `shared/operacao.js` + interface `callApi(acao, dados)` + autocomplete fuzzy; o deploy.sh registra que esta pasta já sobrescreveu o site do Pinhabel). Diferenças: Pinhabel passa por uma API ponte (`painel-operacao-deploy`) no Supabase xgyv dedicado; Mychelle fala **direto com o srby compartilhado** com RLS por `cliente_id`, e tem módulos extras (despesas fixas, beneficiários, competência x caixa, antecipação, estoque por lote/FIFO, venda de produto, configurações por operadora). O estoque reaproveita a tabela de movimentos do painel do Rômulo no mesmo srby → bom candidato a módulos únicos parametrizados no SaaS.

### Riscos
1. **CRÍTICO — `src/supabase/.env` publicado e baixável** no domínio público (HTTP 200, 257 bytes; checado só por HEAD): contém e-mail + **senha em texto puro** da conta Supabase da clínica no projeto compartilhado srby. Rotacionar senha e remover do deploy.
2. **CRÍTICO — mesma senha da conta hardcoded em `shared/operacao.js`** (público). Qualquer pessoa obtém sessão `authenticated` da clínica e lê/escreve todos os dados dela via PostgREST (pacientes, financeiro), contornando o RBAC por operadora, que existe só no front. Também pode ler os hashes SHA-256 sem sal das senhas das operadoras em `operacao_config`.
3. **CRÍTICO (LGPD) — snapshots `.jsonl` (~1,34 MB) e rollbacks `.json` (~118 KB) com dados de pacientes/financeiro publicamente acessíveis** (HTTP 200), além de `import-*.sql` (~200 KB) e 32 scripts `.py` com nomes de pacientes no nome do arquivo e no corpo. Retirar do deploy (`.vercelignore`/mover para fora de `src/`), avaliar incidente.
4. Toda a pasta `supabase/` (DDL, docs, ID do cliente no srby, caminhos locais) é servida publicamente; Vercel publica o diretório inteiro.
5. Projeto Supabase **compartilhado entre clínicas** com isolamento dependendo só de RLS/`meu_cliente_id()`; tabelas criadas por outros painéis (estoque do Rômulo) com schemas divergentes; triggers `security definer` chamando Edge Function com segredo.
6. Porta dos fundos de bootstrap (senha da conta vira admin se nenhuma operadora tem senha); telas sem gate (estoque, aplicações, venda de produto, painel-teste).
7. Schema drift: colunas usadas pelo front ausentes nos SQL publicados; scripts de deleção em massa aplicados direto em produção (com rollback JSON).
8. supabase-js@2 do CDN sem versão fixa nem SRI; `form-painel-teste` e `preview-*` publicados em produção.
9. Histórico de deploy na pasta errada (sobrescreveu o cliente Pinhabel) — risco operacional de projetos com nomes genéricos.
## painel-acompanhamento

> Fonte: arquivos do deploy `dpl_7ZWcuBUefAzRCAkkyzBBugAJAZ7J`, lidos só pelo `get_deployment_file_contents`.
> **Limite da leitura:** a ferramenta cortou todo arquivo maior que ~2 KB. Só li o **cabeçalho** de cada arquivo (título, comentários de topo, primeiras linhas). `vercel.json`, `manifest.json` e `linked-project.json` vieram inteiros. Itens marcados *(inferido)* saem desses cabeçalhos e não do corpo do código. Os tamanhos aproximados vêm do volume cortado de cada arquivo.

| Item | Valor |
|---|---|
| Nome | painel-acompanhamento (`prj_ZdenYIH3cELNdZKQrxfewKjEyUaU`). Nome no PWA: "Acompanhamentos" |
| Cliente | Dra. Mychelle Amaral (clínica médica, ginecologia: o template de exemplo é candidíase de repetição); agência MedSales |
| Domínios | `painel-acompanhamento-orcin.vercel.app` (sem domínio custom; SSO Vercel provavelmente bloqueia o acesso público, mas o DEPLOY.md diz que há **pacientes ativas com link `p?t=<token>` salvo no WhatsApp**, então o domínio está em uso real) |
| Último deploy prod | `dpl_7ZWcuBUefAzRCAkkyzBBugAJAZ7J` (READY, ~2026-11-11) |
| Tipo | HTML/JS estático, multipágina, PWA (manifest, ícones, `cleanUrls`) |
| Backend | Supabase **srby** (projeto multi-cliente compartilhado, `linked-project.json` aponta para srby). Antes: Google Apps Script + planilha (aposentados na migração v3). Edge Function `acomp-paciente` |
| Propósito | Programas de acompanhamento clínico entre consultas: a equipe monta um programa por paciente (anamnese, sintomas, gatilhos, eventos, plano) e a paciente preenche um diário pelo celular via link tokenizado |
| Área | **Acompanhamento de paciente** (diário de sintomas e adesão). Inclui uma **anamnese preenchida pela paciente**, que encosta em Pré-consulta |

### Arquitetura e acesso
- **Equipe** (index, config, programa, form-novo-programa, config-*, importar): `supabase-js@2` via CDN (jsdelivr; `config-visual` usa unpkg) + **Supabase Auth com UMA conta única da clínica**. Depois do login, a pessoa **escolhe o próprio nome** numa lista de operadoras lida de `operacao_config.dados.operadoras`. Essa tabela é compartilhada com o "Painel de Operação" (Decisão V). Não há senha por operadora (a versão antiga tinha SHA-256 por operadora e uma aba "Operadores", ambas removidas).
- **Paciente** (`p.html`): não carrega supabase-js. Tudo passa por `fetch` na Edge Function `acomp-paciente`, autenticado pelo **token de 40 hex do programa** (160 bits) na URL `p?t=…`. Não há senha.
- A lib comum `shared/acompanhamento.js` expõe `Ac.callApi(acao, dados)`, com a mesma interface da era Apps Script.
- Perfis: só **equipe logada (authenticated)** e **paciente por token**. Não há RBAC além disso: a identidade da operadora é declarada (escolha de nome), não autenticada.
- Headers (`vercel.json`): `X-Frame-Options DENY`, `nosniff`, `Referrer-Policy strict-origin-when-cross-origin`; `X-Robots-Tag noindex` em `/p*`; cache de 60s em index/programa/config/form-novo-programa; cache de 1h em `/shared/*`.

### Telas e arquivos
- **`index.html`** (título "Acompanhamentos", ~43 KB): tela inicial da equipe. Tem overlay de login (Supabase Auth, com toggle de senha) e, depois do login, escolha da operadora. *(inferido)* Lista os programas de acompanhamento (ativos/finalizados) com acesso a programa, novo programa e configurações.
- **`programa.html`** ("Programa · Acompanhamentos", ~90 KB): detalhe de um programa/paciente. Cabeçalho com dados da paciente. *(inferido pelo que a edge function esconde da paciente)* Mostra o WhatsApp e o link/token da paciente, a anamnese clínica, as consultas, as anotações da equipe, os check-ins diários, as crises e os eventos, além do acompanhamento de adesão. É a tela de análise do diário.
- **`form-novo-programa.html`** ("Novo programa", ~131 KB, o maior arquivo): cadastro de um programa. Escolhe o tipo de acompanhamento (doença), o modelo de anamnese, o modelo de formulário da paciente, tipos adicionais e campos personalizados por paciente (overrides), e gera o token/link para WhatsApp.
- **`config.html`** ("Configurações", ~86 KB): grade de **tipos de acompanhamento/doenças** (`.doenca-grid`). Hoje a doença é só um rótulo (nome, ativo). Dá acesso aos modelos de anamnese e de formulário e aos modelos de plano.
- **`config-anamnese.html`** ("Editar anamnese · Configurações", ~22 KB): editor de **modelo de anamnese** reutilizável (o que a médica preenche), organizado em blocos com campos (`.bloco-card`, `.campo-row`).
- **`config-formulario.html`** ("Editar formulário · Configurações", ~29 KB): editor em abas do **modelo do app da paciente**, ou seja, o que aparece no diário (sintomas, gatilhos, eventos etc.).
- **`config-visual.html`** ("Editor · Acompanhamentos", ~100 KB): editor visual com **stepper** na topbar. *(inferido)* É um assistente para montar o template completo da doença: sintomas, gatilhos, eventos, predisponentes, tratamentos.
- **`importar-pacientes.html`** ("Importar pacientes", ~28 KB): tabela de pré-visualização de importação (código, nome novo, pills ok/aviso). *(inferido)* Serve para importar ou conciliar pacientes em lote.
- **`p.html`** ("Meu diário · Dra. Mychelle", ~100 KB, `noindex`): **app da paciente**. Gera um manifest PWA dinâmico por paciente (start_url `p?t=<token>`) para que o app instalado não caia no login da equipe. Tem 5 ações:
  - `getPaciente`: carrega o programa já filtrado.
  - `completarAnamnesePaciente`: a paciente preenche a anamnese.
  - `registrarCheckinDiario`: check-in diário com sintomas (sim/não ou intensidade leve/moderada/intensa) e gatilhos.
  - `registrarCrise`: registra uma crise.
  - `registrarEvento`: registra eventos como menstruação, antibiótico, relação sexual, troca de…
- **`shared/acompanhamento.js`** (~118 KB): lib v3. Cuida de auth, seleção de operadora, `Ac.callApi`, roteamento para PostgREST (equipe) ou para a edge function (paciente).
- **`data/mock.js`** (~31 KB): store em memória mais `__MOCK_HANDLERS__` ("v2, diário clínico multi-doença"), com contrato idêntico ao do backend. Traz **templates fictícios de doença**, como "Candidíase de repetição" com sintomas, gatilhos e eventos padrão. Pelo cabeçalho são **dados de exemplo/defaults clínicos, não dados reais de pacientes**; o corpo não foi conferido por inteiro.
- **`manifest.json`**: PWA "Acompanhamentos", tema terracota `#9B514C`, retrato, standalone.

### Edge Function `supabase/functions/acomp-paciente/index.ts` (~19 KB)
- É a única superfície pública. Recebe `POST {acao, t, dados}`, valida o token em `acomp_programas` com `status='ativo'`, restringe a ação a esse `programa_id` e devolve uma resposta recortada: `getPaciente` sai sem WhatsApp, token, anamnese clínica, consultas e anotações.
- Usa a service role apenas no servidor (env injetada pelo Supabase). O CORS vem do secret `ACOMP_ALLOWED_ORIGINS`.
- Devolve sempre o mesmo erro genérico ("link inválido"), sem oráculo. Tem rate-limit em memória por IP. Deploy com `--no-verify-jwt`.
- Foi moldada em funções irmãs do srby (`quark-push`, `gestao-ingest`).

### Banco: `supabase/schema.sql` (~26 KB) e migrações
- **11 tabelas `acomp_*`**, todas com RLS e uma política `for all to authenticated`. **Nenhum grant para anon.** `cliente_id` usa default `meu_cliente_id()` com FK para `clientes` (o tenant do srby). PK composta `(cliente_id, id)` com FKs compostas. Os ids são texto e preservam IDs legados (PRG-, CHK-, DOE-, PIM-…). Trigger de touch em `atualizado_em`.
- Tabelas identificadas:
  - `acomp_doencas`: tipo de acompanhamento, hoje só rótulo.
  - `acomp_anamneses`: modelos de anamnese.
  - `acomp_formularios_paciente`: modelos do app da paciente.
  - `acomp_modelos_plano`: modelos de plano, com `dados` em jsonb.
  - `acomp_programas`: um por paciente/programa, com token, status ativo/finalizado, snapshot jsonb, `anamnese_id`, `formulario_paciente_id`, `tipos_adicionais` e `campos_personalizados`.
  - *(inferido)* mais ~6 tabelas filhas por programa, vindas das "8 abas por programa" da planilha: check-ins, crises, eventos, consultas, anotações, adesão/pims. Os nomes exatos estão no corpo do schema, que não foi lido.
- **`migracao-modelos-independentes.sql`**: separa o tipo de acompanhamento da anamnese e do formulário. Cria `acomp_anamneses` e `acomp_formularios_paciente` e estende `acomp_programas`. É idempotente.
- **`exemplo-candidiase-e-tipo-id.sql`**: adiciona `tipo_id` aos modelos (FK composta para `acomp_doencas`, `on delete set null`) e cria 2 modelos de exemplo para candidíase.
- Também usa `operacao_config` (tabela de outro painel no mesmo srby).

### Integrações e migração legada
- **Google Apps Script + Google Sheets** (versão anterior):
  - `export-acompanhamento.gs` exporta 19 abas (`Cfg_Doencas`, `Cfg_Doenca_Sintomas/Gatilhos/Eventos/Predisponentes/Tratamentos`, `Cfg_ModelosPlano`, abas por programa…) para JSON no Drive. Tem um `SHEET_ID` da planilha embutido no arquivo (valor não copiado).
  - `gerar-import.py` converte esse JSON em `import.sql` idempotente: mantém tokens em claro para não quebrar links, deduplica check-ins do mesmo dia, cria doença "(removida)" para órfãos e normaliza datas para o fuso -03.
- **`DEPLOY.md`** (~7 KB): ordem do go-live, migração decidida em 2026-07-04 ("Decisões S–X"). Cita o UUID do cliente no srby e um e-mail de login único da clínica (não copiados). Alerta que o Apps Script antigo tinha um **token-mestre `SCRIPT_KEY` hardcoded no JS público**, com o qual qualquer pessoa leria ou apagaria prontuários; aposentar o Apps Script é passo obrigatório.
- **WhatsApp**: só como canal manual de envio do link `p?t=`. Não há API.
- Não aparece referência a **xgyv** (Pinhabel). O backend é só srby.

### Cópia/variação
- É a **versão estática anterior** do "acompanhamento-mychelle" (Next.js). Os dois têm o mesmo domínio funcional: programa por paciente, token de link, diário de check-in, crise e evento, templates de doença e anamnese. O Next.js provavelmente reaproveita o mesmo schema `acomp_*` do srby (a conferir no mapeamento dele).
- O padrão "equipe com login único e escolha de operadora de `operacao_config`" é o mesmo do Painel de Operação, que provavelmente está em outro projeto Vercel.
- `config-visual.html` parece sobrepor `config.html`, `config-anamnese.html` e `config-formulario.html` (editor novo com stepper ao lado dos editores antigos).

### Riscos
- **Dados clínicos sensíveis** (diário de sintomas ginecológicos, anamnese) num projeto Supabase **multi-cliente compartilhado**. O isolamento depende de RLS e de `meu_cliente_id()`.
- O **token do link é a única credencial da paciente**: não expira enquanto o programa estiver ativo, fica salvo em claro no banco e circula por WhatsApp. Quem tiver o link lê e escreve o diário.
- **Conta única da equipe**: não há trilha de auditoria por pessoa, porque a operadora é só um nome escolhido numa lista. Qualquer usuário authenticated do srby passa pela política `for all to authenticated`, e a separação depende só de `cliente_id`.
- Rate-limit em memória por IP numa edge function não é durável.
- Legado: o Apps Script com `SCRIPT_KEY` público pode continuar ativo se o passo 8 do deploy não tiver sido feito. **Verificar.** A planilha antiga ainda guarda prontuários.
- Pacientes ativas dependem do domínio `*.vercel.app` atual. A reconstrução precisa de um redirect ou proxy de `p?t=<token>` para não quebrar os links, ou de reemissão dos links.
- supabase-js é carregado de CDN sem SRI e sem versão fixa (`@2`).
- **Pendência de mapeamento:** ler o corpo completo de schema, programa, form-novo-programa e p.html para fechar a lista de campos, os cálculos de adesão e os nomes das tabelas filhas. Isso exige outra forma de leitura, porque esta ferramenta trunca.
## acompanhamento-mychelle

- **Nome Vercel:** acompanhamento-mychelle (prj_ZU2zwWZzo5IvDywd08vvT9xhx274); package `mychelle-acompanhamento` v2.0.0
- **Cliente:** Dra. Mychelle Amaral (ginecologia e saúde íntima feminina). Agência: MedSales.
- **Domínios:** acompanhamento-mychelle.vercel.app, acompanhamentos.mychelleamaral.com.br, acompanhamentosdramychelle.medsalesbr.com
- **Último deploy prod (READY):** dpl_ZkHRGt74c6bVVj2My7ap4Tr2viQr (~2026-11-06)
- **Tipo:** Next.js 16 (App Router em `src/src/app`), React 19, Tailwind 4, recharts, framer-motion, lucide, pdf-lib, zod.
  - PWA: manifest e `public/sw.js` para Web Push.
  - Testes: vitest, pglite (SQL) e deno (Edge Functions).
  - `vercel.json`: X-Frame-Options DENY, nosniff e `noindex` em /paciente/* e /painel/*.
- **Backend:** Supabase **srby**, o projeto compartilhado entre clientes, com isolamento por `cliente_id` + RLS.
  - Não há rotas `app/api`. O front fala direto com o Supabase (chave publicável) e com as Edge Functions.
- **Propósito:** app de acompanhamento clínico da paciente entre consultas. Tem duas áreas:
  - **Painel da equipe** (`/painel`).
  - **App da paciente** (`/paciente`), um PWA instalável.
- **Origem:** clone da base "nutri", feita para nutricionista.
  - O guia de clonagem cita a pasta e o projeto `acompanhamento-larissa`.
  - Tabelas, RPCs e funções têm prefixo `nutri_`.
  - É o mesmo produto do HTML `painel-acompanhamento`, reescrito em Next.

### Autenticação, perfis e RBAC
- **Middleware** (`src/proxy.ts`, Next 16): renova a sessão com `@supabase/ssr` e valida o token com `getUser()`.
  - Chama a RPC `nutri_meu_papel(p_clinica)`, que devolve `equipe`, `paciente` ou null.
  - Quem é equipe de outra clínica recebe null.
- **Rotas públicas:** `/`, `/entrar` e `/paciente/entrar`.
  - Sem login, `/painel/*` e `/paciente/*` redirecionam para `/entrar`, que é a mesma tela para equipe e paciente.
- **Papéis:** só `equipe` e `paciente`. Não há papéis finos dentro da equipe (por exemplo, médica ou secretária).
  - Cada membro da equipe entra com o próprio e-mail.
  - O nome de quem está logado vem da Edge Function `nutri-usuarios-mychelle` (ação "eu") e assina as anotações.
- **Login:** por código OTP enviado por e-mail (6 a 10 dígitos) ou por senha.
  - A verificação do código testa os tipos `email`, `signup` e `magiclink` do `verifyOtp`.
  - O e-mail sai da Edge Function `nutri-enviar-codigo-mychelle`, pela conta Resend da clínica, com remetente no domínio da clínica e a cor da marca. O código vale 1 hora.
- **Convite da paciente:** link `/paciente/entrar?c=<token>`, gerado na ficha.
  - A tela mostra o e-mail mascarado. A RPC `nutri_usar_convite` decide no banco se o convite vale.
  - Depois a paciente cria a senha em `/paciente/definir-senha`.
- **Sessão da paciente:** expira 15 dias após a última entrada com senha ou código (antes eram 10).
  - A trava fica no banco: `nutri_meu_paciente_id`, `nutri_minha_clinica` e `nutri_sessao_recente` leem o `amr` do JWT.
  - O proxy só mostra o aviso e faz o signOut.
  - A regra não vale para a equipe.
- **Edge Functions:**
  - `_compartilhado/auth.ts` valida o JWT e classifica quem chama: equipe (tabela `perfis`) ou paciente (`nutri_pacientes`).
  - Chamadas do pg_cron e de uma função para outra usam o cabeçalho `x-gatilho` com o segredo `NUTRI_GATILHO`, comparado em tempo constante.
  - O segredo `CODIGO_SAL` também existe. O uso dele não foi confirmado na leitura.

### Telas: Painel da equipe (`/painel`)
- **/painel (Início):**
  - Data por extenso no topo.
  - Quadro "Exames para analisar", com status lendo, lido ou falha.
  - Quadro "Sem check-in": pacientes que não marcam o plano há X dias. O limite é menor quando há item diário e de 14 dias quando o plano é só semanal.
  - Agenda em visão Dia ou Semana.
    - Lê `public.consultas`, a tabela do **Painel Operacional**, compartilhada entre clínicas e sempre filtrada pela clínica.
    - Mostra horário, término, status e tipo.
    - O clique abre a ficha da paciente ou o cadastro com o nome já preenchido.
    - Sobre a agenda aparece o **molde**: uma "marca d'água" por dia da semana e faixa de horário que sugere o tipo de atendimento.
  - Lista de prazos vencidos e próximos retornos.
- **/painel/pacientes:**
  - Lista com busca por nome.
  - Filtros por modalidade (consulta ou acompanhamento), por tipo de acompanhamento (etiquetas) e por situação (todas, em acompanhamento ou finalizada).
  - Mostra o aviso de exclusão quando volta da ficha: `?excluida=1`, ou `=parcial` quando sobraram arquivos.
- **/painel/pacientes/nova:**
  - Sem `?paciente`: "Cadastrar paciente". Grava os dados básicos e vai para a ficha.
  - Com `?paciente=<id>`: "Novo atendimento" para quem já é paciente. É um passo a passo em etapas, e repetir uma etapa não duplica dados.
    - Escolhe o tipo de atendimento e a duração: 3, 6, 9 ou 12 meses, ou manual. Na consulta, o início é igual ao fim.
    - Escolhe a anamnese da doutora e o formulário da paciente, sempre em versões publicadas.
    - Define as queixas e o plano, com rotinas tiradas de protocolos (modelos).
    - Opcionalmente agenda e gera o convite.
    - O banco recusa um período que se sobrepõe a outro atendimento da mesma paciente (erro 23P01).
- **/painel/pacientes/[id] (Ficha):**
  - Abas, escolhidas por `?aba=`: Plano, Consultas, Evolução, Fotos, Respostas, Anamnese e Exames.
  - **Cartão de convite:**
    - Gera ou regenera o token do convite.
    - Envia por link de WhatsApp (`wa.me`) com o texto configurável.
    - Quando a paciente já tem conta ativa, o cartão vira "Acesso ao app".
  - **Resumo do programa:** calendário de adesão, queixas, anotações internas da equipe, respostas recentes e linha do tempo.
    - As queixas mostram a inicial e a ativa, com evolução por intensidade ou por número.
  - **Plano:**
    - Itens nas categorias dieta, suplemento, medicação, treino, hidratação, sono e hábito.
    - Cada item tem frequência (diária, semanal, mensal, única ou "quando acontecer"), horário e duração.
    - O plano também inclui as abas do formulário da paciente.
    - Tirar um item do plano só o desativa. As marcações antigas continuam ligadas a ele.
  - **Agendar próximo horário:**
    - Grava em `public.consultas` com código `CONS####`, status "Agendado" e o `paciente_codigo` `P####`.
    - O `P####` vem de `cadastro_pacientes`, o cadastro do Operacional, que este app só lê.
    - Sem cadastro no Operacional, não agenda.
  - Outras ações:
    - Trocar o formulário ou o tipo de acompanhamento.
    - Transformar uma consulta em acompanhamento.
    - Editar o período ou finalizar o acompanhamento.
    - Excluir a paciente, junto com os arquivos.
    - Botão de WhatsApp.
    - Enviar exame pela equipe.
    - Ver o histórico de respostas por aba.
- **/painel/pacientes/[id]/consulta/nova:** registro de consulta em página inteira, aberto em outra aba a partir da ficha.
  - Usa a anamnese do tipo de consulta escolhido.
  - Registra queixas (avaliação), condutas e rotinas sugeridas para o plano, próximos passos com prazo e notas internas.
  - Tem um editor de **receita** com busca de medicamentos e posologia.
  - Gera o **PDF da consulta** e o **PDF da receita** no receituário da clínica, com pdf-lib.
  - Anexos vão para o bucket `nutri-arquivos`, até 20 MB por arquivo.
  - Guarda rascunho local, avisa ao sair com dados não salvos e permite "Salvar como modelo".
  - Ao salvar, avisa a ficha aberta na outra aba pelo BroadcastChannel `canal-consultas`.
- **/painel/exames/[id]:**
  - Mostra o arquivo e os marcadores extraídos pela IA, em tabela e em gráfico por marcador.
  - Permite corrigir valores à mão e pedir "Ler de novo".
  - A equipe marca o exame como "analisado". Só então os marcadores aparecem para a paciente.
- **/painel/configuracoes** (ícone de engrenagem; seção escolhida por `?secao=`):
  - **Tipos de consulta:** anamneses da doutora.
    - Editor de seções e perguntas. Tipos de pergunta: texto, opções, escala, lista, imagem e arquivos.
    - Cada anamnese tem rascunho e versão publicada, e há prévia.
  - **Formulários da paciente:** formulários em abas (eventos e rotinas) que a paciente preenche no app. Têm editor e prévia em tela de celular.
  - **Protocolos:** modelos de plano, só visíveis para a equipe.
    - Cada protocolo tem nome e itens.
    - Cada item tem título, vezes por semana (de 1 a 7) e horário.
  - **Tipos de atendimento:** nome, duração ("um dia" ou "com período"), arquivar e ordenar.
    - O banco não deixa arquivar, nem mudar a duração, do último tipo ativo de cada duração.
    - O banco também não deixa mudar a duração de um tipo já usado em atendimentos.
  - **Tipos de acompanhamento:** etiquetas para classificar e filtrar pacientes.
  - **Agenda:** molde da agenda.
    - Tipos com nome e cor.
    - Faixas com dia da semana, hora de início e hora de fim.
  - **Usuários:** lista, convida e remove membros da equipe, pela Edge Function que usa a chave administrativa.
  - **Mensagens para pacientes** (dentro de Usuários): textos editáveis com variáveis `{...}`, horário e opção de desligar.
    - Push: hora do item, fim do dia, semana, mês, única, passo amanhã, passo atrasado, medidas e prescrição.
    - App: dia completo, sequência e peso.
    - WhatsApp: convite e sem check-in.
    - E-mail: código de acesso.
  - **Receituário (Geral):**
    - Campos: nome, registro, especialidade, telefone, e-mail, Instagram e endereço.
    - Papel timbrado próprio em PDF, PNG ou JPG (até 10 MB), com margens de topo e base.
  - **Queixas padrão.**
- **/painel/modelos:** só redireciona para Configurações > Protocolos. É um link antigo.
- **/painel/quem-sou:** só redireciona para `/painel`. A antiga tela "Quem está usando o painel?" foi substituída pelo login individual.

### Telas: App da paciente (`/paciente`, PWA)
- **/paciente (Meu plano):** boas-vindas e três blocos.
  - **Rotinas:** itens do plano para marcar hoje, anel da semana e prazos dos próximos passos.
  - **Eventos:** abas de perguntas do formulário, abertas por `?parte=` e `?aba=`.
  - **Anexos:** fotos de antes e depois (frente, lado e costas), exames, peso e medidas.
  - Também tem comemorações (dia completo, sequência), menu e ativação de lembretes por Web Push, com instruções para instalar o app no iPhone.
  - Abas que não estão no plano não aparecem.
  - A paciente nunca lê a anamnese da doutora nem as notas internas da equipe.
- **/paciente/consulta:**
  - Próximas consultas e horários, lidos da agenda do Operacional.
  - Consultas feitas nos últimos 90 dias, com resumo, link do PDF da prescrição e próximos passos.
  - Exames já analisados pela doutora, só para leitura.
  - Botão "Marcar próxima consulta", que abre o WhatsApp da clínica com mensagem pronta.
- **/paciente/evolucao:**
  - Gráficos de peso, cintura, quadril, massa magra e gordura %.
  - Cada medida tem origem: paciente, equipe ou bioimpedância.
  - A paciente registra as próprias medidas e vê os marcadores dos exames analisados.
- **/paciente/exames:**
  - Envio de exame em PDF, JPG ou PNG, do tipo laboratorial ou bioimpedância.
  - Lista dos exames enviados.
  - O envio dispara a leitura por IA.
- **/paciente/anamnese:** usa o mesmo arquivo de página que evolução e exames. Provavelmente é uma rota antiga (há um `rotas-antigas.test`), mas isso não foi confirmado.
- **/paciente/entrar:** entrada pelo convite (`?c=`), com código ou senha.
- **/paciente/definir-senha:** a paciente cria a senha depois de usar o convite.
- **/entrar:** entrada única para equipe e paciente, por código enviado por e-mail ou por senha.

### Integrações
- **Supabase srby:**
  - Auth.
  - Postgres com RLS.
  - Storage no bucket `nutri-arquivos`, com caminhos `{clinica}/{paciente}/exames/...` e `{clinica}/{paciente}/fotos/...`. Os arquivos abrem por URL assinada.
  - RPCs.
  - pg_cron.
- **Edge Functions:** os nomes levam o sufixo do cliente. O deploy só traz a pasta `_compartilhado`.
  - `nutri-enviar-codigo-mychelle`: envia o código de acesso pelo Resend.
  - `nutri-usuarios-mychelle`: gerencia a equipe e responde quem está logado ("eu").
  - `nutri-ler-exame-mychelle`: lê o exame com IA.
  - `nutri-lembretes-mychelle`: envia os lembretes por Web Push. Roda pelo pg_cron.
  - `nutri-resumos`, com sufixo do cliente: roda pelo pg_cron.
- **Anthropic Claude** (`_compartilhado/claude.ts`):
  - Lê o PDF ou a imagem do exame e devolve os marcadores em saída estruturada (zod).
  - Modelo configurado: `claude-opus-5-5`, com fallback beta.
  - Não aceita HEIC.
  - Não grava em log o conteúdo do arquivo, a resposta nem a chave.
- **Resend:** e-mail do código de acesso. Cada clínica tem a própria conta (segredo `RESEND_API_KEY_<SLUG>`).
- **Web Push (VAPID):**
  - A chave pública fica no front (`NEXT_PUBLIC_VAPID_PUBLICA`).
  - A chave privada fica só na função (`NUTRI_VAPID_PRIVADA_<SLUG>`).
  - As inscrições ficam em `nutri_push`.
- **WhatsApp:** só links `wa.me` (convite, sem check-in e marcar consulta). Não há API da Meta.
- **Anvisa CMED:** `public/medicamentos.json`, uma lista estática com produto, apresentação, substância, laboratório, tipo e tarja.
  - Alimenta o autocompletar da receita.
  - A atualização é manual.
- **Painel Operacional** (outro app MedSales):
  - Lê e grava `public.consultas`.
  - Lê `cadastro_pacientes` e o catálogo `tipos_consulta`.
- **Não usa:** Vercel Blob nem API da Meta. O front não faz chamadas externas além do Supabase.

### Tabelas, RPCs e buckets vistos no código (srby)
- **Tabelas `nutri_*`:**
  - Confirmadas na leitura: `nutri_pacientes`, `nutri_plano_itens`, `nutri_atend_anamnese`, `nutri_atend_formularios`, `nutri_consultas_internas`, `nutri_exames`, `nutri_fotos`, `nutri_tipos_atendimento`, `nutri_tipos_acompanhamento`, `nutri_molde_tipos`, `nutri_molde_faixas`, `nutri_mensagens`, `nutri_receituario` e `nutri_push`.
  - `nutri_exames` tem status lendo, lido, falha e analisado.
  - Existem pelo código, mas sem nome de tabela confirmado:
    - acompanhamentos e atendimentos (`acompanhamento_id`, modalidade, início, fim, status);
    - registros e marcações do plano;
    - marcadores de exame e medidas;
    - queixas e anotações;
    - modelos de protocolo, anamnese e formulário, com versões;
    - convites.
- **Tabelas compartilhadas:** `public.clientes` (id da clínica), `public.perfis` (equipe), `public.consultas`, `cadastro_pacientes` e `tipos_consulta`.
- **RPCs:** `nutri_meu_papel`, `nutri_usar_convite`, `nutri_meu_paciente_id`, `nutri_minha_clinica` e `nutri_sessao_recente`.
- **Migrations:** não vêm no deploy. O código cita arquivos SQL numerados: 04-convites, 09, 12, 13, 15, 16, 21-mensagens, 23, 24-sessao-15-dias, 29 e 31.

### White-label e clonagem
- Existe um guia de clonagem: `CLONAR-PARA-OUTRO-CLIENTE.md`.
- **Modelo:** cada cliente tem a própria pasta, o próprio projeto Vercel e as próprias Edge Functions. O banco é um só (srby), separado por `cliente_id` + RLS.
- **Parametrização por cliente** (tudo no código):
  - `src/lib/clinica.ts`: `CLINICA_ID` (uuid do cliente), WhatsApp da clínica e a mensagem de "marcar consulta".
  - `supabase/functions/_compartilhado/clinicas.ts`: id, slug dos segredos, nome, remetente, cor, subtítulo e origens de CORS.
  - `email-clinica.ts`: modelo do e-mail com o código de acesso.
  - Valores padrão do receituário.
  - Textos fixos com o nome da médica, como o aviso de privacidade das fotos.
  - Cores e CSS, com a cor da marca `#9b514c`.
- **Segredos:**
  - Com sufixo por cliente: `*_MYCHELLE`.
  - Comuns a todos os clientes: `NUTRI_GATILHO` e `CODIGO_SAL`.
- O agendador pg_cron é configurado por cliente.
- O deploy é feito por um `deploy.sh` local.
- `.env.example` declara só `NEXT_PUBLIC_SUPABASE_URL`, `NEXT_PUBLIC_SUPABASE_PUBLISHABLE_KEY` e `NEXT_PUBLIC_VAPID_PUBLICA`.

### Riscos e observações para a reconstrução
- **Multi-tenant por cópia:** cada cliente é uma cópia do código com o id fixo no código.
  - Uma correção precisa ser levada à mão para cada cópia (Larissa, Mychelle e outras).
  - O vocabulário "nutri" vaza para a ginecologia, por exemplo nas categorias dieta e treino.
- **Banco compartilhado entre clientes:** toda a segurança depende da RLS.
  - Na migração, filtrar por `cliente_id`.
  - Conferir as policies, as RPCs de sessão e a leitura do `amr`.
- **Acoplamento com o Painel Operacional:** este app grava direto em `public.consultas`.
  - Os códigos `CONS` são gerados no front, com nova tentativa quando há colisão (erro 23505).
- **Dados sensíveis de saúde:**
  - Exames, fotos íntimas e corporais, anamneses e receitas ficam no Storage do srby.
  - Os exames são enviados a um LLM externo (Anthropic). Isso exige base legal, DPA e consentimento pela LGPD.
  - Não foi encontrada trilha de auditoria de acesso.
- **Chave publicável do Supabase está no `.env.example` versionado.** Ela é pública por definição, mas expõe a identidade do projeto srby.
- **Sem papéis finos na equipe:** qualquer membro vê todos os dados da clínica e pode convidar ou remover usuários.
- **Receita:** é um PDF simples, sem assinatura digital ICP-Brasil. A lista CMED é estática e fica desatualizada.
- **Lembretes:** o push depende do PWA instalado, o que pesa no iOS.
- **Proposta de módulos para o SaaS:**
  - Acompanhamento: plano, adesão, check-in e lembretes.
  - Prontuário e consulta: anamnese versionada, queixas e PDF da consulta.
  - Receituário.
  - Exames com IA.
  - Evolução e fotos.
  - Formulários dinâmicos.
  - Agenda: molde e integração com a Operação.
  - Mensagens configuráveis.

### Limitações da leitura
- A ferramenta que lê arquivos do deploy devolve só os primeiros ~1,5 KB de cada arquivo, por um corte no servidor.
- O mapeamento veio da árvore completa de 448 arquivos e do cabeçalho e dos comentários de cerca de 45 arquivos: rotas, proxy, `lib/dados` e Edge Functions compartilhadas.
- Alguns nomes de tabela foram deduzidos pelos módulos e não confirmados por `.from()`. A lista está na seção de tabelas.
- As Edge Functions específicas do cliente (fora de `_compartilhado`) e as migrations SQL não fazem parte do deploy.

### Cobertura por tela/rota

**Lidas inteiras:**
- `/painel/modelos`: redirect.
- `/painel/quem-sou`: redirect.
- Configuração lida inteira: `vercel.json`, `package.json`, `.env.example` (só nomes), `lib/clinica.ts`, `_compartilhado/gatilho.ts`.

**Parciais:** só o cabeçalho, imports e comentários (~1,5 KB):
- Rotas: `/`, `/entrar`, `/paciente`, `/paciente/entrar`, `/paciente/definir-senha`, `/paciente/consulta`, `/paciente/evolucao`, `/paciente/exames`, `/paciente/anamnese`.
- Rotas: `/painel`, `/painel/pacientes`, `/painel/pacientes/nova`, `/painel/pacientes/[id]`, `/painel/pacientes/[id]/consulta/nova`, `/painel/exames/[id]`, `/painel/configuracoes`.
- Código: `proxy.ts`, `lib/dados/*`, Edge Functions `_compartilhado/*`, `CLONAR-PARA-OUTRO-CLIENTE.md`.

**Confirmação pelo bundle público** (GET anônimo em acompanhamentos.mychelleamaral.com.br, sem cookies):
- `/painel` e `/paciente` redirecionam para `/entrar`, então os chunks específicos das telas do painel não ficam acessíveis.
- Os 12 chunks compartilhados de `/entrar` e `/paciente/entrar` confirmaram:
  - **Fluxo de entrada:** textos "Entrar com e-mail e senha", "Esqueci a senha / primeiro acesso", "Código recebido por e-mail", "Crie sua senha". Regras: senha com mínimo de 8 caracteres; convite expirado, já usado ou inválido; "Por segurança, entre de novo com sua senha" (expiração da sessão).
  - **Recursos que a equipe liga por paciente:** medidas e gráfico, fotos de evolução, envio de exames lidos pelo Claude.
  - **Validações dos editores de anamnese, formulário e protocolo:** "Crie pelo menos uma aba", "Dê um nome ao protocolo/plano", escalas de 0 a 10 e de 1 a 5, de 1 a 7 vezes por semana, "Boas-vindas: máx. 2000 caracteres", até 10 arquivos por envio.
  - **Formatos de arquivo:** JPG/PNG/WEBP/HEIC ou PDF (o HEIC é aceito no upload, mas a leitura por IA não o aceita).
  - **Mensagens do atendimento:** "Este período encosta em outro atendimento", "Até o fim do programa", "Com período".
- `medicamentos.json` e qualquer outro dado não foram baixados.
# 05 — Apps Next.js da Dra. Mychelle Amaral (Vercel)

Mapeamento feito só lendo os deploys de produção pela API da Vercel (`list_deployment_files` + `get_deployment_file_contents`). Nada foi alterado na Vercel e o Supabase não foi acessado.

**Limite da leitura:** a API devolve no máximo uns 2,2 KB de texto por arquivo, porque corta o base64 em cerca de 3 KB. Arquivos pequenos (rotas curtas, package.json, vercel.json, project-ref) foram lidos inteiros. Dos maiores (componentes de tela, schemas, tipos) li só o cabeçalho, as interfaces e as primeiras funções. O que não foi confirmado está marcado com "(provável)".

Os quatro deploys foram feitos pela CLI e têm árvore de arquivos (`src/**`). Nenhum é deploy via Git sem árvore.

**Padrão comum aos 4 apps** (mesmo "kit" da agência):
- Next.js com Supabase Auth (`@supabase/ssr`) e chave anon/publishable mais RLS. Um `proxy.ts` ou `middleware.ts` só decide se a pessoa está logada.
- Multi-cliente no banco **srby** (compartilhado). Toda tabela tem `cliente_id uuid not null default public.meu_cliente_id() references public.clientes(id)`. O app nunca envia `cliente_id`; o default do banco preenche.
- Arquivos idênticos entre projetos (mesmo uid): `login/page.tsx` (comercial, minha-semana, planejamento), `supabase-browser.ts`, `supabase-server.ts` e `header.tsx` (comercial = planejamento), `tailwind.config.ts`, `tsconfig.json`, `next.config.mjs`.
- Comentários no código citam um irmão, o "painel-metas", que não está neste lote.
- Testes com vitest só para funções puras (semanas, tipos, ordenar, derivados).

Env vars vistas (só os nomes): `NEXT_PUBLIC_SUPABASE_URL` e `NEXT_PUBLIC_SUPABASE_PUBLISHABLE_KEY` (ou ANON) em todos.

---

## mychelle-comercial

- **Nome do app:** painel-comercial-mychelle ("Acompanhamento do Comercial")
- **Cliente:** Dra. Mychelle Amaral (clínica). Agência: MedSales.
- **Domínios:** acompanhamentocomercial.mychelleamaral.com.br (público), mychelle-comercial.vercel.app (SSO Vercel)
- **Último deploy prod:** dpl_4woLvsMX6WjL6HZCVfLWvBfSz7A9 (~2026-09-22), 109 arquivos
- **Tipo:** Next.js 16 (App Router, `proxy.ts`), React 19, Tailwind, PWA com service worker, web-push e manifest
- **Backend/integrações:**
  - Supabase **srby** (`supabase/.temp/project-ref`), Auth e RLS por `cliente_id`.
  - **Kommo** (CRM): webhook de entrada em `/api/kommo`. O subdomínio Kommo vem de env, com default igual ao subdomínio da clínica.
  - **Web Push** (lib `web-push`, chaves VAPID via env; provável).
  - Não há ZapSign, Meta, Resend, Google nem Blob.
- **Propósito:** painel interno onde a gestão do comercial avalia conversas de WhatsApp/Kommo das vendedoras ("devolutivas"), registra gargalos e planos de ação e mantém a biblioteca de scripts de mensagem.
- **Área de negócio:** Comercial/CRM (qualidade de atendimento e coaching de vendedoras).

### Telas / rotas
- `/login`: e-mail e senha no Supabase. A tela tenta uma lista fixa de contas (`EMAILS_LOGIN`), e "a senha identifica a conta".
- `/` (`page.tsx` + `painel-view.tsx`): painel com 3 abas.
  - **Devolutivas** (aba padrão)
  - **Gargalos** (planos de ação por vendedora)
  - **Scripts**
  - Autosave com debounce: cada alteração faz PUT do documento inteiro. Indicador ok / salvando / erro. Flag `podeExcluir`.
- **Aba Devolutivas** (`devolutivas-tab.tsx`, `nova-devolutiva-form.tsx`):
  - Uma devolutiva tem data da avaliação e uma lista de conversas.
  - **Campos da conversa:** link da conversa, responsável (vendedora, vem do Kommo), categorias (classificação do gargalo, ex. Script ou Tom de voz, várias por conversa), pontuações (Pont 01..05 do Kommo, só as preenchidas aparecem), observações.
  - **Duas revisões independentes:**
    - visto pela vendedora: `visto`, `vistoEm`, `vistoPor`
    - revisado pelo admin: `revisadoAdmin`, `revisadoAdminEm`, `revisadoAdminPor`
  - Data e hora das revisões aparecem só para a gestão.
  - **Ações:** adicionar ou remover devolutiva e conversa, adicionar categoria (`nova-categoria-form.tsx`), marcar como revisado, abrir o link externo.
  - Deep-link `?d=` abre direto a devolutiva vinda da notificação.
  - Filtro por responsável. Modo `readOnly` para quem só visualiza.
- **Aba Gargalos** (`gargalos-tab.tsx`, `novo-gargalo-form.tsx`, `implementacoes.tsx`):
  - Sub-abas por vendedora (cadastro de vendedoras dentro do painel).
  - Cada gargalo é um plano de ação recolhível com título, descrição, implementação e resultados.
  - **Implementações:** itens de ação com check semanal. Cada clique marca ou desmarca a semana selecionada, e as semanas do plano são contadas a partir de `criadoEm` até hoje (`lib/semanas.ts`, `semanasDoPlano` e `segundaDaSemana`).
  - **Cálculo:** % feito = células marcadas ÷ (itens × semanas).
  - Resultados por item: adicionar, editar, remover.
- **Aba Scripts** (`scripts-tab.tsx`):
  - Categorias de script com nome, objetivo e mensagens.
  - Busca por texto em nome, objetivo e mensagem. Total de mensagens. Botão copiar mensagem. CRUD de categorias e mensagens.
- `/devolutivas` (`devolutivas/page.tsx`, `devolutivas-view.tsx`): visão restrita para visualizadores (admin e vendedoras). Só as devolutivas, cada uma marcando a própria revisão. É a única rota que a vendedora acessa.
- `/reuniao` ("Modo Reunião", `reuniao/page.tsx`, `filtro-devolutivas.tsx`, `relatorio-devolutivas.tsx`):
  - Relatório para a reunião semanal.
  - Filtro `?desde=`: "tudo", uma data, ou o default (segunda-feira da semana vigente).
  - Devolutivas ordenadas da mais recente para a mais antiga.
  - Planos (gargalos) agrupados por vendedora, mais um grupo "Sem vendedora".
  - Só a gestão acessa. Impressão provável.

### APIs
- `GET /api/comercial`: get-or-create do painel do cliente. Retorna `{id, painel}`.
- `PUT /api/comercial`: recebe `{id, painel}` e grava o documento JSON inteiro.
- `POST /api/comercial/notificar`: chamada depois de salvar. Dispara push das devolutivas novas (admins sempre; vendedora só quando o "Responsável" bate com o nome dela).
- `GET|POST /api/kommo?token=`: webhook do Kommo, público no proxy e protegido por token na URL (`KOMMO_WEBHOOK_TOKEN`).
  - GET responde 200 sempre (health check que o Kommo faz ao salvar). `&ver=1` lê o debug, com token.
  - POST grava o pacote em `kommo_debug` (comentário: "fase de descoberta") e/ou chama `processarWebhookKommo`.
  - `processarWebhookKommo` cria a devolutiva a partir do lead (responsável, pontuações Pont 01..05, link) e notifica.
  - A escrita usa uma **conta de serviço** Supabase ("kommo-bot"): login por senha (`KOMMO_BOT_EMAIL`, `KOMMO_BOT_PASSWORD`), obtém token e grava respeitando a RLS, sem service_role.
  - RPCs via chave anon.
- `POST /api/push/assinar`: grava a assinatura de push do aparelho.
- `POST /api/push/testar`: envia um push de teste.

### Perfis (hardcoded em `lib/consultora.ts`, por e-mail)
- **EDITOR:** 1 e-mail da gestão comercial. Vê tudo: Modo Reunião, adicionar, todas as abas.
- **ADMIN:** e-mail da médica. Recebe todas as notificações e só vê `/devolutivas`.
- **VENDEDORA:** lista `{chave, emails}`. Recebe só as devolutivas em que é responsável e só vê `/devolutivas`.
- **VISUALIZADOR** = admin + vendedoras. O proxy bloqueia visualizador fora de `/devolutivas`.
- Os nomes da equipe aparecem no código; não foram copiados aqui.

### Tabelas (srby)
- `comercial_painel`:
  - Colunas: id, cliente_id, `dados jsonb` (documento inteiro do painel), atualizado_em.
  - Trigger `comercial_touch`.
  - É uma linha por cliente.
- `push_assinaturas`: user_id, cliente_id, endpoint, p256dh, auth (`schema-push.sql`).
- Função `assinaturas_do_cliente()`: SECURITY DEFINER, junta com `auth.users` para obter o e-mail e fica escopada a `meu_cliente_id()`.
- Tabela de devolutivas já notificadas, para não repetir (`schema-notificacoes.sql`).
- `kommo_debug`, usada pelo webhook (provável).

### Cópia / variação
- Mesmo esqueleto do painel-planejamento: documento jsonb único, autosave PUT, `tipos.ts` com `normalizarX()` defensivo, "Modo Reunião" com `?desde=`.
- Proxy copiado do "painel-metas".

### Riscos
- Papéis hardcoded por e-mail no código. Login por "lista de contas + senha".
- Painel inteiro num jsonb com PUT do documento completo. Última escrita vence, então edição simultânea perde dados.
- Webhook Kommo autenticado só por token em query string. Endpoint de debug guarda o payload bruto do Kommo, que pode ter dados de lead ou paciente.
- Conta de serviço com senha em env.
- Pasta `supabase/.temp/` publicada no deploy, com `pooler-url` e `linked-project.json`. Não abri o conteúdo; pode expor o host do pooler.
- `.claude/launch.json` também publicado.

---

## sistema-assinaturas

- **Nome do app:** mychelle-assinaturas ("Sistema interno de envio e assinatura digital de termos da Clínica")
- **Cliente:** Dra. Mychelle Amaral. Agência: MedSales.
- **Domínios:** termos.mychelleamaral.com.br e contratos.mychelleamaral.com.br (públicos), sistema-assinaturas.vercel.app (SSO)
- **Último deploy prod:** dpl_76emmZ1ZrjR55MFEbQvi8gHhitrg (~2026-09-18), 145 arquivos
- **Tipo:** Next.js 14 (App Router, `middleware.ts`), React 18, Radix UI, react-hook-form e zod, `pdfkit` (gera PDF), `docx` (legado), Vercel Cron
- **Backend/integrações:**
  - **Supabase srby**, tabelas com prefixo `assinaturas_` e schema "MULTI-CLIENTE" em `supabase-novo/schema.sql`. O `supabase/schema.sql` antigo é do projeto Supabase original "mychelle-termos", com migrations 002–015.
  - **ZapSign:**
    - API `https://api.zapsign.com.br/api/v1`: `POST /docs/` cria o documento com signatários, `GET /docs/:token` consulta o status.
    - Modos de autenticação: assinaturaTela, tokenEmail, tokenSms e combinações (padrão "assinaturaTela-tokenSms" quando há celular).
    - Envio automático por e-mail e WhatsApp. Prazo de assinatura (`date_limit_to_sign`).
    - Token por env (provável `ZAPSIGN_API_TOKEN`).
  - **Webhook ZapSign:**
    - `/api/webhooks/zapsign` é só um repasse para a Edge Function `zapsign-webhook` do Supabase srby, injetando o header `x-webhook-secret` (`WEBHOOK_SECRET`).
    - A Edge Function trata `doc_signed`, `doc_refused` e `doc_deleted` e atualiza `assinaturas_termos_enviados` com service role, que fica só na função.
  - **Quark Clinic** (ERP clínico):
    - API `https://api.quark.tec.br/clinic/ext`, header `Auth-token` (`QUARK_AUTH_TOKEN`).
    - Sincroniza pacientes para a base local porque a Quark não tem busca por nome.
    - Campos: id, nome, CPF, e-mail, endereço, data de nascimento, sexo, telefones, datas.
  - **Vercel Cron:** `vercel.json` → `/api/quark/sync-cron` às `0 6 * * *`, com `Bearer CRON_SECRET`.
  - Env vars (só nomes): `SUPABASE_SERVICE_ROLE_KEY` (provável, usada por `supabase-admin.ts`), `QUARK_AUTH_TOKEN`, `CRON_SECRET`, `WEBHOOK_SECRET`, token da ZapSign.
- **Propósito:** a recepção gera termos e contratos personalizados por paciente a partir de templates estruturados, renderiza em PDF, envia para assinatura digital via ZapSign e acompanha o status.
- **Área de negócio:** Contratos/assinatura (jurídico-clínico). Tem também o cadastro de pacientes espelhado do ERP.

### Telas
- `/login`, no grupo `(auth)`. Uma conta única por clínica: "ninguém loga individualmente".
- `/` redireciona (provavelmente para `/dashboard`).
- `/dashboard`:
  - Métricas do mês corrente: enviados no mês, aguardando (status `enviado`), assinados no mês.
  - Lista de atividade recente: paciente, termo, status, enviado_em.
- `/novo-termo`: wizard em 3 componentes.
  - `form-paciente`:
    - Nome completo, CPF, RG, data de nascimento, endereço, e-mail e telefone, mais campos extras do template.
    - Autocomplete de pacientes da base local sincronizada.
    - Campo "enviado por", escolhido numa lista de nomes da equipe para auditoria.
  - `seletor-termo`: escolha múltipla de templates.
  - `revisao-envio`: revisão e envio.
- `/pacientes`:
  - Lista com busca (debounce de 300 ms) por nome e CPF.
  - Colunas: nome, CPF, e-mail, telefone, termos enviados com tipo e status.
  - Status possíveis: Enviado, Assinado, Expirado, Cancelado.
  - Ações por termo: ver, baixar, abrir link externo (provável).
- `/pacientes/[id]`: detalhe da paciente e histórico de termos (tipo, status, enviado_em, assinado_em, `zapsign_doc_id`, link de assinatura, `pdf_assinado_url`).
- `/configuracoes`, com abas:
  - **Clínica** (`aba-clinica`): dados usados nos placeholders (CRM, contato do DPO, razão social, CNPJ, endereço).
  - **Documentos** (`aba-documentos`): lista de templates.
  - **Integrações** (`aba-integracoes`): status de Supabase, ZapSign e Quark, último sync, contagem de pacientes sincronizados. Botão "Sincronizar" com N dias e confirmação, que mostra o resultado (encontrados, inseridos, atualizados, ignorados, erros, período).
- `/configuracoes/documentos/novo` e `/configuracoes/documentos/[id]`: editor visual de template.
  - `editor-clausulas`: cláusulas formadas por blocos (parágrafo, parágrafo em destaque itálico ou negrito, bullets, subcláusula numerada, identificação da paciente, …). Os blocos podem ser reordenados, adicionados e removidos.
  - Condição `mostrar_se`: o bloco só aparece no PDF se um placeholder estiver preenchido.
  - `editor-placeholders`: placeholders dinâmicos estruturados com defaults, que a recepção preenche.
- `/configuracoes/documentos/[id]/versoes`: histórico de versões do template com opção de restaurar.

### APIs
- `GET|PUT /api/clinica`: dados da clínica e status da Quark.
- `GET /api/dashboard`: métricas (counts) e recentes.
- `GET|POST /api/pacientes`: busca e criação.
- `GET /api/pacientes/[id]`: paciente com `termos_enviados`.
- `POST /api/termos/criar`:
  - Faz upsert da paciente por CPF (único dentro do cliente).
  - Para cada template: renderiza o PDF com pdfkit, faz `createDoc` no ZapSign (WhatsApp e e-mail) e grava em `assinaturas_termos_enviados` com `template_id` e `zapsign_doc_id`.
  - Retorna `{criados, erros}`. Envio parcial é aceito.
- `GET|POST /api/templates`, `GET|PUT|DELETE /api/templates/[id]` (provável), `GET /api/templates/[id]/download` (prévia ou download do PDF).
- `GET /api/templates/[id]/versoes`, `POST /api/templates/[id]/versoes/[versao]/restaurar`.
- `POST /api/admin/seed-templates`: semeia os templates padrão (`seeds.ts`, `seeds-comum.ts`, `termos-builder/*`).
- `GET|POST /api/usuarios` e `/api/usuarios/[id]`: lista de nomes da equipe para o campo "enviado por" (`assinaturas_usuarios`: nome, ativo). Não são logins.
- `POST /api/quark/sync`: sync manual com a sessão do admin e RLS.
- `GET /api/quark/sync-cron`:
  - Cron diário, sincroniza os últimos 30 dias da Quark para `assinaturas_pacientes`.
  - Usa o **cliente admin service_role** com `cliente_id` explícito. "Single-tenant por ora": só a Mychelle tem Quark.
- `POST /api/webhooks/zapsign`: repasse para a Edge Function.

### Regras e cálculos de negócio
- **Catálogo de 3 termos** (`lib/termos.ts`):
  - 01 "Programa de Acompanhamento – Saúde Íntima Feminina"
  - 02 "Termo de Consentimento – Estética Íntima" (com seção de ninfoplastia; inclui clareamento e protocolo de flacidez com laser e radiofrequência)
  - 03 "Saúde da Mulher"
- As migrations ajustam o texto contratual:
  - 008: valores por sessão
  - 011: remove "saldo pendente"
  - 012: unifica a cláusula de cancelamento após o início em todos os templates, com sessão de tecnologia R$ 2.500, consulta de acompanhamento R$ 1.200 e multa compensatória de 30% sobre o saldo
  - 013: sessões e consultas da saúde íntima
  - 014: riscos e cuidados da estética
  - 015: plano individual da estética
- O cancelamento após o início deduz serviços realizados e materiais usados.
- Snapshot ou versão do template antes de cada mudança.
- Status do termo: enviado, assinado, expirado, cancelado.

### Tabelas (srby, prefixo `assinaturas_`)
- `assinaturas_pacientes`
- `assinaturas_termos_enviados`: tipo, status, enviado_em, assinado_em, template_id, zapsign_doc_id, zapsign_signing_url, pdf_assinado_url
- `assinaturas_templates` e tabela de versões (provável `assinaturas_templates_versoes`)
- `assinaturas_usuarios`
- `assinaturas_clientes`: dados da clínica e config da Quark (`quark_ultimo_sync`, `quark_pacientes_sincronizados`)
- Todas com `cliente_id` default `meu_cliente_id()` e RLS. Nada liberado para anon.

### Cópia / variação
- É o app mais "produto" dos quatro e o único com integrações externas de peso (ZapSign e Quark).
- Usa Next 14 com `middleware.ts`. Os outros usam Next 16 com `proxy.ts`.

### Riscos
- Dados sensíveis de pacientes (CPF, RG, endereço, data de nascimento, termos de saúde íntima) em tabelas compartilhadas do srby, separadas só por RLS.
- `service_role` usado na Vercel pelo cron, contrariando o comentário do webhook de que a service key "nunca precisa existir no Vercel".
- Login único compartilhado pela clínica. A auditoria é só um nome escolhido na lista.
- Valores contratuais em R$ e percentuais embutidos em migrations SQL e templates.
- Dois schemas, antigo e novo, coexistem no repositório.
- Edge Function no Supabase é uma dependência fora da Vercel.

---

## minha-semana-mychelle

- **Nome do app:** "Minha Semana", organizador pessoal da Dra. Mychelle
- **Cliente:** Dra. Mychelle Amaral (uso pessoal da médica)
- **Domínios:** planejamentosemanal.mychelleamaral.com.br (público), minha-semana-mychelle.vercel.app (SSO)
- **Último deploy prod:** dpl_5rabhL6FYETUs5DNtCUWLvmd2Jij (~2026-08-03), 78 arquivos
- **Tipo:** Next.js 16 (`proxy.ts`), PWA (manifest, `sw.js`, ícones), sessão de 20 dias no cookie
- **Backend/integrações:** Supabase **srby**, Auth e RLS. Nenhuma integração externa.
- **Propósito:** to-do semanal com caixa de entrada (captura rápida), planejamento por dia da semana, etiquetas por área e histórico de produtividade.
- **Área de negócio:** POPs/rotinas e produtividade pessoal (Outro).

### Telas
- `/login`: idêntica à do comercial.
- `/` (`app-semana.tsx`):
  - Duas abas, **Caixa** (padrão no celular) e **Semana**.
  - "Hoje" calculado pelo relógio do aparelho.
  - **Caixa** (`caixa.tsx`):
    - Tarefas sem `data_agendada`.
    - Captura rápida que funciona offline: fila em localStorage (`ps-fila-offline`), id gerado no cliente e reenvio idempotente por upsert.
  - **Semana** (`semana.tsx`):
    - Colunas por dia.
    - Arrastar entre dias e reordenar, com ordem fracionária (`calcularOrdem`, média entre vizinhos).
    - Progresso da semana, contagem de imprevistos e adiantadas.
  - `tarefa-card`.
  - `tarefa-modal`: título, detalhe, etiqueta, urgente, data, concluída, "não prevista" (imprevisto), "adiantada" (feita antes, depois de concluir tudo do dia).
  - `etiquetas-modal`: CRUD de etiquetas com nome, cor (paleta da marca) e ordem.
  - Etiquetas padrão no primeiro acesso: Clínica, Conteúdo, Financeiro, Pessoal.
- `/historico` (`historico-view.tsx`):
  - Relatório por período com presets: semana passada (domingo a sábado), mês, mês passado e personalizado.
  - Agrupado por dia da semana.
  - Cores para não planejado, adiantada e sem etiqueta.
  - Contagens com plural.

### APIs
- `GET|POST /api/tarefas`: o POST exige título e aceita dataAgendada, etiquetaId, ordem, concluida, naoPrevista, adiantada e id do cliente.
- `PUT|PATCH|DELETE /api/tarefas/[id]` (provável).
- `GET|POST /api/etiquetas`, `PUT|DELETE /api/etiquetas/[id]`.

### Tabelas (srby)
- `organizador_etiquetas`: id, cliente_id, nome, cor (default `#9b514c`), ordem, criada_em. Índice único que impede etiquetas padrão duplicadas.
- `organizador_tarefas`:
  - Colunas: id, cliente_id, titulo, detalhe, `etiqueta_id` (FK, set null), urgente, `data_agendada` (null = caixa), concluida, concluida_em, ordem, criada_em, atualizada_em.
  - Mais `nao_prevista` e `adiantada` (provável, via migração no final do SQL).
  - Índice (cliente_id, data_agendada).

### Login / perfis
- Um único usuário (a médica), sem papéis.

### Cópia / variação
- Mesmo kit do comercial e do planejamento (login, proxy, supabase-*, normalização defensiva em `tipos.ts`).
- Diferença: tabelas relacionais em vez de documento jsonb.

### Riscos
- Baixo. Escopo pessoal.
- A tabela é por `cliente_id`, não por usuário: qualquer outro login da mesma clínica veria as tarefas da médica.
- A fila offline fica em localStorage.

---

## painel-planejamento

- **Nome do app:** "Planejamento Estratégico" (painel de planos e objetivos)
- **Cliente:** Dra. Mychelle Amaral. A agência opera e a clínica executa pendências.
- **Domínios:** planejamentos.mychelleamaral.com.br (público), painel-planejamento.vercel.app (SSO)
- **Último deploy prod:** dpl_HXLux1T7vA6Ai1sgTjEbN5wsRv8t (~2026-07-08), 74 arquivos
- **Tipo:** Next.js 16 (`proxy.ts`), sem PWA
- **Backend/integrações:**
  - Supabase **srby**, acessado por REST direto (`sbSelect`, `sbUpsert`, `sbDelete`) com a sessão do usuário e RLS.
  - Nenhuma integração externa.
  - Antes era persistido em arquivo (`.data/planos.json`, um índice mais um arquivo por plano). Migrado para o Supabase com `supabase/import-dados.sql`.
- **Propósito:** planos estratégicos (anual, semestral, trimestral, mensal, campanha, pontual) com objetivos, indicadores e ações, mais uma visão de pendências e um modo reunião para acompanhamento com a clínica.
- **Área de negócio:** Metas/BI e gestão estratégica (OKR-like).

### Telas
- `/login`.
- `/` (`page.tsx`):
  - Lista de planos (resumo, recentes primeiro).
  - `novo-plano-form`: nome e tipo.
  - `pendencias-panel`: pendências agregadas de todos os planos (plano, objetivo, nome, responsável, vencimento), com filtro "Próxima semana" / "Próximo mês" / "Todas" que inclui atrasadas. Ordenadas por vencimento, sem data no fim. Link para o objetivo.
- `/plano/[id]` (`plano-view.tsx`):
  - Edição do plano e dos objetivos: status `nao_iniciado`, `em_andamento`, `concluido`, `pausado` ou `cancelado`; prioridade baixa, média, alta ou crítica; início e fim; responsável ("Cliente" ou "Operação").
  - Indicadores: nome, atual, meta, unidade.
  - Badges.
- `/plano/[id]/objetivo/[objetivoId]` (`objetivo-view.tsx`): detalhe do objetivo com ações (nome, responsável, prazo, status pendente / em andamento / concluída). Mais campos prováveis: notas e histórico.
- `/plano/[id]/reuniao` (Modo Reunião, com `botao-imprimir`):
  - `?desde=` com default de 30 dias atrás.
  - Mostra % executado, avanços (ações concluídas desde a data), objetivos atrasados, próximos 8 prazos e indicadores dos objetivos ativos.
  - Imprimível.

### APIs
- `GET|POST /api/planos`: lista e cria.
- `GET|PUT|DELETE /api/planos/[id]`: o documento inteiro do plano. O id é validado como UUID.

### Cálculos (`lib/derivados.ts`, funções puras)
- `percentualExecutado` = ações concluídas ÷ total de ações dos objetivos não cancelados.
- `objetivoAtrasado`: tem fim, fim < hoje e status diferente de concluído ou cancelado.
- `progressoAcoes(objetivo)`.
- `acoesConcluidasDesde(data)`.
- `proximosPrazos(n)`.
- Limites de "próxima semana" e "próximo mês" calculados no servidor.

### Tabelas (srby)
- `planejamento_planos`: id (gerado pelo app), cliente_id, `dados jsonb` (documento inteiro do plano), atualizado_em. Trigger `planejamento_touch` e índice (cliente_id, atualizado_em desc).

### Login / perfis
- Login Supabase.
- Comentário: "single-editor (a Bruna)", sem papéis no código.

### Cópia / variação
- Modelo direto do mychelle-comercial: mesmo header, supabase-*, tailwind, documento jsonb, Modo Reunião com `?desde=`.
- Provavelmente derivado do "painel-metas".

### Riscos
- Documento jsonb com gravação inteira (última escrita vence).
- O deploy publica `src/.data/planos.json` e `src/.data/plano-<uuid>.json` (dados do armazenamento antigo) e `supabase/import-dados.sql`. Não abri; podem conter dados reais da clínica no bundle de fonte.
- Responsável é string livre.

---

## Resumo para reconstrução (módulos SaaS sugeridos)

| Projeto | Módulo-alvo | Tabelas srby | Integrações |
|---|---|---|---|
| mychelle-comercial | Comercial/CRM: devolutivas de atendimento, gargalos e planos de ação semanais, biblioteca de scripts, notificações push | comercial_painel (jsonb), push_assinaturas, controle de notificadas, kommo_debug | Kommo (webhook), Web Push |
| sistema-assinaturas | Contratos/assinatura: templates por blocos, versões, envio para assinatura, pacientes | assinaturas_* (pacientes, termos_enviados, templates, versões, usuarios, clientes) | ZapSign (API e webhook via Edge Function), Quark Clinic (sync e cron) |
| minha-semana-mychelle | Produtividade/rotinas: caixa de entrada, semana, etiquetas, histórico | organizador_tarefas, organizador_etiquetas | nenhuma |
| painel-planejamento | Metas/BI: planos, objetivos, indicadores, ações, pendências, reunião | planejamento_planos (jsonb) | nenhuma |

Nenhum dos quatro usa o Supabase **xgyv** (Pinhabel). Todos apontam para o **srby**.

---

## Verificação pública dos domínios custom (curl GET sem cookies, 2026-12-01)

Fiz só GET nas páginas e HEAD nos caminhos de dados. Nenhum arquivo de dados foi baixado.

**Status das rotas**
- Em todos os domínios ativos, só `/login` responde 200.
- `/` e as demais rotas respondem 307 para `/login` (com `?from=` nos apps com `proxy.ts`).
- Ou seja, as telas internas não são visíveis sem login.
- **contratos.mychelleamaral.com.br não resolve no DNS** (NXDOMAIN no 8.8.8.8). Está cadastrado no projeto, mas inativo; só `termos.` responde.

**Arquivos de dados**
- HEAD em `/.data/planos.json`, `/src/.data/planos.json` e `/supabase/.temp/pooler-url` devolve 307 para o login.
- Esses arquivos **não ficam públicos** pela URL. O risco fica restrito a quem lê a fonte do deploy na Vercel.

**Títulos e login confirmados no HTML ou nos chunks JS da tela de login**

| Domínio | `<title>` | Formulário de login |
|---|---|---|
| acompanhamentocomercial. | "Devolutivas · Dra. Mychelle Amaral" | Só senha ("Senha", "Mostrar senha", "Entrar", "Senha incorreta"). E-mails candidatos fixos no bundle, do domínio da clínica |
| termos. | "Sistema de Assinaturas — Clínica Dra. Mychelle Amaral" | Renderizado no servidor: h1 com o nome da médica, subtítulo "Termos de Consentimento", campo único **Senha** com mostrar/ocultar, botão "Entrar". Conta única da clínica |
| planejamentosemanal. | "Planejamento Semanal" | Só senha. O e-mail fixo no bundle é do **domínio da agência (medsalesbr.com)**, não da clínica |
| planejamentos. | "Planejamento Estratégico — Dra. Mychelle Amaral" | Só senha. E-mail fixo no bundle também do domínio da agência (medsalesbr.com) |

**Novo risco:** nos 4 apps o login é só senha, com o e-mail embutido no JS público. Em dois deles a conta pertence à agência e não à clínica.

## Nível de leitura por tela

Legenda:
- **inteira**: o arquivo-fonte foi lido completo.
- **parcial**: só o cabeçalho, os tipos e as primeiras funções, por causa do corte de cerca de 2,2 KB da API.
- **render**: confirmado na página pública.

**mychelle-comercial**
- Lidas inteiras: `/api/comercial`, `/api/comercial/notificar`, package.json, project-ref.
- `/login`: parcial na fonte; confirmada pelo render (título) e pelos chunks.
- Parciais: `/` (painel-view), abas Devolutivas, Gargalos, Implementações e Scripts, `/devolutivas`, `/reuniao`, `/api/kommo`, `lib/kommo`, `lib/consultora`, proxy, schema.sql e schema-notificacoes.
- Não abertas: `/api/push/*`, `push.ts`, `semanas.ts`, schema-push, `.temp/pooler-url`.

**sistema-assinaturas**
- Lidas inteiras: `/api/pacientes/[id]`, `/api/webhooks/zapsign`, vercel.json, package.json.
- `/login`: render completo (HTML no servidor).
- Parciais: `/dashboard` (via API), `/pacientes`, `/configuracoes` (aba Integrações), `lib/termos`, `lib/zapsign`, `lib/quark`, `templates/types`, `renderer`, `/api/termos/criar`, `/api/dashboard`, `/api/usuarios`, `/api/quark/sync-cron`, Edge Function, `supabase-novo/schema.sql`, migration 012.
- Não abertas: `/novo-termo` (inferido pelos componentes e pela API), `/pacientes/[id]` (página), `/configuracoes/documentos/*` (inferido pelos nomes dos editores), `/api/templates/*`, `/api/clinica`, `/api/quark/sync`, `/api/admin/seed-templates`, demais migrations.

**minha-semana-mychelle**
- Lidas inteiras: `/api/tarefas` (GET e POST), `lib/ordenar`.
- `/login`: confirmada pelo render e pelos chunks.
- Parciais: `/` (app-semana), `/historico`, `lib/tipos`, `fila-offline`, proxy, minha-semana.sql.
- Não abertas: caixa, semana, tarefa-modal, etiquetas-modal, `/api/etiquetas*`, `/api/tarefas/[id]`.

**painel-planejamento**
- `/login`: confirmada pelo render e pelos chunks.
- Parciais: `lib/tipos`, `lib/derivados`, `storage-planos`, schema.sql, `/plano/[id]/reuniao`, pendencias-panel.
- Não abertas: `/` (page), novo-plano-form, `/plano/[id]` (plano-view), `/plano/[id]/objetivo/[objetivoId]`, `/api/planos*`, `.data/*`, import-dados.sql.
# 06 — Apps estáticos da Dra. Mychelle Amaral (Vercel)

Cliente: Dra. Mychelle Amaral (clínica médica, ginecologia). Agência: MedSales. Team Vercel `team_ZN3A…`.
Mapeamento SOMENTE LEITURA. Nada foi alterado na Vercel e o Supabase não foi acessado.

**Como foi lido:**
1. Árvore de arquivos e início de cada arquivo via MCP Vercel. A ferramenta corta a resposta em ~1,5 KB por arquivo; com isso deu para ler os READMEs, os DEPLOY.md, os SQL e os cabeçalhos.
2. Leitura completa das telas públicas via `curl` GET (sem cookies e sem login) nos domínios custom e nos `.vercel.app` de orgconsultas e pops: HTML e JS de tela (`app.js`, `calc.js`, `store.js`, `form-render.js`).
3. Não baixei nenhum arquivo de dados: `import-pacientes-quark.sql`, `google-apps-script-pacientes.js` e `perguntas-bootstrap.json` ficaram de fora. A tentativa de HEAD nos caminhos sensíveis foi bloqueada pela permissão do ambiente, então a exposição deles continua **não verificada**.

Cada seção traz o status de leitura da tela: **lida inteira** (HTML/JS de tela baixados completos e analisados com grep/sed) ou **parcial**.

**Visão geral:**
- Todos os deploys têm árvore de arquivos (deploy via CLI, não Git). Nenhum tem `api/*`.
- Backend comum: **Supabase `srby…`** (projeto compartilhado multi-cliente) com RLS por `cliente_id = meu_cliente_id()` e chave publicável embutida no front. Valor não copiado.
- Nenhum usa `xgyv` (Pinhabel).
- **Nenhum app atual chama Apps Script** (0 ocorrências de `script.google`). Os arquivos de Apps Script nos deploys são legado.
- Não há ZapSign, Kommo, Meta/Graph nem Resend em nenhum dos 11.
- Login nos apps internos: `signInWithPassword` com a conta da clínica (e-mail fixo `@medsalesbr.com` embutido em bonificação, precificação e respostas). Na tela a pessoa digita só a senha.

**Correção em relação à 1ª versão:** `orgconsultas-mychelle.vercel.app` e `pops-mychelle.vercel.app` responderam **200 com a página real** a um GET anônimo. Ou seja, não há SSO Vercel bloqueando esses domínios, e os apps estão públicos (protegidos só pelo login Supabase da própria página).

---

## simulador-bonificacao-mychelle — lida inteira

- **Projeto:** `prj_IXTsFEPax72XEsz6wDw8Y2TehMHG` · deploy `dpl_CEwoeLiQJTtHccTc4yNRnsSi1Gwi` (~2026-10-31)
- **Domínios:** calculobonificacoes.mychelleamaral.com.br, simulador-bonificacao-mychelle.vercel.app
- **Tipo:** um único `index.html` (~484 KB), sem build. Gera PDF no próprio navegador.
- **Área:** Calculadora/simulador (RH, remuneração variável)
- **Propósito:** desenhar e simular, mês a mês, a bonificação da equipe por metas, mostrando quanto cada pessoa recebe e quanto a clínica paga.
- **Backend:**
  - Supabase `srby…`. Tabelas `simulador_bonificacao` (1 linha jsonb por cliente) e `simulador_bonificacao_copias`.
  - Grants só para `authenticated`; não existe DELETE.
  - localStorage `mychelle-bonificacao-v1` (+ `-seguranca-*`, `-visto-em`, `-alterado-em`).
  - Sincronia com carimbos de data para evitar que um estado antigo sobrescreva um novo. O comentário no código cita o incidente de 25/09/2026 no simulador da Pinhabel, que motivou as 4 travas.
  - Modo `?teste=1` não fala com o servidor.
- **Login:** `signInWithPassword` com o e-mail fixo da clínica (só a senha é digitada). Há também a opção "Usar só neste computador".
- **Telas/seções:**
  - Login.
  - Painel: menu lateral, seleção de mês, "+ Novo mês", "Criar o primeiro mês".
  - **Dados do mês:**
    - Nome do mês e Faturamento ideal.
    - Fontes de receita, cada uma com Fonte, Quantidade, Ticket médio e Destinado à bonificação (%).
    - Valor de bonificação projetado.
  - **Pessoas:** cadastro e pesos (%) por fonte. Há a opção de dividir igualmente.
  - **Responsabilidades/Metas por pessoa:**
    - Tipos de meta: percentual, conformidade, prazo ou valor, com direção maior ou menor.
    - Campos: Meta, "Quanto precisa ter feito", "Vale (%) da meta", Pontos, Pontuação máxima, Mínimo obrigatório (%).
    - Critérios e esforços ("O que ela fez no lugar").
  - **Metas extras:** "Quanto a mais"; paga % da bonificação, % do faturamento, % da meta ou valor fixo.
  - **Metas gerais** (padrão: "Satisfação do paciente"), com escolha de "De onde tira" (fontes).
  - **Níveis de desempenho:** Meta mínima (80 → 80 %), Meta ideal (100 → 100 %), Meta superada (120 → 120 %).
  - **Valores finais** por pessoa e por nível; filtro Todos ou por pessoa.
  - **Baixar PDF**.
  - Backups: Baixar cópia, Recarregar, Começar do zero; restaurar cópias da nuvem.
  - Ajuda contextual.
- **Fórmulas (confirmadas no código):**
  - `fundoDaFonte` = faturamento da fonte × % destinado.
  - `fundo` = soma dos `fundoDaFonte`.
  - `fatiaDaPessoa` = fundoDaFonte × peso da pessoa ÷ soma dos pesos da coluna. Se a coluna é zero, o valor fica "não distribuído".
  - `potencialDaPessoa` = soma das fatias.
  - `atingimentoMeta`:
    - Conformidade/prazo: cumpridos ÷ previstos (teto 100 %).
    - Direção "menor": alvo ÷ realizado (teto 200 %).
    - Senão: realizado ÷ alvo.
  - `pontuacao` = soma dos pontos das metas. `faixaDe(pontos)` dá o multiplicador.
  - **Metas obrigatórias são eliminatórias:** se o atingimento ficar abaixo do mínimo, o multiplicador vira 0 e não há extras nem metas gerais.
  - `bonificacao` = potencial × multiplicador ÷ 100.
  - Extras: % da bonificação, % do faturamento ideal ou valor fixo, se a meta extra é cumprida.
  - Meta geral: prêmio sobre a bonificação das fontes escolhidas, ou valor fixo.
  - `porPessoa` = bonificação + extras + geral.
- **Origem:** README declara cópia fiel do simulador do Dr. Rômulo Pires.
- **Riscos:**
  - Conta única compartilhada, sem trilha por usuário.
  - E-mail de login embutido no HTML público.
  - Motor de cálculo dentro de um HTML de 484 KB.

## precificacao-mychelle — lida inteira (app.js de ~498 KB analisado por grep, não linha a linha)

- **Projeto:** `prj_C32X89RxhjgVvae5FcSphd0ZIxyq` · deploy `dpl_GkAwfKnB6A7Pxpsc1UBtQ23Rd3JT` (~2026-10-21)
- **Domínios:** precificacao.mychelleamaral.com.br, precificacao-mychelle.vercel.app. Sem nenhuma proteção Vercel.
- **Tipo:** SPA estática + PWA.
  - `index.html` (casco com "Entrar").
  - `app.js` (UI), `calc.js` (motor puro, com testes Node), `store.js` (`precificacao.v4`).
- **Área:** Precificação + Catálogo/Estoque
- **Backend (tabelas acessadas):**
  - `precificacao_estado` e normalizadas `precificacao_config`, `_estrutura`, `_pessoas`, `_produtos`, `_programas`, `_maquinetas`, `_impostos`, `_outros_variaveis`.
  - Catálogo `operacao_*`:
    - Insumos, apresentações e fabricante.
    - Medicamentos, marcas, lotes e saídas.
    - `operacao_mounjaro_produtos`.
    - Produtos, apresentações e fabricantes.
    - Suplementos: componentes, apresentações, composição, lotes e fabricante.
    - `operacao_protocolos`, `operacao_acompanhamentos`.
  - Supabase `srby…`.
  - localStorage legado **`romulo_op_*`** (hash/nome/admin/exp; gate antigo `gestao-precificacao`). É herança do app do Dr. Rômulo.
- **Login:** `signInWithPassword` com o e-mail fixo da clínica. Gate de admin legado em localStorage.
- **Navegação (ids/labels confirmados):**
  - **Início**.
  - **Custos:**
    - Estrutura (lista editável).
    - Capacidade: Salas/consultórios produtivos, dias, horas, Taxa de ocupação.
    - Pessoas indiretas: Cargo, Salário/remuneração fixa, Encargos, Benefícios, Tipo de contratação.
    - Ativos: depreciação + custos fixos e de uso.
    - Serviços/despesas.
  - **Variáveis:**
    - Maquinetas: Nome da operadora, Débito, Crédito à vista, faixas de parcelas.
    - Impostos (%).
    - Outros (fixo/percentual).
    - Forma "À vista / Pix / dinheiro (0 %)".
  - **Operacional (Profissionais):** técnicos, comissões e gratificações por área, tabela de produção.
  - **Cadastros / Produtos e Insumos:**
    - Medicamentos (Nome comercial, Princípio ativo, Dosagem, Marca, Fabricante, Apresentações, Embalagem, Qtd na embalagem, Unidade padrão).
    - Princípios ativos.
    - Fórmulas compostas.
    - Componentes e Substâncias isoladas.
    - Insumos.
    - Produtos e Suplemento (venda avulsa).
    - Regras de venda de produto.
    - Opção "Considera na precificação?".
  - **Serviços:** Consultas, Procedimentos, Cirurgias, Protocolos, Programa de acompanhamento (Duração).
  - **Precificação:**
    - Fluxo: item → modo **Preço de venda desejado | Margem desejada | Lucro desejado** → "Como paga".
    - Resultado: Custo direto, Variáveis, Valor final, Margem final, Markup, Margem mínima.
  - **Simulador** (por produto) e **Simulador de faturamento** ("Mês a mês").
  - **Propostas**.
  - **Estoque Injetáveis**.
  - **Acompanhamentos**.
- **Fórmulas (calc.js, confirmadas):**
  - Custo-minuto da estrutura = Σ fixos ÷ (salas × dias × horas × 60 × ocupação %).
  - Custo-minuto do profissional = (salário + encargos + benefícios) ÷ (horasMes × 60).
  - Custo mensal de ativo = (aquisição − residual) ÷ vida útil em meses + recorrentes.
  - Custo indireto/min = (pessoas indiretas + ativos + serviços/despesas) ÷ minutos faturáveis.
  - Rateio de aparelho por minutos de uso.
  - Custo direto = produtos (custo da embalagem ÷ quantidade × quantidade usada) + mão de obra + ativos, com expansão recursiva de itens.
  - % variáveis = impostos + comissões/payouts sobre venda + produção + outros + taxa da maquineta (débito, crédito à vista ou parcela).
  - `precificar` (com CD = custo direto, v = % variáveis, g = comissão sobre o lucro, m = margem):
    - Modo margem: preço = (1 − g) × CD ÷ ((1 − g)(1 − v) − m).
    - Modo lucro: preço = (CD + lucro ÷ (1 − g)) ÷ (1 − v).
    - Modo preço: fixo.
    - Saídas: custo total, lucro, margem, markup. Retorna erro quando o denominador ≤ 0.
- **Origem:** app do Dr. Rômulo Pires (`romulo_op_*`).
- **Riscos:**
  - Sem proteção Vercel; `app.js` monolítico de ~0,5 MB.
  - Gate admin legado em localStorage.
  - SQL e testes publicados junto com o front.
  - Sobreposição com a calculadora.

## manual-mychelle — lida inteira

- **Projeto:** `prj_K5QDcXbv6WEn0hL8h2U4y2SeXWu2` · deploy `dpl_6XgxLq9RzjQaJHciARgubprGzoaS` (~2026-08-03)
- **Domínio:** manualdamarca.mychelleamaral.com.br
- **Tipo:** `index.html` estático (~66 KB) + imagens
- **Área:** Manual de marca
- **Backend:** nenhum. Só Google Fonts. Sem login.
- **Seções:**
  - Quem Somos, Propósito.
  - **Público-Alvo:** Demografia, Psicografia, Valores, Dores, Medos, Frustrações, Desejos, Crenças, Gatilhos, Perguntas.
  - **Identidade Visual:** Regras de Uso, Área de Respiro & Tamanho Mínimo, Pode/Não pode.
  - Paleta de Cores (Cores Oficiais, Referência rápida).
  - Sistema e Escala Tipográfica.
  - **Como Falamos:** Personalidade, Exemplos Práticos, Frases-Chave, Diretrizes de Escrita (Faça/Evite).
  - **Linguagem Visual:** Diretrizes Fotográficas, Exemplos de Uso (Educar, Acolher, Autoridade), com 3 posts.
  - **Brindes & Materiais Físicos:** Regras Gerais, Boas Práticas, A evitar, Frases sugeridas, com 4 fotos.
- **Arquivos:** `index.html`, 3 logos, `assets/posts/*` (3), `assets/presentes/*` (4), `vercel.json`.
- **Riscos:** baixos.

## orgconsultas-mychelle — lida inteira

- **Projeto:** `prj_HH7twrsFydoeagiA3jExcxuh67ki` · deploy `dpl_5B4kYu3yCvBmnTxpqyW9mH266E8D` (~2026-07-05)
- **Domínio:** orgconsultas-mychelle.vercel.app. Respondeu 200 publicamente (sem SSO efetivo).
- **Tipo:** `index.html` + `app.js` (~29 KB)
- **Área:** Operação/agenda (protocolo de atendimento)
- **Propósito:** "Passo a passo padronizado por tipo de queixa".
- **Backend:**
  - Supabase `srby…`: `orgconsultas_tipos`, `orgconsultas_ativas`, `orgconsultas_historico`.
  - Migração do localStorage `mychelle:consulta-*` e semente com 3 tipos.
- **Login:** `signInWithPassword`.
- **Telas:**
  - Login.
  - **Consultas em Andamento:** Nova consulta → Tipo + Nome completo da paciente → "+ Iniciar consulta"; marcar passos.
  - **Histórico:** consultas finalizadas, com "Limpar histórico".
  - **Tipos de Consulta:** cadastrar (nome + passos do protocolo), listar, editar.
  - Nenhum filtro nem exportação encontrados.
- **Origem:** espelha o `dashboard-consultas` do Painel de Gestão.
- **Riscos:**
  - Grava o nome da paciente.
  - "Limpar histórico" apaga registros.
  - Domínio público.

## calculadora-mychelle — lida inteira

- **Projeto:** `prj_5MoSSsSrBiWbswRSnBIbla2Wn82m` · deploy `dpl_Gyg8SU4n8gM5pTkpxrL5h5AJP51i` (~2026-07-05)
- **Domínio:** calculadora.mychelleamaral.com.br
- **Tipo:** `index.html` + `app.js` (~70 KB) + `styles.css`. Também publica `.claude/launch.json`.
- **Área:** Calculadora/simulador (orçamento de procedimentos/cirurgias)
- **Backend:** Supabase `srby…`, `calc_estado` (jsonb); localStorage `macalc.v1`.
- **Login:** `signInWithPassword` (só a senha é digitada).
- **Telas:**
  - **Simulador:**
    - Paciente (nome), Data.
    - Procedimento principal + adicionais, com complexidade Baixa/Média/Alta.
    - Forma de pagamento, Valor negociado, Motivo do desconto.
    - Resultado: Honorários cheios, Sugerido combinado, Preço mínimo saudável, Desconto máx. saudável, Desconto concedido, Aumento da margem, Investimentos internos totais, Lucro previsto, Margem final, Status.
    - Salvar simulação.
  - **Procedimentos:**
    - Nome, Status.
    - Preço e tempo por complexidade.
    - Investimento interno fixo; Investimento externo estimado (pago pela paciente, fora da margem).
    - Observações médicas.
  - **Combinações:** regra principal + adicional (tempo e investimentos adicionais).
  - **Histórico** das simulações.
  - **Configurações:**
    - Margem mínima, Lucro mínimo por hora, Tempo máximo recomendado, Desconto máximo padrão.
    - Custo fixo mensal, Horas disponíveis/mês.
    - Taxa de cartão, Comissão comercial, Comissão operacional.
- **Fórmulas (confirmadas):**
  - Custo fixo/h = custo fixo mensal ÷ horas/mês.
  - Lucro mínimo/h padrão = 1,5 × custo fixo/h.
  - Tempo combinado = tempo do principal + (tempo adicional da regra, ou tempo isolado do adicional).
  - Sugerido combinado = principal + 70 % × adicionais.
  - Custo fixo proporcional = custo/h × tempo.
  - Comissões = valor × (comercial + operacional) %.
  - Taxa financeira = taxa do cartão (0 em à vista ou Pix).
  - Custo interno = materiais + comissões + taxa + fixo proporcional.
  - **Preço mínimo saudável** = (materiais + fixo proporcional) ÷ (1 − %variáveis − margem mínima).
  - Desconto máx. saudável = honorários cheios − preço mínimo.
  - Lucro = valor − custo interno; margem = lucro ÷ valor.
- **Riscos:**
  - Histórico guarda o nome da paciente.
  - `.claude/launch.json` publicado.
  - Duplica conceitos da Precificação.

## scripts-mychelle — lida inteira

- **Projeto:** `prj_knvOvsif6NIps61FEowe0MwNVf26` · deploy `dpl_CuLBoZUUybcDefqtFYHRnruubgXM` (~2026-07-05)
- **Domínio:** scripts.mychelleamaral.com.br
- **Tipo:** `index.html` (~55 KB) + `app.js` (~62 KB)
- **Área:** Scripts de venda (comercial)
- **Backend:**
  - **Atual: Supabase `srby…`**, tabelas `scripts_profissionais`, `scripts_categorias`, `scripts_videos`.
  - O front **não usa mais Apps Script**: `apps-script.js` e `COMO_CONECTAR_SHEETS.md` são legado, ainda publicados.
- **Login:** `signInWithPassword`.
- **Telas:**
  - Abas **Scripts** e **Vídeos**. Seleção de Profissional e Tipo de consulta.
  - **Categorias:** Nome, Objetivo, tipo.
  - **Mensagens:** texto com variáveis (`extractVars`/`applyVars`), "Quando dar preferência", formulário para preencher variáveis + Pré-visualização + **Copiar**.
  - **Profissionais:** Nome, Tipos de consulta (chips).
  - **Vídeos:** Assunto, Link do vídeo, Sugestão de uso, categorias.
  - Busca com destaque e status de sincronia.
- **Riscos:**
  - Docs legados publicados com o e-mail de uma colaboradora.
  - Apps Script antigo possivelmente ainda ativo.

## pops-mychelle — lida inteira

- **Projeto:** `prj_s1MQZ7ohAFXAjUuaUbbsjJgRBryb` · deploy `dpl_AynwU3KfUHfEfZ6Ug28PiGJmKqpt` (~2026-07-05)
- **Domínio:** pops-mychelle.vercel.app. Respondeu 200 publicamente.
  - pops.mychelleamaral.com.br aponta para outro projeto.
- **Tipo:** `index.html` + `funcionarios.html` (redireciona para `?modo=funcionarios`) + `app.js` (~28 KB)
- **Área:** POPs/rotinas
- **Backend:** Supabase `srby…`, `pop_pops` (passos e responsáveis em jsonb, status aprovado/pendente).
- **Login:** `signInWithPassword`.
  - O modo vem de `?modo=` ou `#modo=`.
  - O "modo admin" é um **botão "Editar" que só alterna estado na UI**, sem verificação de papel.
- **Telas:**
  - Grade de POPs com filtros Setor/Categoria e Responsável, mais data da última atualização.
  - Visualizador: passos, responsáveis, observações.
  - Editor: Título, Categoria, Responsáveis (tags), Resumo (1–2 frases), Passos (+ Adicionar passo), Observações. Ações Salvar POP e Excluir.
  - "+ Novo POP" (admin) e "+ Sugerir POP" (funcionárias → pendente).
  - Seção de pendentes com Aprovar/Rejeitar.
- **Origem:** versão Supabase do POPs em Apps Script do projeto "mychelleamaral".
- **Riscos:** qualquer pessoa logada vira "admin" pela UI e pode aprovar ou excluir; a RLS é ALL para todos os autenticados.

## pre-consulta — lida inteira (`perguntas-bootstrap.json` não baixado)

- **Projeto:** `prj_W2DrKO5m8tFra1nzNeIm6X8fQ0dn` · deploy `dpl_HQVg2f3fpbMqWgMUcRhojJxDs2Ty` (~2026-10-12)
- **Domínios:** preconsulta.mychelleamaral.com.br, pre-consulta-omega.vercel.app
- **Tipo:** `index.html` (~27 KB) + `shared/form-render.js` (~38 KB)
- **Área:** Pré-consulta/anamnese (formulário público, Ginecologia)
- **Backend:**
  - POST REST `/rest/v1/preconsulta_respostas` (anon só INSERT).
  - Perguntas lidas de `preconsulta_config.dados`.
  - Storage `preconsulta-arquivos` (até 50 MB, `{cliente}/{envio}/{categoria}/{nome}`).
  - Sem Apps Script.
- **Login:** nenhum.
- **Fluxo:**
  - Início "Pré anamnese", com rascunho salvo no navegador ("Continuar preenchendo" / "Começar do zero").
  - Etapas dinâmicas com voltar.
  - **Tipos de campo:** dados_pessoais, text, text_numerado, textarea, tel, cpf (validado), data, radio, checkbox, select, pergunta, arquivos, e perguntas **condicionais**.
  - Revisão, envio e tela "Recebemos as suas respostas".
- **Riscos:**
  - Dados de saúde + CPF coletados anonimamente.
  - Upload anônimo de até 50 MB.
  - `.claude/launch.json` publicado.

## respostas-preanamnese — lida inteira

- **Projeto:** `prj_Usb7NcEfPf62Pd8yzdu1KV0GK6kF` · deploy `dpl_BJecKJimHabQaKJDaqP7AXUE2vFC` (~2026-10-12)
- **Domínio:** respostaspreanamnese.mychelleamaral.com.br
- **Tipo:** `index.html` (~76 KB) + `shared/password-toggle.js`. `noindex`.
- **Área:** Pré-consulta/anamnese (leitura médica + editor do formulário)
- **Backend:**
  - `preconsulta_respostas` (select) e `preconsulta_config` (select/update).
  - Anexos abertos por signed URL de 1 h.
- **Login:** `signInWithPassword` com o e-mail fixo da clínica, com expiração de sessão.
- **Telas:**
  - Login.
  - **Lista** com busca "Buscar por nome ou CPF...".
  - **Ficha** da paciente: respostas por bloco, anexos com abrir/baixar.
  - **Editar perguntas:**
    - Telas/etapas, mover, opções, quantidade, categorias de arquivo, condicionais.
    - Ações "+ Adicionar pergunta", "Desfazer tudo", "Salvar alterações".
- **Origem:** visual do Painel de Operação. É o par do pre-consulta.
- **Riscos:** dados sensíveis de saúde, conta única, sem trilha de acesso.

## cadastro — lida inteira (tela); arquivos de dados não baixados

- **Projeto:** `prj_KVFrIFAGFrA5iMT7gIBKebRJOLCi` · deploy `dpl_J5ZFJTMxbVwAVGd2V1xe6u7NZDSY` (~2026-07-04)
- **Domínios:** cadastro.mychelleamaral.com.br, cadastros.mychelleamaral.com.br
- **Tipo:** `index.html` (~21 KB), sem `vercel.json`
- **Área:** Operação (cadastro de paciente) + Quark Clinic
- **Backend:**
  - A tela faz POST REST `/rest/v1/cadastro_pacientes` (anon) e consulta o **ViaCEP** para o endereço.
  - **Não usa Apps Script** na versão atual.
  - Server-side: `quark-push` (webhook de INSERT → API Quark) e `quark-sync-pacientes` (pg_cron diário, upsert por `quark_id`).
- **Login:** nenhum.
- **Tela:**
  - Nome completo, Telefone (celular), E-mail, Data de nascimento.
  - CPF (máscara).
  - CEP, Número, Endereço, Bairro, Cidade.
  - Sucesso "Cadastro enviado!".
- **Arquivos legados/servidor no deploy:** dois Apps Scripts (cadastro v3; pacientes + Quark), Edge Functions, `schema.sql`, `DEPLOY.md`, `import-pacientes-quark.sql`.
- **Riscos — críticos:**
  - `supabase/import-pacientes-quark.sql` contém ~323 pacientes reais (nome, e-mail, celular, convênio) num deploy estático sem `vercel.json`. É provável que esteja acessível publicamente, mas **não foi verificado** (HEAD bloqueado). Dados não copiados.
  - O DEPLOY.md diz que os segredos do Quark estão em `google-apps-script-pacientes.js`, também incluído no deploy (não verificado).
  - Remover os dois arquivos do deploy e rotacionar as chaves do Quark.

## indicar-amiga — lida inteira

- **Projeto:** `prj_YJFOR5lWecGnJZ5hsIr6u6DizcXe` · deploy `dpl_3PZgaUfG1MnbtTUmXovxH9BhpovU` (~2026-07-04)
- **Domínio:** indicacoes.mychelleamaral.com.br
- **Tipo:** `index.html` (~14 KB)
- **Área:** Comercial/CRM (indicações)
- **Backend:** POST REST `/rest/v1/indicacao_envios` (anon só INSERT).
- **Login:** nenhum.
- **Tela:**
  - Campos: Seu nome completo, Seu WhatsApp, Seu e-mail, Nome da indicada, WhatsApp da indicada, Procedimento de interesse, recado.
  - Ações "Enviar Indicação" → "Indicação enviada!" → "Indicar outra pessoa".
- **Riscos:**
  - Sem captcha nem rate-limit.
  - Coleta dado de terceiro sem consentimento.
  - A leitura das indicações fica em outro sistema.

---

## Observações transversais

- SQL, docs e scripts legados vão publicados com o front.
- `.claude/launch.json` publicado em calculadora e pre-consulta.
- E-mail da conta da clínica embutido em 3 HTMLs públicos.
- Herança dos apps do Dr. Rômulo: bonificação e precificação.
- **Candidatos a módulos do SaaS:**
  - Precificação: precificação + calculadora + catálogo/estoque.
  - Bonificação.
  - POPs, com papel real de aprovador.
  - Protocolos de consulta.
  - Scripts comerciais, com templates de variáveis.
  - Pré-anamnese: construtor de formulário + respostas + anexos.
  - Cadastro + Quark.
  - Indicações.
  - Manual de marca.
# 07 — Projetos do grupo "Dra. Mychelle Amaral" que pertencem a OUTROS clientes

> Mapeamento somente leitura. Nada foi alterado na Vercel, e o Supabase não foi acessado por API (só foram lidas referências no HTML).
>
> **Como foi lido:**
> - **Fase 1:** árvore de arquivos e começo de cada arquivo-fonte via `list_deployment_files` + `get_deployment_file_contents`. A ferramenta devolve só ~1,5 KB por arquivo.
> - **Fase 2:** HTML/JS das telas baixado inteiro por `curl` GET anônimo nos domínios públicos, sem cookies, sem login, sem `/api/*` e sem POST. Arquivos de dados (`dados-*.json`) só foram consultados por HEAD.
> - Cada tela abaixo está marcada como **[lida inteira]** ou **[parcial]**.
> - As funções `/api/*` foram lidas pelo código-fonte do deploy (Fase 1). As pequenas vieram inteiras; as grandes, só o cabeçalho, e estão marcadas **[parcial]**.
>
> **Conclusão geral:** nenhum dos 5 projetos é da Dra. Mychelle Amaral. São 3 clientes e 1 uso interno da agência:
> - **Dra. Larissa Bianca** (nutróloga): projeto 1.
> - **Espaço Ferraz**, do **Dr. Danilo Ferraz** e da **Dra. Giovana Ferraz**: projetos 2, 3 e 5.
> - **MedSales (uso interno, conta da agência)**: projeto 4. É um gerenciador de formulários/devolutivas, possivelmente operado para algum cliente, mas sem nome de clínica no código.

---

## ebook-suplementos

- **Projeto:** ebook-suplementos (`prj_0kRtQDwSfyEY0TCpiAiokX32QG9e`)
- **CLIENTE REAL:** **Dra. Larissa Bianca**, Nutrologia e Neurociência Comportamental. Evidências:
  - metadata "Guia de Suplementos | Dra. Larissa Bianca";
  - rodapé "© 2026 Dra. Larissa Bianca · CRM … RN";
  - fotos `dra-larissa*.jpeg`.
- **Domínio:** guiadesuplementos.dralarissabianca.com (servido pela Vercel, cache HIT).
- **Último deploy prod:** `dpl_743o5YKBpHggk1GY7HwdB1zKiM7A` (~2026-07-05), via CLI, com árvore de 193 arquivos.
  - Obs.: os nomes de alguns chunks no domínio ao vivo não batem com a árvore listada. Pode haver um build mais novo ou diferente servindo o domínio. Vale conferir.
- **Tipo:** Next.js (App Router/Turbopack) com export estático, Tailwind, framer-motion e lucide-react, mais um HTML estático separado para a Hostinger.
- **Backend/integrações:**
  - Sem backend.
  - Usuários e sessão ficam no `localStorage` (`ebook-sup-users`, com **senha em texto puro**, e `ebook-sup-session`).
  - No cadastro, faz POST `no-cors` de nome + e-mail para um **Google Apps Script** (planilha de leads).
  - CTA final em **WhatsApp** (`wa.me/<número>?text=…`) chamando para "montar sua suplementação individualizada com base nos seus exames e objetivos".
  - Sem Supabase, Kommo, Meta, Resend ou ZapSign.
- **Propósito:** e-book interativo (isca digital) "Suplementos que mais valem a pena no processo de emagrecimento". Capta o lead, libera o conteúdo em 7 dias (drip) e converte para consulta via WhatsApp. **Área:** Site/LP + Social/conteúdo (captação).
- **Telas/rotas** — todas **[parcial]**:
  - O HTML exportado é só o shell (~9 KB). O texto da UI foi recuperado nos chunks JS e pelo cabeçalho dos `.tsx`. O conteúdo integral de cada suplemento não foi transcrito.
  - `/`: login/cadastro (nome, e-mail, senha com mínimo de 4 caracteres). Redireciona para `/sobre` se já houver sessão.
  - `/sobre`: "Antes de tudo: a verdade que ninguém te conta" e "Como este guia funciona". Traz suplementos "gerais" (cafeína, chá verde/EGCG…), cada um com o que é, para que serve e o que diz a ciência.
  - `/guia`: índice com os grupos "💊 Suplementos" e "📖 Seções Especiais", barra "Progresso de leitura" e itens com cadeado e relógio.
  - `/[slug]`: ficha com "Benefícios comprovados", "Para quem é", "Como usar", "O que a ciência diz" e alerta, mais navegação "Anterior/Próximo". 8 slugs: creatina, omega-3, magnesio, vitamina-d, berberina, coenzima-q10, nac, triptofano.
  - `/quiz`: 4 perguntas (queixa principal, sono, relação com a comida, exercício). As respostas pontuam emagrecimento, ansiedade, energia e performance, e o resultado recomenda suplementos.
  - `/regras`: "Regras de uso inteligente" em passos.
  - `/nao-funciona`: termogênicos, shakes substitutos, bloqueadores, fórmulas manipuladas complexas, colágeno para emagrecer.
  - `/conclusao`: "Parabéns! Você completou o Guia de Suplementos", mensagem final e CTA para WhatsApp.
  - `EbookGuard`: tela "Conteúdo bloqueado — Liberação automática 7 dias após o cadastro".
  - `hostinger/index.html`: LP de captura em HTML puro e tema escuro roxo. Não foi baixada ao vivo; está **[parcial]**, só cabeçalho.
- **Cópia/variação:** template "e-book interativo + quiz + drip + CTA WhatsApp", reaproveitável por qualquer médico. Não compartilha código com os projetos Ferraz.
- **Riscos:**
  - Senhas em texto puro no `localStorage`.
  - Drip e "login" só no cliente: as páginas exportadas abrem direto.
  - Webhook do Apps Script exposto, o que permite enviar leads falsos.
  - Lead em planilha Google, sem governança de LGPD.

---

## lpacompanhamentos

- **Projeto:** lpacompanhamentos (`prj_WqCfzhYM7imz4ACwgHkZESShAAT6`)
- **CLIENTE REAL:** **Dra. Giovana Ferraz**, do **Espaço Ferraz**. Evidências: `<title>` "Dra. Giovana Ferraz · Acompanhamento para infecções recorrentes", meta description com o nome dela, `logo-giovana*.png` e domínio espacoferraz.com.br.
- **Domínio:** lpacompanhamentos.espacoferraz.com.br
- **Último deploy prod:** `dpl_9bSjrvRtLQEjB4cyeQNoH9G7ArmC` (~2026-06-19), via CLI, 4 arquivos.
- **Tipo:** HTML estático de arquivo único (~24 KB), com Playfair, Cormorant e Montserrat e paleta bordô/rosé/dourado.
- **Backend/integrações:**
  - Nenhum.
  - **Não há CTA externo**: sem WhatsApp, formulário, pixel ou gtag. Os links são só âncoras internas (`#topo`, `#jornada`, `#metodo`, `#equipe`).
  - `vercel.json`: cleanUrls, headers de segurança e cache de 5 min.
- **Propósito:** LP institucional do programa multidisciplinar para mulheres com infecções recorrentes ("Investigar a raiz, não silenciar o sintoma"). **Área:** Site/LP.
- **Telas:**
  - `index.html` **[lida inteira]**: página única com as seções abaixo.
    - Hero.
    - Jornada "Como funcionará", em 4 etapas: Mapeamento → Investigação → Protocolo → Intervenções.
    - Método "A origem clínica do que insiste em voltar", com os pilares: intestino como base da imunidade, equilíbrio metabólico e sistema nervoso que regula a imunidade.
    - Seção "Equipe multidisciplinar".
- **Cópia/variação:** identidade própria (bordô), diferente do painel dourado do Dr. Danilo. LP isolada.
- **Riscos:** baixos. Do ponto de vista comercial, a LP não tem conversão: falta CTA e rastreamento.

---

## respostas-questionario

- **Projeto:** respostas-questionario (`prj_FernIemqNer6e7l5js6X70pT4MUB`)
- **CLIENTE REAL:** **Dr. Danilo Ferraz**, do **Espaço Ferraz**. Evidências:
  - `<title>` "Respostas do Questionário — Dr. Danilo Ferraz" e `logo-espaco-ferraz.png`;
  - `atualizar.sh` copia de uma pasta local de clientes chamada "Dr. Danilo Ferraz/Cadastro pacientes";
  - as perguntas são de pré-operatório de cirurgia (veja abaixo).
- **Domínio:** respostas.espacoferraz.com.br
- **Último deploy prod:** `dpl_C9YTQWPtGqpZySDDrD3tSmGgmxYC` (~2026-06-19), via CLI, 4 arquivos.
- **Tipo:** HTML estático de arquivo único (~39 KB), tema escuro dourado. Deploy manual por script.
- **Backend/integrações:**
  - **Google Apps Script** (URL embutida) é a fonte das respostas, buscadas em tempo de execução com `fetch`.
  - As respostas de pacientes **não vêm embutidas no HTML**. Existe um `MOCK_DATA` de demonstração, usado se a URL não estiver configurada; não foi copiado.
  - Login com "senha de acesso" única comparada no cliente via SHA-256 (`SENHA_HASH` embutido).
  - `vercel.json`: `X-Frame-Options: DENY`.
- **Propósito:** visualizador, para a equipe, das respostas do questionário pré-consulta/pré-cirúrgico das pacientes. **Área:** Pré-consulta/questionário.
- **Telas:**
  - `index.html` **[lida inteira]**:
    - Tela de login (senha de acesso → Entrar).
    - Listagem com busca por nome ou e-mail da paciente, botão atualizar e botão Sair.
    - Um card por paciente (nome, e-mail, data) que expande as respostas.
    - Estados de carregando, vazio e erro.
    - Perguntas mapeadas:
      - q1 expectativa/incômodo com o resultado da cirurgia;
      - q2 medos/preocupações;
      - q3 procedimentos estéticos/cirúrgicos anteriores;
      - q4 rede de apoio;
      - q5 rotina;
      - q6 mês pretendido da cirurgia (texto em duas versões, v1/v2).
  - `atualizar.sh`: copia o HTML-fonte da pasta local e roda `vercel deploy [--prod]`. Expõe o caminho de uma máquina de colaboradora (não copiado).
- **Cópia/variação:** é a ponta de leitura do formulário "Cadastro de pacientes" (o formulário não está neste deploy). Mesma identidade visual do painel `vercel-deploy`.
- **Riscos:**
  - A "senha" é só um hash checado no navegador. A URL do Apps Script fica legível no HTML, e quem a abrir direto provavelmente lê todas as respostas (dados de saúde) sem senha. Não testei, por não chamar endpoints de dados.
  - SHA-256 sem sal permite ataque offline à senha.
  - Deploy manual a partir de uma pasta pessoal.

---

## painel-gestao-deploy

- **Projeto:** painel-gestao-deploy (`prj_X1m5o4khyW0uqo9MtWCkzge41yKu`)
- **CLIENTE REAL:** **MedSales (conta interna da agência)**. Evidências:
  - `<title>` "Painel de Gestão — Medsales";
  - login com e-mail fixo `<…>@medsalesbr.com` (só a senha é digitada);
  - comentário "Identidade herdada do Central de Clientes".
  - Não há nome de clínica. O exemplo de formulário "Planejamento de vida" sugere uso de devolutiva, possivelmente para algum cliente do grupo; não dá para atribuir pelo código.
- **Domínio:** só painel-gestao-deploy.vercel.app. **Não** está atrás de SSO: o GET anônimo devolveu 200 com o HTML completo.
- **Último deploy prod:** `dpl_BkwCpTgBjowChKcrqkMknQ3inkWd` (~2026-07-26), via CLI, 2 arquivos.
- **Tipo:** HTML estático com `@supabase/supabase-js@2` via jsDelivr.
- **Backend/integrações:**
  - **Supabase `srby` (compartilhado)** com chave publishable.
  - Auth `signInWithPassword` (e-mail fixo + senha), sessão em cache por 15 dias e `updateUser` para trocar a senha.
  - Tabelas `formularios` (titulo, slug, url_base) e `envios` (formulario_id, nome_destinatario, token, respostas[], plano_de_acao, created_at).
- **Propósito:** gerenciador de formulários externos e devolutivas. Gera um link por destinatário (`url_base/?envio=<token>`), mostra as respostas e permite escrever o "plano de ação". **Área:** Pré-consulta/questionário (devolutiva), uso interno da agência.
- **Telas:**
  - `index.html` **[lida inteira]**:
    - Login (só senha).
    - Cabeçalho "Painel de Gestão" com "Trocar senha" e "Sair".
    - Aba **Devolutivas**:
      - busca por nome e lista de envios;
      - "Ver respostas" mostra um modal por envio, com os itens pergunta/resposta;
      - editor do "plano de ação" com estado salvo/erro;
      - copiar link e apagar envio.
    - Aba **Formulários**:
      - "Adicionar formulário" (título, slug, URL base);
      - lista "Meus formulários" com "Gerar link" (nome do destinatário → link com token), copiar e apagar.
  - `redefinir-senha.html` **[lida inteira]**: nova senha + repetição, via fluxo Supabase `PASSWORD_RECOVERY` → `updateUser`.
- **Cópia/variação:** derivado visual do "Central de Clientes". Funcionalmente é um módulo genérico "formulário com link por destinatário + devolutiva". Bom candidato a módulo de tenant ("Questionários/Devolutivas") no SaaS.
- **Riscos:**
  - Sem SSO e sem domínio custom: a página é pública e protegida só por uma senha da conta da agência (sessão de 15 dias).
  - Conta única compartilhada, sem usuário individual nem trilha.
  - A segurança depende das RLS de `formularios`/`envios` no srby (não verificadas).
  - Os formulários públicos que gravam em `envios` não estão neste deploy.

---

## vercel-deploy

- **Projeto:** vercel-deploy (`prj_l1eefnkCTOAEkoLRP6aW7fbu75BU`)
- **CLIENTE REAL:** **Espaço Ferraz / Dr. Danilo Ferraz**. Evidências:
  - `package.json` `espaco-ferraz-painel`;
  - títulos "Espaço Ferraz — Painel de Controle" e "… · Dr. Danilo Ferraz";
  - Kommo `drdaniloferraz`;
  - admin de fallback com o e-mail pessoal do médico no código (não copiado).
- **Domínios:**
  - gestao.espacoferraz.com.br
  - gestaoferraz.medsalesbr.com
  - gestaoindicacoes.espacoferraz.com.br (redireciona por host para `/gestao-indicacoes.html`)
- **Último deploy prod:** `dpl_DzrzKL29gDGjY3BR2KyVi5VyYRsX` (~2026-11-15), via CLI, 36 fontes + 15 lambdas.
- **Tipo:** HTML/JS estático com Chart.js 4.4.7, Vercel Functions em Node ESM, Vercel Cron e `@vercel/blob`.
- **Backend/integrações:**
  - **Supabase** (URL via env; prefixo não visível, provável srby por ser multi-cliente com `cliente_id` + RLS):
    - login server-side como o usuário da clínica, com chave publishable + JWT, sem service_role;
    - tabelas `crm_leads`, `ig_posts`, `ig_conta`, `trafego_ads_diario`, `fechamento_cirurgia`, `consultas`.
  - **Kommo** (`drdaniloferraz`): pipelines COMERCIAL, NEGOCIAÇÃO e PÓS VENDA, com webhook e backfill.
  - **Meta Graph:** Ads insights por anúncio/dia e Instagram orgânico.
  - **Google Apps Script** (legado):
    - usuários e acessos;
    - indicações (ações `pin_check`, `indicacao_save/status/delete`, `entrega_marcar/desmarcar`, `config_get/save`, `presente_save/delete`);
    - agendamentos, orçamentos, financeiro e semente do orgânico.
  - **Vercel Blob:** mídias do IG.
  - **Cron:** `trafego-sync` às 07:00 e `organico-sync` às 08:00.
  - **Arquivos estáticos públicos** `dados-crm.json` (~382 KB), `dados-fechamentos.json` (~15 KB), `dados-organico.json` (~550 KB) e `dados-trafego.json` (~302 KB): só HEAD 200, não baixados. Ainda são consumidos pelo front.
- **Propósito:** painel de BI e gestão comercial da clínica: funil CRM, tráfego pago, Instagram orgânico, agendamentos, fechamentos/cirurgias, financeiro, orçamentos, programa de indicações com presentes, e central de links ("Acessos"). **Área:** Metas/BI + Comercial/CRM/indicações (+ Social/conteúdo).

### Telas

Todas **[lidas inteiras]** via domínio público.

- **`index.html`** (~225 KB), shell "Espaço Ferraz — Painel de Controle":
  - Login só por senha: o hash SHA-256 é comparado no cliente com os hashes que `/api/users` devolve, mais um `AUTH_HASH` de fallback embutido.
  - Sessão em `localStorage`/`sessionStorage` (`gestao_ferraz_*`).
  - `applyTabPermissions` está desativado ("todo mundo é admin").
  - Sidebar com as seções: Visão Geral · Funil CRM · Análise de Tráfego · Análise Instagram · Agendamentos · Fechamentos · Financeiro · Orçamentos · Indicações · Acessos.
  - Cada seção é um iframe lazy de `dashboard-*.html?embedded=1`, com auto-resize e auto-refresh.
  - **Orçamentos** é renderizado no próprio shell (via `/api/orcamentos`): tabela com Nome da paciente, Procedimento, Valor total, À vista, Status e Link da proposta.
  - **Acessos** = central de links agrupados por "área". O editor (⚙️) tem "+ Nova área", itens e "Salvar tudo", e grava via `/api/acessos`.
  - ⚙️ Configurações também tem a gestão de usuários (add/update/delete via `/api/users`) e o modal "Trocar senha".
  - Alerta "dados de tráfego não atualizados há mais de 3 dias", que manda checar o trigger `atualizarTrafego()` do Apps Script.
  - Há também modo demo (`getDemoData`).
- **`dashboard-visao-geral.html`**:
  - Filtros: Período e Canal; botão "Atualizar dados".
  - KPIs: Leads gerados, Consultas marcadas, Cirurgias fechadas, Fechadas dentro do mês, Faturamento, Receita prevista, Cirurgias realizadas, Cirurgias previstas, Despesas.
  - Gráficos de leads, investimento/CPL e pipelines, tabela-resumo e modal de detalhe (Paciente, Data da cirurgia, Procedimentos, Valor).
  - Lê `dados-fechamentos.json`, `dados-crm.json` e `dados-trafego.json`.
- **`dashboard-crm.html`** (Funil CRM):
  - Filtros: Funil (pipeline), período pela data da 1ª mensagem, tipo de entrada (recebidos/criados), Limpar filtros.
  - KPIs: Total de leads, Consultas agendadas, Tempo médio de interação.
  - Gráficos: Leads por etapa, Tempo médio por etapa, Leads por tag, evolução e tabela de leads.
  - Fonte: `/api/crm`, com fallback em `dados-crm.json`.
- **`dashboard-anuncios.html`** (Painel Anúncios, ~100 KB):
  - Filtros: Período e Criativo.
  - "Evolução temporal" com seletor de métrica e comparação período atual × anterior.
  - "Ranking de criativos" e "Detalhamento por criativo".
  - Métricas: Investimento, Impressões, Alcance, Cliques, Leads, CPM, CTR, CPC, CPR.
  - Cruza com `/api/agendamentos` e `/api/fechamentos`.
- **`dashboard-organico.html`**:
  - Conta: Seguidores, Posts, Visualizações, Alcance, Visitas ao perfil.
  - Reels: médias, Top 10 por views, alcance, curtidas, comentários e compartilhamentos, e tabela completa ordenável.
  - Estáticos: curtidas médias, Top 5 e tabela completa.
- **`dashboard-agendamentos.html`**:
  - Filtros: Mês, Canal, Status.
  - KPIs: Total, Consultas finalizadas, Agendadas, Tempo médio contato → agendamento.
  - Gráficos: Distribuição por canal, comparativos por mês.
- **`dashboard-fechamentos.html`**:
  - Filtro: mês de fechamento.
  - Agendamentos → fechamentos, Faturamento/mês, Cirurgias fechadas, realizadas e previstas, Fechamentos dentro do mês, Receita gerada/prevista, Taxa de conversão/mês, Procedimentos/mês.
  - Fonte: `dados-fechamentos.json`.
- **`dashboard-financeiro.html`**:
  - Filtros: Mês, Forma e Tipo de pagamento ("Em breve").
  - Faturamento vs Despesas.
  - "Controle de pagamentos" (Paciente, Data fechamento, Valor cirurgia, Total pago, Em aberto).
  - Fonte: `dados-fechamentos.json`.
- **`dashboard-indicacoes.html`**:
  - Top Indicadoras, Funil de Indicações, Indicações Recentes, Presentes pendentes de entrega.
  - ⚙ Configurações:
    - PIN da "LP Gestão" (4 a 6 dígitos);
    - "Configuração de Presentes": gatilho "indicada FECHA cirurgia" ou "MARCA consulta"; modo Nível (uma vez) ou Recorrente (a cada N); quantidade; descrição; ativo.
- **`gestao-indicacoes.html`** (tela operacional, em domínio próprio):
  - "Acesso restrito" por PIN, validado no Apps Script (`pin_check`).
  - Abas: Indicações · Presentes a Entregar.
  - "+ Nova Indicação" com os campos: quem indicou (busca), indicado, telefone, procedimento de interesse, status, data e observações.
  - Filtro de status: Em aberto, Contato feito, Consulta agendada, Sem retorno.
  - "Histórico de Entregas" com "Marcar entregue" e "Desfazer".
- **`acessos.html`**: central de links standalone, com login por senha via `/api/users`.
- **`custom-select.js`**: componente de select/multiselect.

### API (`/api/*`)

Lida pelo código-fonte do deploy; não foi chamada.

- `users`, `acessos`, `indicacoes`, `agendamentos` e `orcamentos`: proxies do Apps Script com cache CDN de 30 min a 1 h. O POST encaminha a escrita.
- `crm`: lê `crm_leads` (migrado de Sheets em 2026-06-26).
- `fechamentos`: híbrido. Cirurgias e conversão vêm do Supabase (2026-07-16); o financeiro ainda vem do Apps Script.
- `trafego`: lê `trafego_ads_diario`.
- `trafego-sync`: Meta Ads → upsert, com `SYNC_SECRET`.
- `organico`: lê `ig_posts` + `ig_conta`.
- `organico-sync`: seed via Sheets ou cron via Graph API. **[parcial]**
- `ig-upload`: mídia para o Blob, com anti-SSRF e `X-Upload-Key`.
- `ig-img`: **[parcial]**
- `kommo-webhook`: **[parcial]**
- `kommo-backfill`: **[parcial]**
- Libs `_sync-lib`, `_meta-lib` e `_ig-lib`: **[parcial]**

### Cópia/variação e riscos

- **Cópia/variação:**
  - Painel-modelo "dourado sobre preto" da MedSales; a mesma identidade aparece no `respostas-questionario`.
  - Migração Sheets → Supabase multi-cliente em andamento (CRM, tráfego, orgânico e parte de fechamentos já migrados).
  - O módulo de **Indicações com presentes** (gatilho consulta/cirurgia, nível ou recorrente) é distinto e reaproveitável.
- **Riscos (altos):**
  - **Senhas de acesso em texto puro embutidas** nos HTMLs públicos `dashboard-visao-geral`, `-crm`, `-agendamentos`, `-fechamentos`, `-financeiro` e `-organico` (`PASSWORD: '…'`, 10 a 16 caracteres). Os valores não foram copiados.
  - Login do shell só no cliente: os hashes de todos os usuários vêm de `/api/users`, que é público. Basta escrever no `localStorage` para entrar, e as permissões por aba estão desligadas.
  - **`dados-*.json` públicos** (~1,2 MB), provavelmente com nomes de pacientes, valores de cirurgia e WhatsApp de leads.
  - APIs GET sem autenticação no servidor.
  - Segredos no código: URLs e keys de Apps Script (uma com cara de senha pessoal), chave de sync na URL dos crons, `AUTH_HASH` de fallback e e-mail pessoal do médico.
  - Supabase logado com usuário/senha humanos do médico, guardados em env.
  - Vários Apps Scripts legados em paralelo.

## Funcionalidades por área (grupo mychelle)

| Área | Projetos | Principais funcionalidades |
|---|---|---|
| Metas/BI | mychelleamaral (painel), painel-planejamento | Visão geral (leads, consultas, fechamentos, faturamento, lucro), Meta Ads (CPL/CPC/CTR por criativo), Instagram orgânico, funil Kommo; planos/objetivos/ações com indicadores e Modo Reunião |
| Operação/agenda | mychelle-operacao, orgconsultas-mychelle | Agendamentos + Google Agenda (pg_net→Edge→Apps Script), orçamentos→fechamentos (AC/PR/PC/CR), painel central por paciente, laboratório, manual; protocolos de consulta com checklist |
| Financeiro | mychelle-operacao, mychelleamaral | Entradas, saídas (antecipação), despesas fixas, histórico por competência/caixa, resumo (faturamento, lucro, margem, a receber), controle de pagamentos por paciente |
| Estoque | mychelle-operacao, precificacao-mychelle | Estoque por lote, alertas, baixa FIFO, venda de produto, insumos/injetáveis/livro-razão |
| Precificação / Calculadora | precificacao-mychelle, calculadora-mychelle, simulador-bonificacao-mychelle | Custo-minuto estrutura/profissional, maquinetas, impostos; combinações de procedimentos; simulador de bonificação (fundo %, pesos, metas 80/100/120, eliminatórias) |
| Comercial/CRM | mychelle-comercial, indicar-amiga, mychelleamaral (CRM) | Devolutivas de conversas (Kommo, pontuações), gargalos/planos por vendedora, scripts; reunião; formulário público de indicação |
| Scripts de venda | scripts-mychelle, mychelle-comercial (aba) | Profissionais, categorias, vídeos/scripts |
| Contratos/assinatura | sistema-assinaturas | Wizard de termo, templates por blocos condicionais + versões, PDF (pdfkit) → ZapSign, webhook, sync Quark Clinic |
| Pré-consulta/anamnese/cadastro | pre-consulta, respostas-preanamnese, cadastro | Formulário público configurável + anexos; painel de respostas; cadastro público → Quark (quark-push/sync) |
| Acompanhamento de paciente | acompanhamento-mychelle (Next, atual), painel-acompanhamento (HTML, anterior), mychelleamaral (jornada/cadências) | Programas/planos, diário/check-in, app da paciente (plano, consultas, evolução, exames com leitura por IA, push), receituário, anamneses versionadas |
| POPs/rotinas | pops-mychelle, mychelleamaral (hub pops.*), minha-semana-mychelle | POPs com passos/responsáveis/aprovação; rotinas, checklists por setor; planejador semanal pessoal |
| Manual de marca | manual-mychelle | Fontes, logos, posts exemplo, brindes |
| Social/conteúdo | mychelleamaral (orgânico, ig-upload) | Posts IG, Reels × estáticos, cópia de imagens em Vercel Blob |
| Outros clientes | ebook-suplementos, lpacompanhamentos, respostas-questionario, vercel-deploy, painel-gestao-deploy | E-book/quiz (Larissa), LP (Giovana Ferraz), respostas questionário (Danilo), painel BI/comercial Ferraz, painel de gestão MedSales |
