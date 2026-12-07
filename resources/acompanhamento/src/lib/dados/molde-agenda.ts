// Molde da agenda: a "marca d'água" que sugere, atrás de cada horário vazio,
// que tipo de atendimento marcar ali (ex.: "Primeira consulta", "Retorno").
// Dois pedaços, nas tabelas nutri_molde_tipos e nutri_molde_faixas (SQL 31):
//   - TIPOS: nome + cor, criados pela clínica.
//   - FAIXAS: onde cada tipo vale (dia da semana + faixa de horário).
// A separação entre clínicas é do RLS; aqui também mandamos cliente_id.
// `tipoNoBloco` e as outras funções de cálculo são PURAS (testadas sem banco).
// SaaS (ADR 0013): tabelas ac_molde_*, lidas pela ação molde.carregar e gravadas pelas
// ações molde.* (AC03a, Configurações), que conferem tenant, permissão e as mesmas regras.
import type { SupabaseClient } from "@supabase/supabase-js";
import { mensagemDaApi } from "./erro-api";
import type { Resultado } from "./paciente";

export type TipoMolde = { id: string; nome: string; cor: string; ordem: number };
export type FaixaMolde = { id: string; diaSemana: number; horaInicio: string; horaFim: string; tipoId: string };
export type Molde = { tipos: TipoMolde[]; faixas: FaixaMolde[] };

/** Segunda a domingo, na ordem da grade (0 = segunda ... 6 = domingo). */
export const DIAS_SEMANA = ["Segunda", "Terça", "Quarta", "Quinta", "Sexta", "Sábado", "Domingo"] as const;
/** Rótulos curtos, na mesma ordem (para os chips de seleção de dias). */
export const DIAS_CURTOS = ["Seg", "Ter", "Qua", "Qui", "Sex", "Sáb", "Dom"] as const;

/** Cor usada quando um tipo vem sem cor (a cor da marca). */
export const COR_PADRAO = "#9b514c";

// ───────────────────────── cálculo (puro) ─────────────────────────

/** 'HH:MM' em minutos desde a meia-noite. Valor inválido vira 0. */
export function horaEmMinutos(h: string): number {
  const m = /^(\d{2}):(\d{2})$/.exec(h.trim());
  if (!m) return 0;
  return Number(m[1]) * 60 + Number(m[2]);
}

/** Dia da semana (0 = segunda ... 6 = domingo) de uma data 'YYYY-MM-DD'. Igual à grade da agenda. */
export function diaDaSemanaDaData(data: string): number {
  return (new Date(`${data}T12:00:00Z`).getUTCDay() + 6) % 7;
}

/** O tipo cujo molde cobre (dia da semana, minutos desde a meia-noite), ou null. Primeira faixa que casar. */
export function tipoNoBloco(molde: Molde, diaSemana: number, minutos: number): TipoMolde | null {
  const porId = new Map(molde.tipos.map((t) => [t.id, t]));
  for (const f of molde.faixas) {
    if (f.diaSemana !== diaSemana) continue;
    if (minutos >= horaEmMinutos(f.horaInicio) && minutos < horaEmMinutos(f.horaFim)) {
      const t = porId.get(f.tipoId);
      if (t) return t;
    }
  }
  return null;
}

/** Todos os tipos possíveis num bloco (dia + horário), sem repetir o mesmo tipo. Ordem das faixas. */
export function tiposNoBloco(molde: Molde, diaSemana: number, minutos: number): TipoMolde[] {
  const porId = new Map(molde.tipos.map((t) => [t.id, t]));
  const vistos = new Set<string>();
  const achados: TipoMolde[] = [];
  for (const f of molde.faixas) {
    if (f.diaSemana !== diaSemana) continue;
    if (minutos >= horaEmMinutos(f.horaInicio) && minutos < horaEmMinutos(f.horaFim)) {
      const t = porId.get(f.tipoId);
      if (t && !vistos.has(t.id)) {
        vistos.add(t.id);
        achados.push(t);
      }
    }
  }
  return achados;
}

/**
 * Quando o bloco tem vários tipos (as meninas escolhem qual marcar), alterna
 * qual aparece, para ficar coloridinho: o índice da linha (a cada 30 min) mais
 * o dia da semana formam um xadrez, alternando para baixo e para o lado.
 */
export function tipoIntercalado(tipos: TipoMolde[], diaSemana: number, minutos: number): TipoMolde | null {
  if (!tipos.length) return null;
  if (tipos.length === 1) return tipos[0];
  const linha = Math.floor(minutos / 30);
  return tipos[(linha + diaSemana) % tipos.length];
}

