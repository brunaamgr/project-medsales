// Papel do usuário logado nesta clínica. No legado vinha de nutri_meu_papel e o
// nome da conta de uma Edge Function, guardado no navegador. No SaaS (ADR 0013)
// quem entra é a sessão do SaaS: o servidor só abre o painel para quem tem
// acompanhamento.painel.view (ADR 0019), e o nome da pessoa vem na página
// (AC_CONTEXTO). As funções ficam com os mesmos nomes para as telas copiadas.
import type { SupabaseClient } from "@supabase/supabase-js";
import { contexto } from "../../adaptadores/contexto";

export type Papel = "equipe" | "paciente" | null;

/** Nome escolhido em "Quem esta usando o painel?" (tela que saiu). So para apagar. */
const CHAVES_ANTIGAS = ["mychelle_operadora", "mychelle_operadora_conta"];

// O painel da equipe só abre para a equipe (o servidor confere a permissão).
export async function papelOuErro(_sb: SupabaseClient): Promise<Papel | "erro"> {
  return "equipe";
}

export async function papelDoUsuario(sb: SupabaseClient): Promise<Papel> {
  const p = await papelOuErro(sb);
  return p === "erro" ? null : p;
}

/** Nome da conta logada (o nome da pessoa no SaaS). */
export function operadoraAtual(): string | null {
  if (typeof window === "undefined") return null;
  return contexto().nome || null;
}

/** Esquece o que o legado guardava no navegador (Sair). */
export function esquecerOperadora(): void {
  try {
    for (const k of CHAVES_ANTIGAS) window.localStorage.removeItem(k);
  } catch {
    /* sem armazenamento: nada para apagar */
  }
}

/** O nome é o do SaaS (Equipe); aqui não há o que renomear. */
export function renomearOperadoraLocal(_nome: string): void {}

export async function carregarOperadora(_sb: SupabaseClient): Promise<string | null> {
  return operadoraAtual();
}

// Para useSyncExternalStore: o nome não muda durante a página.
export function observarOperadora(_aviso: () => void): () => void {
  return () => {};
}
