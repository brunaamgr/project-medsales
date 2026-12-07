"use client";

import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { Cartao } from "@/componentes/ui/Cartao";
import { estiloEntrada } from "@/componentes/painel/estilos";
import { Pilula } from "@/componentes/ui/Pilula";
import { Vazio } from "@/componentes/ui/Vazio";
import { FiltroTipoAcomp } from "@/componentes/painel/FiltroTipoAcomp";
import { carregarTiposAcompanhamento } from "@/lib/dados/catalogos";
import { Select } from "@/componentes/ui/Select";
import {
  filtrarPorModalidade,
  filtrarPorNome,
  filtrarPorTipoAcomp,
  filtrarPorSituacao,
  carregarLista,
  type LinhaLista,
  type Modalidade,
} from "@/lib/dados/paciente";
import { criarClienteNavegador } from "@/lib/supabase-navegador";
import { temTela } from "../../../../adaptadores/contexto";

type Estado = { fase: "carregando" } | { fase: "erro" } | { fase: "pronto"; linhas: LinhaLista[] };

export default function ListaDePacientes() {
  const [estado, setEstado] = useState<Estado>({ fase: "carregando" });
  const [busca, setBusca] = useState("");
  const [tipos, setTipos] = useState<{ id: string; nome: string }[]>([]);
  const [modalidade, setModalidade] = useState<Modalidade | "">("");
  const [tipo, setTipo] = useState("");
  // Filtro "Pacientes": todas, em acompanhamento ou acompanhamento finalizado.
  const [situacao, setSituacao] = useState<"todas" | "em" | "finalizada">("todas");
  // Vindo de "Excluir paciente" na ficha: avisa aqui (?excluida=1, ou =parcial se arquivos ficaram).
  const [avisoExclusao, setAvisoExclusao] = useState("");
  useEffect(() => {
    const v = new URLSearchParams(window.location.search).get("excluida");
    if (!v) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setAvisoExclusao(
      v === "parcial"
        ? "Paciente excluída. Alguns arquivos dela não puderam ser apagados agora; avise o suporte."
        : "Paciente excluída, com todos os dados dela.",
    );
    window.history.replaceState(window.history.state, "", window.location.pathname);
  }, []);

  useEffect(() => {
    let vivo = true;
    carregarLista(criarClienteNavegador())
      .then((linhas) => vivo && setEstado({ fase: "pronto", linhas }))
      .catch(() => vivo && setEstado({ fase: "erro" }));
    return () => {
      vivo = false;
    };
  }, []);

  useEffect(() => {
    let vivo = true;
    // Filtro por tipo de acompanhamento: se o catalogo nao carregar, a lista continua sem o filtro.
    carregarTiposAcompanhamento(criarClienteNavegador())
      .then((ts) => vivo && setTipos(ts.filter((t) => !t.arquivado).map((t) => ({ id: t.id, nome: t.nome }))))
      .catch(() => {});
    return () => {
      vivo = false;
    };
  }, []);

  const visiveis = useMemo(
    () =>
      estado.fase === "pronto"
        ? filtrarPorSituacao(
            filtrarPorTipoAcomp(filtrarPorModalidade(filtrarPorNome(estado.linhas, busca), modalidade), tipo),
            situacao,
          )
        : [],
    [estado, busca, modalidade, tipo, situacao],
  );
  // id do tipo de acompanhamento -> nome (para mostrar a etiqueta na lista).
  const nomePorTipo = useMemo(() => new Map(tipos.map((t) => [t.id, t.nome])), [tipos]);

  return (
    <div style={{ display: "grid", gap: 16 }}>
      <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", gap: 12, flexWrap: "wrap" }}>
        <h1 style={{ fontSize: 30 }}>Pacientes</h1>
        {/* SaaS (ADR 0019): cadastrar abre o Novo atendimento, que é um submódulo. */}
        {temTela("atendimento") ? (
        <Link
          href="/painel/pacientes/nova"
          style={{
            background: "var(--marca-suave)",
            color: "var(--marca)",
            borderRadius: 10,
            padding: "12px 20px",
            fontSize: 15,
            fontWeight: 600,
            textDecoration: "none",
          }}
        >
          Nova paciente
        </Link>
        ) : null}
      </div>
      <p role="status" style={{ margin: 0, color: "var(--ok-texto)", fontSize: 14 }}>
        {avisoExclusao}
      </p>
      <Cartao style={{ padding: 16, display: "grid", gap: 12 }}>
        <input
          type="search"
          aria-label="Buscar paciente pelo nome"
          placeholder="Buscar pelo nome"
          value={busca}
          onChange={(e) => setBusca(e.target.value)}
          style={estiloEntrada}
        />
        <div style={{ display: "flex", gap: 12, flexWrap: "wrap", alignItems: "end" }}>
          <label htmlFor="filtro-lista-modalidade" style={{ display: "grid", gap: 4, minWidth: 0 }}>
            <span style={{ fontSize: 13, fontWeight: 600, color: "var(--suave)", textWrap: "balance" }}>Tipo de atendimento</span>
            <Select
              id="filtro-lista-modalidade"
              value={modalidade}
              onChange={(e) => {
                const m = e.target.value as Modalidade | "";
                setModalidade(m);
                // O tipo de acompanhamento so vale com Acompanhamento escolhido.
                if (m !== "acompanhamento") setTipo("");
              }}
              pequeno
            >
              <option value="">Todos</option>
              <option value="consulta">Consulta</option>
              <option value="acompanhamento">Acompanhamento</option>
            </Select>
          </label>
          <label htmlFor="filtro-lista-situacao" style={{ display: "grid", gap: 4, minWidth: 0 }}>
            <span style={{ fontSize: 13, fontWeight: 600, color: "var(--suave)", textWrap: "balance" }}>Pacientes</span>
            <Select
              id="filtro-lista-situacao"
              value={situacao}
              onChange={(e) => setSituacao(e.target.value as "todas" | "em" | "finalizada")}
              pequeno
            >
              <option value="todas">Todas</option>
              <option value="em">Em acompanhamento</option>
              <option value="finalizada">Acompanhamento finalizado</option>
            </Select>
          </label>
          {modalidade === "acompanhamento" ? (
            <FiltroTipoAcomp tipos={tipos} valor={tipo} onChange={setTipo} id="filtro-lista-tipo-acomp" />
          ) : null}
          {estado.fase === "pronto" ? (
            <span style={{ marginLeft: "auto", alignSelf: "center", fontSize: 13, color: "var(--suave)", whiteSpace: "nowrap" }}>
              {estado.linhas.length} {estado.linhas.length === 1 ? "paciente" : "pacientes"}
            </span>
          ) : null}
        </div>
        {estado.fase === "carregando" ? <p style={{ color: "var(--suave)", margin: 0 }}>Carregando as pacientes…</p> : null}
        {estado.fase === "erro" ? (
          <p role="alert" style={{ color: "var(--alerta)", margin: 0 }}>
            Não consegui carregar a lista. Atualize a página.
          </p>
        ) : null}
        {estado.fase === "pronto" && visiveis.length === 0 ? (
          <Vazio
            titulo={
              busca.trim() || modalidade || tipo || situacao !== "todas"
                ? "Nenhuma paciente com esse filtro."
                : "Nenhuma paciente cadastrada ainda."
            }
          />
        ) : null}
        {visiveis.length > 0 ? (
          <ul style={{ listStyle: "none", margin: 0, padding: 0 }}>
            {visiveis.map((l) => (
              <li key={l.id} className="linha-pac linha-clicavel">
                <div className="corpo">
                  <Link href={`/painel/pacientes/${l.id}`} className="link-nome" aria-label={`Abrir ficha de ${l.nome}`}>
                    {l.nome}
                  </Link>
                  <small>{l.email}</small>
                </div>
                <div style={{ display: "flex", gap: 6, flexWrap: "wrap", justifyContent: "flex-end", alignItems: "center" }}>
                  {l.modalidade ? <Pilula tom="info">{l.modalidade === "consulta" ? "Consulta" : "Acompanhamento"}</Pilula> : null}
                  {l.tiposAcomp.map((id) => {
                    const nome = nomePorTipo.get(id);
                    return nome ? (
                      <Pilula key={id} tom="ok">
                        {nome}
                      </Pilula>
                    ) : null;
                  })}
                </div>
              </li>
            ))}
          </ul>
        ) : null}
      </Cartao>
    </div>
  );
}
