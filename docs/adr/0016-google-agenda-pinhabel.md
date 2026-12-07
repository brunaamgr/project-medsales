# ADR 0016: Google Agenda da Operação da Pinhabel

> **Card:** PB11 · 07/12/2026 · Aceito pela PO em chat

**Contexto.** Em produção, a Operação da Pinhabel (Vercel) põe as cirurgias na agenda do Google da clínica. O servidor dela (`api/_calendar.mjs`) não chama a API do Google: ele chama um mini script do Google (Apps Script) publicado na conta Gmail da clínica, com endereço e chave em variáveis da Vercel. O script faz três coisas:
- **criar:** paciente, procedimento, hospital, endereço do hospital, data, horário, descrição, observações e e-mails, devolvendo `eventId`;
- **mover:** `eventId`, data, horário, título, local e descrição;
- **excluir:** `eventId`.

Falha do Google nunca impede a cirurgia: a resposta traz `calendar: {ok: false, motivo}` e a tela avisa. A cópia da Mychelle já fez o mesmo com o script dela (MC11, ADR 0012). Pelo ADR 0015, a Pinhabel tem módulo próprio e não reaproveita o código da Mychelle.

**Decisão.**
- **Mesmo script, mesmo formato.** O SaaS chama o script da clínica como a ponte da Vercel chamava: `POST` com JSON em `text/plain` e a chave junto. Nada muda do lado do Google.
- **Quando.**
  - Agendar cirurgia com e-mails marcados: cria o evento e grava o `eventId` no agendamento.
  - Editar a cirurgia (Painel Central ou agenda da consultora com fechamento): move o evento. Sem evento, cria com os e-mails ativos da agenda.
  - Cancelar (Painel Central ou agenda da consultora): exclui o evento.
  - Editar pela agenda da consultora sem fechamento não mexe no evento, como em produção.
- **Configuração.** Endereço e chave ficam no cadastro do cliente (`settings.operacao_pinhabel_google`), a chave criptografada. Só a plataforma edita, em *Clientes › Operação · Pinhabel › Configurar*. Só domínios de `services.operacao_pinhabel_google.hosts` (padrão `script.google.com`, ajustável em `OPERACAO_PINHABEL_GOOGLE_HOSTS`). A chave nunca volta para a tela nem para a auditoria. O endereço e a chave de produção não são copiados da Vercel: a plataforma digita na virada.
- **Envio e fila.** A ação deixa o envio em `pin_google_fila`, dentro da mesma transação. O Despachante envia logo depois de gravar (até 5 s) e põe o resultado na resposta, como o legado. O que falha continua na fila e o comando `operacao-pinhabel:google-reenviar` tenta de novo a cada 5 minutos pelo agendador do Laravel, até 30 vezes. Cada rodada termina: não há worker de longa duração. Cancelar antes do reenvio descarta o envio pendente.
- **Diferença de produção (melhoria aceita pela PO).** Produção não tenta de novo; o SaaS reenvia o que falhou.

**Consequências.**
- As telas continuam iguais e recebem o mesmo `calendar` da produção.
- O código repete o da Mychelle (configuração, fila, comando), como o ADR 0015 aceita para as cópias congeladas.
- Enquanto a Vercel e o SaaS estiverem ligados ao mesmo script, os dois criam eventos: o script só é cadastrado no SaaS na virada.
- Agendamentos antigos só têm `eventId` depois da migração dos dados. Sem ele, editar cria um evento novo, como produção faz com as agendas antigas.
