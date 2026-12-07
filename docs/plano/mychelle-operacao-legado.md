# Painel de Operação da Dra. Mychelle: inventário do legado para a cópia no SaaS

> Levantamento **somente leitura**, feito em 02/12/2026. Nada foi alterado no GitHub nem na Vercel, e nenhum arquivo do repositório foi salvo em disco.
> **Fonte de verdade: o deploy de produção** `mychelle-operacao` (`dpl_CbagVDDTdvag8RBNrKHqWHA7hiY7`, READY, target production). Domínios: `mychelle-operacao.vercel.app` e `operacao.mychelleamaral.com.br` (este segundo segundo o `supabase/DEPLOY.md`).
> Cada arquivo lido teve o SHA-1 conferido com o `uid` do deploy: **todos os 40 arquivos de código/SQL batem (OK)**.
> Segredos, e-mails reais, nomes de pacientes e uuids foram omitidos de propósito. Quando um deles aparece no código, o documento registra só que ele existe.

## ⚠ Alerta de segurança (achado do levantamento, fora do escopo de cópia)

O deploy de produção foi feito pela CLI a partir de uma pasta local (`src/`) e **publicou a pasta inteira como site estático**. Por isso, estes arquivos respondem **HTTP 200 publicamente** em `mychelle-operacao.vercel.app`. Verifiquei só com `HEAD`; **não abri o conteúdo** de nenhum deles:

- `supabase/.env` (257 bytes);
- `supabase/import-*.sql`, `supabase/*.py`, `supabase/rollback-*.json` e `supabase/snapshot-*/**.jsonl`, que contêm dados de pacientes e financeiros;
- `supabase/*.sql` de schema (com o uuid da cliente e o id do projeto Supabase), `apps-script-calendar/calendar.gs` e `deploy.sh`.

O `shared/operacao.js` público ainda traz **em texto puro** a URL do Supabase, a chave publishable, o e-mail da conta única da clínica e a **senha dessa conta** (constante `SENHA_BOOTSTRAP`). Com ela qualquer pessoa obtém uma sessão autenticada no Supabase, e o RLS libera todos os dados da clínica. O `form-resumo-financeiro.html` tem uma segunda senha fixa (`SENHA_RESUMO`).
**Recomendação (decisão da PO/dona):** trocar já a senha da conta Supabase e a senha do Resumo, e redeployar sem `supabase/`, `*.py`, `*.json`, `*.jsonl` e `.env` (com `.vercelignore`). Avaliar também se houve exposição de dados de pacientes (LGPD).

---

## 1. Visão geral

### 1.1 Origem do código: repositório × produção

| | GitHub `brunaamgr/dra-mychelle-amaral`, pasta `mychelle-painel-operacao/` (branch `master`) | Produção (deploy Vercel) |
|---|---|---|
| Último commit na pasta | 24/06/2026 | deploy feito pela CLI, sem git (`meta` vazio) |
| Backend | **Apps Script + planilha** (`shared/operacao.js` de 498 linhas faz `fetch` para o `/exec`, sem nenhum `ACOES.*`) | **Supabase** (`shared/operacao.js` v4 de 3925 linhas, 84 `ACOES.*`) |
| Telas | 15 `.html` | 21 `.html` |

**Conclusão: o repositório está desatualizado e não serve de base para a cópia.** O código-fonte da versão em produção não está em nenhuma branch (procurei `master`, `feat/consulta-salvar-em-pdf`, `feat/tela-reuniao-comercial` e `feat/acompanhamento-mychelle`, e também a árvore inteira do repo). Ele existe só no deploy da Vercel e, provavelmente, na máquina de quem fez o deploy. Todo este documento foi feito sobre a produção.

Diferenças de arquivos:

- **Só na produção:** `form-aplicacoes.html`, `form-dashboard.html`, `form-despesas-fixas.html`, `form-estoque.html`, `form-painel-teste.html`, `form-resumo-financeiro.html`, `form-venda-produto.html`, `preview-despesas-fixas.html`, `preview-nova-despesa.html`, `shared/beneficiario-combobox.js`, `shared/catalogo-despesas.js`, `shared/date-filter.js`, `shared/date-picker.js/.css`, `shared/fonts.css` + 8 `.woff2`, `shared/searchable-select.js`, `apps-script-calendar/calendar.gs` e `supabase/**` (SQL, scripts `.py`, snapshots, rollbacks e `.env`).
- **Só no repositório:** `form-agenda.html` (404 l.), `form-fechar.html` (322 l.), `data/catalogo.js` (201 l.), `.gitignore`. O `form-manual.html` de produção ainda tem link para `form-fechar.html`, que **dá 404 em produção**.
- **Nos dois, mas diferentes** (linhas repo → produção): `index.html` 362 → 1499; `form-nova-consulta.html` 274 → 1783; `form-entradas.html` 353 → 701; `form-historico-entradas.html` 296 → 1146; `form-historico-saidas.html` 297 → 760; `form-saidas.html` 177 → 493; `form-orcamento.html` 317 → 455; `form-orcamentos-abertos.html` 348 → 484; `form-historico-laboratorio.html` 327 → 319; `form-laboratorio.html` 259 → 253; `form-manual.html` 409 → 407; `shared/operacao.js` 498 → 3925; `shared/edit-modal.js` 229 → 258; `shared/form-style.css` 136 → 166; `shared/month-filter.js` 138 → 141. `deploy.sh` (105) e `shared/password-toggle.js` (118) têm o mesmo número de linhas; o conteúdo não foi comparado.
- `vercel.json`: no repo há `X-Frame-Options: DENY`; em produção virou `Content-Security-Policy: frame-ancestors 'self' https://acompanhamentos.mychelleamaral.com.br https://acompanhamento-mychelle.vercel.app`, para permitir o embed de Agendamentos no app de Acompanhamento.
- `package.json` existe no repo e no `src/` do deploy, mas não é servido (404). No repo, a descrição ainda fala em "formulários que alimentam a planilha Geral via Apps Script".
- Backend antigo no repo: `apps-script-operacao/operacao-mychelle.gs` e `_v1-deprecated-operacao-mychelle.gs` (com `_README-DEPRECATED.md`).

### 1.2 Arquivos do deploy de produção (com nº de linhas)

**Páginas (21):**

| Arquivo | Linhas | `<title>` | Gate (`Op.gateAcesso`) | No menu? |
|---|---|---|---|---|
| `index.html` | 1499 | Operação · Dra. Mychelle Amaral | (login próprio) | é o hub |
| `form-nova-consulta.html` | 1783 | Agendamentos · Dra. Mychelle | `agendamentos` | sim |
| `form-orcamento.html` | 455 | Orçamentos · Dra. Mychelle | `orcamentos` | sim |
| `form-orcamentos-abertos.html` | 484 | Orçamentos em Aberto · Dra. Mychelle | `orcamentos_abertos` | via Orçamentos |
| `form-laboratorio.html` | 253 | Laboratório · Dra. Mychelle | `exames` | sim ("Exames") |
| `form-historico-laboratorio.html` | 319 | Histórico Laboratório · Dra. Mychelle | `exames` | via Laboratório |
| `form-entradas.html` | 701 | Entradas · Dra. Mychelle | `entradas` | sim |
| `form-historico-entradas.html` | 1146 | Histórico de Entradas · Dra. Mychelle | `entradas` | via Entradas e via alerta do hub |
| `form-saidas.html` | 493 | Saídas · Dra. Mychelle | `saidas` | sim |
| `form-historico-saidas.html` | 760 | Histórico de Saídas · Dra. Mychelle | `saidas` | via Saídas |
| `form-despesas-fixas.html` | 447 | Despesas Fixas · Dra. Mychelle | `saidas` | via Saídas |
| `form-dashboard.html` | 4408 | Painel Central · Dra. Mychelle | `painel_central` | sim |
| `form-resumo-financeiro.html` | 928 | Resumo Financeiro · Dra. Mychelle | `resumo_financeiro` (+ senha extra) | sim |
| `form-aplicacoes.html` | 391 | Baixa de estoque · Dra. Mychelle | **nenhum** | sim ("Estoque") |
| `form-estoque.html` | 668 | Estoque · Dra. Mychelle | **nenhum** | via ícone em Baixa de estoque |
| `form-manual.html` | 407 | Manual Operacional · Dra. Mychelle | `manual` | **não** (só pela URL) |
| `form-venda-produto.html` | 470 | Venda de Produto · Dra. Mychelle | **nenhum** | **não** (página órfã, ninguém linka) |
| `form-painel-teste.html` | 510 | Painel Central (teste) · Dra. Mychelle | **nenhum** | **não** (órfã) |
| `preview-despesas-fixas.html` | 403 | Preview · Despesas Fixas · Dra. Mychelle | não usa Supabase | **não** (protótipo com dados fictícios) |
| `preview-nova-despesa.html` | 506 | Preview — Nova despesa · Dra. Mychelle | não usa Supabase | **não** (protótipo) |

O id `estoque_lotes` existe em `Op.TELAS`, mas `form-estoque.html` não chama o gate. Mesma situação para `estoque` e `form-aplicacoes.html`.

**Compartilhados (`shared/`):** `operacao.js` 3925, `beneficiario-combobox.js` 490, `searchable-select.js` 325, `date-filter.js` 262, `edit-modal.js` 258, `catalogo-despesas.js` 245, `date-picker.js` 210, `month-filter.js` 141, `password-toggle.js` 118, `form-style.css` 166, `fonts.css` 96, `date-picker.css` 65, e 8 fontes `.woff2` em `shared/fonts/`.
**Infra/SQL:** `vercel.json` 27, `deploy.sh` 105, `package.json` (não lido em produção; o do repo tem 7), `apps-script-calendar/calendar.gs` 200, `supabase/schema.sql` 474, `supabase/estoque.sql` 145, `supabase/agenda-google.sql` 66, `supabase/agenda-emails-time.sql` 58, `supabase/migration-ids-vendas.sql` 62, `supabase/DEPLOY.md` 66. Há ainda ~30 scripts `.py`, 3 `import-*.sql`, 9 `rollback-*.json`, 12 pastas `snapshot-*` e `.env`, que **não foram abertos** (dados ou segredo).

### 1.3 Bibliotecas externas (CDN)
- **Uma só:** `https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2` (UMD, expõe o global `supabase`). Sem versão exata e sem SRI. Está em todas as páginas, menos nos dois `preview-*`.
- Não há jQuery, framework, Chart.js nem ícones externos: os ícones são SVG montados por `Op.makeIcon` (clock, pencil, trash, check, x, history).

### 1.4 Fontes e cores
- `shared/fonts.css` usa fontes self-hosted (`.woff2` em `shared/fonts/`): **Cormorant Garamond** (serif dos títulos), **Inter** e **Poppins**.
- Variáveis em `shared/form-style.css` (tema claro "terracota"):
  `--gold:#9b514c; --gold-light:#c47a73; --gold-dark:#7a3f3b; --dark:#ffffff; --darker:#fafafa; --white:#2c2c2c` (o nome está invertido: "white" é a cor do texto escuro); `--text:#5a5a5a; --muted:#9a9a9a; --card-bg:rgba(155,81,76,.04); --card-border:#e6e6e6; --success:#2ecc71; --danger:#e74c3c; --warning:#f39c12; --info:#3498db; --serif:'Cormorant Garamond','Palatino Linotype','Book Antiqua',Palatino,serif`.
- `<meta name="theme-color" content="#9b514c">` em todas as páginas. O toast usa `#e74c3c` (erro), `#f39c12` (aviso) e `#2ecc71` (sucesso).
- Cada página tem o seu próprio bloco `<style>` além do `form-style.css`.

### 1.5 Navegação
- `index.html` é o **hub**: login + cartões. Cada tela tem uma topbar com link de volta para `index.html`.
- Links entre telas: Entradas ↔ Histórico de Entradas; Saídas → Despesas Fixas e Histórico de Saídas; Laboratório ↔ Histórico Laboratório; Orçamentos → Orçamentos em Aberto; Baixa de estoque → `form-estoque.html` (ícone de relógio "controle de lotes"); o alerta do hub leva a `form-historico-entradas.html?statusPgto=aguardando`.
- Cartão externo: "Respostas Pré-anamnese" → `https://respostaspreanamnese.mychelleamaral.com.br/` (nova aba). No SaaS, com a funcionalidade `operacao.preanamnese` ligada, abre `/operacao/pre-anamnese` (PN01).
- `form-orcamento.html` tem link para `https://termos.mychelleamaral.com.br/`.

### 1.6 PWA / manifest
**Não existe**: não há `manifest`, service worker nem ícones de app. Só a `theme-color` e `viewport-fit=cover`.

### 1.7 `vercel.json` (produção)
- `cleanUrls: true`, `trailingSlash: false`. Sem rewrites e sem redirects.
- Headers em `/(.*)`:
  - `Content-Security-Policy: frame-ancestors 'self' https://acompanhamentos.mychelleamaral.com.br https://acompanhamento-mychelle.vercel.app`
  - `X-Content-Type-Options: nosniff`
  - `Referrer-Policy: strict-origin-when-cross-origin`
- `/shared/(.*)` e `/data/(.*)`: `Cache-Control: public, max-age=300, must-revalidate`. O cache-busting é por query (`?v=126` no `operacao.js`, `?v=9` no CSS etc.).
- Não há CSP de script/style: hoje tudo inline é permitido.

### 1.8 Deploy (`deploy.sh`)
Script bash que trava o projeto Vercel pelo nome. Ele confere `.vercel/project.json`, pede confirmação (`--yes` pula e `--dry` só simula) e roda `vercel --prod --yes --scope $TEAM`. O cabeçalho conta que em 14/06/2026 um `vercel --prod` errado sobrescreveu o site de outro cliente (Dr. Rodrigo Pinhabel). O script **não filtra arquivos**, e é daí que vem a exposição de `supabase/`.

---

## 2. Login, operadoras e perfis

### 2.1 Como se entra (`index.html` + `Op.loginPorSenha`)
1. **Tela de login** (`#loginOverlay`) com logo em texto "Dra. Mychelle Amaral", subtítulo "Painel de Operação", um único campo `password` (placeholder "Sua senha", `required autofocus`), o erro "Senha incorreta." e o botão "Entrar". **Não há campo de e-mail nem lista de operadoras.**
2. A operadora digita **só a senha dela**. `loginPorSenha` faz o seguinte:
   - se não existe sessão Supabase, faz `signInWithPassword` com a **conta única da clínica**, usando o e-mail e a senha fixos no JS (`CLIENTE_PADRAO_EMAIL` / `SENHA_BOOTSTRAP`). Se falhar: "Painel indisponível, contate a administradora";
   - lê as operadoras em `operacao_config.dados.operadoras`;
   - calcula o SHA-256 (hex, WebCrypto) da senha digitada e procura a operadora com o mesmo `senhaHash`;
   - **porta dos fundos:** se nenhuma operadora tem senha e a senha digitada é a `SENHA_BOOTSTRAP`, entra como "Administradora";
   - se não encontra: "Senha incorreta". Senha vazia: "Digite a senha".
3. Em caso de sucesso, grava o nome em `localStorage['mychelle_op_nome']` e a validade em `localStorage['mychelle_op_exp']` (**30 dias**). Ele migra automaticamente o valor antigo que ficava em `sessionStorage`.
4. Boot do `index.html`: se há sessão Supabase **e** nome guardado, vai direto ao hub; senão, mostra o login.
5. **Sair** (botão "Sair"): limpa o storage e os caches (`_operadorasCache`, `_cacheNaoOp`), roda `sb.auth.signOut()` e recarrega a página.
6. **Gate de sessão nos forms** (`_gateSessao`, no `DOMContentLoaded`): se a página tem `#acessoBloqueado` e não há sessão ou nome, mostra o bloqueio e esconde `#formWrap`.

O comentário de cabeçalho do `operacao.js` ainda fala em "conta única + SELEÇÃO DE NOME (Decisão H)", e o `DEPLOY.md` em "Login com e-mail → escolher operadora". **O fluxo atual é só a senha por operadora.** A seleção de nome foi substituída (o código confirma).

### 2.2 Estrutura da operadora (`operacao_config.dados.operadoras[]`, JSON)
`{ nome, consultora, senhaHash, email, admin: true|ausente, telas: [ids]|ausente, categoriasOcultas: [nomes]|ausente }`.
- `salvarOperadoras(lista)` substitui a lista inteira. Ele relê a linha (`cliente_id, dados`), preserva as outras chaves de `dados` e faz UPDATE por `cliente_id`, ou INSERT quando não há linha (o `cliente_id` vem do DEFAULT `public.meu_cliente_id()`).
- Fallback quando a config não existe ou dá erro: `[{ nome: 'Bruna (Gestora)', consultora: '' }]`.
- **Flag "consultora":** é o rótulo de comissão. `_consultoraAtual()` devolve o `consultora` da operadora logada, que é gravado nas colunas `consultora` de `consultas`, `fechamento_cirurgia` e `vendas_servicos`, usadas nas metas e comissões do painel-metas. A UI atual de cadastro **não pede mais a consultora** (o texto do modal ainda cita); a lista mostra "Consultora: X" só se o campo existir. (não confirmado se ainda há alguma tela que edite `consultora`)

### 2.3 "Telas controláveis" (`Op.TELAS`)
| id | rótulo | href |
|---|---|---|
| `agendamentos` | Agendamentos | form-nova-consulta.html |
| `orcamentos` | Orçamentos | form-orcamento.html |
| `orcamentos_abertos` | Orçamentos em Aberto | form-orcamentos-abertos.html |
| `entradas` | Entradas | form-entradas.html |
| `saidas` | Saídas | form-saidas.html |
| `painel_central` | Painel Central | form-dashboard.html |
| `exames` | Exames | form-laboratorio.html |
| `resumo_financeiro` | Resumo Financeiro | form-resumo-financeiro.html |
| `manual` | Manual Operacional | form-manual.html |
| `estoque` | Estoque (aplicação) | form-aplicacoes.html |
| `estoque_lotes` | Estoque (lotes) | form-estoque.html |

**Regras de `temAcesso(telaId)`:**
- sem nome logado → `true`;
- nome "Administradora" → `true`;
- erro ao ler a config → `false`;
- operadora não encontrada → `false`;
- `admin === true` → `true`;
- sem array `telas` → `false`;
- senão, `telas` contém o id.

**`gateAcesso(telaId)`** esconde o `body` (`visibility:hidden`) durante a checagem. Se negar, mostra o toast "Sem acesso a essa tela" e redireciona para `index.html`.

No hub, `filtrarCardsPorPermissao()` esconde cada `.card-hub` cujo `href` esteja em `Op.TELAS` sem acesso. O cartão externo de Pré-anamnese **não é controlado**.

**`categoriasOcultasDaLogada()`:**
- admin e "Administradora" → `[]`;
- erro ou operadora não encontrada → `['Sócios e distribuição de lucros']` (fail-safe);
- senão → `categoriasOcultas` da operadora.

O Histórico de Saídas usa isso para esconder as retiradas de sócios.

### 2.4 O que cada perfil vê
- **Administradora** (`admin:true`, ou o bootstrap "Administradora", ou qualquer pessoa enquanto nenhuma operadora tem senha): todas as telas, a aba "Operadoras" das Configurações e as retiradas de sócios.
- **Operadora comum:** só os cartões e as telas do seu array `telas`. Vê a engrenagem com todas as abas **menos** "Operadoras" e pode editar catálogos, categorias de despesa, regras financeiras e agenda.
- **Operadora sem `telas`:** não acessa nenhuma tela controlada. Continua acessando `form-aplicacoes`, `form-estoque`, `form-venda-produto` e `form-painel-teste`, que **não têm gate**.
- O alerta de pagamentos pendentes do hub só aparece para quem tem acesso a `entradas`.

---

## 3. Telas

Ordem do menu do hub (3 linhas de cartões separadas por `.secao .linha`):
1. **Linha 1, fluxo comercial:** Agendamentos → Orçamentos → Exames.
2. **Linha 2, financeiro:** Entradas → Saídas → Painel Central.
3. **Linha 3, operação/consulta:** Respostas Pré-anamnese (externo) → Resumo Financeiro → Estoque.

As seções de cada tela vêm logo depois do hub, agrupadas assim: comerciais e estoque (3.2), Painel Central (3.3) e financeiro/laboratório/protótipos/componentes (3.4). Use a tabela 1.2 para achar cada uma.

### 3.1 Hub `index.html` (login + menu + Configurações)

**Layout:**
1. Overlay de login (descrito em 2.1).
2. `#app`, inicialmente com `display:none`.
3. **Topbar** (`header.topbar-hub`):
   - marca: "**Dra. Mychelle Amaral**" com o subtítulo "Operação · Mychelle Amaral";
   - à direita, um ícone com a inicial da operadora e "Logada: **{nome}**" (placeholder `·`);
   - botão engrenagem (title "Configurações de catálogos") e botão "Sair".
4. `h1.hub-title` "Gestão Operacional".
5. **Alerta de pendentes** (`#alertaPendentes`, `role=status`):
   - ícone "!" e a mensagem "**N pagamentos** venceram sem confirmação (R$ X). Confirme se entraram." (singular: "**1 pagamento** venceu …");
   - link "Conferir agora" para `form-historico-entradas.html?statusPgto=aguardando`;
   - regra: chama `listarRecebimentos {limit:5000}` e filtra `statusPagamento==='aguardando'` com `data <= hoje`; o total soma os `valor`;
   - só aparece se `temAcesso('entradas')`; falhas são silenciosas;
   - o comentário diz que cartão de crédito nunca aparece aqui (o Sicredi credita automaticamente).
6. **Cartões** (rótulo / descrição literal):
   - Agendamentos: "Agendar consulta com tipo (Clínica, Check-Up, Procedimento, Acompanhamento...), data, status e reserva."
   - Orçamentos: "Registrar novo orçamento, pode marcar como Em aberto, Fechado (com formas de pagamento) ou Perdido."
   - Exames: "Citologia, captura híbrida e demais exames com local, tipo de atendimento e situação."
   - Entradas: "Lançar recebimento vinculado a serviço da paciente com forma de pagamento, parcelas e NF."
   - Saídas: "Despesa com descrição, subcategoria, valor e forma de pagamento."
   - Painel Central: "Visão consolidada por tipo de serviço: Consultas, Acompanhamentos, Protocolos, Cirurgias e Produtos."
   - Respostas Pré-anamnese: "Ver as respostas do questionário preenchido pelas pacientes antes da consulta."
   - Resumo Financeiro: "Entradas vs Saídas do período, total, lucro e margem, com listas e busca."
   - Estoque (com badge): "Registra aplicação em paciente com baixa FIFO automática. O reloginho em cima leva pro controle de lotes."
   - Todos terminam com a seta "→".
7. **Badge do Estoque:**
   - chama `alertasEstoque {}`; total = `vermelho + amarelo`;
   - a classe é `vermelho` se `vermelho > 0`, senão `amarelo`;
   - title "N crítico(s) · M alerta(s)"; fica oculto se o total for 0 ou der erro.

**Modal "Configurações" (engrenagem, `#modalEngrenagem`):**
- Título "Configurações", subtítulo "Edite os menus suspensos que aparecem nos formulários.". Botão final "Fechar".
- **Abas** (`data-cat`), na ordem: Operadoras (`__operadoras__`, **só admin**), Acompanhamentos (`tipos_acompanhamento`, aba ativa inicial), Protocolos (`tipos_protocolos`), Procedimentos (`tipos_procedimentos`), Cirurgias (`tipos_cirurgias`), Tipos de consulta (`tipos_consulta`), Tipos de atendimento (`tipo_atendimento`), Exames Lab (`laboratorios`), Locais Lab (`locais_laboratorio`), Profissionais (`profissionais`), Produtos (`produtos`), Formas de pagamento (`formas_pagamento`), Categorias de despesa (`__categorias_despesa__`), Regras financeiras (`__regras_financeiras__`) e Agenda (`__agenda__`).
- **Regra de admin no modal:**
  - admin quando `eu.admin === true`, ou o nome é "Administradora", ou **nenhuma operadora tem senha**;
  - quem não é admin não vê a aba Operadoras;
  - em caso de erro, a aba fica visível (fail-open).

**Pane "Catálogo genérico"** (todas as abas de catálogo):
- Texto: "As alterações são gravadas direto no banco (tabela de catálogos) e valem na hora pra todos os formulários, e também pra tela de preços do painel de metas (Tipos de consulta)."
- Lista: estado inicial "Carregando...", vazio "Sem itens cadastrados, adicione abaixo".
- Cada item tem "✎" (Editar) e "×" (Remover).
- **Editar** é inline: Enter ou blur salvam, Esc cancela. Chama `servicoRenomearItem {tipo, antigo, novo}`. Toast "Renomeado: A → B".
- **Remover** abre o confirmModal: título "Remover item?", subtítulo = item, mensagem "Só sai da lista suspensa. Registros antigos preservam o nome.", botão "Remover" (perigo). Chama `servicoRemoverItem {tipo, item}`. Toast "Removido: X".
- **Adicionar:** input "Adicionar novo item" + botão "+ Adicionar". Chama `servicoAdicionarItem {tipo, item}`. Toast "Adicionado: X".
- Os itens vêm de `Op.listarDropdown(tipo)`, que chama `listarServicos {tipo}`; se vier vazio, usa o fallback `DROPDOWNS_DEFAULT` (ver 3.1.1).

**Pane "Operadoras"** (só admin):
- Texto: "Cadastre aqui as pessoas que vão usar o painel. Cada operadora tem **a sua senha**, é o que ela digita na tela de entrada, e é isso que identifica quem entrou. A **Consultora** é o rótulo que vai pro campo de comissão nas vendas (pode ser o mesmo nome, mais curto)."
- Lista: "Carregando...", vazio "Nenhuma operadora cadastrada. Adicione a primeira abaixo.".
- Cada linha mostra:
  - nome em negrito;
  - uma linha meta com e-mail, "Consultora: X" e "✓ senha cadastrada" ou "⚠ sem senha, não entra no painel";
  - um chip: "Administradora" (fundo `--gold`), "N tela(s) liberadas" (azul `#e2ecfa`/`#2c4e7c`) ou "Acesso total (legado)" (amarelo `#fef3d7`/`#a67a20`).
- Botões da linha: "⚙" (Permissões), "🔑" (Definir/Trocar senha) e "×" (Remover).
- **🔑 Senha:** abre um `prompt()` nativo: "Nova senha para "{nome}":\n\nA operadora usa essa senha na tela de entrada.".
  - Validações: vazia → aviso "Senha vazia, cancelado"; menos de 4 caracteres → "Senha muito curta (mínimo 4)"; hash igual ao de outra operadora → "Essa senha já está em uso por outra operadora, escolha outra"; igual à bootstrap → "Essa senha é reservada pelo sistema, escolha outra".
  - Sucesso: "Senha atualizada para {nome}".
- **× Remover:** confirmModal "Remover operadora?", mensagem "Ela perde o acesso ao painel. Registros antigos preservam o nome nos históricos.". Se for a última admin: "Não dá pra remover a última administradora, promova outra operadora a admin antes". Sucesso: "Removida: X".
- **Adicionar:** inputs "Nome (ex: Amanda)", "Email" e "Senha" + botão "+ Adicionar". Dica: "Depois de adicionar, use o ícone ⚙ pra marcar como Administradora ou escolher quais telas ela pode ver."
  - Validações: "Preencha o nome"; "Preencha o email"; "Defina a senha (é o que ela vai digitar no login)"; "Senha muito curta (mínimo 4)"; "Já existe operadora com esse nome"; "Já existe operadora com esse email"; senha repetida ou reservada (mesmas mensagens acima).
  - Sucesso: "Adicionada: {nome}, configure as permissões agora". Em seguida abre o modal de Permissões automaticamente.

**Modal "Permissões · {nome}"** (montado em JS):
- Subtítulo: "Email pra identificação, tipo de acesso e quais telas essa pessoa pode ver."
- Campo **Email** (placeholder com um e-mail de exemplo da clínica).
- Toggle **Administradora**: "Vê e edita tudo, inclusive Configurações. Ignora a lista de telas abaixo." Quando ligado, marca e desabilita todas as telas.
- Seção "**Esconder categorias**", checkbox "**Retiradas de sócios**": "No Histórico de Saídas, esconde qualquer linha da categoria "Sócios e distribuição de lucros" (e ela some do total exibido)."
- Seção "**Telas liberadas**": grade 2 colunas com um checkbox por item de `Op.TELAS`. Operadora nova começa **vazia**.
- Botões "Cancelar" e "Salvar". Clicar fora fecha.
- No Salvar:
  - relê do banco;
  - valida e-mail duplicado ("Já tem outra operadora com esse email");
  - impede tirar a última admin ("Não dá pra remover a última administradora, pelo menos uma operadora precisa continuar como admin");
  - grava `admin` **ou** `telas`, e `categoriasOcultas`;
  - toast "Permissões salvas".

**Pane "Categorias de despesa"** (árvore categoria → subcategorias):
- Texto: "Categorias e subcategorias que aparecem nos formulários de despesa. Clique numa categoria pra ver e editar as subcategorias dela. Apagar uma categoria remove ela e todas as subs, os lançamentos já feitos no histórico continuam intactos."
- Vazio: "Nenhuma categoria cadastrada, adicione abaixo ou use "Preencher com padrão"". **Não há botão "Preencher com padrão" nesta tela** (não confirmado onde está; o `catalogo-despesas.js` faz seed automático).
- Cada categoria mostra checkbox, "▸", nome, "· N subs", "✎" e "×".
- Cada sub mostra checkbox, nome, "✎" e "×", mais o input "Nova subcategoria" com botão "+ Adicionar sub".
- Edição inline com ✓ (verde `#2b7a4b`) e ×: Enter salva, Esc cancela. Toast "Renomeado".
- Barra de seleção em massa: "N selecionado(s) (X categoria(s) + Y sub(s))", botões "Limpar" e "Excluir selecionados". O confirm diz "Excluir em massa?" / "N iten(s) selecionado(s)" / "Vai apagar X categoria(s) e Y subcategoria(s) selecionada(s). Os lançamentos já feitos no histórico continuam intactos." / "Excluir tudo". Toast "N iten(s) removidos".
- Remover categoria: "Remover categoria?" com a mensagem "A categoria tem N subcategoria(s), que também serão apagadas. Os lançamentos já feitos no histórico continuam intactos." (ou só a segunda frase). Toast "Categoria removida".
- Remover sub: "Remover subcategoria?" / "Ela some da lista. Os lançamentos já feitos no histórico continuam intactos.". Toast "Removido".
- Adicionar categoria: input "Nova categoria de despesa" + "+ Adicionar categoria". Toast "Categoria adicionada". Sub: "Subcategoria adicionada".
- Ações: `listarCatalogoDespesa`, `cadastrarCategoriaDespesa`, `atualizarCategoriaDespesa`, `removerCategoriaDespesa`, `cadastrarSubcategoriaDespesa`, `atualizarSubcategoriaDespesa`, `removerSubcategoriaDespesa`, além de `Op.getCatalogoDespesas()` e `Op.invalidarCacheCatalogo()` (de `catalogo-despesas.js`).

**Pane "Regras financeiras":**
- Texto: "Ajustes que mudam como o painel entende as datas de despesas e recebimentos parcelados."
- Campo "**Dia de corte do cartão**": number 1–31, sufixo "dia do mês", botão "Salvar". Padrão **8**.
- Ajuda: "Compras no cartão feitas **até esse dia** caem na fatura desse mês. Depois desse dia, vão pra fatura do próximo mês. Vale pra cartão à vista *e* parcelado. A competência da despesa sempre é o mês da compra (não muda)."
- Erros: "Dia inválido (1 a 31)" e "Erro: …". Sucesso: "Dia de corte atualizado".
- Ações: `getConfig` e `setConfig('dia_corte_cartao')`.

**Pane "Agenda":**
- Texto: "Emails do **time interno** que devem receber os agendamentos da Dra. na agenda do Google. Um por linha (ou separados por vírgula). Vale pra **todos os agendamentos novos**, e não é enviado pra paciente."
- Textarea "**Emails do time**" (5 linhas, placeholder com dois e-mails de exemplo) e botão "Salvar".
- Ajuda: "Deixe em branco pra **desligar**: sem emails, nenhum agendamento vai pra agenda. Cada pessoa da lista recebe o convite dos eventos no email dela."
- Normalização: separa por espaço, vírgula, ponto e vírgula ou quebra de linha; passa para minúsculas; remove repetidos; valida com a regex `^[^@\s]+@[^@\s]+\.[^@\s]+$`.
- Status: "N endereço(s) ignorado(s) (inválido(s) ou repetido(s))". Erro "Nenhum email válido na lista".
- Sucesso: "Agenda: N emails salvos" ou "Agenda desligada (sem emails)".
- Grava `setConfig('agenda_emails', lista separada por vírgula)`, lida pelo trigger de agenda (ver seção 6).

**Contagem CSP do `index.html`:** 1 `<style>`, 28 `style=""`, 1 `<script>` inline (~1100 linhas), 0 `on*=`, 44 `style.cssText`, 1 `innerHTML` (mensagem do alerta com `<strong>`) e 1 `prompt()` nativo.

#### 3.1.1 Fallbacks de catálogos (`DROPDOWNS_DEFAULT` em `operacao.js`)
Usados quando a tabela `catalogos` não tem itens para o tipo:
- `procedimentos`: Consulta ginecológica, Retorno, Preventivo, Radiofrequência íntima, Histeroscopia, Colposcopia, Inserção DIU, Cauterização, Acompanhamento candidíase / vaginose 3 meses, Acompanhamento candidíase / vaginose 6 meses.
- `tipos_acompanhamento`: Candidíase, Vaginose, Menopausa, SOP, Endometriose, Emagrecimento.
- `tipos_protocolos`: Clareamento íntimo, Flacidez.
- `tipos_cirurgias`: Histeroscopia diagnóstica, Histeroscopia cirúrgica, Conização, Curetagem uterina, Perineoplastia, Ninfoplastia, Laqueadura tubária, Histerectomia, Videolaparoscopia, Miomectomia, Retirada de cisto ovariano.
- `laboratorios`: Citologia em meio líquido, Citologia em lâmina, Captura híbrida, Biópsia, Cultura vaginal.
- `locais_laboratorio`: Lavoisier, Bronstein, Mychelle.
- `tipo_atendimento` (e o alias `tipos_atendimento`): Particular, Convênio.
- `tipos_consulta`: Consulta clínica, Check-Up Ginecológico, Consulta, Retorno, Procedimento, Preventivo.
- `tipos_procedimentos`: Radiofrequência, Ledterapia, Laser C02, PDRN, Microagulhamento, Peeling.
- `status_consulta`: Agendada, Confirmada, Consulta finalizada, Faltou, Remarcada, Cancelada.
- `situacao_procedimento`: Marcado, Realizado, Faltou, Remarcado, Cancelado.
- `situacao_orcamento`: Em aberto, Aceito, Recusado.
- `formas_pagamento`: Pix, Cartão de crédito, Cartão de débito, Dinheiro, Transferência, Boleto.
- `subcategorias_saida`: Aluguel, Utilidades, Equipamentos, Insumos, Marketing, Salários, Impostos, Manutenção, Educação / Cursos, Outros.
- `status_protocolo`: Fechado, Em andamento, Concluído, Cancelado.

Os `status_*` e `situacao_*` são "lógicos" e só existem no código. O `schema.sql` faz o seed de `catalogos` com o `cliente_id` explícito da Mychelle (inclui `profissionais`: "Dra. Mychelle Amaral" etc.).

#### 3.1.2 Utilitários globais do `Op` usados pelas telas
- `Op.toast(msg, 'sucesso'|'erro'|'aviso')`: caixa fixa no rodapé com borda colorida; some em 3 s.
- `Op.confirmModal.open({titulo, subtitulo, mensagem, confirmLabel, perigo, onConfirm})` e `Op.editModal.open(...)` (de `edit-modal.js`, que injeta `<style>` via JS).
- **Autocomplete de paciente** (`Op.setupPacienteAutocomplete({input, hidden, onPick, onNotFound})`):
  - carrega `listarPacientes` uma vez (cache); debounce de 180 ms; mínimo 2 caracteres;
  - busca fuzzy com Levenshtein: exato 1.0, prefixo 0.95, substring 0.9, todos os tokens 0.85, senão a melhor similaridade por palavra; limiar 0.55; até 8 itens;
  - mostra o nome em title case e a porcentagem ("~NN% similar" em laranja se o score estiver entre 0.55 e 0.85);
  - botão "×" por item remove a paciente (confirm "Remover {Nome}?" / "A paciente será apagada do cadastro. Só é permitido se ela não tem nada vinculado (consultas, orçamentos, pagamentos etc). Ação irreversível."; se recusado: "Não é possível remover");
  - vazio: "Nenhuma paciente encontrada para "X"";
  - sem match exato, mostra o botão "+ Cadastrar "X" como nova paciente";
  - o `hidden` recebe o nome original e `dataset.id` recebe o código P####.
