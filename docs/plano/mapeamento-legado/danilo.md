# Mapeamento Vercel — grupo **danilo** (Dr. Danilo Ferraz / Espaço Ferraz)

Somente leitura. Team `team_ZN3AXBTYQYh8bxRNqcl744Hd`. Nada foi alterado na Vercel e o Supabase não foi acessado.

**Método.** Ferramentas MCP: get_project, list_deployment_files, get_deployment_file_contents. O deploy de produção READY mais recente veio de `latestDeployment` do get_project (target=production, READY). O MCP corta cada arquivo em ~2–3 KB. Por isso as telas HTML/JS foram **baixadas inteiras com `curl` (GET, sem cookies) dos domínios de produção** e lidas com grep (títulos, abas, labels, botões, placeholders, tabelas Supabase, ações, URLs de backend). Arquivos de dados (catalogo.js, .json) não foram baixados. Rotas `/api/*` não foram chamadas: o código delas foi lido pelo MCP (arquivos pequenos, inteiros). Temporários apagados.

Legenda por tela: **[inteira]** = arquivo inteiro baixado e varrido; **[parcial]** = só o trecho inicial via MCP (Next com login, ou só *.vercel.app protegido por SSO).

Nenhum projeto tem repositório Git ligado. Todos os deploys foram feitos por CLI, alguns com `atualizar.sh`, que copia um HTML-fonte local e roda `vercel deploy --prod`.

**Resumo:**
- **22 projetos** na lista: **19 lidos**, **3 sem nenhum deploy** (project-otxc8, project-deyb1, project-x9s0n).
- **4 não são do Danilo:** painel-metas (Dra. Mychelle Amaral), viagem-deploy (diário de viagem pessoal), landing (Fix Fibra, provedor de internet) e landing-page (Dra. Larissa Bianca).

---

## 1. danilo-painel-operacao — Gestão Operacional (núcleo transacional)
- **Cliente:** Danilo. **Domínios:** operacao.espacoferraz.com.br, danilo-painel-operacao.vercel.app. **Último deploy:** 15/07/2026.
- **Tipo:** HTML estático multipágina, `shared/operacao.js` (~107 KB, lido inteiro), `shared/custom-select.js`, `shared/form-style.css` e supabase-js via CDN.
- **Backend:** Supabase **srby (compartilhado)**. O cabeçalho do `operacao.js` diz:
  - migrado em 07/07/2026 de "Apps Script / 3 planilhas" para o mesmo projeto da Dra. Mychelle, com RLS por `cliente_id`;
  - acesso direto do navegador com publishable/anon key e uma **conta única do Danilo** no Supabase Auth;
  - nunca usa service_role; ao inserir, o `cliente_id` vem do default `meu_cliente_id()`;
  - `Op.callApi(acao, dados)` preserva a interface das ações do antigo Apps Script.
- **Tabelas usadas:** `cadastro_pacientes`, `catalogos`, `consultas`, `fechamento_cirurgia`, `operacao_agenda_cirurgica`, `vendas_produtos`, `vendas_servicos`, `operacao_sessoes`, `operacao_entradas`, `operacao_saidas`, `operacao_saldo_servicos` (view), `operacao_estoque_movimentos`, `operacao_estoque_saldo`, `operacao_mounjaro_produtos/_lotes/_movimentos`, `operacao_temperaturas`, `operacao_auditoria`, `operacao_config` (JSON com operadoras).
- **Perfis e login:**
  - As operadoras (nome, consultora vinculada, flag admin, URL do painel de gestão) ficam em `operacao_config.dados.operadoras`, com o **SHA-256 da senha**.
  - O `index.html` compara o hash no navegador e grava a sessão do operador em localStorage, com TTL.
  - O isolamento real é a sessão Supabase da conta única. Sem ela, os forms mostram "Acesso restrito".
  - Há auditoria (`_auditar` → `operacao_auditoria`) e códigos sequenciais (`_proximoCodigo`, ex. PT0007).
