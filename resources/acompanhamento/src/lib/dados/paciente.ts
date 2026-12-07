// Paciente: cadastro, ficha e lista (copiado de producao). AC01: o que a Inicio e a busca
// usam; AC02a: cadastro, filtros da lista, arquivar e reativar; AC04a: a ficha e o menu Acoes.
import type { SupabaseClient } from "@supabase/supabase-js";
import { calcularAdesao, diasComCheckin, diasSemRegistro, marcasDeCheckin, marcasDoPlano, type ItemAdesao, type MarcaPlano } from "@/lib/nutri/adesao";
import { diferencaDias, hojeSP, mesDoAcompanhamento, segundaDaSemana, somarDias, somarMeses } from "@/lib/nutri/datas";
import { exameParaAnalisar } from "@/lib/nutri/exames";
import { proximoRetorno } from "@/lib/nutri/prazos";
import { sequenciaAtual } from "@/lib/nutri/sequencia";
import type { ProximoPasso } from "@/lib/nutri/tipos";
import { nomeDaMarca } from "@/lib/marca";
import type { ItemPlanoBase, RegistroBase, RespostaBase } from "./inicio";
import { marcasAntigasDosPrazos } from "./prazos";
import { mensagemDaApi } from "./erro-api";
import { definirTiposAcomp, MSG_SEM_ANAMNESE, MSG_SEM_FORMULARIO, MSG_SEM_TIPO_ATENDIMENTO, trocarFormulario } from "./anamnese";

/** Tipo de atendimento. Consulta: so a parte da medica, num dia (inicio = fim). */
export type Modalidade = "consulta" | "acompanhamento";

export type AcompFicha = { id: string; inicio: string; fim: string; status: string; modalidade: Modalidade | string };

type AtendSimples = { inicio: string; fim: string; status: string; modalidade: Modalidade | string };

function maisRecenteDe<T extends AtendSimples>(lista: T[], hoje: string): T | null {
  return lista.filter((a) => a.inicio <= hoje).reduce<T | null>((m, a) => (!m || a.inicio > m.inicio ? a : m), null);
}
function primeiroFuturo<T extends AtendSimples>(lista: T[], hoje: string): T | null {
  return lista.filter((a) => a.inicio > hoje).reduce<T | null>((m, a) => (!m || a.inicio < m.inicio ? a : m), null);
}

/**
 * Atendimento atual (define a ficha de consulta e o selo das listas): o ativo
 * de inicio mais recente que ja comecou. Se ele ja passou (consulta de outro
 * dia ou acompanhamento vencido), ou se nada comecou, e uma consulta esta
 * marcada para depois, a consulta marcada. Sem nada ativo: null.
 */
export function atendimentoAtual<T extends AtendSimples>(lista: T[], hoje: string): T | null {
  const ativos = lista.filter((a) => a.status === "ativo");
  const maisRecente = maisRecenteDe(ativos, hoje);
  const futuro = primeiroFuturo(ativos, hoje);
  const emVigor = !!maisRecente && maisRecente.fim >= hoje;
  if (emVigor) return maisRecente;
  if (futuro?.modalidade === "consulta") return futuro;
  // Consulta que ja passou continua sendo o atual enquanto nao ha outra marcada.
  return maisRecente ?? futuro;
}

export type LinhaLista = {
  id: string;
  nome: string;
  email: string;
  whatsapp: string | null;
  /** Tipo do atendimento atual (ver atendimentoAtual); null sem atendimento ativo. */
  modalidade: Modalidade | null;
  /** Tipos de acompanhamento marcados no atendimento atual (ids). */
  tiposAcomp: string[];
  /** Situação do acompanhamento: "em" (tem ativo), "finalizada" (só encerrado) ou null (nenhum). */
  situacaoAcomp: "em" | "finalizada" | null;
};

function semAcento(t: string): string {
  return t.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
}

/** Busca por nome, sem diferenciar maiusculas nem acentos. */
export function filtrarPorNome<T extends { nome: string }>(lista: T[], busca: string): T[] {
  const q = semAcento(busca.trim());
  if (!q) return lista;
  return lista.filter((p) => semAcento(p.nome).includes(q));
}

export type Resultado<T> = { ok: true; valor: T } | { ok: false; mensagem: string };

/** `arquivadas`: true lista so as arquivadas (filtro "Arquivadas" de Pacientes). */
export async function carregarLista(sb: SupabaseClient, hoje: string = hojeSP(), arquivadas = false): Promise<LinhaLista[]> {
  // SaaS (ADR 0013): as tres leituras do legado vem da acao pacientes.lista.
  const { linhas, atendimentos, tipos } = await sb.chamar<{
    linhas: Omit<LinhaLista, "modalidade" | "tiposAcomp" | "situacaoAcomp">[];
    atendimentos: (AcompFicha & { paciente_id: string })[];
    tipos: { acompanhamento_id: string; tipo_id: string }[];
  }>("pacientes.lista", { arquivadas });
  const porPaciente = new Map<string, AcompFicha[]>();
  for (const a of atendimentos) porPaciente.set(a.paciente_id, [...(porPaciente.get(a.paciente_id) ?? []), a]);
  return linhas
    .map((l) => {
      const acomps = porPaciente.get(l.id) ?? [];
      const atual = atendimentoAtual(acomps, hoje);
      const modalidade: Modalidade | null = atual ? (atual.modalidade === "consulta" ? "consulta" : "acompanhamento") : null;
      const tiposAcomp = atual ? tipos.filter((t) => t.acompanhamento_id === atual.id).map((t) => t.tipo_id).sort() : [];
      // Situação de acompanhamento (ignora atendimentos de modalidade "consulta").
      const soAcomp = acomps.filter((a) => a.modalidade !== "consulta");
      const situacaoAcomp: "em" | "finalizada" | null = soAcomp.some((a) => a.status === "ativo")
        ? "em"
        : soAcomp.some((a) => a.status === "encerrado")
          ? "finalizada"
          : null;
      return { ...l, modalidade, tiposAcomp, situacaoAcomp };
    })
    .sort((a, b) => a.nome.localeCompare(b.nome, "pt-BR"));
}

