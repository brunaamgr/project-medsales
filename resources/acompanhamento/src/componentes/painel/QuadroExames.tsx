import Link from "next/link";
import { Cartao } from "@/componentes/ui/Cartao";
import { Pilula } from "@/componentes/ui/Pilula";
import { Vazio } from "@/componentes/ui/Vazio";
import type { LinhaExame } from "@/lib/dados/inicio";
import { haQuanto, iniciais } from "./formatos";

export function QuadroExames({ exames, agora }: { exames: LinhaExame[]; agora?: Date }) {
  return (
    <Cartao role="region" style={{ padding: 16 }} aria-labelledby="titulo-exames">
      <h2 id="titulo-exames" style={{ fontSize: 22, color: "var(--marca)", marginBottom: 12 }}>
        Exames para analisar · {exames.length}
      </h2>
      {exames.length === 0 ? (
        <Vazio titulo="Nenhum exame esperando por você." />
      ) : (
        <ul style={{ listStyle: "none", margin: 0, padding: 0 }}>
          {exames.map((e) => (
            <li key={e.id} className="linha-pac">
              <span className="avatar-ini" aria-hidden="true">
                {iniciais(e.nome)}
              </span>
              <div className="corpo">
                <Link href={`/painel/exames/${e.id}`} className="link-nome" aria-label={`Ver exame de ${e.nome}`}>
                  {e.nome}
                </Link>
                <small>
                  {e.titulo ?? (e.tipo === "bioimpedancia" ? "Bioimpedância" : "Exame laboratorial")} ·{" "}
                  {haQuanto(e.criado_em, agora)}
                </small>
              </div>
              {e.status === "falha" ? <Pilula tom="alerta">não consegui ler</Pilula> : null}
              {e.status === "lendo" ? <Pilula tom="info">em leitura</Pilula> : null}
            </li>
          ))}
        </ul>
      )}
    </Cartao>
  );
}
