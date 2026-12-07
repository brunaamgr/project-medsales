# Acompanhamento da Dra. Mychelle: inventário do legado para a cópia no SaaS

> Levantamento **somente leitura**, feito em 03/12/2026. Nada foi alterado no GitHub, na Vercel nem no Supabase, e nenhum arquivo foi salvo em disco.
> Segredos, e-mails reais, nomes e dados de pacientes e uuids foram omitidos de propósito. A página de paciente do link enviado pela PO **não foi aberta**, porque mostraria dados reais; o mapeamento vem do código.
> Complementa `docs/plano/mapeamento-legado/mychelle.md` (seção `acompanhamento-mychelle`) e `docs/plano/ficha-paciente-legado.md` (a ficha, tela por tela).

## 1. Origem do código

| | GitHub `brunaamgr/dra-mychelle-amaral`, pasta `acompanhamento-mychelle/` (`master`) | Produção (Vercel `acompanhamento-mychelle`, `dpl_ZkHRGt74c6bVVj2My7ap4Tr2viQr`, READY) |
|---|---|---|
| Domínios | — | `acompanhamentos.mychelleamaral.com.br`, `acompanhamentosdramychelle.medsalesbr.com`, `acompanhamento-mychelle.vercel.app` |
| Deploy | — | pela CLI (`deploy.sh` local), sem git |
| Arquivos | 463 | 448 (o deploy não leva o SQL nem as funções do servidor de cada cliente) |

Conferência por SHA-1 (conteúdo do repositório × `uid` do deploy), 236 arquivos de código:

- **232 iguais.**
- **2 diferentes** (a produção é mais nova): `componentes/painel/FormConsulta.tsx`, `componentes/formularios/RespostasLeitura.tsx`.
- **2 só na produção:** `lib/consulta/pdf.ts` (PDF da consulta), `lib/formularios/leitura.ts`.
- Só no repositório: o SQL (`supabase/nutri/01…31`), as funções do servidor da cliente (`supabase/functions/nutri-*-mychelle`) e utilitários de teste.

**Conclusão:** ao contrário da Operação, o repositório está praticamente igual à produção. A cópia usa **a produção** para as telas e o código do navegador, e **o repositório** para o banco e as funções do servidor.

## 2. Tamanho

| Parte | Linhas | Observação |
|---|---|---|
| Telas e componentes (React 19 / Next 16) | ~25.000 | 132 arquivos `.tsx`; 96 são só do navegador (`"use client"`) |
| Regras puras do navegador (`lib/nutri`, `lib/formularios`, `lib/receita`, etc.) | ~3.200 | adesão, sequências, prazos, períodos, marcadores, posologia, validação de formulários |
| Camada de dados (`lib/dados/*`, 33 arquivos) | ~9.300 | **é a única parte que fala com o banco** |
| CSS (`globals.css` + `paciente.css`) | ~1.650 | Tailwind 4 + variáveis da marca |
| Banco (`supabase/nutri/*.sql`) | ~12.700 | 50 tabelas, 41 funções (travas, gatilhos e RPCs), 2 agendamentos |
| Funções do servidor (Deno) | ~4.200 | e-mail de código, usuários, lembretes, leitura de exame e prescrição por IA, resumo pré-retorno |
| Testes do legado | 130 arquivos | vitest + pglite + deno |

Dependências do navegador: `react`, `react-dom`, `lucide-react` (46 usos), `recharts` (gráficos), `pdf-lib` (PDF da consulta e da receita), `@supabase/*`. `framer-motion` está no `package.json` mas não é importado. O Next é pouco usado: `next/link` (18), `next/navigation` (19), `next/image` (1), `next/font` (1); só 4 arquivos rodam no servidor (layout e páginas da área da paciente).

## 3. Telas

Ver `docs/plano/mapeamento-legado/mychelle.md` (seções "Painel da equipe" e "App da paciente") e `docs/plano/ficha-paciente-legado.md` para cada tela em detalhe.

**Equipe (`/painel`):** Início (exames para analisar, sem check-in, agenda Dia/Semana com o molde, prazos e retornos) · Pacientes (lista e filtros) · Cadastrar paciente / Novo atendimento · Ficha (Resumo, Consultas, Acompanhamentos, Respostas, Evolução, Agenda; convite, ações) · Nova consulta (página inteira, receita, PDFs, anexos) · Exame (marcadores, corrigir, ler de novo, analisado) · Configurações (tipos de consulta/anamneses com versões, formulários da paciente, protocolos, tipos de atendimento, tipos de acompanhamento, molde da agenda, usuários, mensagens, receituário, queixas padrão).

