# Sistemas externos da Pinhabel: de onde veio cada cópia

Lidos em 15/12/2026, só arquivos públicos, sem login e sem dados de pacientes. O código copiado já está adaptado nos módulos; aqui fica só a origem, para comparar quando a produção mudar.

| Módulo | Endereço de origem | Páginas no SaaS |
|---|---|---|
| Processos e Rotinas | `poperotinas.clinicapinhabel.com.br` | `app/Modules/Processos/Paginas` |
| Scripts do Comercial | `scripts.clinicapinhabel.com.br` | `app/Modules/Scripts/Paginas` |
| Bonificações | `calculodebonificacoes.clinicapinhabel.com.br` | `app/Modules/Bonificacoes/Paginas` |
| Painel de Controle | `painelcentral.clinicapinhabel.com.br` | `app/Modules/PainelControle/Paginas`, `public/legado-painel` |
| Precificação | `precificacao.clinicapinhabel.com.br` | `app/Modules/Precificacao/Paginas`, `public/legado-precificacao` |

Não copiados: senhas das páginas, endereços e chaves de API, nomes de pessoas, listas iniciais de outra clínica e os arquivos de dados do Painel Central.

Não confirmado na fonte: a regra exata com que o servidor do Painel Central separa as saídas pendentes. Aqui contam todas as saídas não canceladas.

Comportamento mantido da produção: em Financeiro, "Receita por fonte", a barra "Cirurgias" soma todas as entradas, inclusive as de consultas.
