# Mapa Vercel — grupo aladim-althara-patricia-giovana

Levantamento somente leitura (get_project, list_deployments, list_deployment_files, get_deployment_file_contents) em 2026-12-01. Time `team_ZN3AXBTYQYh8bxRNqcl744Hd`.

**Método de leitura:**
- A ferramenta `get_deployment_file_contents` devolve só os primeiros ~2 KB de cada arquivo. Por isso, as telas HTML/JS também foram baixadas inteiras por GET anônimo (`curl`, sem cookies, sem chamar /api, sem login) do domínio de produção. Delas extraí títulos, abas, labels, botões, opções e nomes de tabelas/ações com grep.
- Cada tela está marcada como **[inteira]** (arquivo completo obtido) ou **[parcial]** (só o cabeçalho, via ferramenta).
- Arquivos de dados não foram baixados.
- Onde algo foi deduzido, está marcado como "(inferido)".

**Comum a todos:** nenhum projeto tem repositório Git ligado. Todos foram publicados pela CLI pelo usuário `brunalais677-8631`, então todos têm árvore de arquivos. Todos têm SSO Vercel em `all_except_custom_domains`, sem proteção por senha; os domínios customizados ficam públicos. O Supabase `srby` (srbyokhmxirwxghbwauu, compartilhado e multi-cliente com RLS `meu_cliente_id()`) é usado por todos os apps com backend, menos o da Giovana, que usa Google Apps Script/Sheets. Nenhum projeto usa o Supabase xgyv (Pinhabel).

---

## DR. ALADIM FREITAS (ginecologista/obstetra, endometriose, Americana/SP)

### 1. preconsulta-aladim
- **Cliente:** Dr. Aladim Freitas · **Domínios:** preconsulta.draladimfreitas.com.br, preconsulta-aladim.vercel.app · **Último deploy:** 2026-11-05 (dpl_2CtVz6wqSF9aWZ7UXjXkaMfc7dVb) · **Tipo:** HTML estático + JS (sem build)
- **Backend:** Supabase srby (supabase-js; RPC pública `preconsulta_config_aladim()`; grava em `preconsulta_respostas` com cliente fixo "Dr. Aladim Freitas"; upload de arquivos no Supabase Storage).
- **Propósito:** questionário de pré-consulta que a paciente preenche antes da consulta. **Área:** Pré-consulta/anamnese.
- **Telas/arquivos:**
  - `index.html` **[inteira]**: formulário em etapas (wizard), com tipografia EB Garamond/Poppins e `noindex`.
    - Rascunho salvo no `localStorage`, com botões "Continuar preenchendo / Começar do zero / Voltar" e a tela final "Recebemos as suas respostas".
    - Gravação via REST (`rest/v1/preconsulta_respostas`), RPC `rpc/preconsulta_config_aladim` e upload em `storage/v1/object`.
    - Seções padrão: Motivo da consulta, Expectativas, Dor, Ciclo menstrual, Gestação, Histórico obstétrico, Saúde, Medicamentos, Cirurgias, Alergias, Exames para a consulta (upload).
    - Etapa "Sobre você": nome completo, CPF (com máscara), WhatsApp.
    - "Motivo da consulta" (checkbox obrigatório, várias opções): rotina/preventivo, suspeita ou diagnóstico de endometriose, cólica/dor pélvica, alterações menstruais, dificuldade para engravidar, pré-natal, mioma/cisto/achado em exame, avaliação para cirurgia, "Outro" (abre um campo condicional).
    - Específico do Aladim: telas de "caminho" depois do cadastro e envio avulso de exames por upload.
  - `shared/form-render.js` (~83 KB) **[inteira]**: motor que monta o formulário a partir de JSON.
    - Tipos de campo: text, cpf, tel, textarea, data, checkbox (com opções "exclusivas" e condicional compartilhada), radio com rótulo, radio dentro de condicional, arquivos (upload).
    - Validação de checkbox obrigatório. Campo condicional escondido não entra no envio.
    - Tudo é montado com `createElement`; o texto digitado pela paciente nunca vira HTML.
  - `perguntas-padrao.json` (~11 KB): perguntas de fallback, usadas se o banco falhar. As perguntas reais vêm de `preconsulta_config.dados` (jsonb), editável no painel de respostas.
  - `vercel.json`: headers de segurança.
- **Cópia/variação:** cópia do pré-consulta da Dra. Larissa Bianca (mesmo motor), que deriva do da Dra. Mychelle. Mudam o cliente fixo, as perguntas, o visual e as telas de caminho e envio de exames.
- **Riscos:**
  - Chave publishable/anon do Supabase srby está no JS (é pública por design; a segurança depende do RLS e da RPC).
  - Formulário público sem login, que coleta CPF e dados de saúde e recebe upload de exames. É preciso confirmar que a policy de INSERT/Storage não permite leitura anônima.

