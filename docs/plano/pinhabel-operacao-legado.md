# Operação da Clínica Pinhabel: mapa do legado para a cópia (PB01, ADR 0015)

Leitura em 04/12/2026, somente leitura:

- **Telas.** Arquivos estáticos públicos de `operacaopinhabel.medsalesbr.com`, do deploy de produção de 02/12/2026. A referência, sem segredos, está em `docs/plano/legado-fonte/pinhabel-operacao/`.
- **Servidor.** Lista de arquivos do `painel-operacao-deploy` (deploy de 15/11/2026).
- **Banco.** Estrutura das tabelas do Supabase `xgyv`: nomes e quantidade de linhas, sem ler dados.

Mapa geral do grupo Pinhabel: `docs/plano/mapeamento-legado/pinhabel.md`.

## Como o legado funciona

- **Telas.** HTML, CSS e JS puros, sem build e PWA. Todas carregam `shared/operacao.js`, que traz o cliente da API, a busca de pacientes, a sessão da operadora, as permissões e a formatação.
- **Acesso às tabelas.** As telas não falam com o banco. Tudo passa por `Op.callApi(acao, dados)`, que faz `POST {acao, dados, operador, token}` para a ponte `painel-operacao-deploy/api/operacao`. A ponte valida um token fixo que **está no próprio JS público** e chama as regras em `lib/*.mjs`, que gravam no Supabase `xgyv`.
- **Regras de negócio.** Ficam no servidor (`lib/*.mjs`): IDs legados P/C/CS/CG/PR/PT, parcelas de cartão, FIFO dos injetáveis, auditoria e convite no Google Agenda. Por isso cada card lê as regras do arquivo correspondente no painel da Vercel (aba Source), só leitura, antes de copiar. A ferramenta da Vercel devolve só os primeiros 2 KB de cada arquivo.
- **Login.** Nome e senha da operadora, com hash SHA-256 na tabela `operadores`/`acessos`. As permissões são 15 chaves de card mais 3 sub-chaves; ter todos os cards marcados equivale a ser admin. O Painel da consultora tem um "código de quiosque" à parte.

## Telas → permissão no SaaS → card

Permissão = `operacao_pinhabel.<tela>.view`; engrenagem = `operacao_pinhabel.configuracoes.manage`.

