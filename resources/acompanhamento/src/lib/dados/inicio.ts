// Dados da tela inicial. `montarInicio` e pura (testada); `carregarInicio` e so a
// ida ao banco: uma consulta por tabela, filtrada pelo RLS (a trava mora no banco).
// SaaS (ADR 0013): as leituras sao a acao inicio.carregar da API (tenant da sessao).
import type { SupabaseClient } from "@supabase/supabase-js";
import {
  calcularAdesao,
  diasSemRegistro,
  estaSemCheckin,
  limiteSemCheckin,
  marcasDeCheckin,
  marcasDoPlano,
  piorCategoria,
  type Frequencia,
  type ItemAdesao,
} from "@/lib/nutri/adesao";
import { hojeSP, mesDoAcompanhamento, somarDias } from "@/lib/nutri/datas";
import { exameParaAnalisar } from "@/lib/nutri/exames";
import { passosVencidos, proximoRetorno } from "@/lib/nutri/prazos";
import { atendimentoAtual, type Modalidade } from "./paciente";
import { marcasAntigasDosPrazos } from "./prazos";
import type { Categoria, ProximoPasso } from "@/lib/nutri/tipos";

export type PacienteBase = { id: string; nome: string; whatsapp: string | null; arquivada: boolean };
/** Atendimento (consulta ou acompanhamento). Sem modalidade conta como acompanhamento. */
export type AcompBase = { id: string; paciente_id: string; inicio: string; fim: string; status: string; modalidade?: Modalidade };
export type ExameBase = {
  id: string;
  paciente_id: string;
  titulo: string | null;
  tipo: string;
  status: "lendo" | "lido" | "falha" | "analisado";
  criado_em: string;
};
/**
 * Dias sem marcar nada para a paciente entrar em "Sem check-in" quando o
 * plano tem item diario (fixo). So semanal: 14 (ver limiteSemCheckin).
 */
export const DIAS_SEM_CHECKIN = 7;

/** Item do plano (09) de um atendimento. */
export type ItemPlanoBase = {
  id: string;
  paciente_id: string;
  acompanhamento_id: string;
  tipo: "rotina" | "aba";
  aba_id: string | null;
  categoria: Categoria | null;
  /** Nome da conduta (só rotina; aba usa aba_id). Pode não vir carregado em todas as consultas. */
  titulo?: string | null;
  frequencia: Frequencia;
  vezes_semana: number | null;
  ativo: boolean;
  /** Tempo de uso (texto); com "N dias" a rotina acaba N dias depois da primeira marcacao. */
  duracao?: string | null;
  /**
   * Planos (19): de quando ate quando a rotina valeu (ate exclusivo; null = segue valendo).
   * Rotina de um plano ja fechado chega inativa, mas conta no calendario e no check-in do periodo dela.
   */
  vale?: { desde: string; ate: string | null };
};
/** Marcacao de rotina do plano. registrado_em: quando ela marcou (do banco). */
export type RegistroBase = { paciente_id: string; item_id: string; periodo: string; feito: boolean; registrado_em?: string | null };
/** Resposta de aba, ja com o atendimento (pela foto do formulario). */
export type RespostaBase = { paciente_id: string; acompanhamento_id: string; aba_id: string; periodo: string; enviada_em?: string | null };

export type DadosInicio = {
  pacientes: PacienteBase[];
  acompanhamentos: AcompBase[];
  /** Plano (09): rotinas e abas de cada atendimento. */
  itens: ItemPlanoBase[];
  registros: RegistroBase[];
  respostas?: RespostaBase[];
  exames: ExameBase[];
  passos: ProximoPasso[];
  /** Tipos de acompanhamento marcados em cada atendimento (09). */
  tiposAcomp?: { acompanhamento_id: string; tipo_id: string }[];
  /** Catalogo de tipos de acompanhamento (para o filtro; so os ativos aparecem). */
  catalogoTiposAcomp?: { id: string; nome: string; arquivado: boolean }[];
};

