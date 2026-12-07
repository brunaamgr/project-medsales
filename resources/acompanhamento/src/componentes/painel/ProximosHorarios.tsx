"use client";

import { Pilula } from "@/componentes/ui/Pilula";
import type { HorarioMarcado } from "@/lib/dados/agendar";
import { situacaoDoStatus } from "@/lib/dados/agenda";
import { ErroCarga, useCarga } from "./FichaPrograma";

/** O que a ficha precisa para a agenda do Painel Operacional. */
export type AcoesHorarios = {
  carregar: () => Promise<HorarioMarcado[]>;
};

const SEMANA = ["dom", "seg", "ter", "qua", "qui", "sex", "sáb"];

function dataBr(dia: string): string {
  const [a, m, d] = dia.split("-");
  return `${d}/${m}/${a}`;
}

function diaDaSemana(dia: string): string {
  const [a, m, d] = dia.split("-").map(Number);
  return SEMANA[new Date(Date.UTC(a, m - 1, d)).getUTCDay()];
}

function Itens({ itens, rotulo }: { itens: HorarioMarcado[]; rotulo: string }) {
  return (
    <ul className="prog-lista" aria-label={rotulo}>
      {itens.map((h) => (
        <li key={h.id} className="horario-item">
          <p className="horario-quando">
            <time dateTime={h.horario ? `${h.data}T${h.horario}` : h.data}>
              {`${diaDaSemana(h.data)}, ${dataBr(h.data)}`}
              {h.horario ? (h.fim ? `, ${h.horario} às ${h.fim}` : ` às ${h.horario}`) : ", sem horário"}
            </time>
          </p>
          <div className="prog-linha">
            {h.tipo ? <span className="horario-tipo">{h.tipo}</span> : null}
            {h.status ? <Pilula tom={situacaoDoStatus(h.status) === "encerrado" ? "atencao" : "info"}>{h.status}</Pilula> : null}
          </div>
        </li>
      ))}
    </ul>
  );
}

/**
 * Agenda da paciente no Operacional (le quando monta): os proximos (de hoje em
 * diante) e, embaixo, os anteriores, do mais recente para o mais antigo.
 */
export function ListaHorarios({ carregar, hoje }: { carregar: AcoesHorarios["carregar"]; hoje: string }) {
  const { carga, recarregar } = useCarga(carregar);
  if (carga.fase === "carregando") return <p className="prog-lead">Carregando a agenda…</p>;
  if (carga.fase === "erro") return <ErroCarga texto="Não consegui carregar a agenda." onTentar={() => void recarregar()} />;
  if (!carga.valor.length) return <p className="prog-lead">Nenhum horário marcado ainda.</p>;
  const proximos = carga.valor.filter((h) => h.data >= hoje);
  const anteriores = carga.valor.filter((h) => h.data < hoje).reverse();
  return (
    <div style={{ display: "grid", gap: 16 }}>
      <div style={{ display: "grid", gap: 8 }}>
        <h3 className="horario-grupo">Próximos</h3>
        {proximos.length ? <Itens itens={proximos} rotulo="Próximos horários" /> : <p className="prog-lead">Nenhum horário marcado daqui para a frente.</p>}
      </div>
      {anteriores.length ? (
        <div style={{ display: "grid", gap: 8 }}>
          <h3 className="horario-grupo">Anteriores</h3>
          <Itens itens={anteriores} rotulo="Horários anteriores" />
        </div>
      ) : null}
    </div>
  );
}
