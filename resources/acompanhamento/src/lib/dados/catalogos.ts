// Catalogos de Configuracoes: tipos de atendimento (com duracao, alimentam o
// menu do cadastro) e tipos de acompanhamento (etiquetas para registrar e
// filtrar). So a equipe le e grava.
//
// O banco (09) recusa arquivar ou mudar a duracao do ULTIMO tipo ativo de uma
// duracao, e mudar a duracao de um tipo ja usado em atendimentos. Aqui so
// traduzimos para uma mensagem que a doutora entende.
// SaaS (ADR 0013): ler e gravar sao as acoes tiposAtendimento.* e tiposAcompanhamento.* da API
// (AC03a). O servidor confere as mesmas regras (nome repetido, ultimo ativo da duracao, tipo em
// uso) e recusa com as mesmas mensagens; a ordem vai numa acao so (ordem 1..n da lista mostrada).
import type { SupabaseClient } from "@supabase/supabase-js";
import { mover } from "@/lib/formularios/editor";
import { mensagemDaApi } from "./erro-api";
import type { Resultado } from "./paciente";

export type Duracao = "um_dia" | "periodo";
export const DURACOES: Duracao[] = ["um_dia", "periodo"];
export const ROTULOS_DURACAO: Record<Duracao, string> = { um_dia: "Um dia", periodo: "Com período" };

export type TipoAtendimento = { id: string; nome: string; duracao: Duracao; arquivado: boolean; ordem: number | null };
export type TipoAcompanhamento = { id: string; nome: string; arquivado: boolean; ordem: number | null };

const MSG_SALVAR = "Não consegui salvar. Tente de novo.";
export const MSG_EM_USO = "Este tipo já é usado em atendimentos e não pode mudar de duração. Crie um tipo novo.";
export const msgUltimo = (d: Duracao, acao: "arquivar" | "mudar") =>
  `Precisa haver ao menos um tipo ativo "${ROTULOS_DURACAO[d]}". Crie outro antes de ${acao} este.`;

function ordenar<T extends { nome: string; ordem: number | null }>(lista: T[]): T[] {
  return [...lista].sort((a, b) => (a.ordem ?? Infinity) - (b.ordem ?? Infinity) || a.nome.localeCompare(b.nome, "pt-BR"));
}

export function validarNomeCatalogo(nome: string): { ok: true; nome: string } | { ok: false; mensagem: string } {
  const limpo = nome.trim().replace(/\s+/g, " ");
  if (limpo.length < 2) return { ok: false, mensagem: "Dê um nome." };
  if (limpo.length > 80) return { ok: false, mensagem: "Nome muito longo (até 80 letras)." };
  return { ok: true, nome: limpo };
}

/** Chama a ação da API e devolve o Resultado da tela (recusa da API com a mensagem dela). */
async function gravar<T>(sb: SupabaseClient, acao: string, dados: Record<string, unknown>, valor: (r: Record<string, unknown>) => T): Promise<Resultado<T>> {
  try {
    const r = await sb.chamar<Record<string, unknown>>(acao, dados);
    return { ok: true, valor: valor(r ?? {}) };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, MSG_SALVAR) };
  }
}

// ---------- leitura ----------

export async function carregarTiposAtendimento(sb: SupabaseClient): Promise<TipoAtendimento[]> {
  try {
    const ls = await sb.chamar<Record<string, unknown>[]>("tiposAtendimento.carregar");
    return ordenar(
      ls.map((l) => ({
        id: String(l.id),
        nome: String(l.nome),
        duracao: l.duracao === "periodo" ? "periodo" : "um_dia",
        arquivado: Boolean(l.arquivado),
        ordem: (l.ordem as number | null) ?? null,
      })),
    );
  } catch {
    throw new Error("Não consegui carregar os tipos de atendimento.");
  }
}

export async function carregarTiposAcompanhamento(sb: SupabaseClient): Promise<TipoAcompanhamento[]> {
  try {
    const ls = await sb.chamar<Record<string, unknown>[]>("tiposAcompanhamento.carregar");
    return ordenar(ls.map((l) => ({ id: String(l.id), nome: String(l.nome), arquivado: Boolean(l.arquivado), ordem: (l.ordem as number | null) ?? null })));
  } catch {
    throw new Error("Não consegui carregar os tipos de acompanhamento.");
  }
}

// ---------- tipos de atendimento ----------

export async function criarTipoAtendimento(sb: SupabaseClient, nome: string, duracao: Duracao): Promise<Resultado<{ id: string }>> {
  const v = validarNomeCatalogo(nome);
  if (!v.ok) return v;
  return gravar(sb, "tiposAtendimento.criar", { nome: v.nome, duracao }, (r) => ({ id: String(r.id) }));
}

export async function renomearTipoAtendimento(sb: SupabaseClient, id: string, nome: string): Promise<Resultado<null>> {
  const v = validarNomeCatalogo(nome);
  if (!v.ok) return v;
  return gravar(sb, "tiposAtendimento.renomear", { id, nome: v.nome }, () => null);
}

export async function mudarDuracao(sb: SupabaseClient, id: string, duracao: Duracao): Promise<Resultado<null>> {
  return gravar(sb, "tiposAtendimento.mudarDuracao", { id, duracao }, () => null);
}

export async function arquivarTipoAtendimento(sb: SupabaseClient, id: string, arquivado: boolean): Promise<Resultado<null>> {
  return gravar(sb, "tiposAtendimento.arquivar", { id, arquivado }, () => null);
}

/**
 * Leva o item `de` para `para` e grava a ordem 1..n da lista mostrada.
 */
export async function moverTipoAtendimento(sb: SupabaseClient, lista: TipoAtendimento[], de: number, para: number): Promise<Resultado<null>> {
  const nova = mover(lista, de, para);
  return gravar(sb, "tiposAtendimento.ordenar", { ids: nova.map((t) => t.id) }, () => null);
}

// ---------- tipos de acompanhamento ----------

export async function criarTipoAcompanhamento(sb: SupabaseClient, nome: string): Promise<Resultado<{ id: string }>> {
  const v = validarNomeCatalogo(nome);
  if (!v.ok) return v;
  return gravar(sb, "tiposAcompanhamento.criar", { nome: v.nome }, (r) => ({ id: String(r.id) }));
}

export async function renomearTipoAcompanhamento(sb: SupabaseClient, id: string, nome: string): Promise<Resultado<null>> {
  const v = validarNomeCatalogo(nome);
  if (!v.ok) return v;
  return gravar(sb, "tiposAcompanhamento.renomear", { id, nome: v.nome }, () => null);
}

export async function arquivarTipoAcompanhamento(sb: SupabaseClient, id: string, arquivado: boolean): Promise<Resultado<null>> {
  return gravar(sb, "tiposAcompanhamento.arquivar", { id, arquivado }, () => null);
}
