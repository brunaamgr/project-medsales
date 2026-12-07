# ADR 0010: telas opcionais como funcionalidades, com dependência e no núcleo

> **Card:** OP04 · 01/12/2026 · Aceito pela PO em chat

**Contexto.** O OP03 ligou o calendário da semana e os cards do Início para todos os clientes. A PO decidiu que cada tela opcional é uma funcionalidade que a plataforma libera ou não, por cliente. Algumas só fazem sentido com outra (o calendário sem a agenda), e os cards do Início não pertencem a um módulo de negócio.

**Decisão.**
- Funcionalidade pode declarar `requires` (outra do mesmo módulo). O manifesto recusa dependência inexistente ou para si mesma.
- A dependência vale em três lugares: `SyncEntitlements` não liga a dependente sem a base (e desliga junto), a conferência do catálogo mostra o resultado já corrigido, e `Entitlements::feature()` trata a dependente como desligada se a base estiver desligada, mesmo que a linha no banco diga o contrário.
- O núcleo pode ter funcionalidades. Ele continua sempre ativo (sem linha em `tenant_modules`); na tela do cliente aparece como "Núcleo (sempre ativo)" com as funcionalidades dele. `ModuleRegistry::releasable()` = módulos de negócio + núcleo, se ele tiver funcionalidades. O catálogo por módulo continua só com os de negócio.
- Diretiva Blade `@feature('modulo.funcionalidade')` para as views do cliente. Fora do contexto do cliente (telas da plataforma), o controller calcula e passa a variável.
- Funcionalidades do OP04, todas desligadas por padrão: `operacao.agenda_semana` (requer agenda), `operacao.inicio_resumo` (requer agenda) e `core.inicio_atalhos`. A identidade visual continua para todos (decisão da PO).

**Consequências.** Desligar esconde a tela e bloqueia a rota (404), mas não apaga dados: horários, cores dos tipos e configurações ficam guardados. Quem já tinha o calendário pelo OP03 só volta a vê-lo depois que a plataforma liberar. Revisa o ADR 0009 apenas no que é exibido por padrão.
