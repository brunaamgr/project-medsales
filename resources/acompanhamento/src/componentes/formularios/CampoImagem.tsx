"use client";

import { useRef, useState } from "react";
import { FotoAssinada } from "@/componentes/paciente/FotoAssinada";
import { idsDescricao, type ImagensResposta, type PropsCampo } from "./comum";
import { AjudaErro, TextoRotulo } from "./Rotulo";

/**
 * "Enviar imagem". Com `imagens` (app da paciente), o arquivo sobe na hora
 * para a pasta respostas dela e o valor da resposta vira o caminho; a
 * miniatura abre por link temporario. Sem `imagens` (previa no editor), a
 * escolha fica so na tela: nada e enviado nem salvo.
 */
export function CampoImagem({
  pergunta: p,
  valor,
  onChange,
  idBase,
  erro,
  imagens,
}: PropsCampo & { imagens?: ImagensResposta }) {
  const { idAjuda, idErro, descritoPor } = idsDescricao(idBase, p, erro);
  const idCampo = `${idBase}-campo`;
  const [nomeLocal, setNomeLocal] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const [falha, setFalha] = useState<string | null>(null);
  const trava = useRef(false);
  const enviada = typeof valor === "string" && valor !== "";

  async function escolher(f: File) {
    setNomeLocal(f.name);
    if (!imagens || trava.current) return;
    trava.current = true;
    setEnviando(true);
    setFalha(null);
    imagens.aoMudarEnvio?.(true);
    try {
      onChange(await imagens.enviar(f));
    } catch (e) {
      setNomeLocal(null);
      setFalha(e instanceof Error && e.message ? e.message : "Não consegui enviar a imagem. Tente de novo.");
    } finally {
      trava.current = false;
      setEnviando(false);
      imagens.aoMudarEnvio?.(false);
    }
  }

  return (
    <div className="fm-pergunta">
      <span id={`${idBase}-rotulo`} className="fm-rotulo">
        <TextoRotulo pergunta={p} />
      </span>
      {imagens && enviada ? (
        <div className="fm-imagem-miniatura">
          <FotoAssinada caminho={valor as string} alt={p.rotulo} obterUrl={imagens.url} altura={140} />
        </div>
      ) : null}
      <label htmlFor={idCampo} className="fm-imagem">
        <input
          id={idCampo}
          type="file"
          accept="image/jpeg,image/png,image/webp,image/heic,image/heif"
          className="sr-only"
          aria-labelledby={`${idBase}-rotulo`}
          aria-describedby={descritoPor}
          aria-invalid={erro ? true : undefined}
          aria-required={p.obrigatoria ? true : undefined}
          disabled={enviando}
          onChange={(e) => {
            const f = e.target.files?.[0];
            e.target.value = "";
            if (f) void escolher(f);
          }}
        />
        <span className="fm-imagem-botao">{enviada ? "Trocar imagem" : "Escolher imagem"}</span>
        <span className="fm-imagem-nome" role={imagens ? "status" : undefined}>
          {enviando ? "Enviando a imagem…" : (nomeLocal ?? (enviada ? "Imagem enviada" : "Nenhuma imagem escolhida"))}
        </span>
      </label>
      {imagens && enviada && !enviando ? (
        <button type="button" className="fm-imagem-tirar" onClick={() => onChange(undefined)}>
          Tirar a imagem
        </button>
      ) : null}
      {falha ? (
        <p role="alert" className="fm-erro">
          {falha}
        </p>
      ) : null}
      <AjudaErro pergunta={p} erro={erro} idAjuda={idAjuda} idErro={idErro} />
    </div>
  );
}
