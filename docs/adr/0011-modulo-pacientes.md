# ADR 0011: módulo Pacientes, separado da Operação, com a ficha por funcionalidades

> **Card:** PA01 · 02/12/2026 · Aceito pela PO em chat

> **Substituído pelo ADR 0012 (MC12, 03/12/2026).** O módulo Pacientes e a tabela `pacientes_patients` saíram do código; a ficha é a da cópia (Painel Central). O `renamed` no manifesto e a ligação automática de dependências continuam no núcleo. Fica como histórico.

**Contexto.** A PO pediu que a página da paciente do legado (ficha com seções, `docs/plano/ficha-paciente-legado.md`) seja reproduzida e que cada seção seja uma funcionalidade que o adm libera por cliente. O cadastro de pacientes era uma funcionalidade da Operação (`operacao.pacientes`), mas a ficha vai crescer bem além da agenda (consultas, plano, evolução, exames, fotos) e há clientes que usam acompanhamento sem a operação completa.

**Decisão.**
- Novo módulo `pacientes`, dono do cadastro (`pacientes_patients`, antes `operacao_patients`) e da ficha. Funcionalidades: `cadastro` (padrão, essencial), `ficha`, `agenda` (seção, requer a ficha), `arquivar`, `excluir`. Permissões `pacientes.paciente.view|create|update|archive|delete`; `delete` é só do Super Adm.
- A Operação declara `dependencies: ['core', 'pacientes']`. `Entitlements::module()` já exigia as dependências; agora `SyncEntitlements` liga junto o módulo de que outro depende: se estava desligado, com as funcionalidades padrão; se já estava ligado, mantendo as dele. Desligar a Operação não desliga Pacientes.
- Manifesto ganha `renamed` (nome antigo => novo). No `access:sync`, antes de apagar o antigo, quem tinha a funcionalidade antiga passa a ter o módulo e a funcionalidade novos, e cada perfil (de sistema ou do cliente) com a permissão antiga recebe a nova no mesmo escopo. Serve para qualquer mudança futura de nome ou de módulo.
- A ficha segue o esqueleto do legado: cabeçalho (nome, contato, última consulta), menu de seções (só as liberadas), ações no menu ⋯ com confirmação abaixo do cabeçalho. Seção inválida ou não liberada volta ao Resumo. A seção Agenda lê a agenda da própria Operação (no legado era outro sistema) e respeita o escopo de quem vê.
- Arquivar = `archived_at`: some das listas e da busca da agenda, não recebe consulta nova, o histórico fica. Excluir de vez apaga a paciente e as consultas dela, exige digitar o nome e grava na auditoria só o identificador.

**Consequências.** A tabela muda de nome (as FKs da agenda acompanham). Rotas de paciente saem de `/operacao/pacientes` para `/pacientes`. Clientes que já tinham Pacientes na Operação passam a ter o módulo com o cadastro; a ficha e as seções novas nascem desligadas (ADR 0010) até o adm liberar. Os cards PA02 a PA10 acrescentam seções a esta ficha.
