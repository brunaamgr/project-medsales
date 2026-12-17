# Pinhabel: sistemas externos que viram módulos

> Ordem e plano do PB16 aceitos pela PO em 15/12/2026. PB16 implementado, aguardando aceite. Decisão dela: o SaaS fica idêntico à produção, e todo link que hoje leva a outro sistema vira módulo dentro do SaaS, com o mesmo método da Operação (ler tudo, copiar a tela, trazer as regras para o servidor, dados por cliente).
> Detalhe de cada sistema: [`mapeamento-legado/pinhabel.md`](mapeamento-legado/pinhabel.md).

## Ordem proposta

| # | Sistema (endereço atual) | O que faz | O que já temos | O que falta para ler tudo |
|---|---|---|---|---|
| 1 | Agenda dos médicos (`agendacirurgica.`) | Lista de cirurgias, só leitura, com filtros | Todos os dados (`pin_agenda_cirurgica`) | Nada: lido inteiro no PB16 |
| 2 | Gestão / Painel Comercial (`gestao.`, `painelcomercial.`) | Metas, comissões, previsibilidade, painel da vendedora, objetivos e PDI | Cirurgias, consultas, vendas e aplicações | Código: está no GitHub `clinica-pinhabel`, branch `melhorias-financeiro-saidas` |
| 3 | Bonificações (`calculodebonificacoes.`) | Simulador da bonificação; a prévia da Gestão lê o resultado dele | Nada | Lido na 1ª análise |
| 4 | Painel Central / dashboards (`painelcentral.`) | 10 dashboards ativos: visão geral, agendamentos, financeiro, consultoras etc. | Os dados da Operação; não temos leads do Kommo nem Google Ads | Lido na 1ª análise; regras do servidor a reler |
| 5 | POPs e Rotinas (`poperotinas.`) | POPs, rotinas com check diário, jornada, histórico | Nada | Lido na 1ª análise |
| 6 | Scripts (`scripts.`) | Scripts e vídeos por profissional, jornada | Nada | Lido na 1ª análise |
| 7 | Devolutivas / Acompanhamento Comercial (`devolutivascomercial.`, `acompanhamentocomercial.`) | Feedback das conversas, gargalos, modo reunião | Nada | Código atrás de login; integração com o Kommo e notificações |
| 8 | Termos / Contratos (`termos.`) | Modelos, emissão por paciente, assinatura pela ZapSign | Pacientes | Código atrás de login; conta ZapSign |
| 9 | Precificação (`precificacao.`) | Custos, encargos, preço, estoque | Injetáveis | Lido na 1ª análise; os dados digitados ficam no navegador de quem usa |

Por que esta ordem: 1 e 2 leem o que a Operação já grava, então deixam de depender da Vercel assim que a equipe passar a lançar no SaaS. 7 e 8 dependem de serviços de fora (Kommo, ZapSign). 9 é o maior e tem dados fora de banco.

Ficam fora: o site e a política de privacidade (não são sistema da clínica). A Calculadora (`calculadora.`) não está na lista de links do cliente; entra só se a PO pedir.

## Situação em 15/12/2026

| Sistema | Situação |
|---|---|
| Agenda dos médicos | Pronta (PB16), aguardando aceite |
| Bonificações, Painel Central, POPs, Scripts, Precificação | Prontos no ambiente local (ADR 0021), aguardando aceite |
| Gestão / Painel Comercial | GE3 (Gestão, Configurações e Previsibilidade) pronto no ambiente local; falta o GE4: [`pinhabel-gestao.md`](pinhabel-gestao.md) |
| Devolutivas | Não iniciado: falta o login da PO para ler; depende do Kommo |
| Termos / Contratos | Não iniciado: falta o login da PO para ler; depende da ZapSign |
| Aba CRM do Painel Central | Pronta no ambiente local (GE1, ADR 0022), aguardando aceite; falta o token do Kommo |
| Abas Tráfego e Instagram do Painel Central | Prontas no ambiente local (GE2, [`pinhabel-gestao.md`](pinhabel-gestao.md)); o Instagram só tem o aviso, como em produção |
| Importar o que já está cadastrado nesses sistemas | Comando `pinhabel:importar-sistemas` pronto e testado com dados fictícios (16/12/2026); falta a PO rodar `pinhabel-sistemas-exportar.sql` e importar |

## Como cada um entra

- A Agenda dos médicos é um card da linha Pinhabel da Operação, porque só lê a tabela dela.
- Os demais são módulos próprios, ligados por cliente pela plataforma, com permissão por tela. O primeiro deles exige um ADR.
- Login, senha e acessos são sempre os do SaaS. Saem as senhas compartilhadas, os códigos na URL e as APIs sem autenticação dos sistemas antigos.
- Os links do hub passam a abrir o módulo quando ele for aceito. Até lá, continuam indo para a Vercel.

## PB16: Agenda dos médicos

**Objetivo.** O botão Calendário (Agenda Cirúrgica) e o relógio da tela Agendar Cirurgia abrem a agenda dentro do SaaS, sem código e sem sair para a Vercel.

**Como é a tela.** Cabeçalho com "atualizado em" e botão Atualizar. Atalhos Próximas (padrão), Hoje, Próximos 7 dias, Próximos 30 dias e Tudo. Busca por paciente, De e Até, total de cirurgias no filtro, limpar filtros e a lista separada por data. Nada é editável.

**Ajuste na implementação.** A tela também abre para quem tem o Painel cirúrgico ou a Agenda Cirúrgica, porque é neles que ficam os botões que levam a ela, como em produção.

**Arquivos.** Página nova em `Pinhabel/Legado/Paginas/`, `Legado/Telas.php`, `Legado/Despachante.php`, ação de leitura em `Legado/Acoes/PainelCirurgico.php`, links em `agenda-cirurgias.html` e `form-agendar-cirurgia.html`, referência em `legado-fonte/`, testes, documentação.

**Tenant e acesso.** Sem tabela nova. Só cirurgias do cliente da sessão. Permissão nova "Agenda dos médicos", só leitura, desmarcada até a gestão liberar em Perfis. Quem tem só ela não vê valores nem edita nada.

**Testes.** Os atalhos e filtros; cirurgia cancelada tratada como em produção; sem permissão recebe 403; outro cliente não aparece; a resposta só traz os campos que a tela usa.

**Aceite.** Um médico entra com o login dele e vê só a agenda; o botão Calendário e o relógio abrem essa tela; a lista bate com a de produção para os mesmos dados.

**Riscos.** Hoje o médico abre por um link com código, sem login. No SaaS ele passa a ter login próprio (cadastro na Equipe com link de primeiro acesso, PB13). Enquanto a equipe lançar cirurgias só na Vercel, a agenda do SaaS mostra o que foi importado, não o dia a dia.
