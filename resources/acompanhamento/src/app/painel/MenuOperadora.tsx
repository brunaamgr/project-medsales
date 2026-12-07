"use client";

import { useEffect, useId, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import { LayoutGrid, LogOut, UserRound } from "lucide-react";
import { criarClienteNavegador } from "@/lib/supabase-navegador";
import { confirmarSaida } from "@/lib/guarda-saida";
import { esquecerOperadora } from "@/lib/papel";
import { limparTodosRascunhos } from "@/lib/rascunho-consulta";
import { contexto } from "../../../adaptadores/contexto";
import { iniciais } from "./navegacao";

// Avatar com as iniciais da conta logada (nome, ou o e-mail se não tem nome) e o menu com Sair.
export function MenuOperadora({ nome }: { nome: string | null }) {
  const roteador = useRouter();
  const [aberto, setAberto] = useState(false);
  const caixa = useRef<HTMLDivElement>(null);
  const botao = useRef<HTMLButtonElement>(null);
  const idMenu = useId();

  function fechar(devolverFoco = true) {
    setAberto(false);
    if (devolverFoco) botao.current?.focus();
  }

  useEffect(() => {
    if (!aberto) return;
    caixa.current?.querySelector<HTMLButtonElement>('[role="menuitem"]')?.focus();
    function fora(e: PointerEvent) {
      if (!caixa.current?.contains(e.target as Node)) setAberto(false);
    }
    document.addEventListener("pointerdown", fora);
    return () => document.removeEventListener("pointerdown", fora);
  }, [aberto]);

  function teclaNoMenu(e: React.KeyboardEvent<HTMLDivElement>) {
    if (e.key === "Escape") {
      e.preventDefault();
      fechar();
      return;
    }
    if (e.key !== "ArrowDown" && e.key !== "ArrowUp") return;
    e.preventDefault();
    const itens = Array.from(caixa.current?.querySelectorAll<HTMLButtonElement>('[role="menuitem"]') ?? []);
    const i = itens.indexOf(document.activeElement as HTMLButtonElement);
    const proximo = e.key === "ArrowDown" ? (i + 1) % itens.length : (i - 1 + itens.length) % itens.length;
    itens[proximo]?.focus();
  }

  // SaaS (PC01): volta ao painel principal do sistema (no legado o Acompanhamento era um site à parte).
  function painelPrincipal() {
    if (!confirmarSaida()) return;
    fechar(false);
    window.location.assign(contexto().inicioUrl);
  }

  async function sair() {
    if (!confirmarSaida()) return;
    fechar(false);
    esquecerOperadora();
    // Dado clínico não fica neste aparelho para a próxima conta que entrar.
    limparTodosRascunhos();
    try {
      await criarClienteNavegador().auth.signOut({ scope: "local" });
    } catch {
      // sem rede: a sessão local some no próximo carregamento; segue para a entrada
    } finally {
      // Mesmo se o signOut falhar, o nome desta conta não fica guardado.
      esquecerOperadora();
      roteador.replace("/entrar");
    }
  }

  const ini = iniciais(nome);

  return (
    <div ref={caixa} className="barra-ancora" onKeyDown={teclaNoMenu}>
      <button
        ref={botao}
        type="button"
        className="barra-avatar"
        aria-label={nome ? `Menu de ${nome}` : "Menu da conta"}
        aria-haspopup="menu"
        aria-expanded={aberto}
        aria-controls={aberto ? idMenu : undefined}
        onClick={() => (aberto ? fechar() : setAberto(true))}
      >
        <span aria-hidden>{ini || <UserRound size={16} strokeWidth={1.8} />}</span>
      </button>
      {aberto ? (
        <div className="barra-popover barra-menu">
          <p className="barra-menu-nome">
            <small>Conta</small>
            {nome ?? "Carregando…"}
          </p>
          <div id={idMenu} role="menu" aria-label={nome ?? "Conta"} className="barra-menu-itens">
          <button type="button" role="menuitem" onClick={painelPrincipal}>
            <LayoutGrid size={16} strokeWidth={1.8} aria-hidden />
            Painel principal
          </button>
          <button type="button" role="menuitem" onClick={sair}>
            <LogOut size={16} strokeWidth={1.8} aria-hidden />
            Sair
          </button>
          </div>
        </div>
      ) : null}
    </div>
  );
}
