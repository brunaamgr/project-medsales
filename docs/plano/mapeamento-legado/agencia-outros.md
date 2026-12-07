# Mapeamento Vercel — grupo `agencia-outros`

Somente leitura. Ferramentas: get_project, list_deployment_files, get_deployment_file_contents (corta cada arquivo em ~2 KB) e, depois da instrução do coordenador, GET público via `curl` nos domínios de produção (sem /api, sem login, sem arquivos de dados). Supabase não foi acessado.

**Legenda de leitura:** **inteira** = HTML/JS da tela baixado por inteiro e examinado com grep (títulos, labels, botões, tabelas); **parcial** = só os primeiros ~2 KB do fonte via ferramenta e/ou lista de arquivos (é o caso das telas renderizadas por bundle Next/Vite).

**Último deploy:** em todos os 25 projetos, o `latestDeployment` do get_project era production + READY, então usei esse id (equivale ao `list_deployments target=production state=READY limit=1`). **Git:** nenhum projeto mostra repositório Git ligado. Todos os deploys foram feitos via CLI e têm árvore de arquivos.

**Proteção:** todos têm `ssoProtection: all_except_custom_domains`. Mesmo assim, as URLs `*.vercel.app` de produção responderam 200 sem login. Na prática, tudo é público, salvo o login próprio de cada app.

Backends citados: **srby** = Supabase compartilhado multi-cliente (`srbyokhmxirwxghbwauu`, tabelas `clientes` / `perfis` + função `meu_cliente_id()` + RLS por cliente). Nenhum projeto deste grupo aponta para o **xgyv** (Pinhabel).

---

## 1. painel-social — Dra. Mychelle Amaral
- **Domínios:** socialmedia.mychelleamaral.com.br, painel-social-rosy.vercel.app · **Último deploy:** 2026-11-29 · **Tipo:** Next.js (App Router) + API routes
- **Backend:** Supabase multi-cliente (env `NEXT_PUBLIC_SUPABASE_URL`, mesmo padrão `meu_cliente_id()`, provavelmente srby), Vercel Blob (vídeos), Instagram Graph API (Meta) para publicar.
- **Propósito:** painel de social media da clínica (kanban de peças, reels, personas, publicação direta no Instagram). **Área:** Social/conteúdo.
- **Telas/arquivos** (parcial: fonte lido só no início de cada arquivo; a tela /login foi baixada, o título é "Social Media · Dra. Mychelle Amaral"):
  - `login` — Supabase Auth com e-mail fixo da clínica (conta única) e só a senha é digitada; redirect interno seguro.
  - `app-social.tsx` (página principal) — abas **Board / Reels / Personas**, mais Estáticos, Busca e Upload de criativos.
  - `board.tsx`, `coluna.tsx`, `card-front.tsx`, `card-modal.tsx` — kanban com colunas configuráveis (inclui a coluna "Ideias"). Cada card é uma **peça** de um dos tipos estático, vídeo, reels ou carrossel, com etiquetas fixas (Feed, Stories, Campanha, Urgente) e tags com cor escolhida pela usuária.
  - `reels.tsx` + `lib/roteiro.ts` — roteiro de reels com contagem de palavras, tempo estimado de fala (150 palavras/min) e limite de legenda do Instagram (2.200 caracteres).
  - `personas.tsx` — cadastro de personas (quem a Dra. quer alcançar, desejos, conteúdo), contagem de reels/estáticos por persona e botão que gera cards de ideias na coluna "Ideias".
  - `escolha-linhas.tsx` — texto com várias linhas vira 1 item por linha ou um item só.
  - `estaticos.tsx`, `busca.tsx`, `upload-criativos.tsx`, `toast.tsx`.
  - APIs: `api/colunas`, `api/pecas`, `api/tags` (CRUD), `api/config`, `api/videos` + `api/videos/upload` (upload direto ao Vercel Blob, autorizado pela sessão ou por token Bearer vindo da "Sala de Corte"), `api/instagram/{conectar,callback,status,publicar}` (OAuth do Instagram; publica imagens e Reels, com polling do processamento).
  - SQL `sql-instagram.sql` — tabela `social_instagram` (1 conta IG por cliente, token **cifrado** pelo app, RLS por cliente).
- **Cópia/variação:** base idêntica à do **social-medsales** (que é a versão mais nova, com preview do feed e perfil IG). O que muda é a conta de login.
- **Riscos:** login com conta única compartilhada (sem usuário individual). O e-mail da conta está no código do front. Token IG guardado cifrado (ok).

