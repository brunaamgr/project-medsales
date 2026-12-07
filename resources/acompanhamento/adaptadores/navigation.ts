// next/navigation (ADR 0013): mesmo uso nas telas copiadas, com navegação de página inteira.
import { caminhoDoLegado, caminhoDoSaaS } from "./contexto";

export function usePathname(): string {
  return caminhoDoLegado(window.location.pathname);
}

export function useRouter() {
  return {
    push: (href: string) => window.location.assign(caminhoDoSaaS(href)),
    replace: (href: string) => window.location.replace(caminhoDoSaaS(href)),
    back: () => window.history.back(),
    refresh: () => window.location.reload(),
    prefetch: () => {},
  };
}

export function useSearchParams(): URLSearchParams {
  return new URLSearchParams(window.location.search);
}

/** Parâmetros da rota ([id] etc.), preenchidos pela entrada ao escolher a tela. */
let parametros: Record<string, string> = {};
export function definirParametros(p: Record<string, string>): void {
  parametros = p;
}
export function useParams<T extends Record<string, string> = Record<string, string>>(): T {
  return parametros as T;
}

export function redirect(href: string): never {
  window.location.replace(caminhoDoSaaS(href));
  throw new Error("redirect");
}
