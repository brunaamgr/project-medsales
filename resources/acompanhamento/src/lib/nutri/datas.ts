// Datas como 'YYYY-MM-DD'. Sem bibliotecas externas e sem APIs so de Node/navegador
// (este arquivo tambem e copiado para Edge Functions em Deno).

const FUSO = "America/Sao_Paulo";

/** Data de hoje no fuso de Sao Paulo, como 'YYYY-MM-DD'. */
export function hojeSP(agora: Date = new Date()): string {
  const partes = new Intl.DateTimeFormat("en-CA", {
    timeZone: FUSO,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).formatToParts(agora);
  const g = (t: string) => partes.find((p) => p.type === t)!.value;
  return `${g("year")}-${g("month")}-${g("day")}`;
}

function paraUTC(dia: string): number {
  const [a, m, d] = dia.split("-").map(Number);
  return Date.UTC(a, m - 1, d);
}

function deUTC(ms: number): string {
  const dt = new Date(ms);
  const p = (n: number) => String(n).padStart(2, "0");
  return `${dt.getUTCFullYear()}-${p(dt.getUTCMonth() + 1)}-${p(dt.getUTCDate())}`;
}

/** Soma (ou subtrai, com n negativo) dias de uma data 'YYYY-MM-DD'. */
export function somarDias(dia: string, n: number): string {
  return deUTC(paraUTC(dia) + n * 86400000);
}

/** Diferenca em dias inteiros: b - a. */
export function diferencaDias(a: string, b: string): number {
  return Math.round((paraUTC(b) - paraUTC(a)) / 86400000);
}

/** Segunda-feira da semana que contem o dia. */
export function segundaDaSemana(dia: string): string {
  const dow = new Date(paraUTC(dia)).getUTCDay(); // 0=domingo
  return somarDias(dia, -((dow + 6) % 7));
}

function indiceMes(dia: string): number {
  const [a, m] = dia.split("-").map(Number);
  return a * 12 + (m - 1);
}

/** Mes atual (1..total) e total de meses do acompanhamento (contagem por mes de calendario). */
export function mesDoAcompanhamento(inicio: string, fim: string, hoje: string): { atual: number; total: number } {
  const total = Math.max(1, indiceMes(fim) - indiceMes(inicio) + 1);
  const atual = Math.min(total, Math.max(1, indiceMes(hoje) - indiceMes(inicio) + 1));
  return { atual, total };
}

/** Soma n meses a uma data; se o dia nao existir no mes de destino, usa o ultimo dia dele (31/01 + 1 mes = 28/02 ou 29/02). */
export function somarMeses(dia: string, n: number): string {
  const [a, m, d] = dia.split("-").map(Number);
  const indice = a * 12 + (m - 1) + n;
  const ano = Math.floor(indice / 12);
  const mes = indice - ano * 12; // 0..11
  const ultimo = new Date(Date.UTC(ano, mes + 1, 0)).getUTCDate();
  const p = (x: number) => String(x).padStart(2, "0");
  return `${ano}-${p(mes + 1)}-${p(Math.min(d, ultimo))}`;
}
