"use client";

import { useEffect } from "react";
import { confirmarSaida, temAlteracaoNaoSalva } from "@/lib/guarda-saida";

/**
 * Monta uma vez no layout do painel. Intercepta cliques em links internos (fase
 * de captura, antes do Link do Next) e, se houver consulta não salva, confirma a
 * saída; se a pessoa recusar, cancela o clique. Fica dormente quando não há nada
 * pendente. Busca e Sair (que navegam por router) chamam confirmarSaida direto.
 */
export function GuardaSaida() {
  useEffect(() => {
    const aoClicar = (e: MouseEvent) => {
      // Clique comum com o botão esquerdo (deixa passar ctrl/cmd/clique do meio: abrem noutra aba).
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      if (!temAlteracaoNaoSalva()) return;
      const a = (e.target as HTMLElement | null)?.closest?.("a[href]") as HTMLAnchorElement | null;
      if (!a || a.target === "_blank" || a.hasAttribute("download")) return;
      const href = a.getAttribute("href") ?? "";
      if (!href || href.startsWith("#")) return;
      const url = new URL(a.href, window.location.href);
      if (url.origin !== window.location.origin) return; // link externo: o beforeunload cuida
      // Mesma página (só muda hash/query igual): não é sair.
      if (url.pathname === window.location.pathname && url.search === window.location.search) return;
      if (!confirmarSaida()) {
        e.preventDefault();
        e.stopPropagation();
      }
    };
    document.addEventListener("click", aoClicar, true);
    return () => document.removeEventListener("click", aoClicar, true);
  }, []);
  return null;
}
