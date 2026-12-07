// Registro de consulta, leitura da prescricao e rotinas sugeridas para o
// plano da paciente (equipe). As rotinas que a doutora confere entram no
// plano (nutri_plano_itens) do atendimento da data da consulta.
// As regras (editar a lista, validar, montar o que vai para o banco) sao puras
// e testadas.
// SaaS (ADR 0013): o AC01 trouxe o normalizarHorario (agenda) e o AC03a as regras puras
// dos itens de protocolo (editar a lista, de/para modelo, tempo de uso), iguais a producao.
// A gravacao da consulta, os arquivos e a leitura da prescricao entram com a Nova consulta (AC05).
import type { Categoria } from "@/lib/nutri/tipos";
import { diasDoPrazo } from "@/lib/nutri/adesao";

export const CATEGORIAS: { valor: Categoria; rotulo: string }[] = [
  { valor: "dieta", rotulo: "Dieta" },
  { valor: "suplemento", rotulo: "Suplemento" },
  { valor: "medicacao", rotulo: "Medicação" },
  { valor: "treino", rotulo: "Treino" },
  { valor: "hidratacao", rotulo: "Hidratação" },
  { valor: "sono", rotulo: "Sono" },
  { valor: "habito", rotulo: "Hábito" },
];
const VALORES_CATEGORIA = new Set<string>(CATEGORIAS.map((c) => c.valor));

export function rotuloCategoria(c: string): string {
  return CATEGORIAS.find((x) => x.valor === c)?.rotulo ?? c;
}

export type TipoPasso = "retorno" | "exame" | "outro";
export const TIPOS_PASSO: { valor: TipoPasso; rotulo: string }[] = [
  { valor: "retorno", rotulo: "Retorno" },
  { valor: "exame", rotulo: "Exame" },
  { valor: "outro", rotulo: "Outro" },
];

/** Tempo de uso de uma rotina do protocolo: diario, semanal (com as vezes) ou mensal. */
export type FrequenciaUso = "diaria" | "semanal" | "mensal";
export const FREQUENCIAS_USO: { valor: FrequenciaUso; rotulo: string }[] = [
  { valor: "diaria", rotulo: "Diário" },
  { valor: "semanal", rotulo: "Semanal" },
  { valor: "mensal", rotulo: "Mensal" },
];
/** Duracao sem fim marcado. A outra forma e "N dias". */
export const TEMPO_INDETERMINADO = "Tempo indeterminado";

/** "N dias" -> N; qualquer outra coisa (inclusive "Tempo indeterminado") -> null. */
export const diasDaDuracao = (d: string): number | null => diasDoPrazo(d);
export const duracaoEmDias = (n: number) => (n === 1 ? "1 dia" : `${n} dias`);

/** Item na tela. `chave` e um uuid novo e vira o id da linha ao salvar. */
export type ItemEditavel = {
  chave: string;
  /** Conduta nova nao pede categoria (null); as antigas continuam com a delas. */
  categoria: Categoria | null;
  titulo: string;
  detalhe: string;
  frequencia: FrequenciaUso;
  /** So vale na semanal (1 a 7). */
  vezes_semana: number;
  /** "N dias" ou "Tempo indeterminado". */
  duracao: string;
  /** 'HH:MM' ou '' (sem lembrete). */
  horario: string;
  /** "Conduta" como ela digitou (so na tela; guarda a quebra de linha enquanto digita). */
  conduta?: string;
};

export type PassoEditavel = { chave: string; descricao: string; prazo: string; tipo: TipoPasso };

/** Como um item fica guardado num modelo (jsonb). */
export type ItemModelo = {
  categoria: Categoria | null;
  titulo: string;
  detalhe: string | null;
  frequencia: FrequenciaUso;
  vezes_semana: number;
  duracao: string;
  horario: string | null;
};

export function novaChave(): string {
  return crypto.randomUUID();
}

export function itemVazio(): ItemEditavel {
  return { chave: novaChave(), categoria: null, titulo: "", detalhe: "", frequencia: "diaria", vezes_semana: 3, duracao: TEMPO_INDETERMINADO, horario: "" };
}

/** Texto do campo "Conduta": o titulo e, nas linhas de baixo, o detalhe. */
export function textoConduta(i: Pick<ItemEditavel, "titulo" | "detalhe" | "conduta">): string {
  if (i.conduta !== undefined) return i.conduta;
  return i.detalhe ? `${i.titulo}\n${i.detalhe}` : i.titulo;
}

/** "Conduta" -> titulo (primeira linha: o nome na lista e no lembrete) e detalhe (o resto). */
export function deConduta(texto: string): Pick<ItemEditavel, "titulo" | "detalhe" | "conduta"> {
  const quebra = texto.indexOf("\n");
  if (quebra < 0) return { conduta: texto, titulo: texto, detalhe: "" };
  return { conduta: texto, titulo: texto.slice(0, quebra), detalhe: texto.slice(quebra + 1).trim() };
}

export function passoVazio(): PassoEditavel {
  return { chave: novaChave(), descricao: "", prazo: "", tipo: "retorno" };
}

// ---------- editar a lista ----------

export function moverItem<T>(lista: T[], i: number, delta: -1 | 1): T[] {
  const j = i + delta;
  if (i < 0 || i >= lista.length || j < 0 || j >= lista.length) return lista;
  const nova = [...lista];
  [nova[i], nova[j]] = [nova[j], nova[i]];
  return nova;
}

export function removerItem<T>(lista: T[], i: number): T[] {
  return lista.filter((_, k) => k !== i);
}

export type ModoCombinar = "substituir" | "acrescentar";

