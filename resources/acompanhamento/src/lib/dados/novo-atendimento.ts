// Novo atendimento em pagina unica (cadastro de paciente nova e "Novo
// atendimento" de paciente ja cadastrada). A tela junta tudo; aqui ficam a
// conferencia (pura, igual a producao) e a gravacao.
//
// SaaS (ADR 0013, AC02b): a gravacao e a acao novoAtendimento.executar, que faz no servidor,
// numa transacao so, as etapas de producao (atendimento -> fotos da anamnese e do formulario ->
// respostas da anamnese -> plano -> tipos de acompanhamento -> proximas consultas e tecnologias ->
// queixas -> anotacao). Ou grava tudo, ou nada: a falha volta com a etapa e a mensagem de
// producao, e "Tentar de novo" repete do zero sem duplicar. As regras do banco de producao
// continuam valendo no servidor: periodos sem sobreposicao, consulta com inicio = fim, fotos
// iguais a versao publicada. A paciente nova continua sendo cadastrada pela tela do AC02a; o
// convite chega com o acesso da paciente (AC04/AC07).
import type { SupabaseClient } from "@supabase/supabase-js";
import type { Formulario, Respostas } from "@/lib/formularios/tipos";
import { validarRespostas } from "@/lib/formularios/validar";
import type { Frequencia } from "@/lib/nutri/adesao";
import { hojeSP } from "@/lib/nutri/datas";
import { validarUnidade, type MedidaQueixa } from "@/lib/dados/queixas";
import type { Categoria } from "@/lib/nutri/tipos";
import { MSG_SEM_ANAMNESE, MSG_SEM_FORMULARIO, MSG_SEM_TIPO_ATENDIMENTO, semObrigatorias } from "./anamnese";
import { validarAgendamento } from "./agendamentos";
import { chaveDeItem, novaChave } from "./consulta";
import { mensagemDaApi } from "./erro-api";
import {
  montarFicha,
  validarCadastro,
  validarNovaConsulta,
  validarRenovacao,
  type CadastroValido,
  type DadosFicha,
  type EntradaPeriodo,
  type Ficha,
  type Modalidade,
  type PeriodoSimples,
} from "./paciente";
import { DURACAO_MAX, duracaoOuPadrao, ordenarPlano, rotinasDoProtocolo, type ItemPlano } from "./plano";

// ---------- linhas da tela ----------

/** Uma linha do plano na tela (texto, como digitado). */
/** Escolha "Sem formulario" no Novo atendimento: a paciente ve so o plano, sem abas de formulario. */
export const SEM_FORMULARIO = "sem";

export type LinhaPlano = {
  id: string;
  tipo: "rotina" | "aba";
  /** So na aba. */
  abaId: string;
  categoria: Categoria;
  /** Nome (rotina). */
  titulo: string;
  /** Dose ou quantidade (rotina). */
  detalhe: string;
  frequencia: Frequencia;
  /** So na rotina semanal ("1" a "7"). */
  vezesSemana: string;
  /** Por quanto tempo. */
  duracao: string;
  /** Vem do plano anterior; a pagina nao mostra, mas nao perde. */
  horario: string | null;
};

export type LinhaAgendamento = {
  id: string;
  tipo: "consulta" | "tecnologia";
  profissional: string;
  /** Na tecnologia, o nome dela. A paciente le. */
  descricao: string;
  /** 'YYYY-MM-DD' ou vazio. */
  data: string;
};

/** Medida: intensidade de 0 a 10 ou numero com unidade (ex.: peso em kg). */
export type LinhaQueixa = { id: string; texto: string; medida: MedidaQueixa; unidade: string };

export function linhaRotina(categoria: Categoria): LinhaPlano {
  return { id: novaChave(), tipo: "rotina", abaId: "", categoria, titulo: "", detalhe: "", frequencia: "diaria", vezesSemana: "3", duracao: "", horario: null };
}

export function linhaAba(abaId: string): LinhaPlano {
  return { id: novaChave(), tipo: "aba", abaId, categoria: "dieta", titulo: "", detalhe: "", frequencia: "semanal", vezesSemana: "3", duracao: "", horario: null };
}

export function linhaAgendamento(tipo: LinhaAgendamento["tipo"]): LinhaAgendamento {
  return { id: novaChave(), tipo, profissional: "", descricao: "", data: "" };
}

export function linhaQueixa(): LinhaQueixa {
  return { id: novaChave(), texto: "", medida: "intensidade", unidade: "" };
}

