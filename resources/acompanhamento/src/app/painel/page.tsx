"use client";

import { useCallback, useEffect, useState } from "react";
import { TelaInicio } from "@/componentes/painel/TelaInicio";
import { Cartao } from "@/componentes/ui/Cartao";
import { carregarAgenda } from "@/lib/dados/agenda";
import { carregarMolde } from "@/lib/dados/molde-agenda";
import { carregarInicio, type Inicio } from "@/lib/dados/inicio";
import { hojeSP } from "@/lib/nutri/datas";
import { criarClienteNavegador } from "@/lib/supabase-navegador";

type Estado =
  | { fase: "carregando" }
  | { fase: "erro" }
  | { fase: "pronto"; inicio: Inicio; hoje: string };

export default function PainelInicio() {
  const [estado, setEstado] = useState<Estado>({ fase: "carregando" });
  const [sb] = useState(() => criarClienteNavegador());
  const lerAgenda = useCallback((de: string, ate: string) => carregarAgenda(sb, de, ate), [sb]);
  const lerMolde = useCallback(() => carregarMolde(sb), [sb]);

  useEffect(() => {
    let vivo = true;
    const hoje = hojeSP();
    carregarInicio(sb, hoje)
      .then((inicio) => {
        if (vivo) setEstado({ fase: "pronto", inicio, hoje });
      })
      .catch(() => {
        if (vivo) setEstado({ fase: "erro" });
      });
    return () => {
      vivo = false;
    };
  }, [sb]);

  if (estado.fase === "carregando") {
    return <p style={{ color: "var(--suave)" }}>Carregando as pacientes…</p>;
  }
  if (estado.fase === "erro") {
    return (
      <Cartao>
        <h1 style={{ fontSize: 24 }}>Não consegui carregar a tela inicial</h1>
        <p style={{ color: "var(--suave)" }}>Atualize a página. Se continuar, avise a equipe de suporte.</p>
      </Cartao>
    );
  }
  return <TelaInicio inicio={estado.inicio} hoje={estado.hoje} carregarAgenda={lerAgenda} carregarMolde={lerMolde} />;
}