export type LinhaExame = {
  id: string;
  paciente_id: string;
  nome: string;
  titulo: string | null;
  tipo: string;
  status: "lendo" | "lido" | "falha";
  criado_em: string;
};

export type LinhaPaciente = {
  paciente_id: string;
  nome: string;
  whatsapp: string | null;
  adesao: number | null;
  /** true quando a paciente entra no quadro "Sem check-in". */
  semCheckin: boolean;
  /** true quando nunca marcou nada (ja contando a janela lida). */
  nuncaMarcou: boolean;
  diasSemRegistro: number;
  piorCategoria: Categoria | null;
  /** null quando a paciente nao tem acompanhamento ativo. */
  mes: { atual: number; total: number } | null;
  semAcompanhamento: boolean;
  /** Preenchido (com o tamanho da janela) quando nao ha registro na janela lida e o numero exato seria exagerado. */
  semRegistroHaMaisDe: number | null;
  proximoRetorno: string | null;
  /** Selo do atendimento atual (ver atendimentoAtual); null sem atendimento ativo. */
  modalidade: Modalidade | null;
  /** Dia da consulta quando o atendimento atual e uma consulta. */
  dataConsulta: string | null;
  /** Tipos de acompanhamento marcados no atendimento atual (ids, em ordem). */
  tiposAcomp: string[];
};

export type LinhaPrazo = {
  passo_id: string;
  paciente_id: string;
  nome: string;
  descricao: string | undefined;
  prazo: string;
  tipo: ProximoPasso["tipo"];
};

export type Inicio = {
  examesParaAnalisar: LinhaExame[];
  semCheckin: LinhaPaciente[];
  todas: LinhaPaciente[];
  prazosVencidos: LinhaPrazo[];
  /** Opcoes do filtro por tipo de acompanhamento (so os ativos). */
  tiposAcomp: { id: string; nome: string }[];
};

function agrupar<T extends { paciente_id?: string }>(lista: T[]): Map<string, T[]> {
  const m = new Map<string, T[]>();
  for (const x of lista) {
    if (!x.paciente_id) continue;
    const l = m.get(x.paciente_id);
    if (l) l.push(x);
    else m.set(x.paciente_id, [x]);
  }
  return m;
}

