// No legado o nome da doutora estava escrito no código ("Dra. Mychelle Amaral",
// "Dra. Mychelle"). No SaaS (ADR 0013) vem da identidade do cliente: nome e nome curto.
import { contexto } from "../../adaptadores/contexto";

export function nomeDaMarca(): string {
  return contexto().marca;
}

export function nomeCurtoDaMarca(): string {
  return contexto().marcaCurta;
}