## 2. social-medsales — MedSales (agência)
- **Domínios:** socialmedia.medsalesbr.com, social-medsales.vercel.app · **Último deploy:** 2026-11-22 · **Tipo:** Next.js (`framework` vazio no Vercel, mas o código é Next)
- **Backend:** igual ao painel-social (Supabase multi-cliente, Vercel Blob, Instagram Graph API).
- **Propósito:** o mesmo painel social, na conta da MedSales ("conta da Medsales no multi-cliente, a mesma da Central de Clientes"). **Área:** Social/conteúdo.
- **Telas:** as mesmas do painel-social (parcial), mais:
  - `preview-feed.tsx` + `lib/feed.ts` — simula a grade do feed do Instagram.
  - `api/instagram/perfil` — dados do perfil conectado.
  - Mais testes (busca, calendário, feed, fmt, instagram, roteiro).
- **Cópia/variação:** versão mais nova do painel-social; a do cliente ainda não recebeu preview-feed/perfil.
- **Riscos:** os mesmos do painel-social.

## 3. medsales-operacao — "Operação · Medsales" (serve hoje **financeiro.medsalesbr.com**)
- **Domínios:** financeiro.medsalesbr.com (confirmado: o domínio entrega estes arquivos), medsales-operacao.vercel.app · **Último deploy:** 2026-10-22 · **Tipo:** HTML estático + JS compartilhado
- **Backend:** Supabase **srby** via supabase-js do CDN, com chave publishable no front. O comentário do código diz que substituiu o Apps Script/planilhas.
- **Propósito:** cabeçalho do código: "Painel de Operação Medsales, **clone do painel da Dra. Mychelle v4**". É o painel de operação clínica (entradas, saídas, fechamentos) adaptado ao caixa da MedSales. **Área:** Financeiro (e Operação).
- **Tabelas usadas** (operacao.js): operacao_entradas, operacao_saidas, operacao_fechamentos, operacao_orcamentos, operacao_venda_produtos, operacao_laboratorio, operacao_saldo_servicos, operacao_agenda_procedimentos, operacao_auditoria, operacao_config(uracoes), consultas, **cadastro_pacientes**, catalogos, catalogo_categorias_despesa / catalogo_subcategorias_despesa, despesas_fixas, beneficiarios, vendas_servicos, fechamento_cirurgia.
- **Telas (todas lidas inteiras):**
  - `index.html` (Operação · Medsales) — login com a conta da clínica e seleção do nome da operadora, que é gravado em `operador` em toda escrita. Menu: **Fechamentos, Entradas, Saídas, Resumo Financeiro**. Em **Configurações / Gestão Operacional**: catálogos de Acompanhamentos, Cirurgias, Entregáveis, Formas de pagamento, Operadoras, Procedimentos, Produtos, Protocolos, Categorias de despesa, Cartões (com dia de corte). Abas renomeáveis/apagáveis, com "restaurar abas apagadas".
  - `form-fechamentos.html` — registrar fechamento: cliente (com cadastro rápido), data, valor, forma de pagamento, entregáveis, tempo de duração. Fechamento de protocolo grava em `vendas_servicos` (alimenta metas/comissões do painel-metas).
  - `form-entradas.html` — registrar entrada: cliente, data, formas de pagamento, serviços a quitar, nota fiscal.
  - `form-saidas.html` — registrar despesa: beneficiário, categoria/subcategoria (catálogo único), valor, forma de pagamento, cartão, parcelas, "cai na fatura deste mês?", vencimento, pagamento, mês de competência, despesa fixa vinculada, observação. Inclui **antecipação** (valor antecipado, custo, data).
  - `form-despesas-fixas.html` — despesas fixas: beneficiário, categoria, valor previsto, dia do mês, recorrência, forma de pagamento.
  - `form-fatura-cartao.html` — importa fatura do cartão (**PDF ou CSV**) e transforma em saídas.
  - `form-historico-entradas.html` / `form-historico-saidas.html` — busca, filtros por forma de pagamento, tipo e status, visões "Fluxo de caixa" / "Competência" / "Fechamentos".
  - `form-historico-fechamentos.html` — lista de fechamentos.
  - `form-resumo-financeiro.html` — resumo de entradas × saídas com filtro de período, visões Faturamento e Fluxo de caixa.
  - Libs `shared/`: operacao.js (camada de dados, autocomplete de pacientes com fuzzy match), catalogo-despesas.js (árvore de categorias: pessoal/folha, impostos…), parcelas.js, fatura.js, cartoes.js, filtros de data/mês, edit-modal, searchable-select, beneficiario-combobox.
