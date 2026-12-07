# Módulo Operação · Pinhabel

> **Cards:** PB01–PB11 (ADR 0015 e 0016) · cópia congelada da Operação da Clínica Pinhabel · atualizado em 04/12/2026
>
> Mapa do legado (telas, ações, tabelas, riscos): `docs/plano/pinhabel-operacao-legado.md`. Referência das telas de produção, sem segredos: `docs/plano/legado-fonte/pinhabel-operacao/`.

**OP10 (ADR 0018):** deixou de ser um módulo à parte. Agora é a *linha Pinhabel* do módulo `operacao` (parte `app/Modules/Operacao/Pinhabel`). Base `operacao.pinhabel_painel`, e cada card é a funcionalidade `operacao.pinhabel_<tela>`, com a permissão `operacao.pinhabel_<tela>.view`. A engrenagem pede `operacao.pinhabel_configuracoes.manage`. URL, rotas `operacao_pinhabel.*`, views e tabelas não mudaram. Os nomes `operacao_pinhabel.*` abaixo são os do PB01 a PB11.

Módulo só da Pinhabel, ligado pela plataforma. Não é generalizado para outro cliente; a Operação da Mychelle é o módulo `operacao` (ADR 0012).

## Estrutura (PB01)

- **Módulo:** slug `operacao_pinhabel`, em `app/Modules/OperacaoPinhabel`. As rotas ficam em `/operacao/pinhabel`, pelo `url` do manifesto.
- **Funcionalidade:** `operacao_pinhabel.painel`, essencial.
- **Rotas (`Routes/web.php`):**
  - `GET /` é o hub;
  - `GET /{pagina}` serve `form-*`, `painel-consultora`, `agenda-cirurgias` e `solicitar-cirurgia`, com ou sem `.html`; `index.html` volta ao hub;
  - `POST /api` é a porta do `Op.callApi`.
- **Telas e permissões (`Legado/Telas.php`):**
  - Cada card e sub-card do hub do legado vira `operacao_pinhabel.<tela>.view`. A chave do legado (`agendamento`, `agenda-cirurgica`, `estoque-injetaveis`…) vai para a página em `window.OP_CONTEXTO.permissoes`, e as páginas copiadas continuam usando `data-permissao` e `Op.temPermissao`.
  - A engrenagem e a Auditoria pedem `operacao_pinhabel.configuracoes.manage`.
  - Páginas sem card abrem pela tela de que fazem parte:
    - cadastrar paciente → agendamento;
    - agenda e solicitação de cirurgia → painel cirúrgico;
    - estoque de produtos → venda de produto;
    - despesas fixas → saídas;
    - resumo financeiro → pagamentos.
- **Papéis e perfis:**
  - Super Adm e Adm recebem tudo.
  - Administração recebe todas as telas e a engrenagem.
  - Recepção e o perfil Comum recebem Agendamento e Guia, como o perfil "só agenda + guia" do legado. Cada clínica ajusta em Perfis.
- **Montagem da página (`Legado/PaginaLegado.php`):** o HTML de produção é servido com:
  - `<base href="/operacao/pinhabel/">`;
  - o contexto da pessoa;
  - a cor do cliente nas variáveis `--gold*`;
  - CSP com nonce e hash dos handlers inline.

  Na hora de servir, sem mexer no arquivo, também:
  - tira `data/catalogo.js`, as fontes do Google e o manifesto do app;
  - troca links absolutos do domínio antigo por relativos;
  - aponta `shared/`, `icons/` e `img-guia/` para `public/legado-pinhabel/`.
- **JS compartilhado (`public/legado-pinhabel/shared/operacao.js`):** muda só a camada de dados e a sessão:
  - `callApi` chama `/operacao/pinhabel/api` com o CSRF, sem token;
  - a operadora é a pessoa logada;
  - sair limpa o que a cópia guarda no aparelho (`pinhabel_*`) e sai do SaaS.
- **Hub (`Legado/Paginas/index.html`):** igual ao de produção, com estas diferenças:
  - sem a tela de senha e sem a revalidação pela lista de operadoras;
  - "← Painel" e a marca voltam ao Início;
  - marca e título vêm do cliente.

  O card Gestão abre o painel de Gestão da pessoa (PB02). O card Painel cirúrgico já fica escondido em produção. POPs e Rotinas e Scripts continuam abrindo os sistemas da Pinhabel na Vercel.
