# Mapa Vercel — grupo **kelso** (Dr. Kelso Passos, ginecologia/endometriose, Aracaju/SE)

Levantamento somente leitura em 2026-12-01. Fontes: `get_project`, `latestDeployment` (produção, READY), `list_deployment_files`, `get_deployment_file_contents` (a ferramenta corta cada arquivo em ~2 KB) e, para as telas, GET anônimo nos domínios próprios (sem cookies, sem login, sem chamar `/api/*`). Nenhum arquivo de dados (CSV, XLSX, catálogo, credenciais) foi aberto. Só foram checados com HEAD (status HTTP) para confirmar se estão expostos.

Legenda de leitura por tela: **inteira** = HTML/JS baixado completo do domínio público; **parcial** = só os primeiros ~2 KB pela ferramenta Vercel e/ou nome do arquivo; **cópia** = arquivo idêntico (mesmo uid) baixado de outro deploy público.

Supabase: todos os projetos que usam banco apontam para **srby (compartilhado, multicliente, RLS por `cliente_id`/`meu_cliente_id()`)**. Nenhum usa xgyv (Pinhabel). Tudo é deploy via CLI (árvore de arquivos disponível), sem repositório Git ligado.

**Contexto comum:** quase tudo foi construído em jul/2026 pela Bruna (MedSales) com Claude, como **réplica dos painéis do Dr. Rodrigo Pinhabel** (operação, metas, contratos) e da **Dra. Mychelle** (painel de gestão), trocando a identidade para a do Kelso (teal `#157d95`, Poppins). Os specs ficam em `docs/superpowers/specs/*` (publicados no site, ver dr-kelso-passos-formulario).

---

## 1. kelso-operacao — Painel "Gestão Operacional"
- **Cliente:** Dr. Kelso. **Domínios:** operacao.drkelsopassos.com.br (+ kelso-operacao.vercel.app e aliases). **Último deploy:** 2026-07-23.
- **Tipo:** HTML estático (forms) + funções Vercel Node (`api/operacao.js`, `api/calc.js`, `api/agenda-medicos.js`).
- **Backend:** Supabase **srby**, tabelas `op_*` (ex.: `op_pacientes`, `op_exames`, `op_mounjaro_*`, `op_protocolos*`, `op_estoque_movimentos`, view `op_vw_estoque_atual`, `op_mounjaro_auditoria`). A ponte entra com usuário Supabase da clínica (publishable key + JWT) e valida o token `OPERACAO_TOKEN`. Integra com o Google Calendar por um mini Apps Script (`_calendar.mjs`). A URL antiga do Apps Script/Sheets ficou comentada no front.
- **Propósito:** ERP operacional da clínica: agenda, cirurgias, vendas, financeiro, estoque e injetáveis. **Área:** Operação/agenda + Financeiro + Estoque.
- **Login:** operadores com senha (hash SHA-256 no navegador), cadastrados no Admin. O token da API (`SCRIPT_KEY`) fica no `shared/operacao.js` público.