- **Cópia/variação:** cópia do painel de operação da Dra. Mychelle (grupo Mychelle). O conteúdo financeiro se sobrepõe ao **financeiro-medsales**.
- **Riscos:** chave publishable no HTML (por design, depende do RLS). Login com conta única e operadora escolhida por nome (sem senha individual). A lib referencia `cadastro_pacientes`, herança do painel clínico. **Conflito de domínio:** get_project lista financeiro.medsalesbr.com também no financeiro-medsales, mas quem responde é o medsales-operacao.

## 4. teleprompter-voz-teste — Med Teleprompter (MedSales)
- **Domínios:** teleprompter.medsalesbr.com · **Último deploy:** 2026-11-08 · **Tipo:** Vite (JS puro em módulos), PWA
- **Backend:** Supabase (login por cliente e roteiros), Web Speech API (pt-BR), MediaRecorder, Screen Wake Lock.
- **Propósito:** teleprompter que **segue a voz** para gravar reels no iPhone, com modo "mesmo celular" e modo **Ulanzi** (teleprompter físico), login por cliente. **Área:** Social/conteúdo (ferramenta interna oferecida aos clientes).
- **Telas (parcial; o index entregue é a casca do bundle Vite):** `telaInicio` (lista de roteiros do cliente), `telaGravar` (câmera, texto rolando conforme a fala, gravação até 180 s em 4K/30 fps/50 Mbps), `telaUlanzi` (modo espelhado para o equipamento). Módulos: alinhamento fala↔texto, rolagem, sessão, preferências, gravador, câmera, aparelho (só iPhone), atualização, acordado (wake lock). Docs com plano e resultado do teste de voz.
- **Riscos:** nenhum visto (sem dados de paciente).

## 5. proposta-novembro — Dra. Patrícia Junqueira (Gestar & Fluir, hematologia)
- **Domínios:** proposta-novembro.vercel.app · **Último deploy:** 2026-10-29 · **Tipo:** HTML + módulos JS (app/data/details/review/mudanca .mjs) e PDF do planejamento
- **Backend:** nenhum. Estado no localStorage; revisão enviada por WhatsApp/cópia. Aponta para outro app, `social-patricia.vercel.app` (fora deste grupo).
- **Propósito:** apresentar o **planejamento de conteúdo de novembro** para a médica revisar e escolher formatos. **Área:** Social/conteúdo.
- **Tela (index lida inteira; app.mjs baixado):** estratégia do mês (pilares: Gestar & Fluir, Novembro Roxo, atendimentos, histórias de pacientes, atualização científica, nova fase). **12 propostas** com dia, frente, título e nota. Para posts adaptáveis, a médica escolhe "Reel / Carrossel / Imagem". Filtros (todos, com escolha, falta revisar), opção "prefiro alternativas sem gravação", "Copiar resumo" / "Baixar" e painel de acompanhamento da produção (vídeos/estáticos).
- **Riscos:** público sem login. Expõe o planejamento e o número de WhatsApp da agência (sem dado de paciente).

## 6. guia-anticoagulacao-gestar-fluir — Dra. Patrícia Junqueira
- **Domínios:** gestarefluir.medsalesbr.com · **Último deploy:** 2026-10-27 · **Tipo:** HTML estático
- **Propósito:** **guia educativo para pacientes**: anticoagulação na gravidez. **Área:** Acompanhamento de paciente (material educativo).
- **Tela (inteira):** a jornada (avaliação de risco, cuidado longitudinal, parto e pós-parto), passo a passo da injeção (7 passos, em carrossel Anterior/Próximo), cuidados, dicas para sangramentos leves, CTA de WhatsApp.
- **Riscos:** nenhum (conteúdo institucional).

## 7. apresentacao-comercial-deploy — MedSales (Bruna Sousa)
- **Domínios:** apresentacao-comercial-deploy.vercel.app · **Último deploy:** 2026-09-22 · **Tipo:** HTML estático (fotos da equipe)
- **Propósito:** apresentação comercial da agência, "Estruturação Comercial": o que a agência constrói (Comercial, Marketing, Financeiro, Processos) e Investimento. **Área:** Ferramenta interna da agência (venda de serviço). Lida inteira.
- **Riscos:** `noindex`, mas público. Mostra preços da agência, se houver na seção Investimento.

