import type { ComponentProps } from "react";
import { caminhoDoSaaS } from "./contexto";

// next/link (ADR 0013): link comum, com o caminho do legado levado para dentro do SaaS.
// Cada tela é uma página do servidor (o login e a permissão são conferidos a cada troca).
type Props = Omit<ComponentProps<"a">, "href"> & { href: string; prefetch?: boolean; replace?: boolean; scroll?: boolean };

export default function Link({ href, prefetch: _p, replace: _r, scroll: _s, ...resto }: Props) {
  return <a href={caminhoDoSaaS(href)} {...resto} />;
}
