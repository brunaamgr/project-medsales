# Ficha da paciente — especificação do legado (`acompanhamento-mychelle`)

> Fonte: repositório legado `dra-mychelle-amaral/acompanhamento-mychelle` (Next.js + Supabase), branch `master`, lido somente leitura em 2026-12-01.
> Objetivo: reproduzir a ficha no SaaS Laravel. Cada seção/aba vira uma funcionalidade liberável por cliente (ver §7).
> Convenção: textos entre aspas são rótulos/mensagens **literais** do código. "(não confirmado)" = não ficou claro no código lido.
> Nenhum segredo, e-mail real, nome de paciente ou uuid de cliente foi copiado. O legado usa uma constante `CLINICA_ID` (id fixo do cliente) — no SaaS isso vira `tenant_id` do `TenantContext`.

---

## 1. Visão geral

### 1.1 Rota e montagem
- Rota: `/painel/pacientes/[id]` (`src/app/painel/pacientes/[id]/page.tsx`, client component dentro de `<Suspense>`).
- A página carrega a ficha com `carregarFicha(sb, id, hoje)` (hoje = data de São Paulo, `hojeSP()`), e passa ao componente `FichaPaciente` todas as ações (callbacks que gravam no Supabase).
- Estados:
  - carregando: texto "Carregando a ficha…" (também no fallback do Suspense).
  - não achou (paciente não existe ou é de outra clínica — o RLS devolve vazio): cartão com título "Paciente não encontrada" e texto "Confira o endereço ou volte para a lista.".
  - erro: cartão "Não consegui carregar a ficha" / "Atualize a página. Se continuar, avise a equipe de suporte.".
  - Depois de uma ação, `recarregar()` relê a ficha; se a releitura falhar, mantém a ficha que já estava na tela (não troca para erro).
- Sincronização entre abas do navegador: `BroadcastChannel(CANAL_CONSULTAS)`; quando uma consulta é salva em outra aba para a mesma paciente (`pacienteId`), a ficha relê (seções e dados).

### 1.2 Seções ("abas") e `?aba=`
Menu lateral (no celular vira fileira de abas que rola), `nav aria-label="Seções da ficha"`, uma seção por vez, na ordem:

| chave (`?aba=`) | rótulo no menu |
|---|---|
| `resumo` (sem `?aba=`) | "Resumo" |
| `consultas` | "Consultas" |
| `plano` | "Acompanhamentos" |
| `respostas` | "Respostas" |
| `evolucao` | "Evolução" |
| `agenda` | "Agenda" |

- Trocar de seção só muda o `?aba=` via `history.replaceState` (sem rolar a página e sem recarregar a ficha). Resumo remove o parâmetro.
- Valor inválido/ausente → `resumo`. Aliases de links antigos (`abaValida`): `protocolo`→`plano`; `anamnese`→`consultas`; `semanario`→`respostas`; `queixas`→`resumo`; `agendamentos`→`agenda`; `fotos`→`evolucao`; `exames`→`evolucao`.
- **Não existem mais** abas próprias de Fotos, Exames, Anamnese, Queixas, Protocolo: Fotos e Exames estão dentro de Evolução; Anamnese virou um tipo de consulta (dentro de Consultas); Queixas estão no Resumo (leitura) e são editadas na consulta.
- Seção sem conteúdo (renderAba devolve null) mostra "Esta seção ainda está sendo construída.".
- Ao sair de Consultas com uma nova consulta aberta e preenchida ("sujo"), abre a janela "Sair sem salvar?" (texto "O que foi preenchido nesta consulta se perde.", botões "Continuar preenchendo" e "Sair sem salvar"). Se estiver "salvando", a troca de seção é ignorada.
- Título da seção (h2) = rótulo; pode ter complemento " | texto" definido pela seção (ex.: "Consultas | Nova consulta") e um botão de ação à direita (ex.: "Iniciar nova consulta", "Agendar horário" ou ação definida pela própria seção com ícone "+").

### 1.3 Quem vê (papéis)
- A ficha fica no painel da equipe (`/painel/...`). O código da ficha não faz checagem de papel por botão; o acesso é por RLS do Supabase por clínica (`cliente_id`) e pelo layout do painel (não lido em detalhe — ver §8). `operadoraAtual` (de `lib/papel`) é passado ao Plano/Anamnese como "operadora" (nome de quem está usando o aparelho, autora das anotações/alterações).
- A paciente **não** vê a ficha; ela tem app próprio (`/paciente/...`). Onde há diferença do que ela vê, está indicado em cada seção.
- (não confirmado) se há distinção médica × secretária no painel para as ações da ficha; o código da ficha não diferencia.

### 1.4 Layout geral (ordem dos blocos)
1. Menu de seções (lateral).
2. Coluna principal:
   1. Faixa "paciente arquivada" (se arquivada) — ver §2.2.
   2. **Cabeçalho** (cartão do topo, presente em todas as seções) com chave "Acesso ao app" e botão "Ações" (⋯).
   3. Painel do **fluxo** aberto pelo menu Ações (aparece abaixo do cabeçalho, com h2 = rótulo do item).
   4. Aviso de "consulta salva em parte" (quando houver).
   5. Conteúdo da seção ativa.
3. Janelas (modais): "Agendar horário" (seção Agenda) e "Sair sem salvar?".

---

## 2. Cabeçalho e blocos fora das abas

### 2.1 Cabeçalho (`Cabecalho`)
- h1: nome da paciente.
- Linha de modalidade (só se houver atendimento atual): `"Consulta"` ou `"Acompanhamento"` seguido dos nomes dos **tipos de acompanhamento** marcados no atendimento atual, unidos por `" | "` (ex.: "Acompanhamento | Emagrecimento"). Tipos só existem para atendimento que não é consulta.
- Meta:
  - se atual é consulta: "Data da última consulta: dd/mm/aaaa" (data de início da consulta atual);
  - senão, se há acompanhamento vigente: "Data de início: dd/mm/aaaa";
  - senão: "sem acompanhamento ativo".
  - Pílula "convite pendente" (tom atenção) quando a paciente ainda não tem conta (`auth_user_id` nulo).
- Contato: e-mail · "WhatsApp <número>" · "Nascimento dd/mm/aaaa" (os que existirem).
- Avisos:
  - atual é consulta e há acompanhamento vencido: "Acompanhamento anterior: prazo terminou, encerre."
  - atual não é consulta e vencido: "O prazo do acompanhamento terminou: encerre pelo menu ⋯."
  - existe próximo período (renovação criada, ainda não começou): "Próximo período: dd/mm/aaaa a dd/mm/aaaa".
- Barra de período (só acompanhamento vigente, não para consulta): progressbar 0–100 (%) com textos "N dias decorridos"/"1 dia decorrido" e "N dias restantes"/"1 dia restante" ou "prazo terminou" quando vencido. Cálculo: total = dias entre início e fim + 1; decorridos = min(total, max(0, hoje−início+1)); pct = round(100·decorridos/total).
- Regras de "atual / vigente / próximo" (`montarFicha`, `atendimentoAtual`):
  - **atual**: entre atendimentos `status='ativo'`, o de início mais recente que já começou; se ele já terminou (fim < hoje) e há uma **consulta** futura, a consulta futura; senão o mais recente (mesmo vencido) ou o primeiro futuro. Sem ativo → null.
  - **vigente**: acompanhamento (modalidade ≠ consulta) ativo de início mais recente que já começou (pode estar vencido). Consulta nunca é vigente.
  - **próximo**: acompanhamento ativo que ainda não começou (o mais cedo).
  - **vencido**: vigente.fim < hoje.
  - **contaAtiva**: `auth_user_id` não nulo.

### 2.2 Paciente arquivada
- Faixa (role=note): "**Paciente arquivada.** Ela não aparece nas listas, não entra no app e não recebe lembretes. O histórico continua aqui." + botão "Reativar paciente" (abre o fluxo Reativar).
- Arquivada: a chave "Acesso ao app" não aparece; o convite não aparece.

### 2.3 Chave "Acesso ao app" (na linha do nome)
- Checkbox `role="switch"`; rótulo "Acesso ao app: **liberado**" / "**bloqueado**". Ligado quando `app_liberado !== false`.
- Ao mudar grava imediatamente `nutri_pacientes.app_liberado` (true/false) e relê a ficha. Erro: "Não consegui mudar o acesso ao app. Tente de novo.".
- Regra: paciente nasce com `app_liberado=false` no cadastro ("a equipe libera na ficha conforme os atendimentos"). Bloqueada, o app dela fica vazio; nada é apagado (o banco não a reconhece no app — SQL 27).

### 2.4 Menu "Ações" (botão ⋯, `aria-label="Ações"`, menu "Ações do atendimento")
Teclado: ↓/↑ abrem/movem, Home/End, Esc fecha e devolve foco, Tab/clique fora fecham. Itens (condicionais, nesta ordem):

| Item (rótulo exato) | Aparece quando | Fluxo |
|---|---|---|
| "Escolher formulário" / "Trocar formulário" | há atendimento atual e o formulário atual carregou (rótulo "Trocar" se já tem formulário) | §2.5 |
| "Tipos de acompanhamento" | atendimento atual que não é consulta | §2.6 |
| "Transformar em acompanhamento" | atual é consulta | §2.7 |
| "Corrigir data" | atual é consulta | §2.8 |
| "Encerrar acompanhamento" | há vigente | §2.9 |
| "Reativar paciente" | arquivada (com separador se houver itens antes) | §2.10 |
| "Arquivar paciente" (perigo) | não arquivada (com separador) | §2.11 |
| "Excluir paciente" (perigo) | sempre (a página passa `onExcluir`) | §2.12 |

O fluxo abre num cartão abaixo do cabeçalho (`role=region`, h2 = rótulo do item, foco vai para ele). Fechar devolve o foco ao botão Ações. Todas as ações têm proteção contra clique duplo.

### 2.5 Trocar/Escolher formulário (`FormTrocar`)
- Campo "Novo formulário da paciente" (select) com os formulários **publicados** da clínica; o atual aparece como "<nome> (o atual)". Padrão: o primeiro diferente do atual.
- Sem formulários: "Publique um formulário da paciente em Configurações para trocar." Erro ao carregar: "Não consegui carregar os formulários da clínica.".
- Texto: "O link e o acesso da paciente continuam. Ela passa a ver as abas do formulário novo que estiverem no plano."
- Prévia (`abasQueSaem`): "Conferindo as abas do plano…"; resultado:
  - "Já está na versão mais nova deste formulário." (mesma versão → botão desabilitado);
  - "Estas abas saem do plano: A, B. As respostas já dadas continuam no histórico.";
  - "Nenhuma aba do plano sai. As respostas já dadas continuam no histórico.";
  - erro: "Não consegui conferir as abas do plano. Tente de novo.".
- Botões: "Sim, trocar formulário" ("Trocando…") e "Cancelar". Erro genérico: "Não consegui trocar o formulário. Tente de novo.". Se o formulário mudou desde a prévia (`MSG_FORMULARIO_MUDOU`), a troca é recusada e a prévia é refeita.
- Grava via `trocarFormulario(acompId, formularioId, removerAbas, versaoId)` (ver §3.3 / §6: `nutri_atend_formularios`, itens de aba do plano).