## 8. financeiro-medsales — Financeiro "Empresa e Casa" (dona da MedSales)
- **Domínios:** financeiro-medsales.vercel.app. get_project também lista financeiro.medsalesbr.com, mas hoje o domínio responde pelo medsales-operacao. **Último deploy:** 2026-09-21 · **Tipo:** HTML estático + JS
- **Backend:** Supabase **srby** (chave publishable no `shared/db.js`). Tabelas: fin_lancamentos, fin_parcelas, vw_fin_parcelas, fin_recorrencias, fin_contas, fin_categorias, fin_grupos, fin_pessoas, fin_eventos, fin_faturas, fin_fatura_regras, fin_dividas, fin_baixas, fin_rendimentos, rpc fin_semear_padroes.
- **Propósito:** finanças **misturando empresa (MedSales + Empréstimos) e casa (pessoal)** da dona da agência. **Área:** Financeiro (uso pessoal/agência; não é produto de cliente).
- **Telas (todas lidas inteiras):**
  - `index` — login só com senha.
  - `menu` (Painel) — visão consolidada com filtro Todos/Casa/Empresa, despesas fixas e gerais por categoria.
  - `entrada` / `saida` — lançamentos por área (Pessoal/Empresa → MedSales/Empréstimos): cliente/beneficiário, subcategoria, valor, conta, parcelas, "cai nesta fatura?", recorrência, evento.
  - `confirmar` — **A pagar / A receber** por área e por cliente: parcelas pagas e restantes, abater, adiar.
  - `historico` — histórico filtrado por área.
  - `cadastros` — despesas fixas, entradas recorrentes, contas e cartões (débito/crédito, saldo inicial, **rendimento % do CDI**, ao dia/ao mês).
  - `categorias` — categorias de entrada/saída por área.
  - `eventos` — eventos com meta e período (para agrupar lançamentos).
  - `importar` — importar fatura de cartão.
  - `semprazo` — devedores sem prazo (capital, juros, valor devido, abatimentos), ou seja, controle de **empréstimos concedidos**.
- **Cópia/variação:** evolução do financeiro do medsales-operacao, com outro modelo de dados (`fin_*`).
- **Riscos:** dados financeiros pessoais no Supabase compartilhado de clientes. Login só por senha. README público no deploy com o e-mail de login. URL vercel.app aberta.

## 9. vendasesobreperguntas — MedSales (treinamento genérico)
- **Domínios:** vendasesobreperguntas.vercel.app · **Último deploy:** 2026-09-18 · **Tipo:** HTML estático
- **Propósito:** "Vendas é sobre perguntas | **Treinamento da Atendente**" (agendamento): contágio emocional, perguntas, como contornar objeções em 5 etapas, viradas prontas para objeções, conduta presencial após o valor. **Área:** Scripts de venda / treinamento. Lida inteira.
- **Cópia/variação:** mesmo visual (preto/vermelho) da apresentacao-comercial. O `publicar.sh` copia de uma pasta local "Treinamento de Vendas".
- **Riscos:** nenhum.

## 10. emagresim — App EmagreSim (Dra. Janiely)
- **Domínios:** app.metodoemagresim.com.br · **Último deploy:** 2026-09-08 · **Tipo:** Next.js 16 + Supabase (RLS)
- **Backend:** Supabase multi-cliente (README: requer `fundacao_multicliente.sql` com clientes/perfis/meu_cliente_id, portanto srby), bucket privado de fotos, convites por e-mail (`api/convidar`, modelos de e-mail do Supabase).
- **Propósito:** **app de desafio de emagrecimento em turma**: participantes registram o dia (água, sono, exercício, refeições, frutas/vegetais), medidas semanais, metas e **ranking de constância**. **Área:** Acompanhamento de paciente (gamificado).
- **Telas (parcial: lista de rotas, README e início do fonte):**
  - `/entrar` — login (primeiro acesso por convite).
  - `/` (Hoje) — pontuação do dia pelos 5 pilares. O peso de cada pilar é definido pela Dra. no painel; medição semanal vale 20 pontos (`lib/pontos.ts` espelha a função do banco `emag_sincronizar_automaticos`).
  - `/alimentacao`, `/frutas`, `/exercicio`, `/sono` — registros por pilar.
  - `/medidas` (com foto), `/metas`, `/historico` (gráfico de evolução), `/desafios` (desafios diários/automáticos), `/perfil` (foto, nome no ranking).
  - `/receitas` e `/receitas/lista`, `/cardapios` (cardápio das semanas), `/compras` (lista padrão do método).
  - `/desafio` — página pública/demonstração (FaixaDemo, dados demo).
  - **Admin:** `/admin` (turmas e desafios), `/admin/desafio/[id]` (gestão da turma, metas da turma, datas), `/admin/participante/[perfilId]` (ficha da participante), editores de cardápios, receitas e lista de compras padrão.
  - SQL: 31 migrações (tabelas, storage, pontuação, convites, gestão, primeiro acesso, virar admin, foto/nome no ranking, desafios automáticos, água 3 L, cardápios…) e teste de RLS.