// ---------- AC02a: validacao do cadastro e filtros da lista (iguais aos de producao) ----------

export function dataValida(s: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(s)) return false;
  const [a, m, d] = s.split("-").map(Number);
  const dt = new Date(Date.UTC(a, m - 1, d));
  return dt.getUTCFullYear() === a && dt.getUTCMonth() === m - 1 && dt.getUTCDate() === d;
}

export function normalizarEmail(email: string): string {
  return email.trim().toLowerCase();
}

export function soDigitos(texto: string): string {
  return texto.replace(/\D/g, "");
}

export type CadastroValido = {
  nome: string;
  email: string;
  whatsapp: string | null;
  nascimento: string | null;
  inicio: string;
  fim: string;
  tipoAtendimentoId: string;
  anamneseId: string;
  formularioId: string;
  /** Resumo da duracao do tipo (consulta = um dia). Nao e gravado: o banco tira do tipo. */
  modalidade: Modalidade;
};

/** Filtro por tipo de atendimento atual, consulta ou acompanhamento (vazio = todas). */
export function filtrarPorModalidade<T extends { modalidade: Modalidade | null }>(lista: T[], modalidade: Modalidade | ""): T[] {
  return modalidade ? lista.filter((l) => l.modalidade === modalidade) : lista;
}

/** Filtro por tipo de acompanhamento (vazio = todas). */
export function filtrarPorTipoAcomp<T extends { tiposAcomp: string[] }>(lista: T[], tipoId: string): T[] {
  return tipoId ? lista.filter((l) => l.tiposAcomp.includes(tipoId)) : lista;
}

/** Filtro por situação do acompanhamento: "todas" não filtra; "em" e "finalizada" olham a situacaoAcomp. */
export function filtrarPorSituacao<T extends { situacaoAcomp: "em" | "finalizada" | null }>(
  lista: T[],
  situacao: "todas" | "em" | "finalizada",
): T[] {
  return situacao === "todas" ? lista : lista.filter((l) => l.situacaoAcomp === situacao);
}

export const MSG_EMAIL_DUPLICADO = "Já existe uma paciente com este e-mail. Se ela foi arquivada, encontre-a em Pacientes, no filtro Arquivadas, e reative.";

/**
 * SaaS (ADR 0013): a gravacao e a acao pacientes.inserir da API. O servidor recusa o e-mail
 * repetido no cliente com a mesma mensagem do legado (MSG_EMAIL_DUPLICADO); a paciente nasce
 * com o acesso ao app bloqueado, como no legado.
 */
export async function inserirPaciente(sb: SupabaseClient, v: CadastroValido): Promise<Resultado<string>> {
  try {
    const { id } = await sb.chamar<{ id: string }>("pacientes.inserir", {
      nome: v.nome,
      email: v.email,
      whatsapp: v.whatsapp,
      nascimento: v.nascimento,
    });
    return { ok: true, valor: id };
  } catch (e) {
    const mensagem = e instanceof Error ? e.message : "";
    return { ok: false, mensagem: mensagem === MSG_EMAIL_DUPLICADO ? MSG_EMAIL_DUPLICADO : "Não consegui salvar a paciente. Tente de novo." };
  }
}

export async function arquivarPaciente(sb: SupabaseClient, pacienteId: string): Promise<Resultado<null>> {
  try {
    await sb.chamar("pacientes.arquivar", { id: pacienteId });
    return { ok: true, valor: null };
  } catch {
    return { ok: false, mensagem: "Não consegui arquivar a paciente. Tente de novo." };
  }
}
export async function reativarPaciente(sb: SupabaseClient, pacienteId: string): Promise<Resultado<null>> {
  try {
    await sb.chamar("pacientes.reativar", { id: pacienteId });
    return { ok: true, valor: null };
  } catch {
    return { ok: false, mensagem: "Não consegui reativar a paciente. Tente de novo." };
  }
}

// ---------- AC02b: periodo, renovacao e consulta nova (iguais aos de producao) ----------

export type Duracao = "3" | "6" | "9" | "12" | "manual";

/** Banco recusou (23P01) um periodo que encosta em outro atendimento da mesma paciente. */
export const MSG_SOBREPOSTO = "Este período encosta em outro atendimento da paciente. Escolha outras datas.";