Telas (todas **inteiras**):
- `index.html` (menu): login por operador; catálogos editáveis em **Configurações** (Médicos, Hospitais, Procedimentos, Produtos, Serviços, Tipos de consulta, Tipos de atendimento, Locais, Operadoras); **Emails de Agenda** (convidados do Calendar); **Admin de operadores** (nome + senha); cards por categoria (consulta, cirurgia, exames, venda, financeiro, estoque, injetáveis, protocolos, ajuda).
- `form-nova-consulta`: paciente (autocomplete + cadastro rápido), datas de agendamento e consulta, tipo de atendimento/consulta, médico, local, valor, reserva e valor pago, forma de pagamento, origem (quem transferiu). Ações `novaConsulta` e `buscarConsultasPaciente`.
- `form-agendar-cirurgia` (Agenda Cirúrgica): data, horário, hospital, procedimento (cadastra novo na hora), médico, telefone, descrição, observações. Cria evento no Google Calendar e convida os e-mails da agenda.
- `form-fechar-cirurgia`: valor, reserva e forma, pagamento em até 2 formas com parcelas, origem, data do fechamento, data prevista, status. O botão **"Emitir Contrato"** salva e redireciona para a plataforma de contratos (kelso-contratos). Gera parcelas de cartão.
- `form-exames`: paciente, datas, valor, reserva, forma de pagamento (código EX sequencial). Substitui a Agenda Cirúrgica para exames.
- `form-venda-produto`: data, produto, numeração/tamanho, valor, 1 ou 2 formas de pagamento. Dá **baixa automática no estoque de produtos**.
- `form-venda-servico` (Venda de Protocolos): protocolo, valor, até 2 formas com parcelas.
- `form-aplicacao-mounjaro` (Registro de Aplicações): paciente, produto, mg, lote, data, observações. Opção **aplicar protocolo** (kit). **Registro de temperatura** (cadeia fria) com histórico.
- `form-cadastrar-paciente`: só o nome completo (telefone opcional nos modais).
- `form-entradas`: recebimento vinculado à cirurgia/consulta em aberto do paciente, tipo de lançamento, valor, forma, parcelas, origem.
- `form-saidas`: despesa com data, subcategoria, descrição, valor, forma, parcelas.
- `form-resumo-financeiro`: filtro De/Até e mês fechado. Tabelas de entradas (data, paciente, tipo, valor) e de saídas por subcategoria.
- `form-controle-pagamentos` ("Painel Central"): abas Cirurgias / Consultas / Vendas de Produto / Vendas de Protocolo / Aplicações Mounjaro. KPIs de total faturado, já recebido e saldo em aberto. Filtros por mês, status e paciente/ID. Editar e cancelar cirurgia ou consulta.
- `form-listar-entradas` / `form-listar-saidas`: histórico com filtros, editar e cancelar (soft), e **"Auditar inconsistências"**.
- `form-estoque` (Produtos): estoque atual por produto + numeração (entradas menos saídas), compras com várias numerações, histórico de movimentos, log da compra.
- `form-estoque-mounjaro` (Injetáveis): produtos (frasco em mg, estoque mínimo, situação), **lotes** (mg disponível/total, validade, fornecedor, NF, valor por frasco e por mg), movimentações, perda/descarte/ajuste. Regras: **FIFO/PEPS**, saída nunca maior que o disponível, movimentos imutáveis e **auditoria antes/depois**.
- `form-protocolos`: monta "kits" de injetáveis + produtos com quantidades. Aplicar o kit dá baixa em todos os itens.
- `form-guia`: manual de uso (Agendamento, Fechamento, Venda, Aplicações, Entradas/Saídas, Painel Central, Auditoria, Boas práticas) com links para Painel Comercial e POPs.
- `preview-estilos.html`: vitrine de estilos (sem função).
- APIs: `/api/operacao` (dispatcher de ações: pacientes, catálogos, admin, agendamentos, vendas, financeiro, estoque, mounjaro, exames, protocolos), `/api/calc` (estado da "Calculadora de Procedimentos", `calc_estado` id 'kelso', token), `/api/agenda-medicos` (leitura da view `vw_agenda_medicos` para um "painel-médico", CORS `*`, token).
- **Cópia/variação:** clone completo do `painel-operacao` do **Dr. Rodrigo Pinhabel**, reescrito em Supabase multicliente. Muda: tabelas com prefixo `op_` e RLS, a tela **Exames** e os **Protocolos (kits)** são novos, schema começa zerado.
- **Riscos:** (1) **`SETUP.md` público (HTTP 200)** com a senha do usuário Supabase da clínica e o valor do `OPERACAO_TOKEN` em texto claro. (2) Token da API no JS público: quem tem o token chama todas as ações. (3) `supabase/seed-kelso.sql` e a pasta `.vercel.MISLINK-to-pinhabel.bak/` publicados. O README da pasta alerta para o risco de publicar por cima do projeto do Pinhabel. (4) `data/catalogo.js` vem vazio (sem dados de paciente).