/** Tinta de fundo da célula (bem clara) para a cor do tipo. */
export function fundoDoTipo(cor: string): string {
  return `color-mix(in srgb, ${cor} 14%, transparent)`;
}

// ───────────────────────── validação (pura) ─────────────────────────

export function validarNomeTipo(nome: string): Resultado<string> {
  const limpo = nome.trim().replace(/\s+/g, " ");
  if (limpo.length < 2) return { ok: false, mensagem: "Dê um nome ao tipo." };
  if (limpo.length > 60) return { ok: false, mensagem: "Nome muito longo (até 60 letras)." };
  return { ok: true, valor: limpo };
}

export function validarCor(cor: string): Resultado<string> {
  const c = cor.trim().toLowerCase();
  if (!/^#[0-9a-f]{6}$/.test(c)) return { ok: false, mensagem: "Escolha uma cor." };
  return { ok: true, valor: c };
}

/** Confere início < fim e devolve os dois no formato 'HH:MM'. */
export function validarFaixaHoras(inicio: string, fim: string): Resultado<{ inicio: string; fim: string }> {
  const certo = (h: string) => /^\d{2}:\d{2}$/.test(h.trim());
  if (!certo(inicio) || !certo(fim)) return { ok: false, mensagem: "Informe o horário de início e de fim." };
  if (horaEmMinutos(inicio) >= horaEmMinutos(fim)) return { ok: false, mensagem: "O fim tem de ser depois do início." };
  return { ok: true, valor: { inicio: inicio.trim(), fim: fim.trim() } };
}

// ───────────────────────── leitura (banco) ─────────────────────────

type LinhaTipo = { id: string; nome: string | null; cor: string | null; ordem: number | null };
type LinhaFaixa = { id: string; dia_semana: number | null; hora_inicio: string | null; hora_fim: string | null; tipo_id: string | null };

/** Tipos e faixas do molde da clínica. Lista vazia quando ainda não há nada. */
export async function carregarMolde(sb: SupabaseClient): Promise<Molde> {
  const { tipos, faixas } = await sb.chamar<{ tipos: LinhaTipo[]; faixas: LinhaFaixa[] }>("molde.carregar");
  return {
    tipos: tipos.map((t) => ({ id: String(t.id), nome: String(t.nome ?? ""), cor: t.cor || COR_PADRAO, ordem: t.ordem ?? 0 })),
    faixas: faixas
      .filter((f) => f.dia_semana != null && f.hora_inicio && f.hora_fim && f.tipo_id)
      .map((f) => ({ id: String(f.id), diaSemana: Number(f.dia_semana), horaInicio: String(f.hora_inicio), horaFim: String(f.hora_fim), tipoId: String(f.tipo_id) })),
  };
}

// ───────────────────────── escrita (banco) ─────────────────────────

const MSG_SALVAR = "Não consegui salvar. Tente de novo.";

/** Chama a ação da API e devolve o Resultado da tela (recusa da API com a mensagem dela). */
async function gravar<T>(sb: SupabaseClient, acao: string, dados: Record<string, unknown>, valor: (r: Record<string, unknown>) => T): Promise<Resultado<T>> {
  try {
    const r = await sb.chamar<Record<string, unknown>>(acao, dados);
    return { ok: true, valor: valor(r ?? {}) };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, MSG_SALVAR) };
  }
}

export async function criarTipo(sb: SupabaseClient, nome: string, cor: string, ordem: number): Promise<Resultado<string>> {
  const n = validarNomeTipo(nome);
  if (!n.ok) return n;
  const c = validarCor(cor);
  if (!c.ok) return c;
  return gravar(sb, "molde.criarTipo", { nome: n.valor, cor: c.valor, ordem }, (r) => String(r.id));
}

export async function editarTipo(sb: SupabaseClient, id: string, nome: string, cor: string): Promise<Resultado<null>> {
  const n = validarNomeTipo(nome);
  if (!n.ok) return n;
  const c = validarCor(cor);
  if (!c.ok) return c;
  return gravar(sb, "molde.editarTipo", { id, nome: n.valor, cor: c.valor }, () => null);
}

/** Apaga o tipo; as faixas que o usavam somem junto (cascade no banco). */
export async function apagarTipo(sb: SupabaseClient, id: string): Promise<Resultado<null>> {
  return gravar(sb, "molde.apagarTipo", { id }, () => null);
}