export type EntradaPeriodo = { inicio: string; duracao: Duracao; fim: string };
export type EntradaCadastro = EntradaPeriodo & {
  nome: string;
  email: string;
  whatsapp: string;
  nascimento: string;
  /** Os tres menus: tipo de atendimento, anamnese (modelo) e formulario da paciente. */
  tipoAtendimentoId: string;
  anamneseId: string;
  formularioId: string;
  /** Vem da duracao do tipo de atendimento escolhido (a tela preenche; o banco confere). */
  modalidade: Modalidade;
  /** So para consulta: o dia da consulta (vira inicio e fim). */
  dataConsulta: string;
};
export type ErrosCadastro = Partial<Record<keyof EntradaCadastro, string>>;

/** fim = inicio + n meses - 1 dia (ex.: 01/11 por 3 meses termina em 31/01). Com "manual", usa o fim digitado. */
export function calcularFim(inicio: string, duracao: Duracao, fimManual: string): string {
  if (duracao === "manual") return fimManual;
  return somarDias(somarMeses(inicio, Number(duracao)), -1);
}

export function validarPeriodo(
  e: EntradaPeriodo,
): { ok: true; inicio: string; fim: string } | { ok: false; erros: Pick<ErrosCadastro, "inicio" | "fim"> } {
  const erros: Pick<ErrosCadastro, "inicio" | "fim"> = {};
  if (!dataValida(e.inicio)) erros.inicio = "Informe a data de início.";
  if (e.duracao === "manual") {
    if (!dataValida(e.fim)) erros.fim = "Informe a data de término.";
    else if (!erros.inicio && e.fim < e.inicio) erros.fim = "O término não pode ser antes do início.";
  }
  if (erros.inicio || erros.fim) return { ok: false, erros };
  return { ok: true, inicio: e.inicio, fim: calcularFim(e.inicio, e.duracao, e.fim) };
}

export function validarCadastro(
  e: EntradaCadastro,
  hoje: string = hojeSP(),
): { ok: true; valores: CadastroValido } | { ok: false; erros: ErrosCadastro } {
  const erros: ErrosCadastro = {};
  const nome = e.nome.trim().replace(/\s+/g, " ");
  if (nome.length < 3) erros.nome = "Informe o nome completo (mínimo de 3 letras).";

  const email = normalizarEmail(e.email);
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) erros.email = "Informe um e-mail válido.";

  const digitos = soDigitos(e.whatsapp);
  if (digitos.length > 0 && (digitos.length < 10 || digitos.length > 13)) {
    erros.whatsapp = "O WhatsApp deve ter de 10 a 13 números, com DDD.";
  }

  const nasc = e.nascimento.trim();
  if (nasc) {
    if (!dataValida(nasc)) erros.nascimento = "Informe uma data de nascimento válida.";
    else if (nasc > hoje) erros.nascimento = "A data de nascimento não pode ser no futuro.";
  }

  let periodo: { inicio: string; fim: string } | null = null;
  if (e.modalidade === "consulta") {
    if (dataValida(e.dataConsulta)) periodo = { inicio: e.dataConsulta, fim: e.dataConsulta };
    else erros.dataConsulta = "Informe a data da consulta.";
  } else {
    const r = validarPeriodo(e);
    if (r.ok) periodo = r;
    else Object.assign(erros, r.erros);
  }

  if (!e.tipoAtendimentoId) erros.tipoAtendimentoId = MSG_SEM_TIPO_ATENDIMENTO;
  if (!e.anamneseId) erros.anamneseId = MSG_SEM_ANAMNESE;
  if (!e.formularioId) erros.formularioId = MSG_SEM_FORMULARIO;

  if (Object.keys(erros).length > 0 || !periodo) return { ok: false, erros };
  return {
    ok: true,
    valores: {
      nome,
      email,
      whatsapp: digitos || null,
      nascimento: nasc || null,
      inicio: periodo.inicio,
      fim: periodo.fim,
      tipoAtendimentoId: e.tipoAtendimentoId,
      anamneseId: e.anamneseId,
      formularioId: e.formularioId,
      modalidade: e.modalidade,
    },
  };
}

export type PeriodoSimples = { inicio: string; fim: string; status: string };

/**
 * Novo acompanhamento de paciente ja cadastrada: o novo periodo nao pode sobrepor nenhum periodo nao encerrado da paciente
 * (o que inclui comecar depois do fim do atual) e o fim deve ser depois do inicio.
 */
export function validarRenovacao(
  e: EntradaPeriodo,
  existentes: PeriodoSimples[],
):
  | { ok: true; inicio: string; fim: string }
  | { ok: false; erros: { inicio?: string; fim?: string } } {
  const base = validarPeriodo(e);
  if (!base.ok) return base;
  const erros: { inicio?: string; fim?: string } = {};
  if (base.fim <= base.inicio) erros.fim = "O término deve ser depois do início.";
  for (const a of existentes) {
    if (a.status === "encerrado") continue;
    if (base.inicio <= a.fim && base.fim >= a.inicio) {
      erros.inicio = MSG_SOBREPOSTO;
      break;
    }
  }
  if (erros.inicio || erros.fim) return { ok: false, erros };
  return { ok: true, inicio: base.inicio, fim: base.fim };
}

/** Consulta nova numa paciente ja cadastrada: um dia, sem encostar em atendimento nao encerrado. */
export function validarNovaConsulta(
  data: string,
  existentes: PeriodoSimples[],
): { ok: true; inicio: string; fim: string } | { ok: false; erros: { inicio: string } } {
  if (!dataValida(data)) return { ok: false, erros: { inicio: "Informe a data da consulta." } };
  const encosta = existentes.some((a) => a.status !== "encerrado" && data <= a.fim && data >= a.inicio);
  if (encosta) return { ok: false, erros: { inicio: MSG_SOBREPOSTO } };
  return { ok: true, inicio: data, fim: data };
}