export function montarInicio(dados: DadosInicio, hoje: string, janelaDias?: number): Inicio {
  const visiveis = dados.pacientes.filter((p) => !p.arquivada);
  const porId = new Map(visiveis.map((p) => [p.id, p]));

  const itensPorAtend = new Map<string, ItemPlanoBase[]>();
  for (const i of dados.itens) itensPorAtend.set(i.acompanhamento_id, [...(itensPorAtend.get(i.acompanhamento_id) ?? []), i]);
  const registros = agrupar(dados.registros);
  const respostas = agrupar(dados.respostas ?? []);
  const passos = agrupar(dados.passos);

  // Acompanhamento vigente de cada paciente (o de inicio mais recente). Consulta nunca e
  // vigente: fica fora do "Sem check-in", da adesao e do mes. A adesao e o "Sem check-in"
  // contam o plano DESTE atendimento (rotinas e abas), cada item no seu ritmo.
  const vigente = new Map<string, AcompBase>();
  const atendimentos = agrupar(dados.acompanhamentos);
  for (const a of dados.acompanhamentos) {
    if (a.modalidade === "consulta" || a.status !== "ativo" || hoje < a.inicio || hoje > a.fim) continue;
    const atual = vigente.get(a.paciente_id);
    if (!atual || a.inicio > atual.inicio) vigente.set(a.paciente_id, a);
  }

  const todas: LinhaPaciente[] = [];
  for (const p of visiveis) {
    const a = vigente.get(p.id);
    const retorno = proximoRetorno(passos.get(p.id) ?? [], hoje)?.prazo ?? null;
    const atual = atendimentoAtual(
      (atendimentos.get(p.id) ?? []).map((x) => ({ ...x, modalidade: x.modalidade ?? "acompanhamento" })),
      hoje,
    );
    const modalidade: Modalidade | null = atual?.modalidade ?? null;
    const dataConsulta = atual?.modalidade === "consulta" ? atual.inicio : null;
    const tiposAcomp = atual ? (dados.tiposAcomp ?? []).filter((t) => t.acompanhamento_id === atual.id).map((t) => t.tipo_id).sort() : [];
    if (!a) {
      todas.push({
        paciente_id: p.id,
        nome: p.nome,
        whatsapp: p.whatsapp,
        adesao: null,
        semCheckin: false,
        nuncaMarcou: false,
        diasSemRegistro: 0,
        piorCategoria: null,
        mes: null,
        semAcompanhamento: true,
        semRegistroHaMaisDe: null,
        proximoRetorno: retorno,
        modalidade,
        dataConsulta,
        tiposAcomp,
      });
      continue;
    }
    const its: ItemAdesao[] = (itensPorAtend.get(a.id) ?? []).map((i) => ({
      id: i.id,
      tipo: i.tipo,
      abaId: i.aba_id,
      categoria: i.categoria,
      frequencia: i.frequencia,
      vezesSemana: i.vezes_semana,
      ativo: i.ativo,
      duracao: i.duracao,
    }));
    const ids = new Set(its.map((i) => i.id));
    const marcas = marcasDoPlano(
      its,
      (registros.get(p.id) ?? []).filter((r) => ids.has(r.item_id)),
      (respostas.get(p.id) ?? []).filter((r) => r.acompanhamento_id === a.id),
    );
    const adesao = calcularAdesao(its, marcas, hoje, a.inicio);
    // "Quando acontecer" fica fora do Sem check-in (igual a ficha): so o plano cobrado e atividade.
    const atividade = marcasDeCheckin(its, marcas);
    const dias = diasSemRegistro(atividade, hoje, a.inicio);
    const nenhum = !atividade.some((m) => (m.quando ?? m.periodo) <= hoje);
    const grande = janelaDias !== undefined && nenhum && dias > janelaDias;
    todas.push({
      paciente_id: p.id,
      nome: p.nome,
      whatsapp: p.whatsapp,
      adesao,
      semCheckin: estaSemCheckin(dias, limiteSemCheckin(its, marcas, hoje)),
      nuncaMarcou: nenhum && !grande,
      diasSemRegistro: dias,
      piorCategoria: piorCategoria(its, marcas, hoje, a.inicio),
      mes: mesDoAcompanhamento(a.inicio, a.fim, hoje),
      semAcompanhamento: false,
      semRegistroHaMaisDe: grande ? janelaDias : null,
      proximoRetorno: retorno,
      modalidade,
      dataConsulta,
      tiposAcomp,
    });
  }
  // Com acompanhamento ativo primeiro; sem acompanhamento no fim. Ordem alfabetica em cada grupo.
  todas.sort(
    (x, y) =>
      Number(x.semAcompanhamento) - Number(y.semAcompanhamento) || x.nome.localeCompare(y.nome, "pt-BR"),
  );

  const semCheckin = todas.filter((l) => l.semCheckin).sort((x, y) => y.diasSemRegistro - x.diasSemRegistro);

  const examesParaAnalisar: LinhaExame[] = [];
  for (const e of dados.exames) {
    const p = porId.get(e.paciente_id);
    if (!p || !exameParaAnalisar(e)) continue;
    examesParaAnalisar.push({
      id: e.id,
      paciente_id: e.paciente_id,
      nome: p.nome,
      titulo: e.titulo,
      tipo: e.tipo,
      status: e.status as LinhaExame["status"],
      criado_em: e.criado_em,
    });
  }
  examesParaAnalisar.sort((x, y) => (x.criado_em < y.criado_em ? -1 : x.criado_em > y.criado_em ? 1 : 0));

  const prazosVencidos: LinhaPrazo[] = [];
  for (const p of visiveis) {
    for (const s of passosVencidos(passos.get(p.id) ?? [], hoje)) {
      prazosVencidos.push({
        passo_id: s.id,
        paciente_id: p.id,
        nome: p.nome,
        descricao: s.descricao,
        prazo: s.prazo!,
        tipo: s.tipo,
      });
    }
  }
  prazosVencidos.sort((x, y) => (x.prazo < y.prazo ? -1 : x.prazo > y.prazo ? 1 : 0));

  const tiposAcomp = (dados.catalogoTiposAcomp ?? []).filter((t) => !t.arquivado).map((t) => ({ id: t.id, nome: t.nome }));

  return { examesParaAnalisar, semCheckin, todas, prazosVencidos, tiposAcomp };
}