- **Riscos:** dados de saúde (peso, medidas, fotos) de participantes num Supabase compartilhado, protegidos por RLS. O repo inclui SQL de dados de teste/seed. Nada exposto foi visto.

## 11. medgest-road-parceiros — Dr. Aladim Freitas (evento Medgest Road)
- **Domínios:** parceirosmedgestroad.draladimfreitas.com.br · **Último deploy:** 2026-09-02 · **Tipo:** HTML estático
- **Propósito:** LP de **captação de patrocínio** (cotas Bronze/Prata/Ouro) do evento Medgest Road Americana. **Área:** Site/LP. Lida inteira.
- **Funcionalidades:** contagem regressiva real, formulário (nome, empresa, WhatsApp, cota, aceite) que grava em **planilha via Apps Script** e abre o WhatsApp, GTM/Pixel.
- **Cópia/variação:** do **medgest-road**; muda o formulário (empresa + cota).
- **Riscos:** URL do Apps Script exposta no JS (endpoint de escrita público).

## 12. estudo-biblico — pessoal
- estudobiblico.medsalesbr.com, deploy 2026-09-01. PWA "Estudo Bíblico Diário" (config/data/logic/ui + Supabase srby). **Pessoal/fora do escopo.** Ponto de atenção: usa o Supabase compartilhado de clientes.

## 13. medgest-road — Dr. Aladim Freitas
- **Domínios:** medgestroad.draladimfreitas.com.br · **Último deploy:** 2026-09-01 · **Tipo:** HTML estático (vídeos de depoimentos, fotos dos palestrantes)
- **Propósito:** LP de **venda de ingressos** do evento "Medgest Road Americana · Gestão para Médicos" (24/09). **Área:** Site/LP. Lida inteira.
- **Funcionalidades:** agenda do evento, palestrantes, depoimentos em vídeo, FAQ, contagem regressiva, barra fixa no mobile, formulário (nome, WhatsApp, aceite) gravando em **Google Sheets via Apps Script** e abrindo o WhatsApp, GTM/Meta Pixel.
- **Riscos:** endpoint Apps Script público.

## 14. desafio-emagresim — Dra. Janiely (EmagreSim)
- **Domínios:** metodoemagresim.com.br, www. · **Último deploy:** 2026-08-31 · **Tipo:** HTML estático
- **Propósito:** **LP de venda** do Desafio EmagreSim (onde você está / onde quer chegar, acompanhamento profissional, grupo + app), CTA WhatsApp. **Área:** Site/LP. Lida inteira.
- **Riscos:** publica **8 fotos de antes/depois** (`assets/ba-*.jpg`) e uma pasta "Antes e depois corretas" no deploy. É imagem de paciente; precisa confirmar se há consentimento.

## 15. plataforma-mente-magra — Dra. Larissa Bianca (nutróloga)
- **Domínios:** plataforma-mente-magra.vercel.app · **Último deploy:** 2026-08-29 · **Tipo:** Next.js
- **Backend:** nenhum. Usuários, senhas e progresso ficam só no **localStorage**.
- **Propósito:** "Método Mente Magra", plataforma de curso/programa: jornada em módulos com lições, dicas, exercícios e desafios de N dias, receitas por categoria, suplementos (níveis 1–4), ferramentas (exercícios práticos), lista de compras, diário de alimentação, histórico, perfil e página de **vendas**. **Área:** Acompanhamento de paciente / infoproduto.
- **Telas (parcial: rotas e início do fonte):** /login, /, /jornada, /jornada/[moduloId], /alimentacao, /compras, /ferramentas, /historico, /perfil, /receitas, /suplementos, /vendas.
- **Riscos:** "login" falso: a senha fica em **texto puro no localStorage** (sem segurança real) e não há backend. Parece protótipo.

