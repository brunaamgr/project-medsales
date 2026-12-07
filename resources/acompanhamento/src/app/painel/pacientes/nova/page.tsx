"use client";

import { Suspense, useEffect, useRef, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { CadastroPaciente } from "@/componentes/painel/CadastroPaciente";
import { NovoAtendimento } from "@/componentes/painel/NovoAtendimento";
import { lerNomeParaCadastro } from "@/lib/nome-cadastro";
import { operadoraAtual } from "@/lib/papel";
import { criarClienteNavegador } from "@/lib/supabase-navegador";

/**
 * Sem ?paciente: "Cadastrar paciente" (so os dados dela; salvou, vai para a ficha).
 * Com ?paciente=<id>: "Novo atendimento" de quem ja e paciente (vem da ficha).
 * SaaS (ADR 0013): o cadastro veio no AC02a e o Novo atendimento no AC02b.
 */
function Conteudo() {
  const pacienteId = useSearchParams().get("paciente");
  const roteador = useRouter();
  const [sb] = useState(() => criarClienteNavegador());
  // Nome guardado pela agenda da tela Inicio (le uma vez so). undefined = ainda lendo.
  const [nomeInicial, setNomeInicial] = useState<string | null | undefined>(undefined);
  // A leitura apaga o nome: o ref segura o valor se o efeito rodar duas vezes (modo estrito).
  const lido = useRef<string | null | undefined>(undefined);
  useEffect(() => {
    // O armazenamento da aba so existe no navegador: le depois de montar.
    if (lido.current === undefined) lido.current = pacienteId ? null : lerNomeParaCadastro();
    setNomeInicial(lido.current);
  }, [pacienteId]);
  if (nomeInicial === undefined) return <p style={{ color: "var(--suave)" }}>Carregando…</p>;
  if (!pacienteId) {
    return <CadastroPaciente sb={sb} nomeInicial={nomeInicial ?? undefined} aoCadastrar={(id) => roteador.push(`/painel/pacientes/${id}?nova=1`)} />;
  }
  return <NovoAtendimento key={pacienteId} sb={sb} pacienteId={pacienteId} operadora={operadoraAtual} />;
}

export default function NovoAtendimentoPagina() {
  return (
    <div className="na-largura">
      <Suspense fallback={<p style={{ color: "var(--suave)" }}>Carregando…</p>}>
        <Conteudo />
      </Suspense>
    </div>
  );
}