- **API (`Legado/Despachante.php`):** cada card acrescenta as ações dele, com a classe e a permissão. Ação ainda não copiada responde 422 `{erro}`, como o toast do legado mostra.
- **Menu e Início:** "Gestão Operacional" no menu e nas Áreas do sistema. O Acesso rápido mostra só telas já copiadas que a pessoa pode abrir.
- **Tela ainda não copiada:** abre `aguardando.html`, no visual da Pinhabel, com o card em que entra.

## Configurações, pacientes e operadoras (PB02)

- **Tabelas (`2026_12_15_100001_create_pin_cadastros_tables`):** todas com `tenant_id` e FK.
  - `pin_catalogos`: um item por linha, com o tipo do catálogo, valor e numerações;
  - `pin_hospitais` e `pin_emails_agenda`;
  - `pin_categorias_despesa` e `pin_subcategorias_despesa`;
  - `pin_pacientes`: dados pessoais criptografados, com hash do CPF e do telefone para busca e aviso de repetido;
  - `pin_pessoas`: "é consultora" e o painel de Gestão de cada pessoa da Equipe.
- **Ações:** `Legado/Acoes/Catalogos.php`, `CatalogoDespesas.php`, `Pacientes.php` e `Pessoas.php`, com as mesmas regras e mensagens do legado. Ler catálogos, pacientes e operadoras vale para quem entra no hub. Mudar exige `operacao_pinhabel.configuracoes.manage`. Cadastrar paciente exige uma tela que cadastra paciente na hora.
- **Operadoras:** a lista são as pessoas ativas da Equipe que entram na Gestão Operacional.
  - Nome, senha e acessos aparecem só para leitura, com link para a Equipe.
  - Grava só "é consultora" e o painel de Gestão; isso exige ver e alterar pessoas na Equipe.
  - O campo do painel só aparece para quem tem o card Gestão, como no legado.
- **Cadastrar Paciente:** a página de produção manda só o nome e recebe "telefone obrigatório (com DDD)", igual à produção. Na prática o cadastro é feito nas telas de agenda (PB03 em diante).

## Nova consulta (PB03)

- **Tabelas (`2026_12_15_100002_create_pin_consultas_entradas_tables`):**
  - `pin_consultas`: código CS, paciente (nome como no legado e `paciente_id` quando o nome bate com um cadastro), datas, consultora, médico, atendimento, tipo, local, valor, reserva, NF e status (`Ativa` ou `Cancelada`).
  - `pin_entradas`: colunas do legado (chave K-XXXXXXXX, código P, referência CS/C, data, forma, parcelas, valor, tipo, lançamento, origem, status e NF). No PB03 só a reserva grava aqui; as telas vieram no PB07.
  - A FK da consulta para a paciente é composta com `tenant_id` e não deixa apagar paciente com consulta.
- **Ações (`Legado/Acoes/Consultas.php`):** `novaConsulta` e `buscarConsultasPaciente`, com a permissão da tela Agendamento.
  - Obrigatórios e mensagem iguais ao legado ("campos obrigatórios faltando: …").
  - Reserva paga ou pagamento total com valor: uma entrada por forma de pagamento, na data do agendamento. Consulta e entradas gravam juntas ou nada grava (o legado gravava a consulta mesmo se a entrada falhasse).
  - O nome da paciente na consulta e na entrada segue o `nomeOrNull` do legado: cada palavra com maiúscula ("Maria De Souza"), diferente do cadastro de paciente ("Maria de Souza"). Em produção é assim; a busca não diferencia maiúscula.
  - O envio para o Kommo fica de fora (CRM é outro sistema da Pinhabel).

## Agendar e Fechar cirurgia (PB04)

- **Tabelas (`2026_12_15_100003_create_pin_cirurgias_tables`):**
  - `pin_agenda_cirurgica`: código CG, data, horário, paciente, telefone, convênio, hospital, procedimento, médico, descrição, observações, status e `calendar_event_id` (código do evento no Google Agenda, PB11).
  - `pin_fechamentos_cirurgia`: código C, código P, paciente, consultora, data do fechamento, data da cirurgia, valores, status e NF. A data da cirurgia é texto, como no legado: data ou "a combinar".
  - `pin_parcelas_cartao`: parcelas futuras do crédito, com a chave da entrada.