**Paciente (`/paciente`, PWA):** Entrar (convite, código por e-mail ou senha) · Definir senha · Meu plano (rotinas, eventos, anexos, comemorações, lembretes) · Consulta (próximas, últimas 90 dias, prescrição, exames analisados) · Evolução (gráficos, medidas) · Exames (envio).

## 4. Como as telas falam com o banco

Todas as leituras e gravações passam por `lib/dados/*` (e mais 8 componentes com chamadas pontuais), com o cliente do Supabase:

- **38 tabelas** usadas pelo navegador (`nutri_*` + 3 da Operação, ver §5);
- **11 RPCs** (`nutri_meu_papel`, convites, primeiro acesso, agenda e exames da paciente, duplicar plano);
- **Storage** `nutri-arquivos` (exames, fotos, prescrições, papel timbrado), aberto por URL assinada;
- **4 funções do servidor** chamadas pelo navegador (usuários, ler exame, ler prescrição, resumo pré-retorno).

Por isso a cópia segue a mesma ideia do ADR 0012: **as telas ficam iguais e só a camada de dados é trocada** por chamadas a uma API do SaaS (`acao` + `dados`), com as regras que hoje estão no banco (travas e gatilhos) reescritas no servidor.

## 5. Ligação com a Operação (os "2 projetos" são um só)

| Direção | O quê | No legado | No SaaS |
|---|---|---|---|
| Acompanhamento → Operação | Agenda do Início e da ficha | lê `public.consultas` (data, horário, término, status, tipo, `paciente_codigo`) | lê `op_consultas` |
| Acompanhamento → Operação | Agendar próximo horário (na ficha) | **grava** em `consultas` com `CONS####`, status "Agendado", imitando o `novaConsulta` da Operação | mesma regra pela ação `novaConsulta` já copiada (MC02), mesmo contador |
| Acompanhamento → Operação | Código da paciente | procura o `P####` em `cadastro_pacientes` por nome/e-mail; sem cadastro na Operação, não agenda | `op_pacientes` |
| Acompanhamento → Operação | Tipos de consulta | `catalogos` (`tipo = tipos_consulta`) | `op_catalogos` |
| Acompanhamento ⇄ Operação | Agendar pelo Início | abre `operacao…/form-nova-consulta?embed=1` num iframe; a Operação avisa por `postMessage` (altura, salvo) e só fala com as origens do Acompanhamento | mesma tela copiada (`/operacao/form-nova-consulta?embed=1`), agora **na mesma origem**: a lista `PERMITIDOS` do MC02 passa a ser a do próprio SaaS |
| Os dois | Equipe | `public.perfis` (compartilhada) | Equipe e Perfis do SaaS (um login só para os dois) |

O cadastro da paciente do Acompanhamento (`nutri_pacientes`) é **separado** do cadastro da Operação e é ligado pelo nome/e-mail. A cópia mantém essa lógica (réplica 100%).

## 6. Banco (`supabase/nutri`, 31 migrações + agendador)

50 tabelas `nutri_*`, todas com `cliente_id` e RLS. Principais grupos:

- **Paciente e atendimento:** `nutri_pacientes`, `nutri_acompanhamentos` (modalidade consulta/acompanhamento, início, fim, status; não pode sobrepor outro da mesma paciente), `nutri_atendimento_tipos_acomp`, `nutri_convites`, `nutri_push`, `nutri_envios_codigo`, `nutri_usuarios_protegidos`.
- **Formulários com versões:** `nutri_anamneses` + `nutri_anamnese_versoes`, `nutri_formularios` + `nutri_formulario_versoes`, `nutri_atend_anamnese`, `nutri_atend_formularios`, `nutri_respostas_abas`, `nutri_consulta_respostas` (e as tabelas antigas `nutri_tipos`, `nutri_tipo_versoes`, `nutri_acomp_forms_*`, `nutri_respostas_*`).
- **Plano:** `nutri_planos`, `nutri_plano_itens`, `nutri_plano_registros` (e o antigo `nutri_protocolo_itens` + `nutri_registros`), `nutri_modelos_protocolo`.
- **Consulta:** `nutri_consultas`, `nutri_consultas_internas` (notas só da equipe), `nutri_proximos_passos`, `nutri_agendamentos`, `nutri_queixas`, `nutri_queixas_evolucao`, `nutri_anotacoes`, `nutri_resumos`.
- **Exames e evolução:** `nutri_exames` (lendo/lido/falha/analisado), `nutri_exames_internos`, `nutri_marcadores`, `nutri_medidas`, `nutri_fotos`, `nutri_semanal`.
- **Configuração:** `nutri_config`, `nutri_tipos_atendimento`, `nutri_tipos_acompanhamento`, `nutri_molde_tipos`, `nutri_molde_faixas`, `nutri_mensagens`, `nutri_receituario`, `nutri_avisos_enviados`.