/** Junta itens vindos de um modelo ou da leitura. Sempre com chaves novas. */
export function combinarItens(atual: ItemEditavel[], novos: ItemEditavel[], modo: ModoCombinar): ItemEditavel[] {
  const frescos = novos.map((i) => ({ ...i, chave: novaChave() }));
  return modo === "substituir" ? frescos : [...atual, ...frescos];
}

// ---------- normalizar o que vem de fora ----------

const HORA = /^([01]\d|2[0-3]):([0-5]\d)/;

/** 'HH:MM' a partir de 'HH:MM' ou 'HH:MM:SS'; '' se nao for horario. */
export function normalizarHorario(h: unknown): string {
  if (typeof h !== "string") return "";
  const m = HORA.exec(h.trim());
  return m ? `${m[1]}:${m[2]}` : "";
}

function vezesValida(v: unknown): number {
  const n = typeof v === "number" ? Math.round(v) : Number.NaN;
  return Number.isFinite(n) ? Math.min(7, Math.max(1, n)) : 7;
}

/** Frequencia do item; item antigo (sem ela, so vezes por semana): 7 = diario, menos = semanal. */
export function frequenciaDoItem(i: { frequencia?: unknown; vezes_semana: number }): FrequenciaUso {
  return frequenciaValida(i.frequencia, i.vezes_semana);
}

/** Protocolo antigo (so vezes por semana): 7 = diario; menos = semanal. */
function frequenciaValida(f: unknown, vezes: number): FrequenciaUso {
  if (f === "diaria" || f === "semanal" || f === "mensal") return f;
  return vezes < 7 ? "semanal" : "diaria";
}

function duracaoValida(d: unknown): string {
  const t = typeof d === "string" ? d.trim().slice(0, 80) : "";
  return t || TEMPO_INDETERMINADO;
}

function texto(v: unknown): string {
  return typeof v === "string" ? v.trim() : "";
}

/** Categoria conhecida, ou null (conduta sem categoria). */
function categoriaValida(c: unknown): Categoria | null {
  return typeof c === "string" && VALORES_CATEGORIA.has(c) ? (c as Categoria) : null;
}

/** Itens sugeridos pela leitura da prescricao -> itens da tela. */
export function deLeitura(itens: unknown): ItemEditavel[] {
  if (!Array.isArray(itens)) return [];
  return itens
    .filter((i): i is Record<string, unknown> => !!i && typeof i === "object")
    .map((i) => {
      const horario = normalizarHorario(i.horario_sugerido);
      let detalhe = texto(i.detalhe);
      const sugerido = texto(i.horario_sugerido);
      // Horario escrito de outro jeito ("pela manha") nao vira lembrete, mas nao se perde.
      if (sugerido && !horario && !detalhe.includes(sugerido)) detalhe = detalhe ? `${detalhe} (${sugerido})` : sugerido;
      return {
        chave: novaChave(),
        categoria: categoriaValida(i.categoria),
        titulo: texto(i.titulo),
        detalhe,
        frequencia: frequenciaValida(i.frequencia, vezesValida(i.vezes_semana)),
        vezes_semana: vezesValida(i.vezes_semana),
        duracao: duracaoValida(i.duracao),
        horario,
      };
    })
    .filter((i) => i.titulo || i.detalhe);
}

/** Itens de um modelo (jsonb) -> itens da tela. Ignora o que nao der para ler. */
export function deModelo(itens: unknown): ItemEditavel[] {
  if (!Array.isArray(itens)) return [];
  return itens
    .filter((i): i is Record<string, unknown> => !!i && typeof i === "object" && typeof i.titulo === "string")
    .map((i) => ({
      chave: novaChave(),
      categoria: categoriaValida(i.categoria),
      titulo: texto(i.titulo),
      detalhe: texto(i.detalhe),
      frequencia: frequenciaValida(i.frequencia, vezesValida(i.vezes_semana)),
      vezes_semana: vezesValida(i.vezes_semana),
      duracao: duracaoValida(i.duracao),
      horario: normalizarHorario(i.horario),
    }));
}

export function paraModelo(itens: ItemEditavel[]): ItemModelo[] {
  return itens.map((i) => ({
    categoria: i.categoria,
    titulo: i.titulo.trim(),
    detalhe: i.detalhe.trim() || null,
    frequencia: i.frequencia,
    vezes_semana: i.vezes_semana,
    duracao: duracaoValida(i.duracao),
    horario: i.horario || null,
  }));
}

/** "todo dia, por 30 dias", "3 vezes por semana", "1 vez por mês, tempo indeterminado"... */
export function textoTempoUso(i: Pick<ItemEditavel, "frequencia" | "vezes_semana" | "duracao">): string {
  const ritmo = i.frequencia === "mensal" ? "1 vez por mês" : i.frequencia === "semanal" ? textoVezes(Math.min(6, i.vezes_semana)) : "todo dia";
  const dias = diasDaDuracao(i.duracao);
  return dias === null ? `${ritmo}, tempo indeterminado` : `${ritmo}, por ${duracaoEmDias(dias)}`;
}

export function textoVezes(n: number): string {
  if (n >= 7) return "todo dia";
  return n === 1 ? "1 vez por semana" : `${n} vezes por semana`;
}

/**
 * A mesma conduta: o titulo em minusculas, sem acento e sem espacos sobrando.
 * A categoria nao conta mais (as condutas novas nao tem): "Água" nova e a
 * "Água" do plano (com categoria) sao a mesma.
 */
export function chaveDeItem(_categoria: string | null, titulo: string): string {
  const t = titulo
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .trim()
    .replace(/\s+/g, " ");
  return t;
}
