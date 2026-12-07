"use client";

import { useState } from "react";
import { FileText, X } from "lucide-react";
import { MAX_ARQUIVOS } from "@/lib/formularios/validar";
import { abrirArquivo, idsDescricao, type ImagensResposta, type PropsCampo } from "./comum";
import { AjudaErro, TextoRotulo } from "./Rotulo";

const ehPdf = (c: string) => /\.pdf$/i.test(c);

/**
 * Anexo de documentos: fotos ou PDF, varios de uma vez. Cada arquivo sobe na
 * hora para a pasta respostas dela e o valor vira a lista de caminhos. Sem
 * `imagens` (previa no editor), so mostra o botao: nada e enviado.
 */
export function CampoArquivos({ pergunta: p, valor, onChange, idBase, erro, imagens }: PropsCampo & { imagens?: ImagensResposta }) {
  const { idAjuda, idErro, descritoPor } = idsDescricao(idBase, p, erro);
  const idCampo = `${idBase}-campo`;
  const lista = Array.isArray(valor) ? (valor as unknown[]).filter((x): x is string => typeof x === "string") : [];
  const [enviando, setEnviando] = useState(0);
  const [falha, setFalha] = useState<string | null>(null);
  const cheio = lista.length + enviando >= MAX_ARQUIVOS;

  async function escolher(arquivos: File[]) {
    const enviar = imagens?.enviarArquivo ?? imagens?.enviar;
    if (!enviar) return;
    const cabe = arquivos.slice(0, Math.max(0, MAX_ARQUIVOS - lista.length - enviando));
    setFalha(null);
    // Cada envio soma ao que ja subiu nesta escolha.
    let acumulado = lista;
    for (const f of cabe) {
      setEnviando((n) => n + 1);
      imagens?.aoMudarEnvio?.(true);
      try {
        const caminho = await enviar(f);
        acumulado = [...acumulado, caminho];
        onChange(acumulado);
      } catch (e) {
        setFalha(e instanceof Error && e.message ? e.message : "Não consegui enviar o arquivo. Tente de novo.");
      } finally {
        setEnviando((n) => n - 1);
        imagens?.aoMudarEnvio?.(false);
      }
    }
  }

  function abrir(c: string) {
    if (imagens) abrirArquivo(imagens.url, c);
  }

  return (
    <div className="fm-pergunta">
      <span id={`${idBase}-rotulo`} className="fm-rotulo">
        <TextoRotulo pergunta={p} />
      </span>
      {lista.length ? (
        <ul className="fm-arquivos" aria-label="Arquivos enviados">
          {lista.map((c, i) => (
            <li key={c} className="fm-arquivos-item">
              <FileText size={16} aria-hidden="true" />
              <button type="button" className="fm-arquivos-abrir" onClick={() => abrir(c)}>
                {ehPdf(c) ? `PDF ${i + 1}` : `Foto ${i + 1}`}
              </button>
              <button
                type="button"
                className="fm-lista-tirar"
                aria-label={`Tirar ${ehPdf(c) ? "PDF" : "foto"} ${i + 1}`}
                onClick={() => {
                  const resto = lista.filter((x) => x !== c);
                  onChange(resto.length ? resto : undefined);
                }}
              >
                <X size={15} aria-hidden="true" />
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      {cheio ? null : (
        <label htmlFor={idCampo} className="fm-imagem">
          <input
            id={idCampo}
            type="file"
            multiple
            accept="image/jpeg,image/png,image/webp,image/heic,image/heif,application/pdf,.heic,.heif,.pdf"
            className="sr-only"
            aria-labelledby={`${idBase}-rotulo`}
            aria-required={p.obrigatoria ? true : undefined}
            aria-describedby={descritoPor}
            aria-invalid={erro ? true : undefined}
            disabled={!imagens}
            onChange={(e) => {
              const fs = Array.from(e.target.files ?? []);
              e.target.value = "";
              void escolher(fs);
            }}
          />
          <span className="fm-imagem-botao">{lista.length ? "+ Enviar mais" : "Enviar foto ou PDF"}</span>
          <span className="fm-imagem-nome" role={imagens ? "status" : undefined}>
            {enviando ? "Enviando…" : lista.length ? null : "Pode escolher mais de um arquivo."}
          </span>
        </label>
      )}
      {falha ? (
        <p role="alert" className="fm-erro">
          {falha}
        </p>
      ) : null}
      <AjudaErro pergunta={p} erro={erro} idAjuda={idAjuda} idErro={idErro} />
    </div>
  );
}