### 2. respostas-preconsulta-aladim
- **Cliente:** Dr. Aladim Freitas · **Domínios:** respostaspreconsulta.draladimfreitas.com.br, respostas-preconsulta-aladim.vercel.app · **Último deploy:** 2026-11-04 (dpl_A5LUcepMio2B69g3aBwuqvrTDvrN) · **Tipo:** HTML estático (~113 KB) + supabase-js 2.45.4 via CDN
- **Backend:** Supabase srby (Auth + tabela `preconsulta_respostas`, cliente Aladim; editor de `preconsulta_config`).
- **Propósito:** painel interno para a clínica ler as respostas da pré-consulta e editar as perguntas. **Área:** Pré-consulta/anamnese.
- **Telas/arquivos:**
  - `index.html` **[inteira]**:
    - Login (Supabase Auth, com botão de mostrar senha via `shared/password-toggle.js`, o mesmo do Painel de Operação).
    - Lista "Todas as respostas", com busca e filtros, e marcação de lida/não lida ("Marcar como não lida").
    - Ficha da resposta, com "Salvar como PDF" (impressão com aviso de "Documento sob sigilo médico") e link "Ver questionário".
    - **Editar perguntas**: cartões editáveis (pergunta + opções), "+ Adicionar pergunta", "Desfazer tudo" e "Salvar alterações". A alteração muda o questionário na hora, gravando em `preconsulta_config`.
    - Há menção a CSV/WhatsApp no código (export ou contato; inferido).
- **Cópia/variação:** cópia do painel de respostas da Dra. Larissa Bianca.
- **Riscos:** dados de saúde e CPF exibidos; a segurança depende só do RLS. A conta de login é provavelmente única da clínica (inferido).

### 3. social-aladim
- **Cliente:** Dr. Aladim Freitas · **Domínios:** socialmedia.draladimfreitas.com.br, social-aladim.vercel.app · **Último deploy:** 2026-10-26 (dpl_3mWCpT8kgrm5XBjyKCzHThowp1yb) · **Tipo:** Next.js (App Router, Tailwind, `proxy.ts` como middleware, vitest)
- **Backend:**
  - Supabase via PostgREST, com URL e publishable key vindas de env (`NEXT_PUBLIC_SUPABASE_URL`). Provavelmente é o srby, "mesmo padrão do painel-metas" (inferido).
  - Tabelas `social_pecas` (documento jsonb `dados` + `coluna_id`), `social_colunas` (titulo, ordem, eh_feed, rotulo_acao, escopo, visivel_cliente), `social_config`, `social_tags`.
  - Supabase Storage para capas e criativos.
- **Propósito:** painel de produção de conteúdo das redes sociais (kanban de peças). **Área:** Social/conteúdo.
- **Leitura:** **[parcial]**. As páginas exigem login (o GET em `/` redireciona para `/login`). Li o código-fonte .tsx/.ts pela ferramenta: arquivos pequenos inteiros (roteiro.ts, layout.tsx), os demais só o cabeçalho.
- **Telas/arquivos:**
  - `/login` (`login/page.tsx`, `login-form.tsx`): login Supabase Auth. O middleware `proxy.ts` manda quem não tem sessão para /login. A separação entre clientes é feita pelo RLS `meu_cliente_id()`, sem cliente_id no código.
  - `/` (`page.tsx` → `app-social.tsx`), com quatro abas:
    - **Board** (`board.tsx`, `coluna.tsx`, `card-front.tsx`, `card-modal.tsx`):
      - Colunas configuráveis: criar, renomear, ordenar, excluir; escopo; flag "é feed"; rótulo de ação; visível para o cliente.
      - Cards de peça com tipo Estático/Vídeo/Reels/Carrossel.
      - Etiquetas fixas Feed/Stories/Campanha/Urgente e tags livres com paleta de cores (`tag-bar.tsx`).
      - Data de publicação, persona vinculada, capa (upload e remoção, `storage-capas.ts`), upload de criativos (`upload-criativos.tsx`).
    - **Reels** (`reels.tsx`, `lib/roteiro.ts`): roteiro de reels com contagem de palavras, tempo de fala estimado a 2,5 palavras/s e limite de legenda de 2.200 caracteres do Instagram.
    - **Calendário** (`calendario.tsx`, `lib/calendario.ts`): visão mensal das peças por data de publicação.
    - **Personas** (`personas.tsx`): personas do público ("quem o Dr. quer alcançar", desejos, conteúdo que conversa com ela).
      - Contagem de reels e estáticos ligados a cada persona.
      - Botão que cria cards na coluna "Ideias" a partir das sugestões de temas (uma linha por card).
  - Busca global (`busca.tsx`, `lib/busca.ts`), ordenação (`ordenar.ts`), toasts.
  - API (Route Handlers): `api/colunas` (GET/POST) e `[id]` (PATCH/DELETE), `api/pecas` e `[id]`, `api/tags` e `[id]`, `api/config`.
- **Cópia/variação:** mesmo código do social-patricia (veja o item 11) e provavelmente de outros "social-*".
- **Riscos:**
  - A publicação incluiu `tsconfig.tsbuildinfo` (lixo de build, sem segredo).
  - Sem chave no código-fonte (vem de env).
  - Há um "visível_cliente" por coluna, então o próprio cliente provavelmente acessa (inferido).

### 4. aladim-operacao
- **Cliente:** Dr. Aladim Freitas · **Domínios:** aladim-operacao.vercel.app · **Último deploy:** 2026-10-25 (dpl_9xpt8uG3qzWGgcnxuPqAkTHZHhnX) · **Tipo:** HTML estático (2 arquivos)
- **Backend:** nenhum.
- **Propósito:** **só redireciona** (meta refresh + redirect 307 no `vercel.json`) para `https://operacao.draladimfreitas.com.br/`. É o endereço antigo do painel, que mudou de endereço. **Área:** Operação (legado).
- **Telas:** `index.html`, uma página "Painel mudou de endereço".
- **Riscos:** nenhum. Projeto candidato a arquivamento.

