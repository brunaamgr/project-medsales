"use client";

import { useEffect, useRef, useState } from "react";

// Foto privada: o link temporario (10 min) so e pedido quando a foto chega
// perto da tela. Se o link vencer ou falhar, a pessoa toca para tentar de novo.
type Props = {
  caminho: string;
  alt: string;
  obterUrl: (caminho: string) => Promise<string>;
  /** Altura da caixa; a largura acompanha o espaco disponivel. */
  altura?: number;
};

export function FotoAssinada({ caminho, alt, obterUrl, altura = 160 }: Props) {
  const caixa = useRef<HTMLDivElement>(null);
  const [visivel, setVisivel] = useState(false);
  const [url, setUrl] = useState<string | null>(null);
  const [erro, setErro] = useState(false);
  const [tentativa, setTentativa] = useState(0);

  useEffect(() => {
    const el = caixa.current;
    if (!el) return;
    if (typeof IntersectionObserver === "undefined") {
      // Sem observador (navegador antigo ou testes): pede logo.
      // eslint-disable-next-line react-hooks/set-state-in-effect
      setVisivel(true);
      return;
    }
    const obs = new IntersectionObserver(
      (entradas) => {
        if (entradas.some((e) => e.isIntersecting)) {
          setVisivel(true);
          obs.disconnect();
        }
      },
      { rootMargin: "200px" },
    );
    obs.observe(el);
    return () => obs.disconnect();
  }, []);

  useEffect(() => {
    if (!visivel) return;
    let vivo = true;
    obterUrl(caminho).then(
      (u) => {
        if (vivo) setUrl(u);
      },
      () => {
        if (vivo) setErro(true);
      },
    );
    return () => {
      vivo = false;
    };
  }, [visivel, caminho, obterUrl, tentativa]);

  function tentarDeNovo() {
    setErro(false);
    setUrl(null);
    setTentativa((t) => t + 1);
  }

  return (
    <div ref={caixa} className="foto-caixa" style={{ height: altura }}>
      {erro ? (
        <button type="button" onClick={tentarDeNovo} className="foto-erro">
          Não consegui abrir a foto. Tocar para tentar de novo.
        </button>
      ) : url ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img src={url} alt={alt} loading="lazy" decoding="async" onError={() => setErro(true)} />
      ) : (
        <span className="foto-carregando" aria-label="Carregando a foto" role="status" />
      )}
    </div>
  );
}
