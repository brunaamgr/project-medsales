"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { Pencil, Plus, Trash2 } from "lucide-react";
import { AcoesIcone, BotaoIcone } from "@/componentes/ui/BotaoIcone";
import { Botao } from "@/componentes/ui/Botao";
import { Campo } from "@/componentes/ui/Campo";
import { Cartao } from "@/componentes/ui/Cartao";
import { Vazio } from "@/componentes/ui/Vazio";
import { EditorItens } from "@/componentes/painel/EditorItens";
import { estiloEntrada } from "@/componentes/painel/estilos";
import { deModelo, textoTempoUso, type ItemEditavel } from "@/lib/dados/consulta";
import {
  apagarModelo,
  atualizarProtocolo,
  criarProtocolo,
  listarModelos,
  validarProtocolo,
  type ErrosProtocolo,
  type Modelo,
} from "@/lib/dados/modelos";
import type { Resultado } from "@/lib/dados/paciente";
import { criarClienteNavegador } from "@/lib/supabase-navegador";

type Estado = { fase: "carregando" } | { fase: "erro" } | { fase: "pronto"; modelos: Modelo[] };
type Edicao = { tipo: "novo" } | { tipo: "editar"; id: string };

export function ListaProtocolos() {
  const [estado, setEstado] = useState<Estado>({ fase: "carregando" });
  const [edicao, setEdicao] = useState<Edicao | null>(null);

  const carregar = useCallback(async () => {
    try {
      setEstado({ fase: "pronto", modelos: await listarModelos(criarClienteNavegador()) });
    } catch {
      setEstado({ fase: "erro" });
    }
  }, []);

  useEffect(() => {
    // Carga inicial: o estado so muda depois que o banco responde.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void carregar();
  }, [carregar]);

  async function salvar(e: Edicao, nome: string, itens: ItemEditavel[]): Promise<string | null> {
    const sb = criarClienteNavegador();
    const r = e.tipo === "novo" ? await criarProtocolo(sb, { nome, itens }) : await atualizarProtocolo(sb, e.id, { nome, itens });
    if (!r.ok) return r.erro;
    setEdicao(null);
    await carregar();
    return null;
  }

  return (
    <div style={{ display: "grid", gap: 16 }}>
      <div className="cfg-cabeca">
        <h2 style={{ fontSize: 24 }}>Protocolos</h2>
        {edicao ? null : (
          <button type="button" className="cfg-novo" onClick={() => setEdicao({ tipo: "novo" })}>
            <Plus size={15} aria-hidden="true" />
            Novo protocolo
          </button>
        )}
      </div>
      {/* Bloco branco com os protocolos; o "Novo protocolo" fica na linha do titulo, a direita. */}
      <Cartao className="cfg-bloco">
        {edicao?.tipo === "novo" ? (
          <EditorProtocolo
            titulo="Novo protocolo"
            inicial={{ nome: "", itens: [] }}
            onSalvar={(nome, itens) => salvar(edicao, nome, itens)}
            onCancelar={() => setEdicao(null)}
          />
        ) : null}
        {estado.fase === "carregando" ? <p style={{ color: "var(--suave)" }}>Carregando…</p> : null}
        {estado.fase === "erro" ? <Vazio titulo="Não consegui carregar os protocolos" texto="Atualize a página para tentar de novo." /> : null}
        {estado.fase === "pronto" && estado.modelos.length === 0 && !edicao ? (
          <Vazio titulo="Nenhum protocolo salvo" texto={'Use "Novo protocolo" para criar o primeiro.'} />
        ) : null}
        {estado.fase === "pronto"
          ? estado.modelos.map((m) =>
              edicao?.tipo === "editar" && edicao.id === m.id ? (
                <EditorProtocolo
                  key={m.id}
                  titulo="Editar protocolo"
                  inicial={{ nome: m.nome, itens: deModelo(m.itens) }}
                  onSalvar={(nome, itens) => salvar(edicao, nome, itens)}
                  onCancelar={() => setEdicao(null)}
                />
              ) : (
                <CartaoModelo
                  key={m.id}
                  modelo={m}
                  onEditar={() => setEdicao({ tipo: "editar", id: m.id })}
                  onApagar={async () => {
                    const r = await apagarModelo(criarClienteNavegador(), m.id);
                    if (r.ok) await carregar();
                    return r;
                  }}
                />
              ),
            )
          : null}
      </Cartao>
    </div>
  );
}