### 5. aladim-painel-operacao
- **Cliente:** Dr. Aladim Freitas · **Domínios:** operacao.draladimfreitas.com.br, aladim-painel-operacao.vercel.app · **Último deploy:** 2026-10-25 (dpl_FKcno5tFKhwz2cEpmj1kyj2vBi9Q) · **Tipo:** HTML estático multi-página + JS compartilhado (sem build; `deploy.sh` próprio)
- **Backend:**
  - Supabase srby, que substituiu o Apps Script/planilhas.
  - Supabase Auth com **conta única da clínica** (`signInWithPassword`) mais **seleção do nome da operadora** (Decisão H). O nome vai no campo `operador` de cada escrita; o mapa operadora→consultora fica em `operacao_config`.
  - Fechamento de Protocolo grava em `vendas_servicos`, que alimenta metas e comissões do painel-metas (Decisão I).
- **Propósito:** painel operacional e financeiro da clínica (agenda, orçamentos, exames, vendas, entradas/saídas, resumo financeiro). **Área:** Operação/agenda + Financeiro + Comercial.
- **Tabelas Supabase usadas** (de `operacao.js`):
  - Pacientes e cadastros: `cadastro_pacientes`, `beneficiarios`, `catalogos`, `catalogo_categorias_despesa`, `catalogo_subcategorias_despesa`, `despesas_fixas`.
  - Agenda e serviços: `consultas`, `operacao_agenda_procedimentos`, `operacao_orcamentos`, `operacao_fechamentos`, `fechamento_cirurgia`, `operacao_saldo_servicos`, `operacao_venda_produtos`.
  - Financeiro e metas: `operacao_entradas`, `operacao_saidas`, `vendas_servicos`.
  - Exames: `operacao_laboratorio`, `operacao_exames_devolutivas`.
  - Configuração e trilha: `operacao_config`, `operacao_configuracoes`, `operacao_auditoria` (trilha de auditoria).
  - Integração com a pré-consulta: lê `preconsulta_respostas` e `preconsulta_config`.
- **Telas/arquivos** (todas **[inteira]**):
  - `index.html` (**Gestão Operacional** / Painel Central):
    - Login (conta da clínica) e escolha da operadora; menu de acesso às telas.
    - **Configurações (engrenagem)** para editar as listas: Operadoras, Acompanhamentos, Protocolos, Procedimentos, Cirurgias, Tipos de consulta, Tipos de atendimento, Exames Lab, Locais Lab, Profissionais, Produtos, Formas de pagamento, Categorias de despesa.
    - **Regras financeiras**, como o dia de corte do cartão e taxas de antecipação.
  - `form-dashboard.html` (**Painel Central**, "Visão consolidada por tipo de serviço"):
    - Abas Consultas / Acompanhamentos / Protocolos / Cirurgias / Produtos / Avulsos.
    - KPIs **Total Faturado / Já Recebido / Saldo em Aberto**.
    - Filtros: status de pagamento (com saldo em aberto, quitado, nada pago) e de serviço (fechado, em andamento, perdido, cancelado), tipo, paciente/ID.
    - **Ficha completa** da paciente e busca de paciente.
    - Alertas "Orçamentos fechados sem fechamento criado → Ver e resolver", "Serviços com pagamento acima do valor (excesso de pagamento)" e "Reconciliar fechamentos".
  - `form-nova-consulta.html` (**Novo agendamento**):
    - Paciente (autocomplete ou "Cadastrar nova paciente"), data do agendamento e data da consulta.
    - Tipo: Consulta / Acompanhamento / Protocolo / Cirurgia. O tipo de atendimento depende do tipo escolhido.
    - Procedimento e acompanhamento vinculado.
    - Reserva de pagamento: reserva paga / em aberto / pagamento total.
    - Nota fiscal (sim/não) e status da NF (pendente/emitida).
    - Valor total pago e várias formas de pagamento. Com reserva ou pagamento, o lançamento vai para o financeiro.
  - `form-orcamento.html` (**Orçamentos**):
    - Paciente e tipo (Acompanhamento / Protocolo / Cirurgia / Procedimento avulso), tipo de atendimento.
    - Tempo previsto (meses), número de sessões, data, valor, observações.
    - Status: proposta em aberto / fechado / perdido.
  - `form-orcamentos-abertos.html`: lista em abas Em aberto / Fechados / Perdidos / Cancelados, com busca e recarregar.
  - `form-laboratorio.html` (**Exames das pacientes**):
    - Filtro de origem (pré-consulta e acompanhamento / só pré-consulta / só acompanhamento): lê os exames enviados no formulário de pré-consulta.
    - KPIs total / pendentes / feitos.
    - **Dar devolutiva** à paciente: texto, salvar, "Salvar e enviar no WhatsApp" (link wa.me) ou "Voltar para pendente". Grava em `operacao_exames_devolutivas`.
  - `form-venda-produto.html` (**Venda de Produto**, Avozon e outros avulsos): paciente, produto, data, valor total, formas de pagamento. Gera o código VP####.
  - `form-entradas.html` (**Registrar entrada**): paciente, **serviços a quitar** (abate o saldo do serviço), data, nota fiscal (emitida / a emitir / não se aplica), várias formas de pagamento.
  - `form-historico-entradas.html`:
    - Visões **Fechamentos** e **Fluxo de caixa**.
    - Busca, filtro por tipo (consultas, acompanhamentos, protocolos, cirurgias, produtos) e por forma de pagamento.
    - Editar e excluir lançamentos.
  - `form-saidas.html` (**Registrar despesa**):
    - Despesa fixa pré-cadastrada ou manual; beneficiário (combobox).
    - Mês de competência, data de pagamento, vencimento, categoria e subcategoria, valor.
    - Forma de pagamento e **parcelas**, com a pergunta "essa compra cai na fatura desse mês?" (usa o dia de corte do cartão).
    - Bloco de **antecipação de recebíveis**: data, valor antecipado, custo da antecipação.
  - `form-historico-saidas.html`:
    - Visões **Fluxo de caixa** e **Competência**.
    - Busca, forma de pagamento, status (pendentes de confirmação / confirmadas). Editar e excluir.
  - `form-despesas-fixas.html` (**Nova despesa fixa**):
    - Beneficiário, valor previsto, categoria/subcategoria, forma de pagamento.
    - Recorrência semanal/mensal/semestral/anual, com dia do mês ou dia da semana, e descrição.
    - Lista das despesas cadastradas.
  - `form-resumo-financeiro.html` (**Resumo Financeiro**):
    - Filtros de período.
    - Entradas com visão Faturamento × Fluxo de caixa (tabela data / paciente / origem / valor) e saídas (descrição / subcategoria / valor). Resultado do período.
  - `form-manual.html` (**Manual Operacional**), com índice:
    - Visão geral; login e sessão; como agendar.
    - Quando a paciente fecha na hora / vai pensar / decide depois.
    - Agenda; exames; entradas; saídas; históricos (editar/excluir); cadastrar paciente; engrenagem (listas suspensas); FAQ.
  - Bibliotecas em `shared/`:
    - `operacao.js` (~187 KB publicado) **[inteira]**: camada de dados Supabase (`Op.callApi(acao, dados)` com CRUD), autocomplete de pacientes com fuzzy matching, sessão da operadora, formatação, lógica de parcelas e antecipação, saldo de serviços.
    - `catalogo-despesas.js`: catálogo fixo de categorias e subcategorias de despesa, como "Pessoas, folha e benefícios" (salários, comissões, FGTS, INSS…) e "Impostos" (Simples, ISS, IRPJ…).
    - Componentes de UI: `beneficiario-combobox.js`, `searchable-select.js`, `date-picker`, `date-filter.js`, `month-filter.js`, `password-toggle.js`, fontes locais.
  - `deploy.sh`: script de deploy com nome do projeto fixo e confirmação. Foi criado depois que um `vercel --prod` sobrescreveu o site do Dr. Rodrigo Pinhabel, em 2026-06-14.
