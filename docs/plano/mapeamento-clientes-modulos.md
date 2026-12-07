# Mapeamento dos sistemas legados → módulos e funcionalidades do SaaS

> Levantamento feito em 01/12/2026, **somente leitura**, nos 146 projetos do time Vercel
> `brunalais677-8631s-projects`. Nada foi alterado na Vercel nem no Supabase.
> O detalhe de cada projeto (telas, campos, regras, tabelas, riscos) está nos anexos em
> [`mapeamento-legado/`](mapeamento-legado/). Este documento é o **plano**: ele diz qual
> módulo e qual funcionalidade cada coisa vira, e quais clientes usam cada uma — ou seja,
> o que o adm vai liberar ou não para cada cliente.

## 1. Como ler

- **Módulo** = área do sistema que o adm contrata para o cliente (ex.: Financeiro).
- **Funcionalidade** = parte do módulo que o adm liga ou desliga por cliente (ex.: Antecipação de recebíveis).
  Regra do ADR 0010: toda tela opcional nasce como funcionalidade, desligada por padrão; se depende de outra, declara `requires`.
- **Slug** sugerido no formato `modulo.funcionalidade`. Onde já existe no SaaS está marcado **(existe)**.
- Na matriz: **✓** o cliente usa hoje · **◐** tem parcial, legado ou protótipo · vazio = não tem.
- Siglas dos clientes:

| Sigla | Cliente | Observação |
|---|---|---|
| PIN | Clínica Pinhabel (Dr. Rodrigo Pinhabel) | Único no Supabase dedicado `xgyv` |
| MYC | Dra. Mychelle Amaral | |
| FER | Espaço Ferraz — Dr. Danilo Ferraz e Dra. Giovana Ferraz | Mesma clínica e domínio `espacoferraz.com.br` (ver decisão D2) |
| MEN | Instituto Mentalize — Dr. Rômulo Pires | Inclui a marca **Mentalize HD** (Hospital Dia, Jataí-GO) — mesmos dados, outra marca |
| KEL | Dr. Kelso Passos | |
| DAN | Dra. Dandara Ruana | Pediatra |
| LAR | Dra. Larissa Bianca | Nutrologia |
| ALA | Dr. Aladim Freitas | Endometriose; também o evento MedGest Road |
| ALT | Althara Clinic (Dra. Thainara Paulucci) | |
| PAT | Dra. Patrícia Junqueira (Gestar & Fluir) | |
| EMA | EmagreSim (Dra. Janiely) | |
| MSA | MedSales (a própria agência, uso interno) | |

Fora do escopo do SaaS (encontrados na Vercel, não entram): Liberta Assessoria e TechCIP (clientes não médicos),
Fix Fibra (provedor de internet), projetos pessoais (estudo bíblico, viagem, planejamento de vida, financeiro pessoal),
3 projetos vazios (`project-*`).

## 2. Visão geral — quantos clientes usam cada módulo

| Módulo | PIN | MYC | FER | MEN | KEL | DAN | LAR | ALA | ALT | PAT | EMA | MSA | Total |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Operação (agenda e atendimento) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | | | | 8 |
| Financeiro | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | | | ✓ | 9 |
| Estoque | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | | | | | | 6 |
| Precificação | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | | | | | | 6 |
| Comercial (CRM e scripts) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | | ◐ | 10 |
| Metas e bonificação | ✓ | ✓ | ✓ | ✓ | ✓ | | | | | | | | 5 |
| BI (dashboards) | ✓ | ✓ | ✓ | ✓ | ✓ | | | | | | | ✓ | 6 |
| Contratos | ✓ | ✓ | ◐ | ✓ | ✓ | | | | | | | | 5 |
| Pré-consulta | | ✓ | ✓ | ✓ | ◐ | ✓ | ✓ | ✓ | ✓ | | | | 8 |
| Acompanhamento de paciente | | ✓ | ✓ | | ◐ | ✓ | ✓ | | | ◐ | ✓ | | 7 |
| POPs e rotinas | ✓ | ✓ | | ✓ | ✓ | | | | ◐ | | | ◐ | 6 |
| Social (conteúdo) | | ✓ | | ✓ | | ✓ | | ✓ | | ✓ | | ✓ | 6 |
| Presença digital (site, LP, manual) | | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ | | 9 |

Conclusão: **Financeiro, Operação, Comercial e Pré-consulta** são comuns a quase todos; são o núcleo do produto.
Social e Presença digital são serviços da agência, não sistemas da clínica (ver decisões D4 e D5).

---

## 3. Módulos e funcionalidades, com quem usa cada uma

### 3.1 Núcleo (`core`, sempre ativo)

Itens que aparecem em **todos** os sistemas legados e no SaaS já são do núcleo, sem liberação:
login individual (hoje quase todos usam **conta única da clínica** + "escolher operadora"), papéis e permissões
(o legado tem até 12 permissões por operadora, decididas no navegador), auditoria, identidade visual.

