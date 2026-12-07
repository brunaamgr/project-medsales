import type { Marcador } from "@/lib/nutri/tipos";

export function numeroBr(n: number): string {
  return String(n).replace(".", ",");
}

export function valorDoMarcador(m: Pick<Marcador, "valor" | "valor_texto">): string {
  if (m.valor !== null) return numeroBr(m.valor);
  return m.valor_texto?.trim() || "sem valor";
}

export function referenciaDoMarcador(m: Pick<Marcador, "ref_min" | "ref_max" | "ref_texto">): string {
  const min = m.ref_min ?? null;
  const max = m.ref_max ?? null;
  if (min !== null && max !== null) return `${numeroBr(min)} a ${numeroBr(max)}`;
  if (max !== null) return `até ${numeroBr(max)}`;
  if (min !== null) return `a partir de ${numeroBr(min)}`;
  return m.ref_texto?.trim() || "sem referência";
}

export function dataHoraBr(iso: string): string {
  const d = new Intl.DateTimeFormat("pt-BR", { dateStyle: "short", timeStyle: "short", timeZone: "America/Sao_Paulo" }).format(new Date(iso));
  return d.replace(",", " às");
}