/** Cria a MESMA faixa (horário + tipo) para vários dias da semana de uma vez. */
export async function criarFaixas(
  sb: SupabaseClient,
  entrada: { diasSemana: number[]; horaInicio: string; horaFim: string; tipoId: string },
): Promise<Resultado<number>> {
  const h = validarFaixaHoras(entrada.horaInicio, entrada.horaFim);
  if (!h.ok) return h;
  const dias = [...new Set(entrada.diasSemana)].filter((d) => d >= 0 && d <= 6);
  if (!dias.length) return { ok: false, mensagem: "Escolha pelo menos um dia." };
  if (!entrada.tipoId) return { ok: false, mensagem: "Escolha o tipo." };
  return gravar(sb, "molde.criarFaixas", { diasSemana: dias, horaInicio: h.valor.inicio, horaFim: h.valor.fim, tipoId: entrada.tipoId }, () => dias.length);
}

/** Edita UMA faixa (dia, horário e tipo), sem mexer em outras. "Só este dia". */
export async function editarFaixa(
  sb: SupabaseClient,
  id: string,
  entrada: { diaSemana: number; horaInicio: string; horaFim: string; tipoId: string },
): Promise<Resultado<null>> {
  const h = validarFaixaHoras(entrada.horaInicio, entrada.horaFim);
  if (!h.ok) return h;
  if (!(entrada.diaSemana >= 0 && entrada.diaSemana <= 6)) return { ok: false, mensagem: "Escolha o dia." };
  if (!entrada.tipoId) return { ok: false, mensagem: "Escolha o tipo." };
  return gravar(sb, "molde.editarFaixa", { id, diaSemana: entrada.diaSemana, horaInicio: h.valor.inicio, horaFim: h.valor.fim, tipoId: entrada.tipoId }, () => null);
}

/**
 * Muda o horário e o tipo de VÁRIAS faixas de uma vez, cada uma no seu próprio dia.
 * É o "mudar em todos os dias com esse horário": não mexe no dia de nenhuma.
 */
export async function editarHorarioEmDias(
  sb: SupabaseClient,
  ids: string[],
  entrada: { horaInicio: string; horaFim: string; tipoId: string },
): Promise<Resultado<number>> {
  const h = validarFaixaHoras(entrada.horaInicio, entrada.horaFim);
  if (!h.ok) return h;
  if (!entrada.tipoId) return { ok: false, mensagem: "Escolha o tipo." };
  const alvos = [...new Set(ids)].filter(Boolean);
  if (!alvos.length) return { ok: false, mensagem: "Nenhuma faixa para mudar." };
  for (const id of alvos) {
    const r = await gravar(sb, "molde.editarHorario", { id, horaInicio: h.valor.inicio, horaFim: h.valor.fim, tipoId: entrada.tipoId }, () => null);
    if (!r.ok) return r;
  }
  return { ok: true, valor: alvos.length };
}

export async function apagarFaixa(sb: SupabaseClient, id: string): Promise<Resultado<null>> {
  return gravar(sb, "molde.apagarFaixa", { id }, () => null);
}

/**
 * Salva um horário "nos dias certos": recebe o grupo atual (as faixas desse
 * mesmo horário, uma por dia) e os dias desejados. Atualiza os dias que ficam,
 * cria faixa para os dias novos e apaga os dias que saíram. É o editar com
 * vários dias, igual ao criar.
 * SaaS: uma só ação (molde.salvarFaixaEmDias), numa transação: ou muda tudo ou nada.
 */
export async function salvarFaixaEmDias(
  sb: SupabaseClient,
  grupo: { id: string; diaSemana: number }[],
  entrada: { dias: number[]; horaInicio: string; horaFim: string; tipoId: string },
): Promise<Resultado<null>> {
  const h = validarFaixaHoras(entrada.horaInicio, entrada.horaFim);
  if (!h.ok) return h;
  if (!entrada.tipoId) return { ok: false, mensagem: "Escolha o tipo." };
  const dias = [...new Set(entrada.dias)].filter((d) => d >= 0 && d <= 6);
  if (!dias.length) return { ok: false, mensagem: "Escolha pelo menos um dia." };
  return gravar(
    sb,
    "molde.salvarFaixaEmDias",
    { grupo: grupo.map((g) => g.id), dias, horaInicio: h.valor.inicio, horaFim: h.valor.fim, tipoId: entrada.tipoId },
    () => null,
  );
}