/** Liga cada resposta ao atendimento pela foto do formulario em que foi dada. */
function respostasComAtendimento(
  respostas: { atend_formulario_id: string; aba_id: string; periodo: string; paciente_id: string; enviada_em: string | null }[],
  fotos: { id: string; acompanhamento_id: string }[],
): RespostaBase[] {
  const atend = new Map(fotos.map((f) => [f.id, f.acompanhamento_id]));
  return respostas.flatMap((r) => {
    const acompanhamento_id = atend.get(r.atend_formulario_id);
    return acompanhamento_id ? [{ paciente_id: r.paciente_id, acompanhamento_id, aba_id: r.aba_id, periodo: r.periodo, enviada_em: r.enviada_em }] : [];
  });
}

/** O que inicio.carregar devolve: as mesmas leituras (e filtros) que o legado fazia tabela a tabela. */
type LeiturasInicio = {
  pacientes: PacienteBase[];
  acompanhamentos: AcompBase[];
  consultas: AcompBase[];
  itens: ItemPlanoBase[];
  registros: RegistroBase[];
  respostas: { atend_formulario_id: string; aba_id: string; periodo: string; paciente_id: string; enviada_em: string | null }[];
  fotos: { id: string; acompanhamento_id: string }[];
  exames: ExameBase[];
  passos: ProximoPasso[];
  tiposAcomp: { acompanhamento_id: string; tipo_id: string }[] | null;
  catalogoTiposAcomp: { id: string; nome: string; arquivado: boolean }[] | null;
};

export async function carregarInicio(sb: SupabaseClient, hoje: string = hojeSP()): Promise<Inicio> {
  // Janela de registros: o que a adesao (7 dias) e o "sumiu" (ate 14 dias) precisam, mais uma margem.
  const janelaDias = 14 + 7;
  const desde = somarDias(hoje, -janelaDias);
  // Registros e respostas pela hora em que ela marcou/respondeu (meia-noite de Sao Paulo, -03:00).
  const desdeHora = `${desde}T03:00:00Z`;

  const { pacientes, acompanhamentos, consultas, itens, registros, respostas, fotos, exames, passos, tiposAcomp, catalogoTiposAcomp } =
    await sb.chamar<LeiturasInicio>("inicio.carregar", { desdeHora });
  registros.push(...(await marcasAntigasDosPrazos(sb, itens, { coluna: "registrado_em", valor: desdeHora })));
  const inicio = montarInicio(
    {
      pacientes,
      acompanhamentos: [
        ...acompanhamentos.map((a) => ({ ...a, modalidade: "acompanhamento" as const })),
        ...consultas.map((a) => ({ ...a, modalidade: "consulta" as const })),
      ],
      itens,
      registros,
      respostas: respostasComAtendimento(respostas, fotos),
      exames,
      passos,
      // Sem uma das duas leituras, o filtro some (nunca filtra com dado pela metade).
      tiposAcomp: tiposAcomp && catalogoTiposAcomp ? tiposAcomp : [],
      catalogoTiposAcomp: tiposAcomp && catalogoTiposAcomp ? catalogoTiposAcomp : [],
    },
    hoje,
    janelaDias,
  );
  return inicio;
}