## 16. central-clientes-deploy — MedSales "Central de Clientes"
- **Domínios:** centralclientes.medsalesbr.com · **Último deploy:** 2026-08-24 · **Tipo:** HTML único (~120 KB), render por JS
- **Backend:** Supabase **srby**. Tabelas painel_clientes, painel_acessos, painel_ferramentas, painel_entregas, painel_entrega_itens, painel_pendencias, painel_planejamento, painel_reunioes, painel_reuniao_itens, painel_treinamentos.
- **Propósito:** **gestão da carteira de clientes da agência** (CRM operacional / planejador semanal). **Área:** Ferramenta interna da agência.
- **Tela (inteira, extraída das strings do JS):** login por senha. Por cliente, abas **Visão Geral, Acessos** (logins e senhas das ferramentas do cliente), **Ferramentas** (links), **Entregas** (com subentregas e modelos reutilizáveis), **Reuniões** (itens/pauta) e **Treinamentos**. Painel de Controle com **planejador semanal** (Hoje / Esta semana / Caixa), demandas e pendências por cliente com prazo e baixa. Botões novo cliente, novo modelo, reordenar. Salvamento automático.
- **Riscos:** a aba **Acessos guarda credenciais de clientes** no banco (painel_acessos), visíveis na tela. Login só por senha. Chave publishable no HTML.

## 17. videos-medsales — MedSales "Vídeos Entregues"
- **Domínios:** videos.medsalesbr.com · **Último deploy:** 2026-08-23 · **Tipo:** HTML estático PWA + 1 função (`api/blob-upload`)
- **Backend:** Supabase **srby** (video_clientes, video_editores, video_entregas, video_push; RPCs editor_abrir/editor_entregas/editor_registrar/editor_excluir), Vercel Blob, push.
- **Propósito:** controle das **entregas de vídeo dos editores** por cliente. **Área:** Social/conteúdo (operação interna da agência).
- **Telas (inteiras):**
  - `index.html` — login por senha. "Dia a dia" filtrado por período, editor e cliente; lista de vídeos no período com link, arquivo, legenda editável (duplo clique), copiar link, excluir; "clientes que acompanho", avisos (push), link do editor.
  - `editor.html` — "Registrar entrega de vídeo": o editor acessa por link (RPC com token), escolhe o cliente, nome do vídeo, link do Drive/WeTransfer ou upload, vê suas entregas e só pode apagar a do dia.
- **Riscos:** acesso do editor por link (token na URL).

## 18. linha-editorial-medsales — MedSales "Linha Editorial" (multi-cliente; inclui Liberta)
- **Domínios:** linhaseditoriais.medsalesbr.com, linhaseditoriais.online, linha-editorial-liberta.vercel.app · **Último deploy:** 2026-08-22 · **Tipo:** HTML (preview-bw ~410 KB) + funções serverless
- **Backend:** **Upstash Redis** (estado inteiro numa chave `app:state:v1`), Vercel Blob (uploads, backups, auditoria de órfãos), **Google Apps Script/Sheets** (sincronização de posts), auth própria (HMAC com senha de admin).
- **Propósito:** fluxo de produção de conteúdo de **todos os clientes com social media**. **Área:** Social/conteúdo.
- **Telas (inteiras):**
  - `index` → redireciona para `preview-bw` (Sistema completo).
  - **Painel da operação:** cadastro de cliente (nome, slug, Instagram, pasta do Drive, identidade visual, referências, pasta de reels), pessoas e papéis (**Account, Designer, Editor de vídeo, Cliente, Social Media**) com acesso por cliente.
  - **Gestão da linha editorial:** posts por cliente, campanhas sazonais, carrossel com páginas, capa, legenda, roteiro.
  - **Produção de criativos / Edição de vídeos / Área Criativos / Pronto para postar.** Status do post: copy → aguardando gravação → em edição → em revisão → aprovação de criativos → alterações pendentes → aprovado → postado/agendado.
  - Link exclusivo do cliente (gerar novo link), preview de feed.
  - Admin: exportar backup, snapshot, auditoria do Blob, código do Apps Script, URL do webhook, testar e sincronizar.
  - `preview-account/cliente/designer/social/video` — atalhos por papel (redirecionam).
  - `mockup-cliente-novo` (painel do cliente: aprovar / pedir alteração / reprovar) e `mockup-reels-gravar` (área de gravação: roteiro, aprovar legenda, "gravei e subi no drive"), ambos protótipos.
  - Spec em docs: nova "Ferramenta de Gestão de Conteúdo para Clínicas" independente por clínica, com fluxo Account → Designer/Editor → Admin → Social Media.