- **Recursos comuns:** autocomplete de paciente com fuzzy (Levenshtein), checagem de duplicata, "Cadastrar e usar" inline, widget de pagamento dividido em 2 formas com parcelas, e cache de catálogos e pacientes em localStorage. `data/catalogo.js` é um fallback offline e hoje está vazio.
- **Área:** Operação/agenda + Estoque + Financeiro + Comercial (é o sistema que alimenta o painel de metas).
- **Telas:**
  - `index.html` — "Gestão Operacional" **[inteira]**:
    - login por senha de operadora e menu dos forms;
    - **Configurações** (engrenagem) com CRUD de catálogos: Médicos, Hospitais, Procedimentos, Produtos, Serviços, Tipos de consulta e Tipos de atendimento (`catalogoAdicionarItem/RemoverItem`);
    - link "Ajuda" para o guia.
  - `painel-consultora.html` — Painel da Consultora **[inteira]**:
    - login próprio por senha;
    - atalhos agrupados em "Atendimento & Cirurgia" (Agendamento, Fechamento Cirurgia, Agenda Cirúrgica, Registro de Sessões) e "Vendas" (Venda de Produto, Venda de Protocolo);
    - "Ver painel completo →" leva ao painel de metas.
  - `form-nova-consulta.html` — Nova consulta **[inteira]**:
    - campos: paciente, data do agendamento, data da consulta, médico, tipo de consulta (catálogo), reserva, valor pago da reserva, forma de pagamento, emitir nota fiscal?;
    - ações `novaConsulta`, `listarCatalogo`, `cadastrarPaciente`.
  - `form-agendar-cirurgia.html` — Agenda Cirúrgica **[inteira]**:
    - campos: paciente, data, horário, tipo de atendimento, procedimento, telefone, médico, descrição técnica, observações;
    - cadastro inline de paciente e de procedimento;
    - ações `agendarCirurgia`, `buscarTelefonePaciente`, `listarEmailsAgenda` (destinatários de aviso por e-mail).
  - `form-fechar-cirurgia.html` — Fechamento Cirurgia **[inteira]**:
    - campos: paciente, consultora (sugerida por `buscarConsultoraDoPaciente`; fixa quando a operadora é consultora), valor da cirurgia, valor da reserva, forma de pagamento da reserva (1 ou 2 formas, com valor e parcelas), data do fechamento, data prevista, status;
    - botão **"Emitir Contrato"** (liga ao fluxo de contratos);
    - ação `fecharCirurgia`, que também lança a entrada da reserva.
  - `form-venda-servico.html` — Venda de Protocolos **[inteira]**: paciente, data, protocolo, valor, forma de pagamento (até 2 formas e parcelas), emitir NF?; ação `vendaServico`.
  - `form-venda-produto.html` — Venda de Produto **[inteira]**: paciente, data, produto, numeração/tamanho, valor (preenchido pelo catálogo), pagamento em até 2 formas; ação `vendaProduto`.
  - `form-registro-sessoes.html` — Registro de Sessões **[inteira]**: paciente, data, tipo de sessão (ex. laser, drenagem), nº da sessão, de quantas, código do protocolo vinculado, observações; ação `novaSessao`.
  - `form-cadastrar-paciente.html` — Cadastrar paciente **[inteira]**: nome completo (telefone no cadastro inline); ação `cadastrarPaciente`.
  - `form-entradas.html` — Registrar entrada **[inteira]**: paciente, data, cirurgia associada (`cirurgiasEmAbertoPaciente`), valor pago, forma, parcelas; ação `recebimento`.
  - `form-saidas.html` — Registrar saída **[inteira]**: data, subcategoria (busca), descrição, valor, forma, parcelas; ação `despesa`.
  - `form-listar-entradas.html` / `form-listar-saidas.html` **[inteira]**:
    - filtros De/Até, tipo/paciente ou descrição;
    - totais ativos no filtro;
    - editar e cancelar linha (`atualizarEntrada/cancelarEntrada`, `atualizarSaida/cancelarSaida`); a linha cancelada fica riscada e não soma.
  - `form-controle-pagamentos.html` — **Painel Central** **[inteira]**:
    - abas Cirurgias e Consultas;
    - KPIs Total faturado, Já recebido e Saldo em aberto;
    - filtros De/Até, status, paciente/ID;
    - editar cirurgia (valor, datas, horário, hospital, procedimento) e editar consulta (data, consultora, tipo de atendimento);
    - cancelar cirurgia ou consulta com confirmação; `buscarAgendamentoLigado`.
  - `form-resumo-financeiro.html` — Resumo Financeiro **[inteira]**: filtro mês fechado ou De/Até; Total de Entradas, Total de Saídas e Lucro do período; listas de entradas e saídas.
  - `form-estoque.html` — Estoque **[inteira]**:
    - abas Estoque atual, Compras e Histórico;
    - registrar ou editar compra (tipo, produto, data, numerações/tamanhos com quantidade, observação), excluir compra;
    - saldo pela view `operacao_estoque_saldo`.
  - `form-estoque-mounjaro.html` — Estoque Injetáveis **[inteira]**:
    - abas Produtos, Lotes e Movimentações;
    - produto: nome, unidade, estoque mínimo (mg), status;
    - entrada de lote: mg por frasco, nº de frascos, lote, validade, valor por frasco, fornecedor, NF;
    - movimentação: dose ou ajuste (aceita negativo), paciente;
    - situação do lote, edição e exclusão de lote.
  - `form-aplicacao-mounjaro.html` — Aplicação de Injetável **[inteira]**:
    - registrar aplicação: paciente, produto, mg, lote (automático se vazio, por FIFO/validade), data, observações;
    - **controle de temperatura da geladeira**: °C, local, hora, lista de leituras.
  - `form-guia.html` — Guia da Operação **[inteira]**: manual passo a passo de todos os painéis (operação, Painel Central, configurações, Painel Comercial de Gestão e da Consultora, metas, "POPs e Rotinas"), com boas práticas e o que fazer se algo der errado.
  - `sql-estoque-mounjaro.sql` **[parcial]**: migração das fases 4 e 5 (estoque geral, Mounjaro, `status` em entradas/saídas, triggers `atualizado_em`, RLS por cliente).