- **Cópia/variação:** "clone do painel da Dra. Mychelle, 2026-10-25" (dito no cabeçalho do `operacao.js`), que por sua vez se inspira no painel-controle do Pinhabel. Mudam o cliente, a marca (navy/dourado) e o produto Avozon.
- **Riscos:**
  - Conta única compartilhada entre as operadoras: a "operadora" é só um nome escolhido, sem autenticação individual.
  - Chave publishable do srby no front (por design).
  - `deploy.sh` foi publicado junto (não é segredo; expõe só o processo interno).

### 6. dr-aladim-freitas
- **Cliente:** Dr. Aladim Freitas · **Domínios:** dr-aladim-freitas.vercel.app (sem domínio próprio) · **Último deploy:** 2026-04-24 (dpl_7N5YtVZqqSm1a8Ug3aYRCoqFBhVh) · **Tipo:** HTML estático
- **Backend:** nenhum (Font Awesome e Google Fonts; CTA de WhatsApp, inferido pela cor verde do WhatsApp).
- **Propósito:** landing page institucional "Especialista em Endometriose — Americana/SP" e página de links (link-in-bio). **Área:** Site/LP.
- **Telas/arquivos:**
  - `index.html` **[inteira]**: LP com as seções:
    - "Você se identifica com…" (dores) e "Você não está sozinha. E sua dor não é normal."
    - Apresentação do Dr.
    - "Cuidado especializado em": Endometriose, Cirurgia Minimamente Invasiva, Pré-natal de Alto Risco, Distúrbios Menstruais/SOP, Miomatose Uterina, Saúde da Mulher.
    - Passo a passo ("Agende pelo WhatsApp → Consulta Detalhada → Tratamento Personalizado"), Condições tratadas e FAQ.
    - CTAs: 6 links wa.me, Instagram e telefone da clínica.
  - `links.html` **[inteira]**: página de links (bio) com WhatsApp, site, Google (Maps/avaliações) e telefone.
  - `hostinger-links/index.html` + foto: versão da página de links para hospedar na Hostinger.
  - Imagens: fotos do médico, imagens geradas com Gemini, `referencia-marcosportes.png` (referência de outro site), `v2-hero.png`.
- **Riscos (higiene):**
  - O deploy publicou arquivos de desenvolvimento: `.claude/settings.local.json` (só permissões de `vercel ls/deploy`, sem segredo), `.claude/launch.json`, `.playwright-mcp/*.log` e `*.yml` (snapshots de testes de browser) e prints de referência de terceiros.
  - Sem dado de paciente.

---

## ALTHARA CLINIC (Dra. Thainara Paulucci — nutrologia, longevidade e emagrecimento, inferido pelas perguntas)