- **Ações (`Legado/Acoes/Cirurgias.php`):**
  - `agendarCirurgia`, `buscarCirurgiaDoPaciente`: tela Agenda Cirúrgica.
  - `fecharCirurgia`, `buscarCirurgiasPaciente`: tela Fechamento Cirurgia.
  - Em `Pacientes`: `buscarTelefonePaciente` (Agenda Cirúrgica) e `buscarConsultoraDoPaciente` (Fechamento).
  - `catalogoAdicionarItem` também vale para quem tem a Agenda Cirúrgica, só no tipo `procedimentos`.
- **Regras compartilhadas (`Legado/Acoes/Registros.php`):** códigos sequenciais, nome no padrão do legado, NF, formas de pagamento, entrada automática e parcelas do cartão. Consultas e Cirurgias usam; vendas e entradas vão usar.
- **Parcelas do cartão:** forma com "crédito" ou "cartão" e 2x ou mais. O valor é dividido igual e os centavos que sobram vão na última. A parcela k cai k meses depois do lançamento, no mesmo dia; quando o dia não existe, passa para o mês seguinte, como o `Date` do JavaScript (31/01 + 1 mês = 03/03).
- **Google Agenda:** se a tela manda e-mails, o evento é criado (PB11). Sem o script configurado, a tela mostra "Cirurgia salva, mas convite Calendar falhou: Google Agenda ainda não ligado no sistema".
- **Links para outros sistemas da Pinhabel:** o relógio da Agenda Cirúrgica abre a agenda cirúrgica externa. "Emitir Contrato" grava o fechamento e abre o sistema de contratos. Os dois vão sem a chave de acesso que produção mandava no endereço: abrem se a pessoa já estiver logada lá.

## Vendas e estoque de produtos (PB05)

- **Tabelas (`2026_12_15_100004_create_pin_vendas_estoque_tables`):**
  - `pin_vendas_produtos`: código PR, paciente, consultora, produto, tamanho, valor, formas (juntas com " + "), comissão, orçamento ("Fechado" ou "Em aberto"), status e NF.
  - `pin_vendas_protocolos`: código PT, paciente, consultora, protocolo (`servico`, como no legado), valor, formas, comissão, status e NF.
  - `pin_estoque_movimentos`: uma linha por compra (Entrada) ou venda (Saida), com produto, tamanho, quantidade, data, origem ("Compra", "Venda PR0001") e operadora.
  - `pin_estoque_movimentos_log`: um campo alterado por linha, e a exclusão. Fica mesmo depois que a compra sai.
- **Ações:**
  - `Legado/Acoes/Vendas.php`: `vendaProduto` (tela Venda de Produto) e `vendaServico` (tela Venda de Protocolo).
  - `Legado/Acoes/Estoque.php`: `listarEstoque`, `listarMovimentosEstoque`, `listarNumeracoesProduto`, `registrarCompraEstoque`, `listarCompras`, `atualizarCompraEstoque`, `excluirCompraEstoque`, `listarLogCompra`. Todas pedem a Venda de Produto: o estoque abre pelo relógio dela.
  - `catalogoAdicionarItem` também vale para quem tem a Venda de Produto, só no tipo `produtos`.
- **Venda de produto:** cada forma vira uma entrada "Produto" com 1 parcela; depois sai 1 unidade do estoque. Estoque negativo não bloqueia a venda; a tela mostra "Zerado". Orçamento "Em aberto" não lança pagamento nem baixa estoque.
- **Venda de protocolo:** comissão = R$ 50 × meses (1 a 6), sempre calculada no servidor. Cada forma vira uma entrada "Protocolo" com as parcelas; no crédito em 2x ou mais, gera as parcelas futuras do cartão.
- **Estoque:** saldo = entradas − saídas por produto e tamanho. Tamanho da lista do produto aparece mesmo zerado; tamanho fora da lista só aparece com saldo diferente de zero. Os tamanhos vêm da lista do produto na engrenagem; sem lista, dos já usados.
- **Histórico de movimentos:** venda fechada sem movimento real (de antes do estoque, na migração) aparece como saída só para consulta, sem contar no saldo. Orçamento em aberto não aparece: no legado aparecia.
- **Lista de protocolos:** em produção vinha do `data/catalogo.js` (o mesmo arquivo da lista pública de pacientes). A cópia manda só os protocolos, do catálogo "Serviços" da engrenagem.
- **Cancelar venda e devolver ao estoque:** pelo Painel Central, no PB09.

