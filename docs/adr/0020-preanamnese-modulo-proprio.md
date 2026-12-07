# ADR 0020: Pré-anamnese como módulo próprio, com três submódulos

> **Card:** PN02 · 07/12/2026 · Aceito pela PO em chat ("Aceito PN02") · Altera o ADR 0014 e segue os ADRs 0018 e 0019

**Contexto.** O ADR 0014 colocou a cópia da Pré-anamnese da Mychelle dentro da Operação, como uma funcionalidade só (`operacao.preanamnese`, que exigia o painel da Operação). Com os ADRs 0018 e 0019, Operação e Acompanhamento passaram a ser liberados submódulo a submódulo. A PO pediu o mesmo para a Pré-anamnese. A Pré-anamnese não usa nada da Operação: tem tabelas, telas, página pública e comandos próprios. Um cliente pode querer só o formulário, sem a Operação.

**Decisão.**
- **Módulo `preanamnese`** (`app/Modules/PreAnamnese`), com o código, os models, as tabelas `op_preanamnese_*` (nomes mantidos) e a migration que estavam na Operação. Depende só do núcleo, sem linhas. Os endereços não mudam: `/pre-anamnese` (público, o link que as pacientes recebem) e `/operacao/pre-anamnese` (equipe, pelo `url` do manifesto).
- **Três submódulos:**
  - **Formulário da paciente** (`preanamnese.formulario`): a base. Página pública, anexos e envio.
  - **Respostas** (`preanamnese.respostas`): requer o formulário. Lista, ficha e anexos, com `preanamnese.respostas.view`.
  - **Editor de perguntas** (`preanamnese.editor`): requer as Respostas, porque o editor é uma janela da página de Respostas. Salvar as perguntas pede `preanamnese.editor.manage`. Sem o submódulo, a engrenagem some e salvar é recusado, mesmo com a permissão no perfil.
- **Permissões renomeadas** (`renamed`, com o mesmo escopo nos perfis): `operacao.preanamnese.view` vira `preanamnese.respostas.view`, e `operacao.preanamnese.manage` vira `preanamnese.editor.manage`. Os papéis que tinham cada uma continuam com ela.
- **Sem a Operação.** O "Voltar" das Respostas leva ao hub da Operação quando o cliente tem a Operação, e ao Início do painel quando não tem. O card "Respostas Pré-anamnese" do hub da Operação continua e aparece com o submódulo Respostas.
- **Menu e Início próprios.** O módulo tem item no menu, card em "Áreas do sistema" e atalho no Acesso rápido, com o submódulo Respostas e a permissão.
- **Migração.** Os três submódulos têm `inherits: operacao.preanamnese`: quem tinha a Pré-anamnese ganha o módulo e os três. O `access:sync` apaga a funcionalidade e as permissões antigas.
- **Comandos mantidos:** `operacao:preanamnese-limpar` (agendado) e `operacao:preanamnese-importar` não mudam de nome.

**Consequências.**
- A linha Mychelle da Operação passa a ter 12 funcionalidades (a base e 11 cards).
- A plataforma libera a Pré-anamnese para qualquer cliente, com ou sem a Operação.
- No menu e no Início, os módulos seguem a ordem do catálogo: Acompanhamento, Gestão Operacional, Pré-anamnese.
- Em produção, o `access:sync` do deploy faz a migração. Quem tinha a Pré-anamnese continua vendo tudo o que via.
