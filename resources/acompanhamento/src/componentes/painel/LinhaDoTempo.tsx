import { Pilula, type TomPilula } from "@/componentes/ui/Pilula";
import type { Ficha } from "@/lib/dados/paciente";

type Periodo = Ficha["linhaDoTempo"][number];

const ROTULO: Record<Periodo["situacao"], { texto: string; tom: TomPilula }> = {
  vigente: { texto: "em andamento", tom: "ok" },
  futuro: { texto: "ainda não começou", tom: "info" },
  vencido: { texto: "prazo terminou", tom: "atencao" },
  encerrado: { texto: "encerrado", tom: "info" },
};

// Consulta tem um dia so: nao "vence"; ou ja aconteceu ou esta marcada.
const ROTULO_CONSULTA: Record<Periodo["situacao"], { texto: string; tom: TomPilula }> = {
  vigente: { texto: "hoje", tom: "ok" },
  futuro: { texto: "marcada", tom: "info" },
  vencido: { texto: "realizada", tom: "info" },
  encerrado: { texto: "encerrada", tom: "info" },
};

function dataCompleta(dia: string): string {
  const [a, m, d] = dia.split("-");
  return `${d}/${m}/${a}`;
}

/** Datas do atendimento: "Consulta em dd/mm/aaaa" ou "dd/mm/aaaa a dd/mm/aaaa". */
export function textoDoPeriodo(p: Pick<Periodo, "modalidade" | "inicio" | "fim">): string {
  return p.modalidade === "consulta" ? `Consulta em ${dataCompleta(p.inicio)}` : `${dataCompleta(p.inicio)} a ${dataCompleta(p.fim)}`;
}

/** Selo da situacao do atendimento (consulta tem rotulos proprios). */
export function seloDoPeriodo(p: Pick<Periodo, "modalidade" | "situacao">): { texto: string; tom: TomPilula } {
  return (p.modalidade === "consulta" ? ROTULO_CONSULTA : ROTULO)[p.situacao];
}

export function LinhaDoTempo({ periodos, rotulo = "Atendimentos", id }: { periodos: Ficha["linhaDoTempo"]; rotulo?: string; id?: string }) {
  if (periodos.length === 0) {
    return <p style={{ margin: 0, color: "var(--suave)" }}>Nenhum atendimento registrado.</p>;
  }
  return (
    <ol id={id} style={{ listStyle: "none", margin: 0, padding: 0, display: "grid", gap: 8 }} aria-label={rotulo}>
      {periodos.map((p) => {
        const selo = seloDoPeriodo(p);
        return (
          <li key={p.id} className="linha-pac" style={{ margin: 0 }}>
            <div className="corpo">
              <strong>{textoDoPeriodo(p)}</strong>
            </div>
            <Pilula tom={selo.tom}>{selo.texto}</Pilula>
          </li>
        );
      })}
    </ol>
  );
}
