# ADR 0021: Sistemas externos da Pinhabel como módulos do SaaS

> **Data:** 15/12/2026 · Ordem aceita pela PO; construção autorizada em chat ("pode continuar com todas as telas se falta alguma"). Aguarda o aceite das telas. Segue os ADRs 0015 e 0019.

**Contexto.** A Operação da Pinhabel leva a outros sistemas da clínica, cada um com site, login e banco próprios. A PO decidiu que o SaaS fica idêntico à produção e que cada um desses links vira módulo. Os sistemas antigos usavam senha única na página, códigos no endereço ou acesso do navegador direto ao banco.

**Decisão.**

| Módulo | Origem | Permissões | Onde ficam os dados |
|---|---|---|---|
| `processos` | POPs e Rotinas | `processos.painel.view`, `.manage` | tabelas próprias |
| `scripts` | Scripts | `scripts.painel.view`, `.manage` | tabelas próprias |
| `bonificacoes` | Simulador de bonificação | `bonificacoes.painel.manage` | estado cifrado e cópias de segurança |
| `painelcontrole` | Painel Central | `painelcontrole.painel.view` | nenhuma tabela: lê a Operação (os leads do CRM entraram depois, ADR 0022) |
| `precificacao` | Precificação | `precificacao.painel.manage`, `precificacao.revisao.manage` | `precificacao_registros`, cifrada |

- **Tela igual, servidor novo.** A página de produção é copiada e adaptada. Saem login, chaves, endereços de API e nomes de pessoas; entram a marca e a cor do cliente. Quem serve é `App\Shared\Legado\PaginaCopiada`, com fontes locais e CSP por nonce.
- **Acesso.** Login e perfil são os do SaaS. Por padrão só a Administração (Super Adm e Adm) abre Bonificações, Painel de Controle e Precificação, que mostram dinheiro e salários.
- **Precificação: uma tabela só.** Em produção são 32 tabelas, e a tela fala direto com o banco. Aqui cada linha é um registro cifrado (`tabela`, `chave`, `dados`). `public/legado-precificacao/banco.js` recebe as mesmas chamadas da tela e as leva às rotas do módulo. O servidor só aceita as tabelas da lista em `Registro::TABELAS` e repete as regras do banco de origem (chave única, exclusão em cascata, item em uso). Alternativa descartada: 32 tabelas com colunas. Nada no SaaS consulta essas colunas, e salário e nome de paciente ficariam em texto aberto.
- **Gráficos sem pacote novo.** O Painel Central usava o Chart.js de um endereço externo, que a nossa CSP bloqueia. `public/legado-painel/graficos.js` desenha só os gráficos de barras que as telas usam.

**Diferenças em relação à produção.**
- Painel de Controle: sem Tráfego e Instagram, que dependem de integrações ainda não feitas. O CRM entrou pelo ADR 0022; sem conexão com o Kommo, aparece "CRM ainda não conectado". Atualiza a cada 15 minutos, e não a cada 45 segundos, para não pesar na hospedagem.
- Precificação: nada da clínica fica no navegador. Se a leitura falhar, a tela para e avisa, em vez de abrir vazia. A atualização em segundo plano não fecha mais o formulário aberto. Saíram as listas iniciais de outra clínica e o envio de protocolos e programas à Operação, que nenhuma tela lia (a tabela de programas nem existia em produção).
- O selo "revisado" da Precificação vem de uma permissão, e não de um e-mail fixo no código.

**Consequências.**
- Cada módulo é ligado por cliente na plataforma. Depois do deploy: `migrate` e `access:sync`.
- Os módulos nascem vazios. O que a clínica já cadastrou entra por `php artisan pinhabel:importar-sistemas {cliente} {arquivos...}`, com o CSV gerado por `docs/plano/pinhabel-sistemas-exportar.sql` (só leitura). Sem `--gravar` é simulação. É tudo ou nada. Se o módulo já tem dados, só roda com `--substituir`, que apaga e importa de novo só os sistemas escolhidos (`--so=processos`, por exemplo). Cada sistema precisa vir com todas as suas tabelas, para uma tabela esquecida não ser apagada. O erro na tela diz a tabela e o id, nunca os valores. O arquivo tem salários e pode ter nome de paciente: fica fora do repositório e é apagado depois.
- Listar uma tabela da Precificação decifra todas as linhas dela. Serve para os milhares de registros de uma clínica; um volume muito maior pediria colunas próprias.
- Faltam Gestão/Painel Comercial, Devolutivas e Termos, cujo código ainda não foi lido.
