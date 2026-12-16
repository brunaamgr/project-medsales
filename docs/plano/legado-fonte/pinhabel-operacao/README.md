# Código de produção do Painel de Operação (Clínica Pinhabel): referência da cópia

Copiado em 04/12/2026 de `operacaopinhabel.medsalesbr.com` (deploy de produção `dpl_G1Y34JjDJPjvPGRez63P7E4H2Eae`, de 02/12/2026): as 22 páginas, `shared/` e o `manifest.webmanifest`. Só GET em arquivos estáticos públicos, sem login e sem dados.
Atualizado em 15/12/2026 para o deploy `dpl_8ku8GGUC4nh6ppsLZEGcTajFiqZ2`, de 14/12/2026: só o `index.html` mudou (saíram os cards POPs e Rotinas e Scripts, entrou Solicitação Cirúrgica), conferido trecho a trecho por hash.
Fica aqui sem alteração de comportamento, para comparar com a cópia servida pelo SaaS (ADR 0015).

Removidos de propósito (`<removido>`):
- URL e token da API ponte (`SCRIPT_URL`, `SCRIPT_KEY`) e a URL do Apps Script antigo (`shared/operacao.js`);
- senha da gestora escrita em comentário e o hash dela (`index.html`);
- código do quiosque da Agenda Cirúrgica (`KIOSK_HASH`) e o código de acesso do calendário dos médicos (`agenda-cirurgias`, `form-agendar-cirurgia`, `painel-consultora`, `solicitar-cirurgia`);
- chave de acesso do sistema de contratos (`form-fechar-cirurgia`, link do cabeçalho e botão Emitir Contrato);
- um nome de exemplo que podia ser de paciente real, trocado por "Paciente Exemplo" (`form-controle-pagamentos`).

Não copiados: `data/catalogo.js` (centenas de nomes completos de pacientes, público em produção), `GUIA_PERMISSOES_OPERADORAS.md` (hashes de senha das operadoras), `_atualizar-gs.txt`, `vercel.json`, ícones e imagens do guia (ficam em `public/legado-pinhabel/`).
O servidor (`painel-operacao-deploy`: `api/*.js`, `lib/*.mjs`, `sql/`, `supabase/`) não fica aqui: as regras são lidas no painel da Vercel, só leitura, e descritas no mapa (`docs/plano/pinhabel-operacao-legado.md`) a cada card.