/** Novo atendimento: o novo periodo comeca no dia seguinte ao fim atual ou hoje, o que for mais tarde. */
export function inicioDaRenovacao(fimAtual: string | null, hoje: string): string {
  if (!fimAtual) return hoje;
  const dia = somarDias(fimAtual, 1);
  return dia > hoje ? dia : hoje;
}

// ---------- AC04a: transformar, corrigir data e encerrar (regras iguais as de producao) ----------

/** Transformar: o acompanhamento nao pode comecar antes da consulta (o banco recusa com 23514). */
export const MSG_INICIO_ANTES_CONSULTA = "O início não pode ser antes da data da consulta.";

/**
 * Transformar: o inicio fica entre a data da consulta e hoje (consulta marcada para depois de
 * hoje: so o dia dela). Com inicio no futuro a paciente ficaria sem o app ate la.
 */
export const MSG_INICIO_FUTURO = "O início fica entre a data da consulta e hoje. Com início no futuro, a paciente fica sem o app até lá.";

/** Ultimo inicio aceito ao transformar: hoje, ou o dia da consulta se ela ainda nao chegou. */
const limiteInicioTransformar = (dataConsulta: string, hoje: string) => (dataConsulta > hoje ? dataConsulta : hoje);

/**
 * Transformar consulta em acompanhamento: o inicio fica entre a data da
 * consulta e hoje (nunca no futuro: a paciente ficaria sem o app ate la;
 * consulta que ainda nao chegou, so o dia dela) e o periodo nao encosta em
 * outro atendimento nao encerrado (`outros` sem a propria consulta).
 */
export function validarTransformacao(
  inicio: string,
  fim: string,
  dataConsulta: string,
  outros: PeriodoSimples[],
  hoje: string,
): { ok: true } | { ok: false; erros: { inicio?: string; fim?: string } } {
  const erros: { inicio?: string; fim?: string } = {};
  if (!dataValida(inicio)) erros.inicio = "Informe a data de início.";
  else if (inicio < dataConsulta) erros.inicio = MSG_INICIO_ANTES_CONSULTA;
  else if (inicio > limiteInicioTransformar(dataConsulta, hoje)) erros.inicio = MSG_INICIO_FUTURO;
  else if (outros.some((a) => a.status !== "encerrado" && inicio <= a.fim && fim >= a.inicio)) erros.inicio = MSG_SOBREPOSTO;
  if (!dataValida(fim)) erros.fim = "Informe a data de término.";
  else if (dataValida(inicio) && fim <= inicio) erros.fim = "O término deve ser depois do início.";
  if (erros.inicio || erros.fim) return { ok: false, erros };
  return { ok: true };
}

/** Ao encerrar, o fim passa a ser o menor entre o fim previsto e hoje. */
export function fimAoEncerrar(fim: string, hoje: string): string {
  return fim < hoje ? fim : hoje;
}

// ---------- ficha ----------

export type PacienteFicha = {
  id: string;
  nome: string;
  email: string;
  whatsapp: string | null;
  nascimento: string | null;
  arquivada: boolean;
  /** false = acesso ao app bloqueado. */
  app_liberado: boolean;
  /** SaaS: so diz se ela ja tem conta (true/false); o id da conta nao sai do servidor. */
  conta_ativa: boolean;
};

/**
 * SaaS (AC04a): as leituras do carregarFicha do legado chegam juntas pela acao ficha.carregar
 * (respostas ja com o atendimento). A montagem continua aqui, igual a de producao.
 */
export type DadosFicha = {
  paciente: PacienteFicha;
  acompanhamentos: AcompFicha[];
  /** Plano (09) dos atendimentos da paciente: adesao e sequencia contam o do vigente. */
  itens: ItemPlanoBase[];
  registros: RegistroBase[];
  respostas?: RespostaBase[];
  passos: ProximoPasso[];
  /** Exames da paciente (para "a analisar" e "o que mudou"). */
  exames?: { id: string; status: string; criado_em: string }[];
  /** Datas das consultas registradas. */
  consultas?: { data: string }[];
};

/** Um dia do calendario de adesao (plano do atendimento vigente). */
/** livre = sem item diario no plano e nada marcado no dia (nada era cobrado). */
export type NivelDia = "completo" | "parcial" | "nada" | "livre" | "fora" | "futuro";
export type DiaCalendario = { dia: string; nivel: NivelDia };
/** Barra do periodo do acompanhamento vigente. */
export type PeriodoFicha = { inicio: string; fim: string; decorridos: number; restantes: number; pct: number };