/** Item do plano (anterior ou de protocolo) -> linha nova da tela, sempre com id novo. */
export function linhaDoItem(i: ItemPlano): LinhaPlano {
  return {
    id: novaChave(),
    tipo: i.tipo,
    abaId: i.abaId ?? "",
    categoria: i.categoria ?? "dieta",
    titulo: i.titulo ?? "",
    detalhe: i.detalhe ?? "",
    frequencia: i.frequencia,
    vezesSemana: String(i.vezesSemana ?? 3),
    duracao: i.duracao ?? "",
    horario: i.horario,
  };
}

/**
 * "Usar um protocolo": acrescenta as rotinas do protocolo que ainda nao estao
 * nas linhas (mesma categoria + nome fica de fora). Devolve as linhas e
 * quantas entraram.
 */
export function acrescentarProtocolo(linhas: LinhaPlano[], itensDoModelo: unknown): { linhas: LinhaPlano[]; entraram: number } {
  const ja = new Set(linhas.filter((l) => l.tipo === "rotina" && l.titulo.trim()).map((l) => chaveDeItem(l.categoria, l.titulo)));
  const novas: LinhaPlano[] = [];
  for (const r of rotinasDoProtocolo(itensDoModelo)) {
    const k = chaveDeItem(r.categoria ?? "", r.titulo ?? "");
    if (ja.has(k)) continue;
    ja.add(k);
    novas.push(linhaDoItem(r));
  }
  return { linhas: [...linhas, ...novas], entraram: novas.length };
}

// ---------- conferencia ----------

export type DadosCadastrais = { nome: string; email: string; whatsapp: string; nascimento: string };

export type EntradaNovoAtendimento = EntradaPeriodo & {
  /** Paciente nova: os dados cadastrais. Paciente ja cadastrada: null. */
  cadastro: DadosCadastrais | null;
  /** Atendimentos que ela ja tem (paciente ja cadastrada), para nao sobrepor. */
  existentes: PeriodoSimples[];
  tipoAtendimentoId: string;
  modalidade: Modalidade;
  dataConsulta: string;
  anamneseId: string;
  /** Versao mostrada na tela (a foto usa esta). null enquanto carrega. */
  anamnese: { versaoId: string; form: Formulario } | null;
  formularioId: string;
  formulario: { versaoId: string; abas: string[] } | null;
  tiposAcomp: string[];
  respostas: Respostas;
  plano: LinhaPlano[];
  observacao: string;
  agendamentos: LinhaAgendamento[];
  queixas: LinhaQueixa[];
};

/** Erros por campo. Linhas: "plano:<id>:<campo>", "agendamento:<id>:<campo>", "queixa:<id>". */
export type ErrosNovoAtendimento = { campos: Record<string, string>; respostas: Record<string, string> };

export type AgendamentoValido = {
  id: string;
  tipo: "consulta" | "tecnologia";
  profissional: string | null;
  descricao: string | null;
  data_prevista: string | null;
  ordem: number;
};

export type NovoAtendimentoValido = {
  /** Paciente nova: o cadastro conferido. Ja cadastrada: null. */
  cadastro: CadastroValido | null;
  inicio: string;
  fim: string;
  modalidade: Modalidade;
  tipoAtendimentoId: string;
  anamneseId: string;
  anamneseVersaoId: string;
  /** null: "Sem formulario". */
  formularioId: string | null;
  formularioVersaoId: string | null;
  /** Tipos de acompanhamento (consulta nao tem). */
  tiposAcomp: string[];
  respostas: Respostas;
  plano: ItemPlano[];
  /** Vira uma anotacao privada (so a equipe ve). */
  observacao: { id: string; texto: string } | null;
  agendamentos: AgendamentoValido[];
  queixas: { id: string; texto: string; medida: MedidaQueixa; unidade: string | null }[];
};

export const MSG_CARREGANDO_MODELO = "Espere a anamnese e o formulário carregarem.";
export const LIMITE_QUEIXA = 500;
export const LIMITE_OBSERVACAO = 5000;

/**
 * Confere a pagina inteira. `idObservacao` e o id da anotacao (gerado uma
 * vez pela tela, para repetir sem duplicar).
 */
