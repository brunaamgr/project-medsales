import type { ComponentProps } from "react";
import { Botao } from "./Botao";
import { classes } from "./classes";

/**
 * Acao principal da tela (ex.: "Criar atendimento"): degrade da marca, maiusculas,
 * padding 14 e ocupa o espaco livre da linha de acoes (.ui-acoes).
 */
export function BotaoPrincipal({ className, ...resto }: ComponentProps<"button">) {
  return <Botao variante="primario" className={classes("ui-botao-principal", className)} {...resto} />;
}
