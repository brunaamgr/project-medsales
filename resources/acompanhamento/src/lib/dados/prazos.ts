// Prazo das rotinas (tempo de uso com N dias): a contagem comeca no primeiro
// dia em que ela marcou (ver prazoDoItem em lib/nutri/adesao). As telas do
// painel leem so uma janela recente de marcacoes; daqui vem o resto.

import type { SupabaseClient } from "@supabase/supabase-js";
import { diasDoPrazo } from "@/lib/nutri/adesao";
import type { ItemPlanoBase, RegistroBase } from "./inicio";

/**
 * Marcacoes feitas das rotinas com prazo em dias: o prazo conta do primeiro
 * dia marcado, que pode ser mais antigo que a janela que a tela le.
 * `antes`: coluna e valor do corte (o mesmo da leitura principal, para nao
 * repetir linha); sem ele, todas. Se falhar, segue sem (o prazo fica como
 * "ainda nao comecou").
 * SaaS (ADR 0013): a leitura e a acao plano.marcasAntigas da API.
 */
export async function marcasAntigasDosPrazos(
  sb: SupabaseClient,
  itens: Pick<ItemPlanoBase, "id" | "tipo" | "duracao">[],
  antes?: { coluna: "registrado_em" | "periodo"; valor: string },
): Promise<RegistroBase[]> {
  const ids = itens.filter((i) => i.tipo === "rotina" && diasDoPrazo(i.duracao) !== null).map((i) => i.id);
  if (!ids.length) return [];
  return sb.chamar<RegistroBase[]>("plano.marcasAntigas", { ids, antes: antes ?? null }).catch(() => []);
}
