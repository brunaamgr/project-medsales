# ADR 0009: identidade visual por cliente e agenda da semana

> **Card:** OP03 · 01/12/2026 · Aceito pela PO em chat

> **Substituído pelo ADR 0012 (MC12, 03/12/2026).** Só a parte da agenda da semana e do resumo no Início: saiu do código. A identidade visual por cliente continua valendo (a cópia usa nome, nome curto e cor).

**Contexto.** No legado cada cliente tinha app próprio, com cores, logo e telas diferentes (a Mychelle tinha um calendário semanal com cards). No SaaS o código é um só: a diferença precisa vir de configuração, nunca de `if` por cliente.

**Decisão.**
- **Marca** fica em `tenants.settings['branding']` (cor, nome curto, caminho do logo, versão). Sem tabela nova. Editam só a plataforma e o Super Adm (`core.branding.manage`, `super_only`).
- **Cor**: guardada como escolhida; na tela usa-se uma versão escurecida até contraste 4,5:1 com texto branco (WCAG AA). A paleta `brand-50…900` é gerada por mistura.
- **Tema** servido por rota (`/marca/tema.css`, e na plataforma `/clientes/{id}/identidade/tema.css`) com variáveis CSS. A CSP continua sem `unsafe-inline` em estilos: nenhuma view usa atributo `style` (teste garante); posições e cores dinâmicas da agenda vão por CSSOM no JS.
- **Logo**: PNG, JPG ou WebP até 1 MB; SVG recusado. É sempre regravado pelo GD como PNG de até 512 px (descarta metadados e conteúdo embutido) e fica em disco privado, servido por rota do próprio host. A imagem Docker passa a ter GD com JPEG e WebP.
- **Início** do cliente: módulos contribuem com `dashboard.summary` e `dashboard.cards` (views opcionais), sempre no escopo de acesso da pessoa.
- **Agenda da semana**: horários por cliente em `operacao_settings` (tabela nova, com `tenant_id`; padrão seg–sáb, 7h–20h, 30 min). Cor por tipo de consulta em `operacao_catalog_items.color`. A grade usa `AccessResolver::restrict()`, como a lista.

**Consequências.** Tema e logo são cacheados por versão; trocar a marca muda a URL. Fonte própria por cliente não foi feita (exigiria arquivo externo ou upload de fonte). A visão mensal e arrastar consultas na grade ficam para depois.