### 7. popkommo-althara
- **Cliente:** Althara Clinic · **Domínios:** popkommo.altharaclinic.com.br, popkommo-althara.vercel.app · **Último deploy:** 2026-11-03 (dpl_5ubiEf1GBGY5GEdFAPinAkKFDi7M) · **Tipo:** HTML estático (~70 KB) + 14 prints
- **Backend:** nenhum (estático; o Kommo é só o assunto do manual, não há integração).
- **Propósito:** **"Manual do Kommo"**, um POP de uso do CRM Kommo para o time comercial. **Área:** POPs/rotinas (Comercial/CRM).
- **Telas/arquivos:**
  - `index.html` **[inteira]**: manual com menu lateral e caixas de "dica" e "atenção". Seções:
    - **Comece aqui**: entrar no Kommo, conhecer a tela (tabela "menu → para que serve"), Kommo no celular.
    - **O caminho do paciente**: 3 funis (Comercial, Negociação, Acompanhamentos), com tabelas "etapa / o que significa / o que fazer" para cada um.
    - **Atendimento**: assumir conversa do robô, responder no chat, mensagens prontas, enviar foto/arquivo/áudio, fechar conversa.
    - **O card do paciente**: abrir o card, preencher profissional e data da consulta, mudar de etapa, passar para outro funil, registrar nota, marcar como perdido, conversa que não é de paciente.
    - **Tarefas e agenda**: criar, ver as do dia, concluir.
    - **Encontrar pacientes**: buscar, filtrar o funil.
    - **Dia a dia**: início do turno, ao longo do dia, problemas comuns, glossário.
  - Os prints (`prints/*.jpg`) ilustram cada passo.
- **Riscos:**
  - Público, mas `noindex`.
  - Os prints do Kommo podem mostrar nomes ou telefones de leads reais. **Não verificado**: são imagens e não foram abertas.

### 8. preconsulta-althara
- **Cliente:** Althara Clinic · **Domínios:** preconsulta.altharaclinic.com.br, preconsulta-althara.vercel.app · **Último deploy:** 2026-10-29 (dpl_13Rs1twTFAUMRVsqqvU3DDjU7Ld7) · **Tipo:** HTML estático + JS
- **Backend:** Supabase srby (RPC `preconsulta_config_althara()`, tabela `preconsulta_respostas` com cliente fixo "Althara Clinic", Storage). O comentário avisa que, sem o cliente fixo, as respostas cairiam no default da tabela, que é a Dra. Mychelle.
- **Propósito:** questionário de pré-consulta. **Área:** Pré-consulta/anamnese.
- **Telas/arquivos:**
  - `index.html` **[inteira]**: wizard com rascunho local e tela de "Recebemos as suas respostas".
    - Seções padrão: dados pessoais (nome, CPF, WhatsApp), Motivo da consulta, Expectativas, Saúde, Medicamentos e suplementos, Alergias e restrições, Alimentação, Sintomas, Atividade física, Arquivos para a consulta (upload).
    - Opções de motivo: prevenção/saúde/longevidade, emagrecimento ou ganho de peso, composição corporal, cansaço/falta de disposição, sintomas digestivos, entre outras.
  - `shared/form-render.js`: mesmo motor do Aladim, sem as telas de caminho e o envio avulso de exames.
  - `perguntas-padrao.json` (~12 KB): fallback das perguntas.
  - `logo-althara.svg`.
- **Cópia/variação:** cópia do pré-consulta da Dra. Larissa Bianca. É irmão do preconsulta-aladim; mudam a marca (Bodoni Moda/Jost, marrom/dourado) e as perguntas.
- **Riscos:**
  - Mesmos do preconsulta-aladim: formulário público com CPF e saúde, e chave publishable no JS.
  - Risco extra de configuração: o `cliente` default da tabela é o de outra cliente (Mychelle).

### 9. respostas-preconsulta-althara
- **Cliente:** Althara Clinic · **Domínios:** respostaspreconsulta.altharaclinic.com.br, respostaspreconsultas.altharaclinic.com.br, respostas-preconsulta-althara.vercel.app · **Último deploy:** 2026-10-29 (dpl_C1jktFyeEuYf7s4gpYuKxTuYLQrP) · **Tipo:** HTML estático (~110 KB)
- **Backend:** Supabase srby (Auth + `preconsulta_respostas` da Althara + editor de `preconsulta_config`).
- **Propósito:** painel interno de leitura das respostas e edição das perguntas. **Área:** Pré-consulta/anamnese.
- **Telas:** `index.html` **[inteira]**: idêntico ao do Aladim.
  - Login.
  - "Todas as respostas", com busca e filtros, e marcar como não lida.
  - Ficha com "Salvar como PDF" (aviso de sigilo médico).
  - Editar perguntas: adicionar, desfazer, salvar.
- **Cópia/variação:** cópia do painel da Dra. Larissa Bianca, irmão do respostas-preconsulta-aladim.
- **Riscos:** dados de saúde atrás de login único; a segurança depende do RLS.

### 10. scripts-althara
- **Cliente:** Althara Clinic · **Domínios:** scripts.altharaclinic.com.br, scripts-althara.vercel.app · **Último deploy:** 2026-10-29 (dpl_4xpAa7QHSZ6vNJhaXoAr3d3J14F1) · **Tipo:** HTML estático + `app.js` (~85 KB), supabase-js via CDN
- **Backend:**
  - Supabase srby, com 3 tabelas multi-cliente: `scripts_profissionais`, `scripts_categorias`, `scripts_videos`.
  - Isolamento por RLS e default `meu_cliente_id()`; nenhum cliente_id vai no payload e não há service key.
  - **Login obrigatório** (conta única).