41 funções no banco, entre elas: papel de quem está logado, convites e primeiro acesso, sessão da paciente de 15 dias, travas (versão publicada não muda, marcador de exame analisado não muda, último tipo ativo de cada duração não é arquivado, período sem sobrepor) e conferências de formulário. **Viram regras no servidor do SaaS**, cada uma com teste.

Agendador: lembretes a cada 15 minutos e resumos pré-retorno todo dia às 12h → agendador do Laravel (já roda no Docker desde o MC11).

## 7. Serviços externos

| Serviço | Uso | No SaaS |
|---|---|---|
| Anthropic (Claude) | ler exame (marcadores), ler prescrição (sugestão de itens), redigir o resumo pré-retorno | chamada HTTP do Laravel, chave da plataforma; **envia dado de saúde a terceiro: precisa de decisão da PO (LGPD, consentimento, contrato)** |
| Resend | e-mail com o código de acesso | e-mail do Laravel (driver Resend já previsto em `config/mail.php`) |
| Web Push (VAPID) | lembretes no celular da paciente | precisa de assinatura VAPID no servidor (pacote ou implementação própria; decidir no card) |
| WhatsApp | só links `wa.me` | igual |
| Anvisa CMED | `public/medicamentos.json` (lista estática do autocompletar da receita) | arquivo copiado |

## 8. Pontos de atenção

- **Dados de saúde sensíveis** (anamnese, exames, fotos íntimas, receitas): arquivos em disco privado do SaaS, servidos por rota com permissão; nada público.
- **Login da paciente** é outro público: entra no mesmo endereço do cliente, com papel de paciente, e só vê o que é dela.
- **Links e PWA instalados** apontam para `acompanhamentos.mychelleamaral.com.br`: a virada exige apontar o domínio para o SaaS (decisão de produção, fora da cópia).
- **Vocabulário "nutri"** (dieta, treino) vem do produto de origem; a cópia mantém como está.
- **Sem dados reais:** nada de importar pacientes nesta fase.
- O `painel-acompanhamento` (versão HTML antiga, Supabase `acomp_*`) **não entra**: foi substituído por este app.

## 9. Fila da cópia exata no SaaS (aceita pela PO em 03/12/2026)

| Card | Telas | O que entra |
|---|---|---|
| AC01 (aceito) | Base: Início da equipe (`/acompanhamento`), menu, marca, camada de dados → SaaS, agenda lendo a Operação e o agendar embutido | ADR 0013, build React no Vite, funcionalidade e permissões, tabelas do núcleo |
| AC02a (aceito) | Pacientes: lista com filtros e Cadastrar paciente | ações de cadastrar, arquivar e reativar; permissão `operacao.acompanhamento_pacientes.manage` |
| AC02b (aceito) | Novo atendimento (10 etapas que retomam de onde pararam) | atendimento sem sobrepor, anamnese e formulário da versão publicada, plano, tipos, próximas consultas, queixas, anotação, convite |
| AC03a (aceito) | Configurações: Tipos de atendimento, Tipos de acompanhamento, Protocolos, Molde da agenda | tabelas `ac_tipos_atendimento` e `ac_modelos_protocolo`; permissão `operacao.acompanhamento_config.manage` (Administração, Gestão, Médico(a)) |
| AC03b (aceito) | Configurações: Tipos de consulta (anamneses) e Formulários da paciente | editores com rascunho, publicar e versões; queixas padrão; prévia no celular; tabelas `ac_anamneses`, `ac_formularios` e versões; ações `modelos.*` |
| AC03c (aceito) | Configurações: Gerais | receituário (dados e arte em disco privado por cliente), mensagens às pacientes; Usuários vira link para a Equipe do SaaS |
| AC04a (aceito, feito) | Ficha da paciente: cabeçalho, Resumo, Agenda e menu Ações | encerrar, transformar, corrigir data, formulário, tipos, arquivar/reativar, acesso ao app, excluir; convite (só hash); tabela `ac_consultas` |
| AC04b | Ficha: Consultas, Acompanhamentos e Respostas | plano (`ac_planos`), consultas e respostas da ficha |
| AC05 | Nova consulta | queixas, condutas, próximos passos, receita (CMED), PDF da consulta e da receita, anexos |
| AC06 | Exames, fotos e evolução | envio, marcadores, gráficos, medidas; leitura por IA **só com aceite da PO (LGPD)** |
| AC07 | App da paciente | entrar (convite, código, senha), meu plano, rotinas, eventos, consulta, evolução, exames |
| AC08 | Lembretes e resumos | Web Push, agendador, resumo pré-retorno, e-mail do código |

Cada card é apresentado antes (objetivo, arquivos, tenant/RBAC, testes, aceite, riscos) e só começa com o aceite.
