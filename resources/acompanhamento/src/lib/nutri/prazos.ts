import type { ProximoPasso } from "./tipos";

/** Passos nao concluidos com prazo anterior a hoje. */
export function passosVencidos(passos: ProximoPasso[], hoje: string): ProximoPasso[] {
  return passos.filter((p) => !p.concluido_em && p.prazo !== null && p.prazo < hoje);
}

/** Retorno nao concluido com o menor prazo >= hoje. */
export function proximoRetorno(passos: ProximoPasso[], hoje: string): ProximoPasso | null {
  const c = passos
    .filter((p) => p.tipo === "retorno" && !p.concluido_em && p.prazo !== null && p.prazo >= hoje)
    .sort((a, b) => (a.prazo! < b.prazo! ? -1 : a.prazo! > b.prazo! ? 1 : 0));
  return c[0] ?? null;
}