export type Ficha = {
  paciente: PacienteFicha;
  /**
   * Atendimento atual: o ativo de inicio mais recente que ja comecou (ou, se
   * nenhum comecou, o proximo). Define se a ficha e de consulta.
   */
  atual: AcompFicha | null;
  modalidade: Modalidade | null;
  adesao: number | null;
  /** Melhor sequencia atual entre os itens ativos; null quando nao ha nenhuma. */
  sequencia: number | null;
  /** Acompanhamento em vigor (o atendimento atual, quando e acompanhamento e ja comecou). */
  vigente: AcompFicha | null;
  /** Proximo periodo ativo que ainda nao comecou (renovacao ja criada). */
  proximo: AcompFicha | null;
  mes: { atual: number; total: number } | null;
  /** Acompanhamento ativo cujo fim ja passou (precisa renovar ou encerrar). */
  vencido: boolean;
  proximoRetorno: string | null;
  contaAtiva: boolean;
  /** Todos os periodos, do mais recente para o mais antigo. */
  linhaDoTempo: (AcompFicha & { situacao: "vigente" | "futuro" | "vencido" | "encerrado" })[];
  /** Barra do periodo (so acompanhamento vigente). */
  periodo: PeriodoFicha | null;
  /** Dias desde a ultima marca do plano cobrado ("quando acontecer" nao conta); null sem plano cobrado. */
  diasSemCheckin: number | null;
  /** Dias com check-in de quantos dias de acompanhamento ja passaram (ex.: 10 de 15); null sem plano cobrado. */
  checkins: { feitos: number; dias: number } | null;
  examesParaAnalisar: number;
  /** Cinco semanas (segunda a domingo) ate a semana de hoje; vazio sem acompanhamento. */
  calendario: DiaCalendario[];
  /** O mesmo calendario, um por conduta (rotina cobrada), para o filtro do painel. Condutas de mesmo nome entram juntas. */
  calendarioPorConduta: { id: string; titulo: string; dias: DiaCalendario[] }[];
  /** Data da ultima consulta registrada (ate hoje). */
  ultimaConsulta: string | null;
  /** Frases do "o que mudou desde a ultima consulta" (vazio: nada novo). */
  mudancas: string[];
};

export function montarFicha(d: DadosFicha, hoje: string): Ficha {

  // Vigente: o acompanhamento ativo de inicio mais recente que ja comecou (pode estar vencido; consulta nunca e vigente).
  // Proximo: o acompanhamento ativo que ainda nao comecou (o mais cedo).
  // Atual: ver atendimentoAtual.
  const atendAtivos = d.acompanhamentos.filter((a) => a.status === "ativo");
  const atual = atendimentoAtual(d.acompanhamentos, hoje);
  const vigente = maisRecenteDe(atendAtivos.filter((a) => a.modalidade !== "consulta"), hoje);
  const proximo = primeiroFuturo(atendAtivos.filter((a) => a.modalidade !== "consulta"), hoje);

  // Adesao e sequencia: o plano do atendimento vigente (rotinas e abas, cada item no seu ritmo).
  const its: (ItemAdesao & { vale?: ItemPlanoBase["vale"]; titulo?: string | null })[] = vigente
    ? d.itens
        .filter((i) => i.acompanhamento_id === vigente.id)
        .map((i) => ({ id: i.id, tipo: i.tipo, abaId: i.aba_id, categoria: i.categoria, frequencia: i.frequencia, vezesSemana: i.vezes_semana, ativo: i.ativo, duracao: i.duracao, vale: i.vale, titulo: i.titulo }))
    : [];
  // Check-in e calendario contam tambem as rotinas dos planos ja fechados (no periodo delas).
  const comPlanosAntigos = its.map((i) => ({ ...i, ativo: i.ativo || !!i.vale?.ate }));
  // Condutas (rotinas cobradas) agrupadas por nome: a mesma conduta em versoes diferentes do plano
  // vira uma entrada so, somando os ids, para o filtro do calendario de adesao.
  const grupos = new Map<string, { titulo: string; ids: Set<string> }>();
  for (const i of comPlanosAntigos) {
    if (i.tipo !== "rotina" || i.frequencia === "quando") continue;
    const nome = (i.titulo ?? "").trim() || "Conduta";
    const chave = nome.toLocaleLowerCase("pt-BR");
    const g = grupos.get(chave) ?? { titulo: nome, ids: new Set<string>() };
    g.ids.add(i.id);
    grupos.set(chave, g);
  }
  const ids = new Set(its.map((i) => i.id));
  const regs = d.registros.filter((r) => ids.has(r.item_id));
  const marcas = marcasDoPlano(its, regs, (d.respostas ?? []).filter((r) => r.acompanhamento_id === vigente?.id));
  // Sequencia: dias seguidos da rotina diaria que esta melhor.
  let melhor = 0;
  for (const i of its) {
    if (!i.ativo || i.tipo !== "rotina" || i.frequencia !== "diaria") continue;
    const dias = regs.filter((r) => r.item_id === i.id).map((r) => ({ item_id: r.item_id, data: r.periodo, feito: r.feito }));
    melhor = Math.max(melhor, sequenciaAtual(dias, hoje));
  }

  const linha = [...d.acompanhamentos]
    .sort((x, y) => (x.inicio < y.inicio ? 1 : x.inicio > y.inicio ? -1 : 0))
    .map((a) => ({
      ...a,
      situacao: (a.status !== "ativo"
        ? "encerrado"
        : a.inicio > hoje
          ? "futuro"
          : a.fim < hoje
            ? "vencido"
            : "vigente") as "vigente" | "futuro" | "vencido" | "encerrado",
    }));

  // "Quando acontecer" nao tem cobranca: fica fora do Sem check-in, do calendario e das marcas do "o que mudou".
  const cobrados = new Set(comPlanosAntigos.filter((i) => i.ativo && i.frequencia !== "quando").map((i) => i.id));
  const quandoIds = new Set(its.filter((i) => i.frequencia === "quando").map((i) => i.id));
  const marcasCobradas = marcasDeCheckin(comPlanosAntigos, marcas);
  const ultimaConsulta = (d.consultas ?? []).map((c) => c.data).filter((x) => x <= hoje).reduce<string | null>((m, x) => (!m || x > m ? x : m), null);

  return {
    paciente: d.paciente,
    atual,
    modalidade: atual ? (atual.modalidade === "consulta" ? "consulta" : "acompanhamento") : null,
    adesao: vigente ? calcularAdesao(its, marcas, hoje, vigente.inicio) : null,
    sequencia: melhor > 0 ? melhor : null,
    vigente,
    proximo,
    mes: vigente && atual?.modalidade !== "consulta" ? mesDoAcompanhamento(vigente.inicio, vigente.fim, hoje) : null,
    vencido: !!vigente && vigente.fim < hoje,
    proximoRetorno: proximoRetorno(d.passos, hoje)?.prazo ?? null,
    contaAtiva: d.paciente.conta_ativa,
    linhaDoTempo: linha,
    periodo: vigente && atual?.modalidade !== "consulta" ? periodoDe(vigente.inicio, vigente.fim, hoje) : null,
    diasSemCheckin: vigente && cobrados.size ? diasSemRegistro(marcasCobradas, hoje, vigente.inicio) : null,
    checkins:
      vigente && cobrados.size
        ? {
            feitos: diasComCheckin(marcasCobradas, vigente.inicio, hoje),
            dias: Math.max(0, diferencaDias(vigente.inicio, hoje < vigente.fim ? hoje : vigente.fim) + 1),
          }
        : null,
    examesParaAnalisar: (d.exames ?? []).filter(exameParaAnalisar).length,
    calendario: vigente ? calendarioDeAdesao(comPlanosAntigos, marcas, vigente, hoje) : [],
    calendarioPorConduta: vigente
      ? [...grupos.entries()].map(([chave, g]) => ({ id: chave, titulo: g.titulo, dias: calendarioDeAdesao(comPlanosAntigos, marcas, vigente, hoje, g.ids) }))
      : [],
    ultimaConsulta,
    mudancas: oQueMudou({
      desde: ultimaConsulta ?? vigente?.inicio ?? atual?.inicio ?? null,
      inclusivo: !ultimaConsulta,
      hoje,
      vigente,
      marcasCobradas: cobrados.size ? marcasCobradas : null,
      marcasQuando: marcas.filter((m) => quandoIds.has(m.itemId)),
      respostas: d.respostas ?? [],
      exames: d.exames ?? [],
    }),
  };
}

