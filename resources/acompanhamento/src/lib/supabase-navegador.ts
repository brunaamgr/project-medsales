// No legado: o cliente Supabase do navegador. No SaaS (ADR 0013): o cliente da API do
// Acompanhamento, com a mesma função para as telas copiadas não mudarem.
import { Cliente, type SupabaseClient } from "@supabase/supabase-js";

let unico: Cliente | null = null;

export function criarClienteNavegador(): SupabaseClient {
  unico ??= new Cliente();
  return unico;
}
