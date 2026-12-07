"use client";

import { Campo } from "@/componentes/ui/Campo";
import { Select } from "@/componentes/ui/Select";
import { diasDaDuracao, duracaoEmDias, FREQUENCIAS_USO, TEMPO_INDETERMINADO } from "@/lib/dados/consulta";
import { DURACAO_PADRAO, FREQUENCIAS } from "@/lib/dados/plano";
import type { Frequencia } from "@/lib/nutri/adesao";
import { estiloEntrada } from "./estilos";

const OPCOES_VEZES = [1, 2, 3, 4, 5, 6, 7].map((n) => ({ valor: n, rotulo: n === 1 ? "1 vez" : `${n} vezes` }));

export type MudancaTempoUso = { frequencia?: Frequencia; vezes?: number; duracao?: string };

/** Duracao sem prazo: a nova ("Tempo indeterminado") e a antiga do banco ("Ate o fim do programa"). */
const semPrazo = (d: string) => !d.trim() || d === TEMPO_INDETERMINADO || d === DURACAO_PADRAO;

/**
 * Bloco "Tempo de uso" (protocolo e plano da paciente): frequencia (diario,
 * semanal com quantas vezes, mensal) e por quanto tempo (indeterminado ou
 * N dias). Valor antigo fora dessas opcoes (ex.: "Unica", "6 meses") aparece
 * como opcao a mais e so muda se ela escolher outra.
 */
export function TempoDeUso({
  rotulo,
  frequencia,
  vezes,
  duracao,
  onChange,
  erroVezes,
  idErroVezes,
  children,
}: {
  /** Nome do grupo para leitor de tela (ex.: "Tempo de uso do item 1"). */
  rotulo: string;
  frequencia: Frequencia;
  vezes: number;
  duracao: string;
  onChange: (m: MudancaTempoUso) => void;
  erroVezes?: string;
  idErroVezes?: string;
  /** Campos a mais na mesma linha, no fim (ex.: o Horario). */
  children?: React.ReactNode;
}) {
  const extraFreq = FREQUENCIAS_USO.some((f) => f.valor === frequencia) ? null : FREQUENCIAS.find((f) => f.valor === frequencia);
  const dias = diasDaDuracao(duracao);
  const modo = dias !== null ? "dias" : semPrazo(duracao) ? "indeterminado" : "outro";

  return (
    <div className="tempo-uso" role="group" aria-label={rotulo}>
      <div className="tempo-uso-campos">
        <Campo rotulo="Frequência">
          <Select
            value={frequencia}
            onChange={(ev) => {
              const f = ev.target.value as Frequencia;
              onChange(f === "semanal" && vezes >= 7 ? { frequencia: f, vezes: 3 } : { frequencia: f });
            }}
          >
            {FREQUENCIAS_USO.map((f) => (
              <option key={f.valor} value={f.valor}>
                {f.rotulo}
              </option>
            ))}
            {extraFreq ? <option value={extraFreq.valor}>{extraFreq.rotulo}</option> : null}
          </Select>
        </Campo>
        {frequencia === "semanal" ? (
          <Campo rotulo="Quantas vezes na semana" erro={erroVezes} idErro={idErroVezes}>
            <Select
              value={Math.min(7, vezes)}
              aria-invalid={erroVezes ? true : undefined}
              aria-describedby={erroVezes ? idErroVezes : undefined}
              onChange={(ev) => onChange({ vezes: Number(ev.target.value) })}
            >
              {OPCOES_VEZES.map((o) => (
                <option key={o.valor} value={o.valor}>
                  {o.rotulo}
                </option>
              ))}
            </Select>
          </Campo>
        ) : null}
        <Campo rotulo="Por quanto tempo">
          <Select
            value={modo}
            onChange={(ev) => {
              if (ev.target.value === "dias") onChange({ duracao: duracaoEmDias(30) });
              else if (ev.target.value === "indeterminado") onChange({ duracao: TEMPO_INDETERMINADO });
            }}
          >
            <option value="dias">Com prazo</option>
            <option value="indeterminado">Tempo indeterminado</option>
            {modo === "outro" ? <option value="outro">{duracao}</option> : null}
          </Select>
        </Campo>
        {dias !== null ? (
          <Campo rotulo="Quantos dias">
            <span className="tempo-uso-dias">
              <input
                type="number"
                aria-label="Quantos dias"
                inputMode="numeric"
                min={1}
                max={3650}
                value={dias}
                onChange={(ev) => {
                  const d = Math.max(1, Math.min(3650, Math.round(Number(ev.target.value) || 1)));
                  onChange({ duracao: duracaoEmDias(d) });
                }}
                style={estiloEntrada}
              />
              <span>dias</span>
            </span>
          </Campo>
        ) : null}
        {children}
      </div>
    </div>
  );
}
