# ADR 0018: uma Operação só, com cada card do hub como submódulo

> **Cards:** OP10 e OP11 · 07/12/2026 · Aceito pela PO em chat · Altera o ADR 0015

**Contexto.** O ADR 0015 criou um módulo por cliente para o que já existe na Vercel: `operacao` (Mychelle) e `operacao_pinhabel` (Pinhabel). Cada um era liberado inteiro. A PO precisa liberar card a card, para que outro cliente possa ter, por exemplo, só Entradas, ou tudo. Também pediu um módulo Operação só, com submódulos idênticos fundidos e os diferentes separados por cliente. Na análise, nenhum card é igual entre as duas Operações: os campos, as tabelas e as regras são diferentes em todos (até Entradas, Saídas e Estoque). Por isso há dois grupos, as **linhas**, e nada é fundido.

**Decisão.**
- **Um módulo `operacao`.** O código da Pinhabel vira uma *parte* dele (`app/Modules/Operacao/Pinhabel`). O manifesto ganhou `parts`: pastas com rotas, telas e migrations próprias, prefixo de nome de rota e namespace de view. A URL (`/operacao/pinhabel`), os nomes `operacao_pinhabel.*`, as views `operacao_pinhabel::`, as tabelas `pin_*` e os arquivos em `public/legado-pinhabel` não mudam.
- **Submódulo = funcionalidade.** Cada card do hub é uma funcionalidade liberada por cliente. As funcionalidades ficam em grupos (`groups` no manifesto, `group` em cada uma):
  - **Linha Mychelle (14; 13 desde o ADR 0019, que levou o Acompanhamento para módulo próprio; 12 desde o ADR 0020, que levou a Pré-anamnese):** `operacao.painel` (base) e uma por card: `operacao.<tela>`, mais Acompanhamento e Pré-anamnese.
  - **Linha Pinhabel (18):** `operacao.pinhabel_painel` (base) e `operacao.pinhabel_<tela>`. Sub-card depende do card principal: Estoque de injetáveis de Injetáveis, Histórico de entradas de Entradas, Histórico de saídas de Saídas.
  - Todo card exige a base da linha (`requires`). Sem a base, o card é desligado ao salvar.
- **Permissão presa ao card.** Cada tela tem a sua permissão (`operacao.<tela>.view`, `operacao.pinhabel_<tela>.view`) ligada à funcionalidade do card. Como a permissão só vale com a funcionalidade ligada, o card some do hub, a página dá 404, a tela some dos Perfis e as ações da API respondem 403. Ação usada por mais de uma tela aceita qualquer uma delas (Entradas sozinha cadastra paciente).
- **Linhas separadas.** Uma linha não abre a outra. Cada linha tem os próprios pacientes, cadastros e lançamentos. Um cliente pode ter as duas, e a plataforma avisa quando isso acontece.
- **Migração sem perder acesso.** O manifesto ganhou `inherits`: ao nascer, a funcionalidade é ligada em quem tinha a de origem. Quem tinha a Operação da Mychelle ganha todas as telas dela; quem tinha `operacao_pinhabel.painel` ganha a linha Pinhabel inteira. As permissões antigas `operacao_pinhabel.*` vão por `renamed` para as novas, com o mesmo escopo nos perfis. Depois o `access:sync` apaga o módulo antigo.
- **Plataforma (OP11).** A página do cliente mostra a Operação por linha, com contador ("x de y liberados"), "Marcar todos" e "Desmarcar". A página do módulo mostra uma linha por vez (abas), e salvar por uma aba mantém o que o cliente tem na outra.

**Consequências.**
- A plataforma libera qualquer combinação de cards por cliente, sem código novo e sem `if (cliente === ...)`.
- Continua o custo do ADR 0015: o código das duas linhas é repetido, e uma correção numa linha não chega à outra.
- Um próximo cliente com Operação própria na Vercel vira uma nova parte e uma nova linha do mesmo módulo, e não um módulo novo.
- Card novo de uma linha: entra em `Telas`/`TelasPinhabel` (funcionalidade, permissão e página), com o `group` da linha.
- Em produção, o `access:sync` do deploy faz a migração. Quem tinha a Operação continua vendo tudo o que via.
