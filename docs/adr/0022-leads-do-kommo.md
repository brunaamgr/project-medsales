# ADR 0022: Leads do Kommo no Painel de Controle

> **Data:** 16/12/2026 · Card GE1, construção autorizada pela PO ("Começar pelo CRM"). Aguarda o aceite da tela. Estende o ADR 0021.

**Contexto.** Em produção, um programa lê o Kommo de hora em hora, grava os leads numa tabela e o Painel de Controle monta a aba Análise CRM e os leads da Visão Geral. É a primeira ligação do SaaS com um CRM. A rota de produção devolve nome e celular dos leads sem pedir login.

**Decisão.**

- **O módulo `painelcontrole` ganha tabelas próprias:** `painelcontrole_leads` (funil, etapa, datas, tags e "Site?") e `painelcontrole_crm` (última leitura, erro e ordem das etapas).
- **Nome, celular e responsável não são guardados.** Nenhuma das telas os mostra. O GE5 (gravar no Kommo) procura o lead lá na hora em que precisar.
- **Só leitura.** `Crm\Kommo` só faz GET e só fala com `https://{conta}.kommo.com`, sem seguir redirecionamento.
- **Cada cliente tem a sua conexão,** configurada na plataforma (Clientes → cliente → Configurar Painel de Controle). O token fica cifrado, não volta para a tela nem vai para a auditoria, e só é salvo se o Kommo o aceitar. Trocar a conta exige o token da conta nova.
- **Os códigos do Kommo são configuração, não código:** campo "Data do agendamento", etapa "Consulta agendada" e campo "Site?".
- **Leitura pelo agendador:** `painelcontrole:crm-ler {cliente?}` roda de hora em hora e termina, sem worker.
- **Tudo ou nada.** Se uma página falhar, ou se o Kommo vier vazio, os leads que já estavam ficam e a tela avisa de quando são. Lead apagado no Kommo sai daqui.

**Regras iguais às da produção.** Data do agendamento: o campo do lead; sem ele, a última entrada na etapa "Consulta agendada" nos últimos 180 dias. Os grupos de etapas e os indicadores usam os nomes dos funis e das etapas, então renomear no Kommo muda os números, como lá. "Máximo" começa na data da mudança mais antiga, e não na da criação mais antiga: os leads criados antes disso ficam fora do total.

**Diferenças em relação à produção.**
- O último dia do período conta inteiro. Em produção ele é cortado à meia-noite, e "Mês passado" perde o último dia.
- "Consultas realizadas" considera todos os leads desde a abertura. Em produção o agrupamento só era calculado para os leads que já tinham aparecido na tela.
- Saíram os filtros e gráficos de responsável e local, que em produção já ficam escondidos.

**Tráfego (GE2).** `painelcontrole_ads` guarda, por cliente, os totais por mês e os termos de pesquisa do Google Ads, sem dado de pessoa. A tela junta esses totais com os leads do Kommo marcados "Site? = Sim"; o servidor manda só esses leads. Leads e agendamentos usam as regras da produção. Sem o Kommo ligado, aparecem com traço, e não zero. Os filtros e gráficos do Meta Ads, que em produção ficam vazios por falta de conexão, não foram copiados: fica o aviso. Como em produção, uma conta de serviço do Google lê a planilha que um script do Google Ads preenche todo dia (abas `meses` e `termos_pesquisa`). O comando `painelcontrole:ads-ler` roda de hora em hora e pede só acesso de leitura. A plataforma configura por cliente, na mesma tela do Kommo: endereço da planilha e arquivo JSON da conta, com a chave cifrada. O pedido de acesso é assinado com o OpenSSL do PHP, sem pacote novo.

**Consequências.**
- Depois do deploy: `migrate`. O agendador do servidor (`schedule:run` a cada minuto) precisa estar ligado.
- Não é preciso importar a tabela antiga: a primeira leitura traz a conta inteira.
- O token tem validade definida no Kommo. Quando vencer, a plataforma mostra "O Kommo recusou o token" e a tela avisa que os números são antigos.
- Enquanto produção e SaaS existirem juntos, os dois leem a mesma conta e dividem o limite de chamadas.
- A tela recebe todos os leads, como em produção. Serve para alguns milhares; muito acima disso, os totais devem ser calculados no servidor.