export function validarNovoAtendimento(
  e: EntradaNovoAtendimento,
  idObservacao: string,
  hoje: string = hojeSP(),
): { ok: true; valores: NovoAtendimentoValido } | { ok: false; erros: ErrosNovoAtendimento } {
  const campos: Record<string, string> = {};
  let respostasErros: Record<string, string> = {};

  // Dados cadastrais, periodo e menus.
  let cadastro: CadastroValido | null = null;
  let periodo: { inicio: string; fim: string } | null = null;
  if (e.cadastro) {
    const r = validarCadastro({ ...e, ...e.cadastro }, hoje);
    if (r.ok) {
      cadastro = r.valores;
      periodo = { inicio: r.valores.inicio, fim: r.valores.fim };
    } else {
      for (const [k, v] of Object.entries(r.erros)) if (v) campos[k] = v;
    }
  } else {
    if (e.modalidade === "consulta") {
      const r = validarNovaConsulta(e.dataConsulta, e.existentes);
      if (r.ok) periodo = r;
      else campos.dataConsulta = r.erros.inicio;
    } else {
      const r = validarRenovacao(e, e.existentes);
      if (r.ok) periodo = r;
      else Object.assign(campos, r.erros);
    }
    if (!e.tipoAtendimentoId) campos.tipoAtendimentoId = MSG_SEM_TIPO_ATENDIMENTO;
    if (!e.anamneseId) campos.anamneseId = MSG_SEM_ANAMNESE;
    if (!e.formularioId) campos.formularioId = MSG_SEM_FORMULARIO;
  }
  const semFormulario = e.formularioId === SEM_FORMULARIO;
  if (e.anamneseId && !e.anamnese) campos.anamneseId = MSG_CARREGANDO_MODELO;
  if (e.formularioId && !semFormulario && !e.formulario) campos.formularioId = MSG_CARREGANDO_MODELO;

  // Anamnese da doutora: nada obrigatorio, mas cada valor e conferido.
  let respostas: Respostas = {};
  if (e.anamnese) {
    const v = validarRespostas(semObrigatorias(e.anamnese.form), e.respostas);
    if (v.ok) respostas = v.limpas;
    else respostasErros = v.erros;
  }

  // Plano: linha de rotina sem nome nem dose e ignorada; aba fora do formulario nao vai.
  const abasDoForm = new Set(e.formulario?.abas ?? []);
  const rotinas: ItemPlano[] = [];
  const abas: ItemPlano[] = [];
  const abasVistas = new Set<string>();
  for (const l of e.plano) {
    const chave = (c: string) => `plano:${l.id}:${c}`;
    const duracao = l.duracao.trim();
    if (duracao.length > DURACAO_MAX) campos[chave("duracao")] = `Use até ${DURACAO_MAX} letras.`;
    if (l.tipo === "aba") {
      if (!abasDoForm.has(l.abaId)) continue;
      if (abasVistas.has(l.abaId)) {
        campos[chave("abaId")] = "Esta aba já está no plano.";
        continue;
      }
      abasVistas.add(l.abaId);
      abas.push({ id: l.id, tipo: "aba", abaId: l.abaId, categoria: null, titulo: null, detalhe: null, frequencia: l.frequencia, vezesSemana: null, horario: null, ativo: true, ordem: null, duracao: duracaoOuPadrao(duracao) });
      continue;
    }
    const titulo = l.titulo.trim();
    const detalhe = l.detalhe.trim();
    if (!titulo && !detalhe) continue;
    if (!titulo) campos[chave("titulo")] = "Dê um nome.";
    const n = Number(l.vezesSemana);
    if (l.frequencia === "semanal" && !(Number.isInteger(n) && n >= 1 && n <= 7)) campos[chave("vezesSemana")] = "Escolha de 1 a 7 vezes na semana.";
    rotinas.push({
      id: l.id,
      tipo: "rotina",
      abaId: null,
      categoria: l.categoria,
      titulo,
      detalhe: detalhe || null,
      frequencia: l.frequencia,
      vezesSemana: l.frequencia === "semanal" ? n : null,
      horario: l.horario,
      ativo: true,
      ordem: null,
      duracao: duracaoOuPadrao(duracao),
    });
  }

  // Proximas consultas e tecnologias: linha toda vazia e ignorada.
  const agendamentos: AgendamentoValido[] = [];
  for (const a of e.agendamentos) {
    const chave = (c: string) => `agendamento:${a.id}:${c}`;
    const profissional = a.profissional.trim();
    const descricao = a.descricao.trim();
    const data = a.data.trim();
    if (!profissional && !descricao && !data) continue;
    // Mesmas regras (e limites) da ficha: validarAgendamento de agendamentos.ts.
    const r = validarAgendamento({ tipo: a.tipo, profissional, descricao, data });
    if (!r.ok) {
      for (const [c, msg] of Object.entries(r.erros)) campos[chave(c)] = msg;
      continue;
    }
    agendamentos.push({ id: a.id, ...r.campos, ordem: agendamentos.length });
  }

  const queixas: { id: string; texto: string; medida: MedidaQueixa; unidade: string | null }[] = [];
  for (const q of e.queixas) {
    const texto = q.texto.trim();
    if (!texto) continue;
    if (texto.length > LIMITE_QUEIXA) campos[`queixa:${q.id}`] = `Use até ${LIMITE_QUEIXA} letras.`;
    const medida: MedidaQueixa = q.medida === "numero" ? "numero" : "intensidade";
    let unidade: string | null = null;
    if (medida === "numero") {
      const u = validarUnidade(q.unidade ?? "");
      if (u.ok) unidade = u.unidade;
      else campos[`queixa:${q.id}:unidade`] = u.mensagem;
    }
    queixas.push({ id: q.id, texto, medida, unidade });
  }

  const observacao = e.observacao.trim();
  if (observacao.length > LIMITE_OBSERVACAO) campos.observacao = `Use até ${LIMITE_OBSERVACAO} letras.`;

  if (Object.keys(campos).length || Object.keys(respostasErros).length || !periodo || !e.anamnese || (!e.formulario && !semFormulario)) {
    return { ok: false, erros: { campos, respostas: respostasErros } };
  }
  const plano = [...rotinas, ...abas].map((i, ordem) => ({ ...i, ordem }));
  return {
    ok: true,
    valores: {
      cadastro,
      inicio: periodo.inicio,
      fim: periodo.fim,
      modalidade: e.modalidade,
      tipoAtendimentoId: e.tipoAtendimentoId,
      anamneseId: e.anamneseId,
      anamneseVersaoId: e.anamnese.versaoId,
      // Sem formulario: o atendimento nasce sem foto do formulario (a paciente ve so o plano).
      formularioId: semFormulario ? null : e.formularioId,
      formularioVersaoId: semFormulario ? null : e.formulario!.versaoId,
      tiposAcomp: e.modalidade === "consulta" ? [] : [...new Set(e.tiposAcomp)],
      respostas,
      plano,
      observacao: observacao ? { id: idObservacao, texto: observacao } : null,
      agendamentos,
      queixas,
    },
  };
}

