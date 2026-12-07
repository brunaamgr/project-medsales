// Agenda da tela Inicio: os agendamentos que o Painel Operacional grava em
// public.consultas (tabela compartilhada entre clinicas). Aqui so se le.
// `montarAgenda` e `gradeDaAgenda` sao puras (testadas); `carregarAgenda` e
// a ida ao banco, sempre filtrando a clinica alem da RLS.
// SaaS (ADR 0013): a agenda e a da Operacao copiada (op_consultas e op_pacientes),
// lida pela acao agenda.carregar no tenant da sessao.
import type { SupabaseClient } from "@supabase/supabase-js";
import { segundaDaSemana, somarDias } from "@/lib/nutri/datas";
import { normalizarHorario } from "./consulta";

/** Linha de public.consultas como vem do banco (horario so existe depois do SQL 12). */
export type AgendamentoBruto = {
  id: string;
  data_consulta: string | null;
  horario?: string | null;
  /** Termino (so existe depois do SQL 13). */
  horario_fim?: string | null;
  paciente: string | null;
  paciente_codigo: string | null;
  status: string | null;
  tipo_atendimento: string | null;
  tipo_consulta: string | null;
};
export type PacienteAgenda = { id: string; nome: string; email: string | null };
/** Linha do cadastro do Painel Operacional (so leitura: o codigo P#### e o e-mail). */
export type CadastroAgenda = { codigo: string; email: string | null };

/** Para onde o clique leva: a ficha da paciente ou o cadastro com o nome ja preenchido. */
export type VinculoAgenda = { tipo: "ficha"; paciente_id: string } | { tipo: "cadastrar"; nome: string };

export type ItemAgenda = {
  id: string;
  data: string;
  /** 'HH:MM' ou null (agendamento sem horario: vai para a faixa "Sem horario"). */
  horario: string | null;
  /** 'HH:MM' do termino, ou null (sem termino ou antes do SQL 13). */
  fim: string | null;
  nome: string;
  /** Tipo de agendamento (Consulta, Acompanhamento...), quando houver. */
  tipo: string | null;
  /** Tipo de atendimento (ex.: "Consulta clínica", "Procedimento: Ledterapia"), para separar procedimentos. */
  tipoAtendimento: string | null;
  status: string;
  /** Faltou, finalizada, realizada ou reagendamento: aparece, mas marcada. */
  encerrado: boolean;
  vinculo: VinculoAgenda;
};

export type SituacaoAgenda = "oculto" | "encerrado" | "aberto";

/** Cancelada nao aparece; faltou, finalizada, realizada e reagendamento aparecem marcadas. */
export function situacaoDoStatus(status: string | null | undefined): SituacaoAgenda {
  const s = normalizarNome(status ?? "");
  // Cancelada, reagendada ou remarcada sai da agenda (o horario novo e outra linha).
  if (/^cancel|reagend|remarc/.test(s)) return "oculto";
  if (/faltou|finaliz|realizad/.test(s)) return "encerrado";
  return "aberto";
}

/** Minusculo, sem acento e sem espacos sobrando (para comparar nomes). */
export function normalizarNome(t: string): string {
  return t
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase()
    .replace(/\s+/g, " ")
    .trim();
}

const normalizarEmail = (e: string | null | undefined) => (e ?? "").trim().toLowerCase();

export function montarAgenda(linhas: AgendamentoBruto[], pacientes: PacienteAgenda[], cadastros: CadastroAgenda[]): ItemAgenda[] {
  const emailDoCodigo = new Map<string, string>();
  for (const c of cadastros) {
    const e = normalizarEmail(c.email);
    if (c.codigo && e) emailDoCodigo.set(c.codigo, e);
  }
  const pacienteDoEmail = new Map<string, string>();
  const pacientesDoNome = new Map<string, string[]>();
  for (const p of pacientes) {
    const e = normalizarEmail(p.email);
    if (e) pacienteDoEmail.set(e, p.id);
    const n = normalizarNome(p.nome);
    pacientesDoNome.set(n, [...(pacientesDoNome.get(n) ?? []), p.id]);
  }

  function vincular(nome: string, codigo: string | null): VinculoAgenda {
    const email = codigo ? emailDoCodigo.get(codigo) : undefined;
    const porEmail = email ? pacienteDoEmail.get(email) : undefined;
    if (porEmail) return { tipo: "ficha", paciente_id: porEmail };
    const porNome = nome ? (pacientesDoNome.get(normalizarNome(nome)) ?? []) : [];
    if (porNome.length === 1) return { tipo: "ficha", paciente_id: porNome[0] };
    return { tipo: "cadastrar", nome };
  }

  const itens: ItemAgenda[] = [];
  for (const l of linhas) {
    if (!l.data_consulta) continue;
    const situacao = situacaoDoStatus(l.status);
    if (situacao === "oculto") continue;
    const nome = (l.paciente ?? "").trim();
    itens.push({
      id: l.id,
      data: l.data_consulta.slice(0, 10),
      horario: normalizarHorario(l.horario) || null,
      fim: (l.horario && normalizarHorario(l.horario_fim)) || null,
      nome: nome || "Paciente sem nome",
      tipo: (l.tipo_consulta ?? "").trim() || null,
      tipoAtendimento: (l.tipo_atendimento ?? "").trim() || null,
      status: (l.status ?? "").trim(),
      encerrado: situacao === "encerrado",
      vinculo: vincular(nome, l.paciente_codigo),
    });
  }
  return itens.sort(
    (a, b) =>
      a.data.localeCompare(b.data) ||
      (a.horario ?? "").localeCompare(b.horario ?? "") ||
      a.nome.localeCompare(b.nome, "pt-BR"),
  );
}