## 2. kelso-precificacao — Precificação + Simulador de propostas + Estoque farmacêutico
- **Domínios:** precificacao.drkelsopassos.com.br (+ vercel.app). **Último deploy:** 2026-11-02 (o mais recente do grupo).
- **Tipo:** SPA estática (JS puro: `app.js` ~450 KB, `calc.js` motor puro, `store.js`) com testes Node.
- **Backend:** Supabase **srby** (anon key + Supabase Auth, conta única da clínica). Tabelas `precificacao_*` (estado, serviços, protocolos, programas, estrutura, pessoas, maquinetas, impostos…) e os cadastros `operacao_*` (insumos, suplementos, medicamentos, lotes, etc.).
- **Propósito:** formar o preço de cada serviço a partir dos custos reais e negociar propostas. **Área:** Precificação + Calculadora/simulador + Estoque.

Telas (`index.html` **inteira**; `app.js`/`calc.js` **inteiros**, lidos por grep):
- **Simulador** (dia a dia): monta a proposta e negocia preço, desconto e pagamento em tempo real (débito, crédito à vista e parcelado com taxas por faixa de parcelas da maquininha).
- **Propostas:** propostas salvas por paciente (o que foi oferecido em cada fechamento).
- **Configurações → Cadastros:** Produtos e Insumos (princípios ativos, medicamentos, apresentações, fórmulas compostas, componentes, insumos, custo da embalagem).
- **Custos:** Custos indiretos (estrutura: aluguel, IPTU, energia… + capacidade em salas × dias × horas × ocupação → **custo/minuto da estrutura**), Operacional (profissionais: salário/horas → custo/minuto, comissões e gratificações por área), Farmácia (custo por unidade = custo da embalagem ÷ quantidade), Variáveis (maquinetas, impostos, outros em % ou R$ fixo).
- **Precificação:** Consultas, Procedimentos, Protocolos, Acompanhamentos (programas). Cada item puxa tempo, profissionais, produtos e insumos. Mostra preço, margem, markup, margem desejada/mínima, valor final e "duplicar". Funções do motor: `custoMinutoEstrutura`, `custoDiretoProtocolo`, `comissoesPorCategoria`, `custoBreakdown`, `percentuaisVariaveis`, `precificar`.
- **Estoque** (`estoque/dashboard-estoque.html` e `estoque/form-estoque-injetaveis.html`, **inteiras**): abas Medicamentos / Suplementos / Insumos. Estoque atual, lotes (dose, validade, fornecedor), movimentações, perda/descarte/ajuste. Cadastro farmacêutico detalhado: princípio ativo, classe/subclasse terapêutica, mecanismo, controle regulatório, apresentação, via, GTIN/EAN, registro Anvisa, laboratório. Entrada em lote e importação em massa. Painel de Estoque com valor em estoque, consumo no mês, alertas, vencimentos e **consumo por paciente** (paciente, medicamento, quantidade, custo). Usa `estoque/shared/operacao.js` (263 KB), que acessa direto do navegador tabelas como `consultas`, `cadastro_pacientes`, `fechamento_cirurgia`, `vendas_*`, `operacao_entradas/saidas`, `operacao_temperaturas`…
- SQL publicados: `schema*.sql` (precificação, custos, insumos, suplementos, estoque).
- **Cópia/variação:** o módulo de estoque é uma terceira versão de estoque do Kelso (ver kelso-estoque e kelso-operacao). O motor de precificação aparenta ser próprio.
- **Riscos:** anon key no front (é o padrão, mas toda a proteção depende do RLS). Os `.sql` e os testes ficam publicados. Sem dado de paciente embutido.

## 3. kelso-estoque — "Estoque de Materiais" (injetáveis)
- **Domínios:** só kelso-estoque.vercel.app (protegido por SSO Vercel). **Último deploy:** 2026-07-09.
- **Tipo:** 1 HTML standalone (~224 KB). `vercel.json`: `/` = gestão, `/equipe` → `?modo=equipe`.
- **Backend:** Supabase **srby** (tabelas `estoque_*`, ex.: `estoque_config`), Supabase Auth com senha única + localStorage como fallback/demo. Existe um backend alternativo em Apps Script que não é usado.
- **Propósito:** controle de estoque de injetáveis (toxina, preenchedores, bioestimuladores) a partir do **registro de aplicação**. **Área:** Estoque.