// ---------- gravacao ----------

export type EtapaNovoAtendimento =
  | "paciente"
  | "atendimento"
  | "fotos"
  | "anamnese"
  | "plano"
  | "tipos"
  | "agendamentos"
  | "queixas"
  | "anotacao"
  | "convite";

export const ETAPAS: EtapaNovoAtendimento[] = ["paciente", "atendimento", "fotos", "anamnese", "plano", "tipos", "agendamentos", "queixas", "anotacao", "convite"];

export type ProgressoNovoAtendimento = {
  pacienteId?: string;
  acompanhamentoId?: string;
  fotos?: true;
  anamnese?: true;
  plano?: true;
  tipos?: true;
  agendamentos?: true;
  queixas?: true;
  anotacao?: true;
  token?: string;
};

export type ResultadoNovoAtendimento = {
  progresso: ProgressoNovoAtendimento;
  falha?: { etapa: EtapaNovoAtendimento; mensagem: string };
};

/** A etapa ja foi feita (ou nao se aplica a este atendimento)? */
export function etapaFeita(etapa: EtapaNovoAtendimento, p: ProgressoNovoAtendimento, v: NovoAtendimentoValido): boolean {
  switch (etapa) {
    case "paciente":
      return !!p.pacienteId;
    case "atendimento":
      return !!p.acompanhamentoId;
    case "convite":
      return !v.cadastro || !!p.token;
    default:
      return !!p[etapa];
  }
}

/**
 * SaaS: grava tudo de uma vez pela acao novoAtendimento.executar (uma transacao). Se o servidor
 * recusa, nada fica gravado e volta a etapa que falhou com a mensagem de producao; chamar de novo
 * repete do zero. `pacienteExistente` e a paciente ja cadastrada. A autora da observacao e quem
 * respondeu a anamnese saem da conta logada no servidor (nao da tela).
 */
