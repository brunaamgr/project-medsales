// Agenda da paciente no Painel Operacional, lida pela ficha (secao Agenda). No legado, a tabela
// compartilhada public.consultas, com o P#### do cadastro do Operacional.
// SaaS (ADR 0013): o AC04a traz a leitura pela acao ficha.horarios (o servidor acha o P#### pelo
// e-mail e pelo nome da ficha, com as mesmas regras, e devolve as linhas dela e as sem codigo com
// o mesmo nome); a montagem da lista continua aqui, igual a de producao. Agendar direto da ficha
// usa a janela do Novo agendamento do Operacional (JanelaAgendar).
import type { SupabaseClient } from "@supabase/supabase-js";
import { normalizarNome, situacaoDoStatus } from "./agenda";
import { normalizarHorario } from "./consulta";

/** A paciente do acompanhamento como ela aparece no cadastro do Operacional. */
export type PacienteAgendar = { nome: string; email: string | null };

export type HorarioMarcado = {
  id: string;
  data: string;
  /** 'HH:MM' ou null (agendamento sem horario). */
  horario: string | null;
  /** 'HH:MM' do termino, ou null. */
  fim: string | null;
  /** Tipo de atendimento (Consulta clinica, Retorno...) ou, sem ele, o tipo de agendamento. */
  tipo: string | null;
  status: string;
};

type CadastroBruto = { codigo: string | null; nome: string | null; email: string | null };
type HorarioBruto = {
  id: string;
  data_consulta: string | null;
  horario?: string | null;
  horario_fim?: string | null;
  paciente: string | null;
  paciente_codigo: string | null;
  status: string | null;
  tipo_atendimento: string | null;
  tipo_consulta: string | null;
};

const normalizarEmail = (e: string | null | undefined) => (e ?? "").trim().toLowerCase();

/**
 * P#### da paciente no cadastro do Operacional: primeiro pelo e-mail (sem
 * caixa e sem espacos); sem e-mail que bata, pelo nome normalizado quando ha
 * um cadastro so. Dois cadastros possiveis e nada que desempate: null.
 * SaaS: o servidor faz a mesma conta (ficha.horarios); fica aqui igual a de producao.
 */
export function codigoDoCadastroEm(cadastros: CadastroBruto[], p: PacienteAgendar): string | null {
  const comCodigo = cadastros.filter((c) => (c.codigo ?? "").trim());
  const unico = (lista: CadastroBruto[]) => {
    const codigos = [...new Set(lista.map((c) => c.codigo!.trim()))];
    return codigos.length === 1 ? codigos[0] : null;
  };
  const nome = normalizarNome(p.nome);
  const email = normalizarEmail(p.email);
  if (email) {
    const porEmail = comCodigo.filter((c) => normalizarEmail(c.email) === email);
    if (porEmail.length) return unico(porEmail) ?? unico(porEmail.filter((c) => normalizarNome(c.nome ?? "") === nome));
  }
  return nome ? unico(comCodigo.filter((c) => normalizarNome(c.nome ?? "") === nome)) : null;
}

/** Monta a lista (com `hoje` vazio, todas as datas): sem canceladas, sem as de outra paciente (linhas sem codigo vao pelo nome), em ordem de data e horario. */
export function montarHorarios(linhas: HorarioBruto[], nome: string, hoje: string): HorarioMarcado[] {
  const alvo = normalizarNome(nome);
  const vistos = new Set<string>();
  const itens: HorarioMarcado[] = [];
  for (const l of linhas) {
    if (vistos.has(l.id) || !l.data_consulta || (hoje && l.data_consulta.slice(0, 10) < hoje)) continue;
    if (!l.paciente_codigo && normalizarNome(l.paciente ?? "") !== alvo) continue;
    if (situacaoDoStatus(l.status) === "oculto") continue;
    vistos.add(l.id);
    itens.push({
      id: l.id,
      data: l.data_consulta.slice(0, 10),
      horario: normalizarHorario(l.horario) || null,
      fim: (l.horario && normalizarHorario(l.horario_fim)) || null,
      tipo: (l.tipo_atendimento ?? "").trim() || (l.tipo_consulta ?? "").trim() || null,
      status: (l.status ?? "").trim(),
    });
  }
  return itens.sort((a, b) => a.data.localeCompare(b.data) || (a.horario ?? "99").localeCompare(b.horario ?? "99") || a.id.localeCompare(b.id));
}

/**
 * Todos os horarios da paciente na agenda do Operacional (passados e futuros): a secao Agenda da
 * ficha. SaaS: o nome e o e-mail usados para achar as linhas sao os da ficha no servidor.
 */
export async function carregarHorariosDaPaciente(sb: SupabaseClient, p: PacienteAgendar & { id: string }): Promise<HorarioMarcado[]> {
  const linhas = await sb.chamar<HorarioBruto[]>("ficha.horarios", { paciente_id: p.id });
  return montarHorarios(linhas, p.nome, "");
}