/** Conta, para os itens dados, quantas consultas e quantos de cada procedimento. */
export function resumoDaAgenda(itens: ItemAgenda[]): { consultas: number; procedimentos: { nome: string; qtd: number }[] } {
  let consultas = 0;
  const proc = new Map<string, number>();
  for (const i of itens) {
    const m = (i.tipoAtendimento ?? "").match(/^Procedimento:\s*(.+)$/i);
    if (m) {
      const nome = m[1].trim();
      proc.set(nome, (proc.get(nome) ?? 0) + 1);
    } else {
      consultas += 1;
    }
  }
  const procedimentos = [...proc.entries()]
    .map(([nome, qtd]) => ({ nome, qtd }))
    .sort((a, b) => b.qtd - a.qtd || a.nome.localeCompare(b.nome, "pt-BR"));
  return { consultas, procedimentos };
}

/** Segunda a domingo da semana do dia. */
export function diasDaSemana(dia: string): string[] {
  const seg = segundaDaSemana(dia);
  return Array.from({ length: 7 }, (_, i) => somarDias(seg, i));
}

/** O que se le do banco: sempre a semana inteira do dia em foco (serve as duas visoes). */
export function faixaDaAgenda(foco: string): { de: string; ate: string } {
  const dias = diasDaSemana(foco);
  return { de: dias[0], ate: dias[6] };
}

const PRIMEIRA_HORA = 8;
const ULTIMA_HORA = 18;

/** Tamanho de cada bloco da grade, em minutos. */
export const BLOCO_MINUTOS = 30;

/** 'HH:MM' em minutos desde a meia-noite. */
export function emMinutos(h: string): number {
  return Number(h.slice(0, 2)) * 60 + Number(h.slice(3, 5));
}

/** Minutos desde a meia-noite em 'HH:MM' (passa de 23:59 fica em 23:59). */
export function deMinutos(m: number): string {
  const t = Math.min(Math.max(0, m), 23 * 60 + 59);
  return `${String(Math.floor(t / 60)).padStart(2, "0")}:${String(t % 60).padStart(2, "0")}`;
}

export type GradeAgenda = {
  /** Inicio de cada bloco, em minutos desde a meia-noite (de 30 em 30). */
  blocos: number[];
  semHorario: Map<string, ItemAgenda[]>;
  temSemHorario: boolean;
  celula: (dia: string, bloco: number) => ItemAgenda[];
};

/** Blocos de 30 minutos (8h a 18h30, esticando para caber todos) e a faixa "Sem horario" de cada dia. */
export function gradeDaAgenda(itens: ItemAgenda[], dias: string[]): GradeAgenda {
  const visiveis = new Set(dias);
  const porCelula = new Map<string, ItemAgenda[]>();
  const semHorario = new Map<string, ItemAgenda[]>(dias.map((d) => [d, []]));
  let min = PRIMEIRA_HORA * 60;
  let max = ULTIMA_HORA * 60 + BLOCO_MINUTOS;
  for (const i of itens) {
    if (!visiveis.has(i.data)) continue;
    if (!i.horario) {
      semHorario.get(i.data)!.push(i);
      continue;
    }
    const b = Math.floor(emMinutos(i.horario) / BLOCO_MINUTOS) * BLOCO_MINUTOS;
    min = Math.min(min, b);
    max = Math.max(max, b);
    const k = `${i.data} ${b}`;
    porCelula.set(k, [...(porCelula.get(k) ?? []), i]);
  }
  return {
    blocos: Array.from({ length: (max - min) / BLOCO_MINUTOS + 1 }, (_, i) => min + i * BLOCO_MINUTOS),
    semHorario,
    temSemHorario: [...semHorario.values()].some((l) => l.length > 0),
    celula: (dia, bloco) => porCelula.get(`${dia} ${bloco}`) ?? [],
  };
}

/** Agendamentos da clinica entre `de` e `ate` (inclusive), ja ligados as pacientes do acompanhamento. */
export async function carregarAgenda(sb: SupabaseClient, de: string, ate: string): Promise<ItemAgenda[]> {
  // Legado: consultas da clinica no periodo, as pacientes do acompanhamento (nao arquivadas) e,
  // pelos codigos P####, o e-mail do cadastro do Painel Operacional. Aqui as tres vem da API.
  const { linhas, pacientes, cadastros } = await sb.chamar<{
    linhas: AgendamentoBruto[];
    pacientes: PacienteAgenda[];
    cadastros: CadastroAgenda[];
  }>("agenda.carregar", { de, ate });
  return montarAgenda(linhas, pacientes, cadastros);
}