| Tela no SaaS | Chave do legado | Página | Ações da API que a página chama | Card |
|---|---|---|---|---|
| `agendamento` | agendamento | `form-nova-consulta` | buscarConsultasPaciente, cadastrarPaciente, listarCatalogo, novaConsulta | PB03 |
| (mesma) | (sem card no hub) | `form-cadastrar-paciente` | cadastrarPaciente | PB02 |
| `cirurgica` | cirurgica | `form-fechar-cirurgia` | buscarCirurgiasPaciente, buscarConsultoraDoPaciente, cadastrarPaciente, fecharCirurgia | PB04 |
| `agenda_cirurgica` | agenda-cirurgica | `form-agendar-cirurgia` | agendarCirurgia, buscarCirurgiaDoPaciente, buscarTelefonePaciente, cadastrarPaciente, catalogoAdicionarItem, listarEmailsAgenda | PB04 |
| `painel_cirurgico` | painel-cirurgico | `painel-consultora` (+ `agenda-cirurgias`, `solicitar-cirurgia`) | listarAgendaConsultora, atualizarPelaAgenda, cancelarPelaAgenda; criar/atualizar/listarPedidosCirurgia, catalogoAdicionarItem, catalogoRemoverItem, listarCatalogo | PB09 |
| `venda_produto` | venda-produto | `form-venda-produto` (+ `form-estoque`) | vendaProduto, listarNumeracoesProduto, cadastrarPaciente; estoque: registrar/atualizar/excluirCompraEstoque, listarCompras, listarEstoque, listarLogCompra, listarMovimentosEstoque, catalogoAdicionarItem | PB05 |
| `venda_protocolo` | venda-protocolo | `form-venda-servico` | vendaServico, cadastrarPaciente | PB05 |
| `injetaveis` | injetaveis | `form-aplicacao-mounjaro` | aplicarMounjaro, vendaInjetavel, listarLotesMounjaro, listarProdutosMounjaro, listarTemperaturas, registrarTemperatura, atualizarTemperatura, cadastrarPaciente | PB06 |
| `estoque_injetaveis` | estoque-injetaveis (sub) | `form-estoque-mounjaro` | registrarEntradaLote, atualizar/excluirLoteMounjaro, registrar/atualizar/excluirMovimentoMounjaro, excluirProdutoMounjaro, listarLotesMounjaro, listarMovimentosMounjaroLote, listarProdutosMounjaro (+ cadastrar/atualizar produto) | PB06 |
| `entradas` | entradas | `form-entradas` | recebimento, cirurgiasEmAbertoPaciente, consultasEmAbertoPaciente, cadastrarPaciente | PB07 |
| `historico_entradas` | historico-entradas (sub) | `form-listar-entradas` | listarEntradas, atualizarEntrada, cancelarEntrada, auditarInconsistencias | PB07 |
| `saidas` | saidas | `form-saidas` (+ `form-despesas-fixas`) | despesa, listarDespesasFixas, listarCatalogo; despesas fixas: cadastrar/atualizar/removerDespesaFixa, gerarPendentesDespesasFixas; beneficiários: listar/cadastrar/finalizar/removerBeneficiario | PB08 |
| `historico_saidas` | historico-saidas (sub) | `form-listar-saidas` | listarSaidas, atualizarSaida, cancelarSaida | PB08 |
| `pagamentos` | pagamentos | `form-controle-pagamentos` (+ `form-resumo-financeiro`) | listarControlePagamentos(+Consultas), listarVendasProduto, listarVendasProtocolo, listarAplicacoesMounjaro, listarPedidosCirurgia, financeiroDaReferencia, buscarAgendamentoLigado, atualizar/cancelar Cirurgia, Consulta, VendaProduto, VendaProtocolo, AplicacaoMounjaro, listarOperadores; resumo: listarEntradas, listarSaidas | PB09 |
| `guia` | guia | `form-guia` | (nenhuma; imagens em `img-guia/`) | PB10 |
| (engrenagem) | configuracoes | modal do `index` + `form-auditoria` | listarCatalogo, catalogoAdicionarItem/Renomear/Remover/EditarProduto, cadastrar/removerCategoriaDespesa e Subcategoria, listarCatalogoDespesa, seedCatalogoDespesa, listar/salvar/removerEmailAgenda; auditoria: listarAcoes | PB02 (auditoria: PB10) |
| links | comercial | cards do hub | (abrem outros sistemas da Pinhabel, que ficam na Vercel) | PB02 (endereço configurável) |

São 95 ações diferentes no total.

Comuns a quase todas as telas, via `shared/operacao.js`:
- `listarPacientes` e `cadastrarPaciente`. O cadastro avisa quando o telefone já é de outro paciente e permite confirmar.
- `listarCatalogo` e `listarOperadores`.

## Muda no SaaS (como na Mychelle, ADR 0012)

- **Login e operadoras.** Login, sair e operadoras são do SaaS. Somem do legado:
  - a senha por operadora;
  - o cadastro de operadoras com as 15 chaves (`adminUpsertOperador`, `adminRemoverOperador`, `adminListarOperadores`);
  - o código de quiosque do Painel da consultora.

  As pessoas ficam em Equipe e o acesso em Perfis. A flag "é consultora" vira dado da Pinhabel no PB02, porque é usada nos filtros.
- **Porta da API.** `Op.callApi` passa a ser `POST /operacao/pinhabel/api {acao, dados}`, sem token: vale a sessão do SaaS mais o CSRF. A permissão de cada ação é checada no servidor.
- **Fallback offline.** `data/catalogo.js` (nomes de pacientes públicos) e o fallback offline saem. A busca de pacientes vem do servidor.
- **Fontes.** As fontes do Google (Cormorant Garamond e Poppins) passam a ser servidas pelo próprio SaaS, porque a CSP não permite CDN.
- **Marca e links.** Marca e cor vêm da identidade visual do cliente. Os links para outros sistemas da Pinhabel passam a ser configuração, sem endereço fixo no código.