### 2.6 Tipos de acompanhamento (`TiposDoAtendimento`)
- Lista `dt` "Tipos de acompanhamento"; fora da edição mostra pílulas dos marcados ou "nenhum"; botão lápis "Editar tipos de acompanhamento" (dica "Editar").
- Edição: chips liga/desliga (aria-pressed, ícone ✓) com todos os tipos de acompanhamento ativos da clínica; tipo arquivado ainda marcado aparece como "Tipo arquivado" para poder desmarcar. Botões "Salvar" ("Salvando…") e "Cancelar". Sucesso: "Tipos salvos.". Erro: "Não consegui guardar os tipos de acompanhamento. Tente de novo.". Erro de carga: "Não consegui carregar os tipos de acompanhamento." + "Tentar de novo".
- Se a clínica não tem nenhum tipo, o bloco não aparece.
- Grava `definirTiposAcomp` → tabela `nutri_atendimento_tipos_acomp (acompanhamento_id, tipo_id)` na ordem do catálogo. Uso: só registrar e filtrar (lista de pacientes filtra por tipo).

### 2.7 Transformar em acompanhamento (`FormTransformar`)
- Texto: "Tudo o que foi registrado na consulta continua: anamnese da doutora, plano, consultas, exames e observações. A paciente usa o mesmo link."
- Campos:
  - "Tipo de atendimento" (select; só tipos com duração "periodo"; "Carregando…").
  - `CamposPeriodo`: "Início do acompanhamento" (data; sugestão = hoje, ou a data da consulta se ela for futura), "Duração" (select: "3 meses" (padrão), "6 meses", "9 meses", "12 meses", "Escolher a data de término"); se manual, "Término do acompanhamento" (data).
  - Tipos de acompanhamento (`TiposEtiquetas`: menu suspenso que vira etiquetas) — obrigatório marcar ao menos um se a clínica tiver tipos: "Marque ao menos um tipo de acompanhamento.".
  - "Formulário da paciente" (select): "Manter o atual" (só se a consulta já tem formulário) + formulários publicados; sem formulário atual, escolher é obrigatório (padrão = o primeiro). Mostra a mesma prévia de abas que saem (§2.5).
- Validações: início obrigatório ("Informe a data de início."); término manual obrigatório ("Informe a data de término.") e depois do início ("O término deve ser depois do início."); início ≥ data da consulta ("O início não pode ser antes da data da consulta."); início ≤ max(hoje, data da consulta) ("O início fica entre a data da consulta e hoje. Com início no futuro, a paciente fica sem o app até lá."); não pode encostar em outro atendimento não encerrado ("Este período encosta em outro atendimento da paciente. Escolha outras datas."). Fim calculado = início + n meses − 1 dia.
- Erro de carga: "Não consegui carregar os tipos e os formulários da clínica." + "Tentar de novo".
- Botões: "Confirmar transformação" / "Salvando…" / "Tentar de novo" (após falha) e "Cancelar".
- Gravação em etapas retomáveis (progresso `periodo`, `tipos`, `formulario`):
  1. `UPDATE nutri_acompanhamentos SET tipo_atendimento_id, inicio, fim WHERE id AND modalidade='consulta'` — a **mesma linha** vira acompanhamento (modalidade é derivada do tipo pelo banco). Erros: 23P01 → sobreposição; 23514 → início antes da consulta; nenhuma linha → confere se já foi transformada; senão "Este atendimento mudou em outra aba. Recarregue a página.".
  2. tipos de acompanhamento (`nutri_atendimento_tipos_acomp`).
  3. troca de formulário, se escolhido e não for a mesma versão.
  - Não gera convite. Se a página detecta que o atual não é mais consulta: "Este atendimento não é mais uma consulta. Recarregue a página.". Erro genérico: "Não consegui transformar em acompanhamento. Tente de novo.".

### 2.8 Corrigir data (consulta)
- Campo "Nova data da consulta" (data, valor inicial = data atual). Validação: "Informe a data da consulta."; não pode cair dentro de outro atendimento não encerrado (MSG_SOBREPOSTO).
- Botões "Salvar data" ("Salvando…") e "Cancelar". Erro: "Não consegui corrigir a data da consulta. Tente de novo.".
- Grava: `nutri_acompanhamentos.inicio = fim = data` (só se `modalidade='consulta'`) e `nutri_consultas.data = data` para as consultas do atendimento. Se a segunda parte falhar: "A data mudou, mas não consegui mudar o dia do registro da consulta. Tente de novo.". Notas internas e prazos de próximos passos não mudam.

### 2.9 Encerrar acompanhamento
- Confirmação: "Encerrar o acompanhamento atual? Ele termina hoje, se o fim previsto ainda não chegou." Botões "Sim, encerrar" ("Encerrando…", variante perigo) e "Cancelar".
- Grava `nutri_acompanhamentos.status='encerrado'`, `fim = min(fim, hoje)` no vigente. Sem vigente: "Não há acompanhamento em andamento.". Erro: "Não consegui encerrar o acompanhamento. Tente de novo.".

### 2.10 Reativar paciente
- "Reativar <nome>? Ela volta para as listas e recupera o acesso ao app, com todo o histórico de antes." Botões "Sim, reativar" ("Reativando…") e "Cancelar".
- Grava `nutri_pacientes.arquivada=false`. Erro: "Não consegui reativar a paciente. Tente de novo.".

### 2.11 Arquivar paciente
- "Arquivar <nome>? Ela some das listas, perde o acesso ao app e para de receber lembretes. Os dados ficam guardados e dá para reativar depois (Pacientes, filtro Arquivadas)." Botões "Sim, arquivar" ("Arquivando…") e "Cancelar".
- Grava `nutri_pacientes.arquivada=true`; em sucesso redireciona para `/painel/pacientes`. Erro: "Não consegui arquivar a paciente. Tente de novo.".

### 2.12 Excluir paciente (definitivo)
- Texto: "Excluir <nome> de vez? Sai tudo dela: ficha, atendimentos, consultas, plano, respostas, exames, fotos e queixas. Não dá para desfazer. Se ela voltar, dá para cadastrar de novo com o mesmo e-mail, começando do zero." + "Se a ideia é só tirar das listas e poder trazer de volta com o histórico, use "Arquivar paciente"."
- Campo "Para confirmar, digite o nome: <nome>" — botão só libera quando o texto digitado é igual ao nome (trim, sem diferenciar maiúsculas, pt-BR).
- Botões "Excluir de vez" ("Excluindo…") e "Cancelar". Erro: "Não consegui excluir a paciente. Tente de novo.".
- Grava: `DELETE nutri_pacientes` (cascata no banco para tudo dela) e depois remove (melhor esforço) os arquivos do bucket `nutri-arquivos` em `<cliente>/<paciente>/...` (pastas fotos, exames, prescricoes, respostas; até 3 níveis, lotes de 100). A conta de login dela continua existindo. Redireciona para `/painel/pacientes?excluida=1` ou `?excluida=parcial` (arquivos ficaram).

### 2.13 Aviso "consulta salva em parte"
- Após "Fechar e terminar depois" numa consulta parcialmente salva: cartão (role=alert) "Uma consulta foi salva em parte." + "Salvo: …." + "Não foi salvo: …." + "Iniciar nova consulta de novo começa outra consulta: confira a seção Consultas e o plano e acrescente à mão o que faltou." + botão "Entendi".

### 2.14 Convite de acesso (`CartaoConvite`) — no Resumo
- Aparece no topo do Resumo só se: não arquivada, `app_liberado !== false` e sem conta ativa (antes do primeiro acesso).
- Sem link gerado: título "Convite de acesso", texto "Gere um link para enviar à paciente. Ao abrir, ela cria o acesso dela.", botão "Gerar link de acesso" ("Gerando…").
- Com link: campo somente leitura "Link de acesso da paciente" (`<origem>/paciente/entrar?c=<token>`), botões "Copiar" (aviso "Link copiado." ou "Não consegui copiar sozinho. Selecione o link acima e copie à mão."), link "Enviar no WhatsApp" (wa.me com o número dela ou sem número; texto do modelo de mensagem `whatsapp_convite` configurado em Configurações > Usuários, com `{nome}` = primeiro nome e `{link}`), "Gerar novo link" (secundário).
- Gerar: RPC `nutri_criar_convite(p_paciente_id)` → token; invalida o anterior ("Link novo gerado. O anterior deixou de valer."). Erro: "Não consegui gerar o link de acesso. Tente de novo.". O token nunca é logado.
- Variante `contaAtiva` (componente suporta, mas a ficha não usa porque só mostra sem conta): "Acesso ao app" com link `/entrar` e texto "Ela já tem acesso. Para entrar, abre este link, digita o e-mail e recebe um código.".
- Texto padrão de convite (`textoConvite`): "Olá, <primeiro nome>! Este é o seu acesso ao acompanhamento com a Dra. … : <link>" (nome da médica fixo no código — no SaaS deve vir do tenant).

---

## 3. Seções (abas) da ficha

### 3.1 Resumo (padrão, sem `?aba=`) — "só mostra"
Monta de novo a cada visita (relê o que mudou nas outras seções). Ordem dos blocos:

1. **Convite de acesso** (`CartaoConvite`, §2.14) — condicional.
2. **Bloco "Resumo"** (`ResumoPrograma`, h2 "Resumo"):
   - KPIs (lista `dl`):
     - "Exames a analisar" = nº de exames da paciente com status "a analisar" (`exameParaAnalisar`, ver §3.5.4).
     - "Novos eventos" (só se as respostas carregaram) = nº de registros de **evento** do formulário (abas que não são bloco pronto, nem anexo, nem a parte "rotinas") com período depois da última consulta; nota "desde a última consulta" ou "desde o início do atendimento" (sem consulta: conta a partir do início do vigente/atual, inclusivo).
   - h3 "O que mudou desde a última consulta": lista de frases, ou "Nada novo desde a última consulta."; se não há consulta e há frases: "Sem consulta registrada: contando desde o início do atendimento.". Frases, nesta ordem:
     1. da ficha (`oQueMudou`): "Marcou o plano em X de Y dias." (dias com marca em rotina cobrada entre a data de corte e hoje, dentro do vigente); "Respondeu o formulário N vez(es)."; "N exames novos (K a analisar)" / "1 exame novo (já analisados)."; "Registrou N vez(es) um item de "quando acontecer".".
     2. do plano (`frasesMudancaPlano`, só se o plano em uso começou depois da última consulta e há plano anterior): "Plano novo: <nome> (antes, <anterior>)."; "Entraram no plano: …."; "Saíram do plano: …."; "<conduta>: mudou detalhe, frequência, vezes na semana, horário, por quanto tempo."; ou "As rotinas continuam as mesmas.".
     3. das queixas ativas com nota: "<queixa>: nota 7 na última avaliação." ou "<queixa>: nota 8 para 4." / "72 kg para 70 kg.".
