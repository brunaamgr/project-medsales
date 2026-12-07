// Formatacao de datas para a tela (datas 'YYYY-MM-DD' ficam em UTC para nao mudar de dia).
export function dataCurta(dia: string): string {
  const [, m, d] = dia.split("-");
  return `${d}/${m}`;
}

export function dataPorExtenso(dia: string): string {
  const [a, m, d] = dia.split("-").map(Number);
  const texto = new Intl.DateTimeFormat("pt-BR", {
    weekday: "long",
    day: "numeric",
    month: "long",
    timeZone: "UTC",
  }).format(new Date(Date.UTC(a, m - 1, d)));
  return texto.charAt(0).toUpperCase() + texto.slice(1);
}

export function iniciais(nome: string): string {
  const p = nome.trim().split(/\s+/);
  return ((p[0]?.[0] ?? "") + (p.length > 1 ? p[p.length - 1][0] : "")).toUpperCase();
}

export function primeiroNome(nome: string): string {
  return nome.trim().split(/\s+/)[0] ?? nome;
}

/** "há 2h", "ontem", "há 5 dias" a partir de um instante ISO. */
export function haQuanto(iso: string, agora: Date = new Date()): string {
  const min = Math.max(0, Math.floor((agora.getTime() - new Date(iso).getTime()) / 60000));
  if (min < 60) return "agora há pouco";
  const h = Math.floor(min / 60);
  if (h < 24) return `há ${h}h`;
  const dias = Math.floor(h / 24);
  return dias === 1 ? "ontem" : `há ${dias} dias`;
}

export const NOME_CATEGORIA: Record<string, string> = {
  dieta: "dieta",
  suplemento: "suplementos",
  medicacao: "medicação",
  treino: "treino",
  hidratacao: "hidratação",
  sono: "sono",
  habito: "hábitos",
};