Telas (**cópia inteira**: o mesmo arquivo, uid idêntico, está público em drkelsopassos.com.br/estoque/vercel-deploy/):
- **Visão geral**; **Registrar consumo** (data, paciente, profissional, materiais, observações); **Estoque** (entrada de lote); **Pacientes** (retornos sugeridos, novo paciente); **Relatórios** (exportação **CSV/PDF**); **Inventário** (nova conferência); **Movimentações e auditoria** / alterações de cadastro.
- **Gestão:** catálogo de produtos, profissionais, usuários e acessos, materiais de consumo, **cadeia fria (equipamentos)**, parâmetros (3 faixas de alerta de validade, alerta sem movimentação, sugestão de retorno do paciente em dias), categorias, unidades, motivos de perda, locais de armazenamento, **backup exportar/importar**.
- **Modo equipe** (`/equipe`): a funcionária escolhe o próprio nome, registra consumo, dá entrada e só **lê** o estoque.
- **Cópia/variação:** UX da equipe copiada do "Registro de Aplicações" do Pinhabel. Funcionalmente se sobrepõe ao estoque de kelso-precificacao e aos injetáveis de kelso-operacao.
- **Riscos:** senha única compartilhada pela gestão e pela equipe, escrita em texto claro no spec publicado. `estoque/credenciais.md` está público no site (ver item 8).

## 4. kelso-pops — POPs e Rotinas
- **Domínios:** popserotinas.drkelsopassos.com.br, popsdrkelso.medsalesbr.com (+ vercel.app). **Último deploy:** 2026-07-28.
- **Tipo:** HTML estático. **Backend:** Supabase **srby** (tabelas `poprotinas_*`, 7 entidades, login Supabase com um usuário compartilhado da clínica). Antes era Google Sheets + Apps Script (`POPs/apps-script/pops.js`), hoje virou backup.
- **Área:** POPs/rotinas.

Telas (**inteiras**):
- `dashboard-pop.html`: "Senha da clínica". Abas **POPs** (título, categoria, setor, responsáveis, resumo, passos ordenados, observações, **sugerir POP** com aprovação), **Rotinas**, **Checklist** por área (reiniciar, renomear), **Solicitações** (prazo para solucionar, em aberto/resolvidos), **Alinhamentos**, **Jornada do paciente** (etapas por fase, dias de atendimento/exame, ações), **Tempo marcações**.
- `dashboard-rotinas.html`: rotina por pessoa (nome, cargo, itens de checklist, reiniciar).
- `pops-funcionarios.html`: redireciona para `dashboard-pop?modo=funcionarios` (visão restrita da equipe).
- `supabase-data.js` (parcial): cliente Supabase com publishable key e prefixo de tabela.
- **Cópia/variação:** padrão "POPs" da MedSales, reaproveitado no painel de gestão.
- **Riscos:** publishable key no front, senha da clínica compartilhada (citada em texto claro no spec publicado).

## 5. kelso-controle-horario — Ponto e cronômetro de consultas
- **Domínios:** controlehorarios.drkelsopassos.com.br, controlehorarios.drkelso.com.br (+ vercel.app). **Último deploy:** 2026-08-14.
- **Tipo:** HTML + ES modules estáticos. **Backend:** Supabase **srby** (`ch_config`, `ch_registros`, `ch_consultas`; login `signInWithPassword` com e-mail fixo e senha digitada).
- **Área:** Operação/RH (controle de jornada e produtividade).

Telas (**inteiras**: `index.html`, `app.mjs`, `calc.mjs`, `supabase-client.mjs`):
- Hoje: **Chegada / Saída** da colaboradora; contagem de consultas e exames; "Consultas de hoje" (cadastra paciente e cronometra início/fim de cada consulta).
- Mês: tabela por dia com atraso, horas trabalhadas, atendimentos e tempo. Navegação ‹ ›.
- **Meta e configurações:** nome da pessoa, meta de chegada e meta de saída. **Corrigir/lançar um dia.** Pacientes do dia (adicionar, marcar pronto).
- Cálculos: atraso = max(0, chegada − meta); horas = saída − chegada; resumo do mês; agrupamento e resumo de consultas e pacientes; cronômetro.
- **Riscos:** `SETUP.md`, `schema.sql` e os `ch_*.sql` estão públicos (200). O conteúdo do SETUP não foi aberto e pode conter credenciais. O app guarda nomes de pacientes do dia.