- **Propósito:** **"Scripts do Comercial"**, uma biblioteca de scripts de venda e atendimento organizada por profissional e categoria, com vídeos. **Área:** Scripts de venda.
- **Telas/arquivos:**
  - `index.html` + `app.js` **[inteira]** ("Time Comercial · Scripts e Cadências"):
    - Login.
    - Filtros por **Profissional** e **Tipo de consulta**, com busca de scripts.
    - **Categorias** ("bloco de scripts", ex.: Contato Inicial): nome e objetivo ("quando e por que esse bloco é usado").
    - **Mensagens** (variações de abordagem por objetivo):
      - Texto e critério "quando dar preferência".
      - **Variáveis entre chaves**, com o passo "Personalizar antes de copiar", pré-visualização e botão **Copiar**.
    - **Vídeos** ("material para mandar na conversa"): assunto, link (YouTube/Drive/Vimeo), sugestão de uso e tipo de consulta vinculado.
    - **Profissionais**: cadastrar (nome e tipos de consulta), gerenciar (editar/remover). Cada profissional tem seus próprios scripts.
  - Segundo o código, os dados da Althara começaram vazios.
- **Cópia/variação:** cópia do app de scripts da Dra. Larissa.
- **Riscos:** chave publishable no JS (por design) e conta única compartilhada.

---

## DRA. PATRICIA (LIMA) JUNQUEIRA (obstetrícia/maternidade — marca "Gestar & Fluir")

### 11. social-patricia
- **Cliente:** Dra. Patricia Junqueira · **Domínios:** social-patricia.vercel.app (sem domínio próprio) · **Último deploy:** 2026-10-28 (dpl_423VFuKqvFitdiuervVLDyHtJjWt) · **Tipo:** Next.js (framework `nextjs` no projeto)
- **Backend:** igual ao social-aladim (Supabase via env com RLS `meu_cliente_id()`, tabelas `social_*`, Storage).
- **Propósito:** painel de produção de conteúdo ("Produção de conteúdo: copy, gravação, edição, aprovação e publicação"). **Área:** Social/conteúdo.
- **Telas/arquivos** **[parcial]**: as mesmas do item 3 (login; Board/Reels/Calendário/Personas; busca; upload de criativos; capas; API colunas/peças/tags/config). As páginas exigem login (`/` redireciona para `/login`); o código-fonte foi lido pela ferramenta, que corta em ~2 KB.
- **Cópia/variação:** **mesmo código do social-aladim**. Diferenças:
  - Identidade visual da Dra. Patricia: bordô, Cormorant Garamond e Poppins.
  - Novo componente `seletor-data.tsx`, um date picker próprio no lugar do nativo para a data de publicação.
  - Ajustes em `api/colunas/[id]`, `api/tags`, `board`, `card-modal`, `reels`, `calendario`, `tipos-social`.
- **Riscos:** sem domínio próprio; mesmos pontos do item 3.

### 12. manual-patricia-junqueira
- **Cliente:** Dra. Patricia Junqueira · **Domínios:** manual-patricia-junqueira.vercel.app · **Último deploy:** 2026-08-10 (dpl_7mn6et3Kuiq46yxuxDFrU49gidNp) · **Tipo:** HTML estático (~95 KB) + imagens
- **Backend:** nenhum.
- **Propósito:** **"Manual da Marca — Dra. Patricia Lima Junqueira · Gestar & Fluir"**. **Área:** Manual de marca.
- **Telas/arquivos:**
  - `index.html` **[inteira]**:
    - Seções: Quem somos, Propósito, Público-alvo, Rebranding, Identidade visual, Regras de uso (área de respiro, tamanho mínimo, pode/não pode), Paleta (principais/apoio), Sistema e escala tipográfica.
    - Como falamos: personalidade, frases-chave, diretrizes de escrita faça/evite.
    - Linguagem visual e diretrizes fotográficas; exemplos de uso (pilares Educar / Acolher / Autoridade).
    - Materiais físicos, boas práticas e frases sugeridas para brindes.
    - Paleta (bordô, rosado/mauve, dourado, areia) e tipografia (Cormorant Garamond, Jost, Poppins).
    - Versões de logo (bordô, branco, símbolo).
    - Exemplos de posts (`posts/1..10.png`).
    - Seção de **brindes** para pacientes gestantes: álbum, babador, bolsa térmica, caixa, caixa com xícara, escova/pente, garrafa térmica, kit enxoval, urso prendedor, xícara e pires.
- **Riscos:** nenhum (conteúdo de marca, público).

---

## GIOVANA → **Dra. Giovana Ferraz — Espaço Ferraz** (cliente identificada; domínios `*.espacoferraz.com.br`; foco em infecções de repetição, como candidíase, conforme o manual e os templates)

### 13. painel-acompanhamento-giovana
- **Cliente:** Dra. Giovana Ferraz (Espaço Ferraz) · **Domínios:** planosdeacompanhamento.espacoferraz.com.br, painel-acompanhamento-giovana.vercel.app · **Último deploy:** 2026-06-21 (dpl_793nrgHH6sR1gBsWGKP2qJKEozg4) · **Tipo:** HTML estático multi-página + JS compartilhado
- **Backend:**
  - **Google Apps Script + planilha** ("Fase 2 ligada — chamadas vão pra planilha real"; `USE_MOCK: false`).
  - `SCRIPT_URL` e `SCRIPT_KEY` ficam fixos no `shared/acompanhamento.js`.
  - Sessão da equipe em `localStorage` com validade de 15 dias.
  - Chart.js via CDN.
