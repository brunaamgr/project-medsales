// Anamneses e formularios de cada atendimento. SaaS (ADR 0013): o AC02b traz as regras puras,
// as mensagens e as leituras que o novo atendimento usa (iguais a producao). Gravar a foto da
// anamnese e do formulario, as respostas e os tipos de acompanhamento e feito pelo servidor, na
// acao novoAtendimento.executar (uma transacao so). Trocar o formulario e editar a anamnese pela
// ficha entram no AC04.
import type { SupabaseClient } from "@supabase/supabase-js";
import type { Formulario, Pergunta, Respostas } from "@/lib/formularios/tipos";
import {
  carregarTiposAcompanhamento,
  carregarTiposAtendimento,
  type Duracao as DuracaoTipo,
  type TipoAcompanhamento,
  type TipoAtendimento,
} from "./catalogos";
import { carregarModelos, type ModeloResumo } from "./modelos-form";
import type { Modalidade, Resultado } from "./paciente";
import { mensagemDaApi } from "./erro-api";

export const MSG_FORM_ATUALIZADO = "O formulário foi atualizado. Atualize a página.";

export type ResultadoSalvar<T> =
  | { ok: true; valor: T }
  | { ok: false; mensagem: string; erros?: Record<string, string>; /** O formulario mudou desde que a tela abriu. */ desatualizado?: true };

// ---------- regras puras ----------

/** Pergunta que aparece no formulario para este publico. */
export function perguntaVisivel(p: Pergunta, modo: "paciente" | "equipe"): boolean {
  return !p.escondida && !(p.so_equipe && modo !== "equipe");
}

export function temPerguntas(form: Formulario, modo: "paciente" | "equipe"): boolean {
  return form.secoes.some((s) => s.perguntas.some((p) => perguntaVisivel(p, modo)));
}

/** Mesmo formulario sem perguntas obrigatorias (para salvar rascunho sem exigir tudo). */
export function semObrigatorias(form: Formulario): Formulario {
  return { secoes: form.secoes.map((s) => ({ ...s, perguntas: s.perguntas.map((p) => ({ ...p, obrigatoria: false })) })) };
}

/**
 * `validarRespostas` descarta as perguntas escondidas (e as que nao existem
 * no formulario). Para nao perder historico, as respostas antigas dessas
 * perguntas voltam para a linha gravada.
 */
export function mesclarEscondidas(form: Formulario, limpas: Respostas, antigas: Respostas, modo: "paciente" | "equipe"): Respostas {
  const visiveis = new Set(form.secoes.flatMap((s) => s.perguntas.filter((p) => perguntaVisivel(p, modo)).map((p) => p.id)));
  const guardadas = Object.fromEntries(Object.entries(antigas).filter(([id]) => !visiveis.has(id)));
  return { ...guardadas, ...limpas };
}

// ---------- atendimento (09): opcoes do cadastro ----------

export const MSG_SEM_TIPO_ATENDIMENTO = "Escolha o tipo de atendimento.";
export const MSG_SEM_ANAMNESE = "Escolha a anamnese.";
export const MSG_SEM_FORMULARIO = "Escolha o formulário da paciente.";
/** A versao publicada do formulario mudou entre a previa e a troca. */
export const MSG_FORMULARIO_MUDOU = "O formulário mudou, confira de novo.";

/** O que pode ser escolhido num atendimento novo: so o que esta ativo (e publicado, nos modelos). */
export type OpcoesAtendimento = {
  tiposAtendimento: TipoAtendimento[];
  anamneses: ModeloResumo[];
  formularios: ModeloResumo[];
  tiposAcomp: TipoAcompanhamento[];
};

/** Consulta = tipo "um dia"; acompanhamento = tipo "com periodo" (o banco faz o mesmo). */
export function modalidadeDoTipo(t: { duracao: DuracaoTipo }): Modalidade {
  return t.duracao === "um_dia" ? "consulta" : "acompanhamento";
}

/**
 * Menus do cadastro, do novo atendimento e de transformar. O banco aceita
 * modelo ou tipo arquivado: quem filtra e o app (so publicados e nao
 * arquivados). Lanca erro se a leitura falhar.
 */
export async function carregarOpcoesAtendimento(sb: SupabaseClient): Promise<OpcoesAtendimento> {
  const [tipos, anamneses, formularios, tiposAcomp] = await Promise.all([
    carregarTiposAtendimento(sb),
    carregarModelos(sb, "anamnese"),
    carregarModelos(sb, "formulario"),
    carregarTiposAcompanhamento(sb),
  ]);
  return {
    tiposAtendimento: tipos.filter((t) => !t.arquivado),
    anamneses: anamneses.filter((m) => !m.arquivado && m.versao !== null),
    formularios: formularios.filter((m) => !m.arquivado && m.versao !== null),
    tiposAcomp: tiposAcomp.filter((t) => !t.arquivado),
  };
}