## Injetáveis (PB06)

- **Tabelas (`2026_12_15_100005_create_pin_injetaveis_tables`):**
  - `pin_injetaveis_produtos`: código MJ, nome, unidade de medida (mg), estoque mínimo e status (Ativo ou Inativo).
  - `pin_injetaveis_lotes`: código LT, produto, número do lote, tamanho do frasco (`dose`, "10 mg"), fabricação, validade, entrada, mg totais e disponíveis, valor por mg, valor total, fornecedor, NF e situação (Disponível, Esgotado, Vencido).
  - `pin_injetaveis_movimentos`: Entrada, Aplicação, Venda, Perda, Descarte, Ajuste e Transferência, com mg (negativo na saída), paciente e observação. Sai junto quando o lote é excluído.
  - `pin_aplicacoes_injetaveis`: uma linha por aplicação, com paciente, quantidade ("7,5 mg"), lotes usados e status. O Painel Central (PB09) lê, cancela e estorna por ela.
  - `pin_temperaturas`: local, temperatura, faixa, se ficou dentro, data, hora e operadora.
- **Ações:**
  - `Legado/Acoes/Injetaveis.php`: produtos (`cadastrar/listar/atualizar/excluirProdutoMounjaro`), lotes (`registrarEntradaLote`, `listar/atualizar/excluirLoteMounjaro`), `aplicarMounjaro`, `vendaInjetavel` e movimentos (`registrarMovimentoMounjaro`, `listarMovimentosMounjaroLote`, `atualizar/excluirMovimentoMounjaro`).
  - `Legado/Acoes/Temperaturas.php`: `registrarTemperatura`, `listarTemperaturas`, `atualizarTemperatura`.
  - Quem tem Injetáveis aplica, vende, registra temperatura e lista produtos e lotes. Cadastrar e mexer em produto, lote e movimento pede o Estoque Injetáveis (o relógio).
- **Baixa automática:** sem lote escolhido, sai do lote que vence primeiro e passa para o próximo quando acaba. Lote vencido não entra. Sem saldo, a tela recebe "estoque insuficiente: disponível X, solicitado Y" e nada é gravado.
- **Venda:** sai do lote escolhido. mg = canetas × mg do frasco; lote sem mg do frasco não vende por unidade. Cada forma de pagamento vira uma entrada "Produto" com lançamento "Venda injetável".
- **Ajuste:** com lote, soma ou tira do saldo (nunca abaixo de zero); sem lote, só registra. Transferência só registra.
- **Excluir:** movimento devolve o saldo ao lote. Lote leva os movimentos e a cópia deles fica na auditoria. Produto só sai sem lotes e sem movimentos.
- **Validade:** alerta de 30, 60 e 90 dias e "Vencido" na lista de lotes; o disponível do produto não conta lote vencido.
- **Temperatura:** faixa padrão de 2 a 8 ºC. Corrigir uma leitura é da gestão (quem não está marcada como consultora); a faixa gravada não muda na correção.

## Entradas e histórico (PB07)

- **Sem tabela nova:** usa `pin_entradas` e `pin_parcelas_cartao`.
- **Ações (`Legado/Acoes/Entradas.php`):**
  - Tela Entradas: `recebimento`, `cirurgiasEmAbertoPaciente`, `consultasEmAbertoPaciente` (e `cadastrarPaciente`).
  - Tela Histórico de entradas (o relógio): `listarEntradas`, `atualizarEntrada`, `cancelarEntrada`, `auditarInconsistencias`.