- **Cópia de:** mesma família do painel de operação Mychelle/Kelso. Diferenças: agenda cirúrgica, sessões, temperatura da geladeira e estoque por numeração são próprios do Danilo.
- **Riscos:**
  - hashes SHA-256 sem salt das senhas das operadoras são lidos pelo navegador (`operacao_config`);
  - o perfil (admin/consultora) é decidido no cliente;
  - a segurança depende 100% do RLS num banco compartilhado entre clientes;
  - a anon key no front é esperada.

## 2. painel-metas-danilo — Painel de Metas e Comissões
- **Cliente:** Danilo (README). **Domínios:** metas.espacoferraz.com.br, painel-metas-danilo.vercel.app. **Último deploy:** 16/07/2026.
- **Tipo:** Next.js 16 + React 19 + Tailwind 3, com rotas de API e middleware (`proxy.ts`). Todas as telas exigem login, por isso o código veio só pelo MCP **[parcial]** (README, schema, lib e páginas lidos no trecho inicial).
- **Backend:** Supabase **srby**, logado como usuário da clínica (publishable key + Auth), RLS `cliente_id = meu_cliente_id()`, sem service key.
  - Lê `consultas`, `fechamento_cirurgia`, `vendas_servicos` e `catalogos`.
  - Configuração em `painel_metas_config`.
  - Produtos e Mounjaro ficam fora.
- **Área:** Metas/BI + Comercial (comissões).
- **Cópia de:** clone do painel do Dr. Kelso (família Pinhabel/Mychelle), com 3 categorias (Consulta, Cirurgia, Protocolo). O `schema.sql` ainda tem o cabeçalho "Dr. Kelso".
- **Telas:**
  - `/login` — login da gestão.
  - `/` — dashboard:
    - progresso do time em 3 níveis (mínima/ideal/superada);
    - donut, barra de marcos e cards de nível;
    - comissão por categoria e por vendedora;
    - ranking, simulador e seletor de mês.
  - `/previsibilidade` — previsão mês a mês de faturamento e quantidade de cirurgias e consultas; gráficos de colunas e por vendedora; tabela.
  - `/configuracoes`:
    - metas por categoria e nível, por mês;
    - metas extras em R$ por vendedora;
    - cadastro de vendedoras com token de link e senha opcional;
    - preços de consulta;
    - PDI da equipe.
  - `/lancamentos` — abas Consultas, Cirurgias e Protocolos com campos definidos em `lancamentos-schema.ts` (allowlist), lista de recentes, cancelar (soft-delete por `status`) e excluir.
  - `/v/[token]` — painel individual da vendedora (link secreto e senha opcional): comissões, progresso, PDI.
  - APIs: `lancamentos`, `login`, `v-login`, `metas`, `pdi`, `precos`, `recarregar`.