// ---------- atendimento (09): leituras de apoio ----------

type Especie = "anamnese" | "formulario";

/**
 * Ultima versao publicada de um modelo (anamnese ou formulario), como a
 * pagina do novo atendimento mostra. null quando nao ha publicada. Lanca
 * erro se a leitura falhar. SaaS: le pela acao anamnese.versaoPublicada.
 */
export async function carregarVersaoPublicada(
  sb: SupabaseClient,
  e: Especie,
  modeloId: string,
): Promise<{ versaoId: string; numero: number; form: unknown } | null> {
  return sb.chamar<{ versaoId: string; numero: number; form: unknown } | null>("anamnese.versaoPublicada", { especie: e, modelo_id: modeloId });
}

// ---------- AC04a: formulario e tipos de acompanhamento do atendimento (pela ficha) ----------

export type FormularioAtual = { formularioId: string; nome: string; numero: number; desde: string };

/** Formulario em uso no atendimento (null quando nao ha). Lanca erro se a leitura falhar. SaaS: acao formulario.atual. */
export async function carregarFormularioAtual(sb: SupabaseClient, acompId: string): Promise<FormularioAtual | null> {
  return sb.chamar<FormularioAtual | null>("formulario.atual", { acompanhamento_id: acompId });
}

export type AbaSaindo = { id: string; titulo: string };
export type PreviaTroca = {
  /** Versao publicada atual do formulario escolhido (vai junto na troca, para conferir). */
  versaoId: string;
  numero: number;
  /** A foto em uso ja e esta versao: nao ha o que trocar. */
  mesmaVersao: boolean;
  /** Abas ativas do plano que nao existem nesta versao (saem se a doutora confirmar). */
  abas: AbaSaindo[];
};

/** Previa da troca: versao que entraria e abas do plano que sairiam. SaaS: acao formulario.previa. */
export async function abasQueSaem(sb: SupabaseClient, acompId: string, formularioId: string): Promise<Resultado<PreviaTroca>> {
  try {
    const valor = await sb.chamar<PreviaTroca>("formulario.previa", { acompanhamento_id: acompId, formulario_id: formularioId });
    return { ok: true, valor };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, "Não consegui conferir as abas do plano. Tente de novo.") };
  }
}

/**
 * Troca o formulario da paciente no atendimento: fecha a foto em uso (ate =
 * hoje), abre outra com a versao publicada atual do formulario escolhido e
 * tira do plano (desativa) as abas confirmadas que nao existem no novo. As
 * respostas antigas continuam ligadas a foto antiga. O link e o acesso nao
 * mudam. Pode repetir. `versaoEsperada` e a versao mostrada na previa: se a
 * publicada mudou desde entao, o servidor recusa sem mexer (MSG_FORMULARIO_MUDOU).
 */
export async function trocarFormulario(
  sb: SupabaseClient,
  acompId: string,
  formularioId: string,
  removerAbas: string[],
  versaoEsperada?: string,
): Promise<Resultado<null>> {
  try {
    await sb.chamar("formulario.trocar", {
      acompanhamento_id: acompId,
      formulario_id: formularioId,
      remover_abas: removerAbas,
      versao_id: versaoEsperada ?? null,
    });
    return { ok: true, valor: null };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, "Não consegui trocar o formulário. Tente de novo.") };
  }
}

/** Deixa marcados no atendimento exatamente os tipos de acompanhamento pedidos. Pode repetir. */
export async function definirTiposAcomp(sb: SupabaseClient, acomp: { id: string }, tipos: string[]): Promise<Resultado<null>> {
  try {
    await sb.chamar("tiposAcomp.definir", { acompanhamento_id: acomp.id, tipos });
    return { ok: true, valor: null };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, "Não consegui guardar os tipos de acompanhamento. Tente de novo.") };
  }
}

/** Tipos de acompanhamento marcados no atendimento (ids, em ordem). Lanca erro se a leitura falhar. */
export async function carregarTiposAcompDoAtendimento(sb: SupabaseClient, acompId: string): Promise<string[]> {
  const ls = await sb.chamar<string[]>("tiposAcomp.doAtendimento", { acompanhamento_id: acompId });
  return [...ls].sort();
}
