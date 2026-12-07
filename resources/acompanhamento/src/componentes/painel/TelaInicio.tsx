import Link from "next/link";
import { Cartao } from "@/componentes/ui/Cartao";
import type { ItemAgenda } from "@/lib/dados/agenda";
import type { Molde } from "@/lib/dados/molde-agenda";
import type { Inicio } from "@/lib/dados/inicio";
import { AgendaInicio, type VisaoAgenda } from "./AgendaInicio";
import { QuadroExames } from "./QuadroExames";
import { QuadroSemCheckin } from "./QuadroSemCheckin";
import { dataCurta, dataPorExtenso } from "./formatos";

export function TelaInicio({
  inicio,
  hoje,
  agora,
  carregarAgenda,
  carregarMolde,
  visaoAgenda,
}: {
  inicio: Inicio;
  hoje: string;
  agora?: Date;
  /** Agendamentos do Painel Operacional entre duas datas (inclusive). */
  carregarAgenda: (de: string, ate: string) => Promise<ItemAgenda[]>;
  /** Molde da agenda (marca d'água por dia da semana). */
  carregarMolde?: () => Promise<Molde>;
  /** Sem valor: Dia no celular, Semana nas telas maiores. */
  visaoAgenda?: VisaoAgenda;
}) {
  return (
    <div style={{ display: "grid", gap: 16 }}>
      <h1 style={{ fontSize: 32, color: "var(--marca)" }}>{dataPorExtenso(hoje)}</h1>

      <div className="inicio-quadros">
        <QuadroExames exames={inicio.examesParaAnalisar} agora={agora} />
        <QuadroSemCheckin linhas={inicio.semCheckin} />
      </div>

      <AgendaInicio hoje={hoje} carregar={carregarAgenda} carregarMolde={carregarMolde} visaoInicial={visaoAgenda} />

      {inicio.prazosVencidos.length > 0 ? (
        <Cartao role="region" style={{ padding: 16 }} aria-labelledby="titulo-prazos">
          <h2 id="titulo-prazos" style={{ fontSize: 20, color: "var(--marca)", marginBottom: 8 }}>
            Prazos vencidos · {inicio.prazosVencidos.length}
          </h2>
          <ul style={{ margin: 0, paddingLeft: 18, fontSize: 14, display: "grid", gap: 4 }}>
            {inicio.prazosVencidos.map((p) => (
              <li key={p.passo_id}>
                <Link href={`/painel/pacientes/${p.paciente_id}`} className="link-nome" aria-label={`Abrir ficha de ${p.nome}`}>
                  {p.nome}
                </Link>
                : {p.descricao ?? "passo combinado"}{" "}
                <span style={{ color: "var(--suave)" }}>(venceu em {dataCurta(p.prazo)})</span>
              </li>
            ))}
          </ul>
        </Cartao>
      ) : null}
    </div>
  );
}
