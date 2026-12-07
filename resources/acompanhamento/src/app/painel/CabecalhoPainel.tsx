"use client";

import { useEffect, useSyncExternalStore } from "react";
import Image from "next/image";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { ArrowLeft, Home, Settings, Users, type LucideIcon } from "lucide-react";
import { confirmarSaida } from "@/lib/guarda-saida";
import { carregarOperadora, observarOperadora, operadoraAtual } from "@/lib/papel";
import { criarClienteNavegador } from "@/lib/supabase-navegador";
import { contexto, temTela } from "../../../adaptadores/contexto";
import { BuscaPaciente } from "./BuscaPaciente";
import { MenuOperadora } from "./MenuOperadora";
import { ITENS_NAV, LINK_CONFIG, itemAtivo } from "./navegacao";

const ICONES: Record<string, LucideIcon> = {
  "/painel": Home,
  "/painel/pacientes": Users,
};

// Barra do topo do painel da equipe: marca, menu em pílula (Início e Pacientes), busca, Configurações e conta.
// SaaS (ADR 0013): o nome e o logo são os da identidade do cliente (no legado, "Dra. Mychelle Amaral" fixo).
export function CabecalhoPainel() {
  const caminho = usePathname();
  // Nome da conta logada (cada pessoa entra com o próprio e-mail).
  const operadora = useSyncExternalStore(observarOperadora, operadoraAtual, () => null);
  const { marca, logoUrl, inicioUrl } = contexto();

  useEffect(() => {
    void carregarOperadora(criarClienteNavegador());
  }, []);

  return (
    <header className="barra">
      <div className="barra-interna">
        <div className="barra-esquerda">
          {/* SaaS (PC01): volta ao painel principal do sistema, como o "← Painel" do hub da Operação. */}
          <a
            href={inicioUrl}
            className="barra-voltar"
            title="Voltar ao painel principal"
            onClick={(e) => {
              if (!confirmarSaida()) e.preventDefault();
            }}
          >
            <ArrowLeft size={15} strokeWidth={1.8} aria-hidden />
            <span>Painel</span>
          </a>
          <Link href="/painel" className="barra-marca" aria-label={`${marca}, início`}>
            {logoUrl ? <Image src={logoUrl} alt="" width={30} height={30} unoptimized priority /> : null}
            <span className="barra-marca-nome">{marca}</span>
          </Link>
        </div>

        <nav className="barra-nav" aria-label="Seções do painel">
          {/* SaaS (ADR 0019): Pacientes só com o submódulo liberado. */}
          {ITENS_NAV.filter((item) => item.href !== "/painel/pacientes" || temTela("pacientes")).map((item) => {
            const Icone = ICONES[item.href];
            const ativo = itemAtivo(caminho, item.href);
            return (
              <Link
                key={item.href}
                href={item.href}
                aria-current={ativo ? "page" : undefined}
                className={ativo ? "ativo" : undefined}
              >
                <Icone size={16} strokeWidth={1.8} aria-hidden />
                <span>{item.rotulo}</span>
              </Link>
            );
          })}
        </nav>

        <div className="barra-direita">
          {temTela("ficha") ? <BuscaPaciente /> : null}
          {temTela("configuracoes") ? (
          <Link
            href={LINK_CONFIG}
            className="barra-icone"
            aria-label="Configurações"
            title="Configurações"
            aria-current={itemAtivo(caminho, LINK_CONFIG) ? "page" : undefined}
          >
            <Settings size={17} strokeWidth={1.8} aria-hidden />
          </Link>
          ) : null}
          <MenuOperadora nome={operadora} />
        </div>
      </div>
    </header>
  );
}
