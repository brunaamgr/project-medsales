# Mapeamento Vercel: grupo dandara-larissa

Clientes: **Dra. Dandara Ruana** (pediatra; domínio `dradandararuana.com.br`) e **Dra. Larissa Bianca** (nutróloga / medicina de estilo de vida, Petrolina; domínio `dralarissabianca.com`).
Team: `team_ZN3AXBTYQYh8bxRNqcl744Hd`. Todos os 18 projetos foram lidos. Nenhum tem repositório Git ligado: todos são deploys via CLI, com árvore de arquivos disponível.

**Método e cobertura.** Usei `get_project`, `list_deployments` (production/READY), `list_deployment_files` e `get_deployment_file_contents`. A ferramenta corta cada arquivo em cerca de 2 KB. Por isso, as telas estáticas foram baixadas inteiras por GET público no domínio próprio (sem cookie, sem login, sem /api) e analisadas com extração de títulos, labels, botões e nomes de tabelas Supabase. Os temporários já foram apagados.
- "lida inteira": o HTML/JS da tela foi baixado e analisado inteiro (extração automática).
- "parcial": só o cabeçalho de cerca de 2 KB via ferramenta, mais a árvore de arquivos. É o caso de apps Next renderizados no servidor atrás de login e do site da Larissa, cujo domínio não aponta para a Vercel.
- Arquivos de dados (JSON de perguntas/medicamentos) não foram baixados.

Backend comum: **Supabase `srby` (compartilhado, projeto srbyokhmxirwxghbwauu)** em todos os projetos com dados, com separação por `cliente_id` e RLS (`meu_cliente_id()`). Nenhum usa o Supabase `xgyv` (Pinhabel). Os comentários do código registram a migração anterior de Apps Script/Google Sheets para Supabase.

---

## DRA. DANDARA RUANA

### 1. precificacao-dandara
- **Domínios:** precificacao.dradandararuana.com.br, precificacao-dandara.vercel.app
- **Último deploy:** 2026-11-18 (dpl_2mh6GuCytSbVLYGo97KoKNc7NaJR). **Tipo:** HTML/JS estático, PWA (manifest), sem build.
- **Backend:** Supabase srby, tabela `precificacao_estado` (blob JSON do estado por cliente_id + RLS), com localStorage como cache (`precificacao.v4`). Lê também as tabelas de Estoque `operacao_medicamento_lotes`, `operacao_suplemento_lotes`, `operacao_insumo_lotes` e `operacao_protocolos`. Embute a tela de Estoque por iframe (mesma origem).
- **Propósito:** calculadora de custos e preço de serviços, protocolos e produtos da clínica. **Área:** Precificação (com Estoque).
- **Telas/arquivos:**
  - `index.html` (lida inteira): shell e login Supabase (botão Entrar).
  - `app.js` (lida inteira, cerca de 500 KB): navegação por abas. Telas encontradas:
    - Cadastros: Operacional/Profissionais (cargo, área, salário, encargos, benefícios, horas/mês), Custos indiretos (estrutura editável: aluguel, condomínio, IPTU, energia etc. e capacidade com salas, dias/mês, horas/dia, % ocupação), Variáveis (maquininhas com débito, crédito à vista e faixas de parcelas com taxa; impostos; outros), Produtos e Insumos, Medicamentos (dosagens, embalagem), Princípios ativos, Fórmulas compostas ("pools"), Componentes, Farmácia (custo de produtos), Ativos do atendimento.
    - Serviços: Consultas, Procedimentos, Protocolos, Acompanhamentos (tipos de serviço: Consulta, Protocolo, Procedimento, Exame, Retorno, Pacote; sem Cirurgia).
    - Precificação / Serviços precificados: margem desejada, margem mínima, imposto sobre comissão, "precificação final" (preço de tabela) e flag "considera na precificação?".
    - Simulador e "Simular venda do produto" / Venda de produto.
    - Propostas / Apresentações: proposta com "condição da proposta" e "Como paga".
    - Estoque Injetáveis (aba "controle", via iframe e tabelas de lotes).
  - `calc.js` (lida inteira): motor puro de cálculo. Funções: custo/minuto da estrutura (custos fixos ÷ minutos faturáveis = salas × dias × horas × 60 × ocupação), custo/minuto do profissional, custo mensal de ativos, custo indireto por minuto, custo direto de protocolo e de programa, custo de linha de produto (custo da embalagem ÷ quantidade), comissões e gratificações por profissional/área/categoria, pagamento por produção, percentuais variáveis (taxa de maquininha, impostos) e `precificar` (breakdown de custo para preço com margem).
  - `store.js` (lida inteira): estado padrão (listas de custos, categorias de produto Injetáveis, Preenchedores, Descartáveis, Medicamentos, Antissépticos, Materiais) e persistência local.
  - `rascunhos.js` (lida inteira): "Acompanhamentos (rascunhos)", área própria da médica para simular pacotes antes de precificar. Campos: título, duração, itens inclusos (livres ou do cadastro, com preço/custo), "quanto eu cobraria", anotações. Aceita colar texto em várias linhas como sub-itens.
  - `styles.css`, `manifest.webmanifest`, ícones.
