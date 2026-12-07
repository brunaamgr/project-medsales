// Respostas da paciente nas abas do formulario (09): a paciente responde
// (responderAba) e a equipe le o historico por aba (carregarRespostasEquipe).
// Uma linha por foto do formulario, aba e periodo (dia, segunda-feira, dia 1
// do mes ou o inicio do atendimento). A resposta leva a versao da foto
// ABERTA; trocar o formulario fecha a foto e as respostas antigas ficam
// ligadas a ela.
//
// SaaS (ADR 0013): o AC04a traz a parte da equipe que a ficha usa (historico por aba, respostas
// recentes e novos eventos), igual a de producao, lida pela acao ficha.respostas. Responder pelo
// app e as imagens chegam com o app da paciente (AC07).
import type { SupabaseClient } from "@supabase/supabase-js";
import type { Aba, Pergunta, Respostas } from "@/lib/formularios/tipos";
import type { Frequencia } from "@/lib/nutri/adesao";
import type { Marcador } from "@/lib/nutri/tipos";
import { caminhoImagemValido } from "@/lib/formularios/validar";
import { dataBr } from "./exame";
import { normalizarFormulario } from "./modelos-form";

const respostasDe = (x: unknown): Respostas => (x && typeof x === "object" && !Array.isArray(x) ? (x as Respostas) : {});

// ---------- equipe: historico por aba ----------

/** Foto do formulario de um atendimento, aberta (ate null) ou fechada. */
export type FotoEquipe = { id: string; acompanhamento_id: string; versao_id: string; form: unknown; desde: string; ate: string | null };
export type LinhaRespostaEquipe = { atend_formulario_id: string; aba_id: string; periodo: string; registro?: number; respostas: unknown };

export type SerieNumerica = {
  id: string;
  rotulo: string;
  unidade: string | null;
  /** Faixa fixa do eixo para escalas (1 a 5, 0 a 10); null para numero livre. */
  faixa: [number, number] | null;
  atual: Marcador;
  historico: Marcador[];
};
/** Uma resposta com a pergunta da versao em que foi dada. */
export type RespostaTexto = { periodo: string; quando: string; pergunta: Pergunta; valor: unknown };
export type ListaTexto = { id: string; rotulo: string; /** Mais recente primeiro. */ respostas: RespostaTexto[] };
/** caminho null: o valor nao e o caminho exato de uma imagem da propria paciente (nao pede link). */
export type ImagemResposta = { periodo: string; quando: string; caminho: string | null };
export type ListaImagens = { id: string; rotulo: string; /** Mais recente primeiro. */ imagens: ImagemResposta[] };

export type HistoricoAba = {
  /** formulario + aba: o id da aba so vale dentro do mesmo formulario. */
  chave: string;
  abaId: string;
  titulo: string;
  formulario: string;
  /** A aba esta no formulario em uso (a foto aberta mais recente). */
  emUso: boolean;
  /** E um evento (nao e anexo pronto nem a parte de rotinas): entra em "Eventos recentes" no Resumo. */
  evento?: boolean;
  /** Linhas de resposta com algum valor. */
  respostas: number;
  numericas: SerieNumerica[];
  textos: ListaTexto[];
  imagens: ListaImagens[];
};

/** Uma resposta recente da paciente (aba + periodo) para a ficha. */
export type RespostaRecente = { chave: string; titulo: string; periodo: string; quando: string; destaques: string[] };

function curto(v: unknown): string | null {
  let t: string;
  if (typeof v === "string") t = v.trim();
  else if (typeof v === "number" && Number.isFinite(v)) t = String(v);
  else if (typeof v === "boolean") t = v ? "Sim" : "Não";
  else if (Array.isArray(v)) t = v.filter((x) => typeof x === "string" || typeof x === "number").join(", ");
  else return null;
  if (!t) return null;
  return t.length > 80 ? `${t.slice(0, 79)}…` : t;
}

