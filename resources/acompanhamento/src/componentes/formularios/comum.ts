import type { Pergunta } from "@/lib/formularios/tipos";

/** Props comuns de todo campo de pergunta. */
export type PropsCampo = {
  pergunta: Pergunta;
  valor: unknown;
  /** undefined (ou lista vazia, ou texto vazio) tira a resposta. */
  onChange: (v: unknown) => void;
  /** Base unica para ids e names (useId do formulario + id da pergunta). */
  idBase: string;
  erro?: string;
};

export function idsDescricao(idBase: string, p: Pergunta, erro?: string) {
  const idAjuda = `${idBase}-ajuda`;
  const idErro = `${idBase}-erro`;
  const descritoPor = [p.ajuda ? idAjuda : null, erro ? idErro : null].filter(Boolean).join(" ") || undefined;
  return { idAjuda, idErro, descritoPor };
}

/**
 * Envio e leitura das imagens de "Enviar imagem" (so no app da paciente).
 * `enviar` sobe o arquivo e devolve o caminho; `url` da o link temporario;
 * `aoMudarEnvio` avisa quem envolve o formulario enquanto uma imagem sobe.
 */
export type ImagensResposta = {
  enviar: (arquivo: File) => Promise<string>;
  /** Anexo de documentos (foto ou PDF). Sem isto, usa `enviar` (so imagem). */
  enviarArquivo?: (arquivo: File) => Promise<string>;
  url: (caminho: string) => Promise<string>;
  aoMudarEnvio?: (enviando: boolean) => void;
};

/**
 * Abre um arquivo da paciente numa aba nova. A aba abre ja no clique (o
 * Safari bloqueia janela aberta depois de esperar) e recebe o link temporario.
 */
export function abrirArquivo(obterUrl: (caminho: string) => Promise<string>, caminho: string) {
  const janela = window.open("", "_blank");
  void obterUrl(caminho)
    .then((u) => {
      if (janela) janela.location.href = u;
      else window.open(u, "_blank", "noopener");
    })
    .catch(() => janela?.close());
}