## 6. kelso-metas — Painel de Metas e Comissões
- **Domínios:** metas.drkelsopassos.com.br (+ vercel.app). **Último deploy:** 2026-07-09.
- **Tipo:** Next.js 16 / React 19 / Tailwind. **Backend:** Supabase **srby** (publishable key + JWT do usuário da clínica, só no servidor; tabelas `consultas`, `fechamento_cirurgia`, `vendas_servicos`, `catalogos`) + **Vercel Blob** (config de metas, objetivos com foto, PDI). Existe um `lib/sheets.ts` herdado (antes lia Google Sheets em CSV/gviz).
- **Área:** Metas/BI comercial (comissões).
- Leitura: o domínio próprio redireciona para o login. Fontes **inteiras via cópia** em drkelsopassos.com.br/painel-metas/ (uids iguais aos do deploy, exceto `schema.sql`, que tem versão um pouco diferente).

Telas e APIs:
- `/` Dashboard: progresso do time em **3 categorias (Consulta, Cirurgia, Protocolos)**, cada uma com níveis mínima/ideal/superada (faturamento; na cirurgia também ticket médio). Comissão = faturamento da vendedora × % do nível atingido pelo time; abaixo da mínima paga 0. Metas extras em R$ por vendedora. Breakdown de comissão com drill-down, ranking de vendedoras, **simulador "e se"**, seletor de mês.
- `/configuracoes`: configuração do mês (herda do anterior), vendedoras ativas, metas extras e valor, ticket médio mínimo, premiação, **PDI** (pontos e tarefas).
- `/lancamentos`: formulários que gravam no Supabase. Consultas (data, paciente, consultora, tipo de atendimento/consulta, médico, valor customizado), Cirurgias (paciente, valor, data de fechamento, data da cirurgia, código), Protocolos (data, paciente, protocolo, valor, forma). Cancelamento é soft (`status`).
- `/previsibilidade`: pipeline futuro (cirurgias sem data e agendamentos) com comissão projetada por mês e vendedora.
- `/v/[token]`: painel individual da vendedora (os números dela, previsão, PDI, **mural de objetivos com foto e "depósitos"**, senha opcional).
- `/login` (senha da gestão `PAINEL_SENHA` ou `?acesso=` código). APIs: `lancamentos`, `login`, `v-login`, `metas`, `objetivos` (+ foto), `pdi`, `precos`, `recarregar`.
- **Cópia/variação:** réplica do `painel-vendas` da **Clínica Pinhabel** (gestao.clinicapinhabel). Muda: modelo de 3 metas por categoria; Produtos, Aplicações, GMB e bônus fixo por protocolo foram removidos.
- **Riscos:** acesso da gestão por **código na URL**. Os **tokens dos links das vendedoras** e o `credenciais.md` estão publicados no site institucional (item 8). Pelos nomes, lê tabelas (`consultas`, `fechamento_cirurgia`) diferentes das que o kelso-operacao grava (`op_*`), o que sugere dados desconectados.

## 7. kelso-comercial — Acompanhamento Comercial (gargalos, devolutivas, scripts)
- **Domínios:** só vercel.app (SSO). **Último deploy:** 2026-07-08.
- **Tipo:** Next.js (App Router) + Vitest. **Backend:** Supabase **srby**, tabela `comercial_painel` (1 documento JSON por cliente, RLS), via `/api/comercial` GET/PUT.
- **Área:** Comercial/CRM (gestão da consultora) + Scripts de venda.
- Leitura: **inteira via cópia** em drkelsopassos.com.br/painel-comercial/ (uids idênticos ao deploy).