- **Cópia/variação:** molde comum de precificação da agência (comentário cita "mesmo projeto/molde do calc_estado"), adaptado para Dandara (sem Cirurgia).
- **Riscos:** chave anon/publishable do Supabase no JS (pública por design; segurança depende de RLS). Login obrigatório por Supabase Auth.

### 2. social-dandara
- **Domínios:** socialmedia.dradandararuana.com.br, social-dandara.vercel.app
- **Último deploy:** 2026-10-26 (dpl_i3PZaLAhD66Ro4oTcYkNsmC5Ab7y). **Tipo:** Next.js (App Router, Tailwind, vitest).
- **Backend:** Supabase (URL/chave via env `NEXT_PUBLIC_SUPABASE_*`, padrão do srby) com tabelas `social_pecas` (documento jsonb + coluna_id), `social_colunas`, `social_config`, `social_tags`, e Storage de capas/criativos. Middleware (`proxy.ts`) exige sessão Supabase Auth e redireciona para /login; RLS por `meu_cliente_id()`, "mesmo padrão do painel-metas".
- **Propósito:** quadro de produção e aprovação de conteúdo do Instagram. **Área:** Social/conteúdo.
- **Telas/arquivos** (parcial: app atrás de login, lido pelos cabeçalhos dos fontes):
  - `/login`: login Supabase.
  - `/` (app-social.tsx), com abas:
    - **Board (kanban):** colunas reordenáveis (título, ordem, é feed, rótulo de ação, escopo, visível ao cliente). Cards de peça com tipo Estático/Vídeo/Reels/Carrossel, etiquetas Feed/Stories/Campanha/Urgente, tags com cor, modal do card (card-modal), escolha de linhas.
    - **Reels:** roteiro (lib/roteiro).
    - **Personas.**
  - Busca, barra de tags, upload de criativos e capas, calendário (lib/calendario), toasts.
  - API: `/api/pecas` (GET lista; POST cria por coluna+título ou upsert do documento inteiro), `/api/pecas/[id]`, `/api/colunas`, `/api/colunas/[id]`, `/api/tags`, `/api/tags/[id]`, `/api/config`.
- **Cópia/variação:** painel social padrão da agência; colunas com flag "visível ao cliente" (aprovação pelo cliente).
- **Riscos:** baixo (login + RLS).

### 3. respostas-preconsulta-dandara
- **Domínios:** respostaspreconsulta.dradandararuana.com.br, respostas-preconsulta-dandara.vercel.app
- **Último deploy:** 2026-10-26 (dpl_DRGJLnrGexqLgrwZEparhrdwv2mf). **Tipo:** HTML estático + supabase-js (CDN).
- **Backend:** Supabase srby: `preconsulta_respostas`, `preconsulta_config`, Storage (arquivos enviados).
- **Propósito:** equipe lê as respostas do questionário pré-consulta e edita as perguntas. **Área:** Pré-consulta/anamnese.
- **Telas** (`index.html`, lida inteira):
  - Login (Supabase Auth, olho de senha `shared/password-toggle.js`).
  - Lista de respostas (Atualizar), detalhe da resposta, marcar como não lida, **Baixar PDF**, excluir resposta (com confirmação).
  - **Editar perguntas:** editor do formulário (+ adicionar pergunta, desfazer tudo, salvar alterações) que grava em `preconsulta_config`.