### Como ficou no PB01

- POPs e Rotinas e Scripts eram links fixos para os sistemas da Pinhabel na Vercel; saíram do hub no PB15, como em produção.
- O card Gestão fica escondido até o PB02 (`urlGestao`).
- O card Painel cirúrgico também fica escondido em produção (`display:none`, nada o liga), então a cópia fica igual.
- No hub, a pré-carga de catálogos (`listarCatalogo`) recebe 422 e falha em silêncio até o PB02. Não aparece nada para a pessoa.

### Como ficou no PB02

- Catálogos, hospitais, e-mails da agenda, categorias de despesa, pacientes e operadoras gravam em tabelas `pin_*`.
- Não há `pin_medicos`: a aba Médicos usa o catálogo `medicos`, como em produção.
- A tela Operadoras não cria pessoa, não troca senha e não marca acessos. "+ Cadastrar na Equipe" leva à Equipe, e os acessos aparecem marcados conforme o Perfil.
- A página Cadastrar Paciente de produção manda só o nome e recebe "telefone obrigatório (com DDD)". A cópia faz o mesmo.
- O card Gestão aparece para quem tem endereço gravado. O endereço precisa ser https de clinicapinhabel.com.br ou medsalesbr.com.

### Como ficou no PB03

- A Nova consulta grava em `pin_consultas` e, com reserva paga ou pagamento total, em `pin_entradas`.
- Produção manda cada consulta para o Kommo (lead por telefone, etapa "Consulta agendada"). A cópia não manda: o CRM continua fora da Operação.
- Consulta e entradas da reserva gravam juntas. Em produção a consulta ficava gravada mesmo se a entrada falhasse.

### Como ficou no PB04

- Agendar e Fechar cirurgia gravam em `pin_agenda_cirurgica`, `pin_fechamentos_cirurgia`, `pin_entradas` e `pin_parcelas_cartao`.
- O Painel cirúrgico passou para o PB09. Editar e excluir pela agenda da consultora chamam `atualizarCirurgia` e `cancelarCirurgia`, as mesmas ações do Painel Central.
- Google Agenda virou o card PB11. Em produção, o convite sai por um Apps Script na conta Gmail da clínica, com URL e token em variáveis da Vercel. Sem a agenda, a cirurgia grava e a tela avisa, como o legado faz sem a agenda configurada.
- "Atualizar telefone do cadastro": a tela manda o pedido e o servidor de produção ignora. A cópia também ignora.
- Os links para a agenda cirúrgica externa e para o sistema de contratos ficam sem a chave de acesso.

### Como ficou no PB05

- Venda de Produto, Venda de Protocolo e Estoque gravam em `pin_vendas_produtos`, `pin_vendas_protocolos`, `pin_estoque_movimentos`, `pin_estoque_movimentos_log`, `pin_entradas` e `pin_parcelas_cartao`.
- A lista de protocolos da Venda de Protocolo vem do catálogo "Serviços" da engrenagem, e não do `data/catalogo.js`.
- Bug de produção corrigido na cópia: a tela do Estoque cadastra produto mandando `nome`, e o servidor só lia `item` ("tipo e item obrigatórios").
- Bug de produção mantido (cópia fiel do `shared/custom-select.js`): na Venda de Produto, "Dividir em 2 formas de pagamento" só registra se uma forma única foi escolhida antes. Sem isso, a tela diz "Preencha os campos obrigatorios".
- Fica para o PB09: cancelar ou editar venda (Painel Central), com a devolução ao estoque. A ferramenta de limpeza única do estoque de produção (`reconciliarEstoqueProdutos`) fica para a migração dos dados.

### Como ficou no PB06

- Registro de Aplicações, Venda de Injetáveis, Estoque Injetáveis e temperatura gravam em `pin_injetaveis_produtos`, `pin_injetaveis_lotes`, `pin_injetaveis_movimentos`, `pin_aplicacoes_injetaveis`, `pin_temperaturas` e `pin_entradas`.
- O histórico próprio do legado (`mounjaro_auditoria`) vira a auditoria do SaaS. A tela de consulta (`listarAuditoriaMounjaro`) fica para o PB10.
- Excluir produto que tem movimento sem lote também é recusado, com mensagem própria da cópia: no SaaS o movimento aponta para o produto e não pode ficar órfão.
- Fica para o PB09: cancelar ou editar aplicação e venda de injetável pelo Painel Central, com a devolução ao lote.

