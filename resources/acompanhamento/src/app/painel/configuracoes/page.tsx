"use client";

import { Suspense } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { ListaProtocolos } from "./ListaProtocolos";
import { ListaTiposConsulta } from "@/componentes/config/ListaAnamneses";
import { ListaFormularios } from "@/componentes/config/ListaFormularios";
import { ListaCatalogo } from "@/componentes/config/ListaCatalogo";
import { MoldeAgenda } from "@/componentes/config/MoldeAgenda";
import { ConfigReceituario } from "@/componentes/config/ConfigReceituario";
import { MensagensPacientes } from "@/componentes/config/MensagensPacientes";
import { contexto } from "../../../../adaptadores/contexto";
import { Cartao } from "@/componentes/ui/Cartao";
import { SECOES_CONFIG, secaoValida, type SecaoConfig } from "../navegacao";

// SaaS (ADR 0013): igual a producao. Em Gerais, a lista de usuarios do legado vira o cartao que
// abre a Equipe do SaaS (usuarios, perfis e senhas sao do core).

export default function Configuracoes() {
  return (
    <Suspense fallback={<p style={{ color: "var(--suave)" }}>Carregando…</p>}>
      <ConfiguracoesComSecoes />
    </Suspense>
  );
}



function ConfiguracoesComSecoes() {
  const secao = secaoValida(useSearchParams().get("secao"));
  return (
    <div style={{ display: "grid", gap: 16 }}>
      <h1 style={{ fontSize: 32, color: "var(--marca)" }}>Configurações</h1>
      <nav className="secoes-config" aria-label="Seções de configurações">
        {SECOES_CONFIG.map((s) => (
          <Link
            key={s.id}
            href={s.href}
            replace
            aria-current={s.id === secao ? "page" : undefined}
            className={s.id === secao ? "ativo" : undefined}
          >
            {s.rotulo}
          </Link>
        ))}
      </nav>
      {/* Todas as secoes usam a linha inteira, como a barra. */}
      <Secao secao={secao} />
    </div>
  );
}

/** No lugar do ListaUsuarios do legado: quem entra e o que pode fazer fica na Equipe do SaaS. */
function UsuariosNaEquipe() {
  return (
    <section aria-labelledby="titulo-usuarios" style={{ display: "grid", gap: 10 }}>
      <h2 id="titulo-usuarios" style={{ fontSize: 24, textWrap: "balance" }}>
        Usuários
      </h2>
      <Cartao className="cfg-bloco">
        <p style={{ margin: 0, color: "var(--suave)", fontSize: 14, textWrap: "pretty" }}>
          Quem entra no sistema, o perfil de acesso de cada pessoa e as senhas ficam na Equipe.
        </p>
        <div className="receita-acoes">
          <a className="ui-botao secundario" href={contexto().equipeUrl}>
            Abrir a Equipe
          </a>
        </div>
      </Cartao>
    </section>
  );
}

function Secao({ secao }: { secao: SecaoConfig }) {
  switch (secao) {
    case "formularios":
      return <ListaFormularios />;
    case "protocolos":
      return <ListaProtocolos />;
    case "tipos-atendimento":
      return <ListaCatalogo catalogo="atendimento" />;
    case "tipos-acompanhamento":
      return <ListaCatalogo catalogo="acompanhamento" />;
    case "agenda":
      return <MoldeAgenda />;
    case "usuarios":
      return (
        <div style={{ display: "grid", gap: 32 }}>
          <UsuariosNaEquipe />
          <ConfigReceituario />
          <MensagensPacientes />
        </div>
      );
    default:
      return <ListaTiposConsulta />;
  }
}