- **Regra de comissão:**
  - o **nível do time** é definido pelo faturamento da categoria; cirurgia também exige ticket médio;
  - o nível define o %; abaixo da mínima, 0%;
  - cada vendedora recebe o próprio faturamento × % do nível do time;
  - metas extras em R$ são independentes;
  - o valor da consulta vem da tabela de preços (por tipo de consulta, atendimento e médico) ou de um valor customizado.
- **Riscos:**
  - `credenciais.md` incluído no deploy (não aberto);
  - a senha da vendedora é comparada em texto puro e gravada como valor do cookie;
  - o token é gerado com `Math.random`;
  - o `cliente_id` está no README.

## 3. precificacao-danilo — Precificação (inclui cirúrgica)
- **Cliente:** Danilo. **Domínios:** precificacao.espacoferraz.com.br. **Último deploy:** 17/07/2026.
- **Tipo:** HTML + `app.js` (~92 KB), `calc.js` (motor puro, com testes) e `store.js`. **[inteira]** para index, app.js e calc.js.
- **Backend:** login por senha via Supabase Auth (`signInWithPassword`). Estado em localStorage e na tabela `precificacao_estado` do Supabase **srby** (RLS por cliente).
- **Área:** Precificação.
- **Abas:** Início, Custos Fixos, Custos Variáveis, Profissionais, Produtos, Serviços, Protocolos, **Precificação Cirúrgica**, Configurações.
- **Cálculos (`calc.js`):**
  - custo/minuto da estrutura: custos fixos ÷ (salas × dias × horas × ocupação);
  - custo/minuto do profissional: (salário + encargos + benefícios) ÷ horas;
  - comissões fixas ou % sobre venda;
  - percentuais variáveis: maquininhas (débito, crédito à vista, faixas de parcelamento), impostos e outros;
  - custo direto de protocolo;
  - `precificar` → preço com margem ou markup e lucro desejado.
- **Precificação cirúrgica:**
  - combos de cirurgias (tempo total, procedimento "compartilhado na cirurgia" vs "exclusivo");
  - custo do local/hospital por faixa de tempo;
  - anestesista (por hora ou por faixa);
  - honorário médico;
  - custo de produtos por faixa;
  - retornos (nº de retornos);
  - valor de entrada.
- **Produtos:** custo de aquisição, estoque atual e mínimo, "considerar na precificação?".
- **Relação:** sucessor da `calculadora-cirurgias`.
- **Riscos:** baixos (a publishable key é pública por design).

## 4. vercel-deploy-orcamentos — Investimento cirúrgico (propostas + painel comercial)
- **Cliente:** Danilo. **Domínios:** investimentocirurgico.espacoferraz.com.br. **Último deploy:** 21/07/2026.
- **Backend:** **Google Apps Script + planilha**.
  - `api/index.js` (Edge) embute o Web App num iframe sob o domínio da clínica.
  - Com `?t=<token>`, mostra "Sua Proposta — Dr. Danilo Ferraz" ao paciente; sem token, mostra o Admin do Apps Script.
  - Telemetria por proposta (qtdAcessos, dataPrimeiroAcesso).
