// Entrada das telas do Acompanhamento copiadas da produção (ADR 0013).
// O Next escolhia a tela pela pasta app/; aqui a página do SaaS manda o caminho e a entrada
// monta a mesma árvore (layout do painel + página). Tela ainda não copiada mostra em qual card entra.
import "@fontsource-variable/geist";
import "@fontsource-variable/cormorant-garamond";
import "./estilos/globals.css";
import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import LayoutPainel from "@/app/painel/layout";
import PainelInicio from "@/app/painel/page";
import ListaDePacientes from "@/app/painel/pacientes/page";
import NovoAtendimentoPagina from "@/app/painel/pacientes/nova/page";
import Configuracoes from "@/app/painel/configuracoes/page";
import PaginaFicha from "@/app/painel/pacientes/[id]/page";
import { Cartao } from "@/componentes/ui/Cartao";
import { caminhoDoLegado } from "./adaptadores/contexto";
import { definirParametros } from "./adaptadores/navigation";

/** Card em que cada parte do painel entra (docs/plano/mychelle-acompanhamento-legado.md). */
function cardDaTela(caminho: string): string {
  if (caminho.startsWith("/painel/modelos")) return "AC03";
  if (/^\/painel\/pacientes\/[^/]+\/consulta/.test(caminho) || /^\/painel\/pacientes\/[^/]+\/novo/.test(caminho)) return "AC05";
  if (caminho.startsWith("/painel/exames")) return "AC06";
  if (caminho.startsWith("/painel/pacientes/")) return "AC04";
  return "AC07";
}

function EmBreve({ caminho }: { caminho: string }) {
  return (
    <Cartao>
      <h1 style={{ fontSize: 24 }}>Esta tela ainda não foi copiada</h1>
      <p style={{ color: "var(--suave)" }}>Ela entra no card {cardDaTela(caminho)} da cópia do Acompanhamento.</p>
    </Cartao>
  );
}

const caminho = caminhoDoLegado(window.location.pathname);
/** Telas ja copiadas, pelo caminho do legado (como as pastas de app/ do Next). */
function telaDo(caminho: string) {
  if (caminho === "/painel") return <PainelInicio />;
  if (caminho === "/painel/pacientes") return <ListaDePacientes />;
  if (caminho === "/painel/pacientes/nova") return <NovoAtendimentoPagina />;
  if (caminho === "/painel/configuracoes") return <Configuracoes />;
  const ficha = /^\/painel\/pacientes\/([0-9A-Za-z]{26})$/.exec(caminho);
  if (ficha) {
    // A ficha (AC04a) le o id pelo useParams, como a pagina [id] do Next.
    definirParametros({ id: ficha[1] });
    return <PaginaFicha />;
  }
  return <EmBreve caminho={caminho} />;
}

const tela = telaDo(caminho);

createRoot(document.getElementById("acompanhamento")!).render(
  <StrictMode>
    <LayoutPainel>{tela}</LayoutPainel>
  </StrictMode>,
);
