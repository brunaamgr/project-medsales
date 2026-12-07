"use client";

import type { LucideIcon } from "lucide-react";

/**
 * Toggle de um bloco embutido do tipo de consulta (Prescrição, Condutas,
 * Para a paciente), no mesmo visual do "Principais queixas". Ligado, o bloco
 * aparece ao registrar a consulta; desligado, some. Serve também para a equipe
 * ver o que já existe por padrão (e não recriar como pergunta).
 */
export function BlocoPadrao({
  titulo,
  icone: Icone,
  ligado,
  onMudar,
  descricaoLigado,
  descricaoDesligado,
  aviso,
  desabilitado,
}: {
  titulo: string;
  icone: LucideIcon;
  ligado: boolean;
  onMudar: (v: boolean) => void;
  descricaoLigado: string;
  descricaoDesligado: string;
  /** Mostrado quando DESLIGADO, em destaque (ex.: Condutas alimenta o plano). */
  aviso?: string;
  desabilitado?: boolean;
}) {
  return (
    <section className="queixas-padrao" data-desligada={ligado ? undefined : ""}>
      <span className="queixas-padrao-icone" aria-hidden="true">
        <Icone size={18} />
      </span>
      <div style={{ display: "grid", gap: 4, minWidth: 0 }}>
        <p style={{ margin: 0, fontSize: 17, fontWeight: 600, textWrap: "balance" }}>
          {titulo} <span className="queixas-padrao-selo">já vem na consulta</span>
        </p>
        <p style={{ margin: 0, color: "var(--suave)", fontSize: 13, textWrap: "pretty" }}>{ligado ? descricaoLigado : descricaoDesligado}</p>
        {aviso && !ligado ? <p style={{ margin: 0, color: "var(--alerta)", fontSize: 13, textWrap: "pretty" }}>{aviso}</p> : null}
      </div>
      <label className="ed-evento-chave">
        <input
          type="checkbox"
          role="switch"
          className="ed-chave"
          checked={ligado}
          disabled={desabilitado}
          onChange={(e) => onMudar(e.target.checked)}
          aria-label={`${titulo} neste tipo de consulta`}
        />
        <span>{ligado ? "Ligado" : "Desligado"}</span>
      </label>
    </section>
  );
}
