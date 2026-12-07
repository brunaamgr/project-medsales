# Módulo Pacientes (arquivado)

> **Retirado no MC12 (03/12/2026).** O módulo saiu do código e a tabela `pacientes_patients` é apagada. Pacientes, ficha e agenda são os da cópia da Operação (ADR 0012, `docs/modulos/operacao.md`). Este texto fica só como histórico.

> **Card:** PA01 · 02/12/2026 · ADR 0011
>
> Especificação do legado: `docs/plano/ficha-paciente-legado.md` (seção 9 tem a ordem dos próximos cards).

## Funcionalidades (liberadas pela plataforma, por cliente)

| Funcionalidade | Slug | Padrão | O que libera |
|---|---|---|---|
| Cadastro de pacientes | `pacientes.cadastro` | ligada (essencial) | Lista com busca (nome sem acento, telefone, CPF), Nova paciente, editar cadastro, busca usada pela agenda |
| Ficha da paciente | `pacientes.ficha` | desligada | `/pacientes/{id}`: cabeçalho, menu de seções, Resumo. Sem ela, o nome na lista abre a edição |
| Ficha: seção Agenda | `pacientes.agenda` | desligada | Próximos e anteriores da paciente na agenda da Operação, "+ Agendar horário" (requer a ficha e a Agenda da Operação) |
| Arquivar e reativar | `pacientes.arquivar` | desligada | Menu ⋯ › Arquivar/Reativar, filtro "Arquivadas" |
| Excluir de vez | `pacientes.excluir` | desligada | Menu ⋯ › Excluir paciente (só Super Adm) |

A Operação depende deste módulo: liberar a Operação liga Pacientes com o cadastro.

## Ficha (`/pacientes/{id}`)

- **Cabeçalho**: nome; "Data da última consulta: dd/mm/aaaa" (não conta canceladas nem faltas) ou "Sem consulta registrada"; contato (e-mail · Telefone · Nascimento com idade · CPF mascarado).
- **Menu ⋯**: Editar cadastro; Arquivar/Reativar paciente; Excluir paciente. A ação abre a confirmação logo abaixo do cabeçalho (`?acao=`).
- **Seções** (`?aba=`): Resumo (dados cadastrais; os blocos de adesão, queixas, eventos e exames entram nos próximos cards) e Agenda. Seção inválida ou não liberada volta ao Resumo.
- **Agenda**: "seg, dd/mm/aaaa, HH:MM às HH:MM" (ou ", sem horário"), tipo e status; canceladas não aparecem. "+ Agendar horário" abre a Nova consulta com a paciente e, ao salvar, volta para a ficha.
- **Paciente arquivada**: faixa "Paciente arquivada. Ela não aparece nas listas nem na busca da agenda. O histórico continua aqui." com "Reativar paciente".
- **Excluir de vez**: digitar o nome libera "Excluir de vez" (sem diferença de maiúsculas e espaços). Apaga a paciente e as consultas dela; a auditoria guarda só o identificador e quantas consultas saíram.

## Permissões

`pacientes.paciente.view`, `.create`, `.update` (cadastro), `.archive` (arquivar), `.delete` (excluir, só Super Adm). Quem tinha `operacao.paciente.*` recebeu as novas no `access:sync` (manifesto `renamed`).
