import { somarDias } from "./datas";
import type { Registro } from "./tipos";

/** Dias seguidos com feito=true terminando hoje (ou ontem, se hoje ainda nao foi marcado). */
export function sequenciaAtual(registrosDoItem: Registro[], hoje: string): number {
  const dias = new Set(registrosDoItem.filter((r) => r.feito).map((r) => r.data));
  let dia = dias.has(hoje) ? hoje : somarDias(hoje, -1);
  let n = 0;
  while (dias.has(dia)) {
    n++;
    dia = somarDias(dia, -1);
  }
  return n;
}