3. Grade de 2 colunas (empilham):
   - Coluna 1:
     - Painel "Calendário de adesão" (lead "Cinco semanas do plano do acompanhamento."): tabela seg–dom, 5 semanas até a semana de hoje (começa na segunda de hoje−28). Cada dia: número do dia + classe de nível; título "dd/mm/aaaa: <nível>". Níveis: completo "fez tudo do dia", parcial "fez parte", nada "nada marcado", livre "nada previsto", fora "fora do período", futuro "ainda não chegou". Legenda: completo/parcial/nada (+ livre se houver). Nota: "Itens de "quando acontecer" não entram no calendário.". Sem acompanhamento: "Sem acompanhamento em andamento: não há plano para acompanhar dia a dia.". Regra: dia com rotinas diárias válidas → completo se fez todas, parcial se fez alguma ou marcou algo, nada caso contrário; dia sem diária → parcial se marcou algo, senão livre. Conta rotinas de planos já fechados no período em que valeram. (O mesmo calendário por conduta, `calendarioPorConduta`, é usado no filtro "Conduta" da Evolução — §3.5.4.)
     - Painel "Condutas" (lead "As condutas do plano dela."): `PlanoPaciente` em modo leitura — lista só as **rotinas da equipe** (não as abas, nem as rotinas fixas do formulário): nome em negrito, detalhe, "Frequência · às HH:MM", "Por quanto tempo: …". Vazio: "Nenhuma rotina no plano ainda."; sem atendimento: "Sem atendimento, sem rotinas.". Erro: "Não consegui carregar o plano." + "Tentar de novo".
   - Coluna 2:
     - Painel "Eventos recentes" (lead "Os últimos eventos que ela registrou no app."): as 5 respostas mais recentes (só abas de evento), cada uma "<título da aba> · <quando>" e até 3 destaques ("<pergunta>: <valor curto até 80 caracteres>", "<pergunta>: imagem enviada"). Botão "Ver todas as respostas" (vai para Respostas e foca o título). Estados: "Carregando os eventos…", erro "Não consegui carregar as respostas." + "Tentar de novo", vazio "Nenhum evento registrado ainda.".
     - Painel "Principais queixas" — **só se** a anamnese do atendimento atual tem as queixas ligadas (`nutri_atend_anamnese.form`, `queixas !== false`; sem atendimento/sem anamnese/erro de leitura → mostra). Modo leitura: só as **ativas**, cada uma com texto em negrito, pílula "acompanhada", "em <unidade>" ou "intensidade de 0 a 10", frase "<Nota 7> na última avaliação." / "<Nota 8 para 4> na última avaliação." / "Ainda sem nota." / "Ainda sem valor.", gráfico de linha (altura 160; intensidade eixo fixo 0–10) e observações por data ("dd/mm/aaaa: obs"). Vazio: "Nenhuma queixa acompanhada ainda.".
4. (Componente existe, mas **não aparece** na ficha atual: painel "Anotações clínicas (privadas)" — a página não passa `anotacoes`. Ver §3.1.1.)

#### 3.1.1 Componentes de Resumo que existem mas não estão ligados na ficha
- `Anotacoes` (painel "Anotações clínicas (privadas)", lead "Só a equipe vê. A paciente não."): lista com "dd/mm/aaaa · autora", lápis "Editar" só para a autora (`podeEditar`), campo "Nova anotação" (placeholder "Escreva o que quiser lembrar desta paciente"), botão "Anotar"/"Guardando…", avisos "Anotação guardada."/"Anotação atualizada.". Hoje as anotações aparecem no histórico de consultas ("Anotações clínicas do dia (só a equipe)").
- `Agendamentos` ("Próximas consultas e tecnologias"): lista com pílula Consulta/Tecnologia, "Previsto para dd/mm/aaaa"/"Sem data prevista", checkbox "Feito: <nome>", form Tipo (Consulta/Tecnologia), "Data prevista", "Profissional" (placeholder "Ex.: Psicóloga"), "Descrição" ("Só a equipe vê.") ou "Tecnologia" ("A paciente vê como o tipo de atendimento."). Não é renderizado pela ficha atual (a seção antiga foi substituída por Agenda). (não confirmado) se é usado em outra tela.
- Modo editável de `Queixas` (adicionar/parar de acompanhar) — usado na **consulta** (ver §4), não no Resumo.

### 3.2 Consultas (`?aba=consultas`)
- Título "Consultas" + botão "+ Iniciar nova consulta" (abre a nova consulta **dentro** da seção, no lugar do histórico; com `linkConsulta` abriria em nova aba — a página não passa, então abre na seção). Durante a consulta o título vira "Consultas | Nova consulta" e aparece o link "← Consultas anteriores" (volta; com dados não salvos pergunta "Sair sem salvar?").
- Conteúdo (`AbaConsultas`):
  1. (se houver) seção "Evolução ao longo das consultas": um gráfico por pergunta de número/escala da anamnese/tipo de consulta marcada com "grafico" (`montarGraficosAnamnese`), mesmo componente de gráfico das Respostas.
  2. h3 "Histórico de consultas": linha do tempo (mais nova primeiro). Cada item: selo de data (dia, mês abreviado JAN…DEZ, ano) e cartão "Consulta de dd/mm/aaaa", "Por: <criado_por>" e partes na ordem:
     - "Tipo de consulta: <nome>" (interna) — respostas do formulário do tipo de consulta/anamnese em modo leitura equipe;
     - "Resumo para a paciente";
     - "Evolução das queixas": "<queixa>: nota N de 10" ou "<queixa>: 72,5 kg" + observação;
     - "Condutas": "<título> · <frequência> · às HH:MM" + detalhe;
     - "Próximos passos": "<descrição> · até dd/mm/aaaa · concluído";
     - "Notas internas (só a equipe)" (interna);
     - "Anotações clínicas do dia (só a equipe)" (interna): texto + autora;
     - "Anexos": botão "Abrir prescrição" ("Abrindo…") → link assinado de 10 min em nova aba (erro "O navegador bloqueou a nova aba. Permita pop-ups e tente de novo.").
     - Sem nada: "Nada registrado nesta consulta.".
  - Estados: "Carregando as consultas…"; erro "Não consegui carregar as consultas" / "Atualize a página para tentar de novo."; vazio "Nenhuma consulta registrada".
- Nova consulta: `ConsultaNaFicha` → "Carregando a consulta…", erro "Não consegui abrir a consulta." + "Tentar de novo"; depois `FormConsulta` (ver §4). Estados da janela: livre/sujo/salvando/parcial. Salvo → volta ao histórico, relê seções, queixas e ficha.

### 3.3 Acompanhamentos (`?aba=plano`)
Renderizado por `AbaAnamnese` com `so="plano"` (só a parte do plano; a anamnese da doutora não aparece aqui).
- Sem atendimento: cartão vazio "Ainda sem atendimento" / "A primeira consulta cria o atendimento. Depois, escolha aqui o formulário da paciente e as condutas.".
- Com mais de um atendimento: seletor "Atendimento" com opções "Consulta em dd/mm/aaaa" ou "dd/mm/aaaa a dd/mm/aaaa (em andamento | próximo | prazo terminou | encerrado)". Padrão: atual → vigente → próximo → mais recente.
- Para o atendimento escolhido, `PlanoPaciente` no modo "Acompanhamentos" (dois blocos + prévia):
  - Ao abrir, **sincroniza** o plano com o formulário em uso (`sincronizarAbas`): cada aba do formulário entra no plano com a frequência configurada nela (sem frequência: anexo/bloco pronto → "quando", senão "semanal"; a que já estava mantém a dela); abas que saíram do formulário são desativadas; rotinas fixas do formulário são postas/atualizadas e as do formulário anterior que não continuam saem. Erros: "Não consegui pôr as abas do formulário no plano. Tente de novo." / "Não consegui pôr as rotinas do formulário no plano. Tente de novo.".
  - **Bloco 1 — "Formulário da paciente"** (`FormularioDaPaciente`): h2 "Formulário da paciente"; "Em uso: **<nome>** · versão N · desde dd/mm/aaaa" ou "Nenhum formulário escolhido para este atendimento."; botão "Trocar formulário"/"Escolher formulário" abre `FormTrocar` (§2.5). Estados "Carregando o formulário…", "Não consegui carregar o formulário da paciente.". Se não há prévia: lista "O que a paciente responde no app" (aba + frequência).
  - **Bloco 2 — "Condutas"** (h2):
    - Seletor "Plano" (se há planos): "<Plano N> · desde dd/mm/aaaa (em uso)" ou "<Plano N> · dd/mm/aaaa a dd/mm/aaaa". Vendo plano antigo: botão "Usar este plano de novo" + texto "Plano antigo, só para consulta. Para usar de novo, crie um plano a partir dele." e lista das rotinas da foto (ou "Este plano não tinha rotinas.").
    - Faixa "O que mudou em relação ao <anterior>": "Entraram: …", "Saíram: …", "<título>: mudou …" ou "Nenhuma rotina mudou.".
    - Faixa "Rotinas do formulário" (só leitura): "Toda paciente com este formulário recebe. Para mudar, edite o formulário em Configurações." + lista "<título> · <frequência> · às HH:MM".
    - Aviso de versão (quando o plano em uso nasceu antes de hoje e já tem condutas): "Ao mudar uma conduta, nasce o <Plano N> com a mudança e o plano atual fica guardado no histórico. Assim fica registrado o que mudou." — qualquer criação/edição/remoção de conduta nesse caso primeiro duplica o plano (RPC `nutri_duplicar_plano`) e a mensagem ganha "Nasceu o <Plano N> (o anterior fica no histórico).". Reordenar e mexer em abas não criam versão.
    - Lista de condutas (rotinas da equipe), cada item: alça "Mover: <nome>" (arrastar, ou setas ↑/↓; só dentro do grupo; aviso "\"<nome>\" agora é a Kª de N."), nome, detalhe, "<frequência> · às HH:MM", "Por quanto tempo: <texto>" (com prazo em dias: "N dias (começa a contar quando ela marcar a primeira vez)" / "N dias, começou em dd/mm, faltam K dias" / "último dia" / "N dias, encerrada em dd/mm"); botões "Editar: <nome>" (lápis) e "Tirar do plano: <nome>" (lixeira) → confirmação "Tirar \"<nome>\" do plano? O que a paciente já marcou continua guardado." com "Sim, tirar do plano"/"Tirando…" e "Cancelar"; sucesso "\"<nome>\" saiu do plano.".
    - Vazio: "Nenhuma conduta ainda.". Botão "Adicionar conduta" → formulário "Nova conduta".
    - Formulário de conduta (`FormItem`): "Conduta" (textarea 2 linhas; dica "A primeira linha é o nome que ela vê na lista e no lembrete. Nas linhas de baixo, a explicação (opcional)."; placeholder "Ex.: Tomar 2 ml de X pela manhã") + bloco "Tempo de uso" (`TempoDeUso`): "Frequência" (opções de uso: (não confirmado) lista `FREQUENCIAS_USO` — diário, semanal, mensal; valores antigos aparecem como opção extra), "Quantas vezes na semana" (1 vez…7 vezes; só semanal; padrão 3), "Por quanto tempo" ("Com prazo" → "Quantos dias" 1–3650, padrão 30; "Tempo indeterminado"; valor antigo como opção extra), "Horário" (time HH:MM). Botões "Salvar conduta"/"Salvando…" e "Cancelar". Validação: "Escreva a conduta (a primeira linha é o nome)."; "Escolha de 1 a 7 vezes na semana."; "Horário inválido."; duração até 80 ("Use até 80 letras."). Sucesso: "Conduta posta no plano." / "Plano atualizado.".
    - "Salvar como modelo" (link; só com condutas): campo "Nome do modelo" (placeholder "Ex.: Emagrecimento, fase 1"), "Salvar modelo"/"Salvando…", "Cancelar"; sucesso "Modelo \"<nome>\" salvo." → grava em `nutri_modelos_protocolo` (Configurações › Protocolos).
    - "Protocolo" (select com os protocolos salvos) + botão "Usar um protocolo": acrescenta no fim as rotinas do protocolo que ainda não estão (mesma categoria+título não duplica). Mensagens: "Nenhuma rotina nova: as deste protocolo já estão no plano." / "1 rotina do protocolo entrou no plano." / "N rotinas do protocolo entraram no plano."; erro "Não consegui usar o protocolo. Tente de novo.". Sem protocolos: "Nenhum protocolo salvo ainda. Ver protocolos" (link para Configurações › Protocolos).
  - Janela "Usar este plano de novo" / "Duplicar para alterar" (subtítulo "O plano em uso fica guardado no histórico, e a paciente passa a seguir o novo."): campo "Nome do plano novo" (padrão "Plano N", máx. 80), botões "Cancelar" e "Criar plano"/"Criando…"; sucesso "\"<nome>\" criado. É o plano em uso agora."; validação "Dê um nome ao plano." / "Nome muito longo (até 80 letras)."; erro "Não consegui duplicar o plano. Tente de novo.".
  - **Prévia do app** (`PreviaFormularioPaciente`, ao lado, só quando há formulário): como a paciente vê no app — saudação com o primeiro nome, rotinas do plano (título, detalhe, frequência/horário) e abas para registrar (nome + frequência). (Componente não lido em detalhe — ver §8.)
  - Abas do plano: no modo Acompanhamentos as abas vêm sozinhas do formulário (sincronização). O modo sem `formulario` (cartão "Plano da paciente" com seção "Abas que a paciente vê", "Adicionar aba", "Aba do formulário", "Salvar aba", aviso "Nenhuma aba do formulário está no plano. A paciente só vê as abas que você acrescentar aqui.", "Todas as abas do formulário já estão no plano.", "Escolha o formulário da paciente acima para pôr abas no plano.") existe no componente, mas **não é usado na ficha** atual.
  - Mensagens gerais: status de sucesso; erro "Não consegui salvar o plano. Tente de novo."; conflito "O plano mudou em outra aba. Recarregue para ver como ficou."; "Este atendimento não existe mais. Recarregue a página.".
  - Gravação: `salvarPlano` grava o plano inteiro na ordem da tela (upsert por id em `nutri_plano_itens`, `ordem` = posição; depois desativa (`ativo=false`) os que saíram — só os que a tela tinha carregado). Aba que já esteve no plano reaproveita o item antigo.
  - Diferença para a paciente: ela vê no app as rotinas do plano aberto (equipe + fixas do formulário) para marcar, e as abas do formulário que estão no plano para responder, cada uma no seu ritmo (frequência). Não vê planos antigos.

