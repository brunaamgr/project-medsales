"use client";

import { CartesianGrid, Line, LineChart, ReferenceArea, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { dataBr, pontosDoGrafico, resumoDoGrafico } from "@/lib/dados/exame";
import type { Marcador } from "@/lib/nutri/tipos";
import { numeroBr } from "./formatosExame";

/**
 * Evolucao de um marcador: mesma chave e mesma unidade, so valores numericos, com a faixa de referencia.
 * Tambem serve para peso, medidas e respostas das abas (pontos no mesmo formato de Marcador).
 */
export function GraficoMarcador({
  marcador,
  historico,
  altura = 200,
  dominio,
}: {
  marcador: Marcador;
  historico: Marcador[];
  altura?: number;
  /** Eixo fixo (ex.: escala 1 a 5); sem ele, o eixo acompanha os valores. */
  dominio?: [number, number];
}) {
  const nome = marcador.nome_original ?? marcador.chave;
  const pontos = pontosDoGrafico(marcador, historico);
  const resumo = resumoDoGrafico(nome, marcador.unidade, pontos);
  const dados = pontos.map((p) => ({ ...p, rotulo: dataBr(p.data).slice(0, 5) + "/" + p.data.slice(2, 4) }));
  const min = marcador.ref_min ?? null;
  const max = marcador.ref_max ?? null;
  const valores = pontos.map((p) => p.valor);
  const topo = Math.max(...valores, max ?? -Infinity, min ?? -Infinity);
  const base = Math.min(...valores, min ?? Infinity, max ?? Infinity);
  // um ponto so (sem faixa) nao tem amplitude: abre o eixo em +-10% (minimo 1)
  const folga = topo === base ? Math.max(1, Math.abs(topo) * 0.1) : (topo - base) * 0.15;

  if (pontos.length === 0) {
    return <p style={{ margin: 0, color: "var(--suave)", fontSize: 14 }}>{resumo}</p>;
  }
  return (
    <figure style={{ margin: 0, display: "grid", gap: 8 }}>
      <div role="img" aria-label={resumo} style={{ width: "100%", height: altura }}>
        <ResponsiveContainer width="100%" height="100%">
          <LineChart data={dados} margin={{ top: 12, right: 16, bottom: 4, left: 0 }}>
            <CartesianGrid stroke="#e6e6e6" vertical={false} />
            <XAxis dataKey="rotulo" tick={{ fontSize: 11, fill: "#6F625D" }} />
            <YAxis
              width={44}
              tick={{ fontSize: 11, fill: "#6F625D" }}
              domain={dominio ?? [Math.floor(base - folga), Math.ceil(topo + folga)]}
              allowDecimals={dominio ? false : undefined}
              tickFormatter={(v: number) => numeroBr(v)}
            />
            {min !== null || max !== null ? (
              <ReferenceArea
                y1={min ?? base - folga - 1}
                y2={max ?? topo + folga + 1}
                fill="#3F8F6B"
                fillOpacity={0.14}
                stroke="none"
                ifOverflow="extendDomain"
              />
            ) : null}
            <Tooltip formatter={(v) => [`${numeroBr(Number(v))}${marcador.unidade ? ` ${marcador.unidade}` : ""}`, nome]} />
            <Line type="monotone" dataKey="valor" stroke="#9b514c" strokeWidth={2.5} dot={{ r: 4, fill: "#9b514c" }} isAnimationActive={false} />
          </LineChart>
        </ResponsiveContainer>
      </div>
      {min !== null || max !== null ? <small style={{ color: "var(--ok-texto)" }}>A faixa verde é a referência do laboratório.</small> : null}
      <table className="so-leitor-compacta">
        <caption>{`Valores de ${nome}`}</caption>
        <thead>
          <tr>
            <th scope="col">Data</th>
            <th scope="col">Valor{marcador.unidade ? ` (${marcador.unidade})` : ""}</th>
          </tr>
        </thead>
        <tbody>
          {pontos.map((p, i) => (
            <tr key={`${marcador.exame_id ?? "x"}-${i}`}>
              <td>{dataBr(p.data)}</td>
              <td>{numeroBr(p.valor)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </figure>
  );
}
