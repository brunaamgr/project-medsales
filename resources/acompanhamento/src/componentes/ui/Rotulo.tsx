import type { ReactNode } from "react";
import { classes } from "./classes";

/**
 * Rotulo de campo no estilo Mychelle: 11px, maiusculas, espacamento largo, cor da marca.
 * Com `htmlFor` vira <label> ligado ao campo; sem, vira <span> (para usar dentro de um <label>).
 * As maiusculas sao so CSS: o texto lido pelo leitor de tela continua normal.
 */
export function Rotulo({ htmlFor, id, className, children }: { htmlFor?: string; id?: string; className?: string; children: ReactNode }) {
  const nome = classes("ui-rotulo", className);
  return htmlFor ? (
    <label htmlFor={htmlFor} id={id} className={nome}>
      {children}
    </label>
  ) : (
    <span id={id} className={nome}>
      {children}
    </span>
  );
}

/** Subtitulo de grupo (ex.: "Medicações"), 11px maiusculas na cor da marca. */
export function Subtitulo({ nivel = 4, className, children }: { nivel?: 2 | 3 | 4 | 5; className?: string; children: ReactNode }) {
  const Tag = `h${nivel}` as const;
  return <Tag className={classes("ui-subtitulo", className)}>{children}</Tag>;
}