### 3.4 Respostas (`?aba=respostas`)
- O que a paciente respondeu em cada aba do formulário, ao longo do tempo, inclusive formulários e versões anteriores. Nunca mostra a anamnese da doutora.
- Cartão com select "Aba do formulário": opções "<título da aba> (<formulário>)" para o formulário em uso, "<título> (<formulário>, formulário anterior)" para os antigos. Texto: "Formulário em uso: <nome>." ou "Formulário anterior: <nome>." + "1 resposta."/"N respostas.". Ordem: formulário em uso primeiro, na ordem das abas dele; depois os outros, do mais recente ao mais antigo.
- Para a aba escolhida (`HistoricoRespostas`):
  - um cartão com gráfico de linha por pergunta numérica (`escala_0_10` eixo 0–10, `escala_1_5` eixo 1–5, `numero` eixo livre com unidade); X = data do período (dd/mm/aa), Y = valor; tooltip "valor unidade"; tabela oculta para leitor de tela (Data, Valor).
  - um cartão por pergunta de texto/escolha: lista "quando" + resposta formatada (mais recente primeiro). "quando": "Semana de dd/mm/aaaa" (aba semanal), "Mês de <mês> de aaaa" (mensal) ou dd/mm/aaaa.
  - um cartão por pergunta de imagem: miniaturas (altura 160, link assinado 10 min, só caminhos da pasta da própria paciente `<cliente>/<paciente>/respostas/...`), senão "Imagem indisponível".
  - Perguntas `so_equipe` não entram; abas de bloco pronto (exames, medidas, fotos) não aparecem aqui; perguntas removidas continuam no histórico; respostas vazias são ignoradas.
- Estados: "Carregando as respostas…"; erro "Não consegui carregar as respostas" / "Atualize a página para tentar de novo."; vazio "Nenhuma resposta ainda" / "Quando a paciente responder as abas do formulário que estão no plano, as respostas aparecem aqui.".
- Somente leitura (a equipe não edita respostas da paciente aqui).
- Lê: `nutri_atend_formularios` (fotos do formulário por atendimento: `id, acompanhamento_id, versao_id, form, desde, ate`), `nutri_respostas_abas` (`atend_formulario_id, aba_id, periodo, registro, respostas`), `nutri_formulario_versoes` (não rascunho), `nutri_formularios` (nome), `nutri_plano_itens` tipo aba (frequência).
- Lado paciente (para referência): ela responde no app (`responderAba`) — uma linha por foto do formulário + aba + período (+ `registro` para evento com mais de um no dia); valida perguntas obrigatórias ("Faltam algumas respostas. Confira as perguntas marcadas."); imagem JPG/PNG/HEIC/WEBP até 20 MB (reduzida para JPEG sem metadados) ou PDF até 20 MB em anexos; erros "A resposta ficou grande demais. Encurte o texto e tente de novo.", "Esta aba não pode mais ser respondida agora. Atualize a página.".

### 3.5 Evolução (`?aba=evolucao`)
Junta o que antes eram as abas Evolução, Exames e Fotos. Ordem dos blocos (cada um num cartão "evo-bloco"):

#### 3.5.1 "Peso e medidas" (`GraficosEvolucao`, modo equipe)
- h2 "Peso e medidas" + botão "+ Registrar peso e medidas" (abre o formulário logo abaixo; some enquanto aberto).
- Formulário (`RegistrarMedidas`, `aria-label="Registrar peso e medidas"`):
  - "Data" (data; padrão hoje; máx. hoje) — "Informe uma data válida." / "A data não pode ser no futuro.".
  - "Peso (kg)" (dica "Ex.: 72,5"), "Cintura (cm)" (dica "Na altura do umbigo"), "Quadril (cm)" (dica "Na parte mais larga") — texto com teclado decimal; formato até 3 dígitos + até 2 decimais com vírgula ou ponto (`^\d{1,3}([.,]\d{1,2})?$`); faixas: peso 20–400 ("Peso entre 20 e 400 kg."), cintura 30–250 ("Cintura entre 30 e 250 cm."), quadril 30–250 ("Quadril entre 30 e 250 cm."). Pelo menos um: "Preencha pelo menos o peso ou uma medida.".
  - Botões "Salvar medidas" ("Salvando…") e "Fechar". Sucesso: "Medidas salvas." (limpa os campos, mantém a data, relê os gráficos). Erros: "Não consegui salvar as medidas. Tente de novo."; "As medidas foram salvas, mas não consegui atualizar a tela. Atualize a página.".
  - Grava `nutri_medidas` (`cliente_id, paciente_id, data, peso, cintura, quadril, origem='equipe'`).
- Gráficos, um por série que tenha valor, na ordem: Peso (kg), Cintura (cm), Quadril (cm), Massa magra (kg), Gordura (%). Massa magra e gordura vêm de bioimpedância (`origem='bioimpedancia'`, ligadas a `exame_id`). Cada item: h3 rótulo, último valor em negrito "72,5 kg", variação "X kg a mais desde dd/mm/aaaa." / "X kg a menos desde …" / "Igual a dd/mm/aaaa." e gráfico de linha (X = data dd/mm/aa, Y = valor; altura 170). Vazio: "Nenhuma medida registrada ainda.".

#### 3.5.2 "Exames" (marcadores)
- h2 "Exames" + botão "+ Enviar exame" (abre o formulário abaixo).
- Formulário `EnviarExame` (`aria-label="Enviar exame"`): "Tipo de exame" (select: "Exame laboratorial" (padrão) / "Bioimpedância"); "Arquivo" (dica "PDF, JPG, PNG, HEIC ou WEBP, até 20 MB"; accept `.pdf,.jpg,.jpeg,.png,.heic,.webp,application/pdf,image/*`). Botões "Enviar e ler" ("Enviando…") e "Cancelar". Erros: "Escolha o arquivo do exame."; validação de arquivo (`validarArquivo`); "Não consegui enviar o arquivo do exame. Tente de novo."; "Não consegui registrar o exame. Tente de novo."; "Sem conexão. Confira a internet e tente de novo.".
  - Grava: arquivo em `nutri-arquivos/<cliente>/<paciente>/exames/<uuid>.<ext>`; linha em `nutri_exames` (`id, cliente_id, paciente_id, arquivo_path, tipo, enviado_por='equipe', status='lendo'`); depois dispara sem esperar a Edge Function `nutri-ler-exame-mychelle` (leitura por IA do laudo → marcadores; status vira `lido` ou `falha`). Se o insert falhar, remove o arquivo.
- Gráficos: um por marcador (mesma chave + mesma unidade) com valor numérico, ordem alfabética: h3 nome, pílula "não analisado" e "Valores ainda não analisados: dd/mm/aaaa, …." quando há valores de exames não analisados; gráfico com faixa verde de referência (`ref_min`/`ref_max`) e legenda "A faixa verde é a referência do laboratório.". Vazio: "Nenhum marcador com valor numérico ainda.".
  - Data do ponto: `data_coleta` do marcador → do exame → dia de `criado_em`.
- Paciente (app): vê "Exames ao longo do tempo" só com marcadores de exames **analisados** ("Os resultados dos seus exames aparecem aqui depois que a Dra. … analisar."); medidas de bioimpedância só depois da análise (garantido pelo banco).

#### 3.5.3 "Principais queixas" (`EvolucaoQueixasAdesao`) — só se as queixas estão ligadas na anamnese do atendimento atual
- h2 "Principais queixas"; texto "O que a doutora registrou em cada consulta: a intensidade de 0 (não sente mais) a 10 (muito forte) ou o valor medido (ex.: peso em kg)."
- Uma entrada por queixa **ativa**: h3 texto; gráfico (altura 170; intensidade eixo 0–10; número eixo livre com unidade), primeiro ponto = ponto de partida (`inicial`, data `inicial_em`), depois uma nota por consulta (data da consulta). Sem pontos: "Ainda sem registro. O valor entra pelo ponto de partida (na anamnese) ou ao registrar a consulta.".
- Estados: "Carregando as queixas…", erro "Não consegui carregar as queixas." + "Tentar de novo", vazio "Nenhuma queixa acompanhada ainda. Elas entram pela anamnese.". Só leitura.

#### 3.5.4 "Adesão"
- h2 "Adesão" + filtro "Conduta" (select `aria-label="Filtrar o calendário por conduta"`, só se há mais de uma conduta): "Todas as condutas" + uma opção por conduta (condutas de mesmo nome agrupadas, inclusive de planos antigos).
- Texto: com conduta: "Dias concluídos da conduta \"<título>\" nas últimas cinco semanas."; sem filtro e com check-in: "N dias com check-in de M dias de acompanhamento. Abaixo, as últimas cinco semanas do plano."; senão "As últimas cinco semanas do plano.".
- Calendário igual ao do Resumo (§3.1); filtrado por conduta, dia com marca = "completo".
- Check-in: `feitos` = dias com marca em item cobrado (não "quando acontecer") desde o início do vigente; `dias` = dias de acompanhamento decorridos (até hoje ou fim).

#### 3.5.5 "Evolução: antes e depois" (fotos)
- Cartão h2 "Evolução: antes e depois" + botão "+ Enviar foto". Envio (`EnvioFoto`): fieldset "Qual foto?" (rádio "Frente" / "Lado" / "Costas", obrigatório: "Escolha se a foto é de frente, de lado ou de costas."), "Data da foto" (padrão e máximo = hoje; "Escolha a data da foto."), seletor de arquivo "Escolher da galeria" (fotos; (não confirmado) se há opção de câmera no `EnviarArquivo`), "Escolhida: <nome>", botão "Enviar foto"/"Enviando…", "Foto enviada.", e "Cancelar". Sem legenda na ficha.
- Lista (mais nova primeiro) das fotos de tipo frente/lado/costas: checkbox "Escolher <tipo, data, nome>", data, tipo, nome (legenda ou nome do arquivo; "Sem nome"), lixeira "Apagar …".
- Vazio: "Nenhuma foto de evolução enviada ainda.".

