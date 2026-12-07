# Mychelle: Pré-anamnese (formulário público + Respostas) — mapa do legado

Fonte: leitura dos deploys de produção na Vercel (`pre-consulta` e `respostas-preanamnese`, 12/10/2026), só leitura, sem nada gravado. Placeholders no lugar de chaves, e-mails, ids e dados reais. Base para o card PN01 (cópia para o SaaS). **Situação: PN01 feito (ADR 0014); detalhes em `docs/modulos/operacao.md`.**

São dois sistemas que andam juntos:
- **Formulário público** (`preconsulta.mychelleamaral.com.br`): a paciente preenche sem login.
- **Respostas** (`respostaspreanamnese.mychelleamaral.com.br`): a equipe lê as respostas e edita as perguntas. É aberto pelo card "Respostas Pré-anamnese" do hub da Operação.

## A. Dados

### `preconsulta_respostas` (v2)

| coluna | tipo e regra |
|---|---|
| `id` | uuid |
| `cliente_id` | FK |
| `nome` | text, obrigatório |
| `cpf` | text, com máscara `000.000.000-00` |
| `respostas` | jsonb |
| `criado_em` | timestamptz |

- Índices em `nome` e em `criado_em desc`.
- O público só faz INSERT. A equipe lê, altera e apaga, filtrada pelo cliente.
- A v1 tinha colunas fixas. A v2 apagou essa tabela, mas os ids antigos continuam como chaves de `respostas`.

### `preconsulta_config`

- Uma linha por cliente, com `dados` (jsonb) e `atualizado_em` (enviado pelo navegador).
- Sem versão nem histórico: salvar sobrescreve tudo.
- O público só lê.

### Formato de `dados`

```
{ versao: 1, titulo_form (não usado), sucesso: {titulo, texto ("\n" vira <br>), assinatura}, etapas: [Etapa] }
```

**Etapa.** Todas têm `id`, `tipo` e `acao` (texto do botão).
- `dados_pessoais`: `titulo` e `campos[]`. Nome e CPF são obrigatórios por código.
- `pergunta`: `num`, `label`, `help`, `diagrama:"vulva"` (opcional; SVG que amplia ao clicar), `campos[]` e `condicionais{}`.
- `revisao`: `titulo`, `subtitulo`, `sigilo` e `acao`. É sempre a última.

**Campo:** `{id, tipo, label?, placeholder?, autocomplete?, required?, erro_faltando?, n?, colunas?: 2, opcoes?, categorias?}`.
- Tipos: `text`, `cpf`, `textarea`, `tel`, `data`, `select`, `radio`, `checkbox`, `text_numerado` (com `n`) e `arquivos`.
- Um tipo desconhecido não desenha nada.

**Opcao:** `{valor, exclusivo?, condicional?: chave}`. O `valor` é o texto mostrado e também o valor gravado.

**Condicional:** `condicionais[chave] = {id, tipo: text|checkbox, label, placeholder?, opcoes?}`.
- O editor cria com `id = chave = "extra_<base36><rand>"` e o label "Conte um pouco mais".

**Categoria de arquivo:** `{id, label, aceita}`. O `aceita` é um de três valores: `image/*,application/pdf`, `image/*` ou `image/*,video/*,application/pdf`.

**Resposta gravada:**
- `{nome, cpf, respostas}`.
- Em `respostas`: string para texto, select, radio e data (`AAAA-MM-DD`); array para checkbox, só se houver algo marcado; condicionais text e checkbox; `arquivos: [{categoria, nome, path, tamanho, tipo}]`.
- Valores vazios não entram.

### Arquivos

- Bucket privado, 50 MB por arquivo.
- MIME aceitos: imagem, vídeo, PDF, doc e docx. A tela nunca oferece doc nem docx.
- Caminho: `{cliente}/{ENVIO_ID}/{categoria_id}/{Date.now base36}-{nomeSeguro}`.
- `nomeSeguro`:
  - extensão em minúsculas, só `[a-z0-9]`;
  - base sem acentos, e o que não for `[A-Za-z0-9_-]` vira "-";
  - hífens repetidos viram um só, e hífens nas pontas saem;
  - 60 caracteres no máximo; vazio vira "arquivo".

## B. Formulário público

**Início**
- Logo, H1 "Pré anamnese" e o texto "Preencha com o máximo de detalhes possível.<br>Somente a Dra. Mychelle terá acesso às respostas."
- Rodapé com CRM/RQE e o site da médica. A página é `noindex`.
- A configuração é carregada na abertura. Se falhar: "Não conseguimos carregar o formulário agora." / "Tente atualizar a página em alguns instantes."
- O progresso é um fio de 2 px no topo, sem "etapa X de Y".