function EditorProtocolo({
  titulo,
  inicial,
  onSalvar,
  onCancelar,
}: {
  titulo: string;
  inicial: { nome: string; itens: ItemEditavel[] };
  onSalvar: (nome: string, itens: ItemEditavel[]) => Promise<string | null>;
  onCancelar: () => void;
}) {
  const [nome, setNome] = useState(inicial.nome);
  const [itens, setItens] = useState(inicial.itens);
  const [erros, setErros] = useState<ErrosProtocolo>({ porItem: {} });
  const [falha, setFalha] = useState<string | null>(null);
  const [salvando, setSalvando] = useState(false);
  const ocupado = useRef(false);

  async function salvar() {
    if (ocupado.current) return;
    const v = validarProtocolo({ nome, itens });
    setErros(v.ok ? { porItem: {} } : v.erros);
    setFalha(null);
    if (!v.ok) return;
    ocupado.current = true;
    setSalvando(true);
    try {
      setFalha(await onSalvar(nome, itens));
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
  }

  return (
    <Cartao style={{ padding: 16, display: "grid", gap: 14 }}>
      <h3 style={{ fontSize: 22, color: "var(--marca)" }}>{titulo}</h3>
      <Campo rotulo="Nome do protocolo" erro={erros.nome} idErro="erro-protocolo-nome">
        <input
          value={nome}
          onChange={(e) => setNome(e.target.value)}
          placeholder="Ex.: Emagrecimento, fase 1"
          aria-invalid={erros.nome ? true : undefined}
          aria-describedby={erros.nome ? "erro-protocolo-nome" : undefined}
          style={estiloEntrada}
        />
      </Campo>
      <EditorItens itens={itens} onChange={setItens} erros={erros.porItem} desabilitado={salvando} />
      {erros.itens ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 14 }}>
          {erros.itens}
        </p>
      ) : null}
      {falha ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 14 }}>
          {falha}
        </p>
      ) : null}
      <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
        <Botao onClick={salvar} disabled={salvando}>
          {salvando ? "Salvando…" : "Salvar protocolo"}
        </Botao>
        <Botao variante="secundario" onClick={onCancelar} disabled={salvando}>
          Cancelar
        </Botao>
      </div>
    </Cartao>
  );
}

function CartaoModelo({
  modelo,
  onEditar,
  onApagar,
}: {
  modelo: Modelo;
  onEditar: () => void;
  onApagar: () => Promise<Resultado<null>>;
}) {
  const [apagando, setApagando] = useState(false);
  const [ocupadoTela, setOcupadoTela] = useState(false);
  const [falha, setFalha] = useState<string | null>(null);
  const ocupado = useRef(false);
  const itens = deModelo(modelo.itens);

  async function apagar() {
    if (ocupado.current) return;
    ocupado.current = true;
    setOcupadoTela(true);
    setFalha(null);
    try {
      const r = await onApagar();
      if (!r.ok) setFalha(r.mensagem);
    } finally {
      ocupado.current = false;
      setOcupadoTela(false);
    }
  }

  return (
    <Cartao style={{ padding: 16, display: "grid", gap: 10 }}>
      <div className="cfg-item-topo">
        <div>
          <h3 style={{ fontSize: 22, color: "var(--marca)", overflowWrap: "anywhere" }}>{modelo.nome}</h3>
        </div>
        {apagando ? null : (
          <AcoesIcone>
            <BotaoIcone icone={Pencil} rotulo={`Editar "${modelo.nome}"`} dica="Editar" onClick={onEditar} />
            <BotaoIcone
              icone={Trash2}
              perigo
              rotulo={`Apagar "${modelo.nome}"`}
              dica="Apagar"
              onClick={() => {
                setFalha(null);
                setApagando(true);
              }}
            />
          </AcoesIcone>
        )}
      </div>
      <ul style={{ margin: 0, paddingLeft: 18, fontSize: 14 }}>
        {itens.map((i) => (
          <li key={i.chave}>
            {i.titulo} ({textoTempoUso(i)})
          </li>
        ))}
      </ul>
      {apagando ? (
        <div style={{ display: "grid", gap: 8 }}>
          <p style={{ margin: 0 }}>Apagar o protocolo &quot;{modelo.nome}&quot;? Os protocolos das pacientes não mudam.</p>
          <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
            <Botao variante="perigo" onClick={apagar} disabled={ocupadoTela}>
              {ocupadoTela ? "Apagando…" : "Sim, apagar"}
            </Botao>
            <Botao variante="secundario" onClick={() => setApagando(false)} disabled={ocupadoTela}>
              Cancelar
            </Botao>
          </div>
          {falha ? (
            <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13 }}>
              {falha}
            </p>
          ) : null}
        </div>
      ) : null}
    </Cartao>
  );
}