Telas:
- `/` painel com abas: **Gargalos** (título, descrição, plano de ação em checklist marcado por semana (segundas-feiras) e linha do tempo de resultados), **Implementações**, **Devolutivas** (avaliação por data: link da conversa, ponto de atenção, sugestão, "visto" pela consultora), **Scripts** (biblioteca de mensagens por categoria, com objetivo e "quando dar preferência"). Formulários de nova categoria, devolutiva e gargalo.
- `/devolutivas`: visão da consultora (só lê e marca "visto").
- `/reuniao`: pauta de reunião com filtro de devolutivas.
- `/login`: só senha. A senha identifica o perfil: **clínica** (vê tudo) ou **consultora** (só `/devolutivas`; gate de rota no `proxy.ts`).
- **Cópia/variação:** mesma família "painel comercial" da MedSales (citado no guia da operação como "Painel Comercial | Gestão / Consultora").
- **Riscos:** os e-mails das contas estão no código publicado no site institucional. A lista guarda links de conversas de pacientes.

## 8. dr-kelso-passos-formulario — Site institucional + ficha de 1ª consulta (**e todo o repositório publicado**)
- **Domínios:** **drkelsopassos.com.br**, www.drkelsopassos.com.br (+ vercel.app). **Último deploy:** 2026-07-09.
- **Tipo:** HTML estático **sem `vercel.json` na raiz**: os 378 arquivos do repositório do cliente estão servidos publicamente.
- **Backend:** nenhum. Integrações: WhatsApp (`wa.me`), vídeos do YouTube, imagens hospedadas em um WordPress na Hostinger.
- **Área:** Site/LP + Pré-consulta (ficha cadastral).

Telas (**inteiras**):
- `index.html` / `lp/index.html`: LP "Especialista em Endometriose em Aracaju/SE" com Sobre, Especialidades (Endometriose, Laparoscopia, Cirurgia Robótica, Histeroscopia, Ginecologia Integrativa, Obstetrícia, Gineco Regenerativa/Estética Íntima, Ultrassom), Sintomas, depoimentos, FAQ, CTAs de WhatsApp, banner de cookies (Aceitar/Recusar). Também há `politica-de-privacidade.html` (2 cópias) e `index.php`.
- `formulario-cadastro.html` (Cadastro de Primeira Consulta): nome, CPF (máscara), RG, nascimento, naturalidade, profissão, estado civil, pai e mãe, e-mail, telefone, contato de recado, CEP e endereço, tipo sanguíneo, alergia (qual), convênio (qual), indicação (quem). **Não envia nada:** só gera PDF local (html2pdf). O botão "Enviar Cadastro" não tem ação.
- `linktree.html` = `links/index.html`: página de links + depoimentos.
- **Riscos (CRÍTICO):** estes arquivos estão **públicos (HEAD 200)**:
  - `POPs/credenciais.md`, `estoque/credenciais.md`, `painel-metas/credenciais.md`, `painel-gestao/credenciais.md` (credenciais; não abertos);
  - `FINANCEIRO 2026.xlsx` (financeiro da clínica) e `Controle de estoque | Dr. Kelso.csv`;
  - `ROTINAS LEE.docx` (documento interno de colaboradora);
  - `.claude/settings.local.json`, `painel-metas/.env.local.example`;
  - `.playwright-mcp/` (79 logs e snapshots de páginas dos painéis, que podem conter nomes de pacientes);
  - `docs/superpowers/*` (specs e planos com a **senha compartilhada da clínica em texto claro** e decisões internas), README do painel-metas com os **tokens dos links das vendedoras**;
  - código-fonte completo de painel-operacao (inclui `SETUP.md` com segredos), painel-metas, painel-comercial, painel-gestão, POPs, estoque, Precificação e **controladoria** (app Next.js "Controladoria — Onda 1: espinha financeira" com DRE, lançamentos, cadastros e recorrência, multi-tenant; **não está entre os projetos da lista** e parece não ter deploy próprio).
- **Ação recomendada:** tirar do ar ou restringir esse deploy, trocar todas as senhas e tokens citados e revisar se houve vazamento. (Nada foi alterado: só leitura.)

