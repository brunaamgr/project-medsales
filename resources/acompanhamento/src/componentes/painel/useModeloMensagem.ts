"use client";

import { useEffect, useState } from "react";
import type { SupabaseClient } from "@supabase/supabase-js";
import { defDe, lerMensagem, type ChaveMensagem } from "@/lib/dados/mensagens";
import { criarClienteNavegador } from "@/lib/supabase-navegador";

/**
 * Texto da mensagem como a clinica configurou (Configuracoes > Usuarios).
 * Comeca com o padrao e troca quando a leitura chega; sem conseguir ler,
 * fica o padrao (o botao nunca para).
 */
export function useModeloMensagem(chave: ChaveMensagem, sb?: SupabaseClient): string {
  const [modelo, setModelo] = useState(() => defDe(chave).corpo);
  useEffect(() => {
    let cliente: SupabaseClient;
    try {
      cliente = sb ?? criarClienteNavegador();
    } catch {
      return;
    }
    let vivo = true;
    void lerMensagem(cliente, chave).then((m) => {
      if (vivo) setModelo(m.corpo);
    });
    return () => {
      vivo = false;
    };
  }, [chave, sb]);
  return modelo;
}
