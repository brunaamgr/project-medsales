// Contexto que a página do SaaS entrega às telas copiadas (window.AC_CONTEXTO, ADR 0013).
export type Contexto = {
  /** Prefixo das telas no SaaS: "/operacao/acompanhamento" (url do módulo Acompanhamento). */
  base: string;
  apiUrl: string;
  csrf: string;
  /** Papel timbrado da receita (AC03c): POST envia; GET e DELETE em {url}/{arquivo}. */
  receituarioModeloUrl: string;
  /** Equipe do SaaS (usuarios e perfis de acesso), no lugar da lista de usuarios do legado. */
  equipeUrl: string;
  /** Nome da pessoa logada (a "operadora" do legado). */
  nome: string;
  /** Nome do cliente e o curto (identidade do cliente). */
  marca: string;
  marcaCurta: string;
  logoUrl: string | null;
  sairUrl: string;
  entrarUrl: string;
  /** Prefixo da Operação copiada ("/operacao"): o agendar embutido abre /operacao/form-nova-consulta. */
  operacaoUrl: string;
  /** Início do painel do cliente no SaaS (PC01: "Painel principal" no menu da conta). */
  inicioUrl: string;
  /** Submódulos liberados ao cliente (ADR 0019): painel, pacientes, atendimento, ficha, configuracoes. */
  telas: string[];
};

declare global {
  interface Window {
    AC_CONTEXTO?: Contexto;
  }
}

export function contexto(): Contexto {
  const c = window.AC_CONTEXTO;
  if (!c) throw new Error("Página do Acompanhamento sem contexto.");
  return c;
}

/** O cliente tem este submódulo do Acompanhamento (ADR 0019)? Sem ele, o link some da tela. */
export function temTela(tela: string): boolean {
  return contexto().telas.includes(tela);
}

/** Caminho do legado ("/painel/x", "/paciente/x", "/entrar") no endereço do SaaS. Externo e âncora ficam iguais. */
export function caminhoDoSaaS(href: string): string {
  if (!href.startsWith("/") || href.startsWith("//")) return href;
  const c = contexto();
  if (href === "/entrar" || href.startsWith("/entrar?")) return c.entrarUrl;
  if (href === "/" || href.startsWith("/painel") || href.startsWith("/paciente")) return `${c.base}${href === "/" ? "/painel" : href}`;
  return href;
}

/** Caminho do SaaS ("/operacao/acompanhamento/painel/x") como o legado via ("/painel/x"). */
export function caminhoDoLegado(pathname: string): string {
  const base = contexto().base;
  const resto = pathname.startsWith(base) ? pathname.slice(base.length) : pathname;
  return (resto.replace(/\/+$/, "") || "/painel");
}
