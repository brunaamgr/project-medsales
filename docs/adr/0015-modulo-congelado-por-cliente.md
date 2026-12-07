# ADR 0015: um módulo congelado por cliente para o que já existe na Vercel

> **Card:** PB01 · 04/12/2026 · Aceito pela PO em chat
>
> **Alterado pelo ADR 0018 (OP10):** as duas cópias agora são linhas do mesmo módulo `operacao`, e cada card é uma funcionalidade liberada por cliente. A cópia continua congelada e separada por linha.

**Contexto.** Mychelle e Pinhabel usam hoje, na Vercel, sistemas chamados "Operação". Apesar do nome, eles foram personalizados para cada clínica: telas, campos, fluxos e regras diferentes. A Pinhabel, por exemplo, tem cirurgias, injetáveis por lote e despesas fixas, e as regras dela ficam num servidor próprio. A cópia da Mychelle (ADR 0012) virou o módulo `operacao`. Ligá-lo para a Pinhabel mostrava as telas da Mychelle. A PO decidiu que cada cliente continua exatamente como está hoje, e que só o que for novo é feito como módulo compartilhado, liberado para os clientes.

**Decisão.**
- **Um módulo por cliente.** O sistema que um cliente já usa na Vercel entra como um módulo próprio dele, cópia da produção, e fica congelado. Não é generalizado nem compartilhado com outro cliente.
  - O módulo `operacao` é o da Mychelle. Mantém o nome para não mexer em tabelas, permissões e dados já criados.
  - O da Pinhabel é `operacao_pinhabel` (`app/Modules/OperacaoPinhabel`), com o mesmo método do ADR 0012:
    - páginas de produção quase iguais;
    - `Op.callApi` vira `POST /operacao/pinhabel/api`;
    - dados em tabelas `pin_*` com `tenant_id`;
    - login, Equipe e Perfis do SaaS;
    - CSP por página;
    - marca do cliente.
- **Quem liga.** Só a plataforma liga o módulo, e só para o cliente dele. Não existe `if (cliente === ...)` no código: quem decide é o cadastro de módulos do cliente. Um cliente não deve ter dois módulos de Operação ligados ao mesmo tempo.
- **Caminho próprio.** O manifesto aceita um `path` opcional para a URL do módulo; sem ele, continua sendo o `slug`. A Pinhabel usa `operacao/pinhabel`. As rotas da Mychelle em `/operacao/...` não conflitam, porque as páginas dela são `form-*`, `acompanhamento` e `pre-anamnese`.
- **Arquivos.** Os arquivos de cada cópia ficam em pasta própria (`public/legado-pinhabel/`), sem reaproveitar os da Mychelle. Mudar um não muda o outro.
- **Menu.** O painel do cliente monta o menu a partir das partes de cada módulo. Cada módulo de Operação mostra o seu "Gestão Operacional".
- **Ordem de cópia.** Primeiro mapa e estrutura (PB01). Depois um card por grupo de telas (PB02 a PB10), cada um lendo as regras do servidor da Pinhabel na Vercel (só leitura) antes de copiar. Dados reais só entram depois, por importação autorizada.

**Consequências.**
- Cada cliente fica com a mesma tela de hoje, e uma mudança num cliente não afeta outro.
- O custo é código repetido entre as cópias (por exemplo, o `PaginaLegado` de cada módulo). Ele é aceito porque essas cópias não evoluem: correções e novidades vão para módulos compartilhados.
- Um próximo cliente da Vercel segue o mesmo caminho: um módulo `<sistema>_<cliente>`.