const diaDaMarca = (m: MarcaPlano) => m.quando ?? m.periodo;

function periodoDe(inicio: string, fim: string, hoje: string): PeriodoFicha {
  const total = Math.max(1, diferencaDias(inicio, fim) + 1);
  const decorridos = Math.min(total, Math.max(0, diferencaDias(inicio, hoje) + 1));
  return { inicio, fim, decorridos, restantes: total - decorridos, pct: Math.round((100 * decorridos) / total) };
}

/**
 * Cinco semanas de segunda a domingo ate a semana de hoje. Em cada dia do
 * periodo: completo = fez todos os itens diarios; parcial = fez parte (ou,
 * sem item diario, marcou algo); nada = havia item diario e nada foi marcado;
 * livre = sem item diario e nada marcado (dia neutro). "Quando acontecer" nao conta.
 */
function calendarioDeAdesao(
  its: (ItemAdesao & { vale?: { desde: string; ate: string | null } })[],
  marcas: MarcaPlano[],
  a: { inicio: string; fim: string },
  hoje: string,
  // Quando vem, olha só estas condutas (calendário por conduta); sem ela, agrega tudo.
  soItens?: Set<string>,
): DiaCalendario[] {
  const conta = (id: string) => !soItens || soItens.has(id);
  // Rotina de plano (19) so vale no periodo do plano dela; sem plano, sempre.
  const valeNoDia = (i: (typeof its)[number], dia: string) => !i.vale || (dia >= i.vale.desde && (i.vale.ate === null || dia < i.vale.ate));
  const porId = new Map(its.map((i) => [i.id, i]));
  const diarios = its.filter((i) => i.ativo && i.frequencia === "diaria" && conta(i.id));
  const cobrados = new Set(its.filter((i) => i.ativo && i.frequencia !== "quando" && conta(i.id)).map((i) => i.id));
  const feitosNoDia = new Map<string, Set<string>>();
  const atividade = new Set<string>();
  for (const m of marcas) {
    if (!cobrados.has(m.itemId)) continue;
    atividade.add(diaDaMarca(m));
    const i = porId.get(m.itemId);
    if (i?.frequencia === "diaria" && valeNoDia(i, m.periodo)) feitosNoDia.set(m.periodo, (feitosNoDia.get(m.periodo) ?? new Set()).add(m.itemId));
  }
  const inicio = segundaDaSemana(somarDias(hoje, -28));
  const fim = somarDias(segundaDaSemana(hoje), 6);
  const dias: DiaCalendario[] = [];
  for (let dia = inicio; dia <= fim; dia = somarDias(dia, 1)) {
    let nivel: NivelDia;
    if (dia < a.inicio || dia > a.fim) nivel = "fora";
    else if (dia > hoje) nivel = "futuro";
    else if (diarios.some((i) => valeNoDia(i, dia))) {
      const previstos = diarios.filter((i) => valeNoDia(i, dia)).length;
      const n = feitosNoDia.get(dia)?.size ?? 0;
      nivel = n >= previstos ? "completo" : n > 0 || atividade.has(dia) ? "parcial" : "nada";
    } else if (atividade.has(dia)) {
      // Numa conduta só, marcou = concluiu (completo). Agregado, continua "parcial" (algo feito fora do diário).
      nivel = soItens ? "completo" : "parcial";
    } else nivel = "livre";
    dias.push({ dia, nivel });
  }
  return dias;
}