- **Propósito:** programas de acompanhamento de pacientes com diário clínico de sintomas (vários tipos de doença). **Área:** Acompanhamento de paciente.
- **Telas/arquivos:**
- **Ações da API** (Apps Script, via `callApi`):
  - Programas: listarProgramas, getPrograma, criarPrograma, encerrarPrograma, removerProgramaCompleto, contagemPrograma.
  - Pacientes e anamnese: getPaciente, cadastrarPacienteGeral, completarAnamnesePaciente.
  - Diário e consultas: registrarCheckinDiario, registrarCrise, registrarEvento, novaConsulta, criarAnotacaoDra, atualizarPlano, criarModeloPlano.
  - Doenças e blocos: getDoenca, criarDoenca, atualizarDoenca, atualizarTemplateDoenca, removerDoenca, criarBloco, atualizarBloco, atualizarItensBloco, removerBloco.
  - Operadores e exportação: criarOperador, removerOperador, exportarDadosAnaliticos.
- **Telas** (todas **[inteira]**):
  - `index.html` (**Programas ativos**):
    - Login da equipe.
    - **Primeiro acesso: "Criar minha conta"**: o operador cria a própria conta (é preciso confirmar como isso é restringido).
    - Lista dos programas ativos.
  - `form-novo-programa.html` (**Novo programa de acompanhamento**):
    - Dados cadastrais: paciente (ou cadastrar nova), WhatsApp, infecção acompanhada, início, duração em meses.
    - **Histórico da doença**: há quanto tempo convive, episódios nos últimos 12 meses, já fez cultura (sim/não/não sei), observações.
    - **Principais queixas** (lista) e resumo clínico.
    - **Tratamentos já tentados**: número de tentativas e resultado geral (melhora temporária / sem melhora / piorou).
    - **Saúde geral e predisponentes**.
    - **Estilo de vida**: estresse de 1 a 5, sono, atividade física semanal, açúcar, álcool, água em litros por dia.
    - **Hábitos íntimos**: ducha vaginal, protetor diário, tipo de roupa íntima, sabonete/produto íntimo.
  - `programa.html` (**Programa**):
    - Cabeçalho com barra de progresso.
    - **Linha do tempo** e **Crises**.
    - **Plano da paciente** (editável).
    - **Anotações clínicas privadas** ("+ Anotar").
    - **Anamnese**.
    - **Consultas**: nova consulta com data e profissional (Nutricionista / Ginecologista / Psicóloga).
  - `config.html` (**Configurações**), em abas:
    - **Infecções acompanhadas** (templates por doença), com sub-listas editáveis: sintomas do check-in, gatilhos de crise, eventos pontuais, predisponentes, tratamentos prévios, blocos extras. Nova doença a partir de outra ou vazia; excluir.
    - **Operadores**: nome, senha, flag Admin.
    - **Exportar dados**: "Gerar planilha analítica agora".
  - `p.html` (**Meu diário · Dra. Giovana Ferraz**): **tela da paciente**, mobile.
    - Abas **Hoje** (check-in diário de sintomas), **Crise**, **Eventos**, **Progresso** (gráficos Chart.js) e **Meu plano**.
    - Acesso por **token na URL (`?t=`)**, sem senha.
  - `data/mock.js` **[parcial; arquivo de dados, não baixado]**: store em memória para o modo offline (v2, "diário clínico multi-doença"). Templates padrão, por exemplo **Candidíase de repetição** (recorrência maior que 4 episódios/ano):
    - Sintomas com intensidade leve/moderada/intensa ou sim/não: coceira, ardência, corrimento, ardência ao urinar, desconforto pélvico, dor na relação.
    - Gatilhos: antibiótico, estresse, açúcar, álcool, proximidade da menstruação, relação sexual, viagem, roupa molhada, produto novo, não seguir o protocolo.
    - Eventos: menstruação, antibiótico, relação, troca…
  - `shared/acompanhamento.js`: espelho do `operacao.js`, com `callApi`, sessão e helpers. `shared/acompanhamento.css`, `form-style.css`, `password-toggle.js`.
- **Cópia/variação:** a arquitetura espelha o painel de operação (Op/callApi) da época do Apps Script. É um produto próprio (não é cópia de outro cliente deste grupo).
- **Riscos:**
  - **A chave do Apps Script (SCRIPT_KEY) e a URL do Web App estão no JS público.** Qualquer pessoa pode chamar a API da planilha que guarda o diário clínico das pacientes. Isso é dado sensível de saúde.
  - A página da paciente (`p.html`) é acessada só pelo token `?t=` no link, sem login: o token é a única proteção. Confirmado no código.
  - A tela de login tem "Primeiro acesso / Criar minha conta": é preciso verificar se qualquer pessoa consegue se cadastrar como operador.
  - O sistema registra dados íntimos e de saúde (hábitos íntimos, infecções, crises).
  - Sem RLS: a autorização depende da lógica do Apps Script.

### 14. manual-da-marca-giovana
- **Cliente:** Dra. Giovana Ferraz (Espaço Ferraz) · **Domínios:** manualgiovana.espacoferraz.com.br, manual-da-marca-giovana.vercel.app · **Último deploy:** 2026-06-19 (dpl_6Ec9EMuquJJpnM5n1BzX8rAtg6wt) · **Tipo:** HTML estático (~92 KB) + imagens
- **Backend:** nenhum.
- **Propósito:** **"Manual da marca — Dra. Giovana Ferraz"**. **Área:** Manual de marca.
- **Telas/arquivos:**
  - `index.html` **[inteira]**:
    - Seções: Rebranding (o que mudou), Quem somos, Propósito, Público-alvo, Identidade visual e regras de uso, Paleta, Sistema tipográfico.
    - Como falamos: personalidade, frases-chave, faça/evite.
    - Linguagem visual e fotográfica; exemplos de uso (incluindo "Infecções que vivem voltando").
    - Personalizados/brindes, regras de aplicação física, frases para brindes.
    - Paleta (bordô, rose, dourado, nude, marfim) e tipografia (Playfair Display, Cormorant Garamond, Montserrat).
    - Logo antiga vs. nova e monograma.
    - Ensaios fotográficos, criativos de exemplo, presentes/brindes (`presente-01..04`) e site antes/depois.
    - Referências visuais (5 capturas de tela).
