"use client";

import type { ComponentProps, ComponentType } from "react";
import { classes } from "./classes";

/**
 * Botao so com icone (editar, duplicar, excluir...), minimalista: cinza, ganha
 * a cor da marca ao passar o mouse (perigo: avermelhado). O nome vai no
 * aria-label e aparece como dica ao parar o mouse em cima.
 */
export function BotaoIcone({
  icone: Icone,
  rotulo,
  dica,
  perigo,
  className,
  ...resto
}: Omit<ComponentProps<"button">, "children" | "aria-label"> & {
  icone: ComponentType<{ size?: number; "aria-hidden"?: boolean | "true" }>;
  /** Nome da acao para o leitor de tela (ex.: `Editar "Consulta clinica"`). */
  rotulo: string;
  /** Dica curta ao parar o mouse (sem ela, o proprio rotulo). */
  dica?: string;
  perigo?: boolean;
}) {
  return (
    <button type="button" className={classes("ui-icone", perigo && "perigo", className)} aria-label={rotulo} title={dica ?? rotulo} {...resto}>
      <Icone size={17} aria-hidden="true" />
    </button>
  );
}

/** Grupo de botoes de icone, alinhado a direita da linha. */
export function AcoesIcone({ children, rotulo }: { children: React.ReactNode; rotulo?: string }) {
  return (
    <div className="ui-icones" role="group" aria-label={rotulo}>
      {children}
    </div>
  );
}