- `Op.checarDuplicata(nome)`: fuzzy com limiar 0.75, até 3 similares não exatos.
- Formatação: `fmtMoeda` → "R$ 1.234,56"; `fmtData` → "dd/mm/aaaa" (vazio vira "," no fonte); `titleCase` mantém minúsculas as partículas de/da/do/das/dos/e/di/du/del/la/le/van/von.
- `Op.getConfig()` / `Op.setConfig()` com cache; padrão `{dia_corte_cartao:'8'}`.
- `Op.getCategoriasNaoOperacionais()`: categorias com `naoOperacional===true`; fallback "Sócios e distribuição de lucros".
- **BroadcastChannel `mychelle-op-mutacoes`:** depois de cada ação mutante, o `callApi` emite `{acao, at}`. Mutante é a que casa com a regex `^(cadastrar|atualizar|remover|salvar|despesa|recebimento|novaConsulta|orcamento|vendaProduto|fechar|mover|forcar|gerarPendentes)`; ações como `antecipacao`, `laboratorio`, `servicoAdicionarItem`, `confirmarRecebimento`, `ajustarValorServico`, `separarExcesso…`, `cancelarFechamento…`, `reabrirOrcamento`, `entrarEstoque`, `saidaEstoque`, `aplicarInjetavel` e `setConfig` **não** emitem. As telas escutam com `Op.onMutacaoExterna(cb)` (debounce de 400 ms).
- **Armazenamento local:** `localStorage` `mychelle_op_nome` e `mychelle_op_exp`; `sessionStorage` `op_resumo_ok` (Resumo Financeiro). As outras chaves de cada tela estão nas seções delas.


### 3.2 Telas comerciais, estoque e manual


Fonte: arquivos servidos em produção (`mychelle-operacao.vercel.app`), conferidos por SHA-1 com o deploy `dpl_CbagVDDTdvag8RBNrKHqWHA7hiY7`. Todos os textos entre aspas são literais do código.

Padrões comuns a todas as telas desta seção:
- `<head>`: `meta theme-color #9b514c`, `shared/fonts.css?v=1`, `shared/form-style.css?v=9`, `@supabase/supabase-js@2` via jsDelivr (versão flutuante, sem SRI), `shared/operacao.js?v=126`.
- Topbar: link "← Voltar" (para `index.html`), título `<strong>` + `<small>` subtítulo, e "Logada: **{nome da operadora}**" (`#opNome`).
- Guarda de acesso: `Op.getOperadorAtual()`; sem `hash`/`nome` mostra o bloco `#acessoBloqueado` ("Acesso restrito" / "Você precisa entrar pelo painel principal primeiro.", com link para `index.html`) e esconde o formulário. Com operadora, chama `Op.gateAcesso('<chave>')` (chave da tela controlável).
- Toasts via `Op.toast(msg, 'sucesso'|'erro')`; confirmações via `Op.confirmModal` (quando usado, indicado na tela).
- Autocomplete de paciente via `Op.setupPacienteAutocomplete({input, hidden, onPick, onNotFound})`; modal de cadastro rápido de paciente chama `cadastrarPaciente`.

---

#### form-nova-consulta.html: "Agendamentos"

Arquivo: 1.783 linhas. `<title>Agendamentos · Dra. Mychelle</title>`.
Inclui: supabase-js@2 (CDN), `shared/operacao.js?v=126`, `shared/searchable-select.js?v=7`, `shared/edit-modal.js?v=3`, `shared/date-picker.js?v=3`; CSS `fonts.css?v=1`, `form-style.css?v=9`, `date-picker.css?v=1`.
Contagens: 1 bloco `<style>` (linhas 16-118, ~100 regras), 28 atributos `style=""` no HTML, 3 `<script>` inline (marcação `embed` no `<head>`, script principal 383-1736, script de altura/postMessage 1738-1780), 2 handlers `onclick=` (`resetar()` e `location.href='index.html'` na tela de sucesso). Muito estilo dinâmico via `el.style.cssText` (linhas de forma de pagamento, observações na agenda).
Gate: `Op.gateAcesso('agendamentos')`.

##### Propósito
Criar (e editar) agendamentos de Consulta, Acompanhamento, Protocolo e Cirurgia, com registro opcional de pagamento (reserva ou total) que vira recebimentos (RC) no financeiro. Ao lado, uma agenda semanal (seg-sáb) só de visualização, cujo clique em um bloco abre o agendamento em modo edição.

##### Topbar
"← Voltar" · **Agendamentos** / "Consultas, protocolos, cirurgias e procedimentos" · "Logada: {operadora}".

##### Layout (ordem)
1. Cabeçalho do form: `h2#tituloForm` "Novo agendamento" (em edição: "Editar agendamento"); `p#subtituloForm` oculto (em edição: "Altere o que precisar e salve. As formas de pagamento (RCs) continuam no painel central."); botão `#btnVoltarNovo` "+ Novo agendamento" (só em edição; sai do modo edição).
2. Duas colunas (`.nc-split`: form até 560px + agenda; vira 1 coluna abaixo de 1020px).
   - Coluna esquerda: card com o formulário `#formConsulta`.
   - Coluna direita: card da agenda semanal.
3. Tela de sucesso `#sucessoTela` (substitui o form após salvar).
4. Modal `#modalCadastro` (nova paciente).

##### Campos (na ordem)
| Rótulo exato | id / tipo | Regras |
|---|---|---|
| "Paciente *" | `#paciente` text, `required`, placeholder "Comece a digitar o nome...", + hidden `#pacienteSel` (nome) com `dataset.id` = código P#### | Autocomplete. Ao escolher: badge com nome e botão "×" (title "Limpar"). Se não acha: aparece botão "Cadastrar como nova paciente". Em edição fica `readOnly` com title "Pra trocar a paciente, exclua este agendamento e crie outro." |
| "Data do agendamento" | `#dataAgendamento` date | Padrão = hoje (`Op.hoje()`). |
| "Data da consulta *" | `#dataConsulta` date, `required` | |
| "Início" | `#horaInicio` text `HH:MM`, maxlength 5, inputmode numeric + botão relógio (title "Escolher horário") com popup | Time picker: lista de 06:00 a 22:00 de 30 em 30 min; máscara no blur aceita "1030"→"10:30", "10"→"10:00", "10:3"→"10:03". Opcional. |
| "Tempo" | `#duracao` select | Opções: "Deixar em branco" (""), "30min" (30), "1h" (60), "1h30" (90), "2h" (120). |
| "Término" | `#horaFim` text `HH:MM` + relógio | Calculado: `fim = início + duração` (mod 24h) ao mudar Início ou Tempo; editável à mão. |
| "Tipo de agendamento *" | `#tipoAgendamento` select required | "· selecionar ·", "Consulta", "Acompanhamento", "Protocolo", "Cirurgia". |
| "Tipo de atendimento *" | `#tipoAtendimento` select required, inicia `disabled` com "Escolha o tipo de agendamento primeiro" | Cascata (ver abaixo). |
| "Profissional *" | `#profissional` select, oculto | Só em Acompanhamento (fica required). Opções: "· selecionar ·", "Dra. Mychelle Amaral", e uma segunda profissional (nutricionista; nome hardcoded no código). |
| "Procedimento *" | `#procedimento` select, oculto | Aparece quando atendimento = "Procedimento". Placeholder "· selecionar procedimento ·". Opções do catálogo (`Op.listarDropdown`): `tipos_procedimentos` (Acompanhamento/Protocolo) ou `tipos_cirurgias` (Cirurgia). |
| "Acompanhamento vinculado *" / "Protocolo vinculado *" / "Cirurgia vinculada *" | `#pacotePai` select, oculto | Só para Acompanhamento/Protocolo/Cirurgia (required). Opções = fechamentos ativos (status sem "perdid"/"cancel") da paciente, buscados por `listarFechamentos` com `categoria` e casados por primeiro+último nome normalizado. Texto da opção: "{codigo} · {tipo} · R$ {valor}". Placeholder "· selecionar ·" ou "(sem {tipo} fechado, cadastre primeiro)". Se só 1, auto-seleciona. Hint: "A sessão fica ligada a esse pacote. Se a paciente ainda não tem, cadastre primeiro pelo módulo de orçamentos." / dinâmico: "Só há 1 {tipo} ativo, já selecionado." / "{n} {tipo}s ativos. Escolha o que corresponde à sessão." / "Essa paciente ainda não tem {tipo} fechado. Cadastre pelo módulo de orçamentos antes de agendar a sessão." |
| "Reserva de pagamento *" | `#reserva` select required | "· selecionar ·", "Reserva paga", "Reserva em aberto", "Pagamento total". Linha só aparece para Consulta (ou sem tipo) e atendimento ≠ "Retorno"; caso contrário é ocultada, perde `required` e é limpa. |
| "Nota fiscal *" | `#notaFiscal` select required | "· selecionar ·", "Sim", "Não". Mesma regra de visibilidade da Reserva. |
| "Status da NF" | `#statusNF` select, oculto | Aparece se NF = "Sim" (padrão "Pendente"). Opções "Pendente", "Emitida". Hint "Depois você pode alterar no painel central." |
| "Valor da consulta (R$) *" | `#valorConsultaInput` number min 0 step 0.01, placeholder "Ex: 750,00", oculto | Aparece se tipo = Consulta, atendimento escolhido e ≠ Retorno. Auto-preenche (se vazio): "Check-up ginecológico" → 990; "Consulta clínica" → 750 (comparação sem caixa). Hint: "Preço cheio da consulta. Em \"Reserva paga\", esse é o preço total e o resto fica em aberto. Em \"Pagamento total\", a soma das formas abaixo deve bater com esse valor." |
| "Valor total pago (R$) *" ou "Valor da reserva (R$) *" | `#valorPago` number, dentro de `#paneFinanceiro` | Painel aparece se Reserva = "Reserva paga" ou "Pagamento total". Reserva paga: rótulo "Valor da reserva (R$) *", placeholder "Ex: 100,00", padrão 300, hint "Só o valor da reserva. A consulta continua valendo o preço cheio, o restante fica em aberto pra quitar no dia.". Pagamento total: placeholder "Ex: 750,00", padrão = valor sugerido. |
| "Formas de pagamento *" | lista dinâmica `#listaFormas` + botão "+" (title "Adicionar forma de pagamento") | Cada linha: select forma ("· forma ·" + catálogo `formas_pagamento`, padrão "Pix", "Cartão de crédito", "Cartão de débito", "Dinheiro", "Transferência", "Boleto"), parcelas (number ≥1, title "Parcelas", só visível para cartão de crédito, senão =1), valor (number, placeholder "Valor"), botão "×" (title "Remover"). Com 1 forma o valor fica oculto e é = valor pago; com 2+ aparece e o resumo mostra "✓ Soma bate (R$ x)" (verde), "Falta R$ x" (laranja) ou "Excede em R$ x" (vermelho). Hint: "Cada forma vira uma entrada no Financeiro, vinculada a este agendamento." |
| "Observações (opcional)" | `#observacao` textarea rows 2, maxlength 300 | Aparece na agenda (linha itálica + tooltip). |

Cascata "Tipo de atendimento" (`TIPOS_AGENDAMENTO`):
- Consulta: opções vêm do catálogo `tipos_consulta` (Configurações); não abre Procedimento.
- Acompanhamento: depende do Profissional; Dra. Mychelle → "Procedimento", "Retorno"; segunda profissional → "Primeira consulta", "Retorno". Sem profissional: desabilitado com "Escolha o profissional primeiro".
- Protocolo: "Procedimento", "Retorno" (procedimentos de `tipos_procedimentos`).
- Cirurgia: "Procedimento", "Retorno" (procedimentos de `tipos_cirurgias`).
- Tokens incrementais descartam respostas obsoletas do catálogo.

##### Botões
- "Cancelar" (`#btnCancelarForm`): em edição sai do modo edição; senão vai para `index.html`.
- "Agendar" (submit; durante: "Agendando...", "Financeiro i/n..."; em edição: "Salvar alterações" / "Salvando...").
- Modal: "Cancelar", "Cadastrar e usar" ("Cadastrando...").
- Sucesso: "+ Novo agendamento" (`resetar()`), "Voltar ao menu".
- Agenda: "Hoje" (title "Voltar pra semana de hoje"; alterna vista só de hoje, classe `.ativo`), "←" (Semana anterior), título clicável (volta para a semana atual), "→" (Próxima semana).

##### Validações e mensagens (toasts, texto exato)
- "Selecione uma paciente" · "Escolha o tipo de agendamento" · "Escolha o profissional" · "Escolha o tipo de atendimento" · "Escolha o procedimento"
- Consulta cobrada: "Escolha a reserva de pagamento" · "Escolha se emite nota fiscal"
- "Informe o valor pago" · "Adicione ao menos uma forma de pagamento com valor" · "Soma das formas (R$ x) não bate com o valor total (R$ y)" (tolerância 0,01)
- "Informe o valor da consulta" (Consulta não-Retorno exige valor > 0)
- "Escolha o {tipo} vinculado, sem isso a sessão fica solta"
- Modal: "Nome muito curto" (< 3 caracteres); sucesso "Paciente \"{nome}\" cadastrada"; badge "{nome} (já cadastrada)" ou "(recém-cadastrada)"; erro "Erro: {msg}".
- Edição: "Agendamento atualizado"; "Agendamento sem id, não dá pra editar".
- Falha no pagamento após criar consulta: "Consulta agendada, mas o pagamento falhou ({motivo}). Lance pelo menu Entradas vinculando a {CONS-xxx}. NÃO refaça o agendamento." e o resumo recebe " · PAGAMENTO NÃO REGISTRADO".
- Sucesso: título "Agendamento salvo", subtítulo = "{paciente} · {tipo} · {data}" + " · R$ {valor pago}" + " ({n} formas)" ou " · {forma}".
- Agenda: "Carregando agenda..." (inicial), "Nenhum agendamento nesta semana" (vazio).

##### Fluxo do submit (criação)
1. Monta `tipoAtendimento` = "{atendimento}" ou "{atendimento}: {procedimento}".
2. `notaFiscal` = "Não" | "Sim - Pendente" | "Sim - Emitida".
3. `valorConsulta` = campo (0 para Retorno e para tipos ≠ Consulta).
4. `Op.callApi('novaConsulta', {nome, idPaciente (P####), dataAgendamento, dataConsulta, horario, horarioFim, status:'Agendado', tipoAtendimento, tipoConsulta (= tipo de agendamento), reserva, notaFiscal, valorConsulta, codigoServicoPai (código do pacote AC/PR/CR), observacao, profissional})`. `profissional` = escolhido em Acompanhamento; nas outras categorias fixo "Dra. Mychelle Amaral". Retorno `res.id` = código da consulta (ex.: "CONS-042").
5. Se houve pagamento: para cada forma `Op.callApi('recebimento', {idServico: CONS-xxx, idPaciente, nome, data: dataAgendamento||hoje, formaPagamento, numParcelas, valor, tipoEntrada: reserva})`. Se uma falhar, desfaz as anteriores com `removerRecebimento {linha}` (rollback "best effort"); a consulta permanece.
6. Mostra tela de sucesso, invalida cache da agenda e, em modo embed, avisa o app pai (`__agEnvia('salvo', {resumo})`).

##### Modo edição
Clique em bloco da agenda → `ativarEdicaoAgendamento(raw)`: preenche todos os campos (horário cortado em HH:MM, duração deduzida se 30/60/90/120, tipo/atendimento/procedimento com injeção de opção "{valor} (atual)" se não estiver no catálogo, reserva/NF/valor/observação), esconde o painel financeiro (`body.edicao-modo`). Submit chama `Op.callApi('atualizarAgendamento', {linha, nome, dataAgendamento, dataConsulta, horario, horarioFim, tipoAtendimento, tipoConsulta, codigoServicoPai, reserva, notaFiscal, observacao, profissional, [valorConsulta]})` e não mexe no financeiro.

##### Agenda semanal (coluna direita)
- Fonte: `Op.callApi('listarAgendamentos', {})` (cache em memória `AGENDA.linhas`).
- Grade seg-sáb (ou 1 coluna em "Hoje"), 08:00-20:00, slots de 30 min (22px). Título: "16 a 21 de novembro" / "28 de outubro a 2 de novembro" / em Hoje "Segunda-feira, 2 de dezembro".
- Exclui status contendo "cancel" ou "faltou". Sem horário → rodapé "sem hora" com chips (primeiro nome).
- Bloco: primeiro nome da paciente, tipo (sem prefixo "Procedimento: ") + " · {primeiro nome da profissional}", observação em itálico; tooltip "{paciente} · {tipo} · {profissional} · HH:MM , HH:MM · {status}\nObs: ... · Clique pra editar". Duração mínima 30 min.
- Cores por categoria (legenda): Consulta azul `rgba(30,83,151)`, Acompanhamento terracota `rgba(155,81,76)`, Protocolo dourado `rgba(166,122,32)`, Cirurgia vermelho `rgba(163,51,40)`.

##### Modo embutido (`?embed=1`)
Usado em iframe pelo app de acompanhamento (domínios fixos `acompanhamentos.mychelleamaral.com.br` e `acompanhamento-mychelle.vercel.app`; também na CSP `frame-ancestors` do `vercel.json`). Esconde topbar e agenda; reporta altura via `postMessage({origem:'operacao', tipo:'agendamento', acao:'altura'|'salvo', ...}, origemPermitida)`. Não usa BroadcastChannel, localStorage, Google Calendar nem WhatsApp diretamente (a integração Google é via banco, fora desta página).

##### Específico da Mychelle (deve vir do cadastro do tenant no SaaS)
Valores padrão 750 (consulta), 990 (check-up), 300 (reserva); nome "Dra. Mychelle Amaral" fixo como profissional padrão; segunda profissional e mapa `TIPOS_POR_PROFISSIONAL` hardcoded; origens do embed; cores da agenda; título "· Dra. Mychelle".

---

#### form-orcamento.html: "Orçamentos"

Arquivo: 455 linhas. `<title>Orçamentos · Dra. Mychelle</title>`.
Inclui: supabase-js@2 (CDN), `operacao.js?v=126`, `searchable-select.js?v=7`, `edit-modal.js?v=3`, `date-picker.js?v=3`; CSS `fonts.css`, `form-style.css?v=9`, `date-picker.css?v=1`.
Contagens: 2 blocos `<style>` (10-37: estilos `.pagto-*` de um bloco de pagamento que não existe mais no HTML, legado; 64-68: botão histórico, colocado no `<body>`), 15 atributos `style=""`, 1 `<script>` inline (191-452), 3 handlers `onclick=` ("Cancelar" → `location.href='index.html'`, "+ Novo orçamento" → `resetar()`, "Voltar ao menu").
Gate: `Op.gateAcesso('orcamentos')`.

##### Propósito
Registrar a proposta feita à paciente (Acompanhamento, Protocolo, Cirurgia ou Procedimento avulso) com status "Proposta em aberto", "Fechado" ou "Perdido". "Fechado" gera o fechamento (serviço com saldo em aberto); os pagamentos são lançados depois em Entradas.

##### Topbar
"← Voltar" · **Orçamentos** / "Proposta em aberto, Fechado ou Perdido" · link "Termos" (abre `https://termos.mychelleamaral.com.br/` em nova aba, title "Abrir os termos da clínica") · "Logada: {operadora}" · ícone redondo de histórico (link para `form-orcamentos-abertos.html`, title "Histórico de orçamentos, ver em aberto, fechados e perdidos").

##### Layout
1. `h2` "Orçamentos" + texto: "Registre a proposta feita. Se a paciente saiu pensando, deixe **Proposta em aberto** (depois você atualiza em [Orçamentos em Aberto](form-orcamentos-abertos.html)). Se ela já fechou na hora, escolha **Fechado** e informe como o pagamento foi feito."
2. Card com o form `#formOrc`.
3. Tela de sucesso; modal "Cadastrar nova paciente" (igual ao de Agendamentos; toast de sucesso aqui é "Paciente cadastrada").