#### 3.5.6 "Anexos clínicos"
- Cartão h2 "Anexos clínicos" + botão "+ Enviar anexo" (só foto e data; tipo `clinico`). Lista: fotos `clinico` e as antigas `refeicao`. Vazio: "Nenhum anexo clínico ainda.".
- Fotos clínicas vão para a pasta `clinicas/` que **só a equipe lê** (a paciente não vê); frente/lado/costas vão para `fotos/` e a paciente vê no app dela.

#### 3.5.7 "Arquivos dos exames" (`ListaExames`)
- Só aparece se há exames. h2 "Arquivos dos exames": cada exame (mais novo primeiro) com link para `/painel/exames/<id>` (tela de análise do exame — fora da ficha), nome (`titulo` ou "Bioimpedância"/"Exame laboratorial"), "dd/mm/aaaa · enviado pela paciente|pela equipe" ("sem data"), pílula de status: lendo "em leitura", lido "aguardando análise", falha "não consegui ler", analisado "analisado". Erro: "Não consegui carregar os exames" / "Atualize a página para tentar de novo.". Recarrega quando um exame é enviado pela Evolução.

#### 3.5.8 "Antes e depois" (comparação)
- Só se há fotos. h2 "Antes e depois": escolhendo 2 fotos (de qualquer lista; a 3ª tira a primeira), mostra lado a lado "Antes · <tipo, data>" (a mais antiga) e "Depois · …" (link assinado 10 min, altura 300) com o nome embaixo. Com 1: "Escolha mais uma foto para montar o antes e depois."; com 0: "Escolha duas fotos nas listas acima para montar o antes e depois.".

#### 3.5.9 Apagar foto
- Confirmação: "Apagar esta foto? Ela some para a paciente também e não dá para desfazer." Botões "Sim, apagar" ("Apagando…", perigo) e "Cancelar".
- Apaga primeiro o arquivo do storage (precisa confirmar), depois a linha `nutri_fotos`. Mensagens: "Não consegui apagar a foto. Tente de novo."; "Não consegui apagar o arquivo da foto. Tente de novo."; "O arquivo da foto foi apagado, mas o registro ficou. Toque em apagar de novo." (a próxima tentativa só apaga a linha); "Esta foto já foi apagada. Recarregue a página.".
- Envio de foto (`enviarFoto`): valida tipo (JPG, PNG, HEIC, WEBP — "Envie uma foto (JPG, PNG, HEIC ou WEBP)."), tamanho ≤ 20 MB ("A foto passa de 20 MB."), não vazia ("A foto está vazia."); regrava em JPEG sem metadados quando possível; legenda vazia → nome do arquivo (até 200); grava storage + `nutri_fotos (id, cliente_id, paciente_id, tipo, path, data, legenda)`. Erros: "Não consegui enviar a foto. Tente de novo.", "Não consegui registrar a foto. Tente de novo.". A paciente envia e lê as próprias fotos, mas não apaga; a equipe apaga.

Estados gerais da Evolução: "Carregando a evolução…"; erro "Não consegui carregar a evolução" / "Atualize a página para tentar de novo."; fotos: "Carregando as fotos…", erro "Não consegui carregar as fotos".

### 3.6 Agenda (`?aba=agenda`)
- Título "Agenda" + botão "+ Agendar horário".
- Lista (`ListaHorarios`) dos horários da paciente na **agenda do Painel Operacional** (outro sistema da clínica, tabela compartilhada `public.consultas`):
  - h3 "Próximos" (data ≥ hoje, em ordem) — vazio "Nenhum horário marcado daqui para a frente."; h3 "Anteriores" (data < hoje, do mais recente ao mais antigo).
  - Cada item: "<dia da semana abreviado>, dd/mm/aaaa, HH:MM às HH:MM" (ou " às HH:MM" ou ", sem horário"), tipo (tipo de atendimento ou de consulta) e pílula do status (tom atenção se status "encerrado", senão info).
  - Estados: "Carregando a agenda…", erro "Não consegui carregar a agenda." + "Tentar de novo", vazio "Nenhum horário marcado ainda.".
  - Como acha a paciente: no cadastro do Operacional (`cadastro_pacientes`, só leitura) pelo **e-mail** (sem caixa/espaços) e, sem e-mail, pelo **nome normalizado** quando há um cadastro só → código `P####`; lê `consultas` com esse `paciente_codigo` + linhas sem código com o mesmo nome. Ignora canceladas/ocultas (`situacaoDoStatus = 'oculto'`).
- "Agendar horário" abre a janela modal "Novo agendamento" que é um **iframe do Painel Operacional** (`<domínio do operacional>/form-nova-consulta?embed=1&data=<hoje>&paciente=<nome>`), que avisa por `postMessage` (origem checada): `salvo` (fecha e relê a lista), `cancelar`, `fechar`, `sujo`, `altura`. Fechar com algo preenchido pergunta "Sair sem agendar?" / "O que você já preencheu vai se perder." ("Continuar preenchendo" / "Sair"). Esc e clique fora também tentam fechar.
- Existe também `agendarHorario` (grava direto em `consultas` com código `CONS####`, status "Agendado", tipo_consulta "Consulta", tipos de atendimento do catálogo `tipos_consulta` ou padrão "Consulta clínica"/"Retorno"; validações "Escolha a data.", "Data inválida.", "A data não pode ser antes de hoje.", "Escolha o horário.", "Escolha o tipo de atendimento.", e "Esta paciente ainda não está no cadastro do Painel Operacional. Cadastre lá primeiro para agendar."), mas a ficha atual usa o iframe. (não confirmado) se `agendarHorario` ainda é usado em outra tela.
- **Dependência externa**: esta seção depende do sistema Operacional (cadastro e agenda). No SaaS deve virar a agenda do próprio produto (módulo Operação) — decisão da PO.

---

## 4. Nova consulta (`FormConsulta`) e receita

### 4.1 Onde abre
- **Dentro da ficha** (padrão atual): seção Consultas → "Iniciar nova consulta" → `ConsultaNaFicha` (carrega o contexto) → `FormConsulta` com `emJanela` (sem título grande; "Cancelar" fecha e volta ao histórico).
- **Página inteira** `/painel/pacientes/[id]/consulta/nova` (para abrir em aba nova; a ficha atual não passa `linkConsulta`, então só se chega por URL direta — (não confirmado) se há outro link para ela):
  - Link "← Voltar para a ficha" (`/painel/pacientes/<id>?aba=consultas`); título do documento "Nova consulta · <nome>".
  - Estados: "Carregando…"; "Paciente não encontrada" / "Não consegui abrir o registro da consulta" + "Atualize a página ou volte para a lista de pacientes.".
  - Fechar a aba com algo preenchido → confirmação do navegador (`beforeunload`); navegar no app → "guarda de saída".
  - Salvo: avisa a ficha aberta em outra aba (`BroadcastChannel`) e mostra "Consulta registrada" / "A consulta de <nome> foi salva. A ficha que estava aberta na outra aba já foi atualizada." com botões "Fechar esta aba" e "Ver a ficha aqui".
- Contexto carregado (`carregarContextoConsulta`): paciente (id, nome), todos os atendimentos (id, inicio, fim, status, modalidade), itens ativos do plano de todos os atendimentos, queixas **ativas** (ordem de criação).

### 4.2 Layout e campos (na ordem; sem `<form>` — Enter não salva)
0. Sem `emJanela`: h1 "Registrar consulta" + nome da paciente.
1. **Rascunho recuperado** (localStorage por paciente): "Recuperamos um rascunho desta consulta que não foi finalizada. Confira e salve quando terminar." + botão "Descartar rascunho" (volta tudo ao início). O rascunho guarda data, tipo, respostas do tipo, receita, itens, notas, passos e avaliações (não o arquivo); grava 800 ms após cada mudança e ao fechar a aba; é apagado ao salvar.
2. **"Data da consulta"** (data). Padrão: hoje, exceto se o atendimento de hoje é uma consulta de outro dia (aí a data dela). A data decide o **atendimento** (`acompanhamentoDaData`: o ativo que cobre a data; senão uma consulta ativa anterior vale até a véspera do próximo atendimento) e, com ele, as condutas que já vêm na lista. Erro: "Informe a data da consulta.".
3. **"Tipo de consulta"** (cartão; só se há tipos publicados e não arquivados em Configurações › Tipos de consulta — modelos `tipo='consulta'`, guardados na tabela das anamneses): select "Escolha o tipo de consulta" + tipos; pré-seleciona o do rascunho ou o primeiro da lista. Ao escolher, carrega a versão publicada ("Carregando as perguntas…"; erros "Este tipo de consulta ainda não tem versão publicada." / "Não consegui abrir este tipo de consulta. Tente de novo."). Mostra as perguntas (`AnamneseDaDoutora`) — nenhuma obrigatória (`semObrigatorias`). Obrigatório escolher um tipo se existem tipos: "Escolha o tipo de consulta." / "Espere carregar as perguntas do tipo de consulta.".
   - O tipo de consulta liga/desliga blocos: **Principais queixas** (`queixasLigadasNa`; sem tipos cadastrados → sempre; com tipos → só se o escolhido liga), **Prescrição**, **Condutas**, **Para a paciente** (ligados por padrão; só o tipo pode desligar). As queixas entram dentro do cartão do tipo, na posição configurada (`queixasDepois`).
4. **"Prescrição"** (cartão, se ligada):
   - h3 "Receita" — `EditorReceita`:
     - Busca "Buscar medicamento" (combobox; placeholder "Buscar medicamento pelo nome ou princípio ativo"; abre com ≥ 2 letras; baixa a lista CMED uma vez): opções "<Produto> <apresentação>" + "<substância> · <laboratório> · <tipo> · tarja preta". Mensagens: "Carregando a lista de medicamentos…", "Não consegui carregar a lista. Use o texto livre.", "Nada encontrado. Use o texto livre (ex.: manipulado).". Teclado ↑/↓/Enter/Esc.
     - Itens numerados: campo "Item N da receita" (placeholder "Ex.: Magnésio dimalato 300 mg (manipulado)"), "Posologia do item N" (textarea, placeholder "Ex.: Tomar 1 cápsula pela manhã, por 30 dias."), aviso para controlado "Tarja preta: este medicamento pede a receita de controle especial (a receita simples não vale para ele).", botão X "Tirar o item N da receita". Vazio: "Nenhum item na receita.". Botão "+ texto livre (manipulado, suplemento)".
   - Com itens: botão "Ver PDF da receita" ("Gerando o PDF…", abre em nova aba) e link "Levar os itens para o plano" (cada item vira conduta: título = 1ª parte do nome até 120, detalhe = posologia; frequência/prazo/horário interpretados da posologia quando claros).
   - Dica: "Ao salvar a consulta, o PDF da receita fica nas prescrições da paciente e aparece no app dela. Imprima e assine."
   - Recolhível "Anexar uma receita pronta (PDF ou foto)": campo "Prescrição (PDF ou foto)" (dica "Até 20 MB. A leitura automática aceita PDF, JPG e PNG."; accept PDF/JPG/PNG/HEIC/WEBP; erros "Formato não aceito. Envie PDF, JPG, PNG, HEIC ou WEBP.", "O arquivo passa de 20 MB.", "O arquivo está vazio.") e botão "Ler prescrição" ("Lendo a prescrição…" + "Isso pode levar até um minuto."). Com anexo, a receita feita na tela é desabilitada: "Com uma receita anexada, a receita daqui não é usada. Tire o anexo para gerar o PDF.".
   - Ler: envia o arquivo (`<cliente>/<paciente>/prescricoes/<uuid>.<ext>`, upsert) e chama a Edge Function `nutri-ler-prescricao-mychelle` (IA) — não grava nada; devolve itens sugeridos e observações. Mensagens: HEIC "Foto em HEIC não pode ser lida automaticamente. Envie em PDF, JPG ou PNG, ou preencha os itens à mão."; nenhum item "A leitura não encontrou rotinas para o dia a dia. Preencha à mão."; sucesso "A leitura sugeriu N rotinas para o plano. Confira cada uma antes de salvar."; erro "Não consegui ler a prescrição agora. Tente de novo ou preencha os itens à mão."; "**Observações da prescrição:** …". Trocar/tirar o arquivo antes de salvar apaga o enviado.
   - PDF da receita: gerado com o **receituário da clínica** (Configurações › Gerais: nome, registro, especialidade, telefone, e-mail, instagram, endereço, modelo próprio PDF/PNG/JPG A4 até 10 MB com margens 10–200 mm; tabela `nutri_receituario`). Erros: "Não consegui usar o modelo da receita. Envie outro em Configurações › Gerais." / "Não consegui abrir o modelo da receita. Confira em Configurações › Gerais.".