- **Área:** Comercial/CRM (orçamento cirúrgico, funil) + BI.
- **Telas:**
  - `/?t=...` — proposta personalizada do paciente ("Planejamento cirúrgico") **[parcial]**: renderizada pelo Apps Script, não visível no deploy.
  - Admin do Apps Script (`/` sem token) — gera as propostas **[parcial]**, idem.
  - `painel.html` — Orçamentos / Painel Comercial **[inteira]**:
    - gate de senha (SHA-256 no cliente);
    - KPIs: total de propostas, enviadas, visualizadas, taxa de abertura, fechadas (propostas aceitas), perdidas (não convertidas), valor total, valor à vista;
    - tabela com paciente, procedimento, valor/condição, status, acessos, último acesso, contatos e ações;
    - busca por paciente, procedimento ou ID; atualizar;
    - mudar status com confirmação (`/api/setstatus`); excluir.
  - APIs (código lido inteiro): `api/orcamentos` (GET `?bi=1`, cache 5 min), `api/setstatus` (POST), `api/excluir`.
- **Riscos (altos):**
  - a chave do Apps Script está **hardcoded** nas funções;
  - `/api/orcamentos`, `/api/setstatus` e `/api/excluir` **não têm autenticação**: a senha do painel é só front-end. Qualquer pessoa pode ler o BI (nomes de pacientes e valores) e alterar ou excluir propostas;
  - `INSTRUCOES-DEPLOY-VERCEL.md` foi publicado no deploy.

## 5. vercel-deploy-contratos — Solicitar contrato cirúrgico
- **Cliente:** Danilo. **Domínios:** contratos.espacoferraz.com.br. **Último deploy:** 03/05/2026. **[inteira]**
- **Tipo:** HTML estático (noindex) gerado de `solicitar-contrato.html`.
- **Área:** Contratos/assinatura.
- **Funcionalidades:**
  - login de usuário e senha e gestão de **Usuários** (adicionar, senha com mínimo de 6);
  - wizard em etapas:
    1. dados pessoais do paciente: nome, CPF, RG, nascimento, sexo, nacionalidade, estado civil, profissão, endereço com **autopreenchimento ViaCEP**, e-mail, telefone, contato de emergência;
    2. dados do procedimento: nome, técnica, anestesia, local/hospital, data prevista, duração, internação;
    3. valores e pagamento: valor total, honorários médicos, anestesiologista, taxa hospitalar/sala, materiais e medicamentos, acompanhamento pós-op, sinal, forma de pagamento do saldo, parcelas;
    4. dados clínicos básicos: peso, altura, **IMC calculado**;
    5. riscos específicos do procedimento e data da assinatura;
    6. revisão final → "Gerar contrato".
- **Backend:** POST para `/api/solicitar-contrato`, **rota que não existe neste deploy** (só há `index.html`). O fluxo deve estar quebrado ou foi substituído pelo botão "Emitir Contrato" da operação. Não há evidência de ZapSign neste deploy.
- **Riscos:** o formulário coleta CPF/RG e dados clínicos. Usuários e senhas são geridos no front; o backend não foi visto.

## 6. espaco-ferraz-cadastro — Cadastro + questionário pré-consulta (público)
- **Cliente:** Danilo. **Domínios:** cadastro.espacoferraz.com.br. **Último deploy:** 11/06/2026. **[inteira]**
- **Backend:** Google Apps Script (Web App).
- **Área:** Pré-consulta/anamnese.
- **Etapas:**
  1. "Dados cadastrais": nome, nascimento, e-mail, celular.
  2. "Questionário Pré-Consulta" opcional ("Prefiro seguir sem responder"):
     - expectativa e incômodo atual;
     - medos e dúvidas que a fizeram adiar;
     - procedimentos anteriores;
     - quem acompanhará;
     - rotina;
     - prazo desejado para a cirurgia.
  3. Confirmação "Tudo certo!".
- Arquivo `.htaccess-redirect-hostinger` redireciona do antigo domínio na Hostinger.
- **Riscos:** formulário público sem login que coleta dados pessoais e de saúde; confirmar consentimento LGPD.

## 7. vercel-deploy-indicacoes — Indique uma amiga
- **Cliente:** Danilo. **Domínios:** indicacoes.espacoferraz.com.br. **Último deploy:** 11/05/2026. **[inteira]**
- **Backend:** Google Apps Script. **Área:** Comercial/CRM (indicação).
- **Campos:** nome, WhatsApp e e-mail de quem indica; nome e WhatsApp da indicada; procedimento de interesse; recado. Telas "Enviar Indicação" → "Indicação enviada!" (brinde para quem indica).

