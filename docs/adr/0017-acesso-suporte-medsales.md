# ADR 0017: acesso de suporte da MedSales em cada cliente

> **Card:** PL02 · 07/12/2026 · Aceito pela PO em chat · Altera o ADR 0005

**Contexto.** O ADR 0005 separava a plataforma das clínicas: administrar a plataforma não dava login nem dados de cliente. A PO decidiu que o Super Adm da MedSales deve ter, por padrão, acesso a todo cliente cadastrado, e que esse acesso apareça na equipe da clínica identificado como suporte.

**Decisão.**
- Ao cadastrar um cliente, cada admin ativo da plataforma (com e-mail) ganha um vínculo no cliente com o papel Super Adm (`tenant_owner`), marcado com `memberships.support = true`. Entra no endereço da clínica com o mesmo e-mail e senha.
- O painel `admin.` continua sem dados de cliente. O acesso a dados só acontece no host da clínica, com a sessão daquele contexto e a auditoria da clínica.
- Na Equipe, o vínculo aparece com o selo "Suporte MedSales". A clínica não edita, suspende, troca a senha nem exclui (`AccessProfiles::canManage` recusa).
- O suporte não conta como Super Adm da clínica: a regra do último Super Adm exige um Super Adm próprio.
- Só a plataforma remove (página do cliente › Pessoas). O vínculo fica como `removed`, sem papéis; o histórico permanece.
- `php artisan platform:acesso-suporte [--cliente=subdominio]` aplica aos clientes já cadastrados. Não duplica e não refaz vínculo removido nem mexe em quem já é da equipe.
- Concessão e remoção ficam na auditoria da plataforma (`platform.tenant.support_granted` e `platform.tenant.support_revoked`).

**Consequências.**
- A senha de um admin da plataforma abre todas as clínicas. MFA (A04) passa a ser obrigatório antes de produção.
- A equipe MedSales acessa dados de pacientes de todas as clínicas: o contrato com as clínicas deve prever o acesso de suporte (LGPD).
- Admin criado depois não ganha acesso aos clientes antigos sozinho: rodar o comando.
- Rodar o comando em produção exige autorização da PO.
