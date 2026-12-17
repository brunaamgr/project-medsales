# Pinhabel: o que falta da Gestão

> Mapa de 16/12/2026, só leitura. Plano aceito. **GE1 pronto no ambiente local em 16/12/2026** (ADR 0022), aguardando o aceite da tela. Estende [`pinhabel-sistemas-externos.md`](pinhabel-sistemas-externos.md) e o ADR 0021.

## São dois sistemas

O card "Gestão" abre, por padrão, o **Painel Comercial** (`painelcomercial.` e `gestao.`). Cada operadora pode ter outro link no cadastro dela, e o **Painel de Controle** (`painelcentral.` e `gestaopinhabel.medsalesbr.com`) também é chamado de gestão. Tráfego e CRM são abas do Painel de Controle.

## Painel de Controle: 8 abas

| Aba em produção | No SaaS | De onde vêm os dados | Situação em produção |
|---|---|---|---|
| Visão Geral | Pronta | Operação e Kommo | Funciona |
| Análise de Tráfego | Pronta (GE2) | Google Ads (planilha lida por conta de serviço) e Kommo | Google Ads funciona. Meta Ads mostra "não configurado" |
| Análise Instagram | Pronta (GE2), com o mesmo aviso | Nenhum | Mostra "em construção": nunca foi conectada |
| Análise CRM | Pronta (GE1) | `leads_crm`, sincronizada do Kommo de hora em hora | Funciona: 3.155 leads, 6 funis, 33 etapas |
| Agendamentos | Pronta | Operação | Funciona |
| Cirurgias | Pronta | Operação | Funciona |
| Bonificações | Pronta (GE3) | Abre o Painel Comercial dentro da aba | Funciona |
| Financeiro | Pronta | Operação | Funciona |

### Regras da Análise CRM
- Filtros: período e funil ("Comercial" já vem escolhido). Atalhos de 7, 14, 30 e 90 dias, este mês, mês passado, este ano e máximo.
- Leads no período: data de criação. Consultas agendadas: data do agendamento. Consultas realizadas: etapa de realizada, pós-consulta ou cirurgia, pela data da última mudança. Em negociação: funil que começa com "NEGOCIA". Não cirúrgicos: funil "CONSULTAS".
- Funil de conversão: com um funil escolhido, as etapas reais na ordem do Kommo; com todos, 10 grupos.
- Evolução de consultas por mês: vem da Operação, só consultas pagas, pela data da consulta.
- Distribuição por funil em rosca.

### Regras da Análise de Tráfego
- Por mês: investimento, impressões e cliques (Google Ads); leads e agendamentos (leads do Kommo marcados como vindos do site); CPA = investimento ÷ leads.
- Agendamento: lead do site fora das etapas contato inicial, verificar, sem retorno e interno.
- Tráfego por tipo: consultas, acompanhamentos, cirúrgicos e Mounjaro, pelo funil e pelas tags.
- Termos de pesquisa: os 10 primeiros, com "Ver mais".

## Painel Comercial: 5 telas

O código pode ser lido na aba Source do painel da Vercel, pelo navegador (deploy `dpl_4VJSyFpgkCpYTh2S1Dyr3Vzi975s`); o conector da Vercel corta os arquivos longos. As regras de comissão ainda não foram lidas. Nada dele existe no SaaS.

| Tela | O que faz |
|---|---|
| Gestão | Progresso por nível (Consolo, Mínima, Ideal, Superada), categorias, comissão, ranking das vendedoras, simulador |
| Configurações | Metas do mês, percentuais, avaliações do Google (GMB), preços de consulta |
| Previsibilidade | Consultas e cirurgias futuras, comissão projetada por vendedora |
| Painel da vendedora | Nível dela, gráfico, mural de objetivos com foto e depósitos, PDI |
| Prévia da bonificação | Lê o simulador (módulo Bonificações) e as vendas |

Metas, objetivos, fotos e PDI ficam no Vercel Blob, fora do banco: a consulta do Supabase não os traz.

## Cards propostos

| Card | Entrega | Depende de |
|---|---|---|
| GE1 | Análise CRM e os leads da Visão Geral. **Pronto.** Leads por cliente, sem nome nem celular, que nenhuma tela mostra; leitura do Kommo de hora em hora. Não precisa importar a tabela antiga | Token do Kommo, digitado pela PO no SaaS |
| GE2 | **Pronto no ambiente local.** Análise de Tráfego, com a leitura da planilha do Google Ads, e Instagram, com os mesmos avisos da produção | GE1; conta de serviço e planilha do Google Ads |
| GE3 | **Pronto no ambiente local.** Painel Comercial: Gestão, Configurações e Previsibilidade. Card Gestão e aba Bonificações passam a abrir dentro do SaaS | Ler as regras de comissão inteiras |
| GE4 | Painel da vendedora, mural, PDI e prévia da bonificação | GE3; como trazer o que está no Vercel Blob |
| GE5 | Consulta marcada na Operação atualiza o lead no Kommo, como em produção | GE1; ligar só na virada, porque grava no CRM real |

- **Tenant e acesso:** tabelas com `tenant_id`; CRM e Tráfego na permissão do Painel de Controle; Painel Comercial com permissão de gestão e outra de vendedora, que vê só o dela (`AccessResolver::restrict()`).
- **Testes:** cada indicador com dados inventados; outro cliente não aparece; sem permissão, 403; falha do Kommo ou do Google não derruba a tela.
- **Aceite:** com os mesmos dados e período, os números batem com os da produção.
- **Riscos:** dois sistemas lendo o mesmo Kommo somam no limite de chamadas; nomes de funil e etapa do Kommo estão escritos nas regras e mudam o resultado se alguém os renomear.
- **ADR:** 0022, a primeira integração com o Kommo.

## Para ligar o CRM da Pinhabel (GE1)

1. No Kommo, criar uma integração privada e gerar o token de longa duração.
2. Na plataforma: Clientes → Clínica Pinhabel → Configurar Painel de Controle. Digitar a conta, o token e os códigos: Data do agendamento `2003742`, Consulta agendada `100456727`, Site? `1994588`.
3. Os leads entram em até 1 hora. Para não esperar: `php artisan painelcontrole:crm-ler pinhabel`.

## Falhas de segurança vistas na produção (nada foi alterado)

- A senha do Painel de Controle está escrita no código que qualquer visitante baixa, e a página traz também um link de entrada automática no Painel Comercial com a senha.
- A rota que devolve os leads do Kommo (nome e celular) não pede login.
