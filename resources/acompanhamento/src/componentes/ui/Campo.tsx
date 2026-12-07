import type { ReactNode } from "react";

export function Campo({
  rotulo,
  dica,
  erro,
  idErro,
  children,
}: {
  rotulo: string;
  dica?: string;
  /** Mensagem de erro, mostrada fora do rotulo; ligue o campo a ela com aria-describedby={idErro}. */
  erro?: string;
  idErro?: string;
  children: ReactNode;
}) {
  return (
    <div className="ui-campo">
      <label className="ui-campo-rotulo">
        <span className="ui-rotulo">{rotulo}</span>
        {children}
        {dica ? <small className="ui-dica">{dica}</small> : null}
      </label>
      {erro ? (
        <p id={idErro} role="alert" className="ui-erro">
          {erro}
        </p>
      ) : null}
    </div>
  );
}
