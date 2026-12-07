// Plano da paciente. SaaS (ADR 0013): o AC03a trouxe as constantes do "Tempo de uso" do
// protocolo; o AC02b, os tipos e as regras puras que o novo atendimento usa (iguais a
// producao). Ler e gravar o plano pela ficha entra no AC04.
import type { Frequencia } from "@/lib/nutri/adesao";
import type { Categoria } from "@/lib/nutri/tipos";
import { deModelo, frequenciaDoItem, normalizarHorario, novaChave, TEMPO_INDETERMINADO, type ItemEditavel, type ItemModelo } from "./consulta";

export type { Frequencia } from "@/lib/nutri/adesao";

export type ItemPlano = {
  id: string;
  tipo: "rotina" | "aba";
  abaId: string | null;
  categoria: Categoria | null;
  titulo: string | null;
  detalhe: string | null;
  frequencia: Frequencia;
  /** So na rotina semanal (1 a 7). */
  vezesSemana: number | null;
  /** 'HH:MM' ou null. */
  horario: string | null;
  ativo: boolean;
  ordem: number | null;
  /** Por quanto tempo (texto curto, ate 80). Vazio ou ausente: o padrao do banco. */
  duracao?: string | null;
};

export type AbaDoFormulario = { id: string; titulo: string };

/** Padrao do banco para "Por quanto tempo?" (o banco recusa texto vazio). */
export const DURACAO_PADRAO = "Até o fim do programa";
export const DURACAO_MAX = 80;
/** Opcoes do "Por quanto tempo?" (o banco aceita qualquer texto curto). */
// "Tempo indeterminado" escrito aqui (e nao TEMPO_INDETERMINADO de ./consulta): o import em circulo quebra o build.
export const OPCOES_DURACAO = [DURACAO_PADRAO, "Tempo indeterminado", "7 dias", "14 dias", "30 dias", "60 dias", "90 dias", "6 meses"];

/** Nunca manda texto vazio: vazio ou so espacos vira o padrao. */
export function duracaoOuPadrao(d: string | null | undefined): string {
  const t = (d ?? "").trim();
  return t || DURACAO_PADRAO;
}

export const FREQUENCIAS: { valor: Frequencia; rotulo: string }[] = [
  { valor: "diaria", rotulo: "Diária" },
  { valor: "semanal", rotulo: "Semanal" },
  { valor: "mensal", rotulo: "Mensal" },
  { valor: "unica", rotulo: "Única" },
  { valor: "quando", rotulo: "Quando acontecer" },
];

/** Item do protocolo / da leitura da prescricao -> rotina, com o tempo de uso (frequencia e duracao). */
export function rotinaDeEditavel(i: ItemEditavel, id: string = novaChave()): ItemPlano {
  const frequencia = frequenciaDoItem(i);
  const semanal = frequencia === "semanal";
  return {
    id,
    tipo: "rotina",
    abaId: null,
    categoria: i.categoria,
    titulo: i.titulo.trim(),
    detalhe: i.detalhe.trim() || null,
    frequencia,
    vezesSemana: semanal ? i.vezes_semana : null,
    horario: normalizarHorario(i.horario) || null,
    ativo: true,
    ordem: null,
    duracao: duracaoOuPadrao(i.duracao),
  };
}

/**
 * Rotina do plano -> item de protocolo ("Salvar como protocolo" no atendimento ou na ficha).
 * Unica e "quando acontecer" nao existem no protocolo: viram diario. "Ate o fim do programa"
 * vira tempo indeterminado.
 */
export function itemDeProtocolo(r: {
  categoria: Categoria | null;
  titulo: string | null;
  detalhe: string | null;
  frequencia: Frequencia;
  vezesSemana: number | string | null;
  horario: string | null;
  duracao?: string | null;
}): ItemModelo {
  const frequencia = r.frequencia === "semanal" || r.frequencia === "mensal" ? r.frequencia : "diaria";
  const vezes = Number(r.vezesSemana);
  const d = (r.duracao ?? "").trim();
  return {
    categoria: r.categoria ?? "habito",
    titulo: (r.titulo ?? "").trim(),
    detalhe: r.detalhe?.trim() || null,
    frequencia,
    vezes_semana: Number.isInteger(vezes) && vezes >= 1 && vezes <= 7 ? vezes : 3,
    duracao: !d || d === DURACAO_PADRAO ? TEMPO_INDETERMINADO : d,
    horario: normalizarHorario(r.horario ?? "") || null,
  };
}

/** Rotinas de um protocolo pronto (jsonb do modelo). Ignora o que nao der para ler. */
export function rotinasDoProtocolo(itens: unknown): ItemPlano[] {
  return deModelo(itens)
    .filter((i) => i.titulo)
    .map((i) => rotinaDeEditavel(i));
}

export function ordenarPlano<T extends { ordem: number | null; id: string }>(itens: T[]): T[] {
  return [...itens].sort((a, b) => (a.ordem ?? 1e9) - (b.ordem ?? 1e9) || (a.id < b.id ? -1 : a.id > b.id ? 1 : 0));
}