## 9. kelso-painel-gestao — Painel de Gestão (BI)
- **Domínios:** kelso-painel-gestao.vercel.app (**sem SSO**, público). **Último deploy:** 2026-07-08.
- **Tipo:** HTML estático + `bi-adapter.js`. **Backend:** Supabase **srby** direto do navegador (anon key + sessão). Fontes: `consultas`, `operacao_fechamentos`, `vendas_servicos`, `fechamento_cirurgia`, `operacao_entradas/saidas`, view `operacao_saldo_servicos`, `gestao_crm_leads` + `gestao_config.crm_pipelines` (CRM, provavelmente Kommo), `gestao_trafego_ads` (Meta Ads), `gestao_ig` (Instagram). A ingestão desses dados acontece fora deste projeto.
- **Área:** Metas/BI.

Telas (**inteiras**):
- `index.html` "Painel de Controle": shell com menu lateral (Visão Geral, Orgânico, CRM, Agendamentos, Conversão/Fechamentos, Financeiro, Bônus, Acessos). Seção **Acessos** editável (+ Nova área, Salvar tudo), guardada em `gestao_config`.
- `dashboard-visao-geral`: filtros de período e canal. Leads, consultas marcadas, fechamentos, faturamento, despesas, lucro. Lista de cirurgias.
- `dashboard-organico`: Instagram com seguidores, posts, visualizações, alcance, visitas, Reels/Estáticos (médias, Top 5, tabela com curtidas, comentários, compartilhamentos e engajamento).
- `dashboard-crm`: funil por data da primeira mensagem, total de leads, consultas agendadas, leads por etapa, tempo médio de interação por etapa.
- `dashboard-agendamentos`: por mês e status, finalizadas e agendadas, comparativo mensal, próximos meses, realizadas por mês.
- `dashboard-fechamentos`: receita, ticket médio, distribuição por tipo, agendamentos → fechamentos, faturamento e procedimentos por mês.
- `dashboard-financeiro`: faturamento vs despesas mensal. Controle de pagamentos (em aberto/parcial/quitado) por paciente.
- `custom-select.js`, `package.json`, `vercel.json` (apoio).
- **Cópia/variação:** réplica do "Painel de Gestão | Dra. Mychelle". O spec prevê 9 seções, mas `dashboard-anuncios.html` (tráfego) e `dashboard-pop.html` **não estão no deploy**.
- **Riscos:** URL pública sem SSO. Depende só da senha e do RLS. Os dashboards mostram nomes de pacientes depois do login.

## 10. kelso-contratos — Sistema de Contratos (assinatura digital)
- **Domínios:** só vercel.app (SSO). O webhook documentado aponta para contratos.drkelsopassos.com.br, **domínio não ligado ao projeto**. **Último deploy:** 2026-07-13.
- **Tipo:** Next.js. **Backend:** Supabase **srby** (projeto "medsalesbr", tabelas com prefixo `contr_`, service/secret key no servidor) + **ZapSign** (envio por WhatsApp ou e-mail, webhook).
- **Área:** Contratos/assinatura.
- Leitura: **parcial** (só ferramenta Vercel, ~2 KB por arquivo; sem cópia pública).

Telas e rotas:
- `/login`: só senha (bcrypt contra todos os usuários ativos), JWT em cookie httpOnly por 15 dias. Papéis **admin** e **recepção**.
- `/dashboard` (resumo), `/novo-documento` (emitir contrato: paciente, procedimento, hospital, data da cirurgia, honorários, reserva, restante e formas de pagamento), `/pacientes` e `/pacientes/[id]` (lista, busca, histórico de documentos).
- `/configuracoes`: aba **Clínica** (razão social, CNPJ, CRM, endereço, DPO, cidade), aba **Documentos** (templates com editor de cláusulas e de placeholders, **versões** com restauração, exportação **.docx**). Também usuários (CRUD).
- APIs: `auth/*`, `clinica`, `contratos/criar` (valida o canal, faz upsert do paciente por CPF, carrega a clínica, renderiza a minuta `contrato-cirurgico`, envia ao ZapSign e grava em termos enviados), `documentos` (+ enviar, arquivo), `pacientes` (+ buscar), `templates` (+ docx, versões, restaurar), `usuarios`, `admin/seed-templates`, `webhooks/zapsign` (doc_signed/refused/deleted, secret opcional).
- **Cópia/variação:** clone do gerador de contratos do **Dr. Rodrigo Pinhabel** (layout idêntico, minuta própria "Contrato de Prestação de Serviços Médicos", que ainda precisa de revisão jurídica). O SETUP fala em "Supabase próprio", mas o código está ligado ao srby compartilhado.
- **Riscos:** login só por senha (identifica o usuário pela senha). Webhook público com secret opcional. Guarda CPF e dados de pacientes no srby.

