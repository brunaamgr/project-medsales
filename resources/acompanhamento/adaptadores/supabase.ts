// "@supabase/supabase-js" das telas copiadas (ADR 0013). O app não fala com o banco: tudo
// passa por POST {acao, dados} na API do Acompanhamento, que confere tenant, permissão e regra.
import { contexto } from "./contexto";

export class Cliente {
  /** Chama uma ação da API. Erro de servidor vira exceção (as telas mostram o "Tente de novo"). */
  async chamar<T>(acao: string, dados: Record<string, unknown> = {}): Promise<T> {
    const c = contexto();
    const r = await fetch(c.apiUrl, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": c.csrf, "X-Requested-With": "XMLHttpRequest" },
      body: JSON.stringify({ acao, dados }),
    });
    // Sessão vencida: volta para a entrada, como o legado fazia.
    if (r.status === 401 || r.status === 419) {
      window.location.assign(c.entrarUrl);
      throw new Error("Sessão encerrada.");
    }
    const corpo = (await r.json().catch(() => null)) as { erro?: string } | null;
    if (!r.ok) throw new Error(corpo?.erro ?? `Falha (${r.status})`);
    return corpo as T;
  }

  readonly auth = {
    /** Sair: o logout do SaaS (a sessão é a do SaaS). */
    signOut: async (_opcoes?: { scope?: string }): Promise<{ error: null }> => {
      const c = contexto();
      await fetch(c.sairUrl, { method: "POST", credentials: "same-origin", headers: { "X-CSRF-TOKEN": c.csrf, Accept: "text/html" } });
      return { error: null };
    },
  };
}

export type SupabaseClient = Cliente;
