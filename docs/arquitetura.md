# Arquitetura

> **Cards:** F01, F05, F06, F07, F08, F09

## Caminho de um request

1. `ResolveTenant` (primeiro do grupo web): host → tenant ativo, ou 404.
2. Sessão e autenticação.
3. `EnsureActiveMembership`: sessão criada neste tenant, vínculo ativo e limite absoluto; senão encerra a sessão.
4. `module:` e `feature:` → 404 se não contratado.
5. `permission:` → 403 e auditoria se o papel não permite.
6. Dentro do controller: `$user->can('modulo.recurso.acao', $model)` e `AccessResolver::restrict()`.

## Camadas de isolamento

| Camada | Onde |
|---|---|
| Escopo automático, falha sem contexto | `TenantScope` |
| Escrita conferida em create/update/delete | `BelongsToTenant` |
| Atalhos do Eloquent bloqueados em runtime | `TenantBuilder` |
| FKs compostas `(tenant_id, id)` | migrations |
| Regra de análise estática | `phpstan/Rules/ForbidTenantBypassRule.php` |
| Testes com dois tenants e teste de schema | `tests/Feature` |

Limite conhecido: sem RLS, SQL cru escrito nas exceções do `phpstan.neon` não é filtrado. Toda exceção nova exige revisão.

## Criar um módulo

1. `app/Modules/<Nome>/module.php` com slug, dependências, funcionalidades e permissões (`slug.recurso.acao`).
2. `Routes/web.php`, `Views/`, `Database/Migrations/` são carregados sozinhos. As rotas ficam em `/<slug>`; `url` no manifesto troca o caminho (ex.: `operacao/pinhabel`, ADR 0015). `Views/menu.blade.php` monta os itens do módulo no menu lateral e `Views/dashboard/atalhos.blade.php` e `cards.blade.php`, os do Início. Na plataforma: `Routes/platform.php` (por cliente), `Routes/platform-global.php` (sem cliente) e `platform_menu` no manifesto.
3. Models em `Models/` com `BelongsToTenant`; se usar escopos unit/own, implemente `ScopedResource`.
4. Ajuste `config/roles.php` e rode `php artisan access:sync`.
5. Opcional: `parts` no manifesto: subpasta com rotas, views e migrations próprias, URL, prefixo de rota e namespace de view (ex.: a linha Pinhabel da Operação, ADR 0018). `groups` agrupa funcionalidades na plataforma (`group` em cada uma), e `inherits` liga a funcionalidade nova em quem tinha a de origem. `needs` lista funcionalidades de outro módulo (em `dependencies`) sem as quais esta não vale (ADR 0019).
6. Opcional: `Views/dashboard/summary.blade.php` aparece no Início do cliente; trave-o com uma funcionalidade. Tela opcional = funcionalidade no manifesto (com `requires` se depender de outra) e `@feature` na view, `feature:` na rota (ADR 0010). Cores só pelas classes `brand-*` (tema por cliente, ADR 0009); atributo `style` é proibido pela CSP.

## Filas

O tenant vai no payload. Job de tenant suspenso falha. Despache dentro do `run()` com closure de bloco: devolver o
`PendingDispatch` de dentro do `run()` faz o job ser despachado depois, já sem o contexto.

## Catálogo de módulos na plataforma

> **Card:** A03

`/modulos` no painel SaaS mostra o que os manifestos declaram e libera por cliente. Não lê dado de cliente.

- `available` (padrão true): `false` = previsto, sem telas. Não é liberado por tela nem por `SyncEntitlements`; quem já tinha não perde ao salvar.
- `ModuleManifest::isAvailable()`: módulo sem nenhuma funcionalidade pronta não vai para novos clientes.
- A liberação passa por conferência. A impressão do estado visto (`fingerprint`) é exigida ao gravar; se algo mudou, nada é salvo.
- Ao entregar as telas de uma funcionalidade, retire o `'available' => false` dela no `module.php`.
- O catálogo só tem o que existe (OP05): hoje, Núcleo, Operação, com as linhas Mychelle (ADR 0012) e Pinhabel (ADR 0015), cada card liberado por cliente (ADR 0018), Acompanhamento, com a linha Mychelle e uma tela por submódulo (ADR 0019), e Pré-anamnese, sem linhas, com Formulário, Respostas e Editor (ADR 0020). O que um cliente já usa na Vercel entra como linha própria dele na Operação, congelada; o que é novo entra como módulo compartilhado. O que vem do legado está planejado em `docs/plano/mapeamento-clientes-modulos.md` e entra no manifesto quando for construído.
- `access:sync` apaga o que saiu dos manifestos: permissões (e nos perfis), funcionalidades e módulos, inclusive a liberação de cada cliente.
- Módulo com `dependencies` de outro módulo de negócio (ADR 0011): ligar o módulo liga também o de que ele depende — com as funcionalidades padrão se estava desligado, mantendo as dele se já estava ligado.
- Módulo com `groups` (OP11): a página do cliente mostra cada grupo com contador, "Marcar todos" e "Desmarcar"; a página do módulo mostra um grupo por vez (`?linha=`), e o que o cliente tem nos outros grupos vai junto, escondido, ao salvar.
- Funcionalidade nova com `inherits`: ao ser criada pelo `access:sync`, já nasce ligada em quem tinha a de origem.
- Funcionalidade com `needs` (ADR 0019): só vale com as funcionalidades do outro módulo ligadas. Ao salvar, a plataforma tira o que não tem o requisito, e a tela mostra "Requer <Módulo>: <funcionalidade>".
- Funcionalidade ou permissão que muda de nome ou de módulo: declare `'renamed' => ['antigo' => 'novo']` no manifesto do dono novo. O `access:sync` leva a liberação de cada cliente e os perfis (no mesmo escopo) antes de apagar o antigo.
- Testes de regras sem módulo real (funcionalidade "em breve" ou que depende de outra, módulo sem telas, liberação por funcionalidade) usam os módulos de teste em `tests/Fixtures/Modules` via `withFixtureModules()`.
