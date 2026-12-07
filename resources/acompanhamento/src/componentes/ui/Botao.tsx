import type { ComponentProps } from "react";
import { classes } from "./classes";

export type VarianteBotao = "primario" | "secundario" | "perigo";

/** ComponentProps inclui `ref` (React 19 passa ref como prop comum). */
type Props = ComponentProps<"button"> & { variante?: VarianteBotao };

/**
 * Botao do painel. Primario: degrade da marca com texto em maiusculas.
 * Secundario: contorno claro, texto escuro, marca no hover. Perigo: vermelho cheio.
 * O visual mora no CSS (.ui-botao) para ter hover, foco e desativado; `style` de quem chama ainda vence.
 */
export function Botao({ variante = "primario", className, type = "button", ...resto }: Props) {
  return <button type={type} className={classes("ui-botao", variante, className)} {...resto} />;
}
