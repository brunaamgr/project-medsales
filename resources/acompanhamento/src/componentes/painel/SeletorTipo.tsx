"use client";

import Link from "next/link";
import { useCallback, useEffect, useMemo, useState } from "react";
import { modalidadeDoTipo, type OpcoesAtendimento } from "@/lib/dados/anamnese";
import type { TipoAtendimento } from "@/lib/dados/catalogos";
import type { Modalidade } from "@/lib/dados/paciente";
import { SEM_FORMULARIO } from "@/lib/dados/novo-atendimento";

export type EstadoOpcoes = { fase: "carregando" } | { fase: "erro" } | { fase: "pronto"; opcoes: OpcoesAtendimento };
export type Escolhas = { tipoAtendimentoId: string; anamneseId: string; formularioId: string };

/** Ajuda mostrada quando o tipo escolhido e de um dia (novo atendimento). */
export const AJUDA_CONSULTA = "A paciente recebe o link e vê as abas do formulário que estiverem no plano dela. A anamnese é só da doutora.";

const primeiroValido = (atual: string, lista: { id: string }[]) => (lista.some((x) => x.id === atual) ? atual : (lista[0]?.id ?? ""));

export { SEM_FORMULARIO };

/**
 * Opcoes dos tres menus (tipo de atendimento, anamnese, formulario da
 * paciente): so o que esta ativo e publicado. Cada menu ja vem com o
 * primeiro da lista. `soTipo` limita os tipos (ex.: so "com periodo").
 */
export function useOpcoesAtendimento(carregar: () => Promise<OpcoesAtendimento>, soTipo?: (t: TipoAtendimento) => boolean) {
  const [estado, setEstado] = useState<EstadoOpcoes>({ fase: "carregando" });
  const [escolhidas, setEscolhidas] = useState<Escolhas>({ tipoAtendimentoId: "", anamneseId: "", formularioId: "" });

  const ler = useCallback(async () => {
    setEstado({ fase: "carregando" });
    try {
      setEstado({ fase: "pronto", opcoes: await carregar() });
    } catch {
      setEstado({ fase: "erro" });
    }
  }, [carregar]);

  useEffect(() => {
    // Carga inicial: o estado so muda depois que o banco responde.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void ler();
  }, [ler]);

  const opcoes = estado.fase === "pronto" ? estado.opcoes : null;
  const tipos = useMemo(() => (opcoes ? opcoes.tiposAtendimento.filter((t) => !soTipo || soTipo(t)) : []), [opcoes, soTipo]);
  // A escolha mostrada e sempre valida: o que foi escolhido, se ainda esta na lista, senao o primeiro.
  const escolhas: Escolhas = {
    tipoAtendimentoId: primeiroValido(escolhidas.tipoAtendimentoId, tipos),
    anamneseId: primeiroValido(escolhidas.anamneseId, opcoes?.anamneses ?? []),
    formularioId: escolhidas.formularioId === SEM_FORMULARIO ? SEM_FORMULARIO : primeiroValido(escolhidas.formularioId, opcoes?.formularios ?? []),
  };
  const tipo = tipos.find((t) => t.id === escolhas.tipoAtendimentoId) ?? null;
  // Sem formulario publicado ainda da para criar o atendimento com "Sem formulario".
  const bloqueado = !opcoes || !tipos.length || !opcoes.anamneses.length || (!opcoes.formularios.length && escolhas.formularioId !== SEM_FORMULARIO);
  const escolher = useCallback((k: keyof Escolhas, v: string) => setEscolhidas((e) => ({ ...e, [k]: v })), []);
  return {
    estado,
    tipos,
    escolhas,
    escolher,
    tipo,
    modalidade: (tipo ? modalidadeDoTipo(tipo) : "acompanhamento") as Modalidade,
    recarregar: ler,
    bloqueado,
  };
}

/** Falta algo publicado em Configuracoes: aviso com o atalho para a secao. */
export function AvisoConfig({ texto, secao, rotulo }: { texto: string; secao: string; rotulo: string }) {
  return (
    <p role="alert" style={{ margin: 0, color: "var(--alerta)", textWrap: "pretty" }}>
      {texto}{" "}
      <Link href={`/painel/configuracoes?secao=${secao}`} style={{ color: "var(--marca)" }}>
        {rotulo}
      </Link>
    </p>
  );
}
