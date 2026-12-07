// Modelos versionados do 09: anamneses da doutora (form = { secoes }), tipos
// de consulta (18: mesmo formato e mesmas tabelas das anamneses, com
// uso = 'consulta') e formularios da paciente (form = { abas, boas_vindas? }). So a equipe le e
// grava.
//
// Fluxo (igual ao do 06): abrir um modelo carrega o rascunho dele (ou cria
// um, copiando a ultima versao publicada); o editor salva o rascunho
// sozinho; "Publicar" congela o rascunho como versao nova. Versao publicada
// nao muda mais e a data de publicacao e posta na hora.
// SaaS (ADR 0013): ler e gravar sao as acoes modelos.* da API (AC03b). O servidor confere as mesmas
// regras (nome repetido, um rascunho por modelo, form recusado, conferencia antes de publicar,
// excluir arquiva se ja usado) e recusa com as mesmas mensagens. O form vai como texto JSON.
import type { SupabaseClient } from "@supabase/supabase-js";
import { problemasAnamnese, problemasFormularioAbas } from "@/lib/formularios/editor";
import { BLOCOS, FREQUENCIAS_ABA, TIPOS_ANEXO, type Aba, type Bloco, type Formulario, type FormularioAbas, type FrequenciaAba, type Secao, type TipoAnexo } from "@/lib/formularios/tipos";
import { mensagemDaApi } from "./erro-api";
import type { Resultado } from "./paciente";

export type EspecieModelo = "anamnese" | "consulta" | "formulario";
export type FormDe<E extends EspecieModelo> = E extends "formulario" ? FormularioAbas : Formulario;

export const MSG_RASCUNHO_SUMIU = "Este rascunho não existe mais (foi publicado ou descartado). Recarregue a página.";
export const MSG_FORM_RECUSADO =
  "O banco recusou este conteúdo (por exemplo, uma pergunta “só da equipe” no formulário da paciente). Confira e tente de novo.";
export const MSG_JA_PUBLICADA = "Esta versão já foi publicada e não muda mais. Recarregue a página para abrir um rascunho novo.";

const PLURAL: Record<EspecieModelo, string> = {
  anamnese: "as anamneses",
  consulta: "os tipos de consulta",
  formulario: "os formulários da paciente",
};

export type ModeloResumo = {
  id: string;
  nome: string;
  arquivado: boolean;
  ordem: number | null;
  /** Numero da ultima versao publicada (null = nunca publicado). */
  versao: number | null;
  temRascunho: boolean;
};

export type VersaoModelo<E extends EspecieModelo> = {
  id: string;
  modeloId: string;
  numero: number;
  rascunho: boolean;
  publicada_em: string | null;
  form: FormDe<E>;
};

export type RascunhoModelo<E extends EspecieModelo> = { rascunho: VersaoModelo<E>; publicadas: VersaoModelo<E>[] };

// ---------- normalizacao (json vindo do banco) ----------

function secoesDe(x: unknown): Secao[] {
  const s = (x as { secoes?: unknown } | null)?.secoes;
  return Array.isArray(s) ? (s as Secao[]) : [];
}

export function normalizarAnamnese(x: unknown): Formulario {
  const o = x as { queixas?: unknown; queixasDepois?: unknown; condutas?: unknown; prescricao?: unknown; paraPaciente?: unknown } | null;
  const base: Formulario = { secoes: secoesDe(x) };
  // Principais queixas: so guarda quando desligadas (o padrao e ligadas) e, ligadas, onde aparecem (sem: no fim).
  if (o?.queixas === false) base.queixas = false;
  else if (typeof o?.queixasDepois === "string" && o.queixasDepois) base.queixasDepois = o.queixasDepois;
  // Blocos fixos do tipo de consulta (condutas, prescricao, para a paciente): so guardam quando DESLIGADOS (padrao ligado).
  if (o?.condutas === false) base.condutas = false;
  if (o?.prescricao === false) base.prescricao = false;
  if (o?.paraPaciente === false) base.paraPaciente = false;
  return base;
}

/** A anamnese (foto do atendimento ou modelo) mostra as Principais queixas? Sem anamnese: sim. */
export const queixasLigadasNa = (form: unknown): boolean => (form as { queixas?: unknown } | null)?.queixas !== false;
/** Blocos fixos do tipo de consulta: ligados por padrao (so false desliga). */
export const condutasLigadasNa = (form: unknown): boolean => (form as { condutas?: unknown } | null)?.condutas !== false;
export const prescricaoLigadaNa = (form: unknown): boolean => (form as { prescricao?: unknown } | null)?.prescricao !== false;
export const paraPacienteLigadaNa = (form: unknown): boolean => (form as { paraPaciente?: unknown } | null)?.paraPaciente !== false;

