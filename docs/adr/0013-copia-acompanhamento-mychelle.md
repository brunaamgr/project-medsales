# ADR 0013: cópia exata do Acompanhamento do legado (Mychelle), ligado à Operação copiada

> **Card:** AC01 · 03/12/2026 · Aceito pela PO em chat ("ok, pode seguir")
>
> **Alterado pelo ADR 0019 (AC09):** o Acompanhamento saiu da Operação para o módulo próprio `acompanhamento`, com a linha Mychelle e um submódulo por tela. As permissões `operacao.acompanhamento*` viraram `acompanhamento.*`. A URL e as telas não mudaram.

**Contexto.** A PO pediu o app de Acompanhamento da Mychelle (`acompanhamentos.mychelleamaral.com.br`) dentro do SaaS, réplica 100%, atrelado ao mesmo cliente e sem criar módulo novo. No legado são "2 projetos", mas um só sistema: o Acompanhamento lê e grava a agenda da Operação, usa o cadastro e os tipos de consulta dela e abre o agendamento da Operação embutido. Diferente da Operação (HTML e JS puros), este app é Next.js 16 + React 19 (~25 mil linhas de telas), e todo acesso a dados passa por `lib/dados/*` com o Supabase. Inventário: `docs/plano/mychelle-acompanhamento-legado.md`.

**Decisão.**
- **Mesmo módulo, nova funcionalidade.** O Acompanhamento entra na Operação como a funcionalidade `operacao.acompanhamento` (requer `operacao.painel`), com permissões por área (`operacao.acompanhamento.view`, `…configuracoes`, `…usuarios`, etc., fechadas no AC01). Sem `if` por cliente: o que é só da Mychelle vira configuração.
- **Telas iguais, em React.** Os componentes de produção entram em `resources/acompanhamento/` praticamente iguais e são compilados pelo Vite do próprio SaaS, numa entrada separada (`@vitejs/plugin-react`). As partes do Next viram adaptadores pequenos (`next/link`, `next/navigation`, `next/image`, `next/font`), com os caminhos do legado sob `/operacao/acompanhamento` (`/painel/…` → `/operacao/acompanhamento/painel/…`, `/paciente/…` → `/operacao/acompanhamento/paciente/…`). Cada página é uma view Blade que só monta a tela, com a marca do cliente e CSP por nonce.
- **Só a camada de dados muda.** `lib/dados/*` mantém as mesmas funções e assinaturas, mas chama `POST /operacao/acompanhamento/api {acao, dados}`. Um despachante (como o da Operação) tem a lista de ações, a permissão de cada uma e roda tudo em transação. As travas, gatilhos e RPCs do banco do legado viram regras no servidor, cada uma com teste.
- **Tabelas `ac_*`** com os mesmos campos das `nutri_*`, `tenant_id` obrigatório com FK e `BelongsToTenant`; dados pessoais e clínicos cifrados quando o legado os trata como sensíveis. Arquivos (exames, fotos, prescrições, papel timbrado) em disco privado, servidos por rota com permissão.
- **Ligação com a Operação pelo próprio SaaS:** agenda lida de `op_consultas`, agendamento pela ação `novaConsulta` já copiada (mesmo contador `CONS`), código `P####` de `op_pacientes`, tipos de `op_catalogos`; o agendar embutido usa `/operacao/form-nova-consulta?embed=1` na mesma origem. O cadastro do Acompanhamento continua separado e ligado por nome/e-mail, como no legado.
- **Login:** a equipe usa o login do SaaS (Equipe e Perfis; acabou a escolha de operadora). A paciente entra no endereço do cliente com o papel `patient` (convite, código por e-mail ou senha; sessão de 15 dias), e só alcança o que é dela.
- **Serviços externos** só no servidor e cada um no seu card: e-mail do código (driver de e-mail do Laravel), Web Push (AC08) e leitura por IA (AC06, só com aceite da PO sobre LGPD).

**Pacotes novos (npm, só no build).** `react`, `react-dom`, `@vitejs/plugin-react`, `lucide-react`, `recharts`, `pdf-lib`. Justificativa: são o que as telas de produção usam; trocar por alternativa first-party (Blade + Alpine, já no projeto) seria reescrever ~25 mil linhas e mudar detalhes que a equipe da clínica conhece, o oposto do pedido. Nenhum pacote PHP novo no AC01. Não entram `next`, `@supabase/*` nem `framer-motion` (não usado).

**Detalhes fechados no AC01.**
- **Fonte da cópia:** o deploy de produção da Vercel. Ele foi comparado arquivo por arquivo com o GitHub: 232 arquivos iguais, 2 diferentes (`FormConsulta.tsx`, `RespostasLeitura.tsx`) e 2 que só existem na produção (`lib/consulta/pdf.ts`, `lib/formularios/leitura.ts`). Onde há diferença, vale a produção.
- **Chave das tabelas `ac_*`:** ULID em texto, no lugar do uuid do legado. As telas continuam recebendo `id` como texto, com o mesmo formato de link, e não há tradução de id entre o servidor e a tela. `tenant_id` entra nas FKs compostas, no lugar do `cliente_id`.
- **Supabase na tela:** `@supabase/supabase-js` aponta para um tipo local (`Cliente`) que só sabe chamar a API. Os `import type { SupabaseClient }` dos arquivos copiados ficam como estão. Só o corpo das funções que iam ao banco muda; as funções puras (`montarInicio`, `montarAgenda` etc.) são as de produção.
- **Marca:** o nome e o logo da barra vêm da identidade do cliente (Branding), e não de texto fixo. As cores e o CSS são os de produção.
- **Pacotes de build a mais:** `typescript` (checa os tipos no `npm run build`), `@fontsource-variable/geist` e `@fontsource-variable/cormorant-garamond`. São as mesmas fontes que o `next/font` baixava, servidas pelo próprio SaaS, porque a CSP só aceita `font-src 'self'`. Não há alternativa first-party: o Laravel não traz fontes.

**Alternativas.** Rodar o Next.js como serviço à parte: fere a regra de stack única (sem Node em produção, sem Vercel/Supabase). Reescrever em Blade: meses e diferente do legado. Usar um "Supabase falso" que traduz consultas genéricas: abriria consulta arbitrária ao banco pelo navegador.

**Consequências.**
- Duas pilhas de front no SaaS (Blade/Alpine e React só nesta cópia); o build fica maior.
- Correções no legado não chegam sozinhas: a cópia é congelada na produção de 03/12/2026.
- Coisas novas continuam sendo feitas por módulos; isto é só a cópia do que existe.
