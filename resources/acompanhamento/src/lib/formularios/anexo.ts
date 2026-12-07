// Anexo criado pela doutora (parte Anexos): nome e tipo. Documentos: ela
// envia fotos ou PDF (e pode escrever uma observacao). Numeros: os campos que
// a doutora escolher, cada um com a sua unidade (ex.: Peso em kg). As
// perguntas da aba sao montadas daqui; as que ja foram publicadas e sairam
// ficam escondidas (as respostas continuam no historico).

import { adicionarAba, idUnico, slug } from "./editor";
import type { Aba, FormularioAbas, Pergunta, TipoAnexo } from "./tipos";

export const ID_ARQUIVOS = "arquivos";
export const ID_OBS = "obs";

export type CampoNumero = { id: string; rotulo: string; unidade: string };
export type ConfigAnexo = { tipo: TipoAnexo; campos: CampoNumero[] };

export const ROTULOS_TIPO_ANEXO: Record<TipoAnexo, string> = {
  documentos: "Documentos (foto ou PDF)",
  numeros: "Números",
};

const perguntasDa = (aba: Aba) => aba.secoes.flatMap((s) => s.perguntas);

export function configDoAnexo(aba: Aba): ConfigAnexo {
  const campos = perguntasDa(aba)
    .filter((p) => p.tipo === "numero" && !p.escondida)
    .map((p) => ({ id: p.id, rotulo: p.rotulo, unidade: p.unidade ?? "" }));
  return { tipo: aba.anexo ?? "documentos", campos };
}

/** Monta as perguntas do anexo. `publicadas`: ids que ja sairam numa versao (essas so se escondem). */
export function abaDeAnexo(aba: Aba, cfg: ConfigAnexo, publicadas: Set<string> = new Set()): Aba {
  const novas: Pergunta[] =
    cfg.tipo === "documentos"
      ? [
          { id: ID_ARQUIVOS, tipo: "arquivos", rotulo: "Fotos ou PDF", obrigatoria: true },
          { id: ID_OBS, tipo: "texto_longo", rotulo: "Observação" },
        ]
      : cfg.campos.map((c) => {
          const p: Pergunta = { id: c.id, tipo: "numero", rotulo: c.rotulo };
          if (c.unidade) p.unidade = c.unidade;
          return p;
        });
  const ids = new Set(novas.map((p) => p.id));
  const antigas = perguntasDa(aba)
    .filter((p) => !ids.has(p.id) && publicadas.has(p.id))
    .map(({ obrigatoria: _o, ...p }): Pergunta => ({ ...p, escondida: true }));
  const secao = aba.secoes[0];
  return {
    ...aba,
    anexo: cfg.tipo,
    frequencia: "quando",
    secoes: [{ id: secao?.id ?? "perguntas", titulo: secao?.titulo ?? aba.titulo, perguntas: [...novas, ...antigas] }],
  };
}

export function configurarAnexo(form: FormularioAbas, abaId: string, cfg: ConfigAnexo, publicadas?: Set<string>): FormularioAbas {
  return { ...form, abas: form.abas.map((a) => (a.id === abaId ? abaDeAnexo(a, cfg, publicadas) : a)) };
}

/** Anexo novo no fim, ja como documentos. */
export function adicionarAnexo(form: FormularioAbas, reservados: Iterable<string> = []): { form: FormularioAbas; id: string } {
  const r = adicionarAba(form, "Novo anexo", reservados);
  return { form: configurarAnexo(r.form, r.id, { tipo: "documentos", campos: [] }), id: r.id };
}

/** Campo de numero novo, com id que nao repete nenhum que o anexo ja teve. */
export function novoCampo(aba: Aba, rotulo = "Novo campo"): CampoNumero {
  const usados = perguntasDa(aba).map((p) => p.id);
  return { id: idUnico(slug(rotulo, "campo"), [...usados, ID_ARQUIVOS, ID_OBS]), rotulo, unidade: "" };
}