**Rascunho**
- Chave `preconsulta_rascunho_v4` no localStorage, válida por 7 dias.
- Conteúdo: `{campos, listas, radios, etapa, ts}`.
- Salva 700 ms depois de: `input` (textarea fica de fora; é bug), `change` em checkbox, radio e select, e arquivo enviado ou removido.
- Só salva se houver algo preenchido. Depois mostra "Rascunho guardado" por 1,8 s.
- Arquivos e o ENVIO_ID não entram no rascunho.
- Ao abrir com rascunho: "Você já tinha começado" / "Guardamos suas respostas neste aparelho. Quer continuar de onde parou?", com os botões "Continuar preenchendo" e "Começar do zero".
- **Continuar preenchendo:** restaura os campos, os condicionais e os contadores, e vai para a etapa salva.
- **Começar do zero:** apaga o rascunho.
- O rascunho também é apagado depois do envio e quando está inválido ou vencido.

**Navegação**
- "← Voltar" fica escondido na 1ª etapa.
- O botão principal usa `acao`. Sem ela: "Enviar formulário" na última etapa e "Continuar" nas outras.
- Avançar valida a etapa. Ao chegar na última, monta a revisão. Voltar não valida.
- Contador do checkbox: "N item marcado" / "N itens marcados".
- **Opção exclusiva:** marcar a exclusiva desmarca as outras, e marcar outra desmarca a exclusiva.
- **Condicionais:**
  - checkbox: o detalhe abre e fecha;
  - radio e select: abre o detalhe da opção escolhida;
  - ao fechar, desmarca os checkboxes de dentro, mas o texto fica e continua sendo enviado (bug).
- **Máscaras:**
  - CPF: `000.000.000-00`, `inputmode numeric`;
  - telefone: `(00) 00000-0000`;
  - data: `max` = hoje.

**Validação (mensagens literais)**
- Nome com pelo menos 2 palavras de 2 ou mais letras: "Digite seu nome completo, nome e sobrenome."
- CPF com menos de 11 dígitos: "CPF incompleto, faltam números."
- CPF com dígito verificador inválido ou dígitos repetidos: "Confira o CPF: parece ter algum número trocado."
- Arquivo ainda subindo: `alert("Espere os arquivos terminarem de enviar.")`.
- Obrigatório vazio: o `erro_faltando` do campo (no bootstrap: "Conte pelo menos um motivo da sua consulta."). Sem ele: "Preenche esse campo, por favor."
- **Bugs:**
  - radio e checkbox obrigatórios não são exigidos;
  - campos extras da tela de dados não são validados;
  - textarea não limpa o erro.

**Revisão**
- Um bloco por tela: "Seus dados" (título da tela) e "num · label" nas perguntas. Cada bloco tem o botão "Editar".
- Formato das linhas:
  - checkbox: valores unidos por " · ";
  - arquivos: agrupados pela categoria;
  - data: dd/mm/aaaa;
  - rótulos: `label`, depois `placeholder`, depois "Resposta" (no checkbox, "Marcados").
- Blocos vazios não aparecem.
- Por último, o quadro de sigilo.

**Arquivos**
- Cada arquivo sobe na hora em que é escolhido, com barra de progresso (fica em 99% até concluir).
- O "×" aborta o envio, mas não apaga o arquivo já salvo.
- 50 MB por arquivo, sem limite de quantidade.
- Dica fixa: "Fotos, PDF ou vídeo, até 50 MB cada. Se um arquivo for maior, pode enviar pelo WhatsApp da clínica."
- **Erros:**
  - "Maior que 50 MB. Envie pelo WhatsApp."
  - "Arquivo grande demais. Envie pelo WhatsApp." (413)
  - "Tipo de arquivo não aceito." (415)
  - "Não foi possível enviar. Tente de novo."
  - "Sem conexão. Tente de novo."
- **ENVIO_ID:** `crypto.randomUUID()` no primeiro arquivo. Recarregar a página deixa arquivos órfãos.

**Envio**
- Botão "Enviando..." com o ícone girando.
- Falta nome ou CPF: `alert("Falta preencher nome ou CPF. Volte à primeira etapa.")`.
- Falha: `alert("Não conseguimos enviar agora. Confira sua conexão e tente novamente em instantes. Suas respostas continuam guardadas aqui.")`.
- Sucesso: apaga o rascunho e mostra a tela final (`sucesso`, com selo animado).
- Textos de fallback da tela final: "Recebemos as suas respostas" / "Obrigada pelo preenchimento. Será um prazer te receber!…" / "Até breve."