/** As `n` respostas mais recentes (por aba e periodo), com ate 3 destaques cada. */
export function respostasRecentes(historico: HistoricoAba[], n = 5): RespostaRecente[] {
  const linhas = new Map<string, RespostaRecente>();
  const linha = (h: HistoricoAba, periodo: string, quando?: string) => {
    const chave = `${h.chave}\u0000${periodo}`;
    const l = linhas.get(chave) ?? { chave, titulo: h.titulo, periodo, quando: quando ?? dataBr(periodo), destaques: [] };
    if (quando) l.quando = quando;
    linhas.set(chave, l);
    return l;
  };
  for (const h of historico) {
    for (const s of h.numericas) for (const m of s.historico) if (m.data_coleta) linha(h, m.data_coleta).destaques.push(`${s.rotulo}: ${m.valor}`);
    for (const t of h.textos)
      for (const r of t.respostas) {
        const v = curto(r.valor);
        const l = linha(h, r.periodo, r.quando);
        if (v) l.destaques.push(`${t.rotulo}: ${v}`);
      }
    for (const im of h.imagens) for (const r of im.imagens) linha(h, r.periodo, r.quando).destaques.push(`${im.rotulo}: imagem enviada`);
  }
  return [...linhas.values()]
    .sort((a, b) => comparar(b.periodo, a.periodo) || comparar(a.chave, b.chave))
    .slice(0, n)
    .map((l) => ({ ...l, destaques: l.destaques.slice(0, 3) }));
}

/**
 * Novos eventos (Resumo): quantos registros de evento ela fez depois da ultima
 * consulta (sem consulta: desde o inicio do atendimento, `inclusivo`). Anexos e
 * rotinas do formulario nao contam. Sem data de corte: 0.
 */
export function contarNovosEventos(historico: HistoricoAba[], desde: string | null, inclusivo = false): number {
  if (!desde) return 0;
  return respostasRecentes(historico.filter((h) => h.evento !== false), Number.MAX_SAFE_INTEGER).filter((l) => (inclusivo ? l.periodo >= desde : l.periodo > desde)).length;
}

const NUMERICAS = new Set(["escala_0_10", "escala_1_5", "numero"]);
const MESES = ["janeiro", "fevereiro", "março", "abril", "maio", "junho", "julho", "agosto", "setembro", "outubro", "novembro", "dezembro"];

/** Como o periodo aparece na lista: semana, mes ou o dia. */
export function quandoDoPeriodo(periodo: string, frequencia: Frequencia | null): string {
  if (frequencia === "semanal") return `Semana de ${dataBr(periodo)}`;
  if (frequencia === "mensal") return `Mês de ${MESES[Number(periodo.slice(5, 7)) - 1] ?? periodo.slice(5, 7)} de ${periodo.slice(0, 4)}`;
  return dataBr(periodo);
}

const vazioValor = (v: unknown) => v === null || v === undefined || (typeof v === "string" && !v.trim()) || (Array.isArray(v) && !v.length);
const comparar = (a: string, b: string) => (a < b ? -1 : a > b ? 1 : 0);

/**
 * Historico das respostas por aba, para a ficha. Junta as respostas de todas
 * as fotos (abertas e fechadas) pelo formulario e pelo id da aba; cada
 * resposta usa a pergunta da foto em que foi dada (rotulo da versao dela) e
 * o rotulo do grupo vem da resposta mais recente. Perguntas removidas
 * continuam no historico. Abas de bloco (exames, medidas, fotos) nao tem
 * respostas aqui. Imagem: so o VALOR de pergunta de imagem, e so o caminho
 * exato da pasta da propria paciente ganha link.
 */
