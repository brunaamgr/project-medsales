# ADR 0008: modelos de formulário globais, só da plataforma

> **Card:** OP02 · 25/11/2026 · Aceito pela PO em chat

> **Substituído pelo ADR 0012 (MC12, 03/12/2026).** Os modelos da agenda e a tabela `operacao_form_templates` saíram do código. Fica como histórico.

**Contexto.** Os modelos da agenda eram fixos no código e o próprio cliente podia aplicá-los, sem confirmação. A PO decidiu que ficam só no painel SaaS, com criação de novos.

**Decisão.**
- `operacao_form_templates` não tem `tenant_id`: pertence à plataforma. É a primeira tabela global de um módulo, incluída nas listas de exceção de `SchemaTest` e `ArchTest`.
- Só rotas do host da plataforma usam o model. Nenhum valor de consulta ou paciente entra nele.
- Os três modelos originais seguem no código: duplicam-se, não se alteram.
- Modelo criado a partir de um cliente leva ordem, nomes, tipos e obrigatoriedade. **Opções de lista não são copiadas**, porque podem conter nomes de pessoas, e a chave interna do campo também não.
- Aplicar usa o mesmo cálculo da tela de confirmação (`TemplatePlan`). Não apaga campo, consulta ou valor; não restaura campo excluído; campo de mesmo nome e tipo é aproveitado. Se faltar opção em lista a criar, ou passar do limite, nada é aplicado.
- O modelo é copiado, não vinculado: editar ou excluir um modelo não muda quem já o recebeu.

**Extensão do core.** `Routes/platform-global.php` (telas do módulo na plataforma sem cliente) e `platform_menu` no `module.php`.

**Consequências.** Não há desfazer automático. O nome do campo é copiado de um cliente; cabe à plataforma revisá-lo.