**Perguntas do bootstrap (9 telas)**
1. dados: nome e CPF.
2. p01: 3 `text_numerado` (`motivo1` obrigatório).
3. p02: `tratamento_anterior`, checkbox com 6 opções (a última exclusiva, "Nunca realizei"), mais `tratamento_outros`.
4. p03: `incomodo`, checkbox com 12 opções, em 2 colunas.
5. p04: `terapia_hormonal`, Não/Sim. "Sim" abre `hormonal_tipo`, checkbox com 5 opções.
6. p05: `doenca`, checkbox com 15 opções, em 2 colunas. 4 opções abrem condicionais text: autoimune, alergias, colágeno e prótese metálica.
7. p06: diagrama + `area_interesse`, checkbox com 6 opções.
8. p07: diagrama + `incomodo_detalhado`, checkbox com 10 opções, em 2 colunas. Botão "Revisar respostas".
9. revisão: "Confira suas respostas".

## C. Respostas (painel da equipe)

**Login**
- Só senha. O e-mail fixo está no código, numa conta única para a equipe toda.
- Erro: "Senha incorreta."
- A sessão expira em 30 dias.
- No SaaS, vira o login e as permissões da equipe.

**Lista**
- Título "Respostas da Pré-anamnese". No topo, a engrenagem ("Editar perguntas do formulário"), "Sair" e "Atualizar".
- Todas as respostas, da mais recente para a mais antiga. Sem paginação; o legado corta em 1000 sem avisar.
- Busca "Buscar por nome ou CPF...": procura o texto em nome + CPF, sem tirar acentos. Buscar o CPF só com números não acha.
- Contagem: "1 resposta" / "N respostas".
- **Vazio:**
  - "Nada encontrado" / `Nenhuma resposta bate com "<termo>".`
  - "Ainda sem respostas" / "Assim que uma paciente preencher a pré-anamnese, ela aparece aqui."
- **Cartão de cada resposta:**
  - nome (ou "(sem nome)"), data "dd/mm/aaaa às hh:mm" e "CPF …";
  - etiquetas de contagem com ids fixos no código: `incomodo`, `doenca`, `area_interesse`, `tratamento_anterior`, mais "terapia hormonal" quando a resposta é "Sim".
- Carregando: "Carregando..." / "Buscando as respostas." Erro: "Não consegui carregar".

**Ficha**
- "← Todas as respostas"; H2 com o nome, CPF e "Respondido em"; link "Baixar PDF".
- Desenhada a partir da configuração **atual**, só com as etapas do tipo pergunta.
- Formato de cada tipo:
  - textos: bloco extra com rótulo em caixa alta;
  - checkbox: chips;
  - radio e select: texto;
  - data: dd/mm/aaaa;
  - condicionais: extra com o label.
- **Arquivos:** "ver" e "baixar", com link assinado de 1 h. O botão mostra "abrindo...". Erro: "Não consegui abrir este arquivo agora. Tente de novo em instantes."
- Pergunta sem resposta: "Não respondeu."
- Sem configuração: "Editor de perguntas ainda não configurado. Abra ⚙️ pra criar/importar as perguntas."
- **"Arquivadas":** "Respostas de perguntas que já não estão no formulário". Mostra as chaves que não estão na configuração atual.
- Aviso no rodapé: "Documento sob sigilo médico. Ao baixar o PDF, escolha **Salvar como PDF** no destino da impressão. O arquivo sai com texto selecionável, pronto para anexar ao prontuário."
- **PDF:** usa `window.print()`, com o título `Pre-anamnese-<nome>`, A4 com margem de 14 mm e o rodapé "Pré-anamnese respondida pela paciente em <data>. / Dra. Mychelle Amaral · <CRM/RQE> · Documento sob sigilo médico."
- Não existe: excluir, exportar, marcar como lida, vínculo com o cadastro.

**Editor de perguntas** (modal da engrenagem)
- Cabeçalho "Editar perguntas" / "Cada cartão abaixo é uma tela do formulário, na ordem em que a paciente vê.", com o link "Ver formulário ↗".
- Três dicas: "Abra uma tela", "Ajuste o que quiser" e "Salve".
- **Sanfona:** um cartão aberto por vez.
  - Número: ✎ dados, 1..n perguntas, ✓ revisão, ♡ sucesso.
  - Título: o `label`, ou "Pergunta sem texto".
  - Resumo, por exemplo "Pergunta 03 · Marca várias · 12 opções · +1 campo · com diagrama".