export function montarRespostasEquipe(e: {
  clinicaId: string;
  pacienteId: string;
  fotos: FotoEquipe[];
  respostas: LinhaRespostaEquipe[];
  versoes: { id: string; formulario_id: string; numero: number }[];
  formularios: { id: string; nome: string }[];
  plano: { acompanhamento_id: string; aba_id: string | null; frequencia: Frequencia }[];
}): HistoricoAba[] {
  const fotos = new Map(e.fotos.map((f) => [f.id, { ...f, abas: normalizarFormulario(f.form).abas }]));
  const formularioDe = new Map(e.versoes.map((v) => [v.id, v.formulario_id]));
  const nomeDe = new Map(e.formularios.map((f) => [f.id, f.nome]));
  const freq = new Map(e.plano.filter((i) => i.aba_id).map((i) => [`${i.acompanhamento_id}\u0000${i.aba_id}`, i.frequencia]));
  const grupoDe = (f: FotoEquipe) => formularioDe.get(f.versao_id) ?? `versao:${f.versao_id}`;
  // Formulario em uso: a foto aberta de "desde" mais recente.
  const emUso = [...fotos.values()].filter((f) => f.ate === null).sort((a, b) => comparar(b.desde, a.desde) || comparar(b.id, a.id))[0] ?? null;

  type Linha = { periodo: string; registro: number; desde: string; foto: string; quando: string; aba: Aba; respostas: Respostas };
  const grupos = new Map<string, { abaId: string; formulario: string; linhas: Linha[] }>();
  for (const r of e.respostas) {
    const f = fotos.get(r.atend_formulario_id);
    const aba = f?.abas.find((a) => a.id === r.aba_id);
    if (!f || !aba || aba.bloco) continue;
    const respostas = respostasDe(r.respostas);
    if (!Object.values(respostas).some((v) => !vazioValor(v))) continue;
    const formulario = grupoDe(f);
    const chave = `${formulario}\u0000${r.aba_id}`;
    const g = grupos.get(chave) ?? { abaId: r.aba_id, formulario, linhas: [] };
    const quando = quandoDoPeriodo(r.periodo, freq.get(`${f.acompanhamento_id}\u0000${r.aba_id}`) ?? null);
    g.linhas.push({ periodo: r.periodo, registro: r.registro ?? 0, desde: f.desde, foto: f.id, quando, aba, respostas });
    grupos.set(chave, g);
  }

  const lista: HistoricoAba[] = [];
  for (const [chave, g] of grupos) {
    // Mais antiga primeiro (periodo, depois a foto mais nova por ultimo).
    const linhas = g.linhas.sort(
      (a, b) => comparar(a.periodo, b.periodo) || comparar(a.desde, b.desde) || comparar(a.foto, b.foto) || (a.registro ?? 0) - (b.registro ?? 0),
    );
    const recente = linhas[linhas.length - 1];
    // Ordem das perguntas: a da versao mais recente respondida; depois as que so existem nas antigas.
    const ordem: string[] = [];
    for (const l of [...linhas].reverse()) for (const s of l.aba.secoes) for (const p of s.perguntas) if (!ordem.includes(p.id)) ordem.push(p.id);
    const series = new Map<string, { pergunta: Pergunta; pontos: Marcador[] }>();
    const textos = new Map<string, { pergunta: Pergunta; respostas: RespostaTexto[] }>();
    const imagens = new Map<string, { pergunta: Pergunta; imagens: ImagemResposta[] }>();
    for (const l of linhas) {
      const perguntas = new Map(l.aba.secoes.flatMap((s) => s.perguntas).map((p) => [p.id, p]));
      for (const [id, valor] of Object.entries(l.respostas)) {
        const p = perguntas.get(id);
        if (!p || p.so_equipe || vazioValor(valor)) continue;
        if (NUMERICAS.has(p.tipo)) {
          if (typeof valor !== "number" || !Number.isFinite(valor)) continue;
          const s = series.get(id) ?? { pergunta: p, pontos: [] };
          s.pergunta = p;
          s.pontos.push({ id: `${l.foto}:${l.periodo}:${l.registro ?? 0}:${id}`, chave: id, nome_original: p.rotulo, valor, unidade: p.unidade ?? null, data_coleta: l.periodo });
          series.set(id, s);
        } else if (p.tipo === "imagem") {
          const im = imagens.get(id) ?? { pergunta: p, imagens: [] };
          im.pergunta = p;
          im.imagens.push({ periodo: l.periodo, quando: l.quando, caminho: caminhoImagemValido(valor, e.clinicaId, e.pacienteId) ? (valor as string) : null });
          imagens.set(id, im);
        } else {
          const t = textos.get(id) ?? { pergunta: p, respostas: [] };
          t.pergunta = p;
          t.respostas.push({ periodo: l.periodo, quando: l.quando, pergunta: p, valor });
          textos.set(id, t);
        }
      }
    }
    const posicao = (id: string) => ordem.indexOf(id);
    const porPosicao = <T,>(m: Map<string, T>) => [...m.entries()].sort(([a], [b]) => posicao(a) - posicao(b));
    lista.push({
      chave,
      abaId: g.abaId,
      titulo: recente.aba.titulo,
      formulario: nomeDe.get(g.formulario) ?? "Formulário",
      emUso: !!emUso && grupoDe(emUso) === g.formulario && emUso.abas.some((a) => a.id === g.abaId),
      evento: !recente.aba.bloco && !recente.aba.anexo && recente.aba.parte !== "rotinas",
      respostas: linhas.length,
      numericas: porPosicao(series).map(([id, s]) => ({
        id,
        rotulo: s.pergunta.rotulo,
        unidade: s.pergunta.unidade ?? null,
        faixa: s.pergunta.tipo === "escala_1_5" ? [1, 5] : s.pergunta.tipo === "escala_0_10" ? [0, 10] : null,
        atual: s.pontos[s.pontos.length - 1],
        historico: s.pontos,
      })),
      textos: porPosicao(textos).map(([id, t]) => ({ id, rotulo: t.pergunta.rotulo, respostas: [...t.respostas].reverse() })),
      imagens: porPosicao(imagens).map(([id, t]) => ({ id, rotulo: t.pergunta.rotulo, imagens: [...t.imagens].reverse() })),
    });
  }

  // Formulario em uso primeiro, na ordem das abas dele; depois os outros, do mais recente ao mais antigo.
  const ordemEmUso = emUso ? emUso.abas.map((a) => a.id) : [];
  const ultimo = (h: HistoricoAba) => grupos.get(h.chave)!.linhas.at(-1)!.periodo;
  return lista.sort((a, b) => {
    if (a.emUso !== b.emUso) return a.emUso ? -1 : 1;
    if (a.emUso) return ordemEmUso.indexOf(a.abaId) - ordemEmUso.indexOf(b.abaId);
    return comparar(ultimo(b), ultimo(a)) || comparar(a.chave, b.chave);
  });
}

/**
 * Equipe: respostas da paciente por aba, de todos os atendimentos e de todas
 * as fotos do formulario (abertas e fechadas). Le so o formulario da
 * paciente e as respostas dela: nunca a anamnese da doutora. Lanca erro se a leitura falhar.
 * SaaS: acao ficha.respostas (o tenant separa as clinicas). O caminho das imagens das respostas
 * so e decidido com o app da paciente (AC07): ate la, nenhuma ganha link ("imagem enviada").
 */
export async function carregarRespostasEquipe(sb: SupabaseClient, pacienteId: string): Promise<HistoricoAba[]> {
  const d = await sb.chamar<{
    fotos: FotoEquipe[];
    respostas: LinhaRespostaEquipe[];
    versoes: { id: string; formulario_id: string; numero: number }[];
    formularios: { id: string; nome: string }[];
    plano: { acompanhamento_id: string; aba_id: string | null; frequencia: Frequencia }[];
  }>("ficha.respostas", { paciente_id: pacienteId });
  return montarRespostasEquipe({ clinicaId: "", pacienteId, ...d });
}