export function normalizarFormulario(x: unknown): FormularioAbas {
  const abas = (x as { abas?: unknown } | null)?.abas;
  const lista: Aba[] = (Array.isArray(abas) ? abas : [])
    .filter((a): a is Record<string, unknown> => !!a && typeof a === "object")
    .map((a) => {
      const aba: Aba = { id: String(a.id ?? ""), titulo: typeof a.titulo === "string" ? a.titulo : "", secoes: secoesDe(a) };
      if (typeof a.bloco === "string" && (BLOCOS as readonly string[]).includes(a.bloco)) aba.bloco = a.bloco as Bloco;
      if (a.parte === "rotinas") aba.parte = "rotinas";
      if (typeof a.anexo === "string" && (TIPOS_ANEXO as readonly string[]).includes(a.anexo)) aba.anexo = a.anexo as TipoAnexo;
      if (typeof a.frequencia === "string" && (FREQUENCIAS_ABA as readonly string[]).includes(a.frequencia)) aba.frequencia = a.frequencia as FrequenciaAba;
      return aba;
    });
  const bv = (x as { boas_vindas?: unknown } | null)?.boas_vindas;
  const rotinasBrutas = (x as { rotinas?: unknown } | null)?.rotinas;
  const rotinas = Array.isArray(rotinasBrutas)
    ? rotinasBrutas
        .filter((r): r is Record<string, unknown> => !!r && typeof r === "object" && typeof r.titulo === "string" && !!r.titulo.trim())
        .map((r) => ({
          categoria: String(r.categoria ?? "habito"),
          titulo: String(r.titulo).trim(),
          detalhe: typeof r.detalhe === "string" && r.detalhe.trim() ? r.detalhe.trim() : null,
          vezes_semana: typeof r.vezes_semana === "number" && r.vezes_semana >= 1 && r.vezes_semana <= 7 ? Math.round(r.vezes_semana) : 7,
          horario: typeof r.horario === "string" && r.horario ? r.horario : null,
        }))
    : [];
  const f: FormularioAbas = { abas: lista };
  if (rotinas.length) f.rotinas = rotinas;
  if (typeof bv === "string") f.boas_vindas = bv;
  return f;
}

const normalizar = <E extends EspecieModelo>(e: E, x: unknown) => (e === "formulario" ? normalizarFormulario(x) : normalizarAnamnese(x)) as FormDe<E>;
export const problemasDe = <E extends EspecieModelo>(e: E, f: FormDe<E>): string[] =>
  e === "formulario" ? problemasFormularioAbas(f as FormularioAbas) : problemasAnamnese(f as Formulario);

function versaoDe<E extends EspecieModelo>(e: E, l: Record<string, unknown>): VersaoModelo<E> {
  return {
    id: String(l.id),
    modeloId: String(l.modeloId),
    numero: Number(l.numero),
    rascunho: Boolean(l.rascunho),
    publicada_em: (l.publicada_em as string | null) ?? null,
    form: normalizar(e, l.form),
  };
}

/** Chama a acao da API e devolve o Resultado da tela (recusa da API com a mensagem dela). */
async function gravar<T>(sb: SupabaseClient, acao: string, dados: Record<string, unknown>, falha: string, valor: (r: Record<string, unknown>) => T): Promise<Resultado<T>> {
  try {
    const r = await sb.chamar<Record<string, unknown>>(acao, dados);
    return { ok: true, valor: valor(r ?? {}) };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, falha) };
  }
}

// ---------- lista ----------

export async function carregarModelos(sb: SupabaseClient, e: EspecieModelo): Promise<ModeloResumo[]> {
  try {
    const ls = await sb.chamar<Record<string, unknown>[]>("modelos.carregar", { especie: e });
    return ls.map((m) => ({
      id: String(m.id),
      nome: String(m.nome),
      arquivado: Boolean(m.arquivado),
      ordem: (m.ordem as number | null) ?? null,
      versao: (m.versao as number | null) ?? null,
      temRascunho: Boolean(m.temRascunho),
    }));
  } catch {
    throw new Error(`Não consegui carregar ${PLURAL[e]}.`);
  }
}

/** "Copia de X" com um nome que ainda nao existe, sempre ate 80 letras (o numero nunca e cortado). */
export function nomeCopia(nome: string, existentes: string[]): string {
  const usado = (n: string) => existentes.some((m) => mesmoNome(m, n));
  const base = `Cópia de ${nome}`.trim();
  const com = (suf: string) => `${base.slice(0, 80 - suf.length).trimEnd()}${suf}`;
  if (!usado(com(""))) return com("");
  for (let i = 2; ; i++) if (!usado(com(` ${i}`))) return com(` ${i}`);
}

function validarNome(nome: string): { ok: true; nome: string } | { ok: false; mensagem: string } {
  const limpo = nome.trim().replace(/\s+/g, " ");
  if (limpo.length < 2) return { ok: false, mensagem: "Dê um nome." };
  if (limpo.length > 80) return { ok: false, mensagem: "Nome muito longo (até 80 letras)." };
  return { ok: true, nome: limpo };
}

function mesmoNome(a: string, b: string): boolean {
  return a.localeCompare(b, "pt-BR", { sensitivity: "base" }) === 0;
}

