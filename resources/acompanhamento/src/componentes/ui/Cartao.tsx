import type { ComponentProps } from "react";
import { classes } from "./classes";

/** Cartao branco, borda clara, raio 14 e sombra leve (padding 28, 20 no celular). */
export function Cartao({ className, ...resto }: ComponentProps<"div">) {
  return <div className={classes("ui-cartao", className)} {...resto} />;
}