### Como ficou no PB07

- Entradas e Histórico de entradas gravam em `pin_entradas` e `pin_parcelas_cartao`. As views `vw_cirurgias_em_aberto` e `vw_consultas_em_aberto` do Supabase viraram cálculo no servidor, com a mesma regra.
- Bug de produção mantido (cópia fiel do `shared/operacao.js`): o Editar do histórico abre com o "Tipo de lançamento" vazio, porque a lista chega depois de a tela tentar preencher. Se a pessoa salvar sem escolher de novo, o tipo de lançamento da entrada fica vazio.
- Comportamento de produção mantido: editar ou cancelar uma entrada não ajusta as parcelas futuras do cartão.
- Fica para o PB09: `financeiroDaReferencia` (detalhe financeiro no Painel Central). As ferramentas de limpeza únicas de produção (deduplicação, vínculo de entradas órfãs, preenchimento do tipo de lançamento) ficam para a migração dos dados.

### Como ficou no PB08

- Saídas, Histórico de saídas e Despesas fixas gravam em `pin_saidas`, `pin_despesas_fixas` e `pin_beneficiarios`. A tabela `beneficiarios` aparece na lista do PB02, mas foi criada aqui, junto com a tela que a usa.
- As pendentes das despesas fixas só são geradas pelo botão "Gerar pendentes (60 dias)", como em produção; não há rotina agendada.
- `despesa_fixa_id` da saída fica sem FK, como no legado: remover o modelo mantém as saídas já lançadas (o histórico mostra o vínculo vazio).
- Comportamento de produção mantido: o link "Despesas fixas" na tela Saídas só aparece para gestão, mas o servidor exige só a permissão de Saídas.

### Como ficou no PB09

- As views `vw_controle_pagamentos` e `vw_controle_pagamentos_consultas` do Supabase viraram cálculo no servidor, com a mesma regra. Pedidos de cirurgia gravam em `pin_pedidos_cirurgia`.
- O código de quiosque do Painel da consultora saiu: vale o login do SaaS. O botão "Sair" dessa página continua o de produção e mostra a tela do código; recarregar a página volta ao painel.
- Diferença de produção (correção): cancelar uma venda de produto que era orçamento em aberto não devolve unidade ao estoque. Em produção devolvia, criando estoque que não existia.
- O fluxo antigo de estoque simples dos injetáveis (mg sem lote) não existe no SaaS: só as aplicações com lote devolvem doses ao cancelar.
- Comportamentos de produção mantidos:
  - o pagamento fica lançado na cirurgia cancelada;
  - editar produto ou numeração de uma venda não mexe no estoque, e editar uma aplicação não mexe nos lotes;
  - sem o código do agendamento, o agendamento ligado é achado pelo nome da paciente (pode pegar uma homônima);
  - no modal da Agenda Cirúrgica, o seletor de data aparece vazio, mas a data está preenchida (mesmo `date-picker.js` de produção);
  - o link "Calendário" da Agenda Cirúrgica aponta para outro sistema da Pinhabel.
- Google Agenda (criar, mover e apagar o evento) fica para o PB11.

### Como ficou no PB10

- A tabela `acoes` do Supabase não foi recriada: a Auditoria lê o registro de auditoria do SaaS, que cada ação da Operação já grava desde o PB02. O histórico de produção (`acoes`, 2.501 linhas, e `mounjaro_auditoria`, 259) entra com a migração dos dados.
- `listarAuditoriaMounjaro` não foi copiada: nenhuma tela de produção a chama.
- Diferenças de produção:
  - a referência mostra o nome atual do registro, não o nome gravado na hora da ação;
  - os detalhes listam os campos alterados ("Campos: …"), porque o registro do SaaS guarda antes e depois, não um texto livre;
  - as imagens do Guia (capturas do CRM com telefones e primeiros nomes) saíram da pasta pública e pedem login e a tela Guia.
