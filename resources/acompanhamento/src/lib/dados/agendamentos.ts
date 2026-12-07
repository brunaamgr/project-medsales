// Proximas consultas e tecnologias (SQL 10), por atendimento. A equipe cria,
// muda e marca "feito"; a paciente le as dela no app (data, profissional e
// descricao). SaaS (ADR 0013): o AC02b traz as regras puras (iguais a producao); criar vai
// junto com o novo atendimento (acao novoAtendimento.executar). Ler e mudar pela ficha: AC04.
import { dataValida } from "./paciente";

export const LIMITE_PROFISSIONAL = 120;
export const LIMITE_DESCRICAO = 500;

export type TipoAgendamento = "consulta" | "tecnologia";
export type Agendamento = {
  id: string;
  acompanhamento_id: string;
  tipo: TipoAgendamento;
  profissional: string | null;
  descricao: string | null;
  data_prevista: string | null;
  feito: boolean;
  ordem: number | null;
};

export type EntradaAgendamento = { tipo: TipoAgendamento; profissional: string; descricao: string; data: string };
export type ErrosAgendamento = Partial<Record<"profissional" | "descricao" | "data", string>>;
export type CamposAgendamento = Pick<Agendamento, "tipo" | "profissional" | "descricao" | "data_prevista">;

export function entradaAgendamento(tipo: TipoAgendamento = "consulta"): EntradaAgendamento {
  return { tipo, profissional: "", descricao: "", data: "" };
}

export function entradaDoAgendamento(a: Agendamento): EntradaAgendamento {
  return { tipo: a.tipo, profissional: a.profissional ?? "", descricao: a.descricao ?? "", data: a.data_prevista ?? "" };
}

/** Mesmas regras da pagina do novo atendimento: consulta pede o profissional; tecnologia, o nome dela. */
export function validarAgendamento(e: EntradaAgendamento): { ok: true; campos: CamposAgendamento } | { ok: false; erros: ErrosAgendamento } {
  const erros: ErrosAgendamento = {};
  const profissional = e.profissional.trim();
  const descricao = e.descricao.trim();
  const data = e.data.trim();
  if (e.tipo === "consulta" && !profissional) erros.profissional = "Diga com quem é a consulta.";
  if (e.tipo === "tecnologia" && !descricao) erros.descricao = "Diga qual é a tecnologia.";
  if (profissional.length > LIMITE_PROFISSIONAL) erros.profissional = `Use até ${LIMITE_PROFISSIONAL} letras.`;
  if (descricao.length > LIMITE_DESCRICAO) erros.descricao = `Use até ${LIMITE_DESCRICAO} letras.`;
  if (data && !dataValida(data)) erros.data = "Data inválida.";
  if (Object.keys(erros).length) return { ok: false, erros };
  return { ok: true, campos: { tipo: e.tipo, profissional: profissional || null, descricao: descricao || null, data_prevista: data || null } };
}

/** Pendentes primeiro (pela data, sem data no fim), depois os feitos (o mais recente primeiro). */
export function ordenarAgendamentos(lista: Agendamento[]): Agendamento[] {
  const data = (a: Agendamento) => a.data_prevista ?? "9999-12-31";
  return [...lista].sort((a, b) => {
    if (a.feito !== b.feito) return a.feito ? 1 : -1;
    const d = a.feito ? (data(a) < data(b) ? 1 : data(a) > data(b) ? -1 : 0) : data(a) < data(b) ? -1 : data(a) > data(b) ? 1 : 0;
    return d || (a.ordem ?? 0) - (b.ordem ?? 0) || (a.id < b.id ? -1 : 1);
  });
}