---

## Funcionalidades por área (grupo kelso)

| Área | Projeto(s) | Principais funcionalidades |
|---|---|---|
| Operação/agenda | kelso-operacao; kelso-controle-horario | Consultas, agenda cirúrgica com Google Calendar, fechamento de cirurgia, exames, cadastro de paciente, catálogos, operadores; ponto (chegada/saída, atraso, meta) e cronômetro de consultas |
| Financeiro | kelso-operacao; kelso-painel-gestao | Entradas/saídas com parcelas de cartão, resumo financeiro, Painel Central (faturado/recebido/em aberto), auditoria de inconsistências; dashboard faturamento × despesas e controle de pagamentos |
| Estoque | kelso-estoque; kelso-precificacao (/estoque); kelso-operacao (Produtos, Injetáveis) | **3 implementações sobrepostas**: consumo por paciente/profissional, lotes FIFO, validade (alertas em faixas), cadeia fria/temperatura, inventário, perdas, cadastro farmacêutico (Anvisa/GTIN), modo equipe, CSV/PDF |
| Precificação / Calculadora | kelso-precificacao; kelso-operacao (/api/calc) | Custo/minuto de estrutura e profissional, custo direto de protocolos/programas, comissões, taxas e impostos, margem/markup, simulador de proposta com desconto e parcelas, propostas por paciente |
| Comercial/CRM | kelso-comercial; kelso-metas (lançamentos) | Gargalos com plano semanal, devolutivas de conversas, pauta de reunião, perfis clínica/consultora; lançamento de consultas/cirurgias/protocolos por consultora |
| Metas/BI | kelso-metas; kelso-painel-gestao | Metas por categoria em 3 níveis, comissões, ranking, simulador, previsibilidade, painel da vendedora com PDI e mural; BI de visão geral, Instagram, funil CRM, agendamentos, fechamentos, financeiro |
| Contratos/assinatura | kelso-contratos | Templates versionados de contrato com placeholders, .docx, envio ZapSign (WhatsApp/e-mail), webhook de status, pacientes por CPF, papéis admin/recepção |
| POPs/rotinas | kelso-pops | POPs com sugestão e aprovação, rotinas por pessoa, checklists por área, solicitações com prazo, alinhamentos, jornada do paciente, modo funcionários |
| Scripts de venda | kelso-comercial (aba Scripts) | Biblioteca de mensagens por categoria, objetivo e "quando usar" |
| Pré-consulta/anamnese | dr-kelso-passos-formulario | Ficha de 1ª consulta (dados pessoais, contato, endereço, tipo sanguíneo, alergias, convênio, indicação) que só gera PDF local |
| Site/LP | dr-kelso-passos-formulario | LP de endometriose, especialidades, depoimentos, FAQ, WhatsApp, linktree, política de privacidade |
| Acompanhamento de paciente | kelso-estoque (retornos sugeridos); kelso-operacao (aplicações) | Sugestão de retorno após N dias, histórico de aplicações por paciente |

**Leitura:** 10/10 projetos mapeados. kelso-contratos ficou **parcial** (sem domínio público e sem cópia). As outras telas foram lidas inteiras, direto ou por cópia idêntica. Todos pertencem ao Dr. Kelso Passos. Fora da lista, o código do app "controladoria" aparece só dentro do deploy do site.
