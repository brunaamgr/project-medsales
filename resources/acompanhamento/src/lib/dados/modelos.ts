// Modelos de protocolo da clinica (so a equipe ve: nao ha politica de paciente).
// SaaS (ADR 0013): ler e gravar sao as acoes protocolos.* da API (AC03a); o servidor confere
// as mesmas regras (validarProtocolo) antes de gravar. As regras puras sao iguais a producao.
import type { SupabaseClient } from "@supabase/supabase-js";
import { normalizarHorario, paraModelo, type ItemEditavel, type ItemModelo } from "./consulta";
import { mensagemDaApi } from "./erro-api";
import type { Resultado } from "./paciente";

export const MSG_SUMIU = "Este protocolo não existe mais.";

export type Modelo = { id: string; nome: string; itens: unknown };

export function validarNomeModelo(nome: string): { ok: true; nome: string } | { ok: false; mensagem: string } {
  const limpo = nome.trim().replace(/\s+/g, " ");
  if (limpo.length < 2) return { ok: false, mensagem: "Dê um nome ao protocolo." };
  if (limpo.length > 80) return { ok: false, mensagem: "Nome muito longo (até 80 letras)." };
  return { ok: true, nome: limpo };
}

export type ErrosProtocolo = {
  nome?: string;
  itens?: string;
  porItem: Record<string, { titulo?: string; vezes?: string; horario?: string }>;
};

/** Nome obrigatorio (min 2), pelo menos um item, cada item com titulo e vezes_semana de 1 a 7. */
export function validarProtocolo(e: { nome: string; itens: ItemEditavel[] }):
  | { ok: true; nome: string }
  | { ok: false; erros: ErrosProtocolo } {
  const erros: ErrosProtocolo = { porItem: {} };
  const v = validarNomeModelo(e.nome);
  if (!v.ok) erros.nome = v.mensagem;
  if (e.itens.length === 0) erros.itens = "Inclua pelo menos um item no protocolo.";
  for (const i of e.itens) {
    const ei: { titulo?: string; vezes?: string; horario?: string } = {};
    if (!i.titulo.trim()) ei.titulo = "Escreva a conduta (a primeira linha é o nome).";
        if (!Number.isInteger(i.vezes_semana) || i.vezes_semana < 1 || i.vezes_semana > 7) ei.vezes = "Escolha de 1 a 7 vezes por semana.";
    if (i.horario && !normalizarHorario(i.horario)) ei.horario = "Horário inválido.";
    if (ei.titulo || ei.vezes || ei.horario) erros.porItem[i.chave] = ei;
  }
  if (erros.nome || erros.itens || Object.keys(erros.porItem).length) return { ok: false, erros };
  return { ok: true, nome: v.ok ? v.nome : "" };
}

function primeiroErro(e: ErrosProtocolo): string {
  return e.nome ?? e.itens ?? Object.values(e.porItem).map((x) => x.titulo ?? x.vezes ?? x.horario)[0] ?? "Confira os campos.";
}

export type ResultadoProtocolo = { ok: true; id: string } | { ok: false; erro: string };

const MSG_SALVAR = "Não consegui salvar o protocolo. Tente de novo.";

export async function criarProtocolo(sb: SupabaseClient, e: { nome: string; itens: ItemEditavel[] }): Promise<ResultadoProtocolo> {
  const v = validarProtocolo(e);
  if (!v.ok) return { ok: false, erro: primeiroErro(v.erros) };
  try {
    const { id } = await sb.chamar<{ id: string }>("protocolos.criar", { nome: v.nome, itens: paraModelo(e.itens) });
    return { ok: true, id };
  } catch (x) {
    return { ok: false, erro: mensagemDaApi(x, MSG_SALVAR) };
  }
}

export async function atualizarProtocolo(
  sb: SupabaseClient,
  id: string,
  e: { nome: string; itens: ItemEditavel[] },
): Promise<ResultadoProtocolo> {
  const v = validarProtocolo(e);
  if (!v.ok) return { ok: false, erro: primeiroErro(v.erros) };
  try {
    await sb.chamar("protocolos.atualizar", { id, nome: v.nome, itens: paraModelo(e.itens) });
    return { ok: true, id };
  } catch (x) {
    return { ok: false, erro: mensagemDaApi(x, MSG_SALVAR) };
  }
}

export function quantosItens(itens: unknown): number {
  return Array.isArray(itens) ? itens.length : 0;
}

export async function listarModelos(sb: SupabaseClient): Promise<Modelo[]> {
  const lista = await sb.chamar<Modelo[]>("protocolos.listar");
  return lista.sort((a, b) => a.nome.localeCompare(b.nome, "pt-BR"));
}

export async function salvarModelo(sb: SupabaseClient, nome: string, itens: ItemEditavel[] | ItemModelo[]): Promise<Resultado<null>> {
  const v = validarNomeModelo(nome);
  if (!v.ok) return { ok: false, mensagem: v.mensagem };
  if (itens.length === 0) return { ok: false, mensagem: "O protocolo precisa de pelo menos um item." };
  const conteudo = "chave" in itens[0] ? paraModelo(itens as ItemEditavel[]) : (itens as ItemModelo[]);
  try {
    await sb.chamar("protocolos.criar", { nome: v.nome, itens: conteudo });
    return { ok: true, valor: null };
  } catch (x) {
    return { ok: false, mensagem: mensagemDaApi(x, MSG_SALVAR) };
  }
}

export async function apagarModelo(sb: SupabaseClient, id: string): Promise<Resultado<null>> {
  try {
    await sb.chamar("protocolos.apagar", { id });
    return { ok: true, valor: null };
  } catch (x) {
    return { ok: false, mensagem: mensagemDaApi(x, "Não consegui apagar. Tente de novo.") };
  }
}