export async function executarNovoAtendimento(
  sb: SupabaseClient,
  v: NovoAtendimentoValido,
  pacienteExistente: string | null,
  anterior: ProgressoNovoAtendimento = {},
  _operadora: string | null = null,
): Promise<ResultadoNovoAtendimento> {
  try {
    const r = await sb.chamar<ResultadoNovoAtendimento>("novoAtendimento.executar", { paciente_id: pacienteExistente, valores: v });
    return { progresso: { ...anterior, ...r.progresso }, ...(r.falha ? { falha: r.falha } : {}) };
  } catch (e) {
    const etapa = ETAPAS.find((x) => !etapaFeita(x, anterior, v)) ?? "atendimento";
    return { progresso: anterior, falha: { etapa, mensagem: mensagemDaApi(e, "Não consegui salvar. Confira a internet e tente de novo.") } };
  }
}

// ---------- paciente ja cadastrada: o que a pagina traz pronto ----------

export type BaseNovoAtendimento = {
  ficha: Ficha;
  /** Itens ativos do atendimento mais recente que tem plano (rotinas e abas). */
  planoAnterior: ItemPlano[];
  /** Tipos de acompanhamento do atendimento mais recente que tem algum. */
  tiposAnteriores: string[];
  /** Respostas da anamnese do atendimento mais recente que tem respostas (a tela filtra pelo que serve). */
  respostasAnteriores: Respostas;
  /** Queixas que ela ja tem (ativas). */
  queixasAtivas: { id: string; texto: string }[];
};

type LinhaItem = {
  id: string;
  acompanhamento_id: string;
  tipo: "rotina" | "aba";
  aba_id: string | null;
  categoria: Categoria | null;
  titulo: string | null;
  detalhe: string | null;
  frequencia: Frequencia;
  vezes_semana: number | null;
  horario: string | null;
  ativo: boolean;
  ordem: number | null;
  duracao: string | null;
};

const objeto = (x: unknown): Respostas => (x && typeof x === "object" && !Array.isArray(x) ? (x as Respostas) : {});

/**
 * null quando a paciente nao existe (ou e de outra clinica). Lanca erro se a leitura falhar.
 * SaaS: as cinco leituras de producao vem juntas da acao novoAtendimento.base; a escolha do
 * atendimento de origem (plano, tipos e anamnese) continua aqui, igual a producao.
 */
export async function carregarBaseNovoAtendimento(sb: SupabaseClient, pacienteId: string, hoje: string = hojeSP()): Promise<BaseNovoAtendimento | null> {
  const dados = await sb.chamar<
    | (Omit<DadosFicha, "itens"> & {
        itens: LinhaItem[];
        tipos: { acompanhamento_id: string; tipo_id: string }[];
        anamneses: { acompanhamento_id: string; respostas: unknown }[];
        queixas: { id: string; texto: string; criada_em: string }[];
      })
    | null
  >("novoAtendimento.base", { id: pacienteId });
  if (!dados) return null;
  // Os itens daqui sao o plano inteiro dos atendimentos (para copiar); a ficha so le os campos de adesao.
  const ficha = montarFicha({ ...dados, itens: dados.itens.map((i) => ({ ...i, paciente_id: pacienteId })) }, hoje);
  const { itens, tipos, anamneses, queixas } = dados;
  // linhaDoTempo ja vem do mais recente para o mais antigo.
  const ordem = ficha.linhaDoTempo.map((a) => a.id);
  const origemPlano = ordem.find((id) => itens.some((i) => i.acompanhamento_id === id));
  const origemTipos = ordem.find((id) => tipos.some((t) => t.acompanhamento_id === id));
  const origemAnamnese = ordem
    .map((id) => anamneses.find((l) => l.acompanhamento_id === id && Object.keys(objeto(l.respostas)).length > 0))
    .find(Boolean);
  return {
    ficha,
    planoAnterior: ordenarPlano(itens.filter((i) => i.acompanhamento_id === origemPlano)).map((l) => ({
      id: l.id,
      tipo: l.tipo,
      abaId: l.aba_id,
      categoria: l.categoria,
      titulo: l.titulo,
      detalhe: l.detalhe,
      frequencia: l.frequencia,
      vezesSemana: l.vezes_semana,
      horario: l.horario ? l.horario.slice(0, 5) : null,
      ativo: true,
      ordem: l.ordem,
      duracao: l.duracao,
    })),
    tiposAnteriores: tipos.filter((t) => t.acompanhamento_id === origemTipos).map((t) => t.tipo_id).sort(),
    respostasAnteriores: origemAnamnese ? objeto(origemAnamnese.respostas) : {},
    queixasAtivas: [...queixas].sort((a, b) => (a.criada_em < b.criada_em ? -1 : a.criada_em > b.criada_em ? 1 : 0)).map((q) => ({ id: q.id, texto: q.texto })),
  };
}
