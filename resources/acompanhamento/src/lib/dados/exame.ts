// Exames da paciente (copiado de producao). SaaS (ADR 0013): o AC04a traz o dataBr (respostas da
// ficha) e o historico do grafico (GraficoMarcador, pacote recharts aprovado pela PO); os exames
// (envio, marcadores, correcao) chegam com a Evolucao (AC06).
import type { Marcador } from "@/lib/nutri/tipos";

export function dataBr(dia: string): string {
  const [a, m, d] = dia.split("-");
  return `${d}/${m}/${a}`;
}

// ---------- historico do grafico ----------

const un = (u: string | null | undefined) => (u ?? "").trim().toLowerCase();

export type PontoGrafico = { data: string; valor: number };

/** Pontos de um marcador: mesma chave e mesma unidade, so valores numericos, em ordem de data. */
export function pontosDoGrafico(atual: Marcador, historico: Marcador[]): PontoGrafico[] {
  const todos = [atual, ...historico.filter((h) => h.id === undefined || h.id !== atual.id)];
  return todos
    .filter((m) => m.chave === atual.chave && un(m.unidade) === un(atual.unidade) && typeof m.valor === "number" && m.valor !== null)
    .map((m) => ({ data: m.data_coleta, valor: m.valor as number }))
    .sort((a, b) => (a.data < b.data ? -1 : a.data > b.data ? 1 : 0));
}

export function resumoDoGrafico(nome: string, unidade: string | null, pontos: PontoGrafico[]): string {
  const u = unidade ? ` ${unidade}` : "";
  if (pontos.length === 0) return `${nome}: sem valores numéricos para o gráfico.`;
  if (pontos.length === 1) return `${nome}: um único valor, ${pontos[0].valor}${u}.`;
  const p = pontos[0];
  const f = pontos[pontos.length - 1];
  return `${nome}: de ${p.valor}${u} em ${dataBr(p.data)} para ${f.valor}${u} em ${dataBr(f.data)}.`;
}
