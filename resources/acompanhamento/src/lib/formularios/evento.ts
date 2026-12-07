// Evento do formulario da paciente (parte Eventos): o nome, se pede data ou
// data e hora, e COMO ela responde (nada, texto, sim/nao, escolher de uma lista
// ou lista livre). As perguntas da aba sao montadas daqui, com ids fixos;
// perguntas antigas do evento ficam escondidas (as respostas ja dadas continuam
// no historico).

import type { Aba, FormularioAbas, Opcao, Pergunta, TipoCampo } from "./tipos";

export const ID_DATA_EVENTO = "ev-data";
export const ID_TEXTO_EVENTO = "ev-texto";
export const ROTULO_TEXTO_EVENTO = "O que aconteceu";

/** Como a paciente responde o evento, além da data. */
export type RespostaEvento = "nenhum" | "texto" | "sim_nao" | "escolha" | "lista";

/** `rotulo`: título do campo/pergunta. `opcoes`: só quando resposta = "escolha". */
export type ConfigEvento = { hora: boolean; resposta: RespostaEvento; rotulo?: string; opcoes?: Opcao[] };

/** Tipo de campo da resposta no modelo (o "nenhum" reaproveita texto_longo, mas escondido). */
const TIPO_DA_RESPOSTA: Record<RespostaEvento, TipoCampo> = {
  nenhum: "texto_longo",
  texto: "texto_longo",
  sim_nao: "sim_nao",
  escolha: "escolha",
  lista: "lista",
};
const RESPOSTA_DO_TIPO: Partial<Record<TipoCampo, RespostaEvento>> = {
  texto: "texto",
  texto_longo: "texto",
  sim_nao: "sim_nao",
  escolha: "escolha",
  lista: "lista",
};

const perguntasDa = (aba: Aba) => aba.secoes.flatMap((s) => s.perguntas);

/** Le a configuracao do evento (evento antigo, sem as perguntas fixas: so data, com texto). */
export function configDoEvento(aba: Aba): ConfigEvento {
  const ps = perguntasDa(aba);
  const data = ps.find((p) => p.id === ID_DATA_EVENTO);
  const resp = ps.find((p) => p.id === ID_TEXTO_EVENTO);
  if (!data) return { hora: false, resposta: "texto", rotulo: ROTULO_TEXTO_EVENTO };
  const hora = !!data.com_hora;
  const rotulo = resp?.rotulo ?? ROTULO_TEXTO_EVENTO;
  if (!resp || resp.escondida) return { hora, resposta: "nenhum", rotulo, opcoes: resp?.opcoes };
  return { hora, resposta: RESPOSTA_DO_TIPO[resp.tipo] ?? "texto", rotulo, opcoes: resp.opcoes };
}

/** A aba ja esta no formato de evento (data fixa, nada mais visivel alem da resposta)? */
export function ehEventoSimples(aba: Aba): boolean {
  const visiveis = perguntasDa(aba).filter((p) => !p.escondida);
  return !aba.bloco && visiveis.some((p) => p.id === ID_DATA_EVENTO) && visiveis.every((p) => p.id === ID_DATA_EVENTO || p.id === ID_TEXTO_EVENTO);
}

/** Monta as perguntas do evento a partir da configuracao. Sempre "quando acontecer". */
export function abaDeEvento(aba: Aba, cfg: ConfigEvento): Aba {
  const data: Pergunta = { id: ID_DATA_EVENTO, tipo: "data", rotulo: cfg.hora ? "Data e hora" : "Data", obrigatoria: true };
  if (cfg.hora) data.com_hora = true;
  const temResposta = cfg.resposta !== "nenhum";
  const resp: Pergunta = { id: ID_TEXTO_EVENTO, tipo: TIPO_DA_RESPOSTA[cfg.resposta], rotulo: cfg.rotulo ?? ROTULO_TEXTO_EVENTO };
  if (cfg.resposta === "escolha") resp.opcoes = cfg.opcoes ?? [];
  if (!temResposta) resp.escondida = true;
  const antigas = perguntasDa(aba)
    .filter((p) => p.id !== ID_DATA_EVENTO && p.id !== ID_TEXTO_EVENTO)
    .map(({ obrigatoria: _o, ...p }): Pergunta => ({ ...p, escondida: true }));
  // A resposta escondida que nunca existiu nao precisa ficar no modelo.
  const tinhaResp = perguntasDa(aba).some((p) => p.id === ID_TEXTO_EVENTO);
  const perguntas = [data, ...(temResposta || tinhaResp ? [resp] : []), ...antigas];
  const secao = aba.secoes[0];
  return { ...aba, frequencia: "quando", secoes: [{ id: secao?.id ?? "perguntas", titulo: secao?.titulo ?? aba.titulo, perguntas }] };
}

export function configurarEvento(form: FormularioAbas, abaId: string, cfg: ConfigEvento): FormularioAbas {
  return { ...form, abas: form.abas.map((a) => (a.id === abaId ? abaDeEvento(a, cfg) : a)) };
}
