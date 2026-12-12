# ADR 0005: painel da plataforma em host próprio

> **Cards:** F06b, A01 (parcial), A03 (parcial) · 24/11/2026 · Proposto (aguarda aceite da PO)

**Decisão.** O painel fica em `PLATFORM_HOST` (`admin.localhost`; produção `admin.medsalesbr.com`), no mesmo código e deploy.

- `platform_admins` é tabela global, fora do RBAC de tenant. Administrar a plataforma não dá login nem dados de cliente; isso exigirá break-glass. **Alterado pelo ADR 0017:** os admins ganham, em cada cliente, um vínculo de Super Adm marcado como suporte.
- A sessão guarda o contexto (`platform` ou `tenant:ID`) e só vale nele.
- Rotas com `Route::domain` mais o middleware `platform` (duas barreiras).
- O papel de sistema `platform_admin` (F08) segue sem permissões e não atribuível.
- Primeiro acesso por `php artisan platform:admin e-mail`; a senha é digitada, nunca argumento.
- Convite: token de 64 caracteres, só o hash no banco, 7 dias, uso único. Quem já tem conta confirma a senha atual.

**Antes de produção.** MFA e step-up (A04), CAPTCHA e, se possível, restrição de IP.

**Visual (PL02, 12/12/2026).** O painel segue a prévia "Medsales Admin": cores próprias da plataforma (`--color-terra*`, `--font-admin`), separadas das cores de cada cliente (`--color-brand-*`). A fonte é servida pelo próprio sistema, porque a CSP só aceita arquivos do próprio domínio; a cor da faixa do cliente vai como SVG pelo mesmo motivo (sem `style` inline). Os resumos por cliente (`TenantOverview`) rodam dentro do contexto de cada cliente e só a contagem sai. Ficam para depois, com card próprio: Planos, Cobrança, Notas, Implantação, Histórico, a tela Acessos com pessoas de todos os clientes, acesso por pessoa, busca ⌘K, alertas, "Ver como o cliente", desfazer e arquivar.
