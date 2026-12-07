# ADR 0014: Pré-anamnese copiada da Mychelle, com a primeira página pública de módulo

> **Card:** PN01 · 04/12/2026 · Aceito pela PO em chat ("Aceito PN01") · Alterado pelo ADR 0020 (PN02): a Pré-anamnese virou módulo próprio, `preanamnese`, com três submódulos e permissões renomeadas

**Contexto.** A Mychelle usa dois sistemas estáticos ligados ao Supabase (mapa em `docs/plano/mychelle-preanamnese-legado.md`):
- o **formulário público** (`preconsulta`), que a paciente preenche sem login;
- as **Respostas** (`respostaspreanamnese`), onde a equipe lê as fichas, abre os anexos e edita as perguntas.

O card "Respostas Pré-anamnese" do hub da Operação abria as Respostas por link externo. A PO pediu a cópia 100% no SaaS. Até aqui, toda rota de módulo exigia login. O formulário é a primeira página de módulo aberta ao público.

**Decisão.**
- **Mesmo módulo, nova funcionalidade.** A cópia entra na Operação como a funcionalidade `operacao.preanamnese` (requer `operacao.painel`), com duas permissões:
  - `operacao.preanamnese.view`: ver as respostas e abrir os anexos;
  - `operacao.preanamnese.manage`: editar as perguntas.
- **Rotas públicas de módulo.** O `ModuleServiceProvider` passa a carregar `Routes/public.php` de cada módulo.
  - Middleware: `web` e `module:<slug>`, sem `auth`. Cada rota do arquivo ainda declara o `feature:` dela.
  - O cliente vem do endereço (`ResolveTenant`), nunca de um campo do formulário.
  - Endereços: `GET /pre-anamnese` (página), `POST /pre-anamnese/arquivos` (anexo) e `POST /pre-anamnese/enviar` (resposta).
  - Todas têm limite de tentativas com limitador nomeado próprio por rota (`preanamnese-pagina` e `preanamnese-arquivo` 60/min, `preanamnese-envio` 10/min, por endereço e IP, no `AppServiceProvider`). O `throttle:n,1` sem nome soma todas as rotas no mesmo contador: a paciente com vários anexos não conseguiria enviar. Os POST levam o CSRF da sessão.
- **Envio assinado.** A página do formulário recebe um código de envio: um ULID mais um HMAC do cliente com a chave do app, válido por 24 h.
  - Cada anexo sobe com esse código e fica numa tabela própria, ainda sem resposta.
  - No envio, o servidor só liga à resposta os anexos daquele código, sem dono. Os dados de cada anexo (nome, tipo, tamanho) vêm do banco, não do navegador.
  - Anexo sem resposta há mais de 24 h é apagado por `operacao:preanamnese-limpar`, uma tarefa agendada que roda e termina (sem worker).
- **Conferência no servidor.** O que a página confere é conferido de novo no servidor, contra as perguntas atuais e com as mesmas mensagens: nome, CPF, campos obrigatórios, opções válidas, datas e anexos.
  - O servidor também exige a escolha obrigatória, que o legado deixava passar (decisão da PO).
  - Chave que não está nas perguntas não é gravada.
- **Perguntas versionadas.** A tela continua igual: salvar troca as perguntas na hora. Por baixo, cada "Salvar" grava uma versão nova, e cada resposta guarda o número da versão que a paciente viu.
- **Dados.** Três tabelas, todas com `tenant_id` e `BelongsToTenant`:
  - `op_preanamnese_versoes`;
  - `op_preanamnese_respostas` (CPF e respostas cifrados; índice cego do CPF por HMAC; nome em claro para a busca, como no cadastro de pacientes);
  - `op_preanamnese_arquivos`.
  - Os anexos ficam no disco privado (`tenants/{public_id}/preanamnese/{envio}/`). O tipo é conferido pelos bytes, com até 50 MB por arquivo.
- **Telas copiadas.** As duas páginas do legado entram como HTML, servidas com CSP por nonce, como na Operação copiada (ADR 0012). Só muda a camada de dados:
  - a equipe usa o login, a sessão e os perfis do SaaS, no lugar da senha única;
  - a busca e a paginação passam a ser feitas no servidor;
  - os anexos abrem por rota com permissão, no lugar do link assinado do Storage.
  - Abrir uma ficha e abrir um anexo ficam registrados na auditoria.
- **Textos que eram fixos.** O nome da médica, o CRM e o site estavam escritos no código do legado. Agora vêm do cliente:
  - a marca do cliente (Branding);
  - a parte `pagina` das perguntas (`{intro, rodape, site}`), editável no cartão novo "Cabeçalho e rodapé" do editor.
- **Hub da Operação.** Com a funcionalidade liberada, o card "Respostas Pré-anamnese" abre a tela do SaaS e só aparece para quem tem `operacao.preanamnese.view`. Sem ela, continua o link externo configurado (`link_preanamnese`).

**Pacote novo (npm, só arquivos de fonte).** `@fontsource/eb-garamond`. As páginas do legado usam EB Garamond (Poppins já está em `legado-operacao`), e a CSP só aceita `font-src 'self'`. Segue o mesmo caminho do ADR 0013: o Laravel não traz fontes, então não há alternativa first-party. Os `.woff2` usados são copiados para `public/legado-preanamnese/fonts/`.

**Alternativas.**
- Manter o link externo: os dados de saúde continuariam fora do SaaS, com senha única e sem auditoria.
- Formulário só com login da paciente: muda o fluxo da clínica e afasta quem ainda não tem conta.

**Consequências.**
- Existe superfície pública no SaaS. Cada rota pública nova precisa ter `feature:`, `throttle` com limitador nomeado e conferência no servidor, e vale um teste de isolamento por cliente.
- O PHP de produção precisa aceitar upload de 50 MB: `upload_max_filesize=52M` e `post_max_size=56M`. A imagem Docker local já usa esses valores.
- A tarefa `operacao:preanamnese-limpar` depende do agendador (`schedule:run` no cron).
