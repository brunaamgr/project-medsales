// Regras puras da barra do painel (testadas sem montar a tela).

export type ItemNav = { href: string; rotulo: string };

export const ITENS_NAV: ItemNav[] = [
  { href: "/painel", rotulo: "Início" },
  { href: "/painel/pacientes", rotulo: "Pacientes" },
];

/** Configurações fica no ícone de engrenagem à direita da barra (no lugar do antigo sino). */
export const LINK_CONFIG = "/painel/configuracoes";

const dentro = (c: string, base: string) => c === base || c.startsWith(`${base}/`);

/** Início só na tela inicial; os demais valem para a seção inteira (/painel/pacientes/123 etc.).
 *  O exame é de uma paciente, então /painel/exames/* acende Pacientes. */
export function itemAtivo(caminho: string | null, href: string): boolean {
  const c = (caminho ?? "").replace(/\/+$/, "") || "/";
  if (href === "/painel") return c === "/painel";
  if (href === "/painel/pacientes" && dentro(c, "/painel/exames")) return true;
  if (href === "/painel/configuracoes" && dentro(c, "/painel/modelos")) return true;
  return dentro(c, href);
}

export type SecaoConfig = "tipos-consulta" | "formularios" | "protocolos" | "tipos-atendimento" | "tipos-acompanhamento" | "agenda" | "usuarios";
const BASE_CONFIG = "/painel/configuracoes";
const ROTULOS_SECAO: [SecaoConfig, string][] = [
  ["tipos-consulta", "Tipos de consulta"],
  ["formularios", "Formulários da paciente"],
  ["protocolos", "Protocolos"],
  ["tipos-atendimento", "Tipos de atendimento"],
  ["tipos-acompanhamento", "Tipos de acompanhamento"],
  ["agenda", "Molde da agenda"],
  ["usuarios", "Gerais"],
];
/** Secoes de Configuracoes na ordem da barra. A primeira (Tipos de consulta) e a padrao, sem ?secao=. */
export const SECOES_CONFIG: { id: SecaoConfig; rotulo: string; href: string }[] = ROTULOS_SECAO.map(([id, rotulo], i) => ({
  id,
  rotulo,
  href: i === 0 ? BASE_CONFIG : `${BASE_CONFIG}?secao=${id}`,
}));
export const LINK_PROTOCOLOS = `${BASE_CONFIG}?secao=protocolos`;

/**
 * Valor desconhecido de ?secao= (inclusive a antiga "geral") cai em Tipos de consulta. "modelos" e o
 * nome antigo de "protocolos"; "anamneses" saiu (a anamnese virou um tipo de consulta).
 */
export function secaoValida(valor: string | null | undefined): SecaoConfig {
  if (valor === "modelos") return "protocolos";
  return SECOES_CONFIG.find((s) => s.id === valor)?.id ?? "tipos-consulta";
}

/** "Bruna (Gestora)" vira "BG"; um nome só vira as duas primeiras letras ("Bruna" vira "BR"). */
export function iniciais(nome: string | null | undefined): string {
  const palavras = (nome ?? "")
    .replace(/[()[\]{}.,;:!?"'-]/g, " ")
    .split(/\s+/)
    .filter(Boolean);
  if (!palavras.length) return "";
  if (palavras.length === 1) return Array.from(palavras[0]).slice(0, 2).join("").toUpperCase();
  const primeira = Array.from(palavras[0])[0];
  const ultima = Array.from(palavras[palavras.length - 1])[0];
  return `${primeira}${ultima}`.toUpperCase();
}