- **Lançar:** uma entrada por forma de pagamento; a NF fica só na primeira. O tipo (Cirurgia, Consulta, Produto, Protocolo) vem do tipo de lançamento ("Reserva consulta" → Consulta) ou, sem ele, do código vinculado (C, CS, PR, PT). Crédito em 2x ou mais gera as parcelas futuras do cartão.
- **Em aberto:** cirurgia fechada e não cancelada com valor menos as entradas ativas daquele código acima de zero; consulta não cancelada, com valor, e saldo acima de R$ 0,01. A paciente é achada pelo nome exato, sem diferenciar maiúsculas. Com um só item em aberto (ou um só da categoria do tipo de lançamento) a tela vincula sozinha.
- **Histórico:** todas as entradas, as canceladas tachadas e fora da soma. Tipo e paciente filtram no servidor; período, mês e as visões Faturamento e Fluxo de caixa (parcelas espalhadas pelos meses) ficam na tela.
- **Editar:** muda só os campos enviados; o vínculo não se edita (cancela e lança de novo). A NF troca direto na lista.
- **Cancelar:** status "Cancelada"; nada é apagado.
- **Auditar:** só leitura. Entradas ativas com tipo e código que não combinam (Consulta com C0009) e as que têm tipo mas estão sem vínculo.
- **Como em produção:** editar ou cancelar não mexe nas parcelas futuras do cartão já geradas.

## Saídas e despesas fixas (PB08)

- **Tabelas:** `pin_saidas`, `pin_despesas_fixas` e `pin_beneficiarios`, todas com `tenant_id`. A saída guarda o id da despesa fixa que a gerou sem FK: remover o modelo mantém as saídas lançadas.
- **Ações:**
  - Tela Saídas (`Legado/Acoes/Saidas.php` e `Legado/Acoes/Despesas.php`): `despesa`, beneficiários (`listar`, `cadastrar`, `atualizar`, `remover` e `finalizarBeneficiario`) e despesas fixas (`listar`, `cadastrar`, `atualizar`, `removerDespesaFixa` e `gerarPendentesDespesasFixas`).
  - Tela Histórico de saídas (o relógio): `listarSaidas`, `atualizarSaida`, `cancelarSaida`.
- **Beneficiário:** um por nome, sem diferenciar maiúsculas. Criado no uso; sem padrão, grava a categoria e a subcategoria da saída como padrão. "Várias categorias" (`semPadrao`) nunca grava padrão.
- **Gerar pendentes:** só pelo botão, para os próximos 60 dias a partir de hoje (fuso de São Paulo). Mensal: dia do vencimento nos três meses (dia 31 vira o último dia do mês). Semanal: o dia da semana. Semestral e anual: 6 ou 12 meses depois da última gerada; sem histórico, a primeira data na janela. Não duplica (modelo + data) e pula os pausados. A saída nasce com "pendente de confirmação".
- **Histórico:** todas as saídas, as canceladas tachadas e fora da soma. Total operacional separado de Retiradas (sócios); visões Fluxo de caixa e Competência ficam na tela. Pendente confirma no ✓.
- **Editar:** muda só os campos enviados; nos campos novos (categoria, beneficiário, observação, competência, vencimento) mandar vazio limpa.
- **Cancelar:** status "Cancelada"; nada é apagado.

## Painel Central e Painel cirúrgico (PB09)

- **Tabela:** `pin_pedidos_cirurgia` (código PC, data do pedido, paciente, convênio, status, consultora, observações, histórico, concluído), com `tenant_id`.
- **Ações:**
  - Painel Central (`Legado/Acoes/PainelCentral.php`, mais editar e cancelar em `Cirurgias.php` e `Consultas.php`): `listarControlePagamentos`, `listarControlePagamentosConsultas`, `financeiroDaReferencia`, `buscarAgendamentoLigado`, as listas de vendas e aplicações, e editar e cancelar cirurgia, consulta, venda de produto, venda de protocolo e aplicação.
  - Painel cirúrgico (`Legado/Acoes/PainelCirurgico.php`): `listarAgendaConsultora`, `atualizarPelaAgenda`, `cancelarPelaAgenda`, e listar, criar e atualizar pedido de cirurgia. Convênio se cadastra e remove na própria tela.
  - Resumo financeiro: usa `listarEntradas` e `listarSaidas`, com as permissões dos dois históricos.
