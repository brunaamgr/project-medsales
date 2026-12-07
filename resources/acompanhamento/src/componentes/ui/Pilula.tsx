import type { ReactNode } from "react";

export type TomPilula = "ok" | "atencao" | "alerta" | "info";

export function Pilula({ tom, children }: { tom: TomPilula; children: ReactNode }) {
  return (
    <span
      style={{
        display: "inline-block",
        padding: "3px 10px",
        borderRadius: 999,
        fontSize: 12,
        fontWeight: 600,
        color: `var(--${tom}-texto, var(--${tom}))`,
        background: `color-mix(in srgb, var(--${tom}) 12%, white)`,
      }}
    >
      {children}
    </span>
  );
}