5. **"Condutas"** (cartão, se ligado):
   - Texto: com atendimento "O plano atual da paciente já vem aqui. Mude o que precisar, tire o que sai ou acrescente (à mão, por protocolo ou pela leitura da prescrição). Ao salvar a consulta, o plano fica exatamente como esta lista."; sem atendimento "Primeira consulta deste atendimento: ao salvar, o atendimento do dia é criado e estas condutas viram o plano da paciente.".
   - Itens vindos de fora (leitura/receita) com lista não vazia: "Já há N itens na lista. O que fazer com os M itens <da prescrição | da receita>?" — "Substituir os atuais", "Acrescentar aos atuais", "Cancelar" ("Salvar consulta" fica bloqueado enquanto isso).
   - `EditorItens`: cada "Item N": botão remover "Remover item N", nota (ex.: "Já está no plano (Mensal): continua Mensal; só o detalhe e o horário mudam." / "Já está no plano (Diária): esta rotina atualiza a de lá." / "Esta rotina já está na lista: assim ela fica repetida no plano."), "Conduta" (textarea 3 linhas; dica "A primeira linha é o nome que ela vê na lista e no lembrete. Nas linhas de baixo, a explicação."; placeholder "Ex.: Creatina\n5 g por dia, com água, de manhã"), Tempo de uso ("Frequência": "Diário"/"Semanal"/"Mensal"; "Quantas vezes na semana" 1–7; "Por quanto tempo": "Com prazo" + "Quantos dias" (1–3650) ou "Tempo indeterminado"), "Horário" (time), botões "Subir item N"/"Descer item N". Vazio: "O plano está sem rotinas. Leia a prescrição ou acrescente à mão.". Botão "+ Acrescentar item".
   - "Salvar como modelo" (grava protocolo em Configurações › Protocolos).
   - Validação: "Escreva a conduta (a primeira linha é o nome)."; "Horário inválido.".
6. **"Para a paciente"** (cartão, se ligado): h3 "Próximos passos" — `EditorPassos`: "Próximo passo N" com remover, "O que fazer" (placeholder "Ex.: refazer ferritina"; "Descreva o próximo passo."), "Prazo" (data; "Data inválida."), "Tipo" ("Retorno"/"Exame"/"Outro"); botão "+ Acrescentar próximo passo". (Não há "Resumo da consulta" — removido a pedido da clínica; o campo `resumo_paciente` fica vazio.)
7. **Principais queixas / "Evolução das queixas"** (se ligadas; dentro do cartão do tipo como h3 "Principais queixas", ou cartão próprio h2 "Evolução das queixas" quando não há tipo):
   - Texto: "Intensidade de 0 (não sente mais) a 10 (muito forte), ou o valor medido (ex.: peso em kg). Deixe em branco a queixa que não foi conversada. Só a equipe vê."
   - Para cada queixa ativa: texto; "Anterior: <nota 7 | 72 kg>, em dd/mm/aaaa." + mini gráfico (altura 140); intensidade = rádios 0–10 (`aria-label="Nota de 0 a 10: <queixa>"`); número = campo numérico ≥ 0 com unidade; "Limpar nota"/"Limpar valor"; "Observação" (textarea, até 1000); "Parar de acompanhar" → "Parar de acompanhar \"<queixa>\"? A evolução fica guardada na ficha." "Sim, parar" / "Não" (grava **na hora** `nutri_queixas.ativa=false`).
   - "Nova queixa" (placeholder "Ex.: dor de cabeça") + "Como acompanhar" ("Intensidade (0 a 10)" / "Número com unidade (ex.: peso em kg)") + "Unidade" (menu de unidades; obrigatória para número, até 20: "Escreva a unidade (ex.: kg)."), botão "+ adicionar queixa" (grava **na hora** em `nutri_queixas`; texto até 500: "Escreva a queixa.").
   - Vazio: "Nenhuma queixa acompanhada.". Validações: observação sem nota → "Dê uma nota de 0 a 10 (ou apague a observação)." / "Escreva o valor (ou apague a observação)."; "A nota vai de 0 a 10."; "Valor inválido." (0–100000); "Use até 1000 letras.".
8. **"Só a equipe"**: "Notas internas" (textarea 4 linhas; dica "A paciente nunca vê estas notas.").
9. Mensagens: "Confira os campos marcados."; erro de criação do atendimento (ex.: "Crie um tipo de atendimento de “Um dia” em Configurações › Tipos de atendimento.").
10. Botões: "Salvar consulta" ("Salvando…"; após falha "Tentar de novo"); "Cancelar" (após salvamento parcial vira "Fechar" ou, na página, "Voltar para a ficha").

### 4.3 Gravação (`executarSalvarConsulta`), em etapas retomáveis
Antes: se não há atendimento na data, cria o **atendimento do dia** (`criarAtendimentoDoDia`: primeiro tipo de atendimento não arquivado com duração "um_dia"; `nutri_acompanhamentos` com início = fim = data, status ativo). Se não há anexo e há receita, gera o PDF (`receita.pdf`) como arquivo da consulta. Rotinas iguais (título normalizado) a uma do plano reaproveitam o id (as marcações continuam). Etapas, na ordem (para na que falhar; "Tentar de novo" retoma; ids fixos → upsert sem duplicar):

| Etapa | Rótulo ("Consulta salva em parte") | Grava |
|---|---|---|
| arquivo | "Arquivo da prescrição" | storage `prescricoes/` |
| consulta | "Consulta" | `nutri_consultas` (`id, cliente_id, paciente_id, acompanhamento_id, data, resumo_paciente, prescricao_path, criado_por`) |
| modelo | "Perguntas do tipo de consulta" | `nutri_consulta_respostas` (`consulta_id, cliente_id, paciente_id, versao_id, form` (foto da versão), `respostas, atualizado_por`) — só equipe lê |
| notas | "Notas internas" | `nutri_consultas_internas` (`consulta_id, cliente_id, notas_internas`) |
| plano | "Rotinas no plano da paciente" | `nutri_plano_itens` (upsert só do que entrou/mudou, com `consulta_id`; desativa as rotinas que saíram da lista). Rotina existente Única/Quando acontecer mantém frequência, título e categoria. Só se há atendimento. |
| passos | "Próximos passos" | `nutri_proximos_passos` (`id, cliente_id, paciente_id, consulta_id, descricao, prazo, tipo`) |
| queixas | "Evolução das queixas" | `nutri_queixas_evolucao` (`queixa_id, consulta_id, cliente_id, paciente_id, nota` (intensidade) ou `valor` (número), `observacao`) — só as com nota; insert ignorando duplicados |

- Mensagens de falha: "Não consegui enviar o arquivo da prescrição. Tente de novo."; "Não consegui salvar a consulta. Tente de novo."; "Não consegui salvar as respostas do tipo de consulta. Tente de novo."; "Não consegui salvar as notas internas. Tente de novo."; "Não consegui pôr as rotinas no plano da paciente. Tente de novo."; "Não consegui salvar os próximos passos. Tente de novo."; "Não consegui salvar a evolução das queixas. Tente de novo."; "Sem conexão. Confira a internet e tente de novo.".
- Parcial: cartão "Consulta salva em parte" com cada etapa "salvo"/"pendente" + mensagem; a tela trava (só "Tentar de novo"). Fechar assim mostra o aviso da ficha (§2.13).
- Estado da janela informado à ficha: livre / sujo (conteúdo real diferente do último salvo; o tipo pré-selecionado sozinho não conta) / salvando / parcial.
- Diferença para a paciente: ela vê no app o PDF da prescrição (prescrições), as condutas do plano, os próximos passos. Não vê respostas do tipo de consulta, notas internas, evolução das queixas.

---

## 5. Cadastro e novo atendimento (`/painel/pacientes/nova`)

A rota tem dois modos (`?paciente=<id>`):

### 5.1 Sem `?paciente` — "Cadastrar paciente" (`CadastroPaciente`)
- h1 "Cadastrar paciente"; texto "Só os dados dela. A primeira consulta você inicia depois, na ficha, em Consultas."
- Cartão h2 "Dados cadastrais" (grade 2 colunas):
  - "Nome completo" (pode vir pré-preenchido pelo nome guardado na agenda da tela Início) — mínimo 3 letras, espaços normalizados: "Informe o nome completo (mínimo de 3 letras).".
  - "E-mail" (dica "O convite e o acesso dela usam este e-mail.") — normalizado (trim, minúsculas), regex simples: "Informe um e-mail válido.". Único por clínica (índice `nutri_pacientes_email_unico`): "Já existe uma paciente com este e-mail. Se ela foi arquivada, encontre-a em Pacientes, no filtro Arquivadas, e reative.".
  - "WhatsApp" (tel; dica "Com DDD. Pode digitar com parênteses e traço.") — opcional; 10 a 13 dígitos: "O WhatsApp deve ter de 10 a 13 números, com DDD.". (Observação: o cadastro simples grava o texto digitado (`trim`), não só os dígitos — o `validarCadastro` do novo atendimento grava só dígitos. Inconsistência a decidir.)
  - "Data de nascimento" (data, opcional) — "Informe uma data de nascimento válida." / "A data de nascimento não pode ser no futuro.".
- Botões "Cadastrar paciente" ("Salvando…") e link "Cancelar" (→ `/painel/pacientes`). Erro genérico: "Não consegui salvar a paciente. Tente de novo.".
- Grava `nutri_pacientes` (`cliente_id, nome, email, whatsapp, nascimento, arquivada=false, app_liberado=false`). Sucesso → `/painel/pacientes/<id>?nova=1` (a ficha não usa `nova`).
- Não cria atendimento: o primeiro atendimento nasce na primeira consulta (atendimento "Um dia") ou pelo "Transformar em acompanhamento".