- **Nomes de tipo no resumo:** "Marca só uma", "Menu, marca só uma", "Marca várias", "Resposta curta", "Resposta longa", "Respostas numeradas", "Data", "Telefone", "Envio de arquivos", "CPF".
- **Perguntas:**
  - "+ Adicionar pergunta" cria um checkbox com "Opção 1" e "Opção 2", logo antes da revisão.
  - "Subir/Descer esta pergunta" só troca de lugar com outra pergunta.
- **Campos de cada pergunta:**
  - "Pergunta", "Explicação (opcional)", "Numeração (opcional)";
  - "Mostrar o diagrama anatômico nesta pergunta";
  - "+ Adicionar outro campo nesta tela";
  - "Texto do botão".
- **Remover pergunta:** `confirm('Remover a pergunta "<label|sem texto>"?\n\nAs respostas que já chegaram continuam guardadas na ficha de cada paciente.')`.
- **Outras telas:**
  - dados: título, campos, "+ Adicionar campo";
  - revisão: "Título da tela", "Texto abaixo do título", "Aviso de sigilo" e o botão;
  - sucesso: "Título", "Mensagem" e "Despedida".
- **Campo de resposta:**
  - **"Tipo de resposta":** "Escolher entre opções", "Resposta curta (uma linha)", "Resposta longa (parágrafo)", "Resposta curta numerada (1, 2, 3...)", "Data", "Telefone", "Envio de arquivos".
  - **Campos essenciais (nome e CPF):** "Campo essencial: <motivo>. Dá para mudar o nome, não para remover."
  - **Escolha:**
    - "Quantas opções a paciente pode marcar?": "Só uma" (radio; remove as exclusivas) ou "Várias" (checkbox);
    - "Aparência: botões lado a lado | menu suspenso";
    - cada opção tem texto, subir, descer e remover; a última não sai: "A pergunta precisa de pelo menos uma opção.";
    - chips "Ao escolher, pede um detalhe" e "Desmarca as outras";
    - "+ Adicionar opção" e "Mostrar as opções em duas colunas".
  - **Arquivos:**
    - cada tipo tem rótulo e os chips "Fotos e PDF", "Só fotos" e "Fotos, vídeo e PDF";
    - o último tipo não sai: "Precisa de pelo menos um tipo de arquivo.";
    - nota: "Cada arquivo pode ter até 50 MB…".
  - **Outros:**
    - "Resposta obrigatória (não deixa avançar sem responder)";
    - "Remover este campo", com `confirm('Remover este campo da tela?')`.
- **Rodapé, status:** "Nenhuma alteração", "Você tem alterações não salvas", "Salvando...", "Erro: <msg>", "✓ Salvo. A paciente já vê as alterações.", "Descartado. Editor recarregado."
- **Desfazer tudo:** `confirm('Descartar todas as alterações locais e voltar ao último salvo?')`.
- **Fechar com alteração pendente:** `confirm('Você tem alterações que ainda não foram salvas. Sair mesmo assim?\n\n(As alterações serão perdidas.)')`.
- **Salvar:** sobrescreve tudo, sem validar nada. Se não há configuração, o editor abre um modelo mínimo (dados, revisão e sucesso).
- **Ids novos:** `<p|c|a|extra>_<base36><n>`.

## D. Visual

**Fontes:** EB Garamond (títulos) e Poppins (texto).

**Formulário:**
- terracota `#9b514c`, claro `#b87168`, escuro `#7a3e3a`;
- tons `rgba(155,81,76,.04/.06/.10/.14/.22)`;
- fundo `#fafafa`; texto `#2f2b28` e `#5f5852`; suave `#a0968d`; alerta `#8c2f2f`;
- coluna de 720 px;
- botão com gradiente e texto em caixa alta;
- etapas entram com fade e 10 px;
- abaixo de 640 px, os inputs vão a 16 px.

**Painel:**
- `--gold #9b514c`; borda `#e6e6e6`;
- texto `#2c2c2c` e `#5a5a5a`;
- cartões com raio 14 e nome em serifa 24 px;
- editor em modal de 900 px.

## E. Riscos do legado

1. Os SQL, o bootstrap e o JSON das perguntas estão publicados no site do formulário. Expõem o id do projeto, o id do cliente e as policies.
2. Cliente fixo no código e conta única com senha. Não há registro de quem viu cada ficha.
3. Sessão de 30 dias no navegador e supabase-js de CDN sem versão fixa.
4. INSERT e upload anônimos sem limite de taxa nem de quantidade. Arquivos órfãos ficam no bucket.
5. `respostas` não é validado no servidor. Dá para forjar o `path` de um arquivo.
6. O rascunho guarda dado de saúde e CPF em texto puro no aparelho por 7 dias.
7. Não há aceite LGPD nem exclusão a pedido. A lista corta em 1000 respostas sem avisar.