## 8. vercel-deploy-scripts — Scripts e Cadências do Comercial
- **Cliente:** Danilo. **Domínios:** scripts.espacoferraz.com.br. **Último deploy:** 04/05/2026.
- **Arquivos:** HTML **[inteira]** + `apps-script-scripts-comercial.js` **[parcial]** (código do backend publicado junto).
- **Backend:** Google Apps Script + Sheets (abas Profissionais, Categorias, Mensagens, Videos).
- **Área:** Scripts de venda.
- **Funcionalidades:**
  - categorias de scripts (ex. Contato Inicial), com objetivo;
  - mensagens com "quando dar preferência";
  - **personalizar antes de copiar** (nome do paciente/profissional) e botão Copiar;
  - scripts por profissional (cadastrar e gerenciar profissionais);
  - aba **Vídeos para Cadência**: assunto, link, sugestão de uso, categorias;
  - busca.
- **Riscos:** o ID da planilha e o código do Apps Script estão publicados no deploy.

## 9. vercel-deploy-acessos — Painel de Acessos (lançador)
- **Cliente:** Danilo. **Domínios:** acessos.espacoferraz.com.br. **Último deploy:** 11/06/2026.
- **Arquivos:** HTML **[inteira]** + APIs (código lido inteiro).
- **Backend:** Apps Script "de Usuários". `/api/users` (GET lista, POST encaminha) e `/api/acessos` (GET lista, POST `save_acessos`), cache de 30 min.
- **Área:** Outro (portal de acessos e usuários).
- **Funcionalidades:** login por e-mail/senha comparado por SHA-256 no navegador, com sessão em localStorage e expiração; grade de "Acessos rápidos" com links para os painéis da clínica conforme o usuário.
- **Riscos (altos):**
  - chave do Apps Script hardcoded nas funções;
  - endpoints sem autenticação no servidor: qualquer um lista usuários, com seus hashes de senha, e **grava a configuração de acessos**.

## 10. lancamentos-espacoferraz — Lançamentos Financeiros (legado)
- **Cliente:** Danilo. **Domínios:** lancamentos.espacoferraz.com.br. **Último deploy:** 13/05/2026. **[inteira]**
- **Tipo:** HTML único gerado de `planilha-financeiro-v2/lancamentos-financeiro.html`.
- **Backend:** Google Apps Script/planilha financeiro v2. Login por senha (SHA-256).
- **Área:** Financeiro + Operação.
- **Telas/abas:**
  - **Nova Consulta**; **Nova Cirurgia** (paciente cadastrado ou novo, data de fechamento, data da cirurgia, valor total, múltiplos procedimentos, entrada agora com valor, tipo, forma, parcelas e **comprovante anexo**);
  - **Outro Serviço** (laser, kit pré-cirurgia…); **Pagamento Avulso**;
  - **Atualizar Cirurgia** (nova data, status, observação, editar procedimentos);
  - **Nova Saída** (descrição, subcategoria);
  - **Configurações** (usuários com senha, procedimentos).
- **Relação:** antecessor do painel de operação (Supabase), que substituiu estas funções.

## 11. calculadora-cirurgias — Calculadora de cirurgias
- **Cliente:** Danilo (configuração padrão). **Domínios:** só calculadora-cirurgias.vercel.app (SSO). **Último deploy:** 13/05/2026. **[parcial]**: só o cabeçalho do `app.js`, de ~90 KB.
- **Backend:** localStorage (`efcalc.v1`). **Área:** Precificação/Calculadora.
- **Funcionalidades vistas:** margem mínima (70%), lucro mínimo por hora (ou sugerido), tempo máximo de cirurgia (8 h), custo fixo mensal; cálculo de viabilidade/preço de cirurgia; sanitização XSS centralizada.
- **Relação:** antecessor do `precificacao-danilo`.

## 12. vercel-deploy-site-principal — Site institucional
- **Cliente:** Danilo. **Domínios:** espacoferraz.com.br, www. **Último deploy:** 19/10/2026. **[inteira]**
- **Área:** Site/LP.
- **Telas:**
  - `/`: hero "Resultado que vai além do procedimento cirúrgico", Dr. Danilo Ferraz (cirurgião plástico, São José do Rio Preto), "Nossas pacientes" (carrossel de 9 vídeos-depoimento baixados do Instagram), CTA;
  - `/links/`: link-in-bio com depoimentos;
  - `/clubferraz/`: cópia antiga do Club Ferraz.
