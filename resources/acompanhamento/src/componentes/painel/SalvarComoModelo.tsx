"use client";

import { useRef, useState } from "react";
import { Botao } from "@/componentes/ui/Botao";
import { Campo } from "@/componentes/ui/Campo";
import type { Resultado } from "@/lib/dados/paciente";
import { estiloEntrada } from "./estilos";

/** Link discreto (a direita, embaixo) que abre o campo para guardar a lista atual como modelo (Configuracoes › Protocolos). */
export function SalvarComoModelo({
  onSalvar,
  desabilitado,
  prefixo,
}: {
  onSalvar: (nome: string) => Promise<Resultado<null>>;
  desabilitado?: boolean;
  prefixo: string;
}) {
  const [aberto, setAberto] = useState(false);
  const [nome, setNome] = useState("");
  const [salvando, setSalvando] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; texto: string } | null>(null);
  const ocupado = useRef(false);

  if (!aberto) {
    return (
      <div className="salvar-modelo">
        <button
          type="button"
          className="atend-link"
          disabled={desabilitado}
          onClick={() => {
            setAberto(true);
            setMsg(null);
          }}
        >
          Salvar como modelo
        </button>
        {msg?.ok ? (
          <p role="status" style={{ margin: 0, color: "var(--ok-texto)", fontSize: 14 }}>
            {msg.texto}
          </p>
        ) : null}
      </div>
    );
  }

  async function salvar() {
    if (ocupado.current) return;
    ocupado.current = true;
    setSalvando(true);
    let r: Resultado<null>;
    try {
      r = await onSalvar(nome);
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
    if (r.ok) {
      setMsg({ ok: true, texto: `Modelo "${nome.trim()}" salvo.` });
      setNome("");
      setAberto(false);
    } else setMsg({ ok: false, texto: r.mensagem });
  }

  const idErro = `erro-${prefixo}-nome-modelo`;
  return (
    <div style={{ display: "grid", gap: 8, borderTop: "1px solid var(--borda)", paddingTop: 12 }}>
      <Campo rotulo="Nome do modelo" erro={msg && !msg.ok ? msg.texto : undefined} idErro={idErro}>
        <input
          value={nome}
          onChange={(e) => setNome(e.target.value)}
          placeholder="Ex.: Emagrecimento, fase 1"
          aria-invalid={msg && !msg.ok ? true : undefined}
          aria-describedby={msg && !msg.ok ? idErro : undefined}
          style={estiloEntrada}
        />
      </Campo>
      <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
        <Botao onClick={salvar} disabled={salvando}>
          {salvando ? "Salvando…" : "Salvar modelo"}
        </Botao>
        <Botao variante="secundario" onClick={() => setAberto(false)} disabled={salvando}>
          Cancelar
        </Botao>
      </div>
    </div>
  );
}