const comId = (r: Record<string, unknown>) => ({ id: String(r.id) });

export function criarModelo(sb: SupabaseClient, e: EspecieModelo, nome: string): Promise<Resultado<{ id: string }>> {
  const v = validarNome(nome);
  if (!v.ok) return Promise.resolve(v);
  return gravar(sb, "modelos.criar", { especie: e, nome: v.nome }, "Não consegui criar. Tente de novo.", comId);
}

/** Copia a ultima publicada (sem publicada, o rascunho) para um modelo novo, como rascunho 1. */
export function duplicarModelo(sb: SupabaseClient, e: EspecieModelo, modeloId: string, nome: string): Promise<Resultado<{ id: string }>> {
  const v = validarNome(nome);
  if (!v.ok) return Promise.resolve(v);
  return gravar(sb, "modelos.duplicar", { especie: e, id: modeloId, nome: v.nome }, "Não consegui duplicar. Tente de novo.", comId);
}

export function renomearModelo(sb: SupabaseClient, e: EspecieModelo, id: string, nome: string): Promise<Resultado<null>> {
  const v = validarNome(nome);
  if (!v.ok) return Promise.resolve(v);
  return gravar(sb, "modelos.renomear", { especie: e, id, nome: v.nome }, "Não consegui renomear. Tente de novo.", () => null);
}

export function arquivarModelo(sb: SupabaseClient, e: EspecieModelo, id: string, arquivado: boolean): Promise<Resultado<null>> {
  return gravar(sb, "modelos.arquivar", { especie: e, id, arquivado }, arquivado ? "Não consegui arquivar. Tente de novo." : "Não consegui reativar. Tente de novo.", () => null);
}

/**
 * Salva a nova ordem dos modelos: grava `ordem` = posição (1, 2, 3...) para
 * cada id na ordem recebida. O primeiro da lista fica como o padrão (ex.: o
 * tipo de consulta pré-selecionado numa consulta nova).
 */
export function reordenarModelos(sb: SupabaseClient, e: EspecieModelo, idsNaOrdem: string[]): Promise<Resultado<null>> {
  if (!idsNaOrdem.length) return Promise.resolve({ ok: true, valor: null });
  return gravar(sb, "modelos.reordenar", { especie: e, ids: idsNaOrdem }, "Não consegui salvar a ordem. Tente de novo.", () => null);
}

/**
 * Exclui o modelo e as versoes dele. Se alguma versao ja foi usada num
 * atendimento, o modelo so sai da lista (arquivado) e o que foi preenchido
 * nas pacientes fica guardado. `arquivado` diz qual dos dois fez.
 */
export function excluirModelo(sb: SupabaseClient, e: EspecieModelo, id: string): Promise<Resultado<{ arquivado: boolean }>> {
  return gravar(sb, "modelos.excluir", { especie: e, id }, "Não consegui excluir. Tente de novo.", (r) => ({ arquivado: Boolean(r.arquivado) }));
}

// ---------- rascunho ----------

/**
 * Rascunho do modelo e as versoes publicadas (para as travas do editor).
 * Sem rascunho, o servidor cria um copiando a ultima publicada, com numero = maior + 1.
 */
export function carregarRascunho<E extends EspecieModelo>(sb: SupabaseClient, e: E, modeloId: string): Promise<Resultado<RascunhoModelo<E>>> {
  return gravar(sb, "modelos.rascunho", { especie: e, id: modeloId }, "Não consegui abrir este modelo. Tente de novo.", (r) => ({
    rascunho: versaoDe(e, r.rascunho as Record<string, unknown>),
    publicadas: ((r.publicadas as Record<string, unknown>[] | undefined) ?? []).map((l) => versaoDe(e, l)).sort((a, b) => a.numero - b.numero),
  }));
}

export function salvarRascunho<E extends EspecieModelo>(sb: SupabaseClient, e: E, versaoId: string, form: FormDe<E>): Promise<Resultado<null>> {
  return gravar(
    sb,
    "modelos.salvarRascunho",
    { especie: e, versaoId, form: JSON.stringify(form) },
    "Não consegui salvar o rascunho. Confira a internet e tente de novo.",
    () => null,
  );
}

/**
 * Publica o rascunho: confere o form, marca rascunho = false e numero =
 * ultima publicada + 1. A data de publicacao vem do servidor.
 */
export function publicarRascunho(sb: SupabaseClient, e: EspecieModelo, versaoId: string): Promise<Resultado<{ numero: number }>> {
  return gravar(sb, "modelos.publicar", { especie: e, versaoId }, "Não consegui publicar. Tente de novo.", (r) => ({ numero: Number(r.numero) }));
}

export function descartarRascunho(sb: SupabaseClient, e: EspecieModelo, versaoId: string): Promise<Resultado<null>> {
  return gravar(sb, "modelos.descartar", { especie: e, versaoId }, "Não consegui descartar o rascunho. Tente de novo.", () => null);
}