### 5.2 Com `?paciente=<id>` — "Novo atendimento"/"Primeira consulta" (`NovoAtendimento`) — **não há link na ficha atual** (o item de menu foi removido; só por URL direta)
- Estados: "Carregando a paciente…"; "Paciente não encontrada" + "Voltar para a lista"; "Não consegui carregar a paciente" + "Tentar de novo".
- h1 "Primeira consulta" (ou "Cadastrar paciente" sem paciente); texto "Você preenche o que sabe agora: atendimento, anamnese, plano e próximos passos. A paciente vê só o plano, as abas do formulário e as próximas consultas."
- Blocos: "Dados cadastrais" (mesmos campos, para paciente nova); "Atendimento": "Tipo de atendimento" (se a paciente está em acompanhamento vigente, só tipos "com período"; aviso "Ela está em acompanhamento agora. Para uma consulta dentro dele, use "Iniciar nova consulta" na seção Consultas."), "Data da consulta" (tipo Um dia) ou "Início"/"Duração"/"Término" (com período; início sugerido = dia seguinte ao fim do vigente ou hoje; ajuda "O atendimento atual continua até o fim dele. O novo começa na data escolhida." / "Um dia: só a data. Com período: início e duração."), tipos de acompanhamento (`TiposEtiquetas`: "+ adicionar tipo"/"Todos já marcados"; dica "Ex.: Climatério e Candidíase ao mesmo tempo. Só para registrar e filtrar a lista."), "Anamnese" (dica "Perguntas que a doutora preenche. A paciente não vê."), "Formulário da paciente" (opção "Sem formulário"; dica "Define as abas que a paciente vê no app." / "Sem formulário: no app ela vê só o plano. Dá para escolher um depois, na ficha (Trocar formulário)."). Avisos de configuração faltando com link: "Crie um tipo de atendimento para continuar." ("Abrir Tipos de atendimento"), "Publique uma anamnese para continuar." ("Abrir Anamneses"), "Publique um formulário da paciente para continuar." ("Abrir Formulários da paciente").
- "Anamnese da doutora" (só equipe; "Já vem com as respostas do atendimento anterior que ainda servem, para conferir."; recolhível).
- "Plano inicial da paciente" (`PlanoInicial`): rotinas agrupadas por categoria (Dieta, Suplemento, Medicação, Treino, Hidratação, Sono, Hábito), placeholder "Ex.: Tomar 2 ml de X pela manhã, ou Evitar açúcar", ritmo, "Por quanto tempo?", "Protocolo pronto" + "Usar um protocolo", "Salvar como protocolo"; plano anterior pré-preenchido.
- "Próximas consultas" ("Profissional e data prevista. A paciente vê o profissional, a data e a descrição no app dela: escreva a descrição pensando nela.") e "Próximas tecnologias" ("Procedimentos e tecnologias agendados. A paciente vê o nome, o profissional e a data no app dela.") → `nutri_agendamentos`.
- "Queixas principais" (só se a anamnese escolhida liga as queixas; placeholder "Ex.: ardência ao urinar"; medida).
- Botão "Criar atendimento" ("Salvando…"); "Confira os campos marcados.".
- Gravação em etapas retomáveis: paciente (nova) → atendimento → fotos ("Anamnese e formulário da paciente": `nutri_atend_anamnese` + `nutri_atend_formularios`) → respostas da anamnese → plano → tipos → agendamentos ("Próximas consultas e tecnologias") → queixas → anotação ("Observação clínica": removida da tela, vai vazia) → convite ("Link de acesso", só nova). Resultado: "<nome> foi cadastrada" / "Atendimento criado" / "Atendimento de <nome> incompleto", lista feito/pendente, "Faltou: …", "Tentar de novo"/"Tentando…", "Abrir a ficha de <nome>", e o cartão de convite para paciente nova.
- (não confirmado) se este fluxo ainda é usado em produção; a ficha atual leva a "Iniciar nova consulta" + "Transformar em acompanhamento" + "Acompanhamentos". **Decisão da PO** se entra no SaaS.

### 5.3 Lista de pacientes (`/painel/pacientes`) — contexto
- Botão "Nova paciente"; busca "Buscar pelo nome" (sem acento/caixa); filtros por modalidade do atendimento atual (consulta/acompanhamento), por situação ("todas" / em acompanhamento / acompanhamento finalizado), por tipo de acompanhamento (`FiltroTipoAcomp`) e "Arquivadas". Pílula "Consulta"/"Acompanhamento" por linha. Vazio: "Nenhuma paciente com esse filtro." / "Nenhuma paciente cadastrada ainda."; erro "Não consegui carregar a lista. Atualize a página.". Avisos de exclusão: "Paciente excluída, com todos os dados dela." / "Paciente excluída. Alguns arquivos dela não puderam ser apagados agora; avise o suporte.". (Lido só pelos rótulos.)

---

## 6. Modelo de dados (Supabase, tabelas `nutri_*`)

Convenções do legado: toda tabela tem `cliente_id uuid not null default meu_cliente_id() references clientes(id)` (multi-clínica por RLS); FKs compostas `(…, paciente_id, cliente_id)` garantem que tudo fica na mesma clínica/paciente; ids uuid gerados na tela para upsert idempotente. Exclusão da paciente cascateia para tudo. Arquivos no bucket privado `nutri-arquivos` sob `<cliente>/<paciente>/{fotos|clinicas|exames|prescricoes|respostas}/<uuid>.<ext>` (checks de caminho no banco), sempre lidos por link assinado de 10 min. Papel "equipe" = qualquer usuário autenticado com `meu_cliente_id()` (sem distinção médica × secretária no banco); paciente = `auth_user_id` da linha em `nutri_pacientes` (com `arquivada=false`, `app_liberado=true` e sessão recente).

