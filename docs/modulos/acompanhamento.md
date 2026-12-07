# Módulo Acompanhamento

> **Card:** AC09 (ADR 0019) · módulo próprio desde 07/12/2026 · cópia da produção: ADR 0013

Módulo `acompanhamento` (`app/Modules/Acompanhamento`), em `/operacao/acompanhamento` (`url` do manifesto). Depende da Operação.

## Linha Mychelle

Cópia do app de acompanhamento da Dra. Mychelle. Cada tela é um submódulo liberado pela plataforma por cliente (`app/Modules/Acompanhamento/Telas.php`):

| Submódulo | Funcionalidade | Requer | Tela (`/painel/...`) |
|---|---|---|---|
| Início e agenda | `acompanhamento.painel` | Operação: Painel da Operação · Mychelle e Agendamentos · Mychelle (`needs`) | `/painel` |
| Pacientes | `acompanhamento.pacientes` | Início e agenda | `/painel/pacientes` |
| Novo atendimento | `acompanhamento.atendimento` | Pacientes | `/painel/pacientes/nova` |
| Ficha da paciente | `acompanhamento.ficha` | Pacientes | `/painel/pacientes/{id}` |
| Configurações | `acompanhamento.configuracoes` | Início e agenda | `/painel/configuracoes` |

- **Permissões:**
  - `acompanhamento.painel.view`: ver; vale com a base.
  - `acompanhamento.pacientes.manage`: cadastrar, arquivar, reativar, excluir e acesso ao app.
  - `acompanhamento.atendimento.manage`: Novo atendimento e mexer no atendimento pela ficha.
  - `acompanhamento.configuracoes.manage`: Configurações.

  Cada permissão só vale com o submódulo dela liberado.
- **Trava:**
  - Tela: o controller confere o submódulo pelo caminho (`Telas::funcionalidadeDoCaminho`) e devolve 404 se ele estiver desligado.
  - Ação da API: o `Despachante` confere o submódulo e a permissão de cada ação.
  - Barra: `window.AC_CONTEXTO.telas` diz o que está liberado, e a barra esconde Pacientes, a busca e a engrenagem.
- **Telas que ainda faltam** (AC04b a AC08): entram como submódulos novos desta linha.
- Detalhe de cada tela e ação: `docs/modulos/operacao.md`, seção "Acompanhamento copiado", com os nomes antigos das permissões.