const vezes = (n: number) => (n === 1 ? "1 vez" : `${n} vezes`);

/** Frases do "o que mudou desde a ultima consulta" (ou desde o inicio do atendimento, `inclusivo`). */
function oQueMudou(e: {
  desde: string | null;
  inclusivo: boolean;
  hoje: string;
  vigente: { inicio: string; fim: string } | null;
  marcasCobradas: MarcaPlano[] | null;
  marcasQuando: MarcaPlano[];
  respostas: { periodo: string; enviada_em?: string | null }[];
  exames: { status: string; criado_em: string }[];
}): string[] {
  if (!e.desde) return [];
  const desde = e.desde;
  const depois = (dia: string) => (e.inclusivo ? dia >= desde : dia > desde) && dia <= e.hoje;
  const frases: string[] = [];
  if (e.vigente && e.marcasCobradas) {
    const de = e.inclusivo ? desde : somarDias(desde, 1);
    const ini = de > e.vigente.inicio ? de : e.vigente.inicio;
    const ate = e.hoje < e.vigente.fim ? e.hoje : e.vigente.fim;
    const total = ini > ate ? 0 : diferencaDias(ini, ate) + 1;
    if (total > 0) {
      const marcados = new Set(e.marcasCobradas.map(diaDaMarca).filter((d) => d >= ini && d <= ate)).size;
      frases.push(`Marcou o plano em ${marcados} de ${total} ${total === 1 ? "dia" : "dias"}.`);
    }
  }
  const respostas = e.respostas.filter((r) => depois(r.enviada_em ? hojeSP(new Date(r.enviada_em)) : r.periodo)).length;
  if (respostas) frases.push(`Respondeu o formulário ${vezes(respostas)}.`);
  const exames = e.exames.filter((x) => depois(hojeSP(new Date(x.criado_em))));
  if (exames.length) {
    const abertos = exames.filter(exameParaAnalisar).length;
    frases.push(`${exames.length === 1 ? "1 exame novo" : `${exames.length} exames novos`} (${abertos ? `${abertos} a analisar` : "já analisados"}).`);
  }
  const quando = e.marcasQuando.filter((m) => depois(diaDaMarca(m))).length;
  if (quando) frases.push(`Registrou ${vezes(quando)} um item de "quando acontecer".`);
  return frases;
}

const JANELA_REGISTROS_DIAS = 120;

/**
 * null quando a paciente nao existe (ou nao e desta clinica). SaaS: le pela acao ficha.carregar.
 * As rotinas dos planos fechados (itensComPlanos do legado) chegam com os planos (AC04b); ate la,
 * as rotinas seguem sem periodo, como o legado fazia antes do 19.
 */
export async function carregarFicha(sb: SupabaseClient, id: string, hoje: string = hojeSP()): Promise<Ficha | null> {
  const dados = await sb.chamar<DadosFicha | null>("ficha.carregar", { id });
  if (!dados) return null;
  const desde = somarDias(hoje, -JANELA_REGISTROS_DIAS);
  dados.registros.push(...(await marcasAntigasDosPrazos(sb, dados.itens, { coluna: "periodo", valor: desde })));
  return montarFicha(dados, hoje);
}

// ---------- acoes da ficha (AC04a: pela API do Acompanhamento) ----------

export type DadosTransformar = {
  inicio: string;
  fim: string;
  /** Tipo de atendimento "com periodo" para o qual a consulta passa. */
  tipoAtendimentoId: string;
  /** Tipos de acompanhamento marcados (um ou mais; so para registrar e filtrar). */
  tiposAcomp: string[];
  /** Formulario novo da paciente; ausente = continua o atual. */
  formularioId?: string;
  /** Abas do plano que saem (a doutora confirmou na tela). */
  removerAbas?: string[];
  /** Versao do formulario mostrada na previa (a troca confere). */
  versaoId?: string;
};
export type EtapaTransformar = "periodo" | "tipos" | "formulario";
export type ProgressoTransformar = { periodo?: true; tipos?: true; formulario?: true };
export type ResultadoTransformar = { progresso: ProgressoTransformar; falha?: { etapa: EtapaTransformar; mensagem: string } };

/**
 * Transformar consulta em acompanhamento: (1) a MESMA linha passa para o
 * tipo "com periodo" escolhido, com o periodo escolhido (tudo o que estava
 * ligado nela continua, plano inclusive); (2) marca os tipos de
 * acompanhamento; (3) se pedido, troca o formulario da paciente. Nao gera
 * convite. Em etapas: chamar de novo com o progresso retoma de onde parou.
 * SaaS: a etapa do periodo e a acao atendimento.transformar (o servidor confere as datas,
 * a sobreposicao e a resposta perdida, como o legado).
 */