| Tabela | Colunas principais (tipo / regra) | Usada em |
|---|---|---|
| `nutri_pacientes` | id uuid; nome text nn; email text nn (único por clínica); whatsapp text; nascimento date; auth_user_id uuid único (conta da paciente); arquivada bool nn def false; app_liberado bool nn (def true no banco; cadastro grava false); criado_em | Cabeçalho, acesso ao app, arquivar/reativar/excluir, cadastro |
| `nutri_convites` | paciente_id; token text único `^[0-9a-f]{40}$`; expira_em (def now()+14 dias); usado_em | Convite (RPC `nutri_criar_convite` invalida o anterior) |
| `nutri_acompanhamentos` ("atendimentos") | paciente_id; inicio date; fim date; status `ativo`/`encerrado`; modalidade `consulta`/`acompanhamento` (derivada do tipo); tipo_atendimento_id → `nutri_tipos_atendimento`. Regras: consulta ⇒ inicio=fim; trigger sem sobreposição entre atendimentos não encerrados (erro 23P01); acompanhamento não volta a ser consulta e não começa antes da data da consulta (23514) | Cabeçalho, ações, linha do tempo, consulta |
| `nutri_tipos_atendimento` | nome; duracao `um_dia`/`periodo`; arquivado; ordem | Transformar, novo atendimento, atendimento do dia |
| `nutri_tipos_acompanhamento` | nome; arquivado; ordem | Tipos de acompanhamento |
| `nutri_atendimento_tipos_acomp` | PK (acompanhamento_id, tipo_id); paciente_id | Tipos de acompanhamento, filtro da lista |
| `nutri_anamneses` / `nutri_anamnese_versoes` | modelo (uso `anamnese`/`consulta` = tipo de consulta); versões numeradas, rascunho×publicada, form jsonb (`secoes`) | Anamnese do atendimento, tipo de consulta |
| `nutri_atend_anamnese` | PK acompanhamento_id; versao_id; form (foto); respostas jsonb; atualizado_por | Liga/desliga queixas; novo atendimento |
| `nutri_formularios` / `nutri_formulario_versoes` | formulário da paciente; versões com form jsonb (`abas`, perguntas, rotinas fixas, frequência por aba); sem perguntas `so_equipe` | Acompanhamentos, Respostas |
| `nutri_atend_formularios` | "foto" do formulário por atendimento: acompanhamento_id; versao_id; form; desde; ate (null = aberto; 1 aberto por atendimento) | Trocar formulário, Respostas, plano |
| `nutri_plano_itens` | acompanhamento_id; tipo `rotina`/`aba`; aba_id (só aba; única por atendimento); categoria (dieta…habito, opcional); titulo (obrig. na rotina); detalhe; frequencia `diaria`/`semanal`/`mensal`/`unica`/`quando`; vezes_semana 1–7 (só rotina semanal); horario time; ativo; ordem; duracao text (def "Até o fim do programa", tamanho limitado); plano_id (só rotina); consulta_id | Condutas (Resumo/Acompanhamentos), consulta, adesão |
| `nutri_plano_registros` | PK (item_id, periodo); feito; registrado_em (marcações da paciente) | Calendário de adesão, check-in, o que mudou |
| `nutri_planos` | acompanhamento_id; nome (1–80); inicio; origem_id; encerrado_em (null = aberto, 1 aberto por atendimento); itens jsonb (foto ao fechar); criado_por. RPC `nutri_duplicar_plano` | Versões do plano |
| `nutri_respostas_abas` | PK (atend_formulario_id, aba_id, periodo, registro 0–50); versao_id; respostas jsonb (< 64 KB; imagem só da pasta da própria paciente); enviada_em | Respostas, eventos recentes |
| `nutri_modelos_protocolo` | nome; itens jsonb | Protocolos ("Usar um protocolo", "Salvar como modelo") |
| `nutri_consultas` | paciente_id; acompanhamento_id (set null); data; resumo_paciente; prescricao_path (check de caminho); criado_por | Consultas |
| `nutri_consultas_internas` | PK consulta_id; notas_internas | Notas internas |
| `nutri_consulta_respostas` | PK consulta_id; versao_id; form (foto); respostas; atualizado_por | Tipo de consulta |
| `nutri_proximos_passos` | consulta_id; descricao nn; prazo date; tipo `retorno`/`exame`/`outro`; concluido_em | Próximos passos |
| `nutri_queixas` | texto (1–500); ativa; criada_em; medida `intensidade`/`numero`; unidade (1–20); inicial numeric (intensidade inteiro 0–10) ; inicial_em date | Queixas |
| `nutri_queixas_evolucao` | PK (queixa_id, consulta_id); nota int 0–10 ou valor numeric (um dos dois); observacao ≤ 1000 | Queixas (gráficos, consulta) |
| `nutri_anotacoes` | texto 1–5000; criada_em; autora ≤ 120 | Anotações clínicas (histórico de consultas) |
| `nutri_agendamentos` | acompanhamento_id; tipo `consulta`/`tecnologia`; profissional ≤ 120; descricao ≤ 500; data_prevista; feito; ordem | Próximas consultas/tecnologias (não exibido na ficha atual) |
| `nutri_exames` | arquivo_path; tipo `laboratorial`/`bioimpedancia`; enviado_por `paciente`/`equipe`; titulo; laboratorio; data_coleta; status `lendo`/`lido`/`falha`/`analisado`; erro_leitura; resumo_leitura; obs_gerais; analisado_em/por; visto_em; criado_em | Evolução (exames), KPI "Exames a analisar" |
| `nutri_exames_internos` | PK exame_id; obs_internas | Tela do exame |
| `nutri_marcadores` | exame_id; chave; nome_original; valor numeric; valor_texto; unidade; ref_min/ref_max/ref_texto; situacao `normal`/`baixo`/`alto`/`sem_referencia`; data_coleta; corrigido | Gráficos de exames |
| `nutri_medidas` | data; peso; cintura; quadril; massa_magra; gordura_pct; agua_pct; origem `paciente`/`equipe`/`bioimpedancia`; exame_id | Peso e medidas |
| `nutri_fotos` | tipo `refeicao`/`corpo_frente`/`corpo_lado`/`corpo_costas`/`clinico`; path; data; legenda | Fotos |
| `nutri_receituario` | PK cliente_id; nome, registro, especialidade, telefone, email, instagram, endereco, modelo_caminho, margem_topo/base (10–200) | PDF da receita |
| `nutri_config` | limiar_adesao (60), dias_sem_registro (3), msg_whatsapp; + `queixas_ativas` (SQL 22, em tabela não confirmada) | Configurações (não lido em detalhe) |
| Legado/obsoleto | `nutri_protocolo_itens`, `nutri_registros`, `nutri_semanal`, `nutri_resumos` (ResumoRetorno), `nutri_push`, `nutri_avisos_enviados` | Não usados pela ficha atual (não confirmado para `nutri_resumos`) |
| Externas (Operacional) | `public.consultas` (agenda; código CONS####, paciente_codigo P####, status, data_consulta, horario, horario_fim, tipo_atendimento, tipo_consulta), `public.cadastro_pacientes` (só leitura), `public.catalogos` (`tipos_consulta`) | Seção Agenda |

Edge Functions usadas: `nutri-ler-exame-mychelle` (IA lê laudo), `nutri-ler-prescricao-mychelle` (IA lê prescrição). Fora do escopo: Redis/worker — no SaaS a leitura por IA precisa caber em job curto/síncrono (ver riscos).

---

## 7. Funcionalidades propostas (liberáveis por cliente) e dependências

| Funcionalidade proposta | O que inclui |
|---|---|
| **F0 Ficha base** (obrigatória) | Rota da ficha, menu de seções, cabeçalho (nome, modalidade, tipos, datas, contato, barra do período, avisos de vencido/próximo), estados de carga, ações Arquivar/Reativar/Excluir, aviso "paciente arquivada". Tabelas: pacientes, atendimentos. |
| **F1 Atendimentos (ciclo)** | Atendimento "Um dia" criado na 1ª consulta, "Transformar em acompanhamento", "Corrigir data", "Encerrar acompanhamento", regras de sobreposição; catálogo de tipos de atendimento. |
| **F2 Tipos de acompanhamento** | Item "Tipos de acompanhamento" no menu, chips no cabeçalho, etapa no Transformar, filtro na lista. Catálogo de tipos de acompanhamento. |
| **F3 Acesso da paciente (app)** | Chave "Acesso ao app", Convite de acesso (gerar, copiar, enviar no WhatsApp), pílula "convite pendente". Depende do app da paciente. |
| **F4 Resumo** | KPIs (exames a analisar, novos eventos), "O que mudou desde a última consulta", Calendário de adesão, Condutas (leitura), Eventos recentes, Principais queixas (leitura). Cada bloco aparece só se a funcionalidade de origem estiver ligada. |
| **F5 Consultas (histórico + nova consulta)** | Seção Consultas, linha do tempo, "Iniciar nova consulta", data, notas internas, próximos passos, salvamento em etapas, rascunho local, aviso de parcial. |
| **F5a Tipos de consulta (perguntas da doutora)** | Catálogo de tipos de consulta com versões; perguntas na consulta; gráficos "Evolução ao longo das consultas"; liga/desliga blocos. |
| **F5b Receita e prescrição** | Editor de receita (busca CMED, texto livre, tarja preta), PDF com receituário da clínica, anexo de prescrição, "Abrir prescrição". |
| **F5c Leitura de prescrição por IA** | "Ler prescrição" (Edge Function) → condutas sugeridas. |
| **F6 Acompanhamentos (plano)** | Seção Acompanhamentos: condutas (CRUD, reordenar, prazo), versões do plano (Plano N, histórico, "Usar este plano de novo"), "O que mudou", protocolos ("Usar um protocolo", "Salvar como modelo"), condutas na consulta, "Levar os itens para o plano". |
| **F6a Formulário da paciente** | Escolher/Trocar formulário (prévia de abas que saem), abas no plano (sincronização), rotinas fixas do formulário, prévia do app, seção Respostas, Eventos recentes, KPI novos eventos. Catálogo de formulários com versões. |
| **F7 Respostas** | Seção Respostas (gráficos por pergunta numérica, textos, imagens; formulários anteriores). Depende de F6a. |
| **F8 Adesão** | Calendário de adesão (Resumo e Evolução), filtro por conduta, check-in, frases "Marcou o plano em X de Y dias". Depende de F6 + marcações no app (F3). |
| **F9 Peso e medidas** | Bloco "Peso e medidas" da Evolução (registrar, gráficos, variação). |
| **F10 Exames** | "Enviar exame", gráficos de marcadores com faixa de referência, "Arquivos dos exames", KPI e frases de exames, tela de análise do exame (fora da ficha). |
| **F10a Leitura de exames por IA** | Edge Function que extrai marcadores; status lendo/lido/falha. Depende de F10. |
| **F11 Fotos** | "Evolução: antes e depois", "Anexos clínicos", comparação "Antes e depois", apagar foto. |
| **F12 Queixas** | Queixas acompanhadas (criar, parar, nota/valor por consulta, ponto de partida), gráficos no Resumo/Evolução/consulta, liga/desliga por anamnese ou tipo de consulta. Depende de F5. |
| **F13 Agenda da paciente** | Seção Agenda (próximos/anteriores) e "Agendar horário". No legado depende do sistema Operacional externo; no SaaS deve usar a agenda do módulo Operação. |
| **F14 Anotações clínicas privadas** (opcional) | Painel "Anotações clínicas (privadas)" (existe no código, desligado na ficha) e "Anotações clínicas do dia" no histórico. |
| **F15 Próximas consultas e tecnologias** (opcional) | `nutri_agendamentos` (no Novo atendimento e no app da paciente); bloco existe no código, não aparece na ficha atual. |

Dependências: F1←F0; F2←F1; F4 mostra blocos de F6/F8/F10/F12/F6a conforme ligados; F5←F1 (cria atendimento do dia); F5a/F5b/F5c←F5; F6←F1 (plano é por atendimento) e se alimenta de F5; F6a←F6 e F3 (para fazer sentido); F7←F6a; F8←F6 + F3; F10a←F10; F12←F5 (notas por consulta) e opcionalmente F5a (liga/desliga); F13←módulo de agenda do SaaS.

---

## 8. Cobertura da leitura

Lidos inteiros (37): `app/painel/pacientes/[id]/page.tsx`, `app/painel/pacientes/[id]/consulta/nova/page.tsx`, `app/painel/pacientes/nova/page.tsx`; `componentes/painel/`: FichaPaciente, FichaPrograma, PlanoPaciente, AbaConsultas, AbaEvolucao, AbaFotos, AbaRespostas, AbaExames, CartaoConvite, ConsultaNaFicha, EvolucaoQueixasAdesao, TempoDeUso, HistoricoRespostas, ProximosHorarios, FormularioDaPaciente, GraficoMarcador, EditorItens, EditorPassos, EditorReceita, CadastroPaciente, CamposPeriodo, BotaoWhatsapp, FormConsulta, SalvarComoModelo; `componentes/paciente/`: GraficosEvolucao, RegistrarMedidas; `lib/dados/`: paciente, queixas, respostas-abas, evolucao, exames, fotos, atendimento-do-dia.

Lidos em parte (trechos relevantes à ficha): `AbaAnamnese.tsx` (linhas 1–280 + rótulos; o resto é a anamnese da doutora, não usada pela ficha com `so="plano"`), `AgendaInicio.tsx` (só `JanelaAgendar`), `componentes/paciente/Fotos.tsx` (só `EnvioFoto`), `NovoAtendimento.tsx` (1–200, 462–532 + rótulos), `NovoAtendimentoListas.tsx` e `NovoAtendimentoPlano.tsx` (rótulos), `lib/dados/plano.ts` (26–155, 262–600), `lib/dados/consulta.ts` (17–75, 255–300, 336–800, 916–960), `lib/dados/exame.ts` (exports + `listarExamesDaPaciente`), `lib/dados/anamnese.ts` (`definirTiposAcomp`, `abasQueSaem`, `trocarFormulario`, `MSG_FORMULARIO_MUDOU`), `lib/dados/agendar.ts` (quase todo), `lib/dados/receituario.ts`, `lib/dados/novo-atendimento.ts` (comentários e exports), `lib/nutri/exames.ts` (`exameParaAnalisar`); SQL `supabase/nutri/` 01, 02, 04, 08, 09, 10, 15, 18, 19, 22, 23, 25, 27, 28, 29 (só DDL/constraints extraídos por script).

Só rótulos/assinaturas (não usados pela ficha atual ou periféricos): `app/painel/pacientes/page.tsx`, LinhaDoTempo, ResumoRetorno (resumo de retorno por IA, `nutri_resumos` — não aparece na ficha), TabelaMarcadores e CorrigirValor (usados na tela de exame `/painel/exames/[id]`, fora da ficha), useObservacao (texto com autosave; não usado pela ficha atual), formatos.ts.

Não lidos (motivo): `lib/dados/catalogos.ts`, `modelos.ts`, `modelos-form.ts`, `inicio.ts`, `prazos.ts`, `agenda.ts`, `lib/nutri/adesao.ts` (regras de adesão — resumidas pelo uso em `montarFicha`; detalhes de `calcularAdesao`, `marcasDoPlano`, `nutri_periodo_valido` não confirmados), `componentes/formularios/*` (AnamneseDaDoutora, RespostasLeitura — renderização dos formulários dinâmicos), `PreviaFormularioPaciente.tsx`, `SeletorTipo.tsx`, `FiltroTipoAcomp.tsx`, `componentes/config/MenuUnidade`, `lib/receita/*` (PDF, posologia, CMED), Edge Functions (`supabase/functions`), SQL 03 (storage), 05, 06, 11–14, 16, 17, 20, 21, 24, 26, 30, 31, `agendador-mychelle.sql`, `legado/` — por tamanho/escopo. `07-semente-formularios.sql`, `teste-local/`, `99-teste-rls.sql`, `.env*` e qualquer seed/CSV/JSON de dados: **não abertos** por regra.

---

## 9. Plano de construção no SaaS (proposto em 01/12/2026, aguardando aceite)

Módulo próprio **Pacientes** (`pacientes`), com o cadastro e a ficha; a Operação passa a depender dele. Cada seção da ficha é uma funcionalidade que o adm libera por cliente. Ordem dos cards:

| Card | Funcionalidades | Base no legado |
|---|---|---|
| PA01 | Módulo Pacientes; ficha (cabeçalho, menu de seções, Resumo); seção Agenda (usa a agenda da Operação); arquivar/reativar; excluir de vez | F0, F13 |
| PA02 | Atendimentos (consulta de um dia, acompanhamento com período, transformar, corrigir data, encerrar) e tipos de acompanhamento | F1, F2 |
| PA03 | Consultas (histórico em linha do tempo, nova consulta em etapas, notas internas, próximos passos) e queixas | F5, F12 |
| PA04 | Tipos de consulta com perguntas (versões) e gráficos ao longo das consultas | F5a |
| PA05 | Acompanhamentos: condutas, versões do plano, protocolos | F6 |
| PA06 | Peso e medidas; fotos (antes e depois, anexos clínicos, comparação) | F9, F11 |
| PA07 | Exames (envio, marcadores, faixa de referência, tela de análise) | F10 |
| PA08 | Receita e prescrição em PDF | F5b |
| PA09 | Formulário da paciente, respostas, adesão e app da paciente (convite, acesso) | F6a, F7, F8, F3 |
| PA10 | Leituras por IA (exame e prescrição) — exige decisão sobre execução sem worker longo | F10a, F5c |
