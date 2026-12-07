"use client";

import { Campo } from "@/componentes/ui/Campo";
import { Select } from "@/componentes/ui/Select";
import type { Duracao, EntradaPeriodo } from "@/lib/dados/paciente";
import { estiloEntrada } from "./estilos";
import { CampoData } from "@/componentes/ui/CampoData";

export function CamposPeriodo({
  valor,
  onChange,
  erros,
  prefixo,
}: {
  valor: EntradaPeriodo;
  onChange: (v: EntradaPeriodo) => void;
  erros: { inicio?: string; fim?: string };
  prefixo: string;
}) {
  return (
    <div style={{ display: "grid", gap: 12, gridTemplateColumns: "repeat(auto-fit, minmax(200px, 1fr))" }}>
      <Campo rotulo="Início do acompanhamento" erro={erros.inicio} idErro={`${prefixo}-erro-inicio`}>
        <CampoData
          value={valor.inicio}
          onChange={(e) => onChange({ ...valor, inicio: e.target.value })}
          aria-invalid={erros.inicio ? true : undefined}
          aria-describedby={erros.inicio ? `${prefixo}-erro-inicio` : undefined}
          style={estiloEntrada}
        />
      </Campo>
      <Campo rotulo="Duração">
        <Select
          value={valor.duracao}
          onChange={(e) => onChange({ ...valor, duracao: e.target.value as Duracao })}
        >
          <option value="3">3 meses</option>
          <option value="6">6 meses</option>
          <option value="9">9 meses</option>
          <option value="12">12 meses</option>
          <option value="manual">Escolher a data de término</option>
        </Select>
      </Campo>
      {valor.duracao === "manual" ? (
        <Campo rotulo="Término do acompanhamento" erro={erros.fim} idErro={`${prefixo}-erro-fim`}>
          <CampoData
            value={valor.fim}
            onChange={(e) => onChange({ ...valor, fim: e.target.value })}
            aria-invalid={erros.fim ? true : undefined}
            aria-describedby={erros.fim ? `${prefixo}-erro-fim` : undefined}
            style={estiloEntrada}
          />
        </Campo>
      ) : null}
    </div>
  );
}
