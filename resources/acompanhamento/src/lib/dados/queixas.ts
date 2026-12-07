// Queixas acompanhadas (SQL 10): SO A EQUIPE. Cada queixa tem texto e se esta
// ativa; a evolucao e uma nota de 0 a 10 (com observacao) por consulta
// registrada. SaaS (ADR 0013): o AC02b traz as regras puras (iguais a producao); criar a
// queixa vai junto com o novo atendimento (acao novoAtendimento.executar). Ler e mudar pela
// ficha entram no AC04; a evolucao, com as consultas (AC05).

import type { SupabaseClient } from "@supabase/supabase-js";
import type { Resultado } from "./paciente";
import { mensagemDaApi } from "./erro-api";
export const LIMITE_TEXTO_QUEIXA = 500;

/** Como a queixa e acompanhada (SQL 23): intensidade 0 a 10 ou um numero com unidade (ex.: peso em kg). */
export type MedidaQueixa = "intensidade" | "numero";
export const MEDIDAS_QUEIXA: { valor: MedidaQueixa; rotulo: string }[] = [
  { valor: "intensidade", rotulo: "Intensidade (0 a 10)" },
  { valor: "numero", rotulo: "Número com unidade (ex.: peso em kg)" },
];
export const LIMITE_UNIDADE = 20;

export type Queixa = {
  id: string;
  texto: string;
  ativa: boolean;
  criada_em: string;
  medida?: MedidaQueixa;
  unidade?: string | null;
  /** Ponto de partida (SQL 28): a nota ou o valor dado ao cadastrar, na anamnese. */
  inicial?: number | string | null;
  inicial_em?: string | null;
};

/** Id do ponto de partida no grafico (nao e consulta). */
export const PONTO_INICIAL = "inicial";

/** Confere o ponto de partida: intensidade inteira de 0 a 10; numero zero ou mais. null = sem ponto. */
export function validarInicial(medida: MedidaQueixa, v: number | null): { ok: true; valor: number | null } | { ok: false; mensagem: string } {
  if (v === null) return { ok: true, valor: null };
  if (!Number.isFinite(v) || v < 0) return { ok: false, mensagem: medida === "numero" ? "Informe um valor de zero para cima." : "Escolha uma nota de 0 a 10." };
  if (medida !== "numero" && (v > 10 || !Number.isInteger(v))) return { ok: false, mensagem: "Escolha uma nota de 0 a 10." };
  return { ok: true, valor: v };
}
/** Valor de uma queixa numa consulta (data = dia da consulta): a nota (intensidade) ou o numero medido. */
export type PontoQueixa = { consulta_id: string; data: string; nota: number; observacao: string | null };

export const ehNumero = (q: Pick<Queixa, "medida">) => q.medida === "numero";

/** "nota 7" (intensidade) ou "72,5 kg" (numero). */
export function textoValorQueixa(q: Pick<Queixa, "medida" | "unidade">, v: number): string {
  if (!ehNumero(q)) return `nota ${v}`;
  const n = v.toLocaleString("pt-BR", { maximumFractionDigits: 2 });
  return q.unidade ? `${n} ${q.unidade}` : n;
}

/** "nota 8 para 4" (intensidade) ou "72 kg para 70 kg" (numero). */
export function textoMudancaQueixa(q: Pick<Queixa, "medida" | "unidade">, anterior: number, atual: number): string {
  return ehNumero(q) ? `${textoValorQueixa(q, anterior)} para ${textoValorQueixa(q, atual)}` : `nota ${anterior} para ${atual}`;
}

export function validarUnidade(u: string): { ok: true; unidade: string } | { ok: false; mensagem: string } {
  const t = u.trim();
  if (!t) return { ok: false, mensagem: "Escreva a unidade (ex.: kg)." };
  if (t.length > LIMITE_UNIDADE) return { ok: false, mensagem: `Use até ${LIMITE_UNIDADE} letras.` };
  return { ok: true, unidade: t };
}
export type QueixaComEvolucao = Queixa & { /** Mais antiga primeiro. */ evolucao: PontoQueixa[] };

export function validarTextoQueixa(texto: string): { ok: true; texto: string } | { ok: false; mensagem: string } {
  const t = texto.trim();
  if (!t) return { ok: false, mensagem: "Escreva a queixa." };
  if (t.length > LIMITE_TEXTO_QUEIXA) return { ok: false, mensagem: `Use até ${LIMITE_TEXTO_QUEIXA} letras.` };
  return { ok: true, texto: t };
}

// ---------- AC04a: montar, ler e mudar pela ficha (montagem igual a de producao) ----------

const comparar = (a: string, b: string) => (a < b ? -1 : a > b ? 1 : 0);

