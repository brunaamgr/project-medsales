# ADR 0019: Acompanhamento como módulo próprio, com submódulos e requisito de outro módulo

> **Card:** AC09 · 07/12/2026 · Aceito pela PO em chat · Altera o ADR 0013 e segue o ADR 0018

**Contexto.** O ADR 0013 colocou a cópia do Acompanhamento da Mychelle dentro da Operação, como uma funcionalidade só (`operacao.acompanhamento`). Com o ADR 0018, cada card da Operação virou um submódulo liberado por cliente. A PO pediu o mesmo para o Acompanhamento: módulo próprio e cada tela um submódulo. Hoje só a Mychelle tem Acompanhamento. Outros clientes têm acompanhamentos de outros tipos (no mapeamento dos clientes), ainda não construídos. O Acompanhamento da Mychelle usa a agenda, o cadastro e o agendar da Operação · linha Mychelle.

**Decisão.**
- **Módulo `acompanhamento`** (`app/Modules/Acompanhamento`), com o código, os models, as tabelas `ac_*` e as migrations que estavam na Operação. Depende do módulo `operacao`. A URL continua `/operacao/acompanhamento` (`url` do manifesto), para não quebrar links nem as telas React copiadas.
- **Linhas, como na Operação.** A cópia da Mychelle é a **linha Mychelle**, com 5 submódulos:
  - **Início e agenda** (`acompanhamento.painel`): a base da linha.
  - **Pacientes** (`acompanhamento.pacientes`): requer a base.
  - **Novo atendimento** (`acompanhamento.atendimento`): requer Pacientes.
  - **Ficha da paciente** (`acompanhamento.ficha`): requer Pacientes.
  - **Configurações** (`acompanhamento.configuracoes`): requer a base.
  - As telas que ainda faltam copiar (AC04b a AC08) entram como submódulos novos da linha. Um cliente com Acompanhamento igual ao da Mychelle usa a mesma linha. Um diferente ganha linha própria.
- **Requisito de outro módulo (`needs`).** O manifesto ganhou `needs` na funcionalidade: lista de funcionalidades de outro módulo (que precisa estar em `dependencies`) sem as quais ela não funciona.
  - A base da linha Mychelle exige `operacao.painel` e `operacao.agendamentos`.
  - `Entitlements` só considera a funcionalidade ligada com essas funcionalidades ligadas.
  - Ao salvar, `SyncEntitlements` e a conferência da plataforma tiram o que não tem o requisito.
  - A plataforma mostra "Requer Operação: …" na funcionalidade.
- **Trava por tela.**
  - As telas são uma página React só. O controller descobre a tela pelo caminho e devolve 404 se o submódulo dela estiver desligado.
  - Cada ação da API declara o submódulo, além da permissão. A leitura que várias telas usam fica com a base.
  - A barra do Acompanhamento esconde Pacientes, a busca e a engrenagem quando o submódulo correspondente não está liberado.
- **Permissões.** As quatro continuam, com nomes do módulo novo e presas ao submódulo:
  - `acompanhamento.painel.view`;
  - `acompanhamento.pacientes.manage`;
  - `acompanhamento.atendimento.manage`;
  - `acompanhamento.configuracoes.manage`.

  Mexer no atendimento pela ficha usa a permissão do Novo atendimento, então exige esse submódulo liberado.
- **Migração.** Os 5 submódulos têm `inherits: operacao.acompanhamento`: quem tinha o Acompanhamento ganha o módulo e os 5. As permissões antigas vão por `renamed`, com o mesmo escopo nos perfis. O `access:sync` apaga a funcionalidade antiga.
- **A Pré-anamnese fica na Operação.** É um card do hub da Operação da Mychelle. (Mudou no ADR 0020: virou módulo próprio.)

**Consequências.**
- A plataforma libera o Acompanhamento tela a tela, sem `if` por cliente.
- `needs` serve para qualquer módulo que dependa de funcionalidades de outro. Ele vale só para funcionalidades de módulos declarados em `dependencies`.
- No menu e no Início, o Acompanhamento aparece antes da Gestão Operacional, porque os módulos seguem a ordem do catálogo.
- Em produção, o `access:sync` do deploy faz a migração. Quem tinha o Acompanhamento continua vendo tudo o que via.