- **Riscos:** usa **Redis** (proibido no SaaS novo). CORS `*` nas APIs. Acesso do cliente por link. Senha de admin com fallback padrão no código, se o env faltar.

## 19. painel-tutoriais — Dr. Rômulo Pires / Instituto Mentalize
- **Domínios:** tutoriais.institutomentalize.com.br, tutoriais.drromulopires.com.br · **Último deploy:** 2026-08-16 · **Tipo:** HTML + app.js (PWA) + `api/blob-upload`
- **Backend:** Supabase **srby** (tutoriais, tutoriais_sistemas, tutoriais_usuarios, rpc tutoriais_emails_login, meu_cliente_id), Vercel Blob, vídeos no YouTube.
- **Propósito:** **Central de Tutoriais / POPs** da clínica: passo a passo de cada sistema/ferramenta. **Área:** POPs/rotinas.
- **Telas (inteiras):** login só com senha (o app tenta as contas conhecidas da equipe). Blocos (sistemas) com reordenação por arrastar. Tutorial com título, passos (um por linha) e vídeo do YouTube. Busca por título/passo. **Modo admin** (só o e-mail editor): CRUD de blocos e tutoriais e **gestão de usuários com visibilidade por bloco**.
- **Riscos:** lista de e-mails da equipe hardcoded no JS público. Login sem e-mail (só senha).

## 20. vida-ideal-deploy — pessoal
- vida-ideal-deploy.vercel.app, 2026-07-26. HTML único "Sua vida ideal" (questionário/reflexão de vida, visual herdado da Central de Clientes). **Pessoal/fora do escopo.**

## 21. planejamento-vida-deploy — pessoal
- planejamento-vida-deploy.vercel.app, 2026-07-26. HTML único "Planejamento de vida", par do anterior. **Pessoal/fora do escopo.**

## 22. simulador-bonificacao — Instituto Mentalize (Dr. Rômulo)
- **Domínios:** calculobonificacoes.institutomentalize.com.br · **Último deploy:** 2026-10-14 · **Tipo:** HTML único (~470 KB)
- **Backend:** Supabase **srby**: `simulador_bonificacao` (estado jsonb por cliente, versão; sem política de delete) + tabela de cópias de segurança. Login por senha ou "usar só neste computador".
- **Propósito:** **simulador e cálculo de bonificação/comissão da equipe** por metas. **Área:** Metas/BI (remuneração variável).
- **Tela (inteira):** cadastro de **Pessoas** (cargo), **Responsabilidades**, **Níveis de desempenho**. **Mês:** nome, faturamento ideal, fontes de receita (cirurgia, produtos, consultas, protocolos…) com quantidade, ticket e % destinado à bonificação, mais valor projetado. **Metas gerais** (indicador da clínica). **Metas por pessoa** (meta de esforço com critérios, pesos %, mínimo obrigatório, metas extras, pontuação máxima). Cálculo: corrente do dinheiro → pontuação → valores finais por pessoa. Painel por pessoa e por mês, baixar PDF, backup/restaurar e manual "Como funciona".
- **Riscos:** nomes de funcionárias como exemplo/padrão no HTML público (não são pacientes). Arquivo estranho `Metas"` no deploy.

## 23. medsales — "MedSales — Aprovação de Conteúdo"
- **Domínios:** medsales-vert.vercel.app · **Último deploy:** 2026-05-03 · **Tipo:** Next.js
- **Backend:** **Google Sheets API** (planilha mestre com aba Clientes: nome, slug, sheetId, range, pasta do Drive) e **Google Drive** (proxy `api/drive/[fileId]`). Auth própria (sessão em cookie).
- **Propósito:** portal para o **cliente aprovar posts** (versão antiga da linha editorial). **Área:** Social/conteúdo.
- **Telas (parcial):** `/[slug]` — posts do cliente (dia, tipo, conteúdo, slides do carrossel, legenda, mídia, capa, status) com **Aprovar** ou **Pedir alteração** (com comentário), que gera notificação. `/admin` + `/admin/login` — dashboard de clientes e notificações, adicionar cliente.
- **Cópia/variação:** antecessor do linha-editorial-medsales.
- **Riscos:** página do cliente acessível só pelo slug.

## 24. tecps — TechCIP (fora do negócio médico)
- tecps.vercel.app, 2026-04-03. Next.js, LP "TechCIP | Consultoria em Iluminação Pública – CIP/COSIP" (Natal-RN). Cliente não médico da agência, **fora do escopo** do SaaS clínico.