/** Junta queixas, notas e datas das consultas. Ativas primeiro; dentro de cada grupo, a mais antiga primeiro. */
export function montarQueixas(
  queixas: Queixa[],
  evolucao: { queixa_id: string; consulta_id: string; nota: number | null; valor?: number | string | null; observacao: string | null }[],
  consultas: { id: string; data: string }[],
): QueixaComEvolucao[] {
  const dataDe = new Map(consultas.map((c) => [c.id, c.data]));
  return [...queixas]
    .sort((a, b) => Number(b.ativa) - Number(a.ativa) || comparar(a.criada_em, b.criada_em) || comparar(a.id, b.id))
    .map((q) => {
      // O ponto de partida (dado na anamnese) vem antes de tudo, mesmo no mesmo dia de uma consulta.
      const inicial = q.inicial === null || q.inicial === undefined || q.inicial === "" ? NaN : Number(q.inicial);
      const partida: PontoQueixa[] = Number.isFinite(inicial)
        ? [{ consulta_id: PONTO_INICIAL, data: q.inicial_em ?? q.criada_em.slice(0, 10), nota: inicial, observacao: null }]
        : [];
      return {
        ...q,
        evolucao: [
          ...partida,
          ...evolucao
            .filter((e) => e.queixa_id === q.id && dataDe.has(e.consulta_id) && Number.isFinite(Number(e.nota ?? e.valor)))
            .map((e) => ({ consulta_id: e.consulta_id, data: dataDe.get(e.consulta_id)!, nota: Number(e.nota ?? e.valor), observacao: e.observacao }))
            .sort((a, b) => comparar(a.data, b.data) || comparar(a.consulta_id, b.consulta_id)),
        ],
      };
    });
}

/** Ultimas duas notas (para "o que mudou"); null sem nota. */
export function ultimaMudanca(q: QueixaComEvolucao): { anterior: number | null; atual: number } | null {
  const n = q.evolucao.length;
  if (!n) return null;
  return { anterior: n > 1 ? q.evolucao[n - 2].nota : null, atual: q.evolucao[n - 1].nota };
}

/**
 * O atendimento mostra as Principais queixas? Decide a anamnese dele (desligadas so com
 * `queixas: false`). Sem atendimento ou sem anamnese ainda: sim. Sem conseguir ler: sim (nao esconde dado).
 * SaaS: acao ficha.queixasLigadas.
 */
export async function queixasNoAtendimento(sb: SupabaseClient, acompanhamentoId: string | null): Promise<boolean> {
  if (!acompanhamentoId) return true;
  try {
    const { ligadas } = await sb.chamar<{ ligadas: boolean }>("ficha.queixasLigadas", { acompanhamento_id: acompanhamentoId });
    return ligadas !== false;
  } catch {
    return true;
  }
}

/** Lanca erro se a leitura falhar. SaaS: acao ficha.queixas (a evolucao chega com as consultas, AC05). */
export async function carregarQueixas(sb: SupabaseClient, pacienteId: string): Promise<QueixaComEvolucao[]> {
  const d = await sb.chamar<{
    queixas: Queixa[];
    evolucao: { queixa_id: string; consulta_id: string; nota: number | null; valor: number | null; observacao: string | null }[];
    consultas: { id: string; data: string }[];
  }>("ficha.queixas", { paciente_id: pacienteId });
  return montarQueixas(d.queixas, d.evolucao, d.consultas);
}

/**
 * Nova queixa (ativa). Numero leva a unidade (ex.: kg). SaaS: o id e gerado pelo servidor
 * (o `id` da tela fica so na assinatura, igual a de producao).
 */
export async function criarQueixa(
  sb: SupabaseClient,
  pacienteId: string,
  _id: string,
  texto: string,
  medida: MedidaQueixa = "intensidade",
  unidade = "",
  /** Ponto de partida (nota ou valor de hoje); null = classifica depois. */
  inicial: number | null = null,
): Promise<Resultado<null>> {
  const v = validarTextoQueixa(texto);
  if (!v.ok) return { ok: false, mensagem: v.mensagem };
  const u = medida === "numero" ? validarUnidade(unidade) : null;
  if (u && !u.ok) return { ok: false, mensagem: u.mensagem };
  const i = validarInicial(medida, inicial);
  if (!i.ok) return { ok: false, mensagem: i.mensagem };
  try {
    await sb.chamar("queixas.criar", { paciente_id: pacienteId, texto: v.texto, medida, unidade: u?.ok ? u.unidade : null, inicial: i.valor });
    return { ok: true, valor: null };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, "Não consegui guardar a queixa. Tente de novo.") };
  }
}

/** Da (ou corrige) o ponto de partida de uma queixa ja cadastrada. */
export async function definirInicial(sb: SupabaseClient, id: string, medida: MedidaQueixa, valor: number): Promise<Resultado<null>> {
  const i = validarInicial(medida, valor);
  if (!i.ok) return { ok: false, mensagem: i.mensagem };
  try {
    await sb.chamar("queixas.definirInicial", { id, medida, valor: i.valor });
    return { ok: true, valor: null };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, "Não consegui guardar o ponto de partida. Tente de novo.") };
  }
}

/** Deixa de acompanhar (ativa = false) ou volta a acompanhar. A evolucao fica guardada. */
export async function mudarQueixaAtiva(sb: SupabaseClient, id: string, ativa: boolean): Promise<Resultado<null>> {
  try {
    await sb.chamar("queixas.mudarAtiva", { id, ativa });
    return { ok: true, valor: null };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, "Não consegui mudar a queixa. Tente de novo.") };
  }
}
