"use client";

import { useEffect, useId, useRef, useState, type ReactNode } from "react";

/**
 * O que acontece ao pedir para fechar: livre fecha; salvando nao fecha (pede
 * para aguardar); sujo pergunta antes; parcial nao fecha (falta terminar).
 */
export type EstadoJanela = "livre" | "salvando" | "sujo" | "parcial";

const FOCAVEL =
  'a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Janela por cima da pagina (dialog modal acessivel): titulo ligado por
 * aria-labelledby, foco preso dentro (Tab e Shift+Tab circulam), Esc fecha e,
 * ao fechar, o foco volta para quem abriu. A pagina de tras nao rola e fica
 * inerte. Clicar fora nao fecha. Esc, × e o `fechar` dado aos filhos passam
 * pelo `estado` (nada se perde sem a pessoa confirmar).
 */
export function Janela({
  titulo,
  subtitulo,
  onFechar,
  children,
  largura = 760,
  estado = "livre",
  onSairParcial,
}: {
  titulo: string;
  subtitulo?: string;
  onFechar: () => void;
  /** Filhos podem receber o `fechar` com a mesma guarda do Esc e do ×. */
  children: ReactNode | ((fechar: () => void) => ReactNode);
  largura?: number;
  estado?: EstadoJanela;
  /** Salva em parte: "Fechar e terminar depois" (quem chama deixa um aviso do que faltou). */
  onSairParcial?: () => void;
}) {
  const caixa = useRef<HTMLDivElement>(null);
  const idTitulo = useId();
  const idSub = useId();
  const fundo = useRef<HTMLDivElement>(null);
  const continuar = useRef<HTMLButtonElement>(null);
  const [aviso, setAviso] = useState<"salvando" | "parcial" | "perguntar" | null>(null);

  useEffect(() => {
    const antes = document.activeElement as HTMLElement | null;
    const rolagem = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    // O resto da pagina fica inerte (nem foco nem clique) enquanto a janela esta aberta.
    const inertes: HTMLElement[] = [];
    for (let el: HTMLElement | null = fundo.current; el && el.parentElement && el !== document.body; el = el.parentElement) {
      for (const irmao of Array.from(el.parentElement.children)) {
        if (irmao !== el && irmao instanceof HTMLElement && !irmao.hasAttribute("inert") && irmao.tagName !== "SCRIPT") {
          irmao.setAttribute("inert", "");
          inertes.push(irmao);
        }
      }
    }
    caixa.current?.focus();
    return () => {
      for (const el of inertes) el.removeAttribute("inert");
      document.body.style.overflow = rolagem;
      if (antes && antes.isConnected) antes.focus();
    };
  }, []);

  useEffect(() => {
    if (aviso === "perguntar") continuar.current?.focus();
  }, [aviso]);

  // O estado mudou (ex.: terminou de salvar): o aviso antigo nao vale mais.
  const [estadoVisto, setEstadoVisto] = useState(estado);
  if (estadoVisto !== estado) {
    setEstadoVisto(estado);
    if (aviso !== "perguntar") setAviso(null);
  }

  function pedirFechar() {
    if (estado === "salvando") setAviso("salvando");
    else if (estado === "parcial") setAviso("parcial");
    else if (estado === "sujo") setAviso("perguntar");
    else onFechar();
  }

  function tecla(e: React.KeyboardEvent) {
    if (e.key === "Escape") {
      e.stopPropagation();
      if (aviso === "perguntar") {
        setAviso(null);
        caixa.current?.focus();
      } else pedirFechar();
      return;
    }
    if (e.key !== "Tab" || !caixa.current) return;
    const focaveis = Array.from(caixa.current.querySelectorAll<HTMLElement>(FOCAVEL)).filter((el) => !el.closest("[inert]"));
    if (!focaveis.length) {
      e.preventDefault();
      return;
    }
    const primeiro = focaveis[0];
    const ultimo = focaveis[focaveis.length - 1];
    const atual = document.activeElement;
    if (e.shiftKey && (atual === primeiro || atual === caixa.current)) {
      e.preventDefault();
      ultimo.focus();
    } else if (!e.shiftKey && atual === ultimo) {
      e.preventDefault();
      primeiro.focus();
    }
  }

  return (
    <div ref={fundo} className="janela-fundo">
      <div
        ref={caixa}
        role="dialog"
        aria-modal="true"
        aria-labelledby={idTitulo}
        aria-describedby={subtitulo ? idSub : undefined}
        tabIndex={-1}
        className="janela"
        style={{ maxWidth: largura }}
        onKeyDown={tecla}
      >
        <div className="janela-topo">
          <div style={{ minWidth: 0 }}>
            <h2 id={idTitulo} className="janela-titulo">
              {titulo}
            </h2>
            {subtitulo ? (
              <p id={idSub} className="janela-sub">
                {subtitulo}
              </p>
            ) : null}
          </div>
          <button type="button" className="ui-remover janela-fechar" aria-label="Fechar" title="Fechar" onClick={pedirFechar}>
            <span aria-hidden="true">×</span>
          </button>
        </div>
        {aviso === "salvando" ? (
          <p role="status" className="janela-aviso">
            Aguarde, salvando.
          </p>
        ) : null}
        {aviso === "parcial" ? (
          <div role="alert" className="janela-aviso alerta">
            <p style={{ margin: 0 }}>Parte já foi salva. Termine com Tentar de novo.</p>
            {onSairParcial ? (
              <div style={{ marginTop: 8 }}>
                <button type="button" className="ui-botao secundario" onClick={onSairParcial}>
                  Fechar e terminar depois
                </button>
              </div>
            ) : null}
          </div>
        ) : null}
        {aviso === "perguntar" ? (
          <div role="group" aria-label="Sair sem salvar?" className="janela-aviso">
            <p style={{ margin: 0, fontWeight: 600, textWrap: "pretty" }}>Sair sem salvar? O que foi preenchido se perde.</p>
            <div style={{ display: "flex", gap: 8, flexWrap: "wrap", marginTop: 8 }}>
              <button
                ref={continuar}
                type="button"
                className="ui-botao secundario"
                onClick={() => {
                  setAviso(null);
                  caixa.current?.focus();
                }}
              >
                Continuar preenchendo
              </button>
              <button type="button" className="ui-botao perigo" onClick={onFechar}>
                Sair sem salvar
              </button>
            </div>
          </div>
        ) : null}
        <div className="janela-corpo">{typeof children === "function" ? children(pedirFechar) : children}</div>
      </div>
    </div>
  );
}