## 25. liberta-assessoria — Liberta Assessoria (fora do negócio médico)
- **Domínios:** liberta-assessoria.vercel.app · **Último deploy:** 2026-04-10 · **Tipo:** HTML estático
- **Propósito:** LP de **redução de dívida de financiamento veicular** e LPs do **programa de indicações** (R$ 200 por indicação; migração para o app Liberta). **Área:** Site/LP (cliente não médico; também tem linha editorial no linha-editorial-medsales).
- **Telas (inteiras):** `index.html` (como funciona, diferenciais, depoimentos, FAQ, CTA WhatsApp), `indicacao-premiada.html`, `indicacao2.html` (cadastre-se/indique/ganhe, FAQ). Há cópias duplicadas em pastas "Institucional", "Indicação Premiada" e "Indicação cliente".
- **Riscos:** nenhum relevante.

---

## Funcionalidades por área (grupo agencia-outros)

| Área | Projetos (cliente) | Funcionalidades principais |
|---|---|---|
| Social/conteúdo | painel-social (Mychelle), social-medsales (MedSales), linha-editorial-medsales (MedSales multi-cliente + Liberta), medsales (MedSales, legado), videos-medsales (MedSales), teleprompter-voz-teste (MedSales → clientes), proposta-novembro (Dra. Patrícia) | Kanban de peças (estático/vídeo/reels/carrossel) e tags; personas → ideias; roteiro de reels com tempo de fala; preview do feed; publicação via Instagram Graph API; upload de vídeos no Blob; fluxo Account → Designer/Editor → revisão → aprovação do cliente → postado; link de aprovação do cliente; sincronização com Sheets; registro de entregas dos editores; teleprompter por voz com gravação 4K; proposta mensal com escolha de formato |
| Financeiro | medsales-operacao (MedSales; clone do painel Mychelle), financeiro-medsales (dona da MedSales: empresa + casa) | Entradas, saídas, fechamentos, despesas fixas, recorrências; parcelas e cartão (dia de corte, "cai nesta fatura"); importar fatura PDF/CSV; antecipação; competência × caixa; a pagar/a receber; contas com rendimento CDI; eventos com meta; devedores/empréstimos; resumo financeiro por período; catálogo de categorias |
| Metas/BI | simulador-bonificacao (Instituto Mentalize) | Pessoas, responsabilidades, níveis; fontes de receita × % para bônus; metas gerais e individuais com critérios e pesos; cálculo de pontuação e valor por pessoa; PDF; backups |
| POPs/rotinas | painel-tutoriais (Instituto Mentalize / Dr. Rômulo) | Blocos por sistema, tutoriais em passos + vídeo, busca, admin com usuários e visibilidade por bloco |
| Acompanhamento de paciente | emagresim (Dra. Janiely), plataforma-mente-magra (Dra. Larissa), guia-anticoagulacao (Dra. Patrícia) | Desafio em turma: registro diário por pilares, pontos e ranking, medidas com foto, metas, cardápios, receitas, compras, admin de turma/participante, convites; programa por módulos e lições (só localStorage); guia educativo de injeção |
| Ferramenta interna da agência | central-clientes-deploy, apresentacao-comercial-deploy | CRM operacional: clientes, acessos, ferramentas, entregas com modelos, reuniões, treinamentos, planejador semanal e pendências; apresentação comercial da agência |
| Scripts de venda / treinamento | vendasesobreperguntas (MedSales) | Treinamento da atendente: perguntas, objeções em 5 etapas, viradas prontas |
| Site/LP | medgest-road, medgest-road-parceiros (Dr. Aladim), desafio-emagresim (Dra. Janiely), liberta-assessoria (Liberta, não médico), tecps (TechCIP, não médico) | Contagem regressiva, formulários gravando em Sheets via Apps Script + WhatsApp, GTM/Pixel, cotas de patrocínio, antes/depois, programa de indicação |
| Pessoal/fora do escopo | estudo-biblico, vida-ideal-deploy, planejamento-vida-deploy | Ferramentas pessoais (estudo bíblico usa o Supabase srby) |

**Cobertura:** 25/25 projetos mapeados. Telas estáticas foram lidas inteiras pelo domínio público. Apps Next/Vite (painel-social, social-medsales, emagresim, plataforma-mente-magra, medsales, teleprompter) foram lidos **parcialmente** (lista de rotas + ~2 KB de cada fonte via ferramenta), porque o HTML servido é só o bundle.
