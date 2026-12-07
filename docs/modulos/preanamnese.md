# Módulo Pré-anamnese

> **Card:** PN02 (ADR 0020) · módulo próprio desde 07/12/2026 · cópia da produção: PN01 (ADR 0014)

Módulo `preanamnese` (`app/Modules/PreAnamnese`). Depende só do núcleo; não precisa da Operação. Detalhes da cópia (formulário, anexos, perguntas versionadas, tabelas, importação) em `docs/modulos/operacao.md`, seção "Pré-anamnese copiada".

## Submódulos

| Submódulo | Funcionalidade | Requer | O que libera |
|---|---|---|---|
| Formulário da paciente | `preanamnese.formulario` | (base) | `/pre-anamnese`, sem login: página, anexos e envio |
| Respostas | `preanamnese.respostas` | Formulário | `/operacao/pre-anamnese`: lista, ficha e anexos (`preanamnese.respostas.view`) |
| Editor de perguntas | `preanamnese.editor` | Respostas | engrenagem e `config.salvar` (`preanamnese.editor.manage`) |

## Permissões

- `preanamnese.respostas.view` (antes `operacao.preanamnese.view`): Administração, Gestão, Médico(a), Enfermagem.
- `preanamnese.editor.manage` (antes `operacao.preanamnese.manage`): Administração e Médico(a).
- Recepção não vê. Super Adm tem tudo.

## Onde aparece

- **Menu:** "Pré-anamnese" (`Views/menu.blade.php`), com Respostas e a permissão.
- **Início:** card em "Áreas do sistema" (`Views/dashboard/cards.blade.php`) e atalho no Acesso rápido (`Views/dashboard/atalhos.blade.php`, com `core.inicio_atalhos`).
- **Hub da Operação:** o card "Respostas Pré-anamnese" abre as Respostas quando o submódulo está ligado.
- **Voltar das Respostas:** hub da Operação se o cliente tem a Operação; senão, o Início.

## Comandos

- `operacao:preanamnese-limpar`: apaga anexos que não entraram em resposta depois de 24 h (agendado às 03:30).
- `operacao:preanamnese-importar {slug} {arquivo.json}`: importa as perguntas de um cliente.
