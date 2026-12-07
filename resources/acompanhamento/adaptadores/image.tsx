import type { ComponentProps } from "react";

// next/image (ADR 0013): <img> comum; as opções de otimização do Next não se aplicam.
type Props = Omit<ComponentProps<"img">, "src" | "alt"> & { src: string; alt: string; unoptimized?: boolean; priority?: boolean; fill?: boolean };

export default function Image({ unoptimized: _u, priority: _p, fill: _f, ...resto }: Props) {
  return <img {...resto} />;
}