- **Cópia/variação:** mesma estrutura do manual da Patricia (template de manual de marca da agência).
- **Riscos:** nenhum relevante.

---

## Tabela "Funcionalidades por área"

| Área | Projetos | Principais funcionalidades |
|---|---|---|
| Pré-consulta/anamnese | preconsulta-aladim, preconsulta-althara, respostas-preconsulta-aladim, respostas-preconsulta-althara | Wizard público configurável por JSON (dados pessoais com CPF/WhatsApp, motivo, perguntas condicionais, textarea/data/tel, upload de exames no Storage); perguntas editáveis por cliente (`preconsulta_config` + RPC por cliente); painel com login para ler as respostas; fallback local de perguntas; motor `form-render.js` comum (origem: Larissa Bianca/Mychelle) |
| Operação/agenda | aladim-painel-operacao (+ aladim-operacao = redirect) | Login com conta única + seleção da operadora; agendamentos (consulta/protocolo/cirurgia/procedimento) com pagamento de reserva lançado no financeiro; exames (KPIs pendente/feito, filtros); autocomplete fuzzy de pacientes; manual operacional |
| Financeiro | aladim-painel-operacao | Entradas que quitam serviços (saldo por serviço); saídas por competência com parcelas, fatura do cartão (dia de corte) e antecipação de recebíveis (taxa); despesas fixas recorrentes; históricos (fluxo de caixa × competência × fechamentos) com edição; resumo (faturamento × caixa); dashboard faturado/recebido/saldo em aberto com alertas de reconciliação; NF; auditoria; metas e comissões via `vendas_servicos` |
| Comercial/CRM | aladim-painel-operacao, popkommo-althara | Orçamentos (status, várias parcelas), orçamentos em aberto, venda de produto avulso (Avozon, código VP####); manual de uso do Kommo (funil, tarefas, notas, modelos, filtros) |
| Scripts de venda | scripts-althara | Biblioteca de scripts por profissional e categoria com vídeos; login; multi-cliente por RLS |
| Acompanhamento de paciente | painel-acompanhamento-giovana | Programas por paciente com anamnese estruturada (histórico, tratamentos, estilo de vida, hábitos íntimos); templates por infecção (sintomas do check-in, gatilhos, eventos, predisponentes, blocos); diário da paciente por token (check-in de hoje, crise, eventos, progresso em gráfico, plano); linha do tempo, crises, anotações privadas, consultas multiprofissionais; operadores com flag admin; exportação de planilha analítica; backend Apps Script/Sheets |
| Social/conteúdo | social-aladim, social-patricia | Kanban de peças (estático/vídeo/reels/carrossel), colunas configuráveis e visíveis ao cliente, etiquetas e tags, calendário editorial, roteiro de reels com tempo de fala, personas que geram ideias, upload de capas e criativos, busca; Next.js + Supabase Auth/RLS |
| Manual de marca | manual-patricia-junqueira, manual-da-marca-giovana | Paleta, tipografia, logos, exemplos de posts e criativos, brindes/presentes, ensaios, site antes/depois |
| POPs/rotinas | popkommo-althara | POP ilustrado do CRM Kommo |
| Site/LP | dr-aladim-freitas | LP de endometriose (Americana/SP) + página de links (bio) + versão para a Hostinger |

## Achados de risco consolidados
1. **painel-acompanhamento-giovana:** a chave e a URL do Google Apps Script estão no JS público e dão acesso à planilha do diário clínico das pacientes. Prioridade alta.
2. **Pré-consultas (Aladim e Althara):**
   - Formulários públicos coletam CPF e dados de saúde e aceitam upload de exames.
   - A publishable key do srby está no front (esperado), mas é preciso auditar as policies de INSERT/SELECT e do Storage.
   - Na Althara, o default do campo `cliente` da tabela é outra cliente (Mychelle): se o envio perder o cliente fixo, as respostas caem na clínica errada.
3. **Contas únicas compartilhadas** (operação Aladim, respostas, scripts): não há identidade individual por usuária. A "operadora" é só um nome escolhido.
4. **Higiene de deploy:**
   - O dr-aladim-freitas publicou `.claude/`, logs do Playwright e prints de referência.
   - O painel-operacao publicou o `deploy.sh`.
   - O social-aladim publicou o `tsbuildinfo`.
   - Não foi encontrado nenhum segredo nesses arquivos.
5. **Domínios customizados ficam fora do SSO Vercel** (todos): a proteção depende do login do próprio app. Os manuais e a LP são públicos por natureza.
   - Os aliases de produção `*.vercel.app` também responderam 200 a GET anônimo (dr-aladim-freitas, manual-patricia-junqueira, social-patricia/login). Ou seja, o SSO não protege o alias de produção.
7. **painel-acompanhamento-giovana:**
   - O diário da paciente abre só com o token `?t=` na URL.
   - O login da equipe tem "Primeiro acesso / Criar minha conta" (autocadastro de operador a verificar).
6. **Não verificado:** os prints do Kommo (popkommo-althara) podem conter dados de leads ou pacientes; são imagens e não foram abertas.