- **Riscos:** vídeos de pacientes publicados; confirmar autorização de imagem.

## 13. metodo-ferraz — Método Ferraz (proposta cirúrgica institucional)
- **Domínios:** metodoferraz.espacoferraz.com.br. **Último deploy:** 19/10/2026. **[inteira]**
- **Área:** Site/LP (apoio comercial). "Seu resultado começa muito antes da cirurgia": as 3 etapas do método e carrossel de parceiros do Club Ferraz. Sem backend.

## 14. clubferraz — Club Ferraz
- **Domínios:** clubferraz.espacoferraz.com.br. **Último deploy:** 19/10/2026. **[inteira]**
- **Área:** Site/LP (benefícios para pacientes).
- **Conteúdo:**
  - "Como funciona";
  - 10 parceiros (Track&Field, Adidas, Atlam Lava Tênis, Max Muscle, Cia Marítima, Casa dos Óculos, Home Concept, Humanitá, SPA Ferraz, Bio Ritmo), cada um com modal "Acessar benefício";
  - captura de nome e telefone em "Faça parte do Club Ferraz" (destino não identificado).
- Variação da `/clubferraz/` do site principal.

## 15. manual-da-marca-ferraz — Manual da marca
- **Domínios:** só manual-da-marca-ferraz.vercel.app (SSO). **Último deploy:** 17/06/2026. **[parcial]**
- **Área:** Manual de marca. Paleta dourado (#c9a96e) e preto, tipografia Cinzel / Poppins / Source Serif 4, logos Espaço, Método e Club Ferraz.

## 16. painel-metas — **NÃO é do Danilo** (Dra. Mychelle Amaral)
- **Domínios:** paineldemetas.mychelleamaral.com.br. **Último deploy:** 24/11/2026. Next.js com login **[parcial]**.
- **Backend:** Supabase srby (antes Google Sheets). Tabelas: `fechamento_cirurgia`, `consultas`, `vendas_produtos`, `vendas_servicos`, `aplicacoes_mounjaro`, `comercial_orcamento_contato`.
- **Telas:**
  - dashboard de metas/comissões com 5 categorias;
  - previsibilidade; configurações;
  - **Diário comercial** (funil diário PI/PA/CR/PF por vendedora, semanas) e resultados;
  - **Reunião do Comercial** (metas semanais/mensais de agendamentos, realizadas, fechamentos e faturamento);
  - mural de objetivos com foto; PDI; funil do mês;
  - painel da vendedora por token;
  - contato de orçamentos por vendedora.
- **Riscos:** pasta `.data/` (vendedoras e diários) publicada no deploy. Pertence ao grupo Mychelle; é a versão mais evoluída da família do `painel-metas-danilo`.

## 17. viagem-deploy — **NÃO é de cliente** (pessoal)
- Só *.vercel.app. Deploy em 24/05/2026. "Viagem Europa 2026 · Diário de Bordo".
- `api/state` grava `state.json` no **Vercel Blob público** sem autenticação; `api/photo` envia fotos. Fora de escopo **[parcial]**.

## 18. landing — **NÃO é do Danilo** (Fix Fibra)
- fixfibra.com.br. Deploy em 11/06/2026. LP de provedor de fibra óptica em Diadema-SP **[parcial]**.

## 19. landing-page — **NÃO é do Danilo** (Dra. Larissa Bianca)
- Só *.vercel.app. Deploy em 14/04/2026. "Método Mente Magra | Dra. Larissa Bianca" (emagrecimento) **[parcial]**.

## 20–22. project-otxc8, project-deyb1, project-x9s0n — **sem deploy**
- Criados por volta de 12/05/2026, `latestDeployment: null`, sem domínios. Nada a mapear; o cliente não é identificável.

---

## Funcionalidades por área (grupo danilo)

| Área | Projeto(s) | Principais funcionalidades |
|---|---|---|
| Operação/agenda | danilo-painel-operacao (lancamentos = legado) | Login de operadora e painel da consultora; catálogos (médicos, hospitais, procedimentos, produtos, serviços, tipos); cadastro de paciente com fuzzy/dedup; nova consulta com reserva e NF; agenda cirúrgica com aviso por e-mail; fechamento de cirurgia com reserva em 2 formas e "Emitir Contrato"; registro de sessões de protocolo; auditoria; guia de uso |
| Estoque | danilo-painel-operacao | Estoque geral por numeração/tamanho (compras, saldo, histórico); injetáveis/Mounjaro com lotes (validade, NF, fornecedor), movimentos em mg, aplicação por paciente com lote automático, temperatura da geladeira |
| Financeiro | danilo-painel-operacao, lancamentos-espacoferraz (legado) | Entradas (recebimentos ligados à cirurgia) e saídas (subcategoria); edição e cancelamento; Painel Central (faturado, recebido, saldo em aberto, edição/cancelamento de cirurgias e consultas); resumo financeiro (entradas, saídas, lucro por período); comprovante anexo (legado) |
| Comercial/CRM | vercel-deploy-orcamentos, vercel-deploy-indicacoes, operação (vendas) | Proposta cirúrgica por token com telemetria; painel de orçamentos (enviadas, visualizadas, abertura, fechadas, perdidas, valores; mudar status, excluir); indicação de amiga; vendas de produto e protocolo |
| Metas/BI | painel-metas-danilo | Metas em 3 níveis por categoria; comissão por nível do time; metas extras; ranking; simulador; previsibilidade; painel da vendedora com link e senha; PDI; lançamentos |
| Precificação/Calculadora | precificacao-danilo, calculadora-cirurgias (legado) | Custo/minuto de estrutura e profissional; maquininhas, impostos, comissões; serviços, protocolos e produtos; precificação cirúrgica (combos, hospital por faixa de tempo, anestesista, honorário, retornos, margem/markup) |
| Contratos/assinatura | vercel-deploy-contratos | Wizard de solicitação de contrato (dados pessoais com ViaCEP, procedimento, composição de valores, IMC, riscos, revisão); usuários; backend ausente no deploy |
| Pré-consulta/anamnese | espaco-ferraz-cadastro | Cadastro público + questionário pré-consulta (expectativas, medos, histórico, rotina, prazo) |
| Scripts de venda | vercel-deploy-scripts | Scripts por categoria e profissional, personalizar e copiar, vídeos para cadência |
| Acessos/usuários | vercel-deploy-acessos | Portal de acessos rápidos por usuário; matriz de acessos e usuários no Apps Script |
| Manual de marca | manual-da-marca-ferraz | Paleta, tipografia e logos |
| Site/LP | site-principal, metodo-ferraz, clubferraz | Institucional, links, depoimentos em vídeo, Método Ferraz, Club Ferraz (parceiros e captação de lead) |
| Fora de escopo | painel-metas (Mychelle), viagem-deploy, landing (Fix Fibra), landing-page (Dra. Larissa), 3 project-* sem deploy | — |

## Riscos consolidados
1. **orcamentos** e **acessos**: APIs serverless públicas que injetam a chave do Apps Script, que está hardcoded. Permitem leitura de orçamentos com dados de pacientes, leitura de usuários com hashes de senha e escrita de status, exclusões e acessos sem autenticação. A "senha" dessas telas é só front-end.
2. **Operação**: as senhas das operadoras ficam como SHA-256 sem salt num JSON legível pelo navegador; perfil e consultora são decididos no cliente; o isolamento depende só do RLS num Supabase compartilhado entre clientes (srby).
3. **painel-metas-danilo**: `credenciais.md` no deploy; senha da vendedora em texto puro e no cookie.
4. **contratos e cadastro**: coletam CPF/RG e dados de saúde. O endpoint de contratos não existe neste deploy; o cadastro é público.
5. **painel-metas (Mychelle)**: `.data/` com dados de equipe no deploy.
6. Vídeos de depoimento de pacientes no site e nos orçamentos (uso de imagem).
7. **scripts**: ID da planilha e código do Apps Script publicados; **viagem**: Blob público gravável.
