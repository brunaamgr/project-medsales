# Mapeamento Vercel: grupo "romulo" (Mentalize / Dr. Rômulo Pires)

Levantamento feito em 01/12/2026, somente leitura. Na Vercel, usei apenas get_project, list_deployments, list_deployment_files e get_deployment_file_contents. Não acessei o Supabase.

**Como as telas foram lidas.** A ferramenta corta cada arquivo em cerca de 2 KB. Por isso, baixei o HTML/JS completo das telas com `curl` GET no domínio de produção, sem cookies, sem /api e sem login. Nas telas que ficam atrás de login (apps Next renderizados no cliente e o painel com middleware), só o código-fonte truncado ficou disponível, e essas telas aparecem como **parcial**.

**Dados de pacientes e segredos.** Não copiei dados de pacientes, chaves, senhas nem tokens para este relatório. Só registro **que existem**.

**Mentalize HD.** É a unidade **"Mentalize Espaço de Bem-estar / Hospital Dia"**, em **Jataí-GO** (endereço no Residencial Morada do Sol). Pertence ao **mesmo cliente** (Dr. Rômulo; a equipe do site cita também a Dra. Cinara). O comentário no código da pré-consulta HD diz: *"mesmos dados do Supabase do Dr. Rômulo (é o mesmo cliente). Muda só a roupa"*. A unidade tem marca própria (turquesa #18B6B9 e verde #7ACC00) e um site próprio, réplica do Wix antigo. Recomendação: no SaaS, tratar como **segunda marca/unidade do mesmo tenant**, e não como um tenant separado.

**Backends identificados.** O Supabase **srby** (srbyokhmxirwxghbwauu) é o projeto compartilhado multi-cliente, com RLS por `cliente_id` e a função `meu_cliente_id()`, e é o mesmo banco da Dra. Mychelle Amaral. Ele aparece explicitamente em operação, precificação, painel central, pré-consulta, POPs/solicitações e contratos. **Não encontrei uso do xgyv (Pinhabel)** neste grupo, embora vários módulos sejam "portes" dos painéis Pinhabel/Kelso.

**Git.** Nenhum projeto tem repositório Git ligado. Todos os deploys foram feitos pela CLI, com árvore de arquivos disponível.

---

## 1. painel-operacao-romulo
- **Cliente:** Instituto Mentalize / Dr. Rômulo
- **Domínios:** operacao.institutomentalize.com.br, operacao.drromulopires.com.br, painel-operacao-romulo.vercel.app
- **Último deploy:** 2026-11-30 (dpl_7Kv14Ua5roVRjpsprY4cFE1bpWQr)
- **Tipo:** HTML estático, PWA (manifest e ícones), 22 telas, JS compartilhado `shared/operacao.js` de 318 KB
- **Backend:** Supabase **srby** direto do navegador (supabase-js via CDN, `signInWithPassword` com chave anon). RLS por cliente e papel via `rpc('meu_papel')`, com o papel `gestao`. Migrou do Apps Script com 3 planilhas (o comentário cita a spec de 2026-07-07). Os SQLs do deploy citam o "porte das funcionalidades do painel do Dr. Rodrigo Pinhabel".
- **Propósito:** ERP operacional da clínica, cobrindo agenda/consultas, vendas, injetáveis, financeiro, estoque e auditoria.
- **Área:** Operação/agenda, Financeiro, Estoque, Comercial

**Tabelas Supabase usadas:** consultas, cadastro_pacientes, catalogos, vendas_servicos, vendas_produtos, fechamento_cirurgia, operacao_entradas, operacao_saidas, operacao_despesas_fixas, operacao_beneficiarios, operacao_cat_categorias_despesa, operacao_cat_subcategorias_despesa, operacao_orcamentos, operacao_protocolos, operacao_acompanhamentos, operacao_sessoes, operacao_agenda_cirurgica, operacao_config, operacao_config_comissao, operacao_auditoria, operacao_temperaturas e o estoque (operacao_medicamentos, operacao_medicamento_marcas/saidas, operacao_produtos_fabricante, operacao_estoque_lotes_mtz, operacao_estoque_mov_mtz, operacao_estoque_movimentos, operacao_estoque_saldo, operacao_mounjaro_produtos, operacao_insumos, operacao_insumo_apresentacoes/lotes/saidas/produtos_fabricante, operacao_suplementos, operacao_suplemento_apresentacoes/componentes/composicao/lotes/saidas/produtos_fabricante), além da view operacao_saldo_servicos.

**SQL no deploy:** sql-financeiro, sql-orcamentos, sql-estoque-mounjaro, sql-unificacao-estoque, sql-trava-exclusao-insumo, sql-trava-exclusao-medic-suplemento e sql-nome-na-saida. São migrações idempotentes com `cliente_id` e RLS.

**Telas** (todas lidas inteiras pelo domínio de produção):
- **index.html: Gestão Operacional** (login por e-mail e senha)
  - Menu em cards: Agendamento; Orçamentos Injetáveis; Aplicações Injetáveis; Entradas; Saídas; Painel Central.
  - Links externos: Precificação; Solicitações (POPs); Cálculo de bonificações (calculobonificacoes.institutomentalize.com.br, que não está nesta lista de projetos); botão Auditoria.
  - Configurações (engrenagem, perfil gestão): cadastros auxiliares de Profissionais, Produtos, Tipos de consulta/atendimento, Formas de pagamento, Formas farmacêuticas, Vias de administração, Tipos de embalagem/dosagem/liberação, Unidade interna, Categorias regulatórias, Controle regulatório, Unidades, Classes e subclasses terapêuticas, Categorias e subcategorias de despesa, Comissão (`salvarConfigComissao`).
- **form-nova-consulta: Agendamento**
  - Campos: paciente (autocomplete fuzzy, com cadastro rápido de nome e telefone); data do agendamento e data da consulta; consultora; tipo de atendimento; tipo de consulta; médico; valor.
  - Reserva: em aberto ou paga, com valor pago da reserva.
  - Pagamento: Pix, crédito, débito, dinheiro, transferência ou boleto; parcelas; split em 2 formas.
  - NF solicitada.
  - Ações: "Agendar outra"; alerta de paciente duplicado.
- **form-cadastrar-paciente:** cadastro de paciente (nome completo) com checagem de duplicado.
- **form-venda-servico: Orçamentos Injetáveis**
  - Campos: paciente; tipo (Acompanhamento ou Protocolo); itens orçados do catálogo; tempo previsto em meses; data; valor; observações.
  - Status: Proposta em aberto, Fechado ou Perdido.
- **form-aplicacoes: Aplicação de Injetável**
  - Registro com paciente, tipo de registro, medicamento, suplementos e insumos (várias linhas), vínculo a protocolo/acompanhamento, data e observações.
  - Baixa no estoque por lote (`lotesParaBaixa`).
  - Registro de temperatura da geladeira (ºC e hora) com histórico.
- **form-entradas: Registrar entrada**
  - Paciente, data e "serviços a quitar" (serviços em aberto do paciente).
  - Cria um serviço vinculado na hora (Acompanhamento ou Protocolo pontual, com valor).
  - Múltiplas formas de pagamento, origem (quem transferiu) e bloco de NF.
- **form-saidas: Registrar saída**
  - Usa uma despesa fixa como modelo.
  - Campos: beneficiário (combobox com cadastro); mês de competência; vencimento; data de pagamento; categoria e subcategoria; valor; forma e parcelas; descrição.
- **form-despesas-fixas: Despesas fixas**
  - Campos: beneficiário, valor previsto, categoria e subcategoria, forma, recorrência (mensal, semanal, semestral ou anual), dia do vencimento.
  - Ação "Gerar pendentes (60 dias)".
- **form-listar-entradas: Painel de Entradas**
  - Visões Faturamento e Fluxo de caixa.
  - KPIs: total recebido, lançamentos, ticket médio.
  - Filtros: período, tipo (Consulta, Protocolo, Acompanhamento, Serviço, Produto), forma e busca.
  - Ações: editar ou cancelar, com NF.
- **form-listar-saidas: Painel de Saídas**
  - Visões Fluxo de caixa e Competência.
  - KPIs: total operacional, despesas, média, retiradas de sócios.
  - Filtros: categoria, forma e status (pendentes ou confirmadas).
  - Ações: editar ou cancelar.
- **form-resumo-financeiro:** resumo por período ou mês fechado; entradas por tipo e saídas por categoria e beneficiário.
- **form-valores-em-aberto: Painel Central (contas a receber)**
  - Abas: Consultas, Protocolos, Acompanhamentos, Orçamentos em aberto, Vendas de Produto, Vendas de Protocolo, Aplicações.
  - KPIs: previsão total, total recebido, em aberto.
  - Status de pagamento: quitado, parcial ou com saldo.
  - Ações: editar venda, cancelar ou excluir orçamento, NF.
- **form-controle-pagamentos: Painel Central (consultas e cirurgias)**
  - Totais: faturado, recebido, saldo.
  - Status: em aberto, quitado, proporcional, reserva, pendente.
  - Edição de cirurgia: valor, status (fechada, aguardando reserva, realizada, cancelada), data do fechamento e data prevista, horário, hospital, convênio.
  - Ações: cancelar consulta ou cirurgia.
- **form-protocolos: Protocolos e Acompanhamentos**
  - Catálogo de pacotes: nome e itens (medicamento, suplemento ou insumo) com quantidade.
- **form-registro-sessoes: Registro de sessões**
  - Paciente, data, tipo de sessão (laser, drenagem…), nº da sessão de um total, código do protocolo (PTxxxx) e observações.
- **form-venda-produto: Venda de produto**
  - Produto, numeração/tamanho, valor e split em 2 formas de pagamento.
- **form-estoque: Estoque simples (produtos de venda)**
  - Estoque atual por produto e numeração, compras e histórico.
  - Ações: registrar, editar ou excluir compra.
- **form-estoque-injetaveis: Estoque de injetáveis** (tela de 190 KB)
  - Abas Medicamentos, Suplementos e Insumos, cada uma com Estoque atual, Lotes e Movimentações.
  - Cadastro hierárquico: princípio ativo → nome comercial → apresentação → produto por laboratório; fórmulas compostas (pools/componentes); classe e subclasse terapêutica; controle regulatório.
  - Entrada por lote (origem compra ou amostra, validade, fornecedor, dose).
  - Situação: disponível, esgotado ou vencido; estoque mínimo.
  - Movimentos: perda, descarte, ajuste, aplicação.
- **dashboard-estoque: Painel de Estoque**
  - Filtros por tipo e por princípio ativo.
  - KPIs: estoque atual, valor em estoque, consumo do mês, itens em alerta, vencimentos.
  - Consumo por paciente com custo.
- **form-consumo-paciente:** consumo por paciente (item e quantidade).
- **form-auditoria: Auditoria**
  - Log por operador, área e ação, com busca.
- **form-guia: Guia da Operação**
  - Manual de uso de todos os painéis, inclusive "Painel Comercial Gestão/Consultora" e "POPs e Rotinas".
- **injetaveis.html:** porta de entrada separada (login por senha) para o fluxo de injetáveis.
- **painel-consultora.html: Painel da Consultora** (login), com abas Atendimento e Vendas.

**Arquivos de dados:** `data/catalogo.js` é um fallback offline de pacientes, hoje **vazio** (`pacientes: []`). O cabeçalho do arquivo diz para colar ali o export da planilha de pacientes.

**Riscos:**
- Chave anon do Supabase no JS público (esperado; a proteção depende 100% do RLS do srby).
- O catalogo.js foi pensado para guardar a lista de pacientes em arquivo público: hoje vazio, mas é risco latente se alguém preencher.
- O padrão é cópia ou variação do painel de operação Pinhabel/Mychelle (mesma camada `Op.callApi`).

## 2. precificacao-mentalize
- **Cliente:** Mentalize / Dr. Rômulo
- **Domínios:** precificacao.institutomentalize.com.br, precificacao.drromulopires.com.br
- **Último deploy:** 2026-11-27 (dpl_FkW1Tu47xu9eV8HtM2GjWvz9AQ8E)
- **Tipo:** SPA estática (index.html com login por senha; `app.js` de 557 KB; `calc.js` puro e testado; `store.js`). Inclui `/estoque/` (cópias do estoque de injetáveis e do dashboard da operação).
- **Backend:** Supabase **srby** (chave anon no app.js). Grava o estado em `precificacao_estado.dados` (jsonb) e lê tabelas de estoque `operacao_*` para custo. SQL no deploy: schema-precificacao, schema-custos, schema-insumos, schema-precificacao-produtos, os schemas de suplementos e o `sql-fase5-papeis-precificacao` (papéis).
- **Propósito:** precificação de serviços, protocolos e programas, com cálculo de custo e geração de propostas.
- **Área:** Precificação, Calculadora/simulador

**Telas e abas** (lidas inteiras pelo app.js baixado):
- **Simulador:** precificar um item com custo, impostos, maquineta, comissão e margem.
- **Propostas:** montagem de proposta ao paciente.
- **Cadastros:**
  - Produtos e Insumos, com farmácia: princípios ativos, nomes comerciais, apresentações, fórmulas compostas (pools/componentes), insumos, custo da embalagem inteira, dosagem e quantidade na embalagem.
  - Consultas, Procedimentos, Protocolos (produtos + insumos + serviços) e Acompanhamentos/Programas (jornada = serviços + protocolos + produtos).
- **Custos:**
  - Custos indiretos/estrutura: salas, dias por mês, horas por dia, taxa de ocupação.
  - Operacional/pessoas: cargo, tipo de contratação, horas por mês, salário, encargos, benefícios.
  - Farmácia; Variáveis (impostos, maquinetas/operadoras com taxas por parcela, outros).
- **Precificação:** preço recomendado por item.
- **Simulador de faturamento.**
- **Estoque:** Controle de estoque e Painel de Estoque, embutidos.

**Motor de cálculo (`calc.js`, lido inteiro):**
- capacidade em minutos por mês = salas × dias × horas × 60 × ocupação;
- custo por minuto da estrutura e por minuto de cada profissional;
- custo indireto rateado por minuto;
- mão de obra por profissional (tempo por profissional em cada serviço);
- comissões e gratificações de área (payouts);
- custo direto de protocolo e de programa, expandido recursivamente, com custo em cascata;
- breakdown de custos;
- percentuais variáveis: imposto, comissão, maquineta, lucro;
- `precificar()` com markup e margem.

Documentos no deploy:
- `REVISAO-SISTEMA-2026-11-05.md`: auditoria de bugs. Por exemplo, um serviço aponta para 8 insumos apagados e há um bug no anti-ciclo da expansão de protocolos.
- Specs de reestruturação: Serviços, Protocolos e Programas; produtos espelhados no estoque; cadeia suplemento/insumo.

**Riscos:**
- `_backups/` com cerca de 25 versões antigas de app.js e um "pre-port-pinhabel" **publicados** no deploy, além de specs e `.md` internos públicos.
- Chave anon no front.
- O backup "pre-port-pinhabel" indica que é **port da precificação da Clínica Pinhabel**.

## 3. respostaspreconsulta-mentalizehd
- **Cliente:** Mentalize HD (mesmo cliente, unidade de Jataí)
- **Domínios:** só respostaspreconsulta-mentalizehd.vercel.app
- **Último deploy:** 2026-11-18
- **Tipo:** HTML estático com uma página só
- **Backend:** Supabase srby (tabelas preconsulta_respostas, preconsulta_config e preconsulta_por_cliente; Storage com URL assinada para os anexos)
- **Propósito e área:** caixa de entrada das respostas da pré-consulta da unidade HD. Área: Pré-consulta/anamnese.
- **Tela** (index, lida inteira):
  - Login por senha.
  - Lista de respostas com busca por nome ou CPF e status lida/não lida ("Marcar como não lida").
  - Detalhe da resposta com anexos (URLs assinadas do Storage) e link de WhatsApp para o paciente.
  - Excluir resposta, removendo também os arquivos.
  - **Editar perguntas:** adicionar pergunta, desfazer, salvar (grava em preconsulta_config).
- **Cópia de:** é cópia de `respostas-preconsulta-romulo`; o diff mostra apenas cores e marca (turquesa "Mentalize" em vez do navy "Instituto Mentalize").
- **Risco:** a tela lida com dados sensíveis de saúde. Hoje a proteção é senha + RLS.

## 4. preconsulta-mentalizehd
- **Cliente:** Mentalize HD
- **Domínios:** só preconsulta-mentalizehd.vercel.app
- **Último deploy:** 2026-11-18
- **Tipo:** HTML estático, formulário público. Usa o motor `shared/form-render.js`, idêntico ao do Rômulo (mesmo uid de arquivo), mais `perguntas-padrao.json` e `aviso-privacidade.html`.
- **Backend:** Supabase srby (insert em `preconsulta_respostas` via REST, `rpc` de config `preconsulta_config_romulo`, upload de anexos para o Storage)
- **Propósito e área:** questionário pré-consulta público da unidade HD. Área: Pré-consulta/anamnese.
- **Tela** (index, lida inteira; HD é a mesma do principal com tema turquesa):
  - Wizard com rascunho no localStorage ("Continuar preenchendo / Começar do zero").
  - Etapas:
    - Sobre você: nome, data de nascimento, CPF, WhatsApp.
    - Motivo da consulta.
    - Acompanhamento psiquiátrico/psicológico prévio.
    - Medicações para humor, ansiedade ou sono, com doses.
    - Outras condições ou medicamentos.
    - Sono.
    - Sintomas recentes.
    - Álcool e substâncias.
    - Envio de arquivos: exames, laudos, receitas, outros.
    - Revisão; confirmação "Recebemos as suas respostas".
  - Tipos de campo suportados: text, textarea, radio, checkbox, select, data, cpf, tel, arquivos, text_numerado, dados_pessoais, revisao.
- **Aviso de privacidade (LGPD):** página `aviso-privacidade.html`.
- **Origem:** o comentário no código diz que o motor é o "da pré-consulta da Dra. Larissa", outro cliente.
- **Riscos:** formulário público sem login, por design. Grava dados de saúde e anexos com a chave anon (depende de RLS de insert-only).

## 5. mentalize-hd
- **Cliente:** Mentalize Espaço de Bem-estar (Hospital Dia, Jataí-GO). Equipe: Dr. Rômulo e Dra. Cinara.
- **Domínios:** só mentalize-hd.vercel.app
- **Último deploy:** 2026-11-18
- **Tipo:** site estático de 5 páginas, réplica do Wix antigo (mentalizehd.wixsite.com)
- **Backend:** nenhum. Tem links de WhatsApp e iframe do Google Maps.
- **Propósito e área:** site institucional da unidade HD. Área: Site/LP.
- **Páginas** (lidas inteiras):
  - index: hero, CTA de WhatsApp, "Cuide bem da sua saúde", convênios, Hospital Dia.
  - sobre-nos: história e equipe.
  - convenios: lista vazia ("Aguarde…").
  - estrutura: galeria.
  - contato: mapa e telefones.
- **Observação:** o README diz que faltam as fotos do carrossel. Risco: nenhum.

## 6. painel-atendimentos-mentalize
- **Cliente:** Mentalize / Dr. Rômulo
- **Domínios:** analisededados.institutomentalize.com.br
- **Último deploy:** 2026-11-05
- **Tipo:** HTML estático (`public/index.html`, cerca de 103 KB) protegido por **Edge Middleware** (`middleware.js`) com tela de login própria (senha única, cookie `mz_auth` de 7 dias)
- **Backend:** nenhum. **Os dados ficam embutidos no próprio index.html**, conforme o comentário do middleware: "o index.html (com os dados dos pacientes) nunca chega ao navegador" sem cookie.
- **Propósito:** "Painel interativo de atendimentos da clínica Mentalize". É uma análise de agendamentos e atendimentos com status (agendado, confirmado, finalizado, cancelou) e séries por mês.
- **Área:** Metas/BI
- **Leitura:** **parcial**. O GET retorna 401 com a tela de login; via ferramenta foram lidos só os primeiros 2 KB (título e paleta de status).
- **Riscos:**
  - **Dados de pacientes gravados de forma estática no artefato de deploy.** Qualquer pessoa com acesso ao projeto na Vercel lê esses dados, e eles ficam em todos os deploys antigos.
  - Senha única compartilhada.
  - Snapshot manual, sem atualização automática.

## 7. contratos-dr-romulo
- **Cliente:** Dr. Rômulo / Mentalize
- **Domínios:** contratos.institutomentalize.com.br, contratos.drromulopires.com.br
- **Último deploy:** 2026-11-05
- **Tipo:** Next.js (App Router), com rotas server/API
- **Backend:**
  - Supabase **srby**, no schema multi-cliente, com tabelas prefixadas `contratos_` e RLS por cliente. O `DEPLOY.md` ainda manda criar um projeto novo, mas o `schema-multicliente.sql` diz "Banco COMPARTILHADO srby…".
  - **ZapSign** para assinatura, via API e webhook `/api/webhooks/zapsign`.
  - Sessão própria (`SESSION_SECRET`, `lib/senha.ts`, `lib/auth.ts`).
  - Geração de DOCX a partir de template.
- **Propósito:** emitir contratos e termos a partir de templates versionados e enviá-los para assinatura eletrônica.
- **Área:** Contratos/assinatura
- **Telas e rotas** (leitura parcial: login renderizado no cliente; nomes vêm da árvore de arquivos e do código truncado):
  - `/login`.
  - `/dashboard`: indicadores de documentos (api/dashboard).
  - `/pacientes` e `/pacientes/[id]`: cadastro e busca de pacientes (api/pacientes, pacientes/buscar).
  - `/novo-documento`: escolher template, preencher placeholders e emitir (api/contratos/criar, contratos/emitir).
  - Documentos: api/documentos, `[id]`, `[id]/arquivo` (PDF/arquivo), documentos/enviar (envio ao ZapSign com mensagem).
  - `/configuracoes`:
    - aba Clínica: dados da clínica para o contrato (api/clinica);
    - aba Documentos: lista de templates.
  - `/configuracoes/documentos/novo`, `[id]` e `[id]/versoes`: editor de cláusulas e de placeholders, versionamento com restauração de versão e export DOCX do template.
  - Admin: `seed-templates` (template "Contrato de Prestação de Serviços de Tratamento Estético").
  - Bibliotecas: `extenso.ts` (valor por extenso), `nome.ts`, `contratos/montar.ts` (montagem do contrato), `templates/renderer.ts`.
- **Riscos:**
  - O `.env.local.example`, o `DEPLOY.md` e os scripts SQL (`bootstrap-romulo.sql`, com config e usuárias) foram publicados. Não li os valores.
  - Há dados de paciente no banco, como CPF e contato para a assinatura.

## 8. respostas-preconsulta-romulo
- **Cliente:** Instituto Mentalize / Dr. Rômulo
- **Domínios:** respostaspreconsulta.institutomentalize.com.br
- **Último deploy:** 2026-11-04
- **Tipo:** HTML estático com uma página só
- **Backend:** Supabase srby (preconsulta_respostas, preconsulta_config e Storage)
- **Área:** Pré-consulta/anamnese
- **Tela** (lida inteira): igual ao item 3 (login por senha, lista, busca por nome ou CPF, lida/não lida, anexos assinados, excluir, editor de perguntas). Este é o original; o item 3 é a variação HD.

## 9. preconsulta-romulo
- **Cliente:** Instituto Mentalize / Dr. Rômulo
- **Domínios:** preconsulta.institutomentalize.com.br
- **Último deploy:** 2026-11-04
- **Tipo:** HTML estático (`form-render.js`, perguntas-padrao.json com a configuração das perguntas, aviso de privacidade)
- **Backend:** Supabase srby
- **Área:** Pré-consulta/anamnese
- **Tela** (lida inteira): mesmo questionário do item 4, com identidade "Instituto Mentalize (psiquiatria integrativa)". As perguntas são idênticas às da HD.
- **Origem e riscos:** o motor veio da pré-consulta da Dra. Larissa (outro cliente). Riscos iguais aos do item 4.

## 10. mentalize-painel-central
- **Cliente:** Dr. Rômulo / Mentalize
- **Domínios:** gestao.institutomentalize.com.br, gestao.drromulopires.com.br
- **Último deploy:** 2026-10-24
- **Tipo:** HTML estático (hub + 6 dashboards + `bi-adapter.js` + custom-select)
- **Backend:**
  - Supabase **srby** pelo `bi-adapter.js`, em modo real (`DEMO = false`), com RLS por cliente. Fontes: consultas, operacao_fechamentos, vendas_servicos, fechamento_cirurgia, operacao_entradas, operacao_saidas, operacao_saldo_servicos, gestao_crm_leads, gestao_config (pipelines e links), gestao_trafego_ads, gestao_ig_conta, gestao_ig_posts e gestao_auth.
  - O adapter substitui o Apps Script "painel-bi-leitor.gs". O cabeçalho diz que a base é o "BI Adapter do Painel Geral do Dr. Kelso Passos".
- **Propósito:** painel de gestão e BI que consolida operação, comercial, CRM, financeiro e Instagram.
- **Área:** Metas/BI
- **Telas** (lidas inteiras):
  - **index: Painel de Controle.** Hub de links por áreas, configurável: nova área, itens, salvar tudo. Os links ficam guardados em gestao_config. Login por senha.
  - **dashboard-agendamentos:**
    - Filtros: mês do agendamento e status.
    - Gráficos: comparativo mensal, consultas já agendadas para os próximos meses, consultas realizadas por mês.
  - **dashboard-fechamentos:**
    - Filtros: mês e tipo (Acompanhamento, Protocolo, Procedimento).
    - Gráficos: distribuição por tipo, agendamentos para fechamento, faturamento por mês, receita prevista, procedimentos por mês.
  - **dashboard-financeiro:**
    - Filtros: mês, forma e tipo de pagamento.
    - Gráfico: faturamento vs despesas.
    - Controle de pagamentos: em aberto, parcial ou quitado, por paciente.
  - **dashboard-crm: Funil CRM.**
    - Filtros: funil e período (data da primeira mensagem).
    - Gráficos: leads por etapa e tempo médio por etapa. Os dados vêm da Kommo via tabelas `gestao_crm_leads`.
  - **dashboard-organico: Instagram orgânico.**
    - Crescimento da conta.
    - Top 5 Reels e Top 5 estáticos por visualizações, alcance, curtidas, comentários, compartilhamentos e engajamento.
    - Tabelas completas do período. Os dados vêm da Meta e são sincronizados para `gestao_ig_*`.
  - **dashboard-visao-geral:**
    - Filtros: período e canal (tráfego pago e orgânico).
    - Lista de pacientes com data prevista, procedimentos e valor.
- **Riscos:**
  - Chave anon no front; senha simples de acesso nas telas.
  - É variação do Painel Geral Kelso Passos/Pinhabel.

## 11. romulo-estoque
- **Cliente:** Dr. Rômulo
- **Domínios:** estoque.institutomentalize.com.br, estoque.drromulopires.com.br
- **Último deploy:** 2026-10-24
- **Tipo:** HTML estático com 1 arquivo (`dashboard-estoque.html`, cerca de 270 KB)
- **Comportamento hoje:** o `vercel.json` **redireciona** o host para `operacao.institutomentalize.com.br/form-estoque-injetaveis`, e os dois domínios caem lá. O arquivo próprio ("Estoque · Dr. Rômulo Pires") só é alcançável pelo vercel.app. Há também um rewrite `/equipe` → `?modo=equipe`.
- **Propósito e área:** dashboard de estoque legado, já substituído pelo estoque da operação. Área: Estoque.
- **Leitura:** **parcial**. Só os primeiros 2 KB foram lidos: título e CSS. Pelo tamanho, o arquivo provavelmente embute dados (não verificado).
- **Recomendação e risco:** desativar. Possível snapshot de estoque e consumo embutido em HTML.

## 12. mentalize-comercial
- **Cliente:** Instituto Mentalize
- **Domínios:** devolutivascomercial.institutomentalize.com.br, devolutivascomercial.drromulopires.com.br
- **Último deploy:** 2026-10-23
- **Tipo:** Next.js, PWA (service worker e Web Push)
- **Backend:**
  - Supabase srby: tabela `comercial_painel`, um documento jsonb por cliente, com RLS. Há também schema-push e schema-notificacoes.
  - **Kommo:** webhook `/api/kommo` cria a devolutiva automaticamente. O webhook usa uma conta de serviço "kommo-bot" que faz login no Supabase com senha, sem service_role.
  - **Web Push** com VAPID.
- **Propósito:** acompanhamento do comercial, com devolutivas de conversas das vendedoras, gargalos, scripts e reunião.
- **Área:** Comercial/CRM, Scripts de venda
- **Telas** (leitura parcial: login renderizado no cliente; estrutura vem dos arquivos e dos tipos):
  - `/`: painel com abas.
    - **Devolutivas:** avaliação por data. Cada conversa traz link da Kommo, responsável, categorias do gargalo (Script, Tom de voz…), pontuações "Pont 01..05", observações, "visto" pela vendedora e "revisado" pelo admin (Dr. Rômulo/gestora).
    - **Gargalos:** com nova categoria.
    - **Scripts:** scripts de venda.
    - **Implementações.**
  - `/devolutivas`.
  - `/reuniao`: filtro e relatório de devolutivas para a reunião comercial (imprimível).
  - `/login`.
  - APIs: comercial (CRUD), comercial/notificar, push/assinar, push/testar.
  - Perfis: gestão/editor (pode excluir) e vendedoras.
- **Riscos:** variáveis de ambiente com credencial do bot; nada exposto no front.

## 13. site-mentalize
- **Cliente:** Instituto Mentalize
- **Domínios:** institutomentalize.com.br e www
- **Último deploy:** 2026-10-19
- **Tipo:** landing page estática de 1 página, com `verificar.js` (asserções de QA)
- **Propósito e área:** site institucional da marca. Área: Site/LP.
- **Página** (lida inteira):
  - Seções: Hero, O médico, Áreas (Psiquiatria, Neuropsicopedagogia, Psicologia), Estrutura em carrossel, Dúvidas (FAQ) e Contato.
  - Links para Instagram e WhatsApp.
  - É site "irmão" do drromulopires.com.br.
- **Risco:** nenhum.

## 14. site-romulo
- **Cliente:** Dr. Rômulo Pires
- **Domínios:** drromulopires.com.br, site-romulo-three.vercel.app
- **Último deploy:** 2026-10-19
- **Tipo:** landing page estática de 1 página
- **Propósito e área:** site pessoal do médico. Área: Site/LP.
- **Página** (lida inteira):
  - Seções: "Psiquiatria com ciência…", dores ("Viver repetindo essas frases…"), método (escuta sem pressa, investigação da raiz, explicação na sua língua, plano de acompanhamento), estrutura, FAQ e CTA.
  - Links para Instagram e WhatsApp.
- **Cópia de:** variação do site-mentalize; mesmos assets de estrutura.

## 15. poperotinas-mentalize
- **Cliente:** Mentalize
- **Domínios:** pops.institutomentalize.com.br, pops.drromulopires.com.br, solicitacoes.institutomentalize.com.br, solicitacoes.drromulopires.com.br
- **Último deploy:** 2026-09-02
- **Tipo:** HTML estático, PWA (service worker), com uma função serverless `api/store.js` que faz proxy para o Supabase
- **Backend:**
  - Supabase **srby** com login por e-mail e senha (JWT, RLS por cliente). Tabelas: pops, rotinas, jornada e solicitações.
  - Web Push com VAPID.
  - Migrou do Apps Script (os mappers replicam os defaults do Apps Script).
- **Propósito:** POPs, rotinas da equipe, jornada do paciente e central de solicitações e dúvidas de pacientes.
- **Área:** POPs/rotinas, Operação
- **Telas** (lidas inteiras):
  - **painel.html: POPs · Mentalize** (rota raiz).
    - Abas: Rotinas, Checklist e Jornada do paciente.
    - Checklist por área: nova área, itens, renomear, reiniciar, excluir.
    - Jornada completa do paciente: etapas com título, fase (captação…), responsável, quando acontece, ações e observações.
    - Edição liberada só com "senha do gestor".
  - **solicitacoes.html: Solicitações.**
    - Cadastro: nome do paciente, telefone/WhatsApp, dúvida, profissional referente, resolução/devolutiva.
    - Filtros: pendentes, resolvidas, todas; busca.
    - Notificações push configuráveis por profissional ("Avisar sobre").
  - **dashboard-rotinas.html: Rotinas da equipe.** Por pessoa: nome, cargo e itens com frequência (diária…).
- **Riscos:**
  - As solicitações guardam nome e telefone de pacientes, atrás de login.
  - O `ROLLBACK.md` publicado cita nomes de variáveis de ambiente (sem valores).

## 16. manual-marca-romulo
- **Cliente:** Instituto Mentalize
- **Domínios:** manualdamarca.institutomentalize.com.br, manualdamarca.drromulopires.com.br
- **Último deploy:** 2026-08-21
- **Tipo:** página estática única com cerca de 45 imagens (criativos, fardas, presentes, antes/depois da estrutura, logos)
- **Área:** Manual de marca
- **Página** (lida inteira): Quem somos; Propósito (Escuta que investiga, Ciência que explica, Discrição que acolhe); Público-alvo; Identidade visual; Nome e numerologia do nome; Regras de uso; Paleta de cores; Sistema tipográfico e escala; Como falamos (personalidade, exemplos, frases-chave, diretrizes de escrita); Feed e criativos; Aplicações (espaço físico antes/depois, personalizados, fardas).
- **Risco:** nenhum. Não tem login, mas o conteúdo é de marca.

## 17. planejamento-mentalize
- **Cliente:** Dr. Rômulo
- **Domínios:** planejamentos.drromulopires.com.br
- **Último deploy:** 2026-08-09
- **Tipo:** Next.js
- **Backend:** Supabase. É provavelmente o srby, porque o `supabase-browser.ts` é idêntico ao do comercial e o schema.sql do deploy usa o mesmo padrão jsonb por cliente.
- **Propósito:** planejamento estratégico da clínica, com planos, objetivos e ações.
- **Área:** Metas/BI (gestão estratégica)
- **Telas** (parcial):
  - `/`: lista de planos e painel de pendências.
  - Novo plano: tipos anual, semestral, trimestral, mensal, campanha ou pontual.
  - `/plano/[id]`: objetivos com status (não iniciado, em andamento, concluído, pausado, cancelado), prioridade (baixa a crítica), responsável (Cliente ou Operação), indicadores (atual × meta × unidade) e ações (pendente, em andamento, concluída, com prazo).
  - `/plano/[id]/objetivo/[objetivoId]`: detalhe do objetivo.
  - `/plano/[id]/reuniao`: pauta de reunião imprimível.
  - API: planos CRUD.
  - `lib/derivados.ts`: progresso calculado.
- **Risco:** baixo.

## 18. painel-metas-romulo
- **Cliente:** Dr. Rômulo (login renderizado como "Painel Comercial — Dr. Rômulo Pires")
- **Domínios:** metas.drromulopires.com.br e www
- **Último deploy:** 2026-08-09
- **Tipo:** Next.js
- **Backend:**
  - Supabase via PostgREST no servidor, logado como usuário da clínica com RLS por cliente_id. Lê consultas, vendas_servicos (como "Protocolos") e catalogos (preço por tipo de consulta).
  - **Vercel Blob** para config, metas, objetivos (com foto) e PDI.
  - Login da gestão por senha e links individuais das vendedoras `/v/<token>`.
- **Propósito:** metas e comissões/bonificação das vendedoras/consultoras.
- **Área:** Metas/BI, Comercial
- **Telas** (parcial):
  - `/`: dashboard com progresso da meta (mínima, ideal, superada), comissões por categoria com drill-down, ranking de vendedoras, simulador, barra de marcos e cards de níveis.
  - `/configuracoes`: metas do mês (herda do mês anterior), percentuais, metas extras, preços de consulta, vendedoras e PDI.
  - `/lancamentos`: lançamentos manuais.
  - `/v/[token]`: painel individual da vendedora com números, PDI e mural de objetivos (login opcional por senha).
  - API: lancamentos, login, metas, objetivos, objetivos/foto, pdi, precos, recarregar, v-login.
- **Regras de comissão (`comissoes.ts`):**
  - Duas categorias com meta própria: Consulta e Protocolos.
  - O nível do **time** é Superada, Ideal, Mínima ou nenhum, conforme o faturamento ou a quantidade de consultas.
  - Cada vendedora recebe o próprio faturamento × o percentual do nível atingido pelo time.
  - Metas extras em R$ por vendedora, independentes.
- **⚠️ Origem:** o `README.md` publicado fala em **"Painel de Metas — Dr. Kelso Passos"** e "réplica do painel da Clínica Pinhabel". É uma **cópia do painel do Kelso Passos** rebatizada para o Rômulo, com o README não atualizado.
- **Riscos:** o README publicado lista os **links/tokens de acesso individuais de vendedoras** (do contexto Kelso). Não copiei os valores, mas qualquer token exposto dá acesso ao painel individual.

## 19. mentalize-social
- **Cliente:** Dr. Rômulo
- **Domínios:** socialmedia.drromulopires.com.br
- **Último deploy:** 2026-08-09
- **Tipo:** Next.js
- **Backend:** Supabase, provavelmente o srby (mesmo cliente Supabase dos outros apps Next). Guarda peças, colunas, tags e config; há módulos `storage-social` e `storage-capas` para as capas.
- **Propósito:** kanban de produção de conteúdo das redes.
- **Área:** Social/conteúdo
- **Telas** (parcial):
  - `/`: board kanban com colunas (CRUD) e cards de peças.
    - Tipos de peça: estático, vídeo, reels, carrossel.
    - Etiquetas: feed, stories, campanha, urgente; tags com cor.
    - Modal do card, preview, visão de Reels e upload de criativos e capas, com ordenação.
  - `/login`.
  - API: colunas, pecas, tags, config.
- **Risco:** baixo.

## 20. metas-mentalize
- **Cliente:** Mentalize
- **Domínios:** só metas-mentalize.vercel.app (acessível publicamente)
- **Último deploy:** 2026-07-03
- **Tipo:** HTML estático e mais 2 xlsx publicados, um deles "Acompanhamento de Metas - Mentalize.xlsx", com conteúdo idêntico ao "modelo-metas-mentalize.xlsx"
- **Backend:** nenhum. Lê um xlsx enviado pelo usuário (SheetJS) e guarda no localStorage.
- **Propósito:** dashboard simples de atingimento de metas por pessoa e indicador.
- **Área:** Metas/BI
- **Tela** (lida inteira):
  - Seletor de mês.
  - Anel de média geral, metas batidas e pessoas com meta.
  - Card por pessoa: indicador, realizado × meta, % e status (≥100% ok, ≥70% atenção).
  - Importação de planilha (aba "Metas", com colunas Mês, Pessoa, Papel, Indicador, Unidade, Meta, Realizado).
- **Riscos:**
  - **Sem login.** O HTML embute `DEFAULT_DATA` com metas e realizado de faturamento por pessoa da equipe (dado financeiro interno).
  - Os xlsx são baixáveis publicamente.
- **Observação:** é a versão mais antiga, substituída pelo painel-metas-romulo.

---

## Cópias e variações (resumo)
- Pré-consulta e respostas da HD são cópias da do Rômulo (só o tema muda). O motor veio da pré-consulta da **Dra. Larissa**.
- O painel de operação e a precificação são ports do sistema **Pinhabel** (o mesmo padrão `Op.*` usado para a Dra. Mychelle).
- O painel central (BI adapter) foi baseado no **Painel Geral do Dr. Kelso Passos**.
- O painel-metas-romulo é cópia do **Painel de Metas Kelso Passos**/Pinhabel (README não atualizado).
- O romulo-estoque é legado, substituído por form-estoque-injetaveis da operação; os domínios já redirecionam.
- O site-romulo e o site-mentalize são sites irmãos com assets compartilhados.

## Riscos consolidados
1. **painel-atendimentos-mentalize:** dados de pacientes embutidos estaticamente no HTML do deploy (protegido só por senha única no middleware; deploys antigos guardam o snapshot).
2. **metas-mentalize:** sem login, com faturamento por pessoa embutido e xlsx públicos.
3. **painel-metas-romulo:** README público com tokens de acesso de vendedoras e referência a outro cliente (Kelso).
4. **precificacao-mentalize:** `_backups/` e docs internos publicados; chave anon no front.
5. **Todos os estáticos com Supabase srby:** chave anon no JS público. Toda a segregação entre clientes (Rômulo × Mychelle × outros) depende do RLS do banco compartilhado.
6. **Pré-consultas públicas:** gravam dados de saúde, CPF e anexos com a chave anon. Senhas únicas (não nominais) em respostas, POPs e painel central.
7. **romulo-estoque:** HTML de 270 KB, possivelmente com dados embutidos (não verificado); deveria ser desativado.

## Funcionalidades por área

| Área | Projetos | Principais funcionalidades |
|---|---|---|
| Operação/agenda | painel-operacao-romulo | Agendamento de consulta (reserva, pagamento split, NF), cadastro de paciente com deduplicação, registro de sessões, cirurgias (status e hospital), auditoria, guia de uso, cadastros auxiliares |
| Financeiro | painel-operacao-romulo, mentalize-painel-central | Entradas (quitação de serviços em aberto, multi-forma), saídas (competência, vencimento, beneficiário, categoria e subcategoria), despesas fixas recorrentes com geração de pendentes, contas a receber e saldo por serviço, resumo financeiro, faturamento vs despesas |
| Estoque | painel-operacao-romulo, precificacao-mentalize (/estoque), romulo-estoque (legado) | Estoque de injetáveis por lote (medicamento → nome comercial → apresentação → laboratório; suplementos/pools; insumos), validade, estoque mínimo, perdas, descartes e ajustes, baixa por aplicação, temperatura da geladeira, consumo e custo por paciente, estoque simples de produtos |
| Comercial/CRM | painel-operacao-romulo (orçamentos, vendas), mentalize-comercial, mentalize-painel-central (funil CRM) | Orçamentos de acompanhamento/protocolo (aberto, fechado, perdido), venda de produto e protocolo, devolutivas de conversas via webhook Kommo, gargalos, scripts, reunião comercial, push, funil de leads |
| Metas/BI | mentalize-painel-central, painel-metas-romulo, metas-mentalize, painel-atendimentos-mentalize, planejamento-mentalize | Dashboards de agendamentos, fechamentos, financeiro, CRM, orgânico e visão geral; metas e comissão em 3 níveis por categoria com painel da vendedora e PDI; metas por pessoa via xlsx; painel de atendimentos; planejamento estratégico (planos, objetivos, ações, indicadores, pauta de reunião) |
| Precificação | precificacao-mentalize | Custos de estrutura e capacidade por minuto, pessoas, farmácia e insumos, serviços por tempo de profissional, protocolos e programas com custo em cascata, impostos, maquinetas, comissões, markup e margem, simulador, propostas, simulador de faturamento |
| Contratos/assinatura | contratos-dr-romulo | Templates versionados com cláusulas e placeholders, valor por extenso, emissão de contrato por paciente, DOCX/PDF, envio e webhook ZapSign, dashboard |
| Pré-consulta/anamnese | preconsulta-romulo, respostas-preconsulta-romulo, preconsulta-mentalizehd, respostaspreconsulta-mentalizehd | Questionário público em wizard (dados pessoais, CPF, histórico psiquiátrico, medicações, sono, sintomas, substâncias, anexos), rascunho local, aviso LGPD; caixa de respostas com busca, lida/não lida, anexos assinados, exclusão e editor de perguntas |
| POPs/rotinas | poperotinas-mentalize | Checklists por área, jornada do paciente por etapas, rotinas por pessoa, central de solicitações e dúvidas de pacientes com push |
| Social/conteúdo | mentalize-social, mentalize-painel-central (orgânico IG) | Kanban de peças (reels, carrossel, estático, vídeo), tags, upload de criativos e capas; métricas orgânicas do Instagram |
| Manual de marca | manual-marca-romulo | Propósito, público, identidade visual, paleta, tipografia, tom de voz, aplicações, fardas, personalizados |
| Site/LP | site-mentalize, site-romulo, mentalize-hd | Sites institucionais (Instituto, médico, unidade HD de Jataí) com CTAs de WhatsApp, FAQ, estrutura e mapa |
| Calculadora/simulador | precificacao-mentalize, painel-metas-romulo | Simulador de preço e de faturamento; simulador de comissão. O link "Cálculo de bonificações" (calculobonificacoes.institutomentalize.com.br) aparece no menu, mas não está nesta lista |

**Cobertura:** os 20 projetos foram mapeados. Telas lidas inteiras: todos os estáticos com domínio público. Lidos parcialmente (atrás de login ou só pela ferramenta): painel-atendimentos-mentalize, romulo-estoque (arquivo próprio) e as telas internas dos 5 apps Next (contratos, comercial, planejamento, metas, social).