- **Cópia/variação:** cópia do painel "respostaspreanamnese" da Dra. Mychelle, trocando a identidade (lilás #A67CC1). Idêntico ao de Larissa.
- **Riscos:** dados de pacientes ficam no banco compartilhado, com acesso por login. Chave anon no front.

### 4. operacao-dandara
- **Domínios:** operacao.dradandararuana.com.br, operacao-dandara.vercel.app
- **Último deploy:** 2026-10-25 (dpl_DzHn6tWXwSGE2mv1JS2iKHJ5gqyy). **Tipo:** HTML estático multi-página + supabase-js (CDN).
- **Backend:** Supabase srby, lib `shared/operacao.js` v4 (substitui Apps Script). Tabelas: `cadastro_pacientes`, `consultas`, `operacao_orcamentos`, `operacao_entradas`, `operacao_saidas`, `despesas_fixas`, `beneficiarios`, `operacao_fechamentos`, `operacao_saldo_servicos`, `operacao_laboratorio`, `operacao_venda_produtos`, `operacao_agenda_procedimentos`, `fechamento_cirurgia`, `vendas_servicos` (alimenta metas/comissões do painel-metas), `catalogos`, `catalogo_categorias_despesa`, `catalogo_subcategorias_despesa`, `operacao_config`, `operacao_configuracoes`, `operacao_auditoria`.
- **Propósito:** painel operacional e financeiro da clínica (agenda, orçamentos, caixa). **Área:** Operação/agenda + Financeiro.
- **Perfis:** login com conta única da clínica e seleção do nome da operadora. Cada operadora tem senha e pode ser "Administradora" ou ter telas permitidas (⚙). Telas mostram "Acesso restrito". O nome da operadora vai no campo `operador` de cada escrita, e o mapa operadora→consultora é usado nas comissões. Há auditoria.
- **Telas (todas lidas inteiras):**
  - `index.html`: hub "Gestão Operacional" com cards (Agendamentos, Orçamentos, Acompanhamentos "em breve", Entradas, Saídas, Painel Central, Respostas Pré-consulta, Resumo Financeiro, Manual).
    - **Configurações:** listas editáveis (Operadoras, Acompanhamentos, Protocolos, Procedimentos, Cirurgias, Tipos de consulta, Tipos de atendimento, Exames Lab, Locais Lab, Profissionais, Produtos, Formas de pagamento). Também categorias/subcategorias de despesa e **Regras financeiras** (dia de corte do cartão: compra até o dia X cai na fatura do mês; a competência é sempre o mês da compra). Tipos de consulta alimentam a tela de preços do painel de metas.
  - `form-nova-consulta.html` (Agendamentos): paciente (autocomplete fuzzy, ou cadastrar nova), data do agendamento/consulta, tipo de agendamento, tipo de atendimento, procedimento, acompanhamento vinculado, reserva de pagamento, NF + status NF, valor pago, formas de pagamento (múltiplas).
  - `form-orcamento.html`: paciente, tipo de orçamento, tipo de atendimento, tempo previsto (meses), nº de sessões, data, valor, status (Em aberto / Fechado com formas de pagamento / Perdido), observações. O fechamento de protocolo grava em `vendas_servicos`.
  - `form-orcamentos-abertos.html`: lista filtrável Em aberto / Fechados / Perdidos / Cancelados, com busca.
  - `form-entradas.html`: recebimento vinculado a "serviços a quitar" da paciente, data, NF, formas de pagamento com parcelas; cadastro de serviço vinculado.
  - `form-saidas.html`: despesa a partir de despesa fixa cadastrada, beneficiário (combobox), competência, data de pagamento, vencimento opcional, categoria/subcategoria (`catalogo-despesas.js`: Pessoas/folha, Impostos etc.), valor, forma de pagamento, parcelas, "cai na fatura deste mês?".
  - `form-despesas-fixas.html`: cadastro de despesas fixas (beneficiário, valor previsto, categoria/sub, forma, recorrência, dia do mês).
  - `form-historico-entradas.html`: busca e filtros (tipo, forma de pagamento), visões Fechamentos e Fluxo de caixa; editar/excluir.
  - `form-historico-saidas.html`: filtros (forma, status), visões Fluxo de caixa e Competência.
  - `form-laboratorio.html`: registrar exame (paciente, local, exame, tipo de atendimento, situação, data de coleta/emissão). `form-historico-laboratorio.html`: lista com busca.
  - `form-venda-produto.html`: venda de produto (paciente, produto, data, valor, formas de pagamento).
  - `form-dashboard.html` (Painel Central): visão por tipo (Consultas, Acompanhamentos, Protocolos, Cirurgias, Produtos, Avulsos, Todos), filtros por status/tipo/paciente, ficha completa da paciente, alerta de **excesso de pagamento**, **reconciliar fechamentos**, alternância Financeiro.
  - `form-resumo-financeiro.html`: entradas × saídas do período, total, lucro, margem, visões Faturamento × Fluxo de caixa, listas e busca.
  - `form-manual.html`: manual operacional (login, agendar, fechamento na hora / "vai pensar" / decide depois, agenda, exames, entradas, saídas, históricos, nova paciente, engrenagem, FAQ).
  - Shared: `operacao.js`, `catalogo-despesas.js`, `beneficiario-combobox.js`, `searchable-select.js`, `date-picker`, `date-filter`, `month-filter`, `edit-modal.js`, fontes locais.
- **Cópia/variação:** mesmo molde "OPERACAO.JS v4" da agência, idêntico na base ao operacao-larissa (ver diferenças lá).
- **Riscos:** chave anon no front; senhas por operadora tratadas no app (o comentário do acompanhamento diz que o SHA-256 de senha por operadora "morreu" lá, mas aqui ainda há "senha da operadora"); dados de pacientes no banco compartilhado.

### 5. acessos-dandara
- **Domínios:** acessos.dradandararuana.com.br, acessos-dandara.vercel.app
- **Último deploy:** 2026-10-21 (dpl_9jHW5DDN7tM1ds4unobr8rfJXMZ7). **Tipo:** HTML estático (1 página).
- **Backend:** nenhum.
- **Propósito:** hub de links "Gestão Operacional" para as ferramentas da clínica. **Área:** Outro (portal/hub).
- **Telas** (`index.html`, lida inteira): cards para Questionário Pré-consulta (copiar link para enviar à família), Respostas do Questionário, Scripts, Precificação, LP Acompanhamento e Social Media.
- **Riscos:** sem login, mas expõe apenas links (os destinos têm login, exceto o questionário e a LP, que são públicos).

### 6. lp-acompanhamento-dandara
- **Domínios:** lpacompanhamentos.dradandararuana.com.br, lp-acompanhamento-dandara.vercel.app
- **Último deploy:** 2026-10-21 (dpl_DWbi1yvZTMjyMJwzFSg2ZJDswcam). **Tipo:** HTML estático (1 página, tipografia escalável para TV/tablet).
- **Backend:** nenhum.
- **Propósito:** página do plano de acompanhamento infantil de 12 meses, para apresentar no consultório. **Área:** Site/LP (Comercial).
- **Telas** (`index.html`, lida inteira):
  - Seções: desenvolvimento infantil; três frentes (consultas médicas, acompanhamento multidisciplinar, primeiros testes e protocolos imunoterápicos); equipe parceira (fisioterapeuta infantil, consultora de amamentação, fonoaudióloga, nutricionista).
  - Linha do tempo de marcos: gestação/pré-natal pediátrico, 7 dias, 15 dias, 30 dias, mensal até 12 meses.
  - "O primeiro ano, em números".
- **Riscos:** nenhum.

### 7. preconsulta-dandara
- **Domínios:** preconsulta.dradandararuana.com.br, preconsulta-dandara.vercel.app
- **Último deploy:** 2026-10-21 (dpl_4NUR77Gd5geoSv1Y7uyaDfEzej52). **Tipo:** HTML estático + JS.
- **Backend:** Supabase srby: perguntas via função pública `preconsulta_config_dandara()` (fallback para `perguntas-padrao.json`); grava em `preconsulta_respostas` com CLIENTE_ID fixo; upload de arquivos no Storage.
- **Propósito:** questionário pré-consulta preenchido pela família (pediatria). **Área:** Pré-consulta/anamnese.
- **Telas:**
  - `index.html` (lida inteira): formulário em etapas (Continuar/Voltar), retomada de rascunho ("Continuar preenchendo"/"Começar do zero") e tela de sucesso.
  - `shared/form-render.js` (lida inteira): renderizador dinâmico. Tipos text, select, textarea, data, tel, arquivos (upload), checkbox com opções exclusivas, radio, condicionais (campo condicional escondido não é enviado), checkbox obrigatório.
  - `perguntas-padrao.json` (só o cabeçalho): etapa "Sobre a criança e você" (responsável, parentesco, nome e nascimento da criança...).
- **Cópia/variação:** base do pré-consulta da Dra. Mychelle, com tipos novos.
- **Riscos:** formulário público sem login, por design. Envia dados de pacientes e arquivos para o banco compartilhado via chave anon; a proteção depende de RLS/insert-only.

### 8. scripts-dandara
- **Domínios:** scripts.dradandararuana.com.br, scripts-dandara.vercel.app
- **Último deploy:** 2026-10-21 (dpl_DkBY5JqZjr8Z8eZ3kyip627EqJ23). **Tipo:** HTML estático + supabase-js (sem build).
- **Backend:** Supabase srby: `scripts_profissionais`, `scripts_categorias`, `scripts_videos` (migrado da planilha "Scripts Comercial"/Apps Script). Login obrigatório (conta única).
- **Propósito:** biblioteca de scripts de WhatsApp e cadências do comercial. **Área:** Scripts de venda (Comercial/CRM).
- **Telas** (`index.html` + `app.js`, lidas inteiras):
  - Login.
  - "Scripts e Cadências" com filtro por profissional e tipo de consulta, e abas Scripts / Vídeos para Cadência.
  - Categorias (blocos, ex.: Contato Inicial) e mensagens (objetivo, mensagem, "quando dar preferência", pré-visualização). "Personalizar antes de copiar" troca variáveis; botão Copiar.
  - Profissionais (cada um com seus scripts e tipos de consulta).
  - Vídeos (assunto, link, sugestão de uso, categorias).
- **Cópia/variação:** idêntico ao scripts-larissa (troca a marca).
- **Riscos:** baixo.

### 9. acompanhamento-dandara
- **Domínios:** acompanhamentos.dradandararuana.com.br, acompanhamento-dandara.vercel.app
- **Último deploy:** 2026-10-12 (dpl_7vtxfVrEruywrgHcZyuxnxNfnmV9). **Tipo:** HTML estático multi-página, PWA (manifest).
- **Backend:** Supabase srby (v3): `acomp_doencas`, `acomp_modelos_plano`, `acomp_programas`, `acomp_checkins`, `acomp_crises`, `acomp_eventos`, `acomp_planos`, `acomp_anamnese_clinico`, `acomp_anamnese_paciente`, `acomp_consultas`, `acomp_anotacoes`, `cadastro_pacientes`, `operacao_config` (lista de operadoras compartilhada com a Operação). A página da paciente usa a Edge Function `acomp-paciente-dandara`, autenticada por token 40-hex do programa, com 5 ações: getPaciente, completarAnamnesePaciente, registrarCheckinDiario, registrarCrise, registrarEvento.
- **Propósito:** programa de acompanhamento com diário da paciente (check-in, crises, eventos) e painel da equipe. **Área:** Acompanhamento de paciente.
- **Telas (todas lidas inteiras):**
  - `index.html`: login (conta da clínica + nome da operadora) e lista de "Programas ativos".
  - `form-novo-programa.html`: novo programa com dados cadastrais e anamnese clínica estruturada: histórico da doença (tempo de convívio, episódios em 12 meses, cultura e resultado), queixas, tratamentos tentados, saúde geral/predisponentes, estilo de vida (estresse, sono, atividade física 0-10, açúcar, álcool, água), hábitos íntimos, vida sexual, ciclo menstrual.
    - Plano inicial: medicações, suplementos, orientações, próximas consultas e tecnologias. Pode salvar ou usar um modelo.
    - Gera o **link da paciente** (copiar).
  - `programa.html`: ficha do programa com linha do tempo, crises, plano da paciente, anotações clínicas privadas, anamnese, consultas (nova consulta: data, profissional, evolução) e **Gerar PDF**.
  - `p.html` ("Meu diário"): app da paciente via link com token, abas Hoje (check-in de sintomas), Crise, Eventos e Progresso, mais "Meu plano".
  - `config.html`: tipos de acompanhamento (doenças) com sintomas do check-in, gatilhos de crise, eventos pontuais, predisponentes, tratamentos prévios e blocos extras. Também Operadores (senha pessoal) e **Exportar dados para análise** (gerar planilha analítica).
  - `config-visual.html`: editor visual de anamnese e tela da paciente (queixas, tratamentos, predisposições, seções customizadas, sintomas, gatilhos).
  - Shared: `acompanhamento.js`, `acompanhamento.css`, `form-style.css`, `password-toggle.js`.
- **Cópia/variação:** **conteúdo herdado de outro cliente.** O template é de infecção ginecológica/urinária recorrente (candidíase, vaginose, ITU, hábitos íntimos, vida sexual, ciclo menstrual; botão "Excluir infecção"), com uma menção à "Dra. Mychelle", embora a Dra. Dandara seja pediatra. É o molde do acompanhamento da Dra. Mychelle com troca de marca. Parece não adaptado ao público infantil, e o hub de Operação marca "Acompanhamentos: em breve".
- **Riscos:**
  - App da paciente acessível só por link com token (sem senha): quem tiver o link vê e registra dados de saúde.
  - Chave anon no front da equipe.
  - Possíveis dados de pacientes no banco compartilhado.

### 10. manual-dandara
- **Domínios:** manualdemarca.dradandararuana.com.br, manual-dandara.vercel.app
- **Último deploy:** 2026-10-12 (dpl_8EZhWCGJvmBrN8jsHm68m9npUWte). **Tipo:** HTML estático (1 página + imagem de identidade visual).
- **Backend:** nenhum.
- **Propósito:** manual de marca e posicionamento. **Área:** Manual de marca.
- **Telas** (`index.html`, lida inteira):
  - Quem somos, propósito, arquitetura dos serviços, jornada do paciente e entregas por jornada.
  - Público-alvo (demografia, psicografia, valores, dores, medos, frustrações, desejos, crenças, gatilhos, perguntas) e "quatro fases emocionais da mãe".
  - Paleta e proporção no feed, combinações texto/fundo, tipografia (Cocomat Pro + The Seasons) e hierarquia.
  - Tom de voz: personalidade, frases-chave, vocabulário, respostas às objeções, diretrizes de escrita (faça/evite) e linguagem visual.
- **Riscos:** nenhum.

---

## DRA. LARISSA BIANCA

### 11. acompanhamento-larissa
- **Domínios:** acompanhamentos.dralarissabianca.com, acompanhamento-larissa.vercel.app
- **Último deploy:** 2026-11-20 (dpl_Hbc7fKpgs1KGkcBRyMyNXzHXgjj9). É o projeto mais ativo (91 deploys de produção READY entre os últimos 100 do grupo). **Tipo:** Next.js (App Router, TypeScript, vitest, PWA com service worker), cerca de 458 arquivos.
- **Backend:**
  - Supabase srby com tabelas `nutri_*` (ex.: `nutri_pacientes`, `nutri_exames`), RPC `nutri_meu_papel` (papel equipe/paciente/null por clínica), `CLINICA_ID` fixo em `lib/clinica.ts`.
  - Edge Functions: `nutri-usuarios`, `nutri-lembretes`, `nutri-enviar-codigo`, `nutri-resumos`, agendadas por pg_cron.
  - **Anthropic Claude API** (edge `_compartilhado/claude.ts`: leitura de PDF/foto de exame com saída estruturada de marcadores).
  - **Resend** (e-mail: códigos, resumos), **Web Push VAPID** (lembretes) e link de WhatsApp da clínica.
- **Propósito:** prontuário/acompanhamento nutrológico com app da paciente. **Área:** Acompanhamento de paciente (+ Pré-consulta/anamnese, prescrição).
- **Perfis:** equipe (cada pessoa com e-mail próprio, nome da conta = autora das anotações) e paciente (convite `/paciente/entrar?c=`, definir senha, código por e-mail, sessão expira após 10 dias). Rotas `/painel/*` só para equipe e `/paciente/*` só para paciente.
- **Telas** (parcial: SSR atrás de login, lidas pelos nomes de arquivo e cabeçalhos dos fontes):
  - `/entrar`: login único de equipe e paciente.
  - `/painel`: início com agenda/próximos horários, quadro "sem check-in", quadro de exames, comemorações/prazos, busca de paciente.
  - `/painel/pacientes`, `/pacientes/nova` (cadastro), `/pacientes/[id]`: ficha com abas Anamnese, Consultas, Evolução (gráficos, queixas, adesão, tempo de uso), Exames (tabela de marcadores, gráfico por marcador), Fotos e Respostas (histórico de formulários). Inclui linha do tempo, plano da paciente (itens, passos com prazo), observações, cartão-convite e botão WhatsApp.
  - `/painel/pacientes/[id]/consulta/nova`: nova consulta/atendimento (planos, listas, retorno, rascunho, salvar como modelo), **receituário** (editor de receita, posologia, base `medicamentos.json`, PDF com logo) e PDF da consulta.
  - `/painel/exames/[id]`: tela do exame (leitura automática por IA, corrigir valor).
  - `/painel/modelos`: modelos de plano/formulário.
  - `/painel/configuracoes`: protocolos, catálogo, anamneses e formulários (editor de seções/perguntas, prévia no celular), usuários, mensagens às pacientes, queixas padrão, molde de agenda, config do receituário, unidade.
  - `/painel/quem-sou`.
  - `/paciente` (app): boas-vindas, "hoje" (rotinas, itens do plano), anel da semana, registrar medidas, fotos, enviar arquivo, ativar lembretes push.
  - `/paciente/anamnese`, `/paciente/evolucao` (gráficos), `/paciente/exames`, `/paciente/consulta`, `/paciente/definir-senha`, `/paciente/entrar`.
- **Cópia/variação:** projeto-molde. Tem `CLONAR-PARA-OUTRO-CLIENTE.md`: cada cliente com pasta, Vercel e funções Supabase próprias (sufixo), banco único srby separado por `cliente_id`/RLS. A Larissa é o primeiro cliente deste molde "nutri".
- **Riscos:**
  - O deploy CLI subiu arquivos internos (`.claude/settings.local.json`, `supabase/.temp/linked-project.json`, `.env.example` com URL e chave publishable, `AGENTS.md`). Em Next só `public/` é servido, então não parecem expostos na web.
  - Dados de saúde enviados à API da Anthropic (o código diz não logar conteúdo).
  - Fotos e exames de pacientes no Storage compartilhado.

### 12. operacao-larissa
- **Domínios:** operacao.dralarissabianca.com, operacao-larissa-sigma.vercel.app
- **Último deploy:** 2026-11-03 (dpl_7yka5gTYxJsx2hRZRmTg1WpRL1F2). **Tipo:** HTML estático multi-página + supabase-js.
- **Backend:** Supabase srby, com as mesmas tabelas do operacao-dandara mais `nutri_pacientes` e `nutri_exames` (integração com o acompanhamento), `operacao_exames_devolutivas`, `preconsulta_config` e `preconsulta_respostas`. Envio de devolutiva por link de WhatsApp.
- **Propósito:** painel operacional e financeiro. **Área:** Operação/agenda + Financeiro.
- **Telas (lidas inteiras).** Mesmas de Dandara (index/hub + Configurações, Agendamentos, Orçamentos, Orçamentos em aberto, Entradas, Saídas, Despesas fixas, Históricos de entradas e saídas, Painel Central, Resumo Financeiro, Manual), **com as diferenças:**
  - `form-nova-consulta.html`: horário de **início, tempo e término**, **Particular ou Convênio** e qual convênio.
  - `form-guias.html` (novo), **Assinatura de guias**: pacientes de convênio com filtros Pendentes/Assinadas/Não assinadas/Todas e "marcar como não assinada" com motivo (tabela `consultas`).
  - `form-laboratorio.html` mudou para **Exames das pacientes**: exames enviados na pré-consulta e no acompanhamento, filtros Pendentes/Com devolutiva/Todos, devolutiva (texto + nota interna "só para a Dra."), "Salvar e enviar no WhatsApp". Não há histórico de laboratório separado.
  - `shared/fluxo-caixa.js` (novo): regra de caixa. Pix, boleto, dinheiro e débito caem no dia; crédito cai parcela a parcela a partir de 30 dias; a antecipação cai no dia e abate as parcelas futuras. É usado no Resumo Financeiro e no Histórico de Entradas.
  - `shared/nova-paciente.js` (novo): cadastro completo de nova paciente (6 dados) gravado como ficha em `nutri_pacientes` (Painel de Acompanhamento), não em `cadastro_pacientes`.
  - Sem Venda de Produto, Cirurgias e Produtos. O Painel Central mostra Consultas, Acompanhamentos, Protocolos e Avulsos.
- **Cópia/variação:** mesmo molde v4 de operacao-dandara, evoluído (convênio, guias, devolutiva de exames, fluxo de caixa, integração com o acompanhamento nutri).
- **Riscos:** iguais aos de operacao-dandara.

### 13. respostas-preconsulta-larissa
- **Domínios:** respostaspreconsulta.dralarissabianca.com e .com.br, respostas-preconsulta-larissa.vercel.app
- **Último deploy:** 2026-10-25 (dpl_CUaBbUqYg5ekzwdMeM6AuGNzgBZ1). **Tipo:** HTML estático + supabase-js.
- **Backend:** Supabase srby: `preconsulta_respostas`, `preconsulta_config`.
- **Propósito/telas** (`index.html`, lida inteira): idêntico a respostas-preconsulta-dandara (login, lista, detalhe, não lida, Baixar PDF, excluir, editor de perguntas). **Área:** Pré-consulta/anamnese.
- **Cópia/variação:** cópia do painel da Dra. Mychelle com identidade da Larissa.
- **Riscos:** iguais aos do equivalente da Dandara.

### 14. site-larissa
- **Domínios configurados:** dralarissabianca.com, www.dralarissabianca.com, novosite.dralarissabianca.com, site-larissa-beryl.vercel.app
- **Último deploy:** 2026-10-25 (dpl_8jihmY64h8Lw81Umgsj1XbyZTMXa). **Tipo:** HTML estático (1 página + imagens, robots.txt, sitemap.xml).
- **Backend:** nenhum (link de WhatsApp; JSON-LD Physician).
- **Propósito:** site institucional novo ("Nutrologia e Medicina de Estilo de Vida", Método Mente Magra, Petrolina). **Área:** Site/LP.
- **Telas:** `index.html` (parcial: só o cabeçalho via ferramenta, com title, meta e JSON-LD de médica nutróloga). **Os domínios próprios não servem este deploy:** dralarissabianca.com e www respondem por outro host (servidor "hcdn", um SPA antigo "Dra. Larissa | Nutróloga" com GTM), e novosite.* não resolveu. Ou seja, o site da Vercel parece **não estar publicado** no domínio.
- **Riscos:** nenhum (não verifiquei o conteúdo completo).

### 15. manual-marca-larissa
- **Domínios:** manualdemarca.dralarissabianca.com, manual-marca-larissa.vercel.app
- **Último deploy:** 2026-10-25 (dpl_9jz5uvy8Z9SRWwq6wtJu3BeyfUov). **Tipo:** HTML estático + pasta `downloads/` (logos SVG/PNG em variações e `marca-dra-larissa-bianca.zip`) e imagens de brindes/posts.
- **Propósito:** manual de identidade visual. **Área:** Manual de marca.
- **Telas** (`index.html`, lida inteira):
  - Evolução da marca, identidade visual, variações de cor, pacote para download.
  - Regras de uso (área de respiro, tamanho mínimo, pode/não pode).
  - Paleta (Off-white, Marrom Larissa, Marrom-café, Bege dourado, Preto) com proporção de uso.
  - Tipografia e escala, linguagem visual e diretrizes fotográficas, exemplos de uso, brindes e materiais físicos, boas práticas.
- **Diferença do manual da Dandara:** focado em identidade visual. Não tem público-alvo nem tom de voz.
- **Riscos:** nenhum (noindex).

### 16. links-larissa
- **Domínios:** links.dralarissabianca.com, links-larissa.vercel.app
- **Último deploy:** 2026-10-24 (dpl_YJgdHdF7iJAyD1kddKsDgreM3ayK). **Tipo:** HTML estático (PWA manifest).
- **Propósito:** link-na-bio com chamada ("Emagrecer não é força de vontade. É método."), marcar consulta, resultados (fotos antes/depois `resultado-1..4.jpg`) e "Onde atendemos". **Área:** Site/LP (Social).
- **Telas:** `index.html` (lida inteira).
- **Riscos:** fotos de resultados de pacientes publicadas (presumo que com consentimento; vale confirmar).

### 17. scripts-larissa
- **Domínios:** scripts.dralarissabianca.com, scripts-larissa.vercel.app
- **Último deploy:** 2026-10-24 (dpl_6ftf4phjtjm8wskT3x663m62cCgZ). **Tipo:** HTML estático + supabase-js.
- **Backend:** Supabase srby: `scripts_profissionais`, `scripts_categorias`, `scripts_videos`.
- **Propósito/telas** (`index.html` + `app.js`, lidas inteiras): idêntico ao scripts-dandara (scripts e cadências por profissional e tipo de consulta, categorias, mensagens com personalização e cópia, vídeos, profissionais), com confirmação "Tem certeza?". **Área:** Scripts de venda.
- **Riscos:** **`deploy.sh` foi publicado e é servido publicamente** (este projeto não tem `.vercelignore`). Não encontrei segredo nele, mas expõe detalhes de deploy.

### 18. preconsulta-larissa
- **Domínios:** preconsulta.dralarissabianca.com e .com.br, preconsulta-larissa.vercel.app
- **Último deploy:** 2026-10-24 (dpl_AefNv95wmomyD1w5vKvx3nRVyLNu). **Tipo:** HTML estático + JS.
- **Backend:** Supabase srby: função `preconsulta_config_larissa()` com fallback para `perguntas-padrao.json`, grava em `preconsulta_respostas`, upload no Storage.
- **Propósito:** questionário pré-consulta (adulto, nutrologia). **Área:** Pré-consulta/anamnese.
- **Telas:** `index.html` e `form-render.js` (lidas inteiras), iguais às da Dandara. `perguntas-padrao.json` (só o cabeçalho): "Sobre você" (nome, CPF, WhatsApp) e "Motivo da consulta" (emagrecimento/ganho de peso, composição corporal, cansaço, sintomas digestivos, avaliação de exames...).
- **Cópia/variação:** mesma base da Dra. Mychelle e da Dandara. Muda só o conteúdo das perguntas.
- **Riscos:** formulário público coleta CPF e dados de saúde. A proteção depende de RLS/insert-only.

---

## Achados gerais de risco
- A chave anon/publishable do Supabase srby está no front de quase todos os projetos com dados. É pública por design, então toda a segurança depende das policies RLS por `cliente_id` no banco compartilhado entre clientes.
- Formulários públicos (preconsulta-*) e o app da paciente via token (acompanhamento-dandara `p.html`) gravam dados de saúde sem login.
- `deploy.sh` público em scripts-larissa. Arquivos internos estão no deploy de acompanhamento-larissa, mas parecem não servidos.
- acompanhamento-dandara traz conteúdo clínico de outro cliente (infecção ginecológica recorrente, menção à Dra. Mychelle) num consultório pediátrico.
- O site-larissa da Vercel não está no ar nos domínios configurados (apex e www servidos por outro host).
- Não encontrei arquivo público com lista de pacientes nos deploys deste grupo.

## Funcionalidades por área

| Área | Projetos | Principais funcionalidades |
|---|---|---|
| Operação/agenda | operacao-dandara, operacao-larissa | Agendamentos (tipo, procedimento, acompanhamento vinculado, reserva, NF; Larissa com horário, convênio e guias), orçamentos com funil Aberto/Fechado/Perdido/Cancelado, cadastro de paciente com autocomplete fuzzy, exames de laboratório (Larissa: devolutiva com envio por WhatsApp), Painel Central por tipo de serviço com reconciliação e alerta de excesso de pagamento, configurações de catálogos, operadoras com permissões, auditoria, manual operacional |
| Financeiro | operacao-dandara, operacao-larissa | Entradas com quitação de serviços, parcelas e NF; saídas com categoria/sub, competência, vencimento e fatura do cartão (dia de corte); despesas fixas recorrentes; históricos com fluxo de caixa × competência; resumo financeiro (lucro, margem, faturamento × caixa); regra de caixa para crédito e antecipação (Larissa); vendas_servicos alimenta metas e comissões |
| Estoque | precificacao-dandara (aba Estoque Injetáveis) | Lotes de medicamento, suplemento e insumo; protocolos |
| Precificação | precificacao-dandara | Custos indiretos, capacidade, custo/minuto (estrutura e profissional), custos variáveis (maquininha, impostos), cadastro de medicamentos, princípios ativos e fórmulas, custo de protocolo/programa, comissões e gratificações, margens desejada/mínima, preço final, simulador, propostas e apresentações, rascunhos de acompanhamentos |
| Pré-consulta/anamnese | preconsulta-dandara, preconsulta-larissa, respostas-preconsulta-dandara, respostas-preconsulta-larissa | Formulário público por etapas configurável (vários tipos de campo, condicionais, upload, rascunho local); painel com login para ler respostas, marcar lida, gerar PDF, excluir e editar perguntas |
| Acompanhamento de paciente | acompanhamento-dandara, acompanhamento-larissa | Dandara: programas por doença, anamnese estruturada, plano, consultas, PDF, diário da paciente via token (check-in, crise, eventos, progresso), configuração de doenças, exportação analítica. Larissa: prontuário nutri completo em Next com app da paciente (login próprio, push, medidas, fotos, exames), receituário em PDF, leitura de exames por IA (Claude), lembretes e resumos por e-mail (Resend, pg_cron), modelos, formulários configuráveis, papéis equipe/paciente |
| Scripts de venda | scripts-dandara, scripts-larissa | Scripts e cadências por profissional e tipo de consulta, categorias, mensagens com personalização e cópia, vídeos para cadência |
| Social/conteúdo | social-dandara | Kanban de peças (estático/vídeo/reels/carrossel), etiquetas e tags, colunas visíveis ao cliente (aprovação), roteiro de reels, personas, calendário, upload de criativos e capas |
| Manual de marca | manual-dandara, manual-marca-larissa | Dandara: posicionamento, público, tom de voz, objeções, paleta, tipografia. Larissa: identidade visual, regras de logo, downloads, paleta, tipografia, fotografia, brindes |
| Site/LP | lp-acompanhamento-dandara, site-larissa, links-larissa | LP do plano infantil de 12 meses; site institucional (não publicado no domínio); link-na-bio com resultados e localização |
| Outro (hub) | acessos-dandara | Portal de links para as ferramentas da clínica |
