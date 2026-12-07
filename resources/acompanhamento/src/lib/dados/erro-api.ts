// SaaS (ADR 0013): a API do Acompanhamento recusa com a mesma mensagem que o legado mostrava
// (ex.: "Já existe um tipo com este nome."). Falha de rede ou de servidor vira a mensagem padrão da tela.
export function mensagemDaApi(e: unknown, padrao: string): string {
  const m = e instanceof Error ? e.message : "";
  return m && !m.startsWith("Falha (") && m !== "Sessão encerrada." ? m : padrao;
}