export async function transformarEmAcompanhamento(
  sb: SupabaseClient,
  acomp: { id: string; inicio: string },
  dados: DadosTransformar,
  anterior: ProgressoTransformar = {},
  hoje: string = hojeSP(),
): Promise<ResultadoTransformar> {
  const progresso: ProgressoTransformar = { ...anterior };
  const { inicio, fim } = dados;
  if (!progresso.periodo) {
    if (inicio < acomp.inicio) return { progresso, falha: { etapa: "periodo", mensagem: MSG_INICIO_ANTES_CONSULTA } };
    if (inicio > limiteInicioTransformar(acomp.inicio, hoje)) return { progresso, falha: { etapa: "periodo", mensagem: MSG_INICIO_FUTURO } };
    try {
      await sb.chamar("atendimento.transformar", { id: acomp.id, inicio, fim, tipo_atendimento_id: dados.tipoAtendimentoId });
    } catch (e) {
      return { progresso, falha: { etapa: "periodo", mensagem: mensagemDaApi(e, "Não consegui transformar em acompanhamento. Tente de novo.") } };
    }
    progresso.periodo = true;
  }
  if (!progresso.tipos) {
    const r = await definirTiposAcomp(sb, acomp, dados.tiposAcomp);
    if (!r.ok) return { progresso, falha: { etapa: "tipos", mensagem: r.mensagem } };
    progresso.tipos = true;
  }
  if (!progresso.formulario) {
    if (dados.formularioId) {
      const r = await trocarFormulario(sb, acomp.id, dados.formularioId, dados.removerAbas ?? [], dados.versaoId);
      if (!r.ok) return { progresso, falha: { etapa: "formulario", mensagem: r.mensagem } };
    }
    progresso.formulario = true;
  }
  return { progresso };
}

/**
 * Corrige a data de uma consulta (inicio e fim juntos) e o dia dos registros
 * de consulta ligados a ela. Acompanhamento nao muda por aqui. Repetir e seguro.
 */
export async function mudarDataConsulta(sb: SupabaseClient, acompId: string, data: string): Promise<Resultado<null>> {
  if (!dataValida(data)) return { ok: false, mensagem: "Informe a data da consulta." };
  try {
    await sb.chamar("atendimento.corrigirData", { id: acompId, data });
    return { ok: true, valor: null };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, "Não consegui corrigir a data da consulta. Tente de novo.") };
  }
}

/** Encerra o periodo vigente: status 'encerrado' e fim = min(fim, hoje) (o servidor calcula com o hoje dele). */
export async function encerrarAcompanhamento(sb: SupabaseClient, acompId: string): Promise<Resultado<null>> {
  try {
    await sb.chamar("atendimento.encerrar", { id: acompId });
    return { ok: true, valor: null };
  } catch {
    return { ok: false, mensagem: "Não consegui encerrar o acompanhamento. Tente de novo." };
  }
}

/**
 * Exclui a paciente de vez: a ficha e tudo o que e dela sai do banco em cascata. Nao da para
 * desfazer. SaaS: arquivos da paciente ainda nao existem (fotos e exames chegam no AC06).
 */
export async function excluirPaciente(sb: SupabaseClient, pacienteId: string): Promise<Resultado<{ arquivosFicaram: boolean }>> {
  try {
    const r = await sb.chamar<{ arquivosFicaram: boolean }>("pacientes.excluir", { id: pacienteId });
    return { ok: true, valor: { arquivosFicaram: !!r.arquivosFicaram } };
  } catch {
    return { ok: false, mensagem: "Não consegui excluir a paciente. Tente de novo." };
  }
}

/** Botao "Acesso ao app" da ficha: bloqueada, o app dela fica vazio (nada e apagado). */
export async function definirAcessoApp(sb: SupabaseClient, pacienteId: string, liberado: boolean): Promise<Resultado<null>> {
  try {
    await sb.chamar("pacientes.acessoApp", { id: pacienteId, liberado });
    return { ok: true, valor: null };
  } catch {
    return { ok: false, mensagem: "Não consegui mudar o acesso ao app. Tente de novo." };
  }
}

// ---------- convite ----------

/** Gera (e invalida o anterior) o convite. O token nunca e logado. SaaS: acao convite.gerar (o banco guarda so o hash). */
export async function gerarConvite(sb: SupabaseClient, pacienteId: string): Promise<Resultado<string>> {
  try {
    const { token } = await sb.chamar<{ token: string }>("convite.gerar", { paciente_id: pacienteId });
    if (typeof token !== "string" || !token) throw new Error();
    return { ok: true, valor: token };
  } catch {
    return { ok: false, mensagem: "Não consegui gerar o link de acesso. Tente de novo." };
  }
}

export function montarLinkConvite(origem: string, token: string): string {
  return `${origem}/paciente/entrar?c=${encodeURIComponent(token)}`;
}

/** SaaS: o nome da doutora vem da identidade do cliente (no legado estava escrito no codigo). */
export function textoConvite(nomeCompleto: string, link: string): string {
  const primeiro = nomeCompleto.trim().split(/\s+/)[0] ?? nomeCompleto;
  return `Olá, ${primeiro}! Este é o seu acesso ao acompanhamento com a ${nomeDaMarca()}: ${link}`;
}