##### Campos
| Rótulo exato | id / tipo | Regras |
|---|---|---|
| "Paciente *" | `#paciente` text required + hidden `#pacienteSel` (`dataset.id` = P####) | Autocomplete, badge, botão "Cadastrar como nova paciente" (igual a Agendamentos). |
| "Tipo de orçamento *" | `#categoria` select required | "· selecionar ·", "Acompanhamento", "Protocolo", "Cirurgia", "Procedimento avulso" (valor `Procedimento`). Hint "O que está sendo orçado." |
| "Tipo de atendimento *" | `#tipo` select required, `disabled` até escolher categoria | Placeholder "Escolha a Categoria primeiro" → "Carregando..." → opções do catálogo via `Op.popularSelect(sel, catalogo, {placeholder: ', selecionar tipo ,'})`. Catálogos: Acompanhamento `tipos_acompanhamento`, Protocolo `tipos_protocolos`, Cirurgia `tipos_cirurgias`, Procedimento `procedimentos`. Hint inicial "Escolha o tipo de agendamento primeiro."; após carregar: "Carregado de \"{catalogo}\"."; falha: placeholder "Erro ao carregar, recarregue" e hint "Falha: {msg}". |
| "Tempo previsto (meses)" | `#tempo` number min 0 step 1, placeholder "Ex: 3, 6, 12" | Só Acompanhamento e Protocolo. Hint dourado "Termina em {dd/mm/aaaa}" quando status = Fechado, tempo > 0 e data preenchida (data + N meses, limitando ao último dia do mês). |
| "Quantas sessões" | `#sessoes` number min 1, placeholder "Ex: 1, 3, 6" | Só Procedimento avulso. Hint "Só informativo, não muda o valor." |
| "Data *" | `#dataOrc` date required | Padrão hoje. |
| "Valor (R$) *" | `#valor` number required min 0 step 0.01 | |
| "Status" | `#status` select | "Proposta em aberto" (valor `Negociação em aberto`, padrão), "Fechado", "Perdido". Hint "Fechado abre as formas de pagamento abaixo." (texto desatualizado: não há mais formas de pagamento na tela). |
| (aviso) | `#fechadoAviso` | Só com Fechado: "**Fechado**, quando salvar, esse valor entra como **saldo em aberto** vinculado à paciente. Depois vá em **Entradas** pra lançar cada pagamento que ela for fazendo (parcial ou total)." |
| "Observações (opcional)" | `#observacao` textarea rows 1, placeholder "Observações internas" | |

##### Botões
"Cancelar" (volta ao menu) · "Registrar orçamento" (submit; estados "Salvando...", "Marcando...", "Desfazendo...") · Sucesso: "+ Novo orçamento", "Voltar ao menu".

##### Mensagens
"Selecione uma paciente" · "Escolha a Categoria" · "Escolha o Tipo de Serviço" · "Informe o valor do orçamento" (Fechado com valor ≤ 0) · "Registrado em modo offline" (tipo 'aviso', se `res.simulado`) · "Erro: {msg} (orçamento desfeito, tente de novo)" · "Erro: {msg}. O orçamento {código} ficou em aberto e NÃO foi possível desfazer ({msg}). Ajuste manualmente em Orçamentos em aberto." · Sucesso: título "Orçamento registrado", texto "{código} · {paciente} · {categoria}: {tipo} · R$ {valor} · {status}".

##### Fluxo do submit
1. `Op.callApi('orcamento', {categoria, tipo, nome, idPaciente, data, valor, status:'Negociação em aberto', observacao, [tempo], [sessoes]})` → `res.id` = código gerado no backend.
2. Se status ≠ aberto: `Op.callApi('atualizarStatusOrcamento', {idServico: código, status})` (Fechado cria o fechamento com saldo em aberto).
3. Se o passo 2 falhar: rollback `Op.callApi('removerOrcamento', {idServico})`.

Sem BroadcastChannel, localStorage, Google Calendar ou WhatsApp.

##### Específico da Mychelle
URL dos termos (`termos.mychelleamaral.com.br`), título "· Dra. Mychelle", nomes dos catálogos.

---

#### form-orcamentos-abertos.html: "Orçamentos em Aberto"

Arquivo: 484 linhas. `<title>Orçamentos em Aberto · Dra. Mychelle</title>`.
Inclui: supabase-js@2 (CDN), `operacao.js?v=126`, `searchable-select.js?v=7`, `edit-modal.js?v=3`, `month-filter.js?v=1`; CSS `fonts.css`, `form-style.css?v=9`.
Contagens: 2 blocos `<style>` (15-57 no head; 86-90 dentro do body para as abas), 5 atributos `style=""`, 1 `<script>` inline (111-481), 0 handlers `on*=` (tudo via `addEventListener`); muito `el.style.cssText` dinâmico (pílulas, badge, WhatsApp, botões).
Gate: `Op.gateAcesso('orcamentos_abertos')`.

##### Propósito
Histórico/gestão de orçamentos: listar por status (abas), buscar, filtrar por mês e converter "Em aberto" em Fechado/Perdido, excluir duplicatas e reabrir Perdido como Fechado.

##### Topbar
"← Voltar" · **Orçamentos em Aberto** / "Negociações pendentes" · "Logada: {operadora}".

##### Layout
1. `h2` "Orçamentos" + texto: "Alternar entre **Em aberto** (marcar Fechado/Perdido), **Fechados** ou **Perdidos**." (cores inline: `#8a5d1a`, success, danger).
2. Abas (segmented control `#statusTabs`): "Em aberto" (`Negociação em aberto`, ativa por padrão), "Fechados" (`Fechado`), "Perdidos" (`Perdido`), "Cancelados" (`Cancelado`).
3. Toolbar: filtro de mês (`Op.monthFilter.setup({label:'Mês'})` em `#filtroData`), campo "Buscar" (`#filtroBusca`, placeholder "Nome ou tipo de serviço…"), resumo `#resumo`, botão "↻ Recarregar".
4. Lista `#conteudoWrap` de cartões (`.orc-row`, grid `2fr 1.4fr 130px 120px auto`; 1 coluna abaixo de 880px).

##### Dados e filtros
- Carrega tudo de uma vez: `Op.callApi('listarOrcamentosAbertos', {status:'all'})` → `res.orcamentos` (campos usados: `nome`, `idPaciente`, `idServico`, `celular`, `categoria`, `tipo`, `valor`, `data`, `status`). Se `res.simulado`: toast "Mostrando dados simulados (backend offline)".
- Filtro no cliente: com busca preenchida ignora a aba (busca global por nome, tipo ou categoria normalizados); sem busca, filtra pelo status da aba. Sempre aplica o mês (`Op.monthFilter.dataNoMes(o.data, mes)`). Ordem = a que vem do backend (sem ordenação no cliente). Sem paginação.
- Resumo (KPI): "**{n}** em aberto · **R$ {soma}** total" (ou "fechados", "cancelados", "perdidos", "resultado(s)" quando buscando).

##### Colunas do cartão
1. Paciente: nome em Title Case; linha "Paciente {P####}" (dourado) ou "Sem código de paciente" (vermelho) + "· Serviço {código}"; se houver celular com ≥ 10 dígitos, pílula verde com o número que abre `https://wa.me/55{dígitos}` (prefixa 55 se ≤ 11 dígitos), title "Abrir conversa no WhatsApp".
2. Categoria (tag) + tipo.
3. Valor (moeda).
4. Data (dd/mm/aaaa).
5. Ações:
   - Status "Negociação em aberto": "✓ Fechar" (title "Marcar como vendido (cria registro em Fechamento)"), "✗ Perdido" (title "Marcar como perdido (não cria fechamento)"), "🗑" (title "Excluir orçamento (duplicata ou engano)").
   - Outros: badge com o status (verde Fechado, vermelho Perdido, laranja `#c47c34` outros). Se Perdido, também "✓ Abrir fechamento" (title "Paciente voltou — converte perdido em venda fechada").

##### Modais
- Fechar (via `Op.editModal.open`): título "Marcar como Fechado?", subtítulo "{Paciente} · {tipo} · R$ {valor}", campo "Data do fechamento" (date, padrão hoje, hint "Quando a paciente REALMENTE fechou. Default: hoje. Corrija se ela fechou noutro dia."), botão "Confirmar fechamento" → `atualizarStatusOrcamento {idServico, status:'Fechado', dataFechamento}`.
- Perdido (via `Op.confirmModal.open`): "Marcar como Perdido?", mensagem "Nenhum fechamento será criado — só atualiza o status do orçamento pra \"Perdido\". Mantém o histórico da negociação.", botão "Marcar como Perdido" → `atualizarStatusOrcamento {idServico, status:'Perdido'}`.
- Excluir (confirmModal com `perigo:true`): "Excluir orçamento?", mensagem "Ação IRREVERSÍVEL. Use só pra duplicata ou lançamento por engano. Se a paciente desistiu depois de conversar, marque como \"Perdido\" (mantém histórico da negociação).", botão "Excluir" → `removerOrcamento {idServico}`.

##### Mensagens
- Sucesso: "Fechamento registrado!", "Marcado como perdido", "Orçamento excluído". Erro: "Erro: {msg}". Após sucesso, o item sai da lista local (mesmo que continuasse válido em outra aba, até recarregar).
- Carregando: "Buscando orçamentos…" / "Lendo da aba Orçamentos." (HTML inicial diz "Lendo da aba Orçamentos da planilha Operacional." — texto legado do Apps Script); resumo "Carregando…".
- Erro de carga: "Não consegui buscar" / "{msg} — pode ser que a ação listarOrcamentosAbertos ainda não exista no backend.".
- Vazio sem nenhum dado: "Nenhum orçamento em aberto" / "Nenhum orçamento fechado" / "Nenhum orçamento perdido" (a aba Cancelados também cai em "perdido"), sub "Alterne a aba acima pra ver outros status.". Vazio por filtro: "Nenhum resultado pro filtro" / "Tente outro termo na busca.".

Ações: `listarOrcamentosAbertos`, `atualizarStatusOrcamento`, `removerOrcamento`. WhatsApp: link `wa.me`. Sem BroadcastChannel, localStorage ou Google Calendar.

---

#### form-aplicacoes.html: "Baixa de estoque"

Arquivo: 391 linhas. `<title>Baixa de estoque · Dra. Mychelle</title>` (o nome do arquivo é legado de "aplicações de injetáveis").
Inclui: supabase-js@2 (CDN), `operacao.js?v=126`, `searchable-select.js?v=7`, `edit-modal.js?v=3`, `date-picker.js?v=3`; CSS `fonts.css`, `form-style.css?v=9`, `date-picker.css?v=1`.
Contagens: 1 bloco `<style>` (16-52), 4 atributos `style=""`, 1 `<script>` inline (132-388), 2 handlers `onclick=` ("Cancelar" e "+ Nova baixa"). Usa `innerHTML` com marcação e `style=` embutido (aviso de estoque insuficiente), o que também conflita com CSP estrita.
Gate: **não chama `Op.gateAcesso`** (só exige operadora logada). (não confirmado se a chave existe no hub)

##### Propósito
Registrar saída (baixa) de qualquer item do estoque (insumo, injetável, produto), consumindo os lotes por FIFO de validade. Sem vínculo com paciente.

##### Topbar
"← Voltar" · **Baixa de estoque** / "Registro de saída (insumo, injetável, produto)" · botão "Estoque" com ícone (link `form-estoque.html`, title "Controle de lotes e movimentações") e badge numérico de alertas · "Logada: {operadora}".
Badge: conta lotes zerados ou vencidos (vermelho) + vencendo em até 60 dias ou abaixo do mínimo (amarelo, classe `amarelo` se não houver vermelhos); oculto se 0.

##### Layout e campos
`h2` "Registrar baixa"; texto "Digite o produto (busca em todo o estoque: insumo, injetável ou produto). A baixa é feita no lote que vence primeiro (FIFO)."
| Rótulo | id / tipo | Regras |
|---|---|---|
| "Produto *" | `#produtoBusca` text required, placeholder "Digite pra buscar em todo o estoque..." + hidden `#produtoSel`, `#produtoCat` | Autocomplete próprio (`.ac-list`): produtos com saldo > 0 agrupados por nome (soma de lotes), ordem alfabética, máx. 50 itens; cada item "{nome}" + "{Categoria} · saldo {n} {unidade}". Navegação por setas/Enter. Vazio: "Nenhum produto com saldo. Cadastre e lance entrada em Estoque." ou "Nada encontrado.". Ao escolher: badge "{Categoria} {nome} saldo {n} {un}" com "×" (title "Trocar produto"); o input some. |
| (prévia FIFO) | `#fifoInfo` | "**Baixa automática FIFO:**" + linhas "Lote {lote|(sem lote)} (vence dd/mm/aaaa)" / "-{n} un". Se insuficiente: "**Estoque insuficiente.** Disponível: {total}. Faltam {n} unidade(s)." (lotes sem validade vão por último). |
| "Quantidade *" | `#quantidade` number required min 1 step 1, padrão 1 | |
| "Data" | `#dataAplic` date | Padrão hoje. |
| "Observação" | `#observacao` text, placeholder "Motivo da baixa, lote específico, nota fiscal, etc. (opcional)" | |

##### Botões e mensagens
"Cancelar" (menu) · "Registrar baixa" ("Registrando...") · sucesso: título "Baixa registrada", texto "**-{qtd} un de {produto}. Lote(s): {lote} ({qtd}) + ...**", botões "+ Nova baixa" e "Voltar ao menu".
Toasts: "Escolha o produto", "Quantidade inválida", "Erro: {msg}", "Erro ao carregar estoque: {msg}".

##### Ações
`listarSaldoEstoque {}` (→ `itens`: `produto`, `categoria`, `unidade`, `lote`, `validade`, `qtdAtual`, `estoqueMinimo`), `listarCatalogoEstoque {}` (→ `itens`), `aplicarInjetavel {produto, categoria, quantidade, data, observacao}` (→ `baixados[] {lote, quantidade}`). Recarrega o estoque após salvar.
Sem BroadcastChannel, localStorage, Google Calendar ou WhatsApp.

---

#### form-venda-produto.html: "Venda de Produto"

Arquivo: 470 linhas. `<title>Venda de Produto · Dra. Mychelle</title>`.
Inclui: supabase-js@2 (CDN), `operacao.js?v=126`, `searchable-select.js?v=7`, `edit-modal.js?v=3`, `date-picker.js?v=3`; CSS `fonts.css`, `form-style.css?v=9`, `date-picker.css?v=1`.
Contagens: 0 blocos `<style>`, 8 atributos `style=""`, 1 `<script>` inline (123-467), 3 handlers `onclick=` ("Cancelar", "+ Nova venda", "Voltar ao menu"); estilo das linhas de forma via `style.cssText`.
Gate: **não chama `Op.gateAcesso`** (só exige operadora logada).

##### Propósito
Registrar venda avulsa de produto (código **VP####**) para uma paciente, com 1+ formas de pagamento (cada uma vira um recebimento RC) e baixa automática no estoque (categoria `produto`).

##### Topbar
"← Voltar" · **Venda de Produto** / "Avozon e outros produtos avulsos" · "Logada: {operadora}".

##### Layout e campos
`h2` "Venda de Produto"; texto: "Cada venda gera um código **VP####** vinculado à paciente. Se você já tiver a paciente cadastrada, comece a digitar o nome pra selecionar. Se for nova, clica em \"Cadastrar como nova paciente\"."
| Rótulo | id / tipo | Regras |
|---|---|---|
| "Paciente *" | `#paciente` text required + hidden (P#### em `dataset.id`) | Autocomplete + modal de cadastro (igual Orçamentos; toast "Paciente cadastrada"). |
| "Produto *" | `#produto` select required | `Op.popularSelect(sel, 'produtos', {placeholder:'· selecionar ·'})` (catálogo "Produtos" da engrenagem). Hint dinâmico: sem produto "Adicione novos produtos na engrenagem → \"Produtos\"."; produto fora do estoque "Produto ainda não está cadastrado no Estoque. Venda registra mesmo assim."; saldo (de `listarSaldoEstoque {categoria:'produto'}`, somando lotes) "Saldo atual: {s}. Depois dessa venda: {s-q}." / "Saldo atual: {s}. Depois dessa venda zera." (amarelo `#d4a21a`) / "Saldo atual: {s}. Essa venda vai deixar o estoque negativo ({s-q})." (vermelho `#c23f3a`). |
| "Data da venda *" | `#dataVenda` date required | Padrão hoje. |
| "Quantidade *" | `#quantidade` number required min 1, padrão 1 | Hint "Normalmente 1. Baixa automática no estoque ao registrar a venda." |
| "Valor total da venda (R$) *" | `#valor` number required min 0 step 0.01 | Com 1 forma, preenche o valor da forma se ela estiver vazia. |
| "Formas de pagamento *" | lista dinâmica + botão "+" | Igual Agendamentos (forma do catálogo `formas_pagamento` ou padrão Pix/Cartão de crédito/Cartão de débito/Dinheiro/Transferência/Boleto; parcelas só em cartão de crédito; valor sempre visível; "×" remove). Resumo: "✓ Soma bate (R$ x)", "Falta R$ x (R$ soma de R$ total)", "Excede em R$ x". Uma linha é criada ao carregar. |

##### Botões e mensagens
"Cancelar" · "Registrar venda" (estados "Salvando...", "Registrando pagamento i/n...", "Desfazendo...") · sucesso: "Venda registrada", texto "{VP####} · {paciente} · {produto} ×{qtd} · R$ {valor}" + " ({n} formas)" ou " · {forma}"; botões "+ Nova venda", "Voltar ao menu".
Toasts: "Selecione uma paciente", "Escolha o produto", "Quantidade deve ser pelo menos 1", "Informe o valor da venda", "Preencha ao menos uma forma de pagamento com valor", "Soma das formas (R$ x) não bate com o valor total (R$ y)", "Venda registrada mas o estoque não deu baixa ({msg}). Ajuste manualmente em Estoque." (aviso), "Erro: {msg} (venda desfeita, tente de novo)".

##### Fluxo do submit
1. `vendaProduto {nome, idPaciente, produto, data, valor, formaPagamento (forma única ou "Múltiplas (X + Y)"), parcelas (da forma única ou 1), status:'Vendido'}` → `id` (VP####), `linha`.
2. Para cada forma: `recebimento {idServico: VP####, idPaciente, nome, data, formaPagamento, numParcelas, valor}` (guarda `linha` do RC).
3. `saidaEstoque {produto, categoria:'produto', quantidade, origem:'venda', refId: linha da VP, data, observacao:'Baixa automática da venda VP####'}` (melhor esforço; falha só avisa).
4. Falha em 1 ou 2: rollback `removerRecebimento {linha}` de cada RC e `removerVendaProduto {linha, forcarRemocaoRCs:true}`.

Ações: `listarSaldoEstoque`, `cadastrarPaciente`, `vendaProduto`, `recebimento`, `saidaEstoque`, `removerRecebimento`, `removerVendaProduto`. Sem BroadcastChannel, localStorage, Google Calendar ou WhatsApp.

##### Específico da Mychelle
Subtítulo cita a marca de produto "Avozon".

---

#### form-estoque.html: "Estoque"

Arquivo: 668 linhas. `<title>Estoque · Dra. Mychelle</title>`.
Inclui: `date-picker.js?v=3` (antes do supabase), supabase-js@2 (CDN), `operacao.js?v=126`, `edit-modal.js?v=3`, `searchable-select.js?v=7`; CSS `fonts.css`, `form-style.css?v=9`, `date-picker.css?v=1`.
Contagens: 1 bloco `<style>` (16-103, layout próprio: `.painel-*`, `.alertas-wrap`, `.abas`, `.item`, `.modal-ov` etc.), 1 atributo `style=""`, 1 `<script>` inline (195-665), 0 handlers `on*=`. Usa `innerHTML` com marcação (cards de alerta, estado vazio) e `style.cssText` dinâmico. Usa `confirm()` nativo como fallback.
Gate: **não chama `Op.gateAcesso`**. Topbar diferente das demais: logo em texto "Dra. Mychelle Amaral" (`.topbar-logo .serif`) + "Logada: {operadora}"; o "← Voltar" fica dentro do conteúdo. Bloqueio: "Sem acesso" / "Faça login no painel principal pra ver essa tela." / botão "Voltar ao painel".

##### Propósito
Cadastro (catálogo) e controle de saldo por lote/validade de três categorias: Produtos (venda), Insumos e Injetáveis, com alertas de validade e estoque mínimo e lançamento manual de entradas/saídas.

##### Layout
1. "← Voltar"; título "Estoque"; subtítulo "Controle de produtos de venda, insumos e injetáveis. Alerta automático de validade e estoque mínimo."
2. Cards de alerta (`#alertasWrap`, de `alertasEstoque` → `{vermelho, amarelo, totalProdutos}`): "{n} Crítico — Zerados ou vencidos" (vermelho), "{n} Atenção — Abaixo do mínimo ou vencendo em 60d" (amarelo), ou "{totalProdutos} Tudo em ordem — Nenhum alerta ativo".
3. Abas: "Produtos" (`produto`, ativa), "Insumos" (`insumo`), "Injetáveis" (`injetavel`).
4. Por aba: busca "Filtrar por nome..." + botão "+ Novo produto" / "+ Novo insumo" / "+ Novo injetável"; cabeçalho de colunas: "{Produto|Insumo|Injetável}", "Saldo", "Mínimo", "Validade", "Lote", "Ações".

##### Lista
- Uma linha por (item do catálogo × lote do saldo); itens do catálogo sem saldo aparecem com saldo 0; saldos com nome fora do catálogo aparecem com aviso "Sem cadastro no catálogo. Clique \"Cadastrar\" pra configurar mínimo." (vermelho).
- Colunas: nome (+ observação do catálogo), "{qtd} {unidade}" (classe `zero` se ≤ 0, `baixo` se < mínimo), "mín {n}" ou "-", validade dd/mm/aaaa (classe `vencido` se ≤ hoje, `vencendo` se ≤ hoje+60) ou "-", lote ou "-", ações.
- Nível da linha: vermelho (zerado ou vencido com saldo), amarelo (vence em ≤ 60 dias ou saldo < mínimo), ok.
- Ordenação: vermelho, amarelo, ok; depois alfabética. Filtro por nome (contém, sem acento-normalização). Sem paginação.
- Vazio: "**Nada cadastrado ainda** Clique em \"+ Novo {item}\" pra começar."
- Ações: sem catálogo → "Cadastrar"; com catálogo → "Entrada", "Saída", "Editar".

##### Modal de cadastro/edição (gerado em JS)
Título "Novo {item}" / "Editar {item}"; subtítulo "Cadastre o item no catálogo. Depois use \"Entrada\" pra lançar a primeira compra." / "Atualize nome, unidade ou estoque mínimo. Movimentos antigos não são afetados.".
Campos: "Nome *" (text, placeholder "Ex: Avozon"), "Unidade" (select: Unidade, Caixa, Pacote, Frasco, Sachê, Ampola, Blister, Comprimido, mL, mg, g, L, "Outra..." → input "Digite a unidade custom"; padrão "Unidade"), "Estoque mínimo" (number, padrão 0), "Observação" (text, placeholder "Fornecedor, código do fabricante, etc.").
Botões "Cancelar", "Cadastrar"/"Salvar" ("Salvando..."). Em edição, rodapé "Desativar item" → confirmModal "Desativar item?" / "O item \"{nome}\" some do catálogo ativo. Os movimentos (entradas e saídas) ficam preservados no histórico." / "Desativar" (perigo).
Ações: `cadastrarProdutoEstoque {nome, categoria, unidadeMedida, estoqueMinimo, observacao}`, `atualizarProdutoEstoque {...,linha}`, `removerProdutoEstoque {linha}` (soft delete).
Toasts: "Nome obrigatório", "Cadastrado", "Atualizado", "Desativado", "Erro: {msg}".

##### Modal de movimento (Entrada/Saída)
Título "Entrada de {nome}" / "Saída de {nome}"; subtítulo "Lançamento de compra ou ajuste positivo. Lote e validade são opcionais mas recomendados." / "Baixa manual de estoque (venda avulsa, aplicação, perda, ajuste).".
Campos: "Quantidade *" (number step 0.01, placeholder "Ex: 10"), "Data" (date, hoje), "Lote" (placeholder "Ex: ABC123"), "Validade" (date), "Custo unitário (R$)" (só Entrada, placeholder "Opcional"), "Origem" (Entrada: Compra/Amostra; Saída: Venda, "Aplicação em paciente", "Perda / vencimento", "Ajuste manual"), "Observação" (placeholder "Nota fiscal, fornecedor, paciente...").
Botões "Cancelar", "Lançar entrada"/"Lançar saída". Ação `entrarEstoque` ou `saidaEstoque` com `{produto, categoria, quantidade, lote, validade, origem, data, observacao, [custoUnitario]}`. Toasts "Quantidade obrigatória", "Entrada registrada", "Saída registrada", "Erro: {msg}". Clique fora do modal fecha.

Ações: `listarCatalogoEstoque`, `listarSaldoEstoque`, `alertasEstoque`, `cadastrarProdutoEstoque`, `atualizarProdutoEstoque`, `removerProdutoEstoque`, `entrarEstoque`, `saidaEstoque`. Sem BroadcastChannel, localStorage, Google Calendar ou WhatsApp.

---

#### form-manual.html: "Manual Operacional"

Arquivo: 407 linhas. `<title>Manual Operacional · Dra. Mychelle</title>`.
Inclui: supabase-js@2 (CDN), `operacao.js?v=126`, `searchable-select.js?v=7`; CSS `fonts.css`, `form-style.css?v=9`.
Contagens: 1 bloco `<style>` (13-61), 1 atributo `style=""`, 1 `<script>` inline (375-404: gate + destaque do índice via `IntersectionObserver`), 0 handlers `on*=`. Nenhuma chamada `callApi`.
Gate: `Op.gateAcesso('manual')`.

##### Propósito
Página estática de ajuda (passo a passo) com índice lateral fixo que destaca a seção visível. **Conteúdo desatualizado**: ainda fala em "planilha", "aba Operadores", "Particular ou Convênio", "Agendar consulta", "Salvar fechamento", aponta para `form-fechar.html` (que não existe no deploy de produção) e diz que histórico de orçamentos tem filtro "Últimos 30 dias".

##### Topbar
"← Voltar" · **Manual Operacional** / "Guia passo a passo do painel" · "Logada: {operadora}".

##### Estrutura
Índice ("Índice"): Visão geral · Login e sessão · Agendamento · Fechamento · Novo Orçamento · Orçamentos em Aberto · Agenda · Exame Laboratório · Entradas · Saídas · Históricos (editar/excluir) · Cadastrar paciente · Configurações (engrenagem) · Dúvidas frequentes.
`h1` "Manual Operacional" e uma `section.manual-section` por item, cada uma com rótulo de área ("Antes de começar", "Acesso ao painel", "Atendimento · Agendamento", "Vendas · Fechamento direto", "Vendas · Orçamento", "Vendas · Acompanhamento", "Operação · Visão do dia", "Operação · Exames", "Financeiro · Recebimentos", "Financeiro · Despesas", "Manutenção", "Cadastros", "Configurações", "FAQ"), título, parágrafos, lista ordenada de passos, caixas de dica/atenção e link "Abrir … →":
- "Abrir Agendamento →" `form-nova-consulta.html`; "Abrir Fechamento →" `form-fechar.html` (inexistente em produção); "Abrir Novo Orçamento →" `form-orcamento.html`; "Abrir Orçamentos em Aberto →" `form-orcamentos-abertos.html`; "Abrir Painel Central →" `form-dashboard.html`; "Abrir Exame Laboratório →" `form-laboratorio.html`; "Abrir Entradas →" `form-entradas.html`; "Abrir Saídas →" `form-saidas.html`.
Textos relevantes (resumo, literais curtos): "Regra de ouro: sempre use o painel pra gravar."; "Atenção: Sua senha é pessoal. Nunca compartilhe."; os 6 tipos de consulta citados: "Consulta Clínica, Check-Up Ginecológico, Cortesia, Procedimento, Acompanhamento e Protocolo"; laboratórios externos citados como exemplo; categorias editáveis na engrenagem: "Acompanhamentos · Protocolos · Procedimentos · Cirurgias", "Tipos de consulta · Tipos de atendimento", "Exames Lab · Locais Lab", "Profissionais · Produtos", "Formas de pagamento · Subcategorias de saída"; FAQ com 5 perguntas (corrigir valor de entrada; marcar orçamento perdido; novo tipo de procedimento; painel lento; uso no celular). A FAQ 4 cita o nome da pessoa de suporte e o domínio `operacao.mychelleamaral.com.br`.

##### Específico da Mychelle
Todo o texto (domínio, nome do suporte, laboratórios, tipos de consulta). No SaaS deve ser conteúdo do tenant ou reescrito como ajuda genérica.

---

#### Resumo de contagens (CSP) destas 7 telas

| Tela | linhas | `<style>` | `style=""` | `<script>` inline | `on*=` | `innerHTML` com HTML | gate |
|---|---|---|---|---|---|---|---|
| form-nova-consulta.html | 1783 | 1 | 28 | 3 | 2 | não (só `''`) | `agendamentos` |
| form-orcamento.html | 455 | 2 | 15 | 1 | 3 | não | `orcamentos` |
| form-orcamentos-abertos.html | 484 | 2 | 5 | 1 | 0 | não | `orcamentos_abertos` |
| form-aplicacoes.html | 391 | 1 | 4 | 1 | 2 | sim (com `style=`) | nenhum |
| form-venda-produto.html | 470 | 0 | 8 | 1 | 3 | não | nenhum |
| form-estoque.html | 668 | 1 | 1 | 1 | 0 | sim | nenhum |
| form-manual.html | 407 | 1 | 1 | 1 | 0 | não | `manual` |
| **Total** | 4658 | 8 | 62 | 9 | 10 | 2 telas | |

Todas carregam `@supabase/supabase-js@2` do jsDelivr sem versão fixa nem SRI. Todas usam `el.style.*`/`style.cssText` em JS (permitido por CSP via CSSOM, mas `innerHTML`/`setAttribute('style')` com estilo não). Nenhuma usa BroadcastChannel ou localStorage diretamente (a sessão fica em `operacao.js`). WhatsApp só em Orçamentos em Aberto (`wa.me`). Google Calendar não é chamado por nenhuma destas telas.

### 3.3 Painel Central (inclui a Ficha completa da paciente)

#### Tela: Painel Central — `form-dashboard.html` (4408 linhas, deploy de produção)

**Fonte:** deploy de produção `mychelle-operacao` (SHA-1 conferido com o deploy). Lido inteiro (CSS resumido).

> Observação de texto: no código-fonte, vários pontos que visualmente seriam um travessão aparecem como uma vírgula literal `,` (ex.: `Logada: <strong id="opNome">,</strong>`, células vazias `','`, `'Fechamentos , 3'`, `'Convertido pra X , novo código ...'`). Os textos abaixo estão transcritos exatamente como no fonte, com essa vírgula. Para a cópia, confirmar se o original era "—" (não confirmado).

#### Propósito
Visão consolidada por tipo de serviço (consultas, acompanhamentos, protocolos, cirurgias, produtos, avulsos): quanto foi cobrado, quanto foi pago (soma dos RCs vinculados pelo código do serviço) e quanto está em aberto. Tem um segundo modo, **Agenda**, que agrupa por paciente (última/próxima consulta). Também concentra: troca de status inline, edição/remoção de serviços e pagamentos, vínculo de RCs soltos, divisão (split) de pagamento entre serviços, reconciliação de orçamentos órfãos e de excesso de pagamento, e a **Ficha completa da paciente**.

#### Cabeçalho / dependências
- `<title>`: `Painel Central · Dra. Mychelle`; `<meta name="theme-color" content="#9b514c">`.
- CSS: `shared/fonts.css?v=1`, `shared/form-style.css?v=9`, `shared/date-picker.css?v=1` + 1 bloco `<style>` (linhas 17–172).
- JS: `shared/date-picker.js?v=3`, **CDN** `https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2` (sem versão fixa), `shared/operacao.js?v=126`, `shared/searchable-select.js?v=7`, `shared/date-filter.js?v=4`, `shared/edit-modal.js?v=3`.
- Usa de `Op` (operacao.js): `getOperadorAtual`, `gateAcesso('painel_central')`, `callApi`, `toast`, `confirmModal.open`, `editModal.open`, `dateFilter.setup/dataNoIntervalo`, `listarDropdown`, `normalizar`, `titleCase`, `fmtMoeda`, `fmtData`, `hoje`, `onMutacaoExterna`.

#### Sessão / acesso
- `op = Op.getOperadorAtual()`; se faltar `op.hash` ou `op.nome` → mostra bloco `#acessoBloqueado` e esconde `#formWrap`:
  - Título `Acesso restrito`; texto `Você precisa entrar pelo ` + link `painel principal` (index.html) + ` primeiro.`
- Senão `Op.gateAcesso('painel_central')` (chave de permissão da tela = `painel_central`).
- `#opNome` recebe o nome da operadora.

#### Layout (ordem)
1. **Topbar** (`header.topbar`): link `← Voltar` (index.html); título `Painel Central` / subtítulo `Visão consolidada por tipo de serviço`; à direita `Logada: <nome>`.
2. **Banner órfãos** `#bannerOrfaos` (oculto por padrão; amarelo `#fef5e2→#fce9c4`, borda esquerda `#c47c34`): ícone `⚠`, título padrão `Orçamentos fechados sem fechamento criado`, sub padrão `Provavelmente venda travou no meio do fluxo. Reconcilie um por um.`, botão `Ver e resolver`. Quando há órfãos: título `N orçamento(s) fechado(s) sem fechamento criado`; sub `Provavelmente venda travou no meio do fluxo (bug antigo). Reconcilie um por um pra a venda aparecer no faturamento.`
3. **Banner excessos** `#bannerExcessos` (oculto; vermelho `#fbe7e5→#f6cfcb`, borda `#b0524a`): `⚠`, título padrão `Serviços com pagamento acima do valor`, sub padrão `RC vinculado ao serviço errado ou valor cadastrado desatualizado , reconcilie caso a caso.`, botão `Ver e resolver`. Quando há: título `N serviço(s) com pagamento acima do valor · R$ X em excesso`; sub `RC vinculado ao serviço errado ou valor cadastrado desatualizado. Reconcilie um por um pra o caixa bater.`
4. **Cabeçalho do painel**: título `Painel Central` (serif 32px, cor `--gold`); botão-pílula `#btnModo` (title `Alternar entre Financeiro e Agenda`) com texto `Financeiro` / `Agenda` + `⇄`; à direita botão-ícone (SVG de pessoa) `#btnAbrirFichaPaciente` (title `Ficha completa da paciente , busque pelo nome`, aria-label `Abrir ficha da paciente`). (Comentário: filtro Consultora foi removido do DOM.)
5. **Abas** (role tablist): `Consultas` (ativa), `Acompanhamentos`, `Protocolos`, `Cirurgias`, `Produtos`, `Avulsos` (title `Exames e procedimentos avulsos`). À direita, **busca global** `#buscaGlobal` placeholder `Buscar pacientes` + botão `×` (title `Limpar`).
6. **Subtítulo** `#tabSub` (itálico, centro). Texto inicial `Quanto cada paciente já pagou e o saldo em aberto. Use a busca pra filtrar.`; depois troca pelo `subTexto` da aba (ver abaixo); com busca global ativa: `Buscando "<texto>" em todas as abas.`; modo Agenda: `Cada linha é uma paciente. Expanda pra ver todos os agendamentos.`
7. `#subFiltroAcomp` (div vazio, `display:none`; o sub-filtro Fechados/Em aberto foi removido do HTML — o JS ainda o referencia mas não há botões `.sub-pill` nem `#cntFechados/#cntAberto`).
8. **KPIs** `#kpiGrid` (3 cards; escondido no modo Agenda):
   - azul `Total Faturado` (`R$ 0,00`)
   - verde `Já Recebido` + barra de progresso + texto `0% recebido`
   - laranja `Saldo em Aberto`
9. **Filtros** (`.filtros-row`):
   - `#filtroPeriodo` — componente `Op.dateFilter.setup({label:'Período', defaultPreset:'este_mes'})` (presets: Todos / Hoje / Ontem / Este mês / Mês passado / Custom — conforme comentário; detalhes em `shared/date-filter.js`).
   - `Status` (`select#filtroStatus`) — opções modo Financeiro: `Todos` (""), `Com saldo em aberto` (`__saldo_aberto`), `Quitado (pago total)` (`__quitado`), `Nada pago ainda` (`__nao_pago`), `Status: Fechado`, `Status: Em andamento`, `Status: Perdido`, `Status: Cancelado`. Modo Agenda: `Todas`, `Primeira vez` (`__primeira_vez`), `Agendadas (com próximo)` (`__agendadas`), `Finalizadas (sem próximo)` (`__finalizadas`). Ao trocar de modo, as opções são recriadas; valor preservado se existir.
   - `Tipo` — multi-seleção custom (`#filtroTipoBtn` rótulo `Todos` / nome único / `N tipos`; dropdown com checkbox `Todos` + um checkbox por tipo único da aba, dedup case-insensitive, removendo prefixo `Procedimento: `). Fecha ao clicar fora.
   - `Paciente ou ID` (`input#filtroBusca`, placeholder `Buscar por nome ou código...`) — filtra nome normalizado + código.
10. **Contador** `#contador`: `Carregando...` → `N consulta(s)` / `N cirurgia(s)` / `N registro(s)` / `N resultado(s)` (busca global) / `N paciente(s)` (Agenda); erro: `Erro ao carregar: <msg>`.
11. **Tabela** `table#tabelaDetalhes` (thead/tbody montados via JS).
12. Modais (no fim do body): `#modalFicha`, `#modalExcessos`, `#modalBuscarPac`, `#modalOrfaos`; e modais genéricos `Op.editModal` / `Op.confirmModal`.

#### Carregamento (`carregarTudo`)
Em paralelo (falha individual vira lista vazia):
- `listarAgendamentos {}` → `consultas`
- `listarFechamentos {categoria:'Acompanhamento'|'Protocolo'|'Cirurgia'|'Procedimento'}` → `fechamentos`
- `listarVendaProdutos {limit:5000}` → `produtos`
- `listarRecebimentos {limit:5000}` → `recebimentos`
Depois: `_autoRealizarConsultasPassadas()` — toda consulta com status `agendada/agendado` e data < hoje é atualizada via `atualizarAgendamento {linha, status:'Realizado'}` (silencioso; toast `N consulta(s) passaram pra Realizado`). Em seguida `render()`; e (wrapper) `verificarOrfaos()` + `verificarExcessos()`.
Recarrega também em: `Op.onMutacaoExterna` (broadcast entre abas, implementado em operacao.js), `visibilitychange` (aba visível) e `window focus`.
**Não usa** localStorage/sessionStorage diretamente, nem WhatsApp, nem Google Calendar.

#### Regras de "pago" e "aberto" (fórmulas)
- `pago(serviço)` = soma de `valor` de todos os recebimentos cujo `codigo_servico|codigoServico|idServico` == código do serviço, **excluindo** RCs com `statusPagamento|status_pagamento == 'nao_entrou'` (padrão `confirmado`). Soma o valor bruto (critério "compromisso", não fluxo de caixa; parcelas não importam).
- `aberto = valor − pago`. Cancelado: na linha, "Em aberto" mostra 0 (valor e pago preservados). |aberto|<0,01 → `,`; negativo → `+ R$ X` em `#c47c34` negrito com title `Excesso , pago acima do valor cadastrado. Veja o banner de reconciliação no topo.`
- Consulta com status `cancel*|faltou|remarc*` → valor tratado como 0.
- KPIs: Total Faturado = Σ valor dos itens filtrados; Já Recebido = Σ pago; Saldo = Faturado − Recebido; % = round(pago/faturado×100) → `X% recebido`.
- Filtros de status: `__saldo_aberto` = valor>0 e aberto>0,01; `__quitado` = valor>0 e aberto≤0,01; `__nao_pago` = valor>0 e pago≤0,01; textual = `status` contém o texto (case-insensitive).
- Período: aplicado ao 1º campo de `dataCiclos` da aba (fallback dataLancamento/dataConsulta). Busca global (≥2 caracteres) ignora período, status, busca local, tipo.

#### Abas (fonte de dados e regras) — `TABS_CFG`
| Aba | subTexto (exato) | Ciclos de data (cabeçalho) | Itens |
|---|---|---|---|
| Consultas | `Consultas com valor cobrado e o que já foi recebido (RCs vinculados por código).` | `da consulta` (dataConsulta) / `do agendamento` (dataLancamento) | `consultas` com tipoConsulta vazio ou `Consulta`, exceto exames (tipoAtendimento contém transvaginal/preventivo/colposcopia/biopsia/biópsia); no Financeiro exclui `Retorno`. |
| Acompanhamentos | `Acompanhamentos ativos, valor total contratado e o que já foi pago.` | `Data do fechamento` / `Data lançamento` | fechamentos Acompanhamento; Financeiro: exclui status com negocia/perdido/reembol (mostra Fechado, Cancelado e legados "Em aberto"); Agenda: exclui negocia/aberto + soma consultas tipoConsulta=Acompanhamento. |
| Protocolos | `Protocolos fechados, valor e saldo em aberto.` | idem | fechamentos Protocolo sem negocia/aberto (+ consultas Protocolo no modo Agenda). |
| Cirurgias | `Cirurgias fechadas, valor cobrado e situação do pagamento.` | idem | fechamentos Cirurgia sem negocia/aberto (+ consultas Cirurgia no Agenda). |
| Produtos | `Produtos vendidos avulso à paciente (Avozon etc).` | `Data da venda` / `Data lançamento` | `listarVendaProdutos`; pago = Σ RCs do `idProduto` (se não tem código, pago = valor); status padrão `Vendido`. |
| Avulsos | `Exames (Transvaginal, Preventivo, Colposcopia, Biópsia) e procedimentos avulsos (Ledterapia, Laser CO2 etc).` | `Data do serviço` / `Data de lançamento` | consultas-exame (categoria `Exame`) + fechamentos `Procedimento` (PC), tipo padrão `Procedimento avulso`. |

Cabeçalho da coluna data: label do ciclo (prefixa `Data ` se não contiver "Data/Última/Próxima"), ícone `⇄` (title `Clique pra alternar entre data da consulta e data de lançamento`). Clicar alterna o ciclo (ordenação por esse campo); trocar de aba reseta.

#### Tabela — modo Financeiro
Colunas: `<Data …> ⇄` | `Paciente` | (`Origem` só com busca global) | `Tipo` | `Valor` | `Pago` | `Em aberto` | `NF` (title `Nota fiscal , status agregado dos RCs deste serviço`) | `Ações`.
- Cabeçalhos ordenáveis (Paciente, Origem, Tipo, Valor, Pago, Em aberto, Status): ícone `⇅` (opacidade .35) → `▲` asc → `▼` desc → 3º clique volta à ordenação padrão por data (desc). Title `Clique pra ordenar por <label>`. Comparação numérica ou `localeCompare pt-BR` numérico.
- Linha: caret `▸` (gira 90° ao expandir) só se o item tem código; data do filtro em dd/mm/aaaa (+ `ord: <data>` pequeno se a ordenação usa outro campo); paciente em Title Case; Origem = chip com a categoria; Tipo (para Acompanhamento com profissional: 2ª linha `Chris Potter` se o nome contém "chris", senão `Dra. Mychelle` — **nomes fixos no código**); valores com `Op.fmtMoeda`, vazio = `,`.
- Cancelado: borda esquerda 3px `--danger` e fundo `rgba(231,76,60,.03)`.
- Coluna NF (`criarSelectNotaFiscal`): sem RCs → `,`. Status de cada RC derivado de `notaFiscal|nota_fiscal|tipo_entrada`: válidos `A emitir`, `Emitida`, `Não se aplica`; mapeia legados "Sim - Emitida"→Emitida, "Sim - Pendente/A emitir"→A emitir, "não"/"não se aplica"→Não se aplica; qualquer outro → `A emitir`.
  - Todos iguais: select com 3 opções; trocar aplica em todos os RCs (`atualizarRecebimento {linha, notaFiscal}` um a um); toast `NF: <status> (N pagto)`.
  - Misto: 1ª opção desabilitada `⚠ X pendente · N pagto`; optgroup `Trocar TODOS pra` (3 opções); um optgroup por RC (pendentes primeiro) rotulado `<⚠ |✓ |- ><RC> · <forma> R$ <valor> · agora <status>` com 3 opções (a atual com sufixo ` (atual)`); escolher altera só aquele RC; toast `NF do pagamento: <status>`.
  - Valor legado fora da lista: opção `<valor> (legado)` + 3 opções.
  - Cores do select: Emitida = classe `fechado` (verde), Não se aplica = `outro` (cinza), demais = `aberto` (amarelo).
- Ações: lupa (SVG; só se há `observacao`; title/aria `Ver observação`) abre pop-over fixo com título `<código> · <paciente>` e o texto (fecha ao clicar fora); `✎` (title `Editar`) → `abrirEdicao`; `🗑` (classe danger, title `Remover`) → `abrirRemocao`.
- Clique na linha (Financeiro, com código) → expande **linha de pagamentos** (`criarLinhaPagamentos`):
  - Título `Pagamentos vinculados a <código> , N recebimento(s)`.
  - Vazio: `Nenhum pagamento lançado ainda pra este serviço.`
  - Tabela: `Código` | `Data` | `Forma` | `Parcelas` (`Nx`, dir.) | `Valor` (verde `#2ecc71`, dir.) | ações: `✎` (title `Editar pagamento` → modal Editar pagamento) e `🗑` (title `Excluir pagamento` → confirm `Excluir pagamento?`, subtítulo `<RC> · R$ X · <forma>`, mensagem `Esta ação apaga o recebimento e não pode ser desfeita. O valor volta a aparecer como saldo em aberto no serviço.`, botão `Excluir` (perigo) → `removerRecebimento {linha}`; toast `Pagamento excluído`).
  - Se a paciente tem RCs **sem código de serviço** (match por nome normalizado): divisor + título `⚠ Recebimentos desta paciente sem vínculo , N RC(s)`; sub `Foram lançados sem escolher o serviço , por isso não aparecem como pago em nenhuma consulta. Clique em "Vincular" pra ligar ao serviço aberto atual (<código>).`; mesma tabela (valor em `#c47c34`) com botão `Vincular` (title `Vincular este RC ao serviço <código>`) → confirm `Vincular ao serviço?` / sub `<RC> · R$ X → <código>` / msg `O pagamento será vinculado a "<código>" e passará a abater o saldo em aberto deste serviço.` / botão `Vincular` → `atualizarRecebimento {linha, idServico}`; toast `Pagamento vinculado`. E `✎` editar.
- Vazio: `Sem dados no período/filtro` / `Ajuste os filtros ou registre um novo agendamento.`

#### Tabela — modo Agenda (por paciente)
- Colunas: `Última consulta` | `Paciente` | `Próxima consulta` | `Agendamentos` | `Ações` (vazia).
- Eventos = todas as `consultas` com data (Consultas: todas; Acompanhamentos/Protocolos/Cirurgias: filtra por tipoConsulta; Produtos: nenhum; Avulsos: todas — (não confirmado se intencional)). Agrupa por nome normalizado; paciente aparece se tem ≥1 evento no período; busca por nome.
- Última = maior data ≤ hoje; Próxima = menor data > hoje. Sem última → chip azul `Primeira vez`. Próxima: data (azul `#2c4e7c`) + tipo (antes de `:`) em caixa alta; sem próxima → `,`. Coluna Agendamentos = chip com contagem.
- Filtros de status semânticos (`__primeira_vez` sem última; `__agendadas` com próxima; `__finalizadas` com última e sem próxima).
- Ordenação: com próxima primeiro (crescente), depois por última desc.
- KPIs (embora o grid fique oculto): `N pacientes`, `N com próximo agendamento`, `N agendamentos totais`, progresso `Modo Agenda`.
- Vazio: `Sem agendamentos no período` / `Ajuste o filtro ou registre um novo agendamento.`
- Clique na linha → expand: título(s) `Tempo para finalização: X meses|dias` (1 acompanhamento) ou `Tempo para finalização <tipo>: X` (vários) ou `finalizado`; sem acompanhamento: `Agendamentos de <nome>`. Cálculo: fim = dataFechamento do AC (via `codigoServicoPai`) + tempoPrevisto meses; >30 dias → `round(dias/30)` meses.
  - Sub-tabela: `Data` | `Tipo` (chip `<categoria> · <tipo do pacote>`; cores: consulta azul `#e0edfb/#1e5397`, acompanhamento gold, protocolo `#fef3d7/#a67a20`, cirurgia `#fddcda/#a33328`; tipo do pacote via `codigoServicoPai` exato, `sem vínculo` se pai apagado, senão heurística por nome — primeiro+último nome) | `Atendimento / Procedimento` (sem prefixo `Procedimento: `) | `Status` (select inline) | `Ações` (chip de prazo + `✎`).
  - Chip de prazo (AC/PR/CR com dataFechamento+tempoPrevisto): `finalizado` (`#7a7a7a`), `termina hoje` (`#c47c34`), `Nd` (<30 dias, `#c47c34`), `N mês|meses` (`#9b514c`); title `Início: dd/mm/aaaa · Tempo previsto: N meses · Fim: dd/mm/aaaa` (fim = início + N meses, dia limitado ao último dia do mês).
- Busca global ativa no modo Agenda: usa a tabela "Financeiro" com coluna `Status` (select) no lugar de Valor/Pago/Em aberto/NF; Tipo em 2 linhas (atendimento / procedimento em itálico / profissional).

#### Status inline (`criarSelectStatus`) — opções por tipo
- Produto: `Vendido`, `Entregue`, `Cancelado`.
- Nota fiscal: `A emitir`, `Emitida`, `Não se aplica`.
- Modo Agenda (qualquer outro): `Agendado`, `Realizado`, `Reagendamento`, `Cancelado`.
- Consulta (Financeiro): `Agendado`, `Confirmado`, `Realizado`, `Faltou`, `Reagendamento`, `Cancelado`.
- Fechamentos AC/PR/CR/PC: `Fechado`, `Perdido`, `Orçamento em aberto`, `Cancelado`.
- Valor atual fora da lista entra como 1ª opção `<valor> (atual)`; fechamento legado "Em aberto" aparece como `⚠ Em aberto (legado , corrija)` em vermelho (`#fbe2df/#a53a2f`) com title `Fechamento com status legado , este registro fica invisível no Painel Central. Escolha Fechado ou Cancelado pra corrigir.`
- Cores (`badgeClass`): aberto/reserva/pago → amarelo `#fef3d7/#a67a20`; fechado/entregue/finaliz/realizad → verde `#d7f0e2/#2b7a4b`; andament/confirm/agendad/reagend → azul `#e0edfb/#1e5397`; cancel/faltou/perdid → vermelho `#fddcda/#a33328`; outro → cinza.
- Guard: mudar para `Cancel*`/`Faltou` com RCs vinculados → confirm `Marcar como <novo>?` / `Esse serviço tem N pagamento(s) vinculado(s) somando R$ X. Confirme SÓ se quiser manter os pagamentos no financeiro (ex.: reserva não devolvida). Se for pra estornar, apague os pagamentos primeiro em Histórico de Entradas.` / `Confirmar` (perigo).
- Roteamento: Nota fiscal → `atualizarRecebimento {linha, notaFiscal}`; consulta → `atualizarAgendamento {linha, status}`; produto → `atualizarVendaProduto {linha, status}`; fechamento: `Orçamento em aberto` → `atualizarStatusOrcamento {idServico, status:'Negociação em aberto'}` (erro `serviço sem código , não dá pra reabrir`); `Cancelado` → fluxo de reembolso; demais → `atualizarFechamento {categoria, id, status}`. Toast `Status: <novo>` / `Erro: <msg>`.

#### Modais de edição (`Op.editModal`)
**Editar consulta** (categoria Consulta ou item vindo de `consultas`) — subtítulo `<código> · <Paciente>`:
- `Categoria` (select: Consulta, Exames, Acompanhamento, Protocolo, Cirurgia, Procedimento; inicial `Exames` se tipo é exame) — hint `Trocar pra AC/PR/CR/PC converte em fechamento (código muda, RCs migram). Consulta ↔ Exames só troca a lista de tipos abaixo.`
- `Tipo de atendimento` (select): Consulta → `Consulta clínica`, `Check-Up Ginecológico`, `Retorno` (para Acompanhamento: `Procedimento`, `Retorno`, `Nutricionista`; Protocolo/Cirurgia: `Procedimento`, `Retorno`); Exames → `Transvaginal`, `Preventivo`, `Colposcopia`, `Biópsia`; AC/PR/CR/PC → catálogos `tipos_acompanhamento`/`tipos_protocolos`/`tipos_cirurgias`/`procedimentos` via `Op.listarDropdown`. Tipo atual é incluído se faltar. Preserva sufixo "Procedimento: X" se o tipo não mudar.
- `Data da consulta` (date); `Início` (text `HH:MM`), `Tempo` (select: `Deixar em branco`, `30min`, `1h`, `1h30`, `2h`), `Término` (text `HH:MM`) — os 3 em grid de 3 colunas; time picker com botão relógio e lista 06:00–22:00 de 30 em 30 min; digitação tolerante ("10", "1030", "10:30") normalizada no blur; Término recalculado = Início + Tempo. Tempo pré-selecionado se intervalo salvo = 30/60/90/120 min.
- `Valor da consulta (R$)` (number, step 0.01, min 0) — hint `Pra alterar pagamento, use ▸ na linha e edite o RC. Não altera aqui.`
- `Status` (select conforme regras acima).
- Salvar: Consulta/Exames → `atualizarAgendamento {linha, tipoAtendimento, dataConsulta, horario, horarioFim, valorConsulta, status}` — toast `Exame atualizado` / `Consulta atualizada`. Outra categoria → `moverConsultaParaFechamento {codigo, categoriaDestino, valor, dataFechamento, tipoNovo}` — toast `Convertido pra <cat> , novo código <codigoNovo>`.
- Botão excluir do modal (`onDelete`): confirm `Excluir esta consulta?` / sub `<código> · <Paciente> · <data>` / `Essa ação não pode ser desfeita. O registro da consulta será apagado da agenda.` / `Excluir` → `removerAgendamento {linha}` → `Consulta excluída`. Se erro mencionar recebimento/pagamento/rc → confirm `Esta consulta tem pagamento registrado` / `Já existe recebimento vinculado. Excluir também apaga o(s) pagamento(s) desta consulta. Deseja mesmo excluir?` / `Excluir mesmo assim` → `removerAgendamento {linha, forcarRemocaoRCs:true}` → `Consulta e pagamentos excluídos`.

**Editar produto** — campos: `Categoria` (Produto, Consulta, Acompanhamento, Protocolo, Cirurgia, Procedimento; hint `Trocar converte o produto (código muda pro prefixo novo , CONS/AC/PR/CR/PC , e RCs migram junto).`), `Produto` (text; ao trocar categoria vira select e rótulo `Tipo`), `Data` (date), `Valor do produto (R$)` (mesma hint), `Status` (Vendido/Entregue/Cancelado; padrão `Pago`). Salvar: outra categoria → `moverProdutoPara {codigo, categoriaDestino, valor, dataFechamento, tipoNovo}` (toast `Convertido pra …`); senão `atualizarVendaProduto {linha, produto, data, valor, status}` (toast `Produto atualizado`).

**Editar <categoria>** (Acompanhamento/Protocolo/Cirurgia/Procedimento; título `Editar acompanhamento` etc.) — carrega catálogos `tipos_acompanhamento`, `tipos_protocolos`, `tipos_cirurgias`, `tipos_procedimentos`:
- `Categoria` (Acompanhamento, Protocolo, Cirurgia, Procedimento; hint `Mudar categoria move o registro pra outra tabela (código muda) e reatacha os pagamentos vinculados.`), `Tipo` (select cascata), `Data do serviço` (date), `Tempo previsto (meses)` (number, só AC e PR; hint `Quantos meses dura o pacote. Usado pra calcular o "Faltam Xd" na agenda.`), `Valor do/da <categoria> (R$)` (hint padrão), `Status` (Fechado/Perdido/Orçamento em aberto/Cancelado), `Observações` (textarea, placeholder `Observações internas`).
- Salvar: categoria mudou → `moverFechamento {idAntigo, categoriaOrigem, categoriaDestino, valor, status, dataFechamento, tipo, paciente, observacao, tempoMeses}` → toast `Movido pra <cat> , novo código <cod> (N pagamentos reatachados)`. Status `Orçamento em aberto` → `atualizarStatusOrcamento {idServico, status:'Negociação em aberto'}` → `Voltou pra Orçamento em Aberto`. `Cancelado` → fluxo reembolso. Senão `atualizarFechamento {categoria, id, valor, status, dataFechamento, tipo, observacao, [tempoMeses]}` → `Registro atualizado`.
- Erros genéricos: `Registro sem id`.

**Cancelar <categoria>?** (`_perguntarReembolsoECancelar`) — `Haverá reembolso?` (Não/Sim; hint `Não = fica no faturamento (paciente pagou, dinheiro fica). Sim = sai do faturamento e lança saída de reembolso.`), `Valor a reembolsar (R$)` (padrão = total pago; hint `Só usado se "Haverá reembolso" = Sim. Default = total pago pela paciente.`), botão `Confirmar`. Sim → valida >0 (`valor de reembolso obrigatório`) → `cancelarFechamentoComReembolso {categoria, id, valorReembolso, paciente, codigo}` → `Marcado Reembolsado e saída de R$ X lançada`. Não → `atualizarFechamento {categoria, id, status:'Cancelado'}` → `Marcado Cancelado (continua no faturamento)`.

**Editar pagamento <RC>** (`abrirEdicaoRecebimento`) — subtítulo `<Paciente> · vinc. <código>`:
- `Serviço vinculado` (select): serviços da paciente com saldo em aberto (match: todos os tokens do nome, ignorando da/de/do/das/dos/e) — consultas com valor>0 (`<cod> · <tipo> · <data> · R$`), fechamentos não perdidos/cancelados/reembolsados (`<cod> · <Categoria> <tipo> · <data> · R$`), produtos (`<cod> · Produto <nome> · …`); o atual (`<cod> (atual)`) e `+ Cadastrar novo serviço pra essa paciente`. Hint dinâmico `Serviço vale R$ X · já pago R$ Y · em aberto R$ Z` (ou `Escolha o serviço que este pagamento quita.`).
- Link `+ Vincular a outro serviço também` → linhas de split: select (`, outro serviço ,` + serviços exceto o atual + `+ Cadastrar novo serviço pra essa paciente`), input `Valor`, botão `×`.
- `Data` (date), `Valor pago (R$)` (number), `Forma de pagamento` (`Pix`, `Cartão de crédito`, `Cartão de débito`, `Dinheiro`, `Transferência`, `Boleto`), `Parcelas` (number min 1), `Nota fiscal` (``, `A emitir`, `Emitida`, `Não se aplica`).
- Salvar: `__novo__` → erro `escolha um serviço existente ou cancele , cadastro de novo é feito na tela de Entradas`; Σsplits ≥ valor → erro `Soma dos splits (R$ X) tem que ser MENOR que o valor total (R$ Y)`; `atualizarRecebimento {linha, data, valor: total−splits, formaPagamento, parcelas, idServico, notaFiscal}` + para cada split `recebimento {nome, idServico, data, valor, formaPagamento, numParcelas:1, tipoEntrada: notaFiscal}`; toast `Pagamento dividido em N serviços` / `Pagamento atualizado`.

**Cadastrar novo serviço** (sub-modal a partir de "+ Cadastrar novo serviço") — subtítulo `<nome> , vira o vínculo do pagamento em edição`, botão `Cadastrar`: `Categoria` (Consulta, Exames, Acompanhamento [padrão], Protocolo, Cirurgia, Procedimento, Produto), `Tipo` (cascata; Produto usa `produtos`), `Valor (R$)`, `Tempo (meses)` (padrão 6; só visível para AC/PR; hint `Duração do pacote em meses , só usado em Acompanhamento e Protocolo.`), `Data` (padrão data do RC ou hoje). Validações `escolha o tipo`, `valor obrigatório`. Consulta/Exames → `novaConsulta {nome, dataAgendamento, dataConsulta, tipoConsulta:'Consulta', tipoAtendimento, valorConsulta, status:'Realizado'}`; Produto → `vendaProduto {nome, produto, valor, data, status:'Vendido'}`; demais → `orcamento {categoria, tipo, nome, data, valor, status:'Negociação em aberto', tempoPrevisto}` e depois `atualizarStatusOrcamento {idServico, status:'Fechado'}`. Toast `Serviço <cod> criado , pode salvar o pagamento agora`; no split ainda toast aviso `Serviço criado , agora clique "Salvar" no topo pra o pagamento ser vinculado`.

**Helper `_ajustarPagamento`** (definido, uso não encontrado nesta tela): se 1 RC → `atualizarRecebimento {linha, valor}`; se 0 e valor>0 → `recebimento {… formaPagamento:'Ajuste manual', numParcelas:1}`; >1 → erro `Não dá pra ajustar o total quando há múltiplos pagamentos , edite cada RC pela expansão da linha`.

#### Remoção (`abrirRemocao`) — via `Op.confirmModal`
- RC solto/nota: `Remover pagamento?` / `Apaga o pagamento <RC> de <Paciente> (R$ X). Ação irreversível.` / `Remover` → `removerRecebimento` → `Pagamento removido`.
- Consulta: `Remover consulta?` / `Apaga o agendamento de <Paciente> (<cód>).` + ` Também apaga N pagamento(s) vinculado(s) do financeiro.` / `Remover` → `removerAgendamento {linha, forcarRemocaoRCs: N>0}` → `Consulta removida[ + N pagto]`. Se backend recusar por "pagamento": recarrega e confirm `Ainda tem pagamento vinculado` / `Após atualizar, o sistema achou pagamento(s) que não estavam listados. Remover mesmo assim (apaga os pagamentos junto)?` / `Remover tudo` → força → `Consulta removida + pagamentos`.
- Produto: `Remover produto?` / `Apaga a venda de <Paciente> (<cód>).[ Também apaga …]` → `removerVendaProduto {linha, forcarRemocaoRCs}` → `Produto removido[ + N pagto]`; retry: `Após atualizar, o sistema achou pagamento(s) desse produto. Remover mesmo assim?` → `Produto removido + pagamentos`.
- Fechamento: `Remover <categoria>?` / `Apaga o registro de <Paciente> (<cód>).[…]` → `removerFechamento {categoria, id, forcarRemocaoRCs}` → `Registro removido[ + N pagto]`; retry: `Após atualizar, o sistema achou pagamento(s) desse serviço. Remover mesmo assim?` → `Registro removido + pagamentos`.

#### Modal "Reconciliar fechamentos" (`#modalOrfaos`)
- Fonte: `listarOrcamentosFechadosSemFechamento {}` → `orfaos[]` (`codigo, categoria, valor, paciente, tipo, data`).
- Cabeçalho `⚠ Reconciliar fechamentos` (cor `#c47c34`), contador `N pra resolver`, `×`. Vazio: `Nenhum órfão. Tudo consistente!`
- Card: `<cód> · <categoria> · R$ X` / `<Paciente> · <tipo> · <data>`. Botões:
  - `Criar fechamento` (verde `#2b7a4b`; `Criando...`) → `atualizarStatusOrcamento {idServico, status:'Fechado', dataFechamento}` → `Fechamento <cód> criado`.
  - `Reabrir orçamento` (title `Volta pra "Negociação em aberto" , use se foi engano marcar Fechado`) → confirm `Reabrir orçamento <cód>?` / `Vai voltar pra "Negociação em aberto" na tela de Orçamentos. Use se a venda NÃO aconteceu.` / `Reabrir` → `reabrirOrcamento {idServico}` → `Orçamento <cód> reaberto`.
  - `Dar como perdido` (title `Marca como Perdido (paciente desistiu) , mantém histórico da negociação`) → confirm `Marcar <cód> como Perdido?` / sub `<Paciente> · <cat> · R$` / `A paciente desistiu , mantém o registro na aba "Perdidos" pra histórico.` / `Marcar Perdido` → `atualizarStatusOrcamento {status:'Perdido'}`.
  - `Cancelar` (title `Paciente pagou mas desistiu , pergunta se tem reembolso. Sem reembolso: valor pago fica no faturamento.`) → cria fechamento (`atualizarStatusOrcamento` Fechado) e abre o fluxo de reembolso; erros `falha ao criar fechamento`, `fechamento criado mas não achei em memória , recarregue e tente pelo Painel Central`.
  - `Duplicata` (title `Excluir orçamento , só permite se é duplicata sem pagamento ou fechamento vinculado`) → confirm `Excluir <cód> como duplicata?` / `Ação IRREVERSÍVEL. Use só quando é duplicata / cadastro por engano. Se tiver pagamento vinculado, o backend bloqueia.` / `Excluir` → `removerOrcamento {idServico}` → `Orçamento <cód> excluído`.
- Fecha ao clicar no fundo ou `×`; fecha sozinho quando não sobram cards.

#### Modal "Excesso de pagamento" (`#modalExcessos`)
- Fonte: `listarServicosComExcesso {}` → `excessos[]` (`codigo, tipo, paciente, valor, pago, excesso`) e `somaExcesso`.
- Cabeçalho `⚠ Excesso de pagamento` (cor `#b0524a`), `N pra resolver`. Vazio: `Nenhum excesso. Tudo bate!`
- Card: `<cód> · <tipo> · <Paciente>` / `Valor: R$ · Pago: R$ · Excesso: R$`. Botões:
  - `Ajustar valor pra R$ <pago>` (title `Assume que o valor real do serviço é o total pago`) → confirm `Ajustar valor do serviço?` / `Vai atualizar o valor de R$ X pra R$ Y. Use quando o valor cadastrado estava desatualizado e o pago é o correto.` / `Ajustar valor` → `ajustarValorServico {tipo, codigo, valor: pago}` → `Valor de <cód> ajustado`.
  - `+ Separar em novo serviço` (title `Cria consulta ou fechamento pra absorver o excesso e divide o RC automaticamente`) → modal **Separar excesso em novo serviço** (botão `Criar e dividir`): card `Serviço original` (`<cód> · <tipo>` / `Valor cadastrado: … · Pago: … · Excesso: …`); campos `Categoria do novo serviço` (Consulta [padrão], Acompanhamento, Protocolo, Cirurgia, Procedimento, Produto), `Tipo` (cascata; catálogos `tipos_acompanhamento`, `tipos_protocolos`, `tipos_cirurgias`, `procedimentos`, `produtos`), `Valor do novo serviço` (padrão = excesso, min 0.01), `Data` (padrão = data do RC de maior valor ≥ excesso; hint `Pré-preenchido com a data do pagamento que vai ser dividido , ajuste se o serviço novo aconteceu noutro dia.`). Preview `Depois de separar`: `Valor total pago:`, `Valor do novo serviço:`, `<cód> (original) , pago fica:` (= pago − valor); aviso `Valor precisa ser maior que 0.` → `separarExcessoEmNovoServico {codigoOriginal, categoriaNova, tipoNovo, dataNova, valorNovo}` → `Novo serviço <novoServico> criado , RC dividido`.
  - `👤 Ficha completa` (title `Abre a ficha da paciente pra editar RCs e ver contexto`) → abre a ficha.

#### Modal "Buscar paciente" (`#modalBuscarPac`) → Ficha completa
- Aberto pelo ícone do cabeçalho. Título `Buscar paciente`, input placeholder `Digite parte do nome...`, `×`.
- Lista local (sem chamada ao backend): nomes únicos (normalizados; mantém a grafia mais longa) de consultas, fechamentos, produtos e recebimentos em memória; ordenados; até 300 botões; `+ N pacientes , refine a busca.`; vazio `Ninguém encontrado.` / `Nenhuma paciente na base.` Clique → fecha e abre a Ficha.

#### Modal "Ficha completa" (`#modalFicha`)
- Título `Ficha completa · <Paciente>` (serif, gold), `×`, máx. 1200px / 90vh, corpo rolável. Carregando: `Carregando ficha da paciente...`; erro `Erro ao carregar ficha: <msg>`.
- Backend: `fichaPaciente {nome}` → `{consultas, fechamentos, orcamentos, produtos, recebimentos}`.
- Regras de agrupamento: consultas com valor>0 e não canceladas/faltou/remarc → "Fechamentos" (categoria `Consulta`); o resto → "Agenda". Fechamentos ampliados = fechamentos AC/PR/CR/PC + consultas com valor + produtos. Orçamentos exibidos = status sem "fechad".
- Resumo (faixa cinza): `<n> Fechamentos`, `<n> Orçamentos`, `<n> Agenda`, `<n> Recebimentos`.
- Seção `Fechamentos , N` (cor `#7a3f3b`): `Código` | `Categoria` | `Tipo` | `Data` | `Status` (pílula: negocia/aberto amarelo, cancel/perdido/distrat/reembol/recusad vermelho, demais verde) | `Valor` | `Pago` (verde; calculado com os recebimentos do Painel, excluindo `nao_entrou`) | `Aberto` (laranja se >0,01). Ordenado por data desc. Vazio: `Nenhum fechamento (nem consulta / produto fechado) pra esta paciente.`
- Seção `Orçamentos , N` (`#c47c34`): `Categoria` | `Tipo` | `Data` | `Status` (pílula) | `Valor` | `Observações`. Vazio `Nenhum orçamento registrado.`
- Seção `Agenda , N` (`#5b8fa8`): `Tipo` | `Data` | `Status` (vermelho se cancel/faltou/remarc). Vazio `Nenhum agendamento ou sessão pra esta paciente.`
- Seção `Recebimentos , N` (`#2b7a4b`): `Data` | `Forma` | `Parcelas` (`Nx`) | `Valor` | `Vínculo` (`<Categoria> <tipo>` / `Consulta <tipo>` / `Produto <nome>`; sem código → `⚠ sem vínculo` laranja; código inexistente → `<cód> (código não existe)` vermelho) | `Ação` (`✎` title `Editar recebimento` → modal Editar pagamento). Vazio `Nenhum recebimento lançado pra esta paciente.`
- Fecha por `×` ou clique no fundo.

#### Ações `Op.callApi` usadas nesta tela (28 distintas)
`listarAgendamentos`, `listarFechamentos`, `listarVendaProdutos`, `listarRecebimentos`, `atualizarAgendamento`, `atualizarRecebimento`, `atualizarVendaProduto`, `atualizarStatusOrcamento`, `atualizarFechamento`, `removerRecebimento`, `recebimento`, `moverConsultaParaFechamento`, `removerAgendamento`, `moverProdutoPara`, `moverFechamento`, `removerVendaProduto`, `removerFechamento`, `cancelarFechamentoComReembolso`, `novaConsulta`, `vendaProduto`, `orcamento`, `fichaPaciente`, `listarOrcamentosFechadosSemFechamento`, `reabrirOrcamento`, `removerOrcamento`, `listarServicosComExcesso`, `ajustarValorServico`, `separarExcessoEmNovoServico`. Catálogos via `Op.listarDropdown`: `tipos_acompanhamento`, `tipos_protocolos`, `tipos_cirurgias`, `tipos_procedimentos`, `procedimentos`, `produtos`.

#### Integrações
- BroadcastChannel: indireto via `Op.onMutacaoExterna` (operacao.js). Sem localStorage direto, sem WhatsApp, sem Google Calendar, sem `window.open`.

#### Pontos para CSP / cópia
- 1 bloco `<style>` (~155 linhas); **46** atributos `style="..."` no HTML estático (banners, botões do cabeçalho, modais).
- **5** blocos `<script>` inline (≈4.000 linhas de JS: 329–3739, 3750–4109, 4123–4283, 4298–4313, 4327–4405).
- **0** handlers `on*=` em HTML (todos via `addEventListener`, 71 ocorrências).
- Estilos aplicados via JS: 111 `el.style.cssText = ...` + ~52 `el.style.<prop> = ...` (CSP `style-src` sem `unsafe-inline` não bloqueia CSSOM, mas `innerHTML` com SVG em 1 ponto — botão do time picker, linha 2376).
- CDN: `cdn.jsdelivr.net/npm/@supabase/supabase-js@2` (versão flutuante).
- Específico da cliente: título `Painel Central · Dra. Mychelle`, cor `#9b514c`, nomes de profissionais fixos (`Chris Potter`, `Dra. Mychelle`), exemplos "Avozon", "Ledterapia, Laser CO2" em textos, listas fixas de tipos de consulta/exame e formas de pagamento, comentários com nomes de pacientes (não copiar).

### 3.4 Telas financeiras, laboratório, protótipos e componentes compartilhados


Fonte: arquivos servidos em produção (SHA-1 conferido com o deploy `dpl_CbagVDDTdvag8RBNrKHqWHA7hiY7`). Leitura integral de todos os arquivos desta seção (CSS dos blocos `<style>` resumido).

#### Resumo de contagens (CSP)

| Tela | Linhas | `<style>` | `style=""` | `<script>` inline | `on*=` | CDN | Permissão (`gateAcesso`) | No menu? |
|---|---|---|---|---|---|---|---|---|
| form-entradas.html | 701 | 1 | 16 | 1 | 3 | supabase-js@2 (jsdelivr, sem versão fixa) | `entradas` | sim |
| form-historico-entradas.html | 1146 | 1 | 12 | 1 | 0 | idem | `entradas` | via ícone em Entradas |
| form-saidas.html | 493 | 1 | 24 | 1 | 4 | idem | `saidas` | sim |
| form-historico-saidas.html | 760 | 1 | 11 | 1 | 0 | idem | `saidas` | via ícone em Saídas |
| form-despesas-fixas.html | 447 | 1 | 4 | 1 | 0 | idem | `saidas` | via ícone em Saídas |
| form-laboratorio.html | 253 | 1 | 4 | 1 | 3 | idem | `exames` | sim |
| form-historico-laboratorio.html | 319 | 1 | 1 | 1 | 0 | idem | `exames` | via ícone em Laboratório |
| form-resumo-financeiro.html | 928 | 1 | 2 | 1 | 0 | idem | `resumo_financeiro` + senha fixa no JS | sim |
| form-painel-teste.html | 510 | 1 | 2 | 1 | 0 | idem | **nenhuma** | **não** |
| preview-despesas-fixas.html | 403 | 1 | 4 | 1 | 0 | — | — (offline) | **não** |
| preview-nova-despesa.html | 506 | 1 | 10 | 1 | 0 | — | — (offline) | **não** |
| **Total** | | **11** | **90** | **11** | **10** | | | |

Os 10 `on*=` são todos `onclick` (`location.href='index.html'` e `resetar()`). Além disso há estilo via JS (`el.style.cssText`) em praticamente todas as telas e `<style>` injetado dinamicamente pelos componentes (ver seção de componentes). Usam `confirm()` nativo: historico-entradas; `alert/confirm/prompt`: preview-despesas-fixas. Nenhuma destas telas usa BroadcastChannel diretamente nem localStorage; o sincronismo entre abas é via `Op.onMutacaoExterna` (implementado em operacao.js) nas telas historico-entradas, historico-saidas e resumo-financeiro; `sessionStorage['op_resumo_ok']` no Resumo Financeiro. Nenhuma integração WhatsApp/Google nestas telas.

Padrões comuns: topbar (`← Voltar`, título/subtítulo, `Logada: <operadora>`), bloco `Acesso restrito` / `Você precisa entrar pelo painel principal primeiro.` quando não há sessão (`Op.getOperadorAtual()` sem `hash`/`nome`), toasts `Op.toast(msg, 'sucesso'|'erro'|'aviso'|'ok')`, datas `Op.hoje()`/`Op.fmtData`, moeda `Op.fmtMoeda`, nomes `Op.titleCase`, busca sem acento `Op.normalizar`, dropdowns configuráveis `Op.listarDropdown(<chave>)`/`Op.popularSelect` (chaves usadas: `formas_pagamento`, `tipos_acompanhamento`, `tipos_protocolos`, `tipos_cirurgias`, `tipos_procedimentos`, `procedimentos`, `produtos`, `locais_laboratorio`, `laboratorios`, `tipo_atendimento`). Mensagens de erro legadas citam "planilha", "aba Controle de Entrada/Saída/Laboratório" e `operacao-mychelle.gs (v3)` (herança do Apps Script) — reescrever no SaaS.

Itens específicos da Mychelle nestas telas: preços sugeridos hardcoded (Consulta clínica 750, Check-Up Ginecológico 990, "avozon" 100), tipos de consulta/exame fixos no código, banco "Sicredi" nos textos de antecipação, senha fixa do Resumo Financeiro, `dia_corte_cartao` padrão 8, título `· Dra. Mychelle` e `theme-color #9b514c` em todas as páginas.


#### Tela: Entradas (`form-entradas.html`, 701 linhas)

**Propósito:** registrar recebimento (entrada de caixa) de uma paciente, quitando 1 ou mais serviços com saldo em aberto, com 1 ou mais formas de pagamento. Cada par (serviço × forma) vira um registro de recebimento (`RC`).

**Cabeçalho (`<head>`):** `<title>Entradas · Dra. Mychelle</title>`, `meta theme-color #9b514c`. Inclui `shared/fonts.css?v=1`, `shared/form-style.css?v=9`, CDN `https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2` (sem versão fixa), `shared/operacao.js?v=126`, `shared/searchable-select.js?v=7`, `shared/edit-modal.js?v=3`, `shared/date-picker.css?v=1`, `shared/date-picker.js?v=3`.

**Contagens CSP:** 1 bloco `<style>` (linhas ~35-39, pequeno), 16 atributos `style=""`, 1 `<script>` inline (linhas 139-698), 3 handlers `on*=` (`onclick="location.href='index.html'"` no Cancelar; `onclick="resetar()"` e `onclick="location.href='index.html'"` na tela de sucesso). Além disso, muito estilo aplicado via JS (`el.style.cssText = ...`) nas linhas de forma de pagamento e serviços (CSSOM, não bloqueado por CSP, mas é estilo "inline" a migrar para classes).

##### Layout (ordem)
1. **Topbar** (`header.topbar`): link `← Voltar` (index.html); título `Entradas` / subtítulo `Financeiro · Controle de entrada`; `Logada: <nome da operadora>` (`#opNome`); ícone de relógio linkando para `form-historico-entradas.html` (title `Histórico, ver e editar lançamentos anteriores`, aria-label `Histórico`).
2. Bloco **Acesso restrito** (`#acessoBloqueado`, oculto): `<h2>Acesso restrito</h2>` + `Você precisa entrar pelo painel principal primeiro.` (link para index.html). Mostrado quando `Op.getOperadorAtual()` não tem `hash`/`nome`; senão chama `Op.gateAcesso('entradas')` (chave de permissão **`entradas`**).
3. `<h2>Registrar entrada</h2>` + lead `Recebimento de consulta, procedimento ou protocolo. Forma de pagamento e parcelas.`
4. Card com o formulário `#formEntrada`.
5. Tela de sucesso (`#sucessoTela`).
6. Modal `#modalCadastro`.

##### Campos
| Rótulo exato | Tipo | Regras |
|---|---|---|
| `Paciente *` | text (`#paciente`, required, placeholder `Comece a digitar o nome...`, autocomplete off) + hidden `#pacienteSel` (nome) com `dataset.id` (id da paciente) | Autocomplete via `Op.setupPacienteAutocomplete`. Ao escolher: badge com nome + botão `×` (title `Limpar`) e carrega serviços. Se não encontrado: mostra botão `Cadastrar como nova paciente`. Apagar o texto esconde badge/serviços. |
| `Serviços a quitar *` (`#fieldServico`, oculto até escolher paciente) | lista de checkboxes gerada | Hint: `Marca 1 ou mais serviços. Pra cada marcado, digita quanto foi pago desse valor. A soma vira o total da entrada.` Cada item: checkbox + título `<idServico> · <categoria>` + `, <tipo>` + linha `Total R$ X · já pago R$ Y · em aberto R$ Z` + input number `Valor pago` (step 0.01, min 0, desabilitado até marcar; ao marcar, preenche com `totalEmAberto`; ao desmarcar, limpa). Carregando: `Carregando serviços...`. Vazio: `Essa paciente ainda não tem nenhum serviço em aberto. Cadastre o serviço que você tá recebendo agora abaixo.` Erro: `Erro ao carregar serviços: <msg>`. |
| botão `Cadastrar serviço vinculado à paciente` (`#btnNovoServico`) | botão | Após carregar, texto vira `+ Adicionar produto ou serviço` (se há serviços) ou `+ Cadastrar serviço` (se vazio). Abre modal genérico (ver abaixo). |
| `Data *` | date (`#dataEntrada`, required) | Padrão `Op.hoje()`. |
| `Nota fiscal` | select (`#notaFiscal`) | Opções: `( nao informar )` (valor vazio), `Emitida`, `A emitir`, `Não se aplica`. Vai para o campo `tipoEntrada` do recebimento. |
| `Formas de pagamento *` + botão `+` (title `Adicionar forma de pagamento`) | linhas dinâmicas | Cada linha (grid `1.5fr 90px 1fr auto auto auto`): select com placeholder `· forma ·` e opções de `Op.listarDropdown('formas_pagamento')` (fallback: `Pix`, `Cartão de crédito`, `Cartão de débito`, `Dinheiro`, `Transferência`, `Boleto`); input number parcelas (title `Parcelas`, min 1, padrão 1, **visível só se a forma casar `/cart.*cr/i` = cartão de crédito**, senão força 1); input number `Valor` (step 0.01); input date opcional (escondido; title `Data deste pagamento (prevalece sobre a padrão de cima)`) ativado pelo botão de calendário (title `Data diferente pra este pagamento`, pré-preenche com a data global); botão `×` (title `Remover`; se remover a última, recria uma vazia). Hint: `Cada forma vira uma entrada no Financeiro. A soma das formas tem que bater com o total dos serviços marcados, o sistema distribui automaticamente entre eles.` |
| Indicador `#somaFormas` | texto | Se soma = total: `✓ Soma bate com o total (R$ X)` (verde #2ecc71); se falta: `Falta R$ X pra fechar o total` (laranja #f39c12); se excede: `Excede em R$ X` (vermelho #e74c3c). Só aparece se há total de serviços. |
| `Total pago:` (`#totalPagoBox`) | texto | `R$ 0,00` inicial; mostra soma dos valores marcados; oculto se 0. Se houver só 1 linha de forma e ela estiver vazia, auto-preenche com o total. |

##### Botões
- `Cancelar` → volta a index.html (onclick inline).
- `Registrar entrada` (submit). Durante: `Registrando...` / `Registrando i/N...`; em erro: `Desfazendo...`.
- Tela de sucesso: título `Entrada registrada`; sub `<paciente> · N pagamento(s) · R$ total · <Forma R$ X + Forma R$ Y>`; botões `+ Nova entrada` (reseta) e `Voltar ao menu`.

##### Validações / mensagens (toast)
- `Selecione uma paciente` (erro)
- `Marque ao menos um serviço e informe o valor pago`
- `Preencha ao menos uma forma de pagamento com valor`
- `A soma das formas (R$ X) não bate com o total dos serviços (R$ Y)` (tolerância 0,01)
- Erro no meio do lote: rollback best-effort chamando `removerRecebimento` para cada RC já criado e toast `Erro: <msg> (nada foi gravado, pode tentar de novo)`.

##### Algoritmo de distribuição (fórmula)
Emparelhamento guloso: percorre serviços marcados e formas em ordem; cada passo cria um pagamento `min(restanteServiço, restanteForma)` arredondado a 2 casas; avança o ponteiro que zerar (tolerância 0,01). Itens ≤ 0,01 descartados. Cada item → `Op.callApi('recebimento', { nome, idPaciente, idServico, data: dataDaForma || dataGlobal, valor, formaPagamento, numParcelas, tipoEntrada: notaFiscal })`. Retorno esperado `{ok, linha, erro}`.

##### Modal "Cadastrar nova paciente" (`#modalCadastro`)
Título `Cadastrar nova paciente`, sub `Esse nome ainda não está na base.`, campo `Nome completo` (pré-preenchido com o texto digitado), botões `Cancelar` e `Cadastrar e usar` (durante: `Cadastrando...`). Validação: `Nome muito curto` (< 3 caracteres). Chama `cadastrarPaciente {nome}` → retorno `{ok, id, ja_existia}`; badge mostra `<nome> (já cadastrada)` ou `<nome> (recém-cadastrada)`; toast `Paciente cadastrada`.

##### Modal "Cadastrar serviço vinculado" (via `Op.editModal.open`)
- Título `Cadastrar serviço vinculado`; subtítulo `<paciente>, o serviço vira orçamento Fechado e o valor entra na quitação abaixo`; botão `Cadastrar`.
- Campos: `Categoria` (select: `Consulta`, `Exames`, `Procedimento avulso`, `Acompanhamento`, `Protocolo`, `Cirurgia`, `Produto`; padrão `Consulta`); `Tipo / Produto` (select dependente da categoria); `Valor (R$)` (number step 0.01 min 0); `Data` (date, padrão hoje).
- Opções de Tipo por categoria: Consulta = `Consulta clínica`, `Check-Up Ginecológico`, `Retorno` (fixo no código); Exames = `Transvaginal`, `Preventivo`, `Colposcopia`, `Biópsia` (fixo); Procedimento avulso = dropdown `tipos_procedimentos` (fallback `Ledterapia`, `Laser CO2`, `Radiofrequência`); Acompanhamento = `tipos_acompanhamento`; Protocolo = `tipos_protocolos`; Cirurgia = `tipos_cirurgias`; Produto = `produtos` (todos via `Op.listarDropdown`).
- **Preço sugerido hardcoded (específico da Mychelle):** `Consulta clínica` = 750; `Check-Up Ginecológico` = 990; qualquer tipo contendo `avozon` = 100. Só sobrescreve se o valor estiver vazio ou for um valor sugerido anteriormente.
- Validação: `escolha o tipo`; `valor obrigatório`.
- Gravação: Consulta/Exames → `novaConsulta { nome, idPaciente, dataAgendamento: data, dataConsulta: data, tipoConsulta: 'Consulta', tipoAtendimento: tipo, valorConsulta: valor, status: 'Consulta finalizada' }`; Produto → `vendaProduto { nome, idPaciente, produto: tipo, valor, data, status: 'Vendido' }`; demais → `orcamento { categoria (Procedimento avulso→'Procedimento'), tipo, nome, idPaciente, data, valor, status: 'Negociação em aberto' }` seguido de `atualizarStatusOrcamento { idServico: orc.id, status: 'Fechado' }` (erros `falha ao criar orçamento` / `falha ao fechar`). Sucesso: toast `Serviço <id> criado, marca o checkbox abaixo pra registrar o pagamento` e recarrega serviços.

##### Ações `callApi`
`listarServicosPaciente` ({nome} ou {idPaciente, nome}) → `{servicos:[{idServico, categoria, tipo, valor, valorPago, totalEmAberto}]}`; `cadastrarPaciente`; `novaConsulta`; `vendaProduto`; `orcamento`; `atualizarStatusOrcamento`; `recebimento`; `removerRecebimento {linha}`.

Sem BroadcastChannel, sem localStorage direto (sessão via `Op`), sem WhatsApp.


#### Tela: Histórico de Entradas / "Painel de Entradas" (`form-historico-entradas.html`, 1146 linhas)

**Propósito:** painel de recebimentos do período com duas visões: **Fechamentos** (competência: serviços vendidos) e **Fluxo de caixa** (RCs expandidos por parcela). Permite editar o serviço/fechamento, editar/excluir recebimento, confirmar se o pagamento "entrou" e trocar o vínculo RC→serviço (com cadastro inline de novo serviço).

**Head:** `<title>Histórico de Entradas · Dra. Mychelle</title>`. Inclui fonts.css, form-style.css, date-picker.css/js, CDN supabase-js@2, operacao.js?v=126, searchable-select.js?v=7, edit-modal.js?v=3, date-filter.js?v=4. Permissão: `Op.gateAcesso('entradas')`.

**Contagens CSP:** 1 `<style>` (linhas ~17-105), 12 `style=""`, 1 `<script>` inline (215-1143), 0 `on*=`. Usa `confirm()` nativo no "Entrou/Não entrou".

##### Layout
1. Topbar: `← Voltar` (para `form-entradas.html`), título `Histórico de Entradas`, sub `Últimos lançamentos, editar ou remover`, `Logada: <nome>`.
2. Bloco `Acesso restrito` (igual às demais telas).
3. Cabeçalho: `Painel de Entradas` + `Recebimentos financeiros do período. Use os filtros pra segmentar por mês.`
4. **KPIs** (`#kpiGrid`):
   - Card verde 1: rótulo inicial `Total recebido`, valor `R$ 0,00`, sub `compromissos registrados no período`. Na visão Fechamentos o rótulo vira `Total fechado` / sub `serviços vendidos no período, valor cheio (competência)`; na visão Caixa vira `Valores pagos` / `valor cheio dos RCs lançados no período (independe de quando o dinheiro cai)`.
   - Card verde 2 (só visão Caixa): `Entrou no caixa` / sub `dinheiro que efetivamente caiu na conta no período`.
   - Card azul: inicial `Lançamentos` / `RCs únicos registrados no período`; Fechamentos → `Fechamentos` / `serviços vendidos (consulta / acomp / protocolo / cirurgia / produto)`; Caixa → `Parcelas caindo` / `conta cada parcela separadamente`.
5. **Abas de regime**: `Fechamentos` (padrão) | `Fluxo de caixa`. Hint: Fechamentos = `Cada linha é um serviço vendido no período (independente de quando a paciente vai pagar).`; Caixa = `Cada linha é uma parcela que caiu no período (ex: 10x no cartão = 10 linhas de R$200).`
6. **Toolbar de filtros**: filtro de período (`Op.dateFilter.setup`, rótulo `Período`, preset padrão `este_mes`); `Buscar` (placeholder `Filtrar por nome de paciente...`, busca normalizada sem acento); `Tipo` (`Todos`, `Consultas`=Consulta, `Acompanhamentos`, `Protocolos`, `Cirurgias`, `Produtos`); `Forma pagamento` (`Todas` + formas distintas presentes nos RCs, ordenadas; só na visão Caixa); `Status pagto` (`Todos`, `Aguardando confirmação`=aguardando, `Confirmado`, `Não entrou`=nao_entrou; só na visão Caixa). Querystring `?statusPgto=aguardando|confirmado|nao_entrou` pré-seleciona esse filtro.
7. Resumo `#resumo`: `Carregando...` → `<N> fechamento(s) · <R$> total` (Fechamentos) ou `<N> parcela(s) · <R$> total` (Caixa).
8. Cabeçalho da lista: `Data` | `Paciente` | `Serviço` | `Forma pagamento` (vira `Em aberto` na visão Fechamentos) | `Status` | `Valor` | `Ações`.
9. Conteúdo. Estado de carregamento: `Buscando lançamentos...` / `Lendo da aba Controle de Entrada.`

##### Carga de dados
Em paralelo: `listarRecebimentos {limit:5000}`, `listarAgendamentos {}`, `listarFechamentos {categoria}` para `Acompanhamento`, `Protocolo`, `Procedimento`, `Cirurgia`, `listarVendaProdutos {limit:5000}`, e depois `listarServicosIndex {}` (índice código→{categoria,tipo,valor}). Consultas só entram se `valorConsulta > 0` (ignora retornos e sessões SA/SP/SC). `SOMA_PAGO[codigo]` = soma dos RCs por `idServico`. Recarrega ao voltar o foco/visibilidade da aba e em `Op.onMutacaoExterna` (sinal entre abas, implementado em operacao.js).
Erro geral: estado `Histórico ainda não disponível` com texto `A ação backend listarRecebimentos ainda não foi implementada em operacao-mychelle.gs (v3). Quando for, essa tela funciona sozinha.` (texto legado do Apps Script).

##### Visão Fechamentos (linhas)
Filtro por busca, período (data do serviço) e tipo; ordenação por data desc (fixa, sem clique). Colunas: data (`Op.fmtData`); paciente (title case); serviço = categoria + `<small>` `<código> · <tipo>`; **Em aberto** = `max(0, valor − SOMA_PAGO[código])` (cor #d4a21a se > 0,01, senão #2b7a4b); status pill (`sem` se /perdido|cancel|reembol/, `reserva` se /aberto|negoc/, senão `quitado`; texto = status ou `Fechado`); valor cheio; botão lápis `Editar`.
Vazio: `Sem fechamentos ainda` / `Quando fechar venda, aparece aqui.` ou `Nenhum resultado pros filtros` / `Tente outro termo ou ajuste as datas.`
KPIs: Total = soma de valores visíveis; Qtd = nº linhas.

**Modal "Editar <categoria>"** (`Op.editModal`): sub `<paciente> · <código> · <data>`. Campos `Valor (R$)` (number 0.01), `Data` (date), [`Tempo previsto (meses)` só Acompanhamento/Protocolo], `Status` (select). Opções de status: Consulta = `Agendado`, `Realizado`, `Faltou`, `Cancelado`, `Remarcado`; Produto = `Vendido`, `Cancelado`, `Reembolsado`; demais = `Fechado`, `Cancelado`, `Perdido`, `Reembolsado`, `Distratado`. Salva via `atualizarAgendamento {linha, valorConsulta, dataConsulta, status}` / `atualizarVendaProduto {linha, valor, data, status}` / `atualizarFechamento {categoria, id, valor, dataFechamento, status, tempoMeses?}`. Toast `Atualizado`; erro `Erro: <msg>` (modal fica aberto).

##### Visão Fluxo de caixa
- **Expansão de parcelas (fórmula):** se forma contém "crédito/credito" e não "débito" e parcelas > 1 → N linhas de `valor/N`, datas = data base + k meses (k=1..N, dia limitado ao último dia do mês; ou seja a 1ª parcela cai **um mês depois**). Caso contrário 1 linha na data do RC.
- Filtros: busca, período (data da parcela), forma (exata), tipo (via índice do serviço), status pagto (padrão `confirmado` quando vazio).
- KPIs: `Valores pagos` = soma dos RCs (valor cheio) cuja data do RC está no período; `Entrou no caixa` = soma das parcelas visíveis; `Parcelas caindo` = nº parcelas.
- Linha: data; paciente + `<small>` `<idPaciente> · NF: <nota>`; serviço = categoria + `<código> · <tipo>` ou `Vinculado` + código, ou `Sem vínculo`; forma + ` · parcela k/N` + pill `Aguardando`/`Não entrou`; **status financeiro** do serviço: `Sem vínculo`, `Serviço não achado`, `Quitado` (pago/valor ≥ 0,999), `Reserva aberta` (≤ 0,001), `Pago proporcional`; valor da parcela + `<small>` `total R$ X · Nx`.
- Ações: se `statusPagamento = aguardando` → botões `Entrou` (title `Marca que o pagamento caiu de fato`) e `Não entrou` (title `Marca que o pagamento foi devolvido ou nunca caiu`), com `confirm('Tem certeza que quer confirmar|marcar como não entrou o pagamento de <nome> (R$)?')` → `confirmarRecebimento {linha, confirmado}`; toasts `Pagamento confirmado` / `Pagamento marcado como não entrou`; erro sem id `Lançamento sem id, recarregue a página`. Senão → lápis `Editar` e lixeira `Excluir`.
- Vazio: `Sem lançamentos ainda` / `Quando registrar entrada, aparece aqui.` ou `Nenhum resultado pros filtros` / `Tente outro termo ou ajuste as datas.`

**Modal "Editar entrada":** sub `<Paciente> · <data>`. Campos: `Serviço vinculado` (select; hint `Se este pagamento foi vinculado ao serviço errado, troque aqui.`; opções = serviços da mesma paciente com saldo > 0,01 excluindo o próprio RC: consultas `IDCONS · tipo · data · R$`, fechamentos não perdidos/cancelados/reembolsados `CÓDIGO · Categoria tipo · data · R$`, produtos `IDPROD · Produto nome · data · R$`; vínculo atual com ` (atual)`; última opção `+ Cadastrar novo serviço pra essa paciente`). Casamento de nome: igual normalizado, ou todos os tokens (sem `da/de/do/das/dos/e`) contidos. `Data`, `Valor (R$)`, `Forma de pagamento` (`Pix`, `Cartão de crédito`, `Cartão de débito`, `Dinheiro`, `Transferência`, `Boleto` — fixo), `Nº parcelas` (min 1), `Nota fiscal` (``, `Emitida`, `A emitir`, `Não se aplica`). Salva `atualizarRecebimento {linha, data, valor, formaPagamento, parcelas, notaFiscal, idServico}`; toast `Atualizado`. Validação: `escolha um serviço da lista (ou cadastre um novo pelo dropdown antes de salvar)`.

**Modal "Cadastrar novo serviço"** (aberto ao escolher `__novo__`): sub `<Paciente>, vira o vínculo do pagamento em edição`, botão `Cadastrar`. Campos `Categoria` (`Consulta`, `Exames`, `Acompanhamento`, `Protocolo`, `Cirurgia`, `Procedimento`, `Produto`; padrão `Acompanhamento`), `Tipo`, `Valor (R$)`, `Tempo (meses)` (padrão 6, hint `Duração do pacote, só usado em Acompanhamento e Protocolo.`, oculto nas outras), `Data`. Dropdowns: `tipos_acompanhamento`, `tipos_protocolos`, `tipos_cirurgias`, `procedimentos` (atenção: aqui é `procedimentos`, na tela Entradas é `tipos_procedimentos`), `produtos`. Grava: Consulta/Exames → `novaConsulta {..., status:'Realizado'}`; Produto → `vendaProduto {status:'Vendido'}`; demais → `orcamento {categoria, tipo, nome, data, valor, status:'Negociação em aberto', tempoPrevisto}` + `atualizarStatusOrcamento {idServico, status:'Fechado', dataFechamento}`. Toast `Serviço <código> criado, vinculado ao pagamento`; nova opção `<código> · (recém cadastrado)` selecionada.

**Excluir** (`Op.confirmModal`, perigo): título `Excluir lançamento?`, sub `<Paciente> · R$`, mensagem `Esta ação remove a linha da planilha e não pode ser desfeita.`, botão `Excluir` → `removerRecebimento {linha}`; toast `Removido`.

##### Ações `callApi`
`listarServicosIndex`, `listarRecebimentos`, `listarAgendamentos`, `listarFechamentos`, `listarVendaProdutos`, `atualizarAgendamento`, `atualizarVendaProduto`, `atualizarFechamento`, `confirmarRecebimento`, `atualizarRecebimento`, `novaConsulta`, `vendaProduto`, `orcamento`, `atualizarStatusOrcamento`, `removerRecebimento`.


#### Tela: Saídas (`form-saidas.html`, 493 linhas)

**Propósito:** lançar despesa (saída de caixa) com beneficiário, competência, categoria/subcategoria, forma de pagamento e parcelas; ou lançar **antecipação** de recebíveis de cartão.

**Head:** `<title>Saídas · Dra. Mychelle</title>`. Inclui fonts.css, form-style.css, CDN supabase-js@2, operacao.js?v=126, searchable-select.js?v=7, catalogo-despesas.js?v=11, beneficiario-combobox.js?v=7, date-picker.css/js. Permissão: `Op.gateAcesso('saidas')`.

**Contagens CSP:** 1 `<style>` (linhas ~40-46), 24 `style=""` (inclusive nos botões de toggle, rádios, checkbox), 1 `<script>` inline (208-490), 4 `on*=` (`onclick="location.href='index.html'"` ×3 — Cancelar despesa, Cancelar antecipação, Voltar ao menu — e `onclick="resetar()"`).

##### Layout
1. Topbar: `← Voltar` (index), título `Saídas` / `Financeiro · Controle de saída`, `Logada: <nome>`; ícone chave-inglesa → `form-despesas-fixas.html` (title `Despesas fixas — cadastro recorrente`); ícone relógio → `form-historico-saidas.html` (title `Histórico — ver e editar lançamentos anteriores`).
2. `Acesso restrito` (padrão).
3. `<h2>` `Registrar despesa` + lead `Lançamento de saída de caixa com categoria e forma de pagamento.` (ao alternar para Antecipação: `Registrar antecipação` / `Antecipação de parcelas futuras do cartão. Soma no caixa e desconta do "A receber".`).
4. Toggle de 2 botões: `Despesa` (ativo) | `Antecipação`.
5. Card Despesa (`#formSaida`) ou card Antecipação (`#formAntecipacao`).
6. Tela de sucesso.

##### Formulário Despesa — campos
| Rótulo | Tipo | Regras |
|---|---|---|
| `Despesa fixa cadastrada` | select `#selectFixa` | 1ª opção `— Outros (preencher manual) —`; demais via `listarDespesasFixas {somenteAtivas:true}`, texto `<nome> · R$ valor · <subcategoria ou —>`. Hint `Ao escolher uma cadastrada, os campos abaixo se preenchem.` Ao escolher: preenche Beneficiário (=nome), Valor, Subcategoria (e categoria, deduzida do catálogo se ausente), Forma (se existir na lista) e, se `diaVencimento>0`, marca "tem vencimento" e preenche `AAAA-MM(competência)-min(dia,28)`. |
| `Beneficiário *` | text `#descricao`, required, placeholder `Ex.: Unimed, Iclinic, CRM` | Hint `O nome de quem recebe (empresa, banco, pessoa).` Combobox de beneficiários (`Op.setupBeneficiarioCombobox`) — ao escolher um beneficiário com categoria/subcategoria padrão e categoria ainda vazia, preenche ambas (exceto `semPadrao`). |
| `Mês de competência *` | month `#mesComp`, required | Padrão = mês atual (`AAAA-MM`). |
| `Data de pagamento *` | date `#data`, required | Padrão hoje. |
| checkbox `Essa despesa tem data de vencimento?` | checkbox `#temVencimento` | Hint `Marque só se for uma despesa com vencimento (aluguel, salário, imposto, plano de saúde).` Ao marcar mostra `Data de vencimento` (date `#dataVenc`, padrão hoje); ao desmarcar limpa. |
| `Categoria *` | select `#categoria` required | Populado pelo catálogo (`Op.getCatalogoDespesas()` → `window.CATALOGO_DESPESAS`) via `Op.setupCategoriaSubcategoria`. |
| `Subcategoria *` | select `#subcategoria` required, desabilitado até o catálogo carregar | Valores no formato `<categoria>|||<subcategoria>`. |
| `Valor (R$) *` | number min 0 step 0.01 required | |
| `Forma de pagamento *` | select required | `Op.popularSelect(..., 'formas_pagamento', {placeholder:'— selecionar —'})`. |
| `Quantas parcelas` | number min 1, padrão 1 | Visível só se forma = `Cartão de crédito` ou `Crédito`; senão volta a 1. |
| `Essa compra cai ainda na fatura desse mês?` | rádio `caiEsteMes`: `Não — vai pra fatura do mês que vem` (padrão) / `Sim — cai nessa fatura` | Só cartão de crédito. Hint `Depende da data de fechamento do cartão. Se marcar "Sim", a parcela 1 conta ainda nesse mês; se "Não", conta a partir do mês que vem.` |
| `Descrição` | text `#observacao`, placeholder `Ex.: Plano de saúde funcionárias, Conta de luz, Aluguel da sala` | Hint `O que é a despesa — mantém padrão mesmo se o beneficiário mudar.` |

Botões: `Cancelar` (index) e `Registrar saída` (durante `Salvando…`).

Validações (toast): `Preencha o beneficiário`, `Escolha uma categoria`, `Escolha uma subcategoria`, `Preencha o mês de competência`. Payload `despesa`: `{descricao, observacao, data, dataVencimento|null, mesCompetencia, categoria, subcategoria, valor, forma_pagamento, parcelas, parcela1EsteMes (bool), despesaFixaId|null}`. Após salvar chama `Op.finalizarBeneficiario(descricao, categoria, subcategoria)` (registra/atualiza o beneficiário). Sucesso: tela `Saída registrada`, sub `<beneficiário> · R$ · <forma>`, botões `+ Nova saída` / `Voltar ao menu`; se `res.simulado`: toast `Registrado em modo offline` (aviso). Erro: `Erro: <msg>`.

##### Formulário Antecipação — campos
- `Data da antecipação *` (date, padrão hoje ao abrir a aba).
- `Valor antecipado (R$) *` (number, placeholder `Ex: 5000.00`, hint `Valor bruto que a Sicredi vai antecipar.` — **banco "Sicredi" hardcoded**).
- `Custo da antecipação (R$)` (placeholder `Ex: 150.00`, hint `Taxa cobrada pela Sicredi. Deixe em branco se não houver.`).
- `Observação (opcional)` (placeholder `Ex: Antecipação de 10 parcelas`).
- Caixa verde: `Valor líquido no caixa: R$ X` = **valor − custo** (atualiza ao digitar).
- Botões `Cancelar` e `Registrar antecipação` (verde #2b7a4b; durante `Salvando…`).
- Validação: `Valor antecipado é obrigatório`. Chama `antecipacao {data, valor, custo, observacao}` → toast `Antecipação registrada: R$ <valorLiquido> líquido no caixa`; limpa campos (permanece na tela).

##### Ações `callApi`
`listarDespesasFixas`, `despesa`, `antecipacao` (+ catálogo/beneficiários via helpers compartilhados, que chamam `listarCatalogoDespesa`, `listarBeneficiarios`, `cadastrarBeneficiario`/`atualizarBeneficiario` — ver componentes).


#### Tela: Histórico de Saídas / "Painel de Saídas" (`form-historico-saidas.html`, 760 linhas)

**Propósito:** listar despesas do período (por fluxo de caixa ou competência), com KPIs, conciliação de despesas fixas pendentes, edição completa e exclusão.

**Head:** `<title>Histórico de Saídas · Dra. Mychelle</title>`. Inclui fonts.css, form-style.css, date-picker.css/js, CDN supabase-js@2, operacao.js?v=126, edit-modal.js?v=3, date-filter.js?v=4, searchable-select.js?v=7, catalogo-despesas.js?v=11, beneficiario-combobox.js?v=7. Permissão `Op.gateAcesso('saidas')`.

**Contagens CSP:** 1 `<style>` (linhas ~19-96), 11 `style=""`, 1 `<script>` inline (190-757), 0 `on*=`.

##### Layout
1. Topbar: `← Voltar` (→ `form-saidas.html`), `Histórico de Saídas` / `Últimas despesas, editar ou remover`, `Logada:`.
2. `Acesso restrito`.
3. `Painel de Saídas` + `Despesas do período. Use os filtros pra ver por mês ou categoria.`
4. Abas regime: `Fluxo de caixa` (padrão) | `Competência`. Hint caixa: `Filtro por data de pagamento, quando o dinheiro efetivamente saiu.`; competência: `Filtro pelo mês que a despesa se refere, independente de quando o pagamento saiu.`
5. KPIs: vermelho `Total gasto (operacional)`; azul `Despesas` (qtd); laranja `Média por lançamento`.
6. Card `Retiradas de sócios , não contabilizado como despesa` (oculto se não houver): valor + `<N> lançamento(s), só controle de caixa`.
7. Toolbar: período (`Op.dateFilter`, `Período`, `este_mes`); `Buscar` (placeholder `Filtrar por descrição ou subcategoria...`); `Forma pagamento` (`Todas` + formas distintas); `Status` (`Todas`, `Pendentes de confirmação`=pendente, `Confirmadas`=confirmado); botão `↻ Recarregar`.
8. Resumo: `<N> confirmada(s) · <R$> gastos` + (se houver) ` · <N> pendente(s) (<R$> aguardando)` em #a67a20.
9. Cabeçalho: `Data` | `Descrição` | `Forma pagamento` | `Valor` | `Ações`.
10. Lista. Carregando: `Buscando despesas...` / `Lendo da aba Controle de Saída.`

##### Carga
1. `gerarPendentesDespesasFixas {}` (silencioso) → se `criadas>0` toast `<N> despesa(s) fixa(s) aguarda(m) confirmação` (aviso).
2. Paralelo: `listarDespesas {limit:200}` (**limite 200 registros**), `Op.getCategoriasNaoOperacionais()`, `Op.getConfig()`.
3. Filtra categorias ocultas para a operadora logada (`Op.categoriasOcultasDaLogada()`, fail-open).
4. `res.simulado` → toast `Mostrando dados simulados (backend offline)`.
5. Se há pendentes: toast `<N> saída(s) aguardando conciliação. Use o filtro "Status" se quiser ver só elas.`
6. Erro: `Histórico ainda não disponível` + `A ação backend listarDespesas ainda não foi implementada em operacao-mychelle.gs (v3). Quando for, essa tela funciona sozinha.`
Recarrega em `Op.onMutacaoExterna`.

##### Regras / fórmulas
- **Expansão de parcelas:** toda despesa vira N linhas (N = parcelas) de `valor/N`, data = data + (i + offset) meses (suporta data ISO ou dd/mm/aaaa; dia limitado ao último do mês). Para cartão de crédito (`/credito|crédito/`) com `parcela1EsteMes !== true`: `offset = 1` se dia da compra > `dia_corte_cartao` (config, padrão **8**), senão 0.
- **Período:** caixa = data da parcela no intervalo; competência = mês de competência (1º ou último dia no intervalo, ou início do filtro dentro do mês).
- **KPIs:** Total gasto = soma das parcelas visíveis confirmadas e **não** de categorias não operacionais; Retiradas de sócios = soma das confirmadas em categorias não operacionais (`getCategoriasNaoOperacionais` ou `Op.CATEGORIAS_NAO_OPERACIONAIS`); Despesas = nº linhas visíveis (inclui pendentes); Média = Total / nº confirmadas operacionais.
- Ordenação: data desc (fixa).

##### Linha
Classes `pendente` / `incompleto` (sem categoria). Descrição: badge de código (`mae.codigo`) + beneficiário; se pendente: badge `⚠ Aguarda confirmação` e, se existir despesa confirmada com mesma data e valor (±0,01), badge `⚠ Duplicata?` (title `Já existe uma despesa confirmada com mesma data e valor: <código> · <descrição>`); se incompleto: badge clicável `Faltam campos` (title `Clique pra ajustar (categoria, competência, etc.)`) abre edição. `<small>`: observação + ` · fixa` se veio de despesa fixa. Forma: `<forma> · parcela k/N`. Valor: `- R$ parcela` + `<small>` `total R$ X · Nx`.
Ações: pendente → ✓ (title `Confirmar despesa (marca como paga com o valor sugerido)`) → `atualizarDespesa {linha, pendenteConfirmacao:false}` toast `Confirmada`; lápis (title `Editar valor antes de confirmar`). Confirmada → lápis (`Editar despesa completa`) e lixeira (`Excluir despesa completa (todas as parcelas)`).
Vazio: `Sem despesas ainda` / `Quando registrar saída, aparece aqui.` ou `Nenhum resultado pros filtros` / `Tente outro termo ou ajuste as datas.`

##### Modal "Editar despesa"
Sub `<beneficiário> · <data>`. Campos: `Beneficiário` (text + combobox), `Categoria`, `Subcategoria` (via `setupCategoriaSubcategoria` com valores iniciais), `Mês de competência` (month; padrão = competência ou mês da data), `Data de vencimento` (date; padrão vencimento ou data), `Data de pagamento`, `Valor (R$)`, `Forma de pagamento` (`Pix`, `Cartão de crédito`, `Cartão de débito`, `Dinheiro`, `Transferência`, `Boleto`; searchable-select placeholder `· selecionar ·`, busca `Buscar`), `Nº parcelas`, `Cai na fatura desse mês? (cartão)` (`Não, vai pra fatura do próximo mês` / `Sim, cai nessa fatura`), `Descrição (opcional)`. Salvar → `Op.finalizarBeneficiario(...)` + `atualizarDespesa {linha, data, dataVencimento, mesCompetencia, descricao, observacao, categoria, subcategoria, valor, formaPagamento, parcelas, parcela1EsteMes}`; toast `Atualizado`. Botão excluir do modal (`onDelete`) → confirm `Excluir despesa?` / `Esta ação remove a linha da planilha e não pode ser desfeita.` / `Excluir` → `removerDespesa {linha}`; toast `Removido`; se a despesa tinha `despesaFixaId`, segundo confirm `Desativar despesa fixa?` / `Essa despesa veio de uma fixa cadastrada. Quer inativá-la para parar de gerar novos lançamentos automáticos?` / `Sim, inativar` / `Não, manter` → `atualizarDespesaFixa {id, ativo:false}` toast `Despesa fixa inativada` (erro `Erro ao inativar: <msg>`).
**Excluir** (lixeira): mesmo confirm, sem o passo da fixa.

##### Ações `callApi`
`gerarPendentesDespesasFixas`, `listarDespesas`, `atualizarDespesa`, `removerDespesa`, `atualizarDespesaFixa` (+ `getConfig` e catálogo/beneficiários via helpers).


#### Tela: Despesas Fixas (`form-despesas-fixas.html`, 447 linhas)

**Propósito:** cadastro de despesas recorrentes; o backend (`gerarPendentesDespesasFixas`, chamado ao abrir o Histórico de Saídas) gera lançamentos pendentes de confirmação.

**Acesso:** não está no menu; entra pelo ícone de chave-inglesa da tela Saídas. Permissão `Op.gateAcesso('saidas')`.

**Head:** `<title>Despesas Fixas · Dra. Mychelle</title>`; fonts.css, form-style.css, date-picker.css/js, CDN supabase-js@2, operacao.js?v=126, edit-modal.js?v=3, searchable-select.js?v=7, catalogo-despesas.js?v=11, beneficiario-combobox.js?v=7.

**Contagens CSP:** 1 `<style>` (~18-60), 4 `style=""`, 1 `<script>` inline (136-444, `'use strict'`), 0 `on*=`.

##### Layout
1. Topbar: `← Voltar` (→ form-saidas.html), `Despesas Fixas` / `Cadastro recorrente · lançamento automático`, `Logada:`.
2. `Acesso restrito`.
3. Cabeçalho `Despesas Fixas` + `Cadastre uma vez, o sistema gera os lançamentos automaticamente na recorrência que você escolher. As despesas geradas ficam pendentes de confirmação no Painel de Saídas — você confirma ou ajusta o valor.`
4. Card `Nova despesa fixa` / `Preencha e clique em adicionar.`:
   - `Beneficiário *` (text, placeholder `Ex.: Unimed, Iclinic, CRM`, combobox de beneficiário que pré-preenche categoria/subcategoria padrão).
   - `Valor previsto (R$) *` (number 0.01, placeholder `0,00`).
   - `Categoria *` / `Subcategoria *` (catálogo; subcategoria desabilitada até carregar).
   - `Forma pagamento` (select com searchable-select, placeholder `— selecionar —`; opções **fixas no código**: `Pix`, `Cartão de crédito`, `Cartão de débito`, `Boleto`, `Transferência`, `Débito automático`, `Dinheiro`).
   - `Recorrência` (`Semanal`, `Mensal` (padrão), `Semestral`, `Anual`).
   - `Dia do mês` (number 1-31, padrão 5) — se Semanal, rótulo vira `Dia da semana` e mostra select `Domingo`..`Sábado` (padrão `Quarta`=3).
   - `Descrição` (placeholder `Ex.: Plano de saúde funcionárias, Aluguel da sala, Conta de luz`) + botão `+ Adicionar`.
5. Card `Despesas fixas cadastradas` / contador `Carregando…` → `<N> cadastrada(s)` (erro: `Erro ao carregar: <msg>`). Vazio: `Nenhuma despesa fixa cadastrada` / `Preencha o formulário acima pra começar.`
   - Item: nome + badge categoria + `<small>` subcategoria (ou `—`) + observação + `cadastrada em dd/mm/aaaa`; valor `R$ x,xx`; forma; recorrência (`Semanal`/`Mensal`/`Semestral`/`Anual`); dia (`toda dom..sáb`, `dia N`, `dia N · 6/6 meses`, `dia N · 1x ano`); badge `Ativa`/`Inativa`; ações `✎` (`Editar`), `⏸`/`▶` (`Desativar (para de gerar)` / `Reativar`) → `atualizarDespesaFixa {id, ativo}` toast `Despesa desativada|reativada`; `🗑` (`Excluir`) → confirm `Remover despesa fixa?` / `Apaga o cadastro de "<nome>". Lançamentos já gerados no financeiro ficam intactos (mas soltam o vínculo).` / `Remover` → `removerDespesaFixa {id}` toast `Removida`.

**Validações ao adicionar:** `Preencha o beneficiário`, `Valor obrigatório`, `Escolha uma categoria`, `Escolha uma subcategoria`. Payload `cadastrarDespesaFixa {nome, valor, observacao, categoria, subcategoria, formaPagamento, recorrencia, diaVencimento (0-6 se semanal, senão dia ou 1)}`; depois `Op.finalizarBeneficiario`; toast `Despesa fixa cadastrada`.

**Modal "Editar despesa fixa"** (sub = nome): `Beneficiário`, `Valor previsto (R$)`, `Categoria`, `Subcategoria`, `Forma pagamento`, `Recorrência` (valores crus `semanal`, `mensal`, `semestral`, `anual`), `Dia do vencimento` (0-31; vira select de dia da semana se semanal), `Descrição (opcional)`. Salva `atualizarDespesaFixa {id, nome, valor, observacao, categoria, subcategoria, formaPagamento, recorrencia, diaVencimento}`; toast `Atualizada`.

**Ações `callApi`:** `listarDespesasFixas`, `cadastrarDespesaFixa`, `atualizarDespesaFixa`, `removerDespesaFixa`.

---

#### Protótipo: `preview-despesas-fixas.html` (403 linhas)

**Não linkado** no menu (`index.html`) nem em outras telas (verificado por busca de links no index). Protótipo offline com dados mockados em memória ("nada é salvo"); não usa `operacao.js`, Supabase, localStorage nem `callApi`. Título `Preview · Despesas Fixas · Dra. Mychelle`; h1 `Despesas Fixas · Preview`; banner `⚠️ Preview offline — este arquivo não afeta o sistema real. Clique nas abas pra ver cada tela.` Abas `1 · Gestão das fixas`, `2 · Cadastrar nova despesa`, `3 · Histórico com pendentes`. Usa `alert()`, `confirm()`, `prompt()`. Contém nomes fictícios de exemplo em dados mock (não copiar). Inclui só fonts.css e date-picker. Contagens: 1 `<style>`, 4 `style=""`, 1 `<script>`, 0 `on*=`. **Recomendação: não migrar** (é rascunho da tela real Despesas Fixas).

#### Protótipo: `preview-nova-despesa.html` (506 linhas)

**Não linkado** no menu. Protótipo offline em memória (sem storage, sem fetch). Título `Preview — Nova despesa · Dra. Mychelle`; h1 `Nova despesa · Preview`; abas `Lançar despesa`, `Últimos lançamentos`, `Contas bancárias`. Campos do rascunho: `Descrição *`, `Mês de competência *`, `Data de vencimento *`, `Data de pagamento` (hint `Deixe em branco se ainda não foi pago.`), `Valor previsto (R$) *`, `Valor pago (R$)`, `Status *` (`Pendente`, `Pago`, `Parcial`, `Atrasado`, `Cancelado`), `Motivo *` da diferença (`Desconto`, `Juros`, `Multa`, `Diferença esperada (conta de luz, água, etc.)`, `Outro`), `Diferença` (readonly), `Observação (opcional)`, `Categoria *`, `Subcategoria *`, `Conta bancária utilizada`; cadastro de contas (`Nome / apelido *`, `Tipo`: `Banco`, `Dinheiro`, `Cartão de crédito`, `Outro`). Tem um catálogo de categorias próprio embutido (`var CATALOGO = {...}`) que menciona itens como "WhatsApp API"/"WhatsApp oficial" como subcategorias de despesa — **não há integração WhatsApp**, é só texto de catálogo. Contagens: 1 `<style>`, 10 `style=""`, 1 `<script>`, 0 `on*=`. Conceitos (valor previsto × pago, status, contas bancárias) **não existem** na tela real. **Recomendação: não migrar** (registrar como ideia de backlog).


#### Tela: Exame Laboratório (`form-laboratorio.html`, 253 linhas)

**Propósito:** registrar exame laboratorial enviado (coleta/emissão). Sem valor financeiro.

**Head:** `<title>Laboratório · Dra. Mychelle</title>`; fonts.css, form-style.css, CDN supabase-js@2, operacao.js?v=126, searchable-select.js?v=7, edit-modal.js?v=3, date-picker.css/js. Permissão: `Op.gateAcesso('exames')`.

**Contagens CSP:** 1 `<style>` (~34-40), 4 `style=""`, 1 `<script>` inline (138-250), 3 `on*=` (Cancelar → index; `resetar()`; Voltar ao menu).

##### Layout e campos
1. Topbar: `← Voltar` (index), `Exame Laboratório` / `Laboratório`, `Logada:`, ícone relógio → `form-historico-laboratorio.html` (title `Histórico — ver e editar exames anteriores`).
2. `Acesso restrito`.
3. `<h2>Registrar exame</h2>` + lead `Citologia, captura híbrida, biópsia, cultura vaginal e demais exames laboratoriais.`
4. Formulário `#formLab`:
   - `Paciente *` — mesmo componente da tela Entradas (autocomplete, placeholder `Comece a digitar o nome…`, badge com `×` `Limpar`, botão `Cadastrar como nova paciente` + modal `Cadastrar nova paciente` idêntico: `Nome completo`, `Cancelar`, `Cadastrar e usar`, validação `Nome muito curto`, toast `Paciente cadastrada`, `(já cadastrada)`/`(recém-cadastrada)`).
   - `Local *` (select; dropdown `locais_laboratorio`, placeholder `— selecionar local —`; hint `Onde o exame foi feito. Edite a lista pela engrenagem.`).
   - `Exame *` (select; dropdown `laboratorios`, placeholder `— selecionar —`).
   - `Tipo de atendimento` (select; dropdown `tipo_atendimento`, placeholder `—`, pré-selecionado `Particular`).
   - `Situação` (select fixo: `Emitido` (padrão, 1ª opção), `A emitir`, `Em andamento`, `Cancelado`).
   - `Data da coleta *` (date, padrão hoje; hint `Quando o material foi coletado.`) — campo interno `dataEntrega`.
   - `Data da emissão` (date opcional; hint `Quando o laboratório emitiu o resultado. Pode ficar em branco.`) — campo interno `dataRetirada`.
   - Botões `Cancelar` / `Registrar exame` (durante `Salvando…`).
5. Sucesso: `Exame registrado`, sub `<paciente> · <exame> · <local>`, botões `+ Novo exame` / `Voltar ao menu`. `res.simulado` → toast `Registrado em modo offline`.

Validações: `Selecione uma paciente`, `Selecione o local`, `Escolha o exame`. Payload `laboratorio {nome, idPaciente, dataEntrega, dataRetirada, local, exame, tipoAtendimento, situacao}`.

**Ações `callApi`:** `cadastrarPaciente`, `laboratorio`.

---

#### Tela: Histórico Laboratório (`form-historico-laboratorio.html`, 319 linhas)

**Propósito:** listar/editar/excluir exames registrados.

**Head:** `<title>Histórico Laboratório · Dra. Mychelle</title>`; fonts.css, form-style.css, date-picker.css/js, CDN supabase-js@2, operacao.js?v=126, searchable-select.js?v=7, edit-modal.js?v=3, month-filter.js?v=1. Permissão `Op.gateAcesso('exames')`.

**Contagens CSP:** 1 `<style>` (~17-68), 1 `style=""`, 1 `<script>` inline (117-316), 0 `on*=`.

##### Layout
1. Topbar: `← Voltar` (→ form-laboratorio.html), `Histórico Laboratório` / `Exames enviados — editar ou remover`, `Logada:`.
2. Toolbar: filtro de mês (`Op.monthFilter.setup`, rótulo `Mês`; meses derivados das datas de coleta via `setDatas`), `Buscar` (placeholder `Paciente, exame ou local…`; casa nome, exame ou local normalizados), botão `↻ Recarregar`.
3. Resumo: `Carregando…` → `<N> exame(s) visíveis · <T> total na planilha`.
4. Cabeçalho: `Data coleta` | `Local` | `Paciente` | `Exame` | `Atendimento` | `Situação`.
5. Linhas (ordem = a do backend; sem ordenação no cliente): data coleta; local; paciente (title case) + `<small>` `Emitido: dd/mm/aaaa` se houver emissão; exame; tipo de atendimento; badge de situação (classes `sit-emitido`, `sit-a-emitir` (a emitir/andamento), `sit-cancelado`, `sit-outro`) + botões lápis `Editar` e lixeira `Excluir`.
6. Estados: carregando `Buscando exames…` / `Lendo da aba Laboratório.`; vazio `Sem exames ainda` / `Quando registrar exame, aparece aqui.` ou `Nenhum resultado pros filtros` / `Tente outro termo ou ajuste as datas.`; erro `Histórico ainda não disponível` + texto legado sobre `listarLaboratorios` em `operacao-mychelle.gs (v3)`. `res.simulado` → `Mostrando dados simulados (backend offline)`.

Carga: `listarLaboratorios {limit:200}` (**limite 200**).

**Modal "Editar exame"** (sub `<Paciente> · <exame>`): `Data da coleta`, `Data da emissão`, `Local` (dropdown `locais_laboratorio`), `Exame` (`laboratorios`), `Tipo de atendimento` (`tipo_atendimento`), `Situação` (`Emitido`, `A emitir`, `Em andamento`, `Cancelado`). Salva `atualizarLaboratorio {linha, ...campos}`; toast `Atualizado`.
**Excluir:** `Excluir exame?` / `<Paciente> · <exame>` / `Esta ação remove a linha da planilha e não pode ser desfeita.` / `Excluir` → `removerLaboratorio {linha}`; toast `Removido`.

**Ações `callApi`:** `listarLaboratorios`, `atualizarLaboratorio`, `removerLaboratorio`.


#### Tela: Resumo Financeiro (`form-resumo-financeiro.html`, 928 linhas)

**Propósito:** DRE simplificado do período — faturamento (competência), entradas de caixa, saídas operacionais, lucro, margem, "A receber" (parcelas de cartão futuras) e saldo de caixa (com âncora configurável). Duas colunas com o detalhamento de entradas e saídas.

**Head:** `<title>Resumo Financeiro · Dra. Mychelle</title>`; fonts.css, form-style.css, CDN supabase-js@2, operacao.js?v=126, searchable-select.js?v=7, **date-filter.js?v=5** (as outras telas usam v=4), date-picker.css/js. Permissão `Op.gateAcesso('resumo_financeiro')`.

**Contagens CSP:** 1 `<style>` (~14-88), 2 `style=""`, 1 `<script>` inline (208-925), 0 `on*=`. O overlay de senha é montado via JS com `style.cssText`.

##### ⚠ Senha extra hardcoded no cliente
Antes de mostrar o conteúdo, a tela exige uma **segunda senha fixa no código-fonte** (constante `SENHA_RESUMO` em texto puro dentro do HTML publicado; valor não reproduzido aqui). Ao acertar grava `sessionStorage['op_resumo_ok']='1'` (vale até fechar a aba). Overlay: título `Resumo Financeiro`, sub `Área restrita, digite a senha pra continuar`, input password placeholder `Senha`, erro `Senha incorreta`, botões `Cancelar` (→ index.html) e `Entrar` (Enter também envia). **No SaaS: substituir por permissão/RBAC (ou reautenticação), nunca senha no front.**

##### Layout
1. Topbar: `← Voltar` (index), `Resumo Financeiro` / `Entradas vs Saídas, lucro do período`, `Logada:`.
2. `Acesso restrito`.
3. Filtro de período (`Op.dateFilter.setup`, rótulo `Período`, presets: `Todas` (id `todos`), `este_mes` (padrão), `mes_passado`, `custom`).
4. **6 KPIs** (sempre pelo período, ignoram as buscas):
   - `Faturamento` — sub inicial `Total vendido no período` → `<N> venda(s) no período`.
   - `Total de Entradas` — sub inicial `Dinheiro que entrou (caixa)` → `Parcelas recebidas`.
   - `Total de Saídas` — sub `<N> saída(s)`.
   - `Lucro do período` + margem `%` — sub `Faturamento − Saídas`; classe `negativo` se < 0.
   - `A receber` — sub inicial `Parcelas do cartão ainda não caíram` → `<N> parcela(s) do cartão pendente`. Oculto se a operadora tiver a categoria `Sócios e distribuição de lucros` oculta.
   - `Saldo no caixa` — sub `Acumulado até hoje` ou `Projetado até dd/mm/aaaa` (quando "até" ≠ hoje); classe `negativo` se < 0.
5. Duas colunas:
   - **Entradas**: abas `Faturamento` (padrão) | `Fluxo de caixa`; contador `<N> item(ns)`; hint faturamento `Vendas realizadas no período, o que foi fechado/faturado (regime de competência).` / caixa `Parcelas caídas no período, o que efetivamente entrou no caixa (regime de caixa).`; busca `Buscar por paciente...` + soma filtrada. Tabela faturamento: `Data` | `Paciente` | `Origem` | `Valor`; caixa: `Data` | `Paciente` | `Forma pagamento` | `Parcela` (`k/N` ou `À vista`) | `Valor`. Vazio: `Nada pra essa busca.` / `Nenhuma parcela caiu no período.` / `Nenhuma venda no período.`
   - **Saídas**: contador, busca `Buscar por descrição ou subcategoria...` + soma; tabela `Data` | `Descrição` | `Subcategoria` | `Valor`. Vazio `Nenhuma saída pra essa busca.` / `Nenhuma saída no período.` Mostra só parcelas de categorias operacionais.
   - Mensagens iniciais `Selecione o período...`, `Carregando...`, erro `Erro ao carregar.` + toast `Erro ao carregar: <msg>`.
   - Ordenação: data desc. Sem paginação.

##### Carga
Paralelo: `listarRecebimentos {limit:2000}`, `listarDespesas {limit:2000}`, `listarFechamentos` × (`Acompanhamento`, `Protocolo`, `Cirurgia`, `Procedimento`), `listarAgendamentos {limit:2000}`, `listarVendaProdutos {limit:2000}`, `Op.getCategoriasNaoOperacionais()`, `Op.getConfig()`. Filtra categorias ocultas da operadora. Recarrega em `Op.onMutacaoExterna`.

##### Fórmulas
- **Vendas (faturamento)** = fechamentos (exceto status /reembol|perdido/) pela `dataFechamento` + consultas com `valorConsulta>0` e status não /cancel|faltou|remarc/ + produtos com valor>0 e status não /cancel/. `Faturamento` = soma das vendas com data no período.
- **Parcelas de entrada:** cartão de crédito (crédito e não débito) → N parcelas de valor/N, a k-ésima em data + k meses (1ª cai 1 mês depois); demais formas → 1 parcela na data.
- **Parcelas de saída:** não cartão: se parcelas>1, N parcelas mensais a partir da própria data (offset 0); cartão: offset = 0 se `parcela1EsteMes`, senão 1 se dia da compra > `dia_corte_cartao` (config, padrão 8).
- `Total de Entradas` = soma das parcelas (no período) de RCs com `statusPagamento` = confirmado (vazio conta como confirmado).
- `Total de Saídas` = soma das parcelas de saída no período em categorias operacionais (não operacionais = `getCategoriasNaoOperacionais`/`Op.CATEGORIAS_NAO_OPERACIONAIS`).
- `Lucro` = Faturamento − Total de Saídas; `Margem` = Lucro/Faturamento×100 (1 casa, vírgula).
- **Âncora de saldo (config):** `saldo_ancora_data`, `saldo_ancora_caixa`, `saldo_ancora_a_receber`. Data de corte = "até" do filtro ou hoje. `usaAncora` se corte ≥ data da âncora.
- `A receber` = (âncora a receber se usaAncora) + parcelas futuras (> corte) de RCs confirmados lançados até o corte + todas as parcelas de RCs `aguardando` lançados até o corte − RCs de forma /antecipa/ lançados até o corte (após âncora) − ajustes para `nao_entrou`; com regras para não contar em dobro o que já está na âncora (ver código linhas 641-693).
- `Saldo no caixa` = (âncora caixa se usaAncora) + parcelas de entradas confirmadas com data ≤ corte (e > âncora) − parcelas de saídas (todas as categorias) com data ≤ corte (e > âncora).

##### Ações `callApi`
`listarRecebimentos`, `listarDespesas`, `listarFechamentos`, `listarAgendamentos`, `listarVendaProdutos` (+ `getConfig`, categorias não operacionais/ocultas via helpers de operacao.js).


#### Tela: Painel Central (teste) (`form-painel-teste.html`, 510 linhas)

**Propósito:** protótipo funcional (dados reais, só leitura) de uma nova organização do Painel Central, agrupando por paciente em 3 modos: Fechamentos, Agenda, Financeiro.

**Acesso:** **não linkada** no menu `index.html` (só por URL direta). **Não chama `Op.gateAcesso`** — qualquer operadora logada vê (só checa `op.hash`/`op.nome`). Somente leitura (nenhuma ação de escrita).

**Head:** `<title>Painel Central (teste) · Dra. Mychelle</title>`; fonts.css, form-style.css, CDN supabase-js@2, operacao.js?v=126, searchable-select.js?v=7, date-filter.js?v=4.

**Contagens CSP:** 1 `<style>` (~14-86), 2 `style=""`, 1 `<script>` inline (137-506), 0 `on*=`.

##### Layout
1. Topbar: `← Voltar` (index), `Painel Central (teste)` / `Nova organização — Fechamentos · Agenda · Financeiro`, `Logada:`.
2. `Acesso restrito`.
3. Cabeçalho `Painel Central` + badge `Teste — nova estrutura`.
4. Toggle de modo: `Fechamentos` (padrão) | `Agenda` | `Financeiro` (troca fecha todos os expandidos).
5. Filtros: período (`Op.dateFilter`, `Período`, `este_mes`), `Buscar paciente` (placeholder `Nome da paciente…`), botão `Limpar` (zera busca e volta para `este_mes`).
6. KPIs (3 cards, variam por modo):
   - Fechamentos: `Total fechado` (azul), `Já recebido` (verde), `Em aberto` (laranja) = total − recebido.
   - Agenda: `Atendimentos no período`, `Realizados` (status contém finaliz/realiz), `Ainda agendados` (status contém agend).
   - Financeiro: `Pacientes que pagaram`, `Total recebido`, `Recebimentos`.
7. Contador `Carregando…` → `<N> paciente(s)`; erro `Erro ao carregar: <msg>`.
8. Lista por paciente (ordem alfabética), linha clicável (caret `▸`) com: nome, meta `<N> item(s)|evento(s)|pagamento(s)`, dois valores (Fechamentos: total e em aberto — laranja se > 0,01 senão verde; Financeiro: total verde e data do último; Agenda: `<n> futuros` (#f39c12) e `<n> realizados` (#2ecc71)). Ao expandir, tabela:
   - Fechamentos: `Data` | `Tipo` (tag por categoria) | `Descrição` | `Valor` | `Pago` | `Em aberto` (`—` se ≤ 0,01).
   - Agenda: `Data` | `Tipo` | `Descrição` | `Status` (badge: aberto = pago/reserva/aberto; fechado = entregue/fechado/finaliz/realiz; andamento = andament/confirm/agendad/reagend; cancelado = cancel/faltou/perdid; outro).
   - Financeiro: `Data` | `Serviço` (código ou `RC`) | `Forma` (`forma · Nx`) | `RC` (id do pagamento) | `Valor`.
   Eventos de cada paciente ordenados por data desc.
9. Vazio: `Nada no período` / `Ajuste o filtro de período ou a busca.`

##### Regras
- Fechamentos: consultas com valorConsulta > 0 (data = data ou dataConsulta), fechamentos das 4 categorias (dataFechamento), produtos; `pago` = soma dos RCs com `idServico`/`codigo_servico` igual ao código.
- Agenda: todas as consultas (status padrão `Agendada`) + fechamentos.
- Financeiro: recebimentos.
- Período `todos`: inclui itens sem data.

**Ações `callApi`:** `listarAgendamentos`, `listarFechamentos` (×4), `listarVendaProdutos`, `listarRecebimentos`.

**Recomendação:** decidir com a PO se é migrada (é um rascunho não publicado no menu).


#### Componentes compartilhados (JS/CSS de `shared/`, exceto `operacao.js`)

Observação geral de CSP: quase todos estes componentes **injetam um `<style>` dinâmico** no `<head>` (`document.createElement('style')` + `textContent`) — `bc-styles`, `df-styles`, `mf-styles`, `ss-styles` (não confirmado o id), `em-styles`, `pw-toggle-style`. Com CSP estrita (`style-src` sem `'unsafe-inline'`), esses `<style>` dinâmicos **são bloqueados** (a menos que levem nonce). Na migração, mover esse CSS para arquivos `.css` estáticos. Atribuições via `el.style.x = ...`/`cssText` (CSSOM) não são bloqueadas.

O parâmetro `?v=N` nas tags é só cache-busting (ex.: `date-filter.js?v=4` e `?v=5` servem o mesmo arquivo).

##### `shared/catalogo-despesas.js` (245 linhas) — usado por index, form-saidas, form-despesas-fixas, form-historico-saidas
- Define o **catálogo estático** de despesas: 22 categorias / 317 subcategorias. Categorias (nº de subcategorias): Pessoas, folha e benefícios (20); Impostos e obrigações tributárias (14); Estrutura e ocupação (15); Materiais médicos e assistenciais (18); Produtos para revenda (7); Equipamentos médicos (9); Materiais administrativos e de escritório (10); Tecnologia, sistemas e conectividade (23); Marketing e comunicação (24); Relacionamento e experiência do paciente (14); Serviços profissionais e terceirizados (19); Despesas financeiras e bancárias (16); Custos de procedimentos e cirurgias (18); Laboratório, exames e diagnósticos (9); Higiene, esterilização, biossegurança e resíduos (15); Regulatório, qualidade e licenças (19); Educação e desenvolvimento (12); Viagens, transporte e logística (17); Seguros (7); Investimentos e melhorias (17); Outras despesas (8); **Sócios e distribuição de lucros** (6: Distribuição de lucros, Adiantamento de lucros, Devolução de capital, Pagamento de empréstimo ao sócio, Empréstimo da empresa para o sócio, Reembolso de despesas ao sócio) — esta é a categoria "não operacional" usada nos KPIs de Retiradas de sócios. Lista completa de subcategorias está no arquivo (copiar como seed do tenant).
- `Op.getCatalogoDespesas(forceReload)` → chama `listarCatalogoDespesa {}` (retorno `{categorias:[{nome, subcategorias:[{nome}]}]}`); se vazio, **faz seed automático** do catálogo estático via `cadastrarCategoriaDespesa {nome, ordem}` e `cadastrarSubcategoriaDespesa {categoriaId, nome, ordem}` (erros ignorados) e relê. Em erro, usa o estático. Cache em memória; popula `window.CATALOGO_DESPESAS` (`{categoria:[subcategorias]}`).
- `Op.invalidarCacheCatalogo()`, `Op.forcarSeedCatalogo()`, `Op.CATALOGO_STATIC`.
- `Op.setupCategoriaSubcategoria(selCat, selSub, opts)` → popula categoria (`— selecionar —`) e subcategoria (`— selecionar (busque por palavra-chave) —`, valores `categoria|||subcategoria`, com `data-hint` = categoria quando nenhuma categoria escolhida — permite buscar subcategoria em todas). Aplica searchable-select (busca `Buscar categoria` com botão limpar; `Buscar subcategoria ou palavra-chave`). Escolher subcategoria ajusta a categoria automaticamente. `opts.initialCategoria/initialSubcategoria`. Retorna `{getCategoria(), getSubcategoria()}`.

##### `shared/beneficiario-combobox.js` (490 linhas) — form-saidas, form-despesas-fixas, form-historico-saidas
- `Op.setupBeneficiarioCombobox(input, {getContexto, onPick})`: envolve o input num dropdown (`.bc-wrap/.bc-drop`). Ao focar abre lista de `listarBeneficiarios {}` (`{beneficiarios:[{id,nome,categoriaPadrao,subcategoriaPadrao,semPadrao}]}`, cache em memória). Filtro com pontuação: substring (mais forte no início), todas as palavras, Levenshtein ≤ max(2, 40% do tamanho), ou palavra com distância ≤ 1.
- Vazio: `Nenhum beneficiário cadastrado ainda`. Sem match exato: item `+ Cadastrar "<texto>" como novo beneficiário` (também com Enter).
- Ao cadastrar novo, modal `Cadastrar "<nome>"` / `Como esse beneficiário costuma ser usado? Isso ajuda o sistema a pré-preencher categoria e subcategoria nas próximas vezes.` com opções **`Sempre a mesma categoria`** (`Ex.: Cosern, Unimed, aluguel — usa quase sempre pra mesma coisa. O sistema vai lembrar a categoria/subcategoria da 1ª vez.`) e **`Multi-categoria`** (`Ex.: Mercado Livre, Amazon, atacadão — vende coisas variadas. Você escolhe categoria/subcategoria toda vez.`) + `Cancelar`. Chama `cadastrarBeneficiario {nome, semPadrao, categoriaPadrao, subcategoriaPadrao}` (retorno `{ok,id,nome,categoriaPadrao,subcategoriaPadrao,semPadrao,existente}`); toast `Beneficiário cadastrado`; erro `Erro ao cadastrar: <msg>`.
- Cada item tem botão `×` (title `Remover da lista`) → modal `Remover "<nome>"?` / `Só apaga da lista de beneficiários. Os lançamentos já feitos no histórico continuam intactos.` / `Cancelar` / `Remover` → `removerBeneficiario {id}`; toast `Beneficiário removido` / `Erro ao remover: <msg>`.
- Teclado: ↑/↓, Enter, Esc.
- `Op.finalizarBeneficiario(nome, cat, sub)`: se o beneficiário existe, não é `semPadrao` e ainda não tem padrão completo → `atualizarBeneficiario {id?, categoriaPadrao, subcategoriaPadrao}` (aprende a categoria na 1ª vez). `Op.invalidarBeneficiarios()`.
- Textos de exemplo citam fornecedores locais (Cosern) — parametrizar/genéricos no SaaS.

##### `shared/date-filter.js` (262 linhas) — form-dashboard, form-historico-entradas, form-historico-saidas, form-painel-teste, form-resumo-financeiro
- `Op.dateFilter.setup({container, label='Período', defaultPreset, presets?, onChange})` → botão-gatilho com rótulo do filtro + `▾` que abre popover com 2 colunas: presets à esquerda (`Todos`, `Hoje`, `Ontem`, `Este mês`, `Mês passado`, `Personalizado`; também aceita ids `ultimos_7`, `ultimos_30` no cálculo, mas não estão na lista padrão) e à direita `De` / `Até` (date) + botão `Aplicar` (habilitados só em Personalizado; inverte se De > Até). Rótulo custom: `dd/mm/aa → dd/mm/aa`. Fecha com clique fora/Esc. Dispara `onChange({preset, de, ate})` no setup (setTimeout 0). Retorna `{getFiltro(), destroy()}`.
- `Op.dateFilter.dataNoIntervalo(isoData, filtro)` (comparação de strings ISO). `Op.dateFilter.PRESETS`.
- Datas de "este_mes"/"mes_passado" calculadas no fuso do navegador.

##### `shared/month-filter.js` (141 linhas) — form-historico-laboratorio, form-orcamentos-abertos
- `Op.monthFilter.setup({container, label='Mês', onChange})` → `<select>` com `Todos os meses` + meses derivados dos dados (`setDatas(arrayDeDatas)`, ordem desc), rótulo `Junho/26`. API `getMes()`, `setMes()`, `destroy()`; helpers `dataNoMes(data, mes)`, `fmtMes`, `mesDeIso`. Cabeçalho cita "modelo Pinhabel" (outro cliente).

##### `shared/date-picker.js` (210 linhas) + `shared/date-picker.css` (65 linhas) — carregado em quase todas as telas
- Substitui o calendário nativo de todo `input[type=date|month]` (inclusive os criados depois — MutationObserver). Mantém o input nativo como fonte (valor ISO). Popup de data: navegação `‹`/`›`, título `<Mês> <ano>` (Janeiro..Dezembro), cabeçalho `D S T Q Q S S`, rodapé `Limpar` e `Hoje`. Popup de mês: ano com `‹`/`›`, meses `jan..dez`, rodapé `Limpar` e `Este mês`. Abre com clique ou Enter/Espaço; outras teclas fecham (digitação livre); Esc fecha. CSS: esconde o indicador nativo (`::-webkit-calendar-picker-indicator`), identidade terracota `#9b514c`.

##### `shared/searchable-select.js` (325 linhas) — quase todas as telas (não em index nem previews)
- `Op.searchableSelect(select, {placeholder, searchPlaceholder='Buscar', clearable})`: esconde o `<select>` nativo e mostra botão + dropdown com campo de busca (busca normalizada em texto + `data-hint`), vazio `Nada encontrado`, botão `×` (aria `Limpar seleção`) se clearable. Observa mudanças nas `<option>` e no atributo `disabled`; escuta `change`.
- **Auto-aplicação global**: ao carregar, aplica em **todos** os `<select>` da página sem `data-ss-skip`, e em selects adicionados depois (MutationObserver), usando a 1ª opção vazia como placeholder (senão `— selecionar —`). `Op.autoSearchableSelects(root)`.

##### `shared/edit-modal.js` (258 linhas) — index e maioria das telas
- `Op.editModal.open({titulo='Editar', subtitulo, campos:[{id,label,tipo:'text|number|date|month|select|textarea',value,options (string ou {value,label}),step,min,max,placeholder,hint}], confirmLabel='Salvar', onOpen(inputs), onConfirm(values), onCancel, onDelete, deleteLabel='Excluir'})`. IDs dos campos `em-<id>`. Números convertidos para Number (vazio → null). Botões: [`Excluir` (se onDelete; durante `Excluindo…`; se onDelete retornar `false` o modal fica aberto)] `Cancelar` e `Salvar` (durante `Salvando…`). Erro lançado no onConfirm → toast `Erro: <msg>` e modal fica aberto. Fecha com Esc/clique fora. Foca o 1º campo.
- `Op.confirmModal.open({titulo='Confirmar?', subtitulo, mensagem, confirmLabel='Confirmar', cancelLabel='Cancelar', perigo (botão vermelho), onConfirm, onCancel})`; durante `Processando…`.

##### `shared/password-toggle.js` (118 linhas) — só `index.html`
- Adiciona botão "olho" a todo `input[type=password]` (inclusive futuros): aria `Mostrar senha` / `Ocultar senha`, tabindex -1, cor terracota. Cabeçalho do arquivo: "Med Sales BR · Dra. Mychelle".
- Obs.: a senha extra do Resumo Financeiro é criada por JS e não recebe o toggle porque a tela não carrega este arquivo.


---

## 4. Inventário das ações `ACOES.*` (84 no total)

O `callApi`, o BroadcastChannel e os helpers estão descritos em 3.1.2 e nos itens abaixo. A parte 1 tem 35 chaves (31 funcionais e 4 `fechar*` que sempre falham); a parte 2 tem 49.

### 4.1 Parte 1 (linhas 629–1844)


Fonte: produção `mychelle-operacao.vercel.app/shared/operacao.js` (3925 linhas, SHA-1 igual ao deploy READY). Comentário do próprio arquivo: "AÇÕES, mesma interface `callApi(acao, dados)` que os forms já usam. Formatos de resposta idênticos aos do Apps Script v3; `linha` agora é o id (uuid) do registro."

Todas as consultas vão direto ao Supabase com o cliente JS (`sb`), protegidas por RLS no banco (filtro por `cliente_id`; `cliente_id` é preenchido pelo DEFAULT `public.meu_cliente_id()` — comentário em `salvarOperadoras`). Nenhuma ação manda `cliente_id` explicitamente.

##### Constantes e helpers usados por estas ações

| Item | Linha aprox. | Comportamento |
|---|---|---|
| `TELAS` | 331 | Lista de telas controláveis por permissão: `agendamentos` (Agendamentos, form-nova-consulta.html), `orcamentos` (Orçamentos, form-orcamento.html), `orcamentos_abertos` (Orçamentos em Aberto), `entradas` (Entradas), `saidas` (Saídas), `painel_central` (Painel Central, form-dashboard.html), `exames` (Exames, form-laboratorio.html), `resumo_financeiro` (Resumo Financeiro), `manual` (Manual Operacional), `estoque` (Estoque (aplicação), form-aplicacoes.html), `estoque_lotes` (Estoque (lotes), form-estoque.html). |
| `listarOperadoras()` | ~412 | Lê `operacao_config.dados.operadoras` (uma linha por cliente, `.limit(1)`), cache em memória. Fallback se vazio/erro: uma operadora fixa "(Gestora)" sem consultora (nome real no código — trocar por cadastro). |
| `salvarOperadoras(lista)` | ~431 | Sanitiza cada operadora: `nome`, `consultora`, `senhaHash?`, `email?` (lowercase), `admin?` (true), `telas?` (array), `categoriasOcultas?` (array). UPDATE de `operacao_config.dados` (merge preservando outras chaves) por `cliente_id`, ou INSERT se não houver linha. Erro: `operadoras deve ser array`. |
| `temAcesso(telaId)` / `gateAcesso(telaId)` | ~360/~395 | Sem operadora logada → libera; nome `Administradora` (bootstrap) → libera; erro de rede → nega; operadora não encontrada → nega; `admin === true` → libera; sem `telas` → nega; senão `telas.includes(telaId)`. Gate esconde `body` (visibility hidden), em negação mostra toast `Sem acesso a essa tela` e redireciona para `index.html`. |
| `categoriasOcultasDaLogada()` | ~378 | Admin/`Administradora` → `[]`; erro ou operadora não achada → `['Sócios e distribuição de lucros']` (fail-safe); senão `op.categoriasOcultas`. |
| `_consultoraAtual()` | ~470 | Retorna `consultora` da operadora logada (vai para `consultas.consultora`, `vendas_servicos.consultora`, `fechamento_cirurgia.consultora` — comissões do "painel-metas"). |
| `_rows(q)` / `_exec(q)` | ~481 | Executa a query; se `error`, `throw new Error(error.message)`. |
| `_dataOuNull(v)` | ~491 | Primeiros 10 chars; aceita só `YYYY-MM-DD`, senão `null`. |
| `_textoOuNull(v)` | ~496 | trim; vazio → `null`. |
| `_resolverIdPaciente(idPaciente, nome)` | ~505 | Se `idPaciente` veio, usa. Senão compara nome normalizado (minúsculas, sem acento) com todos `cadastro_pacientes` que têm `codigo`. Erros exatos: `nome da paciente obrigatório`; `paciente "<nome>" não está cadastrada com P####. Selecione no autocomplete ou cadastre antes de lançar.`; `paciente "<nome>" tem <n> cadastros distintos. Escolha a certa no autocomplete (o dropdown mostra o P####).` |
| `_atendimentoParaBanco` / `_atendimentoParaTela` | ~540 | Tela "Convênio" ↔ banco "Plano" (só em `consultas.tipo_atendimento`, "Decisão J"). |
| `_auditar(tabela, dados)` | ~551 | INSERT assíncrono (fire-and-forget) em `operacao_auditoria` `{operador: nome logado ou 'desconhecido', tabela, dados (jsonb)}`; erros só no console. |
| `_proximoCodigo(prefixo, fontes)` | ~566 | Para cada `{tabela, coluna}`, lê todas as linhas com `coluna LIKE prefixo%` (paginado), pega o maior número após o prefixo, retorna `prefixo + (max+1)` com 4 dígitos (`P0001`, `AC0042`). Unicidade final garantida por unique `(cliente_id, codigo)` no banco (comentário). Gerado no cliente: sujeito a corrida. |
| `_rowsAll(factory)` | ~592 | Paginação de 1000 em 1000 via `.range()`, teto 200000. |
| `_rowsPaginado(tabela, colunas, orderCol)` | ~611 | Paginação 1000, ordenando ascendente por `orderCol`. |
| `hoje()` | 3741 | Data local `YYYY-MM-DD`. |
| `CATEGORIAS_FECHAMENTO` | (seção dropdowns, ~3600) | `Acompanhamento` → prefixo `AC`, destino `operacao_fechamentos`, temTempo true; `Protocolo` → `PR`, `vendas_servicos`, temTempo true; `Procedimento` → `PC`, `operacao_fechamentos`, temTempo false; `Cirurgia` → `CR`, `fechamento_cirurgia`, temTempo false. |
| `_registroFechamento(categoria, c)` | ~1102 | Monta registro: base `{codigo, paciente, paciente_codigo, valor, status (padrão 'Fechado'), operador, observacao?}`. Cirurgia: `+tipo, data_fechamento (ou hoje), consultora` (data_cirurgia fica vazia). Protocolo: `+servico (=tipo), data (ou hoje), tempo_meses, consultora`. Acomp/Proced: `+categoria, tipo, data_fechamento (ou hoje), tempo_meses` (sem `consultora`: coluna não existe em `operacao_fechamentos`). |
| `_bloquearSeTemRcs(codigo, forcar)` | ~1032 | Lê `operacao_entradas (id, valor)` por `codigo_servico`. Se existir e `forcar !== true`: erro `Esse serviço tem <n> pagamento(s) vinculado(s) somando R$ <total com vírgula>. Apague os recebimentos primeiro em Histórico de Entradas, ou marque "remover pagamentos junto" pra apagar tudo de uma vez.` |
| `_cascadeRemoverRcsDoServico(codigo)` | ~1024 | DELETE `operacao_entradas` onde `codigo_servico = codigo`; erro `falha ao apagar RCs vinculados: ...`. |

Mapa de prefixos de código (de várias ações): `P####` paciente; `CONS####` consulta (Consulta clínica/Check-Up/Retorno); `SA####` sessão de Acompanhamento; `SP####` sessão de Protocolo; `SC####` sessão de Cirurgia; `AC` Acompanhamento; `PR` Protocolo; `PC` Procedimento; `CR` Cirurgia; `VP` venda de produto; `RC` recebimento (entradas — fora desta parte).

##### Tabela-resumo

| Ação | Entrada (`dados`) | Tabelas (L = lê, G = grava, D = apaga) | Retorno |
|---|---|---|---|
| listarOperadores | — | L `operacao_config` | `{operadores:[{nome, consultora}]}` |
| removerPaciente | `codigo` ou `nome` | L(count) consultas, operacao_fechamentos, vendas_servicos, fechamento_cirurgia, operacao_venda_produtos, operacao_entradas, operacao_orcamentos; D cadastro_pacientes; G auditoria | `{ok:true}` |
| listarPacientes | — | L cadastro_pacientes | `{pacientes:[{id (P####), uuid, nome, email, celular, cpf, cadastro_finalizado}]}` |
| cadastrarPaciente | nome, email, dataNascimento, genero, celular, cpf, rg, cep, endereco, numero, complemento, bairro, cidade, convenio, cadastroFinalizado | L/G cadastro_pacientes; G auditoria | `{ok, id, nome}` ou `{ok, id, nome, ja_existia:true}` |
| listarServicos | tipo | L catalogos | `{itens:[string], tipo, fonte:'catalogos'}` |
| servicoAdicionarItem | tipo, item | L/G catalogos | `{ok, item, tipo}` |
| servicoRemoverItem | tipo, item | D catalogos | `{ok, removidos}` |
| listarCatalogoDespesa | — | L catalogo_categorias_despesa, catalogo_subcategorias_despesa | `{categorias:[{id,nome,ordem,naoOperacional,subcategorias:[{id,nome,ordem}]}]}` |
| cadastrarCategoriaDespesa | nome, ordem | G catalogo_categorias_despesa | `{ok, id, nome}` |
| atualizarCategoriaDespesa | id, nome?, ordem? | G catalogo_categorias_despesa | `{ok}` |
| removerCategoriaDespesa | id | D catalogo_categorias_despesa (cascade subs) | `{ok}` |
| cadastrarSubcategoriaDespesa | categoriaId, nome, ordem | G catalogo_subcategorias_despesa | `{ok, id, nome}` |
| atualizarSubcategoriaDespesa | id, nome?, ordem? | G catalogo_subcategorias_despesa | `{ok}` |
| removerSubcategoriaDespesa | id | D catalogo_subcategorias_despesa | `{ok}` |
| servicoRenomearItem | tipo, antigo, novo | G catalogos | `{ok, atualizados}` |
| novaConsulta | nome, idPaciente, tipoConsulta, dataAgendamento, dataConsulta, horario, horarioFim, status, tipoAtendimento, valorConsulta, reserva, notaFiscal, codigoServicoPai, observacao, profissional | L consultas (código), cadastro_pacientes; G consultas | `{ok, id: código}` |
| listarAgendamentos | — | L consultas | `{agendamentos:[...], total}` |
| atualizarAgendamento | linha (uuid) + campos | G consultas | `{ok, linha}` |
| removerAgendamento | linha, forcarRemocaoRCs? | L consultas, operacao_entradas; D operacao_entradas, consultas | `{ok, codigo, rcsRemovidos}` |
| listarAgenda | — | L operacao_agenda_procedimentos | `{agenda:[...], total}` |
| atualizarAgenda | linha + nome?, procedimento?, data?, status?, local? | G operacao_agenda_procedimentos | `{ok, linha}` |
| fecharAcompanhamento / fecharProtocolo / fecharProcedimento / fecharCirurgia | qualquer | — (sempre erro) | lança erro |
| listarFechamentos | categoria | L tabela destino da categoria | `{fechamentos:[...], total, categoria}` |
| atualizarFechamento | categoria, id, valor?, status?, dataFechamento?, tipo?, observacao?, tempoMeses? | G tabela destino | `{ok, linha: registro}` |
| moverFechamento | idAntigo, categoriaOrigem, categoriaDestino, valor, status, dataFechamento, tipo, paciente, pacienteCodigo?, tempoMeses?, observacao? | L origem, operacao_orcamentos (código); G destino, operacao_entradas, consultas; D origem | `{ok, codigoNovo, rcsMovidos, filhasMovidas}` |
| removerFechamento | categoria, id, forcarRemocaoRCs? | L destino, operacao_entradas; D operacao_entradas, destino; G consultas (zera pai) | `{ok, rcsRemovidos}` |
| orcamento | categoria, nome, idPaciente, tipo, tempo/tempoPrevisto, data, valor, status, observacao, sessoes | L operacao_orcamentos + destino (código), cadastro_pacientes; G operacao_orcamentos | `{ok, id: código}` |
| listarOrcamentosAbertos | status? (padrão 'Negociação em aberto'; 'all' = todos) | L operacao_orcamentos, cadastro_pacientes | `{orcamentos:[...], total, statusFiltro}` |
| atualizarStatusOrcamento | idServico, status, dataFechamento? | L/G operacao_orcamentos; L/G/D tabelas destino; L operacao_entradas | ver detalhe |
| listarServicosPaciente | idPaciente e/ou nome | L view operacao_saldo_servicos, operacao_fechamentos, vendas_servicos, fechamento_cirurgia, consultas, operacao_venda_produtos, operacao_entradas | `{servicos:[...], total}` |
| listarServicosIndex | — | L operacao_fechamentos, vendas_servicos, fechamento_cirurgia, operacao_venda_produtos, consultas | `{indice:[{codigo,categoria,tipo,valor}], total}` |
| listarOrcamentosFechadosSemFechamento | — | L operacao_orcamentos, operacao_fechamentos, vendas_servicos, fechamento_cirurgia | `{orfaos:[...], total}` |

Total nesta parte: 35 chaves `ACOES.*` (31 funcionais + 4 `fechar*` bloqueadas).

##### Detalhe por ação

###### listarOperadores
- Entrada: nenhuma. Lê `listarOperadoras()` (`operacao_config.dados.operadoras`).
- Retorno: `{ operadores: [{ nome, consultora ('' se vazio) }] }`. Não expõe `senhaHash`, `telas`, `admin`.

###### removerPaciente
- Entrada: `{ codigo }` (P####) ou `{ nome }` (para cadastro sem código).
- Validação: `codigo ou nome obrigatório`.
- Conta vínculos (`select(..., {count:'exact', head:true})`) por `paciente_codigo = codigo` ou, sem código, `paciente = nome` em: `consultas` ("consulta(s)"), `operacao_fechamentos` ("fechamento(s) AC/PC"), `vendas_servicos` ("protocolo(s)"), `fechamento_cirurgia` ("cirurgia(s)"), `operacao_venda_produtos` ("produto(s)"), `operacao_entradas` ("pagamento(s)"), `operacao_orcamentos` ("orçamento(s)"). Erro de contagem conta como 0.
- Se houver vínculo: erro `Não dá pra apagar, paciente tem: <lista separada por vírgula>. Se for pra remover mesmo, apague os vínculos primeiro.`
- Sem vínculo: DELETE `cadastro_pacientes` por `codigo`, ou por `nome` com `codigo IS NULL`.
- Auditoria: `cadastro_pacientes` `{acao:'removerPaciente', codigo, nome}`. Retorno `{ok:true}`.

###### listarPacientes
- Lê `cadastro_pacientes (id, codigo, nome, email, celular, cpf, cadastro_finalizado)` paginado, ordem por `nome`; descarta sem nome.
- Retorno `{pacientes:[{id: codigo||'', uuid: id, nome (trim), email, celular, cpf, cadastro_finalizado: bool}]}`.

###### cadastrarPaciente
- Entrada: `nome` (obrigatório), `email`, `dataNascimento`, `genero`, `celular`, `cpf`, `rg`, `cep`, `endereco`, `numero`, `complemento`, `bairro`, `cidade`, `convenio`, `cadastroFinalizado` (bool).
- Erro: `nome obrigatório`.
- Deduplicação: busca até 50 por `nome ILIKE '<primeiro token>%'` e compara nome normalizado (sem acento/caixa); fallback `ILIKE nome` (5). Se existe → `{ok:true, id: codigo||'', nome, ja_existia:true}` sem gravar.
- Novo: código `P####` via `_proximoCodigo('P', cadastro_pacientes.codigo)`; INSERT `cadastro_pacientes` com colunas `codigo, nome, email, nascimento, genero, celular, cpf, rg, cep, endereco, numero, complemento, bairro, cidade_uf, convenio, cadastro_finalizado`.
- Auditoria `{acao:'addPaciente', id, nome}`. Retorno `{ok:true, id, nome}`.

###### listarServicos
- Entrada `tipo` (obrigatório; erro `parâmetro "tipo" obrigatório`). Lê `catalogos.nome` onde `tipo = tipo`, ordem nome.
- Retorno `{itens:[nomes], tipo, fonte:'catalogos'}`.

###### servicoAdicionarItem
- Entrada `tipo`, `item`. Erro `tipo e item obrigatórios`. Se não existir `(tipo, nome)`, INSERT `catalogos {tipo, nome}`. Auditoria `{acao:'addItem', tipo, item}` (sempre). Retorno `{ok, item, tipo}`.

###### servicoRemoverItem
- Entrada `tipo`, `item`. Erro `tipo e item obrigatórios`. DELETE `catalogos` por `(tipo, nome)`. Auditoria `{acao:'rmItem', tipo, item, removidos}`. Retorno `{ok, removidos}`.

###### servicoRenomearItem
- Entrada `tipo`, `antigo`, `novo`. Erro `tipo, antigo e novo obrigatórios`. Iguais → `{ok:true, atualizados:0}`. UPDATE `catalogos.nome = novo` por `(tipo, nome=antigo)`. Não renomeia lançamentos históricos (que guardam texto). Auditoria `{acao:'renomearItem', tipo, antigo, novo}`. Retorno `{ok, atualizados}`.

###### listarCatalogoDespesa
- Lê `catalogo_categorias_despesa (id, nome, ordem, nao_operacional)` ordenado por `ordem`, `nome`; se falhar (coluna ausente), relê sem `nao_operacional`. Lê `catalogo_subcategorias_despesa (id, categoria_id, nome, ordem)`.
- Retorno `{categorias:[{id, nome, ordem, naoOperacional: bool, subcategorias:[{id, nome, ordem}]}]}`.

###### cadastrarCategoriaDespesa / atualizarCategoriaDespesa / removerCategoriaDespesa
- Cadastrar: `nome` (erro `nome obrigatório`), `ordem` (padrão 0). INSERT; auditoria `{acao:'cadastrar', nome, id}`; retorno `{ok, id, nome}`.
- Atualizar: `id` (erro `id obrigatório`), `nome?`, `ordem?`. UPDATE com `.select()`; se 0 linhas: `nenhuma linha atualizada (RLS ou id não encontrado)`. Auditoria `{acao:'atualizar', id, mudancas}`. Retorno `{ok}`. Não atualiza `nao_operacional` (não confirmado se outro ponto do código o faz).
- Remover: `id`. DELETE (ON DELETE CASCADE apaga subcategorias; lançamentos guardam só texto e ficam intactos). Auditoria `{acao:'remover', id}`.

###### cadastrarSubcategoriaDespesa / atualizarSubcategoriaDespesa / removerSubcategoriaDespesa
- Cadastrar: `categoriaId` (erro `categoriaId obrigatório`), `nome` (erro `nome obrigatório`), `ordem`. INSERT `{categoria_id, nome, ordem}`.
- Atualizar/remover: iguais às de categoria, na tabela `catalogo_subcategorias_despesa`.

###### novaConsulta
- Entrada: `nome` (obrigatório, erro `nome obrigatório`), `idPaciente`, `tipoConsulta`, `dataAgendamento`, `dataConsulta`, `horario` ('HH:MM'), `horarioFim`, `status`, `tipoAtendimento`, `valorConsulta`, `reserva`, `notaFiscal`, `codigoServicoPai`, `observacao`, `profissional`.
- Código: prefixo por `tipoConsulta`: `Acompanhamento`→`SA`, `Protocolo`→`SP`, `Cirurgia`→`SC`, demais→`CONS`; sequência lida só de `consultas.codigo`.
- `paciente_codigo` via `_resolverIdPaciente` (pode lançar os erros de paciente).
- INSERT `consultas`: `codigo, paciente, paciente_codigo, data_agendamento (ou hoje), data_consulta, horario, horario_fim, status (padrão 'Agendada'), tipo_atendimento ('Convênio'→'Plano'), tipo_consulta, valor_consulta (null se vazio), reserva, nota_fiscal, codigo_servico_pai, observacao, profissional, consultora (da operadora), operador (nome logado)`.
- Auditoria `consultas {acao:'novaConsulta', id, nome}`. Retorno `{ok:true, id: codigo}`.
- Observação: o trigger de Google Agenda (pg_net) dispara a partir de `consultas` (ver seção do modelo de dados — não confirmado aqui).

###### listarAgendamentos
- Lê `consultas` paginado (ordem `data_consulta` asc) com `id, codigo, paciente, paciente_codigo, data_agendamento, data_consulta, horario, horario_fim, status, tipo_atendimento, tipo_consulta, valor_consulta, reserva, nota_fiscal, codigo_servico_pai, consultora, observacao, profissional`; reordena desc por `data_consulta`.
- Retorno `{agendamentos:[{linha (uuid), idConsulta, idPaciente, nome, dataAgendamento, data, dataConsulta, horario (HH:MM), horarioFim (HH:MM), status, tipoAtendimento ('Plano'→'Convênio'), tipoConsulta, valorConsulta (número), reserva, notaFiscal, codigoServicoPai, consultora, observacao, profissional}], total}`. Sem filtro no servidor: traz todas as consultas do cliente.

###### atualizarAgendamento
- Entrada `linha` (uuid, erro `campo "linha" obrigatório`) + qualquer de: `nome`→paciente, `dataAgendamento`, `data`/`dataConsulta`→data_consulta, `horario`, `horarioFim`, `status`, `tipoAtendimento` (Convênio→Plano), `tipoConsulta`, `valorConsulta` ('' ou null → null), `reserva`, `notaFiscal`, `codigoServicoPai`, `observacao`, `profissional`.
- Regra: se `status` casa `/^(cancel|faltou|remarc)/i` → `valor_consulta = 0` (mesmo se enviado valor).
- Erros: `nenhum campo pra atualizar`; `nenhuma linha atualizada (RLS ou id não encontrado)`.
- Auditoria `{acao:'atualizarAgendamento', id, mudancas}`. Retorno `{ok, linha}`.

###### removerAgendamento
- Entrada `linha` (erro `linha (uuid) obrigatório`), `forcarRemocaoRCs` (bool).
- Lê `consultas.codigo`; `_bloquearSeTemRcs` (erro com total pago se houver RC e não forçado); apaga RCs (`operacao_entradas` por `codigo_servico`); DELETE `consultas`. Erro `nenhuma linha removida (RLS ou id não encontrado)`.
- Auditoria `{acao:'removerAgendamento', id, codigo, rcsCascade}`. Retorno `{ok, codigo, rcsRemovidos}`.
- Não desvincula consultas filhas nem trata `codigo_servico_pai` (não aplicável a consulta).

###### listarAgenda
- Lê `operacao_agenda_procedimentos (id, paciente, paciente_codigo, procedimento, data_marcada, situacao, local)` paginado, reordena desc por `data_marcada`.
- Retorno `{agenda:[{linha, id:'', idPaciente, nome, data, procedimento, local, status (=situacao)}], total}`.

###### atualizarAgenda
- Entrada `linha` (erro `campo "linha" obrigatório`), `nome`, `procedimento`, `data`→data_marcada, `status`→situacao, `local`. Erro `nenhum campo pra atualizar`. UPDATE (sem checagem de linhas afetadas). Auditoria `{acao:'atualizarAgenda', id, mudancas}`. Retorno `{ok, linha}`.

###### fecharAcompanhamento / fecharProtocolo / fecharProcedimento / fecharCirurgia
- Desativadas: sempre lançam `Criação direta de fechamento (<Categoria>) desativada. Registre como orçamento e clique "Fechar" em Orçamentos em Aberto.`
- A função `_criarFechamento` continua no código mas não é usada (código morto).

###### listarFechamentos
- Entrada `categoria` ∈ Acompanhamento/Protocolo/Procedimento/Cirurgia; erro `categoria obrigatória: Acompanhamento, Protocolo, Procedimento ou Cirurgia`.
- Colunas por destino: `operacao_fechamentos` → `data_fechamento, tipo, categoria, criado_em, tempo_meses` (filtra `categoria = <categoria>`); `vendas_servicos` → `data, servico, consultora, tempo_meses`; `fechamento_cirurgia` → `data_fechamento, tipo, consultora` (sem tempo). Sempre `id, codigo, paciente, valor, status, observacao`. Ordem desc pela coluna de data, nulls por último.
- Retorno `{fechamentos:[{id, codigo, paciente, dataFechamento, dataLancamento (criado_em[0..10] ou data), valor, status, tipo, observacao, consultora, tempoPrevisto, categoria}], total, categoria}`.

###### atualizarFechamento
- Entrada `categoria` (erro `categoria inválida`), `id` (erro `id obrigatório`), `valor?`, `status?`, `dataFechamento?`, `tipo?` (→`servico` em vendas_servicos), `observacao?` ('' zera), `tempoMeses?` (só Acompanhamento/Protocolo; ignorado nos outros).
- Erros: `nada pra atualizar`; `nenhuma linha atualizada (RLS ou id não encontrado): <tabela> id=<id>`.
- Auditoria `{acao:'atualizarFechamento', id, campos}`. Retorno `{ok, linha: <registro atualizado>}`.
- Não sincroniza o orçamento correspondente (`operacao_orcamentos`) — (não confirmado se outra ação faz).

###### moverFechamento
- Entrada `idAntigo`, `categoriaOrigem`, `categoriaDestino`, `valor`, `status` (padrão 'Fechado'), `dataFechamento`, `tipo`, `paciente`, `pacienteCodigo?`, `tempoMeses?`, `observacao?`.
- Erros: `categoria origem inválida`; `categoria destino inválida`; `mesma categoria, use atualizarFechamento`; `idAntigo obrigatório`; `registro origem não encontrado: ...`.
- Passos: (1) lê origem `codigo, paciente_codigo, tempo_meses, observacao`; (2) novo código no prefixo destino (varre destino + `operacao_orcamentos.codigo_servico`); (3) INSERT destino (`categoria` só em operacao_fechamentos; `tempo_meses` exceto cirurgia; observação da origem se não enviada) — erros `falha ao criar destino: ...` / `falha ao criar destino (RLS?)`; (4) UPDATE `operacao_entradas.codigo_servico` antigo→novo; se falhar, apaga destino e erro `falha ao mover pagamentos vinculados (rollback aplicado): ...`; (5) UPDATE `consultas.codigo_servico_pai` antigo→novo; se falhar, desfaz RCs e destino, erro `falha ao reapontar consultas filhas (rollback aplicado): ...`; (6) DELETE origem; se falhar: `destino criado e pagamentos movidos, mas falha ao deletar origem (duplicado): ...`.
- Não atualiza `operacao_orcamentos` (o orçamento continua com código e categoria antigos) — ponto de atenção.
- Auditoria na tabela destino `{acao:'moverFechamento', de, para, codigoAntigo, codigoNovo, rcs, filhas}`. Retorno `{ok, codigoNovo, rcsMovidos, filhasMovidas}`.

###### removerFechamento
- Entrada `categoria`, `id`, `forcarRemocaoRCs?`. Erros `categoria inválida`, `id obrigatório`.
- Lê código; bloqueia se houver RC (mensagem de `_bloquearSeTemRcs`); apaga RCs vinculados; zera `consultas.codigo_servico_pai` das filhas (erro `falha ao desvincular consultas filhas: ...`); DELETE destino.
- Não mexe no orçamento (`operacao_orcamentos` continua "Fechado" → aparece depois em `listarOrcamentosFechadosSemFechamento`).
- Auditoria `{acao:'removerFechamento', id, codigo, rcsCascade}`. Retorno `{ok, rcsRemovidos}`.

###### orcamento
- Entrada `categoria` (Acompanhamento/Protocolo/Procedimento/Cirurgia; erro `categoria desconhecida: "<categoria>"`), `nome`, `idPaciente`, `tipo`, `tempo` ou `tempoPrevisto`, `data`, `valor`, `status`, `observacao`, `sessoes`.
- Código no prefixo da categoria, varrendo `operacao_orcamentos.codigo_servico` e a tabela destino (o código do orçamento vira o código do fechamento).
- `paciente_codigo` via `_resolverIdPaciente` (erros de paciente).
- INSERT `operacao_orcamentos`: `codigo_servico, paciente_codigo, paciente, categoria, tipo, tempo_meses (só se temTempo), data (ou hoje), valor, status (padrão 'Negociação em aberto'), operador, observacao? (só se preenchida), sessoes? (só se > 0)`.
- Auditoria `{acao:'orcamentoAvulso', id, categoria, subtipo}`. Retorno `{ok, id: codigo}`.

###### listarOrcamentosAbertos
- Entrada `status?` (padrão `'Negociação em aberto'`; `'all'` = sem filtro).
- Lê `operacao_orcamentos (id, codigo_servico, paciente_codigo, paciente, categoria, tipo, tempo_meses, data, valor, status)` desc por `data`; lê todos `cadastro_pacientes (codigo, celular)` para o botão de WhatsApp.
- Retorno `{orcamentos:[{linha, idPaciente, idServico, nome, categoria, tipo, tempo ('' se nulo), data, valor, status, celular}], total, statusFiltro}`. Não retorna `observacao` nem `sessoes`.

###### atualizarStatusOrcamento
- Entrada `idServico` (código do orçamento), `status`, `dataFechamento?`. Erro `idServico e status obrigatórios`.
- Se não existe orçamento com esse código: procura o código nas 3 tabelas destino; achando, cria orçamento retroativo (`status 'Fechado'` provisório, copiando tipo/paciente/data/valor/tempo/observação). Erros `orçamento não encontrado: <código>`, `falha ao criar orçamento retroativo pra <código>`.
- Status ≠ `'Fechado'` (reabertura: Perdido/Recusado/Aberto etc.): se existe fechamento na tabela destino e há RC vinculado → erro `Não dá pra reabrir: esse orçamento já foi fechado e tem pagamento vinculado. Apague os recebimentos primeiro em Histórico de Entradas.`; senão apaga o fechamento (auditoria `fechamentoRemovidoPorReabertura`). Depois UPDATE status do orçamento (auditoria `operacao_orcamentos {acao:'statusAlterado', id, status}`). Retorno `{ok, criadoFechamento:false, fechamentoRemovido:true}` (sempre `true`, mesmo sem fechamento a remover).
- Status = `'Fechado'`: categoria precisa ser fechável, senão erro `Categoria "<cat>" não é fechável (esperado: Acompanhamento, Protocolo, Cirurgia ou Procedimento). Ajuste a categoria do orçamento antes de fechar.` Idempotência: se o código já existe no destino, só seta `status 'Fechado'` lá e no orçamento → `{ok, criadoFechamento:false, jaExistia:true}`. Senão INSERT do fechamento (via `_registroFechamento`, mesmo código do orçamento, `data_fechamento = dados.dataFechamento || hoje()`, `consultora` da operadora logada, observação do orçamento) e depois UPDATE do orçamento. Auditoria `fechamentoCriadoViaOrcamento`. Retorno `{ok, criadoFechamento:true, fechamento: <tabela>, categoria}`.
- Única porta de criação de fechamentos AC/PR/PC/CR.

###### listarServicosPaciente ("serviços a quitar")
- Entrada `idPaciente` e/ou `nome`; erro `idPaciente ou nome obrigatório`.
- Filtro servidor: com id + nome → `paciente_codigo = id OR paciente_codigo IS NULL`; só id → `paciente_codigo = id`; só nome → sem filtro. Filtro cliente por nome: cada palavra da busca (sem acento, ignorando da/de/do/das/dos/e) precisa aparecer no nome.
- Fontes: (1) view `operacao_saldo_servicos` com `em_aberto > 0.01`, só se o fechamento correspondente (nas 3 tabelas destino) estiver com status "fechado" ou sem status; (2) `consultas` com `valor_consulta > 0`, exclui status cancel/faltou/remarc; (3) `operacao_venda_produtos` (exclui status com "cancel"); (4) soma de `operacao_entradas.valor` por `codigo_servico` dos códigos achados.
- Saldo: fechamentos usam `valor_pago` e `em_aberto` da view; consultas e produtos: `aberto = valor − soma RCs`, entra só se `aberto > 0.01`.
- Retorno `{servicos:[{idServico, categoria ('Consulta'/'Produto'/categoria da view), tipo (consulta: tipo_atendimento convertido ou tipo_consulta ou 'Consulta'; produto: produto ou 'Produto'), nome, dataFechamento, valor, valorPago, totalEmAberto}], total}` ordenado asc por data.

###### listarServicosIndex
- Sem entrada. Índice global código→categoria/tipo/valor para rotular RCs no Histórico de Entradas.
- Lê `operacao_fechamentos (codigo, categoria, tipo, valor)`, `vendas_servicos (codigo, servico, valor)` com código, `fechamento_cirurgia (codigo, tipo, valor)` com código, `operacao_venda_produtos (codigo, produto, valor)`, `consultas (codigo, tipo_consulta, tipo_atendimento, valor_consulta)` (todas, mesmo com valor 0).
- Categoria por prefixo quando vazia: AC→Acompanhamento, PR→Protocolo, PC→Procedimento, CR→Cirurgia, VP→Produto, CONS→Consulta. Consultas `SA/SP/SC` entram como 'Consulta' (vêm da tabela consultas).
- Retorno `{indice:[{codigo, categoria, tipo, valor}], total}`. Nota: para consultas o `tipo` usa `tipo_atendimento` cru ("Plano", sem converter para "Convênio") — inconsistência.

###### listarOrcamentosFechadosSemFechamento
- Sem entrada. Lê orçamentos com `status = 'Fechado'` e os códigos das tabelas destino (`operacao_fechamentos` separando `categoria = 'Procedimento'` em PC, o resto AC; `vendas_servicos`; `fechamento_cirurgia`). Orçamento sem par na tabela da sua categoria = órfão; categoria vazia/desconhecida é ignorada.
- Retorno `{orfaos:[{linha, codigo, paciente, pacienteCodigo, categoria, tipo, tempoMeses, data, valor}], total}` (sem órfãos: `{orfaos:[], total:0}`).

##### Pontos estranhos / atenção para a cópia
- Toda regra de negócio roda no navegador; integridade depende de RLS e da ordem de chamadas (sem transação). Rollbacks são "best-effort" (`moverFechamento`). No SaaS isso deve virar transação no servidor.
- Códigos sequenciais (`_proximoCodigo`) calculados no cliente varrendo tabelas inteiras: risco de corrida (comentários citam duplicidades reais já ocorridas). No SaaS: sequência por tenant no servidor com lock.
- Mesma entidade "fechamento" espalhada em 3 tabelas com nomes de coluna diferentes (`data` × `data_fechamento`, `servico` × `tipo`; `consultora` e `criado_em` só em algumas).
- "Convênio" (tela) é gravado como "Plano" no banco só em `consultas`.
- `removerFechamento` e `moverFechamento` não atualizam `operacao_orcamentos` (deixam orçamento "Fechado" órfão ou com código antigo).
- `atualizarAgenda` não verifica linhas afetadas; `listarAgendamentos`/`listarPacientes`/`listarServicosIndex` trazem a base inteira sem filtro.
- Fallback de operadora com nome de pessoa real e usuário "Administradora" com acesso total (porta dos fundos por design) e categoria oculta fixa "Sócios e distribuição de lucros": específicos da cliente.
- Comentários do código citam nomes de pacientes reais (não reproduzidos aqui).
- Código morto: `_criarFechamento` (criação direta desativada).

### 4.2 Parte 2 (linhas 1845–3400)


Fonte: deploy de produção `mychelle-operacao` (arquivos servidos em produção, SHA-1 conferido contra o deploy READY). `shared/operacao.js` = 3925 linhas.

#### 0. Helpers usados por estas ações

| Helper | Linha | O que faz |
|---|---|---|
| `CATEGORIAS_FECHAMENTO` | 53 | Mapa categoria → `{prefixo, destino, temTempo}`: Acompanhamento → `AC`, `operacao_fechamentos`, temTempo=true; Protocolo → `PR`, `vendas_servicos`, true; Procedimento → `PC`, `operacao_fechamentos`, false; Cirurgia → `CR`, `fechamento_cirurgia`, false. |
| `_proximoCodigo(prefixo, fontes)` | 569 | Varre (paginado, via `_rowsAll`) cada `{tabela, coluna}` com `like prefixo%`, pega o maior número e devolve `prefixo + (n+1)` com 4 dígitos (`padStart(4,'0')`), ex. `RC0481`. Sem lock: confia no unique `(cliente_id, codigo)` contra corrida. Prefixos: `P`, `CONS`, `AC`, `PR`, `PC`, `CR`, `RC`, `VP`. |
| `_rowsAll(factory)` | ~594 | Paginação de 1000 em 1000 com `.range()` (PostgREST limita ~1000 linhas). |
| `_resolverIdPaciente(id, nome)` | 519 | Se veio `idPaciente` usa; senão compara nome normalizado (minúsculas + sem acento, NFD) contra todos `cadastro_pacientes(codigo,nome)` com código. Erros exatos: `nome da paciente obrigatório`; `paciente "<nome>" não está cadastrada com P####. Selecione no autocomplete ou cadastre antes de lançar.`; `paciente "<nome>" tem N cadastros distintos. Escolha a certa no autocomplete (o dropdown mostra o P####).` |
| `_atendimentoParaBanco/Tela` | ~541 | Decisão J: UI "Convênio" ↔ banco "Plano" (só em `consultas`). |
| `_auditar(tabela, dados)` | 554 | Insert fire-and-forget em `operacao_auditoria {operador, tabela, dados(jsonb)}`; nunca quebra o fluxo (só `console.warn('[auditoria]', ...)`). `operador` = nome da operadora logada ou `'desconhecido'`. |
| `_registroFechamento(categoria, c)` | 1098 | Monta linha de fechamento: base `{codigo, paciente, paciente_codigo, valor, status (default 'Fechado'), operador, observacao?}`. Cirurgia: `tipo, data_fechamento, consultora` (data_cirurgia fica vazia). Protocolo: `servico (=tipo), data, tempo_meses, consultora`. Acompanhamento/Procedimento: `categoria, tipo, tempo_meses?, data_fechamento` — **sem** `consultora` (coluna não existe em `operacao_fechamentos`). |
| `_cascadeRemoverRcsDoServico(codigo)` | 1022 | Apaga todos `operacao_entradas` com `codigo_servico = codigo`; erro `falha ao apagar RCs vinculados: …`. |
| `_bloquearSeTemRcs(codigo, forcar)` | 1033 | Se há RCs vinculados e `forcar !== true`, lança: `Esse serviço tem N pagamento(s) vinculado(s) somando R$ X,XX. Apague os recebimentos primeiro em Histórico de Entradas, ou marque "remover pagamentos junto" pra apagar tudo de uma vez.` |
| `hoje()`, `_dataOuNull`, `_textoOuNull`, `_rows`, `_exec` | — | Data local ISO; normalizadores; `_rows`/`_exec` lançam o `error.message` do Supabase. |
| `getOperadorAtual()` | — | `{nome, consultora}` da operadora selecionada (sessão local). |
| `callApi(acao, dados)` | ~3405 | Executa `ACOES[acao](dados||{})`; erro `ação desconhecida: <acao>`. Se o nome casa `/^(cadastrar|atualizar|remover|salvar|despesa|recebimento|novaConsulta|orcamento|vendaProduto|fechar|mover|forcar|gerarPendentes)/` emite `BroadcastChannel('mychelle-op-mutacoes').postMessage({acao, at})`. |
| `onMutacaoExterna(cb)` | ~3425 | Escuta o canal; debounce 400 ms; devolve função para cancelar. |

Padrão geral de erro de escrita: quando `update/delete ... .select()` volta vazio → `nenhuma linha atualizada (RLS ou id não encontrado)` / `nenhuma linha removida (RLS ou id não encontrado)`.
Padrão de rollback: "best-effort" manual (sem transação), mensagem final `<erro>, nenhuma mudança foi salva`.

#### 1. Tabela-resumo (ações da linha 1845 em diante)

| Ação | Entrada | Lê | Grava | Retorno | Auditoria (tabela/acao) |
|---|---|---|---|---|---|
| moverConsultaParaFechamento | codigo, categoriaDestino, tipoNovo?, tempoMeses?, dataFechamento?, valor? | consultas, destino, operacao_orcamentos | insert destino; update operacao_entradas.codigo_servico; delete consultas | {ok, codigoNovo, categoria} | mover / moverConsultaParaFechamento |
| cancelarFechamentoComReembolso | categoria, id, valorReembolso, paciente, codigo? | — | update destino.status='Reembolsado'; insert operacao_saidas (via despesa) | {ok} | cancelamento |
| moverProdutoPara | codigo (VP), categoriaDestino, tipoNovo?, valor?, dataFechamento? | operacao_venda_produtos | insert consultas OU orcamento+fechamento; update entradas; delete VP | {ok, codigoNovo, categoria} | mover / moverProdutoPara |
| listarServicosComExcesso | — | consultas, operacao_fechamentos, vendas_servicos, fechamento_cirurgia, operacao_entradas | — | {excessos[], total, somaExcesso} | — |
| ajustarValorServico | tipo, codigo, valor | — | update valor na tabela do tipo | {ok} | <tabela> / ajustarValorServico |
| separarExcessoEmNovoServico | codigoOriginal, categoriaNova, tipoNovo, dataNova, valorNovo | operacao_entradas, cadastro_pacientes | cria serviço; insert RC novo; update RC original | {ok, novoServico, novoRc, rcDividido} | excessos |
| removerOrcamento | idServico | operacao_orcamentos, destino, operacao_entradas | delete operacao_orcamentos | {ok} | operacao_orcamentos / removerOrcamento |
| reabrirOrcamento | idServico | idem | update status='Negociação em aberto' | {ok} | operacao_orcamentos / reabrirOrcamentoOrfao |
| fichaPaciente | idPaciente? , nome? | 6 tabelas | — | {fechamentos, orcamentos, consultas, produtos, recebimentos} | — |
| vendaProduto | nome, idPaciente?, produto, data?, valor, status?, formaPagamento?, parcelas? | operacao_venda_produtos, cadastro_pacientes | insert operacao_venda_produtos | {ok, id (VP####), linha} | operacao_venda_produtos / vendaProduto |
| listarVendaProdutos | — | operacao_venda_produtos | — | {produtos[], total} | — |
| atualizarVendaProduto | linha, produto?, data?, valor?, status?, formaPagamento?, parcelas? | — | update | {ok} | atualizarVendaProduto |
| removerVendaProduto | linha, forcarRemocaoRCs? | operacao_venda_produtos, entradas | delete RCs (cascata) + VP | {ok, rcsRemovidos} | removerVendaProduto |
| cadastrarProdutoEstoque | nome, categoria, unidadeMedida?, estoqueMinimo?, observacao? | — | insert operacao_estoque_catalogo | {ok, linha} | cadastrarProdutoEstoque |
| atualizarProdutoEstoque | linha + campos | — | update catálogo | {ok} | atualizarProdutoEstoque |
| removerProdutoEstoque | linha | — | update ativo=false (soft delete) | {ok} | removerProdutoEstoque |
| listarCatalogoEstoque | categoria? | operacao_estoque_catalogo (ativo) | — | {itens[], total} | — |
| entrarEstoque / saidaEstoque | produto, quantidade, categoria?, lote?, validade?, custoUnitario?, origem?, refId?, data?, observacao? | — | insert operacao_estoque_movimentos | {ok, linha} | entrarEstoque/saidaEstoque |
| removerMovimentoEstoque | linha | — | delete movimento | {ok} | removerMovimentoEstoque |
| listarMovimentosEstoque | categoria?, produto? | movimentos | — | {itens[], total} | — |
| listarSaldoEstoque | categoria? | view operacao_estoque_saldo | — | {itens[], total} | — |
| aplicarInjetavel | produto, quantidade, categoria?, idPaciente?, nomePaciente?, origem?, data?, observacao? | view saldo, cadastro_pacientes | N inserts de Saida (FIFO) | {ok, baixados[], totalBaixado} | aplicarInjetavel |
| alertasEstoque | — | view saldo | — | {ok, totalProdutos, vermelho, amarelo, itensVermelho, itensAmarelo} | — |
| recebimento | idServico, nome, idPaciente?, data?, formaPagamento, numParcelas/parcelas, valor, chave?, tipoEntrada?, idTipoEntrada? | operacao_entradas, cadastro_pacientes | insert operacao_entradas | {ok, id (RC####), linha, statusPagamento} | recebimento |
| confirmarRecebimento | linha, confirmado | — | update status_pagamento | {ok, linha, status} | confirmarRecebimento |
| antecipacao | valor, custo?, data?, observacao? | — | insert entradas (+ saída via despesa) | {ok, codigoRC, valorLiquido} | antecipacao |
| listarRecebimentos | — | operacao_entradas | — | {recebimentos[], total} | — |
| atualizarRecebimento | linha + campos | cadastro_pacientes | update | {ok, linha} | atualizarRecebimento |
| removerRecebimento | linha | — | delete | {ok, linha} | removerRecebimento |
| despesa | descricao, data?, observacao?, categoria?, subcategoria?, mesCompetencia?, dataVencimento?, valor, formaPagamento?, parcelas?, parcela1EsteMes?, despesaFixaId?, pendenteConfirmacao? | — | insert operacao_saidas | {ok} | operacao_saidas / despesa |
| listarDespesas | — | operacao_saidas | — | {despesas[], total} | — |
| atualizarDespesa | linha + campos | — | update | {ok, linha} | atualizarDespesa |
| removerDespesa | linha | operacao_saidas | soft delete (pendente de fixa) ou delete | {ok, linha, softDelete?} | removerDespesa[_softDelete_pendenteFixa] |
| listarBeneficiarios | — | beneficiarios | — | {beneficiarios[]} | — |
| cadastrarBeneficiario | nome, semPadrao?, categoriaPadrao?, subcategoriaPadrao? | beneficiarios | insert (se não existe) | {ok, id, nome, categoriaPadrao, subcategoriaPadrao, semPadrao, existente?} | beneficiarios / cadastrar |
| removerBeneficiario | id | — | delete | {ok} | beneficiarios / remover |
| atualizarBeneficiario | id + campos | — | update | {ok} | beneficiarios / atualizar |
| listarDespesasFixas | somenteAtivas? | despesas_fixas | — | {despesasFixas[]} | — |
| cadastrarDespesaFixa | nome, valor?, observacao?, categoria?, subcategoria?, formaPagamento?, recorrencia, diaVencimento?, ativo? | — | insert despesas_fixas | {ok, id} | despesas_fixas / cadastrar |
| atualizarDespesaFixa | id + campos | — | update fixa + pendentes | {ok, pendentesAtualizadas} | despesas_fixas / atualizar |
| removerDespesaFixa | id | — | desvincula saídas + delete | {ok, saidasDesvinculadas} | despesas_fixas / remover |
| gerarPendentesDespesasFixas | — | despesas_fixas, operacao_saidas | insert em lote de pendentes | {criadas} | operacao_saidas / gerarPendentesFixas |
| laboratorio | nome, idPaciente?, dataEntrega?, dataRetirada?, local?, exame?, tipoAtendimento?, situacao? | cadastro_pacientes | insert operacao_laboratorio | {ok} | laboratorio |
| listarLaboratorios | — | operacao_laboratorio | — | {laboratorios[], total} | — |
| atualizarLaboratorio | linha + campos | — | update | {ok, linha} | atualizarLaboratorio |
| removerLaboratorio | linha | — | delete | {ok, linha} | removerLaboratorio |
| getConfig | — | operacao_configuracoes | — | objeto chave→valor (default `dia_corte_cartao: '8'`) | — |
| setConfig | chave, valor | — | upsert operacao_configuracoes (onConflict cliente_id,chave) | {ok, chave, valor} | setConfig |

#### 2. Detalhe por ação

##### moverConsultaParaFechamento (l.1845)
- Valida: `codigo obrigatório`; categoria em `CATEGORIAS_FECHAMENTO` senão `categoria destino inválida: <cat>`; consulta existente senão `consulta não encontrada: <codigo>`.
- Gera código novo com prefixo da categoria (AC/PR/PC/CR) varrendo `destino.codigo` e `operacao_orcamentos.codigo_servico`.
- Registro: tipo = `tipoNovo` || `consultas.tipo_atendimento` || `tipo_consulta`; data = `dataFechamento` || `data_consulta` || hoje; valor = `valor` || `valor_consulta`; status `Fechado`.
- Passos: insert no destino → migra RCs (`operacao_entradas.codigo_servico` antigo → novo) → **apaga a consulta original**. Rollback inverso best-effort. Erros: `falha ao migrar RCs: …`, `falha ao deletar consulta original: …`.
- Não cria linha em `operacao_orcamentos` (não confirmado se intencional).

##### cancelarFechamentoComReembolso (l.1909)
- Valida: `categoria inválida`, `id obrigatório`, `valorReembolso > 0 obrigatório`, `paciente obrigatório`.
- 1) `update destino set status='Reembolsado'` (sai do faturamento). 2) chama `ACOES.despesa` com descrição `Reembolso, <paciente> (<codigo>)`, categoria `Reembolso a paciente`, parcelas 1, observação `Reembolso gerado automaticamente ao cancelar <codigo|fechamento>`. Se a saída falhar, volta status para `Fechado` e lança `falha ao lançar reembolso: …, status revertido`.
- RCs originais preservados.

##### moverProdutoPara (l.1953)
- Converte VP#### em Consulta (gera `CONS####`, insert em `consultas` com `tipo_consulta:'Consulta'`, `tipo_atendimento: tipo`, `status:'Realizado'`, datas = data da venda) ou em fechamento (chama `ACOES.orcamento` com status `Negociação em aberto` e depois `ACOES.atualizarStatusOrcamento` → `Fechado`, que cria o fechamento com o mesmo código).
- Migra RCs para o código novo e apaga o VP. Erros: `produto não encontrado: …`, `falha ao criar orçamento`, `falha ao fechar orçamento`, `falha ao deletar produto: …`.

##### listarServicosComExcesso (l.2031)
- Soma `operacao_entradas.valor` por `codigo_servico`; compara com valor do serviço (consultas com `valor_consulta>0`, `operacao_fechamentos`, `vendas_servicos`, `fechamento_cirurgia`). Excesso se `pago > valor + 0,01`. Ordena por excesso desc. Usado no banner "excesso de pagamento" do Painel Central.

##### ajustarValorServico (l.2065)
- `tipo` → tabela/coluna: Consulta→`consultas.valor_consulta`; Protocolo→`vendas_servicos.valor`; Cirurgia→`fechamento_cirurgia.valor`; Acompanhamento/Procedimento→`operacao_fechamentos.valor`. Erros: `codigo obrigatório`, `valor obrigatório` (precisa > 0), `tipo inválido: …`.

##### separarExcessoEmNovoServico (l.2097)
- Valida: `codigoOriginal obrigatório`, `categoriaNova obrigatória`, `tipoNovo obrigatório`, `valorNovo > 0 obrigatório`; `nenhum RC vinculado a <cod>`; escolhe o primeiro RC (ordem valor desc) com valor ≥ valorNovo, senão `nenhum RC de valor >= X pra dividir. Divida manualmente pela ficha da paciente.`
- Cria serviço novo: Consulta (CONS, status Realizado) / Produto (via `vendaProduto`, status Vendido) / fechamento (orcamento + atualizarStatusOrcamento → Fechado).
- Cria RC novo (`RC####`) com valorNovo copiando data/forma/parcelas/tipo_entrada do RC dividido; depois reduz o RC original em valorNovo. Rollback apaga RC novo e serviço novo (e orçamento).

##### removerOrcamento (l.2209) / reabrirOrcamento (l.2229)
- Bloqueiam se já existe fechamento com o mesmo código (`não dá pra excluir: <cod> já virou fechamento. Cancele o fechamento primeiro se foi engano.` / `não dá pra reabrir: já existe fechamento <cod>`) ou RC vinculado (`não dá pra excluir: <cod> tem recebimento vinculado. Apague os pagamentos primeiro em Histórico de Entradas.` / `não dá pra reabrir: <cod> tem recebimento vinculado`). `orçamento não encontrado: …`.
- Remover = delete físico; reabrir = status `Negociação em aberto`.

##### fichaPaciente (l.2253) — base da "Ficha completa"
- Entrada: `idPaciente` e/ou `nome` (erro `idPaciente ou nome obrigatório`). Filtro: se tem id e nome → `paciente_codigo = id OR paciente_codigo is null`, depois filtra por nome no cliente (todos os tokens do nome, ignorando acento e conectivos da/de/do/das/dos/e); só id → `eq paciente_codigo`.
- Lê, **sem filtro de status**: `operacao_fechamentos`, `vendas_servicos` (categoria "Protocolo", tipo=servico, data=data), `fechamento_cirurgia` (categoria "Cirurgia"), `operacao_orcamentos` (inclui `observacao`), `consultas` (todas; UI decide pelo status), `operacao_venda_produtos`, `operacao_entradas` (inclui RCs sem `codigo_servico`).
- Retorno: `{fechamentos[{linha,codigo,tabela,categoria,tipo,paciente,pacienteCodigo,data,valor,status}], orcamentos[...+observacao], consultas[{...tipoConsulta,tipoAtendimento,data,dataAgendamento,valor,status}], produtos[...], recebimentos[{...codigoServico,data,valor,formaPagamento,parcelas,tipoEntrada}]}`.

##### vendaProduto (l.2368) e CRUD
- Erros `nome do paciente obrigatório`, `produto obrigatório`; código `VP####`; paciente resolvido (obrigatório ter P####); status default `Vendido`; parcelas default 1; `operador` = operadora logada.
- `listarVendaProdutos`: ordena `data_venda desc`; retorno mapeia `idProduto, idPaciente, nome, produto, data, valor, status, formaPagamento, parcelas, linha`.
- `atualizarVendaProduto`: `linha (id) obrigatório`, `nada pra atualizar`.
- `removerVendaProduto`: bloqueio por RCs (`_bloquearSeTemRcs`), com `forcarRemocaoRCs:true` apaga os RCs em cascata.

##### Estoque (l.2458–2727) — livro-razão
- Catálogo: categoria obrigatoriamente `produto` | `insumo` | `injetavel` (erro `categoria deve ser produto, insumo ou injetavel`); unidade default `un`; duplicata → `já existe um produto "<nome>" ativo nessa categoria`. Remoção = `ativo=false`.
- Movimentos: `tipo` `Entrada`|`Saida`; erros `produto obrigatório`, `quantidade deve ser maior que zero`; origem default `compra` (Entrada) / `ajuste` (Saida).
- Saldo: view `operacao_estoque_saldo` (soma por produto+lote).
- **aplicarInjetavel (FIFO)**: filtra lotes do produto (nome sem caixa) com qtd>0; ordena por validade asc, sem validade por último; erro `nenhum lote disponível de <produto>`; `estoque insuficiente de <produto> (disponível X, pedido Y)`; distribui a quantidade e insere uma `Saida` por lote consumido (categoria default `injetavel`, origem `aplicacao` se há paciente, senão `baixa`; observação `Aplicação em <paciente>[ - obs] (P####)`); erro por lote `falha ao baixar lote <lote|[sem lote]>: …` (sem rollback dos lotes já baixados).
- **alertasEstoque**: vermelho = `qtd<=0` (motivo `zerado`) ou validade ≤ hoje (`vencido`); amarelo = validade em até 60 dias (`vencendo`) ou `0 < qtd < estoque_minimo` (`abaixo_minimo`).

##### recebimento (l.2729) — RC####
- Decisão B1: `idServico obrigatório, selecione qual serviço está sendo pago`. Paciente resolvido (P#### obrigatório).
- **Status automático**: se forma contém "crédito" (e não "débito") → `confirmado`; senão, data futura → `aguardando`, data ≤ hoje → `confirmado`.
- Grava `codigo, paciente_codigo, paciente, codigo_servico, tipo_entrada_id, data, forma_pagamento, parcelas (numParcelas||parcelas||1), valor, chave, tipo_entrada, status_pagamento, operador`. Erro `recebimento não inserido (RLS bloqueou)`.
- `confirmarRecebimento`: `confirmado:false` → `nao_entrou`, senão `confirmado`. Erro `campo "linha" obrigatório`.
- `listarRecebimentos`: ordem `data desc, criado_em desc`; mapeia `tipo_entrada` → **`notaFiscal`** no front; `statusPagamento` default `confirmado`.
- `atualizarRecebimento`: se muda `nome` sem `idPaciente`, tenta achar P#### por nome normalizado (silencioso); `notaFiscal` → `tipo_entrada`; `idServico` → `codigo_servico`. Erro `nenhum campo pra atualizar`.

##### antecipacao (l.2789)
- `valor antecipado deve ser maior que zero`. Insere RC com `paciente='Antecipação Sicredi'`, `forma_pagamento='Antecipação Sicredi'`, `tipo_entrada='antecipacao'`, sem `codigo_servico` (marcador usado pelo Resumo Financeiro para abater "A receber").
- Se `custo>0`: `ACOES.despesa` com descrição `Sicredi (taxa antecipação)`, categoria `Despesas financeiras e bancárias`, subcategoria `Taxas de antecipação`, forma `Débito automático`, `mesCompetencia` = mês da data. Falha → apaga a entrada: `falha ao lançar custo da antecipação: … (entrada revertida)`. Retorna `valorLiquido = valor - custo`.

##### Saídas / despesas (l.2913–3026)
- `despesa`: `descrição obrigatória`; `mes_competencia` = `YYYY-MM-01`; `parcela1_este_mes` (cartão: true → parcela 1 na fatura deste mês; false (default) → mês seguinte); `despesa_fixa_id`, `pendente_confirmacao`.
- `listarDespesas`: esconde observação iniciando com `[descartada pela operadora]`; `mesCompetencia` = `YYYY-MM`.
- `removerDespesa`: se é pendente de despesa fixa → soft delete (`valor=0`, `pendente_confirmacao=false`, observação prefixada `[descartada pela operadora] · …`) para não ser regerada; senão delete físico.

##### Beneficiários (l.3028–3111)
- `cadastrarBeneficiario`: dedup por `ilike nome` (devolve o existente com `existente:true`); `sem_padrao=true` descarta categoria/subcategoria padrão. Vínculo com saídas é por texto (sem FK).

##### Despesas fixas (l.3113–3312)
- Recorrência ∈ `semanal|mensal|semestral|anual` (erro `recorrência inválida`).
- `atualizarDespesaFixa`: grava `atualizado_em`; se mudou `valor`, propaga para saídas **pendentes** (`pendente_confirmacao=true`) dessa fixa (confirmadas mantêm histórico). Erro `valor atualizado na despesa fixa mas falhou nas pendentes: …`.
- `removerDespesaFixa`: antes zera `despesa_fixa_id` das saídas ligadas (erro `falha ao desvincular saídas antes de remover a despesa fixa: …`).
- `gerarPendentesDespesasFixas`: janela = últimos 60 dias até hoje; para cada fixa ativa calcula vencimentos (`_vencimentosDespesaFixa`): semanal = dia da semana `dia_vencimento % 7`; mensal = dia do mês (limitado ao último dia); semestral = ancorado na data de criação, a cada 6 meses; anual = mês da criação + `dia_vencimento`. Pula se já existe saída com mesma `despesa_fixa_id` + data. Insere com `data = data_vencimento`, `mes_competencia`, `parcelas 1`, `pendente_confirmacao true`, `operador null`.

##### Laboratório (l.3314–3377)
- `laboratorio`: P#### obrigatório (via `_resolverIdPaciente`); `situacao` default `Enviado`; `data_entrega` default hoje.
- `listarLaboratorios`: ordem `data_entrega desc, criado_em desc`. Atualizar/remover por `linha`.

##### getConfig / setConfig (l.3379–3400)
- Tabela chave/valor `operacao_configuracoes`; default `dia_corte_cartao = '8'`. Chave usada também: `agenda_emails` (lida por trigger de banco). `setConfig`: `chave obrigatória`; upsert `onConflict: 'cliente_id,chave'`.


---

## 5. Modelo de dados

### 5.1 Tabelas referenciadas em `operacao.js` (arquivo inteiro)

`.from(...)`: `operacao_config`, `cadastro_pacientes`, `operacao_auditoria`, `catalogos`, `catalogo_categorias_despesa`, `catalogo_subcategorias_despesa`, `consultas`, `operacao_entradas`, `operacao_agenda_procedimentos`, `operacao_orcamentos`, `operacao_saldo_servicos` (view), `operacao_fechamentos`, `vendas_servicos`, `fechamento_cirurgia`, `operacao_venda_produtos`, `operacao_estoque_catalogo`, `operacao_estoque_movimentos`, `operacao_estoque_saldo` (view), `operacao_saidas`, `beneficiarios`, `despesas_fixas`, `operacao_laboratorio`, `operacao_configuracoes`. (Um `.from('x')` aparece só em comentário de exemplo.)
`.rpc(...)`: **nenhum**.

Colunas efetivamente selecionadas pelo front (inclui colunas ausentes dos SQL do deploy):
- `cadastro_pacientes`: id, codigo, nome, celular (+ genero, rg, convenio, cadastro_finalizado do schema).
- `consultas`: id, codigo, paciente, paciente_codigo, data_agendamento, data_consulta, horario, horario_fim, status, tipo_atendimento, tipo_consulta, valor_consulta, consultora, (reserva, nota_fiscal, operador, observacoes, convidados, google_event_id).
- `operacao_entradas`: + codigo (RC), status_pagamento (`confirmado|aguardando|nao_entrou`).
- `operacao_saidas`: + codigo, observacao, categoria, mes_competencia, data_vencimento, parcela1_este_mes, despesa_fixa_id, pendente_confirmacao.
- `operacao_orcamentos`: + observacao. `vendas_servicos`/`fechamento_cirurgia`: + consultora, observacao (comentário diz que as 3 tabelas de fechamento têm `observacao`).
- `catalogo_categorias_despesa`: id, nome, ordem, nao_operacional. `catalogo_subcategorias_despesa`: id, categoria_id, nome, ordem.
- `beneficiarios`: id, nome, categoria_padrao, subcategoria_padrao, sem_padrao.
- `despesas_fixas`: id, nome, valor_padrao, observacao, categoria, subcategoria, forma_pagamento, recorrencia, dia_vencimento, ativo, criado_em, atualizado_em.
- `operacao_config`: cliente_id, dados(jsonb `{operadoras:[{nome, consultora}]}`) — permissões por operadora também ficam aqui (ver parte 1).

### 5.2 Modelo de dados (SQL servidos no deploy)

#### Padrão multi-cliente (todas as tabelas `operacao_*`)
- `cliente_id uuid not null default public.meu_cliente_id() references public.clientes(id)`; RLS `for all to authenticated using/with check (cliente_id = meu_cliente_id())`; grants só para `authenticated` (nada para `anon`); trigger `operacao_touch()` (before update, `atualizado_em = now()`); uniques por `(cliente_id, codigo)`.
- O Supabase é **compartilhado** com outras clínicas (comentário de `estoque.sql`); `operacao_estoque_movimentos` veio de outro painel.
- Funções de suporte citadas: `public.meu_cliente_id()` (definida fora destes arquivos — não confirmado como), `public.clientes`.

#### `schema.sql` (474 l.) — fundação
- ALTER em tabelas existentes (compartilhadas com o "painel-metas"): `consultas` (+codigo CONS, data_agendamento, reserva, nota_fiscal, operador, observacoes); `fechamento_cirurgia` (+paciente_codigo, tipo, operador); `cadastro_pacientes` (+genero, rg, convenio, cadastro_finalizado bool default false); `vendas_servicos` (+codigo PR, tempo_meses numeric, paciente_codigo, operador).
- Uniques parciais: `uix_consultas_cliente_codigo`, `uix_fechamento_cirurgia_cliente_codigo`, `uix_vendas_servicos_cliente_codigo` (where codigo is not null); `uix_catalogos_cliente_tipo_nome (cliente_id, tipo, nome)`.
- Revoga truncate/trigger/references de `anon` em consultas, fechamento_cirurgia, vendas_produtos, vendas_servicos, aplicacoes_mounjaro, catalogos, cadastro_pacientes.
- Tabelas novas:
  - `operacao_fechamentos`: id uuid, cliente_id, codigo text not null (AC/PC), categoria text not null check in ('Acompanhamento','Protocolo','Procedimento'), tipo, paciente not null, paciente_codigo, tempo_meses numeric, data_fechamento date, valor numeric(12,2) default 0, status default 'Fechado', operador, criado_em, atualizado_em; unique(cliente_id,codigo); índices (cliente_id,paciente), (cliente_id,data_fechamento desc).
  - `operacao_orcamentos`: codigo_servico not null, paciente_codigo, paciente not null, categoria check in (Acompanhamento, Protocolo, Procedimento, Cirurgia), tipo, tempo_meses, data, valor, status default 'Negociação em aberto', operador; unique(cliente_id,codigo_servico); índices status, data.
  - `operacao_entradas`: paciente_codigo, paciente, codigo_servico (nullable; app exige), tipo_entrada_id (legado), data, forma_pagamento, parcelas int default 1, valor numeric(12,2), chave, tipo_entrada (front chama "notaFiscal"), operador; índices (cliente_id,codigo_servico), (cliente_id,data desc).
  - `operacao_saidas`: data, descricao not null, subcategoria, valor, forma_pagamento, parcelas, operador (colunas adicionais usadas pelo front não estão neste SQL).
  - `operacao_laboratorio`: data_entrega, data_retirada, local, paciente not null, exame, tipo_atendimento, situacao not null default 'Enviado', operador.
  - `operacao_agenda_procedimentos`: paciente not null, paciente_codigo, procedimento, data_marcada, situacao, local, operador.
  - `operacao_auditoria`: operador, tabela, dados jsonb default '{}', criado_em; **append-only** (grant só select, insert).
  - `operacao_config`: cliente_id PK, dados jsonb, atualizado_em.
- View `operacao_saldo_servicos` (`security_invoker = on`): união de `operacao_fechamentos` + `vendas_servicos` (categoria 'Protocolo', tipo=servico, casts defensivos de data/valor texto) + `fechamento_cirurgia` (categoria 'Cirurgia'), left join soma de `operacao_entradas.valor` por `codigo_servico` → colunas `cliente_id, codigo, categoria, tipo, paciente, paciente_codigo, data_fechamento, valor, valor_pago, em_aberto = valor - pago`. Não filtra status (o front filtra `em_aberto > 0.01`).
- Seed de `catalogos (cliente_id, tipo, nome, valor)` com uuid fixo da cliente (não reproduzido): tipos `tipos_consulta` (Consulta Clínica 700, Check-Up Ginecológico, Cortesia, Procedimento, Acompanhamento 400, Protocolo, Retorno, Preventivo), `tipo_atendimento` (Particular, Convênio), `tipos_acompanhamento`, `tipos_protocolos` (Flacidez), `tipos_procedimentos` (Radiofrequência íntima, Histeroscopia, Colposcopia, Inserção DIU, Cauterização), `tipos_cirurgias` (Ninfoplastia), `profissionais` (nome da médica), `produtos` (Mounjaro), `laboratorios` (Citologia em meio líquido, Citologia em lâmina, Captura híbrida, Biópsia, Cultura vaginal), `locais_laboratorio` (3 locais), `formas_pagamento` (Pix, Cartão de crédito, Cartão de débito, Dinheiro, Transferência, Boleto), `subcategorias_saida` (Aluguel, Utilidades, Equipamentos, Insumos, Marketing, Salários, Impostos, Manutenção, Educação / Cursos, Outros).
- Seed de `operacao_config` com uma operadora (gestora) e `consultora` vazia.

#### `migration-ids-vendas.sql` (62 l.)
- `operacao_entradas.codigo` (RC####) + unique parcial `(cliente_id, codigo)`.
- `operacao_venda_produtos`: codigo not null (VP####), paciente_codigo, paciente not null, produto not null, data_venda date, valor numeric(12,2), status default 'Vendido', forma_pagamento, parcelas int default 1, operador, criado_em, atualizado_em; unique(cliente_id,codigo); RLS por cliente. (Sem trigger touch neste arquivo.)

#### `estoque.sql` (145 l.)
- Estende `operacao_estoque_movimentos` (tabela pré-existente de outro painel; colunas base não estão aqui: tipo, produto, quantidade, origem, ref_id, data, observacao, operador, criado_em — inferidas do front) com `categoria, lote, validade date, custo_unitario numeric`; índice `(cliente_id, lower(produto), data desc)`.
- `operacao_estoque_catalogo`: nome not null, categoria not null, unidade_medida default 'un', estoque_minimo numeric default 0, ativo bool default true, observacao, operador, criado_em, atualizado_em; unique parcial `(cliente_id, lower(nome), categoria) where ativo`; RLS; trigger touch.
- View `operacao_estoque_saldo` (security_invoker): por cliente+produto+lote+validade: `qtd_atual = sum(Entrada:+q, outro:-q)`, `ultima_movimentacao = max(data)`, `custo_unitario_min/max` das entradas, join no catálogo ativo por `lower(nome)` para categoria/unidade/estoque_minimo/catalogo_id.

#### `agenda-emails-time.sql` (58 l.)
- `operacao_configuracoes (cliente_id, chave, valor, updated_at; PK (cliente_id, chave))`, RLS por cliente.
- Função `consulta_preencher_convidados()` (security definer) + trigger `tg_consulta_convidados_ins` **before insert on consultas**, filtrado pelo cliente_id da Dra.: copia `operacao_configuracoes['agenda_emails']` para `consultas.convidados`. Sem e-mails → nada vai para a agenda (liga/desliga natural).

#### `agenda-google.sql` (66 l.)
- `consultas` + `convidados text`, `google_event_id text`. `create extension pg_net`.
- Função `consulta_agenda_google()` (security definer): monta `{type, table:'consultas', record, old_record}` e faz `net.http_post` para a Edge Function `agenda-google` do projeto Supabase com header `x-webhook-secret` (placeholder no arquivo; segredo real fora do git).
- Triggers (só para o cliente_id da Dra.): `tg_consulta_agenda_google_ins` after insert quando `convidados` não vazio; `tg_consulta_agenda_google_del` after delete quando `google_event_id` não nulo. **Não há trigger de UPDATE** neste arquivo (o Apps Script suporta `mover`; quem chama `mover` não confirmado — possivelmente a Edge Function).
- Código da Edge Function `agenda-google` **não está no deploy** (não lido).

#### `apps-script-calendar/calendar.gs` (200 l.) — ponte Google Calendar
- Web app Apps Script ("Executar como: Eu", acesso "Qualquer pessoa"), publicado em conta Gmail comum. `CONFIG`: TOKEN (placeholder), CALENDAR_HOST_EMAIL (placeholder), LOCAL_PADRAO '', DURACAO_MIN 60.
- `doPost`: valida `body.token`; `op` = `criar` (default) | `mover` | `excluir`.
  - criar: exige convidados (`sem convidados`); título `Paciente | Tipo`; descrição = observações; `sendInvites:true`; sem horário → evento de dia inteiro; fim = horarioFim ou início + 60 min; retorna `{ok, eventId, titulo}`.
  - mover: `setTime`/`setAllDayDate`, título/local/descrição opcionais.
  - excluir: `deleteEvent`.
- `doGet`: status `{ok, servico:'mychelle-calendar', versao:'1.0.0', calendar}`.
- Datas aceitas ISO ou DD/MM/AAAA, criadas ao meio-dia.
- Fluxo completo: insert em `consultas` → trigger preenche `convidados` → trigger pg_net → Edge Function `agenda-google` (valida segredo) → Apps Script cria evento → (presumivelmente) Edge Function grava `google_event_id` (não confirmado). Delete de consulta → exclui evento.

#### `DEPLOY.md` (66 l.)
- Decisões: H (conta única + seleção de operadora; `operador` texto em toda escrita), I (Protocolo → `vendas_servicos`, conta nas metas), J (Convênio → "Plano"), K (começar limpo; planilhas = arquivo morto). Lista de operadoras em `operacao_config.dados.operadoras`; `consultora` alimenta comissões do painel-metas. Deploy via `./deploy.sh` no projeto Vercel (domínio de produção da clínica). Chave publishable do Supabase embutida no código "por design" (isolamento via RLS). Apps Script legado `operacao-mychelle.gs` aposentável.

#### Divergência de schema (atenção)
Os SQL do deploy **não** criam: `beneficiarios`, `despesas_fixas`, `catalogo_categorias_despesa`, `catalogo_subcategorias_despesa`, colunas extras de `operacao_saidas` (codigo, observacao, categoria, mes_competencia, data_vencimento, parcela1_este_mes, despesa_fixa_id, pendente_confirmacao), `operacao_entradas.status_pagamento`, `operacao_orcamentos.observacao`, `consultas.horario/horario_fim/consultora`, `observacao` nas tabelas de fechamento. Foram criadas por migrações fora dos arquivos publicados (não confirmado onde). Para o SaaS, o schema real deve ser extraído do banco (ou inferido do front, como acima).

### 5.3 Observações para a cópia
- Sem transações: todas as operações multi-passo usam rollback manual; no Laravel devem virar `DB::transaction`.
- Geração de códigos por varredura `max+1` com unique como trava → no SaaS usar sequência por tenant com lock.
- Regras específicas da Dra. no código: nome "Antecipação Sicredi", categoria "Reembolso a paciente", "Despesas financeiras e bancárias"/"Taxas de antecipação", `dia_corte_cartao` 8, cliente_id fixo nos triggers de agenda — devem virar configuração do tenant.
- Segurança: os arquivos SQL/Apps Script (e outros sob `supabase/`) são servidos publicamente pelo deploy; o SQL contém o uuid da cliente e o ref do projeto Supabase (não reproduzidos aqui).

---

## 6. Integrações

- **Google Calendar** (detalhe em 5, `agenda-google.sql`, `agenda-emails-time.sql` e `calendar.gs`):
  - ao inserir em `consultas`, um trigger copia os e-mails da config `agenda_emails` (editada na aba "Agenda" das Configurações) para os convidados;
  - outro trigger chama, via **pg_net**, a Edge Function `agenda-google` do Supabase, que chama o web app Apps Script `calendar.gs` ("mychelle-calendar" 1.0.0) para criar, mover ou excluir o evento e convidar por e-mail;
  - a paciente não é convidada;
  - o código da Edge Function **não está no deploy** (não confirmado onde vive), e não há trigger para atualização de consulta (ver 5);
  - no SaaS, isso precisa virar job/listener Laravel sem worker longo (por exemplo, envio síncrono ou fila `database` executada por cron), conforme as regras do projeto.
- **WhatsApp:** só como link `https://wa.me/55<dígitos>` ("Abrir conversa no WhatsApp"). Aparece em Orçamentos em Aberto e na tabela do Painel Central quando a paciente tem celular. Não há API.
- **Embed em Acompanhamento:** `form-nova-consulta.html?embed=1` roda em iframe nos domínios `acompanhamentos.mychelleamaral.com.br` e `acompanhamento-mychelle.vercel.app` (por isso o `frame-ancestors`) e avisa o pai por `postMessage`.
- **Links externos:** Respostas Pré-anamnese (`respostaspreanamnese.mychelleamaral.com.br`) e Termos (`termos.mychelleamaral.com.br`).
- **Quark:** só há um comentário no autocomplete sobre "pacientes vindas do sync do Quark". O sync não está neste código (não confirmado onde roda; provavelmente escreve em `cadastro_pacientes`).
- **Kommo:** nenhuma referência no código de produção.
- **Apps Script legado:** `operacao-mychelle.gs` (pasta `apps-script-operacao/` no repo), substituído pelo Supabase. Ainda sobram mensagens de tela que o citam (Histórico de Entradas: "... ainda não foi implementada em operacao-mychelle.gs (v3)...") e o Manual, que ainda fala em "planilha". O `DEPLOY.md` diz que ele é "aposentável".
- **Painel de metas / comissões** (outro sistema): lê `consultas`, `vendas_servicos` e `fechamento_cirurgia` (colunas `consultora` e `tipo_atendimento`; "Convênio" é gravado como "Plano" para as metas descartarem) e a tabela `catalogos` (preços por tipo de consulta).
- **Sicredi:** não é integração. O nome aparece só em textos e regras (antecipação, cartão).

## 7. Pontos de atenção para a cópia

### 7.1 CSP estrita (sem `unsafe-inline`)

Contagem por tela:

| Página | `<style>` | `style=""` | `<script>` inline | `on*=` | `style.cssText` (JS) | `innerHTML=` |
|---|---|---|---|---|---|---|
| index.html | 1 | 28 | 1 | 0 | 44 | 1 |
| form-nova-consulta.html | 1 | 28 | 3 | 2 | 6 | 1 |
| form-orcamento.html | 2 | 15 | 1 | 3 | 0 | 0 |
| form-orcamentos-abertos.html | 2 | 5 | 1 | 0 | 7 | 0 |
| form-laboratorio.html | 1 | 4 | 1 | 3 | 0 | 0 |
| form-historico-laboratorio.html | 1 | 1 | 1 | 0 | 2 | 0 |
| form-entradas.html | 1 | 16 | 1 | 3 | 13 | 0 |
| form-historico-entradas.html | 1 | 12 | 1 | 0 | 3 | 0 |
| form-saidas.html | 1 | 24 | 1 | 4 | 0 | 0 |
| form-historico-saidas.html | 1 | 11 | 1 | 0 | 4 | 0 |
| form-despesas-fixas.html | 1 | 4 | 1 | 0 | 0 | 0 |
| form-dashboard.html | 1 | 46 | 5 | 0 | 111 | 1 |
| form-resumo-financeiro.html | 1 | 2 | 1 | 0 | 9 | 0 |
| form-aplicacoes.html | 1 | 4 | 1 | 2 | 0 | 4 |
| form-estoque.html | 1 | 1 | 1 | 0 | 2 | 6 |
| form-venda-produto.html | 0 | 8 | 1 | 3 | 5 | 0 |
| form-manual.html | 1 | 1 | 1 | 0 | 0 | 0 |
| form-painel-teste.html | 1 | 2 | 1 | 0 | 0 | 0 |
| preview-despesas-fixas.html | 1 | 4 | 1 | 0 | 0 | 0 |
| preview-nova-despesa.html | 1 | 10 | 1 | 0 | 0 | 0 |
| **Total (20 páginas)** | **22** | **226** | **26** | **20** (todos `onclick`) | **206** | **13** |

Contagem nos compartilhados:
- `operacao.js` tem 9 `style.cssText` e `edit-modal.js` tem 1;
- **6 arquivos injetam `<style>` via `createElement('style')`:** `beneficiario-combobox.js`, `date-filter.js`, `edit-modal.js`, `month-filter.js`, `password-toggle.js` e `searchable-select.js`.

O que isso significa na CSP estrita:
- `style.cssText` e `el.style.x = …` feitos pelo **CSSOM** são permitidos;
- `style=""` no HTML, `<style>` (inline ou injetado) e `innerHTML` com `style=` **são bloqueados** sem `unsafe-inline` ou nonce/hash;
- `onclick=""` e `<script>` inline são bloqueados.

Plano mínimo:
- mover cada `<style>` para um `.css` por tela;
- mover cada `<script>` inline para um `.js` por tela;
- trocar os 20 `onclick` por `addEventListener`;
- converter os 226 `style=""` em classes;
- revisar os 13 `innerHTML`;
- extrair o CSS que os 6 componentes injetam para arquivos estáticos;
- ou, alternativamente, usar um nonce do Laravel nos `<style>` e `<script>`; isso não resolve `style=""` nem `onclick`.

Outros bloqueios: `prompt()`/`confirm()` nativos funcionam com CSP, mas destoam do resto da interface.

### 7.2 Dependências e arquitetura do cliente
- O CDN `supabase-js@2` sai na cópia. Cada `ACOES.<acao>` vira endpoint Laravel (por exemplo, `POST /operacao/api/{acao}`) que devolve o **mesmo JSON**, e o `Op.callApi` passa a fazer `fetch` com CSRF.
- `Op.sb` é exportado: confirmar se alguma tela usa `Op.sb` direto, sem passar por `callApi` (não confirmado em todas; o Painel Central, segundo o levantamento dele, usa só `callApi`).
- Toda a regra de negócio está **no navegador, sem transação**: geração de códigos por "maior + 1", rollbacks manuais e cascatas de RC. No SaaS ela deve ir para o servidor, em transação, com lock ou `unique` por `tenant_id`.
- Leituras sem filtro (listas trazem a base inteira, com paginação de 1000 em 1000 no cliente). Limites usados: 5000 recebimentos no hub e no histórico, 2000 no Resumo e 200 nos históricos de saídas e laboratório.
- Login atual: conta única do Supabase + senha da operadora (SHA-256 sem sal). No SaaS ele vira usuário real do tenant (Laravel auth) com RBAC (`permission:`), e as "telas controláveis" viram permissões. A porta dos fundos "Administradora" e a `SENHA_BOOTSTRAP` **não devem ser copiadas**. A senha extra do Resumo vira permissão ou reautenticação.
- `cliente_id` vem de `meu_cliente_id()`/RLS. No SaaS ele vira `tenant_id` do `TenantContext`.

### 7.3 Itens específicos da Mychelle (devem vir do cadastro do tenant)
- **Nome e marca:** "Dra. Mychelle Amaral" no logo do login, na topbar, em todos os `<title>` ("· Dra. Mychelle") e no subtítulo "Operação · Mychelle Amaral"; a cor `#9b514c` (e as derivadas) e a `theme-color`; as fontes Cormorant/Inter/Poppins.
- **Profissionais fixos no código:** "Dra. Mychelle Amaral" e "Chris Potter". Em Agendamentos, os tipos dependem da profissional (Mychelle: Procedimento/Retorno; Chris: Primeira consulta/Retorno); fora de Acompanhamento, o padrão é a Mychelle. No Painel Central, `/chris/i` vira "Chris Potter", senão "Dra. Mychelle".
- **Preços sugeridos:** Consulta clínica 750, Check-Up Ginecológico 990, 300 (Agendamentos) e "avozon" 100.
- **Catálogos de fallback** ginecológicos (3.1.1), locais "Lavoisier/Bronstein/Mychelle" e o catálogo de despesas padrão (`catalogo-despesas.js`, 22 categorias e 317 subcategorias, semeado automaticamente quando vazio).
- **Regras da clínica:** banco "Sicredi" (antecipação; cartão sem antecipação); dia de corte padrão 8; categoria "Sócios e distribuição de lucros" como não operacional e oculta; fallback de operadora "Bruna (Gestora)".
- **URLs:** pré-anamnese, termos, os domínios de acompanhamento (embed e `frame-ancestors`) e o placeholder de e-mail com o domínio da clínica.
- Textos que citam "Dra." (por exemplo, "agendamentos da Dra. na agenda do Google").
- Comentários no código com **nomes de pacientes reais** (não reproduzidos): remover na cópia.

### 7.4 Inconsistências e dívidas a decidir
- Vírgula literal "," no lugar de "—" em vários textos e células vazias (`fmtData` devolve ","). Parece uma substituição automática de travessão; decidir se a cópia usa "—".
- `form-manual.html` está desatualizado (fala em planilha e linka `form-fechar.html`, que não existe).
- `form-venda-produto.html` e `form-painel-teste.html` são páginas órfãs e sem gate; os `preview-*` são protótipos. Decidir se entram na cópia.
- `fecharAcompanhamento/Protocolo/Procedimento/Cirurgia` sempre dão erro; o fechamento acontece só por `atualizarStatusOrcamento('Fechado')`.
- Um fechamento fica espalhado em 3 tabelas com colunas diferentes; `moverFechamento`/`removerFechamento` não atualizam `operacao_orcamentos`.
- O catálogo de procedimentos usa a chave `tipos_procedimentos` em Entradas e `procedimentos` no Histórico de Entradas.
- O schema dos SQL publicados está incompleto em relação ao banco real (faltam `beneficiarios`, `despesas_fixas`, catálogos de despesa e várias colunas). O schema real precisa ser extraído do Supabase (`list_tables` ou dump de estrutura, **sem dados**).
- O Painel Central marca como "Realizado" automaticamente toda consulta agendada com data passada, ao carregar. É um efeito colateral de leitura.

## 8. Cobertura

**Método:** os arquivos de código foram lidos como texto estático no domínio de produção (`mychelle-operacao.vercel.app/<arquivo>`), com SHA-1 idêntico ao do deploy. Não fiz login nem abri tela com dados. Os arquivos de dados e o `.env` receberam só `HEAD`, para checar a exposição pública. No GitHub foram lidos a árvore, as branches e a contagem de linhas da pasta `mychelle-painel-operacao/` (versão antiga).

**Lidos por inteiro** (CSS dos `<style>` resumido, não transcrito):
- `index.html`, `shared/operacao.js` (núcleo, ações e utilitários), `form-dashboard.html`;
- `form-nova-consulta.html`, `form-orcamento.html`, `form-orcamentos-abertos.html`, `form-aplicacoes.html`, `form-venda-produto.html`, `form-estoque.html`, `form-manual.html`;
- `form-entradas.html`, `form-historico-entradas.html`, `form-saidas.html`, `form-historico-saidas.html`, `form-despesas-fixas.html`, `preview-despesas-fixas.html`, `preview-nova-despesa.html`, `form-laboratorio.html`, `form-historico-laboratorio.html`, `form-resumo-financeiro.html`, `form-painel-teste.html`;
- `shared/beneficiario-combobox.js`, `catalogo-despesas.js`, `date-filter.js`, `date-picker.js/.css`, `searchable-select.js`, `month-filter.js`, `edit-modal.js`, `password-toggle.js`;
- `vercel.json`, `supabase/schema.sql`, `estoque.sql`, `agenda-google.sql`, `agenda-emails-time.sql`, `migration-ids-vendas.sql`, `DEPLOY.md`, `apps-script-calendar/calendar.gs`.

**Lidos em parte:**
- `deploy.sh`: comentários e comandos;
- `shared/form-style.css`: variáveis;
- `shared/fonts.css`: famílias.

**Não lidos:**
- `supabase/.env`: segredo;
- `supabase/import-*.sql`, `*.py`, `rollback-*.json`, `snapshot-*/**.jsonl`: dados de pacientes ou financeiros;
- `shared/fonts/*.woff2`: binário;
- `package.json`: dá 404 em produção;
- no repo GitHub, o **conteúdo** dos arquivos antigos (`form-agenda.html`, `form-fechar.html`, `data/catalogo.js` etc.): versão obsoleta, só a contagem de linhas foi comparada;
- outras pastas do repo (`painel-acompanhamento`, `painel-comercial`, `apps-script-operacao` etc.): fora do escopo.

**Lacunas:**
- o código da Edge Function `agenda-google`;
- o schema real do banco (colunas não cobertas pelos SQL);
- o sync do Quark;
- não há screenshots (o visual foi descrito a partir do código).

---

## 9. Fila da cópia exata no SaaS (aceita em 02/12/2026; ADR 0012)

Estratégia (ADR 0012): as telas de produção entram no SaaS com o mesmo HTML, CSS, textos e fluxos; muda só a camada de dados (`Op.callApi('<acao>')` passa a chamar o Laravel, que grava no MySQL por cliente). Login, operadoras e permissões passam a ser os do SaaS. Marca e cor vêm do cadastro do cliente.

| Card | Telas | Ações principais |
|---|---|---|
| MC01 (feito) | Base: hub "Gestão Operacional", login/sair/"Logada", Configurações (engrenagem), camada `Op` → Laravel, CSP, marca do cliente | configurações, catálogos, auditoria |
| MC02 (feito) | Agendamentos (`form-nova-consulta`), agenda semanal, cadastro de paciente na hora | pacientes, consultas |
| MC03 (feito) | Orçamentos e Orçamentos em Aberto | orçamentos → fechamentos (AC/PR/PC/CR) |
| MC04 (feito) | Entradas e Histórico de Entradas | recebimentos (RC), saldo por serviço |
| MC05 (feito) | Saídas, Histórico de Saídas e Despesas Fixas | saídas, beneficiários, despesas fixas, fatura do cartão |
| MC06 (feito) | Exames e Histórico Laboratório | laboratório |
| MC07 (feito) | Baixa de estoque e Estoque (lotes) | estoque, lotes, aplicações |
| MC08 (feito: MC08a e MC08b) | Painel Central (6 abas, modais) e Ficha completa da paciente | painel, ficha |
| MC09 (feito) | Resumo Financeiro | resumo |
| MC10 (feito) | Manual Operacional | — |
| MC11 (feito) | Agenda no Google Calendar | integração |
| MC12 (feito) | Tirar do SaaS a agenda e a ficha antigas (substituídas pela cópia) | — |