| Funcionalidade | Slug | PIN | MYC | FER | MEN | KEL | DAN | LAR | ALA | ALT | PAT | EMA | MSA |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Cards de atalho no Início | `core.inicio_atalhos` (existe) | | ✓ | | | | ✓ | | | | | | |
| Central de acessos (links para as ferramentas da clínica) | `core.acessos` | | ✓ | ✓ | | | ✓ | | | | | | |
| Manual de uso / guia dentro do sistema | `core.manual` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | | | |

### 3.2 Operação (`operacao`) — agenda e atendimento

| Funcionalidade | Slug | PIN | MYC | FER | MEN | KEL | DAN | LAR | ALA | O que faz no legado |
|---|---|---|---|---|---|---|---|---|---|---|
| Agenda de consultas | `operacao.agenda` (existe) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Agendar por tipo/procedimento, reserva paga, NF, status |
| Calendário da semana | `operacao.agenda_semana` (existe) | | ✓ | | | | | | | Grade semanal |
| Pacientes | `operacao.pacientes` (existe, essencial) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Cadastro com busca aproximada e anti-duplicidade |
| Cadastros (listas) | `operacao.cadastros` (existe, essencial) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Profissionais, locais, hospitais, procedimentos, tipos (até 16 listas) |
| Sincronização com Google Agenda | `operacao.google_agenda` | ✓ | ✓ | | | ✓ | | | | Convite automático no Google Calendar |
| Agenda cirúrgica | `operacao.agenda_cirurgica` (existe, indisponível) | ✓ | | ✓ | ✓ | ✓ | ◐ | | ◐ | Cirurgias com hospital, status, aviso por e-mail |
| Solicitação de cirurgia ao convênio | `operacao.solicitacao_cirurgia` | ✓ | | | | | | | | Pedido com status de autorização |
| Fechamento de cirurgia | `operacao.cirurgias` (existe, indisponível) | ✓ | | ✓ | ◐ | ✓ | ✓ | | | Reserva em 2 formas, valores, botão "Emitir contrato" |
| Agenda do médico (somente leitura) | `operacao.painel_medico` | ✓ | | | | | | | | Médico vê só a agenda cirúrgica dele |
| Sessões de protocolo | `operacao.sessoes` | | | ✓ | ✓ | | | | | Registro de sessão por paciente/programa |
| Aplicação de injetáveis | `operacao.injetaveis` (existe, indisponível) | ✓ | ◐ | ✓ | ✓ | ✓ | | | | Aplicação por paciente com baixa automática do lote (requer `estoque.lotes`) |
| Exames / laboratório | `operacao.exames` (existe, indisponível) | | ✓ | | | ✓ | ✓ | ✓ | ✓ | Pedidos, pendente/feito, histórico |
| Devolutiva de exames por WhatsApp | `operacao.exames_devolutiva` | | | | | | | ✓ | ✓ | Envio do resultado por link de WhatsApp (requer `exames`) |
| Orçamentos com funil | `operacao.orcamentos` (existe, indisponível) | ◐ | ✓ | | ✓ | | ✓ | ✓ | ✓ | Aberto / fechado / perdido / cancelado, várias parcelas |
| Venda de produto | `operacao.vendas_produto` (existe, indisponível) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | Venda avulsa com código (ex.: VP####) |
| Venda de protocolo | `operacao.vendas_protocolo` (existe, indisponível) | ✓ | | ✓ | ✓ | ✓ | | | | Pacote de sessões vendido |
| Convênio e guias | `operacao.convenio` | ◐ | | | | | | ✓ | | Convênio no agendamento e assinatura de guias |
| Painel da consultora | `operacao.painel_consultora` | ✓ | | ✓ | ✓ | | | | | Visão da vendedora: atendimentos e vendas dela |
| Protocolos de consulta (checklist do atendimento) | `operacao.protocolos_consulta` | | ✓ | | | | | | | Roteiro/checklist por tipo de consulta |
| Controle de jornada (ponto) | `operacao.ponto` | | | | | ✓ | | | | Chegada/saída, atraso, horas do mês, cronômetro de consulta |
| Painel central | `operacao.painel_central` (existe, indisponível) | ✓ | | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Faturado × recebido × em aberto por paciente/serviço — **mover para Financeiro** (D1) |

### 3.3 Financeiro (`financeiro`) — proposto como módulo próprio (hoje é `operacao.financeiro`)

| Funcionalidade | Slug | PIN | MYC | FER | MEN | KEL | DAN | LAR | ALA | MSA | O que faz no legado |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Entradas e saídas | `financeiro.lancamentos` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Entrada que quita serviço em aberto, várias formas; saída com categoria/sub, beneficiário, editar/cancelar |
| Despesas fixas recorrentes | `financeiro.despesas_fixas` | ✓ | ✓ | | ✓ | | ✓ | ✓ | ✓ | ✓ | Gera pendentes (ex.: próximos 60 dias) |
| Parcelas e fatura do cartão | `financeiro.cartao` | ✓ | | | | ✓ | ✓ | ✓ | ✓ | ✓ | Parcelas automáticas, dia de corte, "cai nesta fatura" |
| Importar fatura (PDF/CSV) | `financeiro.importar_fatura` | | | | | | | | | ✓ | Lê fatura do cartão (requer `cartao`) |
| Antecipação de recebíveis | `financeiro.antecipacao` | | | | | | | ✓ | ✓ | ✓ | Taxa e regra de caixa para crédito |
| Competência × caixa | `financeiro.competencia` | ✓ | | | ✓ | | ✓ | ✓ | ✓ | ✓ | Duas visões do mesmo lançamento |
| Contas a receber / saldo por serviço | `financeiro.receber` | ✓ | | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Painel central: faturado, recebido, em aberto, alertas de reconciliação |
| Controle de pagamentos | `financeiro.controle_pagamentos` | ✓ | | | | ✓ | | | | | Conferência de pagamentos previstos × feitos |
| Retirada de sócios | `financeiro.retiradas` | ✓ | | | | | | | | | Saída separada para pró-labore/retirada |
| Nota fiscal no lançamento | `financeiro.nota_fiscal` | | | ✓ | ✓ | | ✓ | ✓ | ✓ | | Marca e número da NF |
| Auditoria de inconsistências | `financeiro.auditoria` | ✓ | | | | ✓ | | | | | Botão "auditar" que acha lançamentos incoerentes |
| Resumo financeiro | `financeiro.resumo` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Entradas, saídas, lucro e margem por período |

### 3.4 Estoque (`estoque`) — proposto como módulo próprio (hoje é `operacao.estoque`)

Hoje alguns clientes têm **2 ou 3 estoques sobrepostos** (Kelso, Rômulo, Pinhabel: na operação, na precificação e num app
separado). No SaaS vira um só.

| Funcionalidade | Slug | PIN | MYC | FER | MEN | KEL | DAN | O que faz no legado |
|---|---|---|---|---|---|---|---|---|
| Estoque de produtos | `estoque.produtos` | ✓ | | ✓ | ✓ | ✓ | | Compras, saldo, histórico; tamanho/numeração |
| Lotes de injetáveis (FIFO) | `estoque.lotes` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Lote, validade, NF, fornecedor, mg; saída bloqueada acima do saldo; movimentos imutáveis |
| Cadastro farmacêutico | `estoque.farmaceutico` | ✓ | | | ✓ | ✓ | ✓ | Princípio ativo → nome comercial → apresentação → laboratório; Anvisa, EAN/GTIN; fórmulas |
| Cadeia fria (temperatura da geladeira) | `estoque.cadeia_fria` | ✓ | | ✓ | ✓ | ✓ | | Registro 2–8 °C |
| Consumo por paciente e profissional | `estoque.consumo` | | | | ✓ | ✓ | | Custo por paciente, baixa por aplicação |
| Validade, inventário e perdas | `estoque.inventario` | | | | ✓ | ✓ | | Alertas por faixa, perdas, descartes, ajustes, estoque mínimo |
| Kits de protocolo | `estoque.kits` | | | | | ✓ | | Kit de insumos por protocolo |
| Relatórios CSV/PDF | `estoque.relatorios` | | | | | ✓ | | Exportações |

### 3.5 Precificação (`precificacao`)

| Funcionalidade | Slug | PIN | MYC | FER | MEN | KEL | DAN | O que faz no legado |
|---|---|---|---|---|---|---|---|---|
| Custos e custo por minuto | `precificacao.custos` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Estrutura, capacidade, profissionais, encargos CLT |
| Taxas e impostos | `precificacao.taxas` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Maquininhas, faixas de parcelamento, impostos |
| Tabela de preços (serviços e produtos) | `precificacao.tabela` (existe) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Preço final, markup, margem desejada/mínima |
| Comissões | `precificacao.comissoes` | ✓ | | ✓ | ✓ | ✓ | ✓ | Por área/profissional, gratificações |
| Protocolos e programas (custo em cascata) | `precificacao.protocolos` | | | ✓ | ✓ | ✓ | ✓ | Custo direto de protocolo/programa |
| Precificação cirúrgica | `precificacao.cirurgica` | | | ✓ | | | | Combos, hospital por tempo, anestesista, honorário, retornos |
| Calculadora de procedimentos | `precificacao.calculadora` | ✓ | ✓ | ◐ | | | | Combinações, preço mínimo, desconto máximo, ponto de equilíbrio |
| Simulador de proposta | `precificacao.simulador` (existe) | | | | ✓ | ✓ | ✓ | Desconto e parcelas |
| Propostas por paciente | `precificacao.proposta` (existe) | | | | ✓ | ✓ | ✓ | Proposta e apresentação |
| Simulador de faturamento | `precificacao.faturamento` | | | | ✓ | | | Projeção de faturamento |

> `precificacao.bonificacao` (existe) **sai daqui** e vai para Metas (3.7).

### 3.6 Comercial (`comercial`) — novo módulo

| Funcionalidade | Slug | PIN | MYC | FER | MEN | KEL | DAN | LAR | ALA | ALT | MSA | O que faz no legado |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Scripts de venda | `comercial.scripts` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ◐ | Mensagens por profissional/categoria/tipo de consulta, variáveis, copiar; vídeos de cadência |
| Devolutivas de conversas (Kommo) | `comercial.devolutivas` | ✓ | ✓ | | ✓ | ✓ | | | | | | Webhook do Kommo, notas, visto/revisado |
| Gargalos e plano semanal | `comercial.gargalos` | ✓ | ✓ | | ✓ | ✓ | | | | | | Gargalo por vendedora e plano de ação |
| Reunião comercial (pauta/modo reunião) | `comercial.reuniao` | ✓ | | | ✓ | ✓ | | | | | | Pauta e modo apresentação |
| Notificações push | `comercial.push` | ✓ | ✓ | | ✓ | | | | | | | Alerta no celular da equipe |
| Sincronização de leads Kommo | `comercial.kommo_leads` | ✓ | | | | | | | | | | Puxa leads/funil |
| Guia do CRM (POP do Kommo) | `comercial.guia_crm` | ✓ | | | | | | | | ✓ | | Manual ilustrado dos funis |
| Proposta por link com rastreio | `comercial.proposta_link` | | | ✓ | | | | | | | | Proposta cirúrgica por token; enviada/aberta/fechada/perdida |
| Indicação de amiga | `comercial.indicacao` | | ✓ | ✓ | | | | | | | | Formulário público de indicação |
| Treinamento da atendente | `comercial.treinamento` | | | | | | | | | | ✓ | Perguntas, objeções em 5 etapas (genérico da agência) |

### 3.7 Metas e bonificação (`metas`) — novo módulo

| Funcionalidade | Slug | PIN | MYC | FER | MEN | KEL | O que faz no legado |
|---|---|---|---|---|---|---|---|
| Metas por nível e comissão | `metas.niveis` | ✓ | ✓ | ✓ | ✓ | ✓ | 3 categorias × níveis (Consolo/Mínima/Ideal/Superada); faturamento, ticket médio, % avaliações Google |
| Ranking e previsibilidade | `metas.ranking` | ✓ | ✓ | ✓ | ✓ | ✓ | Ranking da equipe e projeção de comissão |
| Painel da vendedora + PDI | `metas.painel_vendedora` | ✓ | ✓ | ✓ | ✓ | ✓ | Link individual, mural de objetivos, plano de desenvolvimento |
| Lançamentos manuais | `metas.lancamentos` | | | ✓ | | ✓ | Consulta/cirurgia/protocolo lançado por consultora (some quando há Operação) |
| Simulador de bonificação | `metas.bonificacao` (hoje `precificacao.bonificacao`) | ✓ | ✓ | | ✓ | | Pool por fonte de receita, pesos, faixas, PDF, backup |

### 3.8 BI (`bi`) — dashboards

| Funcionalidade | Slug | PIN | MYC | FER | MEN | KEL | MSA | O que faz no legado |
|---|---|---|---|---|---|---|---|---|
| Visão geral (faturamento × despesas, lucro) | `bi.dashboards` (existe) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Painel de gestão |
| Agendamentos e fechamentos | `bi.agendamentos` | ✓ | ✓ | ✓ | ✓ | ✓ | | Conversão, fechamentos por consultora/produto |
| Funil do CRM (Kommo) | `bi.funil_crm` | ✓ | ✓ | ✓ | ✓ | ✓ | | Funil de leads |
| Meta Ads | `bi.meta_ads` | ◐ | ✓ | ✓ | | | | Tráfego pago Meta |
| Google Ads | `bi.google_ads` | ✓ | | | | | | CPL, comparação de períodos |
| Instagram orgânico | `bi.instagram` | ◐ | ✓ | | ✓ | ✓ | | Métricas do perfil |
| Atendimentos | `bi.atendimentos` | | | | ✓ | | | Painel de atendimentos |
| Avaliação de atendimentos | `bi.avaliacoes` | | | ✓ | | | | Análise de consultas (pesquisa) |
| Planejamento estratégico | `bi.planejamento` | | ✓ | | ✓ | | | Planos, objetivos, ações, indicadores, modo reunião |
| Relatórios / exportações | `bi.relatorios`, `bi.exportacoes` (existem) | ✓ | ✓ | ✓ | ✓ | ✓ | | Exportar dados |

### 3.9 Contratos (`contratos`) — proposto como módulo próprio (hoje é `operacao.contratos`)

| Funcionalidade | Slug | PIN | MYC | FER | MEN | KEL | O que faz no legado |
|---|---|---|---|---|---|---|---|
| Modelos de contrato | `contratos.modelos` | ✓ | ✓ | ◐ | ✓ | ✓ | Cláusulas, campos variáveis, blocos condicionais, versões, upload DOCX, valor por extenso |
| Emissão por paciente (DOCX/PDF) | `contratos.emissao` | ✓ | ✓ | ◐ | ✓ | ✓ | Gera o documento preenchido |
| Assinatura eletrônica (ZapSign) | `contratos.assinatura` | ✓ | ✓ | | ✓ | ✓ | Envio por e-mail/WhatsApp/SMS, webhook de status |
| Emitir a partir do fechamento | `contratos.do_fechamento` | ✓ | | ✓ | | ✓ | Botão no fechamento de cirurgia (requer `operacao.cirurgias`) |
| Solicitação de contrato (formulário) | `contratos.solicitacao` | | | ◐ | | | Wizard: dados com CEP, procedimento, valores, IMC, riscos (backend nunca publicado) |
| Integração Quark | `contratos.quark` | | ✓ | | | | Sincroniza com o sistema Quark da clínica |

### 3.10 Pré-consulta (`preconsulta`) — novo módulo

Os 7 formulários de pré-consulta são o **mesmo motor** (origem Mychelle/Larissa), copiado por cliente.

| Funcionalidade | Slug | MYC | FER | MEN | KEL | DAN | LAR | ALA | ALT | O que faz no legado |
|---|---|---|---|---|---|---|---|---|---|---|
| Formulário público configurável | `preconsulta.formulario` | ✓ | ✓ | ✓ | ◐ | ✓ | ✓ | ✓ | ✓ | Etapas, campos condicionais, CPF, rascunho local, aviso LGPD |
| Envio de exames (upload) | `preconsulta.anexos` | ✓ | | ✓ | | ✓ | ✓ | ✓ | ✓ | Anexos com link assinado |
| Caixa de respostas | `preconsulta.respostas` | ✓ | ◐ | ✓ | | ✓ | ✓ | ✓ | ✓ | Busca, lida/não lida, PDF, excluir |
| Editor de perguntas | `preconsulta.editor` | ✓ | | ✓ | | ✓ | ✓ | ✓ | ✓ | Cada cliente edita o próprio questionário |
| Segunda marca | `preconsulta.marcas` | | | ✓ | | | | | | Mesmo formulário com marca do Mentalize HD |
| Cadastro público de paciente | `preconsulta.cadastro` | ✓ | ✓ | | ◐ | | | | | Ficha de 1ª consulta (MYC envia ao Quark; KEL só gera PDF local) |

### 3.11 Acompanhamento de paciente (`acompanhamento`)

Existem **duas famílias** no legado: (a) programa por doença com diário por link (DAN, FER/Giovana, MYC antigo) e
(b) prontuário nutrológico com app da paciente (MYC, LAR). Mais o desafio em turma da EMA.

| Funcionalidade | Slug | MYC | FER | KEL | DAN | LAR | PAT | EMA | O que faz no legado |
|---|---|---|---|---|---|---|---|---|---|
| Pacientes e programas | `acompanhamento.pacientes` (existe) | ✓ | ✓ | | ✓ | ✓ | | ✓ | Programa por paciente/doença |
| Anamnese estruturada | `acompanhamento.anamnese` | ✓ | ✓ | | ✓ | ✓ | | | Por modelo de doença |
| Modelos por condição | `acompanhamento.modelos` | ✓ | ✓ | | ✓ | ✓ | | | Sintomas, gatilhos, eventos configuráveis |
| Diário da paciente | `acompanhamento.diario` (existe) | ✓ | ✓ | | ✓ | ✓ | | ✓ | Check-in, crise, eventos, gráfico de progresso |
| Plano / consultas | `acompanhamento.plano` (existe) | ✓ | ✓ | | ✓ | ✓ | | | Plano, linha do tempo, consultas multiprofissionais |
| Medidas e fotos | `acompanhamento.medidas`, `acompanhamento.fotos` (existem) | ✓ | | | | ✓ | | ✓ | Medidas com foto |
| Exames (com leitura por IA) | `acompanhamento.exames` (existe) + `acompanhamento.exames_ia` | ✓ | | | | ✓ | | | Upload e leitura automática por IA (atenção LGPD) |
| Receituário em PDF | `acompanhamento.receituario` | ✓ | | | | ✓ | | | |
| App da paciente com login | `acompanhamento.app_paciente` | ✓ | | | ◐ | ✓ | | ✓ | Hoje DAN/FER abrem só por link com token |
| Lembretes (e-mail e push) | `acompanhamento.lembretes` | ✓ | | | | ✓ | | | Resumos por e-mail, push |
| Mensagens | `acompanhamento.mensagens` (existe) | ◐ | | | | ◐ | | | |
| Anotações privadas da equipe | `acompanhamento.anotacoes` | | ✓ | | ✓ | | | | |
| Exportação analítica | `acompanhamento.exportacao` | | ✓ | | ✓ | | | | Planilha para análise |
| Retorno sugerido | `acompanhamento.retorno` | | | ✓ | | | | | Aviso de retorno após N dias |
| Desafio em turma | `acompanhamento.desafio` | | | | | | | ✓ | Pilares diários, pontos, ranking, cardápios, receitas, turmas |
| Programa em módulos/aulas | `acompanhamento.aulas` | | | | | ◐ | | | Protótipo "Mente Magra" |
| Guia educativo | `acompanhamento.guias` | | | | | | ◐ | | Ex.: guia de anticoagulação |
| Pagamentos | `acompanhamento.pagamentos` (existe) | | | | | | | | Não encontrado no legado — revisar |

### 3.12 POPs e rotinas (`rotinas`) — novo módulo

| Funcionalidade | Slug | PIN | MYC | MEN | KEL | ALT | MSA | O que faz no legado |
|---|---|---|---|---|---|---|---|---|
| POPs | `rotinas.pops` | ✓ | ✓ | ✓ | ✓ | ◐ | | Procedimento com passos e responsáveis |
| Sugestão e aprovação de POP | `rotinas.sugestoes` | ✓ | | | ✓ | | | Equipe sugere, gestor aprova |
| Rotinas e checklist diário | `rotinas.checklist` | ✓ | ✓ | ✓ | ✓ | | | Check por pessoa/cargo com histórico |
| Jornada do paciente | `rotinas.jornada` | ✓ | | ✓ | ✓ | | | Etapas do paciente na clínica |
| Solicitações internas e alinhamentos | `rotinas.solicitacoes` | | | ✓ | ✓ | | | Pedidos com prazo; central de dúvidas de pacientes com push (MEN) |
| Tutoriais em vídeo | `rotinas.tutoriais` | | | ✓ | | | | Blocos por sistema, passos + vídeo, visibilidade por bloco |
| Planejador semanal | `rotinas.semana` | | ✓ | | | | ◐ | "Minha semana" |

### 3.13 Social (`social`) — conteúdo de redes (ver decisão D4)

| Funcionalidade | Slug | MYC | MEN | DAN | ALA | PAT | MSA | O que faz no legado |
|---|---|---|---|---|---|---|---|---|
| Kanban de peças | `social.pecas` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Reels, carrossel, estático, vídeo; tags; upload de criativos |
| Aprovação pelo cliente | `social.aprovacao` | ✓ | | ✓ | ✓ | ✓ | ✓ | Colunas visíveis ao cliente |
| Calendário editorial | `social.calendario` | ✓ | | ✓ | ✓ | ✓ | ✓ | |
| Roteiro de reels e personas | `social.roteiros` | ✓ | | ✓ | ✓ | ✓ | ✓ | Tempo de fala; persona gera ideias |
| Publicação no Instagram | `social.publicacao` | ✓ | | | | | ✓ | API do Instagram |
| Teleprompter | `social.teleprompter` | | | | | | ✓ | Segue a voz; gravação |
| Fluxo da agência (account → designer → revisão) | plataforma | | | | | | ✓ | Linha editorial multi-cliente, entregas dos editores |

### 3.14 Presença digital — fica fora do SaaS (ver decisão D5)

Sites, landing pages, link na bio e manuais de marca são **páginas estáticas** de marketing:
MYC, FER (site, Método Ferraz, Club Ferraz, manuais Danilo e Giovana), MEN (3 sites, manual), KEL (LP), DAN (LP, manual),
LAR (site, links, manual, e-book), ALA (site, evento MedGest Road), PAT (manual, proposta), EMA (LP do desafio).
Não têm dado de paciente nem regra de negócio — proposta: continuar como sites estáticos, fora do SaaS.

### 3.15 Plataforma (agência MedSales, não é liberado para cliente)

Central de clientes (acessos, entregas, reuniões, treinamentos), painel de gestão da agência, financeiro da agência
(`medsales-operacao`), apresentação comercial. Vão para o painel da plataforma, não viram módulo de cliente.

### 3.16 Ficha da paciente — página de pacientes com abas (incluído em 01/12/2026)

> Faltava no primeiro levantamento. No legado existem **quatro** telas de paciente diferentes, uma por sistema.
> No SaaS a proposta é **uma ficha só**, em que cada aba é uma funcionalidade liberada pelo adm.

| Tela no legado | Clientes | Abas / blocos | Leitura |
|---|---|---|---|
| Ficha do app de acompanhamento (`/painel/pacientes/[id]`, Next) | MYC, LAR | **Plano**, **Consultas**, **Evolução**, **Fotos**, **Respostas**, **Anamnese**, **Exames**; cartão de convite do app, resumo (adesão, queixas, anotações, linha do tempo), agendar próximo horário, nova consulta com receita e PDF | **Parcial**: atrás de login; só nomes de arquivo e início de cada fonte |
| Programa de acompanhamento (`programa.html`) | DAN, FER (Giovana), MYC (versão antiga) | **Linha do tempo**, **Crises**, **Plano da paciente**, **Anotações privadas**, **Anamnese**, **Consultas** (data, profissional, evolução), **Gerar PDF**; diário da paciente por link | DAN e Giovana lidos inteiros; MYC parcial |
| Ficha completa da Operação (modal no Painel Central) | MYC, DAN, LAR, ALA (e clones) | Resumo + **Fechamentos**, **Orçamentos**, **Agenda**, **Recebimentos** (editar e vincular recebimento) | Lida inteira (MYC) |
| Paciente no sistema de contratos (`/pacientes/[id]`) | PIN, KEL, MEN, MYC | Dados da paciente (CPF) + **histórico de documentos** (tipo, status, enviado, assinado, link, PDF assinado) | Parcial |

Funcionalidades propostas para a ficha (slug `pacientes.*`), cada aba ligada ou não pelo adm:

| Aba / funcionalidade | Slug | Depende de | Origem |
|---|---|---|---|
| Cadastro (dados pessoais) | `pacientes.cadastro` (essencial) | — | todas |
| Consultas e agenda da paciente | `pacientes.consultas` | `operacao.agenda` | Operação + acompanhamento |
| Plano | `pacientes.plano` | — | acompanhamento, programa |
| Evolução (gráficos, queixas, adesão) | `pacientes.evolucao` | `pacientes.plano` | acompanhamento |
| Fotos | `pacientes.fotos` | — | acompanhamento |
| Exames (marcadores, IA opcional) | `pacientes.exames` | — | acompanhamento |
| Anamnese | `pacientes.anamnese` | — | acompanhamento, programa |
| Respostas dos formulários | `pacientes.respostas` | `pacientes.plano` | acompanhamento |
| Linha do tempo e crises | `pacientes.linha_tempo` | — | programa |
| Anotações privadas da equipe | `pacientes.anotacoes` | — | programa, acompanhamento |
| Financeiro da paciente (fechamentos, orçamentos, recebimentos) | `pacientes.financeiro` | módulo Financeiro | Ficha completa da Operação |
| Documentos e contratos | `pacientes.documentos` | módulo Contratos | contratos |
| Convite / app da paciente | `pacientes.app` | `pacientes.plano` | acompanhamento |

---

## 4. Integrações externas encontradas

Cada integração vira **funcionalidade** que depende de credencial do cliente, nunca código por cliente.

| Integração | Usada por | Funcionalidade que depende |
|---|---|---|
| Kommo (CRM) | PIN, MYC, MEN, KEL, ALT | `comercial.devolutivas`, `comercial.kommo_leads`, `bi.funil_crm` |
| ZapSign | PIN, MYC, MEN, KEL | `contratos.assinatura` |
| Google Agenda | PIN, MYC, KEL | `operacao.google_agenda` |
| Meta Ads / Instagram | MYC, FER, MEN, KEL, MSA | `bi.meta_ads`, `bi.instagram`, `social.publicacao` |
| Google Ads (via planilha) | PIN | `bi.google_ads` |
| WhatsApp (link) | LAR, ALA, vários sites | `operacao.exames_devolutiva` |
| IA para leitura de exames | MYC, LAR | `acompanhamento.exames_ia` (exige base legal LGPD) |
| E-mail transacional (Resend) | LAR, MYC | `acompanhamento.lembretes` |
| Web Push | PIN, MYC, MEN, LAR | `comercial.push`, `acompanhamento.lembretes` |
| Quark (sistema da clínica) | MYC | `contratos.quark`, `preconsulta.cadastro` |
| Google Sheets / Apps Script | FER, PIN (legado), Giovana, MSA | **Não migrar** — substituído pelo banco do SaaS |
| Redis (Upstash) | MSA linha editorial | **Proibido no SaaS** — refazer sem Redis |

## 5. Ordem sugerida de construção

Critério: quantos clientes usam × o quanto destrava a migração (sem o módulo o cliente não sai do legado).

| Onda | Módulo / funcionalidades | Clientes destravados | Observação |
|---|---|---|---|
| 1 (em andamento) | Operação base: agenda, pacientes, cadastros, calendário | 8 | OP01–OP04 entregues |
| 2 | **Financeiro** completo + `operacao.orcamentos`, `vendas_produto`, `exames` | 9 | Item mais comum de todos |
| 3 | **Estoque** (lotes, farmacêutico, cadeia fria) + `operacao.injetaveis`, `sessoes`, `vendas_protocolo` | 6 | Unifica os 3 estoques sobrepostos |
| 4 | **Pré-consulta** | 8 | Motor único com editor; fecha o maior risco de LGPD (formulários públicos) |
| 5 | **Comercial**: scripts primeiro (9 clientes), depois Kommo | 10 | Kommo exige integração |
| 6 | **Precificação** completa | 6 | Liga com Estoque e Comercial |
| 7 | Operação cirúrgica: agenda cirúrgica, fechamento, solicitação, painel do médico + **Contratos** | 5 | ZapSign |
| 8 | **Metas** e **BI** | 5–6 | Depende de dados de Operação/Financeiro/Comercial |
| 9 | **Rotinas/POPs** | 6 | Simples, pouco risco |
| 10 | **Acompanhamento** (duas famílias + desafio) | 7 | Maior volume de dado de saúde; app da paciente |
| 11 | **Social** (se D4 = módulo) | 6 | |

Cada onda vira cards (OP05, OP06…) com o rito de sempre: objetivo, arquivos, tenant/RBAC, testes, aceite, riscos.

## 6. Decisões para a PO

| # | Decisão | Recomendação |
|---|---|---|
| D1 | Financeiro, Estoque e Contratos viram módulos próprios ou continuam como funcionalidades da Operação? | **Módulos próprios** — muitas funcionalidades cada, e clientes como MSA usam Financeiro sem Operação. Exige ADR. |
| D2 | Espaço Ferraz é um cliente só (Danilo + Giovana) ou dois? | **Um cliente** com dois profissionais; Giovana usa só Acompanhamento. |
| D3 | Mentalize HD é cliente separado? | **Não** — segunda marca do mesmo cliente (`preconsulta.marcas`, e futuramente identidade por marca). |
| D4 | Social é módulo liberado para o cliente ou ferramenta da agência? | **Módulo** (o cliente aprova peças), com o fluxo interno da agência na plataforma. |
| D5 | Sites, LPs e manuais de marca entram no SaaS? | **Não** — continuam estáticos. |
| D6 | Bonificação sai da Precificação e vai para Metas? | **Sim.** |
| D7 | `acompanhamento.pagamentos` existe no SaaS mas não foi achado no legado. | Manter indisponível até ter cliente. |
| D8 | Leitura de exames por IA (MYC, LAR) | Só com base legal e consentimento registrados; funcionalidade desligada por padrão. |

## 7. Riscos encontrados no legado (ação do lado da PO, fora do SaaS)

Somente registrados — **nenhum arquivo sensível foi aberto e nada foi alterado.** Prioridade de cima para baixo.

1. **Kelso — site `drkelsopassos.com.br` publica a pasta inteira do projeto:** 4 arquivos `credenciais.md`,
   planilha financeira 2026, CSV de estoque, `SETUP.md` (também em `operacao.`) com senha do Supabase e token. Trocar todas as senhas e tirar do ar.
2. **Mychelle — `mychelle-operacao` publica `supabase/.env`** com e-mail e senha da conta Supabase da clínica (senha também no JS),
   mais snapshots, SQL de importação e scripts com dados de pacientes.
3. **Mychelle — `cadastro` publica um SQL com ~323 pacientes** (nome, e-mail, celular, convênio).
4. **Pinhabel — nomes de pacientes em arquivos públicos** (`catalogo.js`, `agendamentos.json` com 518 agendamentos, `pacientes.js`);
   endpoints sem login (`/api/fechamentos`, `/api/crm`, `/api/simulador` com escrita).
5. **Espaço Ferraz — orçamentos e acessos:** APIs públicas com a chave do Apps Script no código; leem orçamentos com dados de pacientes e gravam acessos.
   `credenciais.md` no deploy do painel de metas. No painel de BI (`vercel-deploy`): senhas em texto puro em 6 HTMLs públicos,
   `/api/users` entrega os hashes de senha a qualquer um, e arquivos `dados-*.json` públicos (~1,2 MB).
6. **Giovana (Espaço Ferraz) — acompanhamento:** chave do Apps Script no JS público dá acesso ao diário de saúde íntima; autocadastro de operador a verificar.
7. **Rômulo:** painel de atendimentos com dados de pacientes no HTML (só senha única); metas com faturamento por pessoa sem login; pasta `_backups/` pública.
8. **Geral:**
   - Todos os clientes, exceto a Pinhabel, ficam no mesmo Supabase `srby`, separados só pela RLS. A chave fica no navegador e o login é uma conta única por clínica.
   - Os formulários públicos de pré-consulta recebem CPF e exames.
   - Na Althara, o cliente padrão da tabela é outra clínica.
   - Os aliases `*.vercel.app` de produção respondem sem login.
   - Há fotos de antes e depois de pacientes publicadas (EmagreSim e Larissa), sem confirmação de consentimento.

## 8. Cobertura do levantamento

| Grupo | Projetos | Lidos inteiros | Parciais (por quê) |
|---|---|---|---|
| Pinhabel | 12 (+1 do Espaço Ferraz) | 8 | 3 — Next com login |
| Mychelle | 24 (5 eram de outros clientes) | 17 | 5 apps Next com login; `painel-acompanhamento` (leitura não liberada) |
| Espaço Ferraz | 22 (4 de outros, 3 vazios) | maioria | metas (login), calculadora, manual |
| Mentalize | 20 | estáticos | 5 apps Next + painel de atendimentos (login) |
| Kelso | 10 | 9 | contratos (sem domínio público) |
| Dandara e Larissa | 18 | 15 | social, acompanhamento-larissa (login), site fora do ar |
| Aladim, Althara, Patrícia, Giovana | 14 | 12 | 2 apps social (login) |
| Agência e outros | 25 | estáticos | 6 apps Next/Vite |
| **Total** | **146** | | |

Os anexos seguem o agrupamento usado na leitura, não o dono real. Projetos que estão num anexo mas são de outro cliente:

| Projeto | Anexo | Dono real |
|---|---|---|
| `vercel-deploy-avaliacoes` | pinhabel | Espaço Ferraz (Danilo) |
| `painel-metas` | danilo | Mychelle |
| `landing-page` | danilo | Larissa |
| `ebook-suplementos` | mychelle | Larissa |
| `lpacompanhamentos` | mychelle | Espaço Ferraz (Giovana) |
| `respostas-questionario`, `vercel-deploy` | mychelle | Espaço Ferraz (Danilo) |
| `painel-gestao-deploy` | mychelle | MedSales |
| `simulador-bonificacao`, `painel-tutoriais` | agencia-outros | Mentalize |
| `medgest-road`, `medgest-road-parceiros` | agencia-outros | Aladim (evento) |
| `emagresim`, `desafio-emagresim` | agencia-outros | EmagreSim |
| `plataforma-mente-magra` | agencia-outros | Larissa |
| `proposta-novembro`, `guia-anticoagulacao-gestar-fluir` | agencia-outros | Patrícia |
| `painel-social` | agencia-outros | Mychelle |

Limitação: telas atrás de login (apps Next) foram mapeadas pela lista de rotas e pelo início de cada arquivo. Antes de
construir cada módulo, o card correspondente revisa essas telas com o cliente.
