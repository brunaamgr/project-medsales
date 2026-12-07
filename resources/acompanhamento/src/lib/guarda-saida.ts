// Guarda de saída: enquanto a consulta tem algo preenchido e não salvo, qualquer
// saída da página (link do menu, Configurações, busca, Sair) pede confirmação,
// para não perder a consulta inteira. O beforeunload do navegador só cobre
// fechar/recarregar a aba; a navegação interna do Next não dispara ele.

const AVISO = "Você tem uma consulta não salva. Se sair agora, vai perder o que preencheu. Quer sair mesmo assim?";

// A consulta registra aqui uma função que diz se há algo não salvo no momento.
let estaSujo: (() => boolean) | null = null;

/** A página da consulta chama isto ao montar (e com null ao desmontar). */
export function registrarGuardaSaida(fn: (() => boolean) | null): void {
  estaSujo = fn;
}

/** Há uma consulta com algo não salvo agora? */
export function temAlteracaoNaoSalva(): boolean {
  return !!estaSujo && estaSujo();
}

/** true = pode sair (nada pendente, ou a pessoa confirmou que quer perder). */
export function confirmarSaida(): boolean {
  if (!temAlteracaoNaoSalva()) return true;
  if (typeof window === "undefined") return true;
  return window.confirm(AVISO);
}