- Achado no core, não corrigido neste card: a máscara de campos sensíveis do registro de auditoria compara por pedaço do nome, então campos como `data_cirurgia` (contém "rg") aparecem como `[mascarado]` no antes e depois. O nome do campo continua nos detalhes.
- Comportamentos de produção mantidos: a Auditoria abre só para a gestão (engrenagem); o link de POPs e Rotinas no Guia continua externo.

### Como ficou no PB11

- `api/_calendar.mjs` virou `Legado/GoogleAgenda.php`, com o mesmo script do Google e o mesmo formato (criar, mover, excluir). Endereço e chave do script não foram copiados da Vercel: a plataforma cadastra na virada (ADR 0016).
- Diferença de produção (melhoria aceita pela PO): o envio que falha fica em `pin_google_fila` e é reenviado a cada 5 minutos; produção só avisava.
- `sincronizarAgendasCalendar` (sincronização em lote) não foi copiada: nenhuma tela de produção a chama.
- Comportamentos de produção mantidos: falha do Google não impede a cirurgia; sem evento, editar cria um com os e-mails ativos; editar pela agenda da consultora sem fechamento não mexe no evento.

### Como ficou no PB16

- `agenda-medicos` é a página de `agendacirurgica.clinicapinhabel.com.br`, com o `medico.js` dela. Saem o endereço e a chave da API e o código na URL; entra o botão Painel.
- `listarAgendaMedicos` segue a visão `vw_agenda_medicos`: tudo menos status "Cancelada", sem valores. Não devolve `medico` nem `status`, que a tela não usa, nem cirurgia sem data.
- Comportamento de produção mantido: mostra as cirurgias de todos os médicos da clínica, não só as de quem entrou.

## Tabelas do legado usadas pela Operação (Supabase `xgyv`)

Viram tabelas `pin_*` no SaaS, com `tenant_id`. Cada card cria as suas.

| Área | Tabelas (linhas hoje) | Card |
|---|---|---|
| Cadastros | pacientes (9.241), catalogos (114), hospitais (5), medicos (2), emails_agenda (9), operadores (3), acessos (2), catalogo_categorias_despesa (22), catalogo_subcategorias_despesa (317), beneficiarios (62) | PB02 |
| Consultas | consultas (1.464) | PB03 |
| Cirurgias | agenda_cirurgica (111), fechamento_cirurgia (125) | PB04 |
| Pedidos de cirurgia | pedidos_cirurgia (24) | PB09 |
| Vendas e estoque de produtos | vendas_produtos (269), vendas_servicos (24), estoque_movimentos (206) | PB05 |
| Injetáveis | aplicacoes_mounjaro (160), mounjaro_produtos (5), mounjaro_lotes (13), mounjaro_movimentos (143), mounjaro_auditoria (259), temperaturas (206), estoque_mounjaro (3) | PB06 |
| Financeiro | entradas (2.743), parcelas_cartao (246), saidas (220), despesas_fixas (0), orcamentos (0) | PB07, PB08 |
| Auditoria | acoes (2.501) | PB10 (a tela lê a auditoria do SaaS; o histórico vem na migração) |

Ficam fora da Operação, porque são de outros sistemas da Pinhabel:
- precificação, POPs e rotinas, scripts, termos e contratos;
- CRM/Kommo (`leads_crm`, `kommo_debug`);
- simulador de bonificação, calculadora (`calc_estado`) e painel comercial;
- as tabelas `operacao_*` novas e vazias, de um estoque reescrito que ainda não está em uso.

## Riscos vistos em produção (só registro, nada foi mexido)

- O token da API ponte está no JS público. Quem tiver o endereço chama todas as ações sem login.
- O `index` de produção traz em comentário a senha da gestora em texto puro.
- `data/catalogo.js` é público e tem centenas de nomes completos de pacientes.
- O `/api/crm` da ponte expõe os leads do Kommo sem autenticação.
- O JS público do Fechamento de cirurgia traz a chave de acesso do sistema de contratos (`termos.clinicapinhabel.com.br`, parâmetro `k`). Quem abre a página consegue a chave.