- **Pago e em aberto:** valor menos as entradas não canceladas daquele código. Cirurgias e consultas canceladas saem do painel.
- **Editar cirurgia:** muda só o que veio. Data, horário, hospital, procedimento, médico, telefone, descrição, observações e convênio vão também para o agendamento ligado: o do código CG enviado ou, sem ele, o próximo agendamento ativo da paciente (nome igual, de hoje em diante).
- **Cancelar cirurgia:** com pagamento lançado, responde "precisa confirmar" com o total; só cancela com a confirmação. O pagamento continua na cirurgia cancelada. O agendamento ligado também fica Cancelado.
- **Cancelar venda de produto:** devolve 1 unidade ao estoque (movimento "Estorno venda PRxxxx"), só na primeira vez. Orçamento em aberto não devolve, porque não baixou.
- **Cancelar aplicação:** devolve as doses a cada lote de onde saíram, com um movimento "Ajuste", só na primeira vez.
- **Agenda da consultora:** com cirurgia fechada ativa da paciente, editar e cancelar seguem o Painel Central (inclusive o aviso de pagamento); sem fechamento, mexe só na agenda.
- **Google Agenda:** editar move o evento e cancelar exclui (PB11).

## Auditoria e Guia (PB10)

- **Auditoria** (`Legado/Acoes/Auditoria.php`, ação `listarAcoes`): abre pela engrenagem; só quem gerencia as Configurações. Não tem tabela própria: lê o registro de auditoria do SaaS (append-only, só do tenant atual), apenas os eventos `operacao_pinhabel.*`.
  - Cada evento vira uma linha: data e hora, operador (nome do usuário), ação (CRIAR, EDITAR, CANCELAR, REMOVER, pelo fim do evento), tipo (Cirurgia, Consulta, Agendamento, Entrada, Saída, Venda Produto, Venda Protocolo, Aplicação, Pedido Cirurgia; os demais com o nome do grupo, como Catálogo ou Despesa fixa), referência "código · nome" e detalhes "Campos: …".
  - A referência vem do registro como está hoje (nome atual da paciente). Eventos sem registro (catálogo, e-mails da agenda) mostram o item do próprio evento.
  - Filtros: busca na referência, tipo, ação, período (dia de São Paulo). Mais recentes primeiro; limite padrão 200, máximo 2000 (a tela pede 500).
- **Guia** (`form-guia`): página estática copiada de produção. As 8 capturas do CRM ficam em `Legado/Guia/` (fora de `public/`) e são servidas por `/operacao/pinhabel/img-guia/{arquivo}.png` só com login e a tela Guia. O link para POPs e Rotinas continua externo, como em produção.

## Google Agenda (PB11, ADR 0016)

- **Como funciona:** o SaaS chama o mesmo mini script do Google (Apps Script) que a produção usa, no mesmo formato (`Legado/GoogleAgenda.php`): JSON em `text/plain` com a chave.
  - Agendar com e-mails marcados: cria o evento "Paciente | Procedimento", com o endereço do hospital, e grava o `calendar_event_id`.
  - Editar a cirurgia (Painel Central ou agenda da consultora com fechamento): move o evento. Sem evento, cria com os e-mails ativos da agenda e responde `criado`.
  - Cancelar (Painel Central ou agenda da consultora): exclui o evento. "Evento não encontrado" conta como excluído.
  - Editar pela agenda da consultora sem fechamento não mexe no evento, como em produção.
- **Configuração:** a plataforma cadastra o endereço e a chave em *Clientes › Operação · Pinhabel › Configurar* (`settings.operacao_pinhabel_google`, chave criptografada, nunca mostrada). Só `script.google.com` (ajustável em `OPERACAO_PINHABEL_GOOGLE_HOSTS`). Sem configuração, nada sai do sistema e a tela recebe "Google Agenda ainda não ligado no sistema".
- **Envio e fila:** a ação deixa o envio em `pin_google_fila` na mesma transação; o Despachante envia logo depois de gravar (até 5 s) e põe o resultado em `calendar`. O que falha fica na fila, com o motivo "(nova tentativa automática em até 5 minutos)", e `operacao-pinhabel:google-reenviar` tenta de novo a cada 5 minutos, até 30 vezes. Cancelar antes do reenvio descarta o pendente. A tela da plataforma mostra quantos envios estão pendentes e o último erro.
- **Virada:** o script de produção só deve ser cadastrado no SaaS quando a Vercel deixar de ser usada; com os dois ligados, os dois criam eventos.

## Depois da cópia

Todas as telas e ações usadas pela Operação da Pinhabel estão no SaaS. Falta a importação autorizada dos dados de produção (com os `calendar_event_id`, o histórico da auditoria e o de injetáveis), em card próprio.
